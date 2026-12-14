"""Photos shown at once (before a build): their sender's page put locked copies and a locked record
gallery/<slug>/e/add/<id>.bin in the public bucket. The gallery build makes those photos properly from the originals;
this deletes a record once the LIVE album (the one people see now, on otonus.ai) has that photo or set it aside
("gone": second copies, left out). Only the live album counts, so a photo never disappears in the minutes before a
new build goes live. A record older than 7 days that the album still doesn't have is deleted too, with a warning
naming it (its photo was built under another name, so it would show twice).
Write tickets older than 2 days (otonus-originals <group>/uploads/fast/<slug>/) are deleted.

  python3 gallery/tools/added.py prune <slug> <album.key file> <group>    (needs rclone remote r2:, as in the build)
"""
import base64, datetime, json, os, secrets, subprocess, sys, urllib.request

from cryptography.hazmat.primitives.ciphers.aead import AESGCM

SITE = os.environ.get("GALLERY_SITE", "https://otonus.ai/gallery/")
BUCKET = os.environ.get("GALLERY_PUBLIC_BUCKET", "r2:otonus-gallery")
ORIG = os.environ.get("GALLERY_ORIG_BUCKET", "r2:otonus-originals")
STALE_DAYS = 7


def open_box(key, b):
    return AESGCM(key).decrypt(b[:12], b[12:], None)


def rclone(*a, check=True):
    r = subprocess.run(["rclone", *a, "--retries", "2"], capture_output=True)
    if check and r.returncode:
        sys.exit(f"rclone {a[0]} failed: {r.stderr.decode()[-300:]}")
    return r


def to_delete(records, live, now):
    """records: {id: modified datetime}. Returns (done ids, stale ids) to delete."""
    have = {p["id"] for p in live.get("photos", [])} | set(live.get("gone", []))
    done = sorted(i for i in records if i in have)
    stale = sorted(i for i, t in records.items() if i not in have and (now - t).days >= STALE_DAYS)
    return done, stale


def prune(slug, key_file, group):
    key = base64.b64decode(open(key_file).read().strip())
    pre = f"{BUCKET}/gallery/{slug}/e/add/"
    got = rclone("lsjson", pre, check=False)
    rows = json.loads(got.stdout or b"[]") if not got.returncode else []
    records = {}
    for r in rows:
        n = r.get("Name", "")
        if n.endswith(".bin"):
            records[n[:-4]] = datetime.datetime.fromisoformat(r["ModTime"].replace("Z", "+00:00"))
    if records:
        req = urllib.request.Request(f"{SITE}{slug}/e/album.bin?t={secrets.token_hex(4)}", headers={"user-agent": "otonus-gallery-build"})
        live = json.loads(open_box(key, urllib.request.urlopen(req, timeout=60).read()))
        done, stale = to_delete(records, live, datetime.datetime.now(datetime.timezone.utc))
        for i in done + stale:
            rclone("deletefile", pre + i + ".bin")
        for i in stale:
            print(f"::warning title={slug}::Shown-at-once photo {i} never reached the album under that name in {STALE_DAYS} days; its record was removed (the photo itself is in the originals)")
        print(f"::notice title={slug}::{len(done)} photos shown at once are now in the album; {len(records) - len(done) - len(stale)} still waiting")
    else:
        print(f"::notice title={slug}::No photos waiting to be made properly")
    rclone("delete", f"{ORIG}/{group}/uploads/fast/{slug}/", "--min-age", "2d", check=False)


if __name__ == "__main__" and len(sys.argv) == 5 and sys.argv[1] == "prune":
    prune(sys.argv[2], sys.argv[3], sys.argv[4])
