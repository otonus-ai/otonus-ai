#!/usr/bin/env python3
"""Acceptance tests for the private event room (public/room/) against a real Apache + PHP server.

Usage: python3 room-tests/api_test.py http://localhost:8080/room/ ORGANISER_CODE [--load 250]
Covers: invites and distinct sessions, denied access, chat round-trip latency, chunked photo/video
upload with integrity checks and resume, revocation, guest removal, hide/restore, export with
checksums, Drive-backup key, database snapshots, and an optional concurrent load run.
"""
import concurrent.futures as cf
import hashlib
import io
import json
import os
import statistics
import sys
import time

import requests
from PIL import Image

BASE = sys.argv[1].rstrip('/') + '/'
ORG = sys.argv[2]
LOAD = int(sys.argv[sys.argv.index('--load') + 1]) if '--load' in sys.argv else 0
CHUNK = 2097152
passed, failed = [], []


def check(name, cond, detail=''):
    (passed if cond else failed).append(name)
    print(('PASS ' if cond else 'FAIL ') + name + (('  ' + str(detail)) if detail and not cond else ''))


def org(a, body=None, **kw):
    h = {'X-Org': ORG}
    if body is not None:
        return requests.post(BASE + 'api.php?a=' + a, json=body, headers=h, **kw)
    return requests.get(BASE + 'api.php?a=' + a, headers=h, **kw)


class Guest:
    def __init__(self, invite, name):
        self.s = requests.Session()
        r = self.s.post(BASE + 'api.php?a=join', json={'invite': invite, 'name': name})
        self.r = r
        d = r.json()
        self.ok = d.get('ok')
        self.sess = d.get('session', '')
        self.id = (d.get('me') or {}).get('id')
        self.v = 0

    def api(self, a, body=None, q='', files=None, data=None, raw=None):
        h = {'X-Session': self.sess}
        url = BASE + 'api.php?a=' + a + q
        if raw is not None:
            return self.s.post(url, data=raw, headers=dict(h, **{'Content-Type': 'application/octet-stream'}))
        if files is not None or data is not None:
            return self.s.post(url, files=files, data=data, headers=h)
        if body is not None:
            return self.s.post(url, json=body, headers=h)
        return self.s.get(url, headers=h)

    def feed(self):
        d = self.api('feed', q='&since=%d' % self.v).json()
        self.v = d['v']
        return d['items']

    def head(self):
        return self.s.get(BASE + 'm/head.json', headers={'Cache-Control': 'no-cache'})

    def upload(self, data, mime, thumb=None, skip=(), corrupt=(), dur=0):
        parts = [data[i:i + CHUNK] for i in range(0, len(data), CHUNK)]
        shas = [hashlib.sha256(p).hexdigest() for p in parts]
        d = self.api('up_init', body={'mime': mime, 'size': len(data), 'part_sha': shas, 'dur': dur}).json()
        if not d.get('ok'):
            return d, None
        uid = d['uid']
        for i, p in enumerate(parts):
            if i in skip:
                continue
            body = (b'X' + p[1:]) if i in corrupt else p
            r = self.api('up_part', q='&uid=%s&i=%d' % (uid, i), raw=body)
            if i in corrupt:
                check('corrupted part is refused (422 part_hash)', r.status_code == 422 and r.json().get('error') == 'part_hash', r.text)
                self.api('up_part', q='&uid=%s&i=%d' % (uid, i), raw=p)
        files = {'thumb': ('t.jpg', thumb, 'image/jpeg')} if thumb else None
        r = self.api('up_done', q='&uid=' + uid, files=files or {'x': ('', b'')}, data={})
        return r.json(), uid


def jpeg(w, h, color=(200, 30, 40), q=85):
    b = io.BytesIO()
    Image.new('RGB', (w, h), color).save(b, 'JPEG', quality=q)
    return b.getvalue()


def main():
    t0 = time.time()
    r = org('org_check')
    check('organiser code accepted', r.json().get('ok'))
    check('wrong organiser code refused', requests.get(BASE + 'api.php?a=org_check', headers={'X-Org': 'ab' * 16}).json().get('ok') is False)
    check('organiser endpoints refuse without code', requests.get(BASE + 'api.php?a=guests').status_code == 401)

    inv = org('inv_new', {'label': 'WhatsApp group'}).json()
    inv2 = org('inv_new', {'label': 'Family'}).json()
    check('invite made', inv.get('ok') and len(inv['token']) == 32)

    bad = requests.post(BASE + 'api.php?a=join', json={'invite': 'f' * 32, 'name': 'Mallory'})
    check('unknown invite refused (403)', bad.status_code == 403)
    a = Guest(inv['token'], 'Anitha')
    b = Guest(inv2['token'], 'Bala')
    check('two phones join', a.ok and b.ok)
    check('distinct sessions', a.sess and b.sess and a.sess != b.sess and a.id != b.id)
    check('session cookie is HttpOnly and path-scoped', 'httponly' in a.r.headers.get('Set-Cookie', '').lower() and '/m/' in a.r.headers.get('Set-Cookie', ''))

    # Unauthorised access
    anon = requests.Session()
    check('feed without session refused (401)', anon.get(BASE + 'api.php?a=feed').status_code == 401)
    check('fake session refused (401)', anon.get(BASE + 'api.php?a=feed', headers={'X-Session': 'a' * 64}).status_code == 401)
    a.api('msg', body={'text': 'hello'})
    check('head.json without cookie refused (403)', anon.get(BASE + 'm/head.json').status_code == 403)
    check('head.json with cookie allowed', a.head().status_code == 200)
    check('media folder listing refused', anon.get(BASE + 'm/').status_code == 403)

    # Chat round trip
    a.feed(); b.feed()
    lat = []
    for i in range(10):
        hv = b.head().json()['v']
        t = time.time()
        a.api('msg', body={'text': 'Merry Christmas %d' % i})
        while b.head().json()['v'] == hv:
            time.sleep(0.02)
        got = b.feed()
        lat.append((time.time() - t) * 1000)
        ok = any(x.get('text') == 'Merry Christmas %d' % i for x in got)
    check('chat round-trip A -> B (10 messages)', ok, lat)
    print('     chat round-trip server latency ms: median %.0f, max %.0f (phones also wait up to the 4 s poll)' % (statistics.median(lat), max(lat)))
    check('empty message refused', a.api('msg', body={'text': '   '}).status_code == 400)

    # Photo upload with integrity
    ph = jpeg(2048, 1536)
    th = jpeg(480, 360)
    d, uid = a.upload(ph, 'image/jpeg', thumb=th, corrupt=(0,))
    check('photo shared after a corrupted part was resent', d.get('ok') and d['item']['kind'] == 'photo', d)
    photo = d['item']
    r = a.s.get(BASE + photo['src'])
    check('photo served to a guest, bytes identical', r.status_code == 200 and r.content == ph)
    check('photo refused without cookie (403)', anon.get(BASE + photo['src']).status_code == 403)
    check('thumbnail served', a.s.get(BASE + photo['thumb']).status_code == 200)
    d2 = a.api('up_done', q='&uid=' + uid, files={'x': ('', b'')}).json()
    check('finishing twice returns the same item (no duplicate)', d2.get('ok') and d2['item']['id'] == photo['id'])
    check('fake JPEG refused', a.upload(b'not a jpeg' * 100, 'image/jpeg')[0].get('error') == 'type')
    check('unknown file type refused', a.upload(b'x' * 100, 'application/pdf')[0].get('error') == 'type')

    # Video upload with a dropped part, then resume
    vid = os.urandom(9 * 1024 * 1024 + 12345)
    parts = [vid[i:i + CHUNK] for i in range(0, len(vid), CHUNK)]
    shas = [hashlib.sha256(p).hexdigest() for p in parts]
    init = b.api('up_init', body={'mime': 'video/mp4', 'size': len(vid), 'part_sha': shas, 'dur': 42}).json()
    uid = init['uid']
    for i in (0, 1, 3):
        b.api('up_part', q='&uid=%s&i=%d' % (uid, i), raw=parts[i])
    st = b.api('up_status', q='&uid=' + uid).json()
    check('resume: server reports parts it already has', st['have'] == [0, 1, 3], st)
    early = b.api('up_done', q='&uid=' + uid, files={'x': ('', b'')})
    check('finish with missing parts refused (409)', early.status_code == 409)
    check('other guest cannot touch this upload', a.api('up_status', q='&uid=' + uid).status_code == 404)
    check('wrong-size part refused', b.api('up_part', q='&uid=%s&i=2' % uid, raw=parts[2][:-1]).status_code == 422)
    for i in st and [2, 4]:
        b.api('up_part', q='&uid=%s&i=%d' % (uid, i), raw=parts[i])
    d = b.api('up_done', q='&uid=' + uid, files={'thumb': ('t.jpg', th, 'image/jpeg')}).json()
    check('video shared after resume', d.get('ok') and d['item']['kind'] == 'video' and d['item']['dur'] == 42, d)
    video = d['item']
    r = b.s.get(BASE + video['src'], headers={'Range': 'bytes=1000-1999'})
    check('video seek (byte range) served by the web server', r.status_code == 206 and r.content == vid[1000:2000])
    check('too-big video refused at start', b.api('up_init', body={'mime': 'video/mp4', 'size': 160 * 1024 * 1024, 'part_sha': ['0' * 64] * 77}).json().get('error') == 'big')
    check('too-long video refused', b.api('up_init', body={'mime': 'video/mp4', 'size': 10, 'part_sha': [hashlib.sha256(b'x').hexdigest()], 'dur': 400}).json().get('error') == 'long')

    # Export with checksums
    ex = org('export').json()
    vrow = next(x for x in ex['items'] if x['id'] == video['id'])
    check('export lists the video with its full SHA-256', vrow['sha256'] == hashlib.sha256(vid).hexdigest())
    prow = next(x for x in ex['items'] if x['id'] == photo['id'])
    check('export lists the photo with its full SHA-256', prow['sha256'] == hashlib.sha256(ph).hexdigest())
    check('export CSV downloads', org('export', None).status_code == 200 and requests.get(BASE + 'api.php?a=export&format=csv', headers={'X-Org': ORG}).text.count('\n') >= 12)
    check('export refused to guests', a.api('export').status_code == 401)
    key = org('export_key', {}).json()['key']
    kh = {'X-Export-Key': key}
    check('backup key can read the export', requests.get(BASE + 'api.php?a=export', headers=kh).json().get('ok'))
    r = requests.get(BASE + 'api.php?a=file&f=' + vrow['file'], headers=dict(kh, Range='bytes=0-2097151'))
    check('backup key can fetch a video in parts (Range)', r.status_code == 206 and r.content == vid[:CHUNK])
    full = b''.join(requests.get(BASE + 'api.php?a=file&f=' + vrow['file'], headers=dict(kh, Range='bytes=%d-%d' % (o, o + 4 * 1024 * 1024 - 1))).content for o in range(0, len(vid), 4 * 1024 * 1024))
    check('ranged backup reassembles to the same SHA-256', hashlib.sha256(full).hexdigest() == vrow['sha256'])
    check('path tricks refused', requests.get(BASE + 'api.php?a=file&f=../room.sqlite', headers=kh).status_code == 404)
    check('old backup key stops after a new one', (org('export_key', {}).json().get('ok') and requests.get(BASE + 'api.php?a=export', headers=kh).status_code == 401))

    # Moderation
    org('item_hide', {'id': photo['id']})
    got = b.feed()
    check('hidden photo disappears from the room', any(x['id'] == photo['id'] and x.get('gone') for x in got), got)
    check('hidden photo file no longer served', a.s.get(BASE + photo['src']).status_code in (403, 404))
    org('item_hide', {'id': photo['id'], 'undo': 1})
    got = b.feed()
    check('restored photo comes back', any(x['id'] == photo['id'] and not x.get('gone') for x in got) and a.s.get(BASE + photo['src']).content == ph)

    # Revocation
    c = Guest(inv2['token'], 'Chandra')
    org('inv_revoke', {'id': inv['id']})
    check('stopped invite refuses new joins', not Guest(inv['token'], 'Late').ok)
    check('stopped invite keeps people already in', a.api('me').status_code == 200)
    b_cookie_before = b.s.cookies.copy()
    org('inv_revoke', {'id': inv2['id'], 'end_sessions': 1})
    check('stop + remove: guests from that link are locked out', b.api('me').status_code == 401 and c.api('me').status_code == 401)
    stale = requests.Session(); stale.cookies = b_cookie_before
    check('locked-out guest\'s old media cookie refused', stale.get(BASE + 'm/head.json').status_code == 403)
    a.api('me')
    check('remaining guest gets the new media cookie', a.head().status_code == 200 and a.s.get(BASE + video['src'], headers={'Range': 'bytes=0-9'}).status_code == 206)
    inv3 = org('inv_new', {'label': 'Door QR'}).json()
    d = Guest(inv3['token'], 'Devi')
    org('guest_remove', {'id': d.id})
    check('removed guest is locked out', d.api('me').status_code == 401)
    org('guest_remove', {'id': d.id, 'undo': 1})
    check('organiser can let a removed guest back in', d.api('me').status_code == 200)

    # Snapshots and recovery copy
    for i in range(55):
        d.api('msg', body={'text': 'snap %d' % i})
    snap = org('db_snapshot')
    check('database copy downloads as SQLite', snap.content[:16] == b'SQLite format 3\x00')
    print('\n%d passed, %d failed in %.1f s' % (len(passed), len(failed), time.time() - t0))

    if LOAD:
        load_test(inv3['token'], LOAD)
    return 1 if failed else 0


def load_test(token, n):
    print('\nLoad: %d guests join, each sends a message and a ~300 KB photo while all poll head.json' % n)
    b = io.BytesIO(); Image.frombytes('RGB', (1600, 1200), os.urandom(1600 * 1200 * 3)).resize((1600, 1200)).save(b, 'JPEG', quality=40); photo = b.getvalue()
    thumb = jpeg(480, 360)
    times = {'join': [], 'msg': [], 'photo': [], 'head': []}
    errors = []

    def one(i):
        try:
            t = time.time(); g = Guest(token, 'Guest %d' % i); times['join'].append(time.time() - t)
            if not g.ok:
                errors.append('join %s' % g.r.status_code); return
            for _ in range(3):
                t = time.time(); r = g.head(); times['head'].append(time.time() - t)
                if r.status_code != 200: errors.append('head %d' % r.status_code)
            t = time.time(); r = g.api('msg', body={'text': 'Hello from guest %d' % i}); times['msg'].append(time.time() - t)
            if r.status_code != 200: errors.append('msg %d' % r.status_code)
            t = time.time(); d, _ = g.upload(photo, 'image/jpeg', thumb=thumb); times['photo'].append(time.time() - t)
            if not d.get('ok'): errors.append('photo %s' % d.get('error'))
            g.feed()
        except Exception as e:
            errors.append(repr(e)[:80])

    t0 = time.time()
    with cf.ThreadPoolExecutor(max_workers=min(n, 60)) as ex:
        list(ex.map(one, range(n)))
    wall = time.time() - t0
    for k, v in times.items():
        if v:
            v = sorted(v)
            print('  %-6s n=%4d  median %5.0f ms  p95 %5.0f ms  max %5.0f ms' % (k, len(v), statistics.median(v) * 1000, v[int(len(v) * .95) - 1] * 1000, v[-1] * 1000))
    print('  %d guests in %.1f s, photo payload %d KB, errors: %d %s' % (n, wall, len(photo) // 1024, len(errors), errors[:5]))
    check('load: no failures with %d concurrent guests' % n, not errors)


if __name__ == '__main__':
    sys.exit(main())
