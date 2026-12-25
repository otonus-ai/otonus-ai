"""Build a password-locked album for plain web hosting (otonus.ai/gallery/<slug>/).

Every photo, the album list and the theme art are encrypted (AES-256-GCM) with a random album key.
The album key itself is stored encrypted with a key made from the password (PBKDF2-SHA256), so the
public repo and the web server only ever hold locked files. The page unlocks them in the browser.

  GALLERY_PASSWORD=... python3 build_locked.py --src photos/ --album album.json --key album.key --out ../../public/gallery/<slug>

album.json: {"title", "date", "eyebrow", "cover", "theme": {...}, "art": {"theme-poster": "file.png", ...},
             "groups": {"IMG_1037": "Friends", ...}, "skip": ["IMG_1099"], "music": ["01 song.mp3", ...],
             "keep": ["img_1050"] (never mark as a repeat), "repeats": false (turn repeat marking off),
             "org": "tamils-christmas" (that event's organiser codes can save shared slideshows),
             "share": {"image": "poster.png", "url": "https://otonus.ai/gallery/<slug>/", "title", "text"} (link preview)}
--key keeps the album key between runs (create it once, keep it OUT of the repo) so photos can be added
later without changing the password. Re-running only re-encrypts what changed.
"""
import argparse, base64, hashlib, json, os, secrets, sys, tempfile
from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from cryptography.hazmat.primitives.kdf.pbkdf2 import PBKDF2HMAC
from cryptography.hazmat.primitives import hashes
from PIL import Image
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from photos import PHOTO_EXT, make_web_copies, mark_repeats, photo_id

ITER = 310_000
b64 = lambda b: base64.b64encode(b).decode()


def seal(key: bytes, data: bytes) -> bytes:
    iv = secrets.token_bytes(12)
    return iv + AESGCM(key).encrypt(iv, data, None)


def removed_list(key, slug):
    site = os.environ.get("GALLERY_SITE", "")
    if not site:
        return None
    import urllib.request
    t = hashlib.sha256(key + b"otonus-hearts").hexdigest()
    try:
        req = urllib.request.Request(f"{site}shows.php?a={slug}", headers={"user-agent": "otonus-gallery-build", "x-t": t})
        d = json.loads(urllib.request.urlopen(req, timeout=30).read())
        return [i for i in d.get("hidden", []) if isinstance(i, str)][:5000]
    except Exception as e:
        print(f"::warning title={slug}::Could not read the removed-photos list ({e}); pages use the live list as before")
        return None


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--src", required=True)
    ap.add_argument("--album", required=True)
    ap.add_argument("--key", required=True)
    ap.add_argument("--out", required=True)
    ap.add_argument("--full", type=int, default=1600)
    ap.add_argument("--left-out", default="")
    ap.add_argument("--dupes-out", default="", help="write the hidden second copies (name -> kept name) here")
    ap.add_argument("--thumb", type=int, default=420)
    ap.add_argument("--have", default="", help="file listing the e/*.bin names already online; unchanged photos found there are not redone")
    ap.add_argument("--files", default="", help="optional https base where the e/ folder is also served (e.g. Cloudflare R2)")
    a = ap.parse_args()
    pw = os.environ.get("GALLERY_PASSWORD", "")
    if len(pw) < 10:
        sys.exit("Set GALLERY_PASSWORD (10+ characters).")
    cfg = json.load(open(a.album))
    if os.path.exists(a.key):
        key = base64.b64decode(open(a.key).read().strip())
    else:
        key = secrets.token_bytes(32)
        with open(a.key, "w") as fh:
            fh.write(b64(key))
        os.chmod(a.key, 0o600)
    os.makedirs(f"{a.out}/e", exist_ok=True)

    # previous build: reuse encrypted files whose source has not changed
    state_path = a.key + ".state.json"
    state = json.load(open(state_path)) if os.path.exists(state_path) else {}
    # the record only counts for the same key and sizes; a new password or size redoes every photo
    made_with = hashlib.sha256(key + f"|{a.full}|{a.thumb}".encode()).hexdigest()[:16]
    if state.get("_made_with") != made_with:
        if state:
            print(f"::notice::Key or sizes changed since the last build: every photo is made again")
        state = {k: v for k, v in state.items() if k.startswith("labels:")}
        state["_made_with"] = made_with
    keep, photos, skip = set(), [], set(cfg.get("skip", []))
    md5s, bad = {}, []
    # who added each member photo (the prepare step reads it from the originals' private metadata)
    byf = os.path.join(a.src, ".by.json")
    by = json.load(open(byf)) if os.path.exists(byf) else {}
    # --have: names of the locked files already online (Cloudflare); the build keeps its record (state) there too
    have = set(l.strip() for l in open(a.have) if l.strip()) if a.have else None

    def put(name, data_fn, src_hash):
        """Encrypt one output under e/<name>.bin unless it is unchanged."""
        keep.add(name)
        if state.get(name) == src_hash and os.path.exists(f"{a.out}/e/{name}.bin"):
            return
        with open(f"{a.out}/e/{name}.bin", "wb") as fh:
            fh.write(seal(key, data_fn()))
        state[name] = src_hash

    names = sorted(f for f in os.listdir(a.src) if f.lower().endswith(PHOTO_EXT))
    with tempfile.TemporaryDirectory() as tmp:
        for n in names:
            pid = photo_id(n)
            if pid.upper() in skip or n.rsplit(".", 1)[0] in skip:
                continue
            p = os.path.join(a.src, n)
            h = hashlib.md5(open(p, "rb").read()).hexdigest(); md5s[p] = h
            meta_key = f"meta:{pid}"
            # unchanged photo whose copies are already online (--have): nothing to redo. A copy missing online is
            # always made again, so a lost upload can't leave an empty square.
            online = have is None or {f"full-{pid}.bin", f"thumb-{pid}.bin"} <= have
            if state.get(f"full-{pid}") != h or meta_key not in state or not online:
                state.pop(f"full-{pid}", None); state.pop(f"thumb-{pid}", None)
                # one broken or unreadable photo is left out and named; it never stops the album
                try:
                    meta = make_web_copies(p, f"{tmp}/f.webp", f"{tmp}/t.webp", full=a.full, thumb=a.thumb)
                except Exception as e:
                    state.pop(meta_key, None); bad.append(f"{n} ({type(e).__name__}: {str(e)[:80]})")
                    continue
                state[meta_key] = meta
                put(f"full-{pid}", lambda: open(f"{tmp}/f.webp", "rb").read(), h)
                put(f"thumb-{pid}", lambda: open(f"{tmp}/t.webp", "rb").read(), h)
            else:
                keep.update({f"full-{pid}", f"thumb-{pid}"})
            m = state[meta_key]
            rec = {"id": pid, "w": m["w"], "h": m["h"]}
            g = cfg.get("groups", {}).get(n.rsplit(".", 1)[0].upper())
            if g:
                rec["group"] = g
            if by.get(n):
                rec["by"] = by[n]
            if n.startswith("0000-"):  # opening picture (poster): first slide of every slideshow, album cover
                rec["opening"] = 1
            photos.append((m.get("taken") or "", n, rec, p))

        if bad:
            print(f"::warning title=Photos left out::{len(bad)} photos could not be read and were left out (their originals are untouched): " + "; ".join(bad[:20]))
        # theme art (poster, garland ...): one web copy, kept PNG transparency as WebP
        for aid, file in cfg.get("art", {}).items():
            p = os.path.join(os.path.dirname(a.album), file)
            h = hashlib.md5(open(p, "rb").read()).hexdigest()
            def art(p=p):
                im = Image.open(p)
                im.thumbnail((2000, 2000), Image.LANCZOS)
                out = f"{tmp}/art.webp"
                im.save(out, "WEBP", quality=82, method=5)
                return open(out, "rb").read()
            put(f"full-{aid}", art, h)

        music = []
        for i, file in enumerate(cfg.get("music", [])):
            p = os.path.join(os.path.dirname(a.album), file)
            ext = file.rsplit(".", 1)[1].lower()
            mid = f"song{i + 1}"
            put(f"music-{mid}", lambda p=p: open(p, "rb").read(), hashlib.md5(open(p, "rb").read()).hexdigest())
            music.append({"id": mid, "ext": ext, "title": os.path.basename(file).rsplit(".", 1)[0]})

    # a years album: files are named <year>-..., keep each year together (a phone photo without a date must not jump ahead)
    photos.sort(key=lambda x: (x[1][:4] if cfg.get("years") else "", 0 if x[1][4:7] == "-p-" else 1, x[0], x[1]))  # in a year: picnics ("<year>-p-") before the party
    # repeat shots of one moment (same pose seconds apart): keep the sharpest in the slideshow by default.
    # Judged only by time taken and picture likeness, never by who is in the photo.
    reps = 0 if cfg.get("repeats") is False else mark_repeats([(t, p, r) for t, _, r, p in photos])
    for _, _, r, _ in photos:
        if r["id"] in cfg.get("keep", []): r.pop("alt", None)
    # scene labels (dinner, dancing, couples ...) for browsing and one-kind slideshows; scene only, never faces
    tag_order = []
    if cfg.get("labels"):
        from labels import label_photos, LABELS
        sets = cfg["labels"] if isinstance(cfg["labels"], dict) else LABELS
        # scene names are kept per photo (by its content and the label set), so only new photos go through the model
        sk = hashlib.md5(json.dumps(sets, sort_keys=True).encode()).hexdigest()[:8]
        got = {p: state[f"labels:{sk}:{md5s[p]}"] for _, _, _, p in photos if f"labels:{sk}:{md5s.get(p)}" in state}
        todo = [p for _, _, _, p in photos if p not in got]
        if todo:
            new = label_photos(todo, sets)
            for p, t in new.items(): state[f"labels:{sk}:{md5s[p]}"] = t
            got.update(new)
        print(f"::notice title=Photo labels::{len(todo)} photos labelled now, {len(photos) - len(todo)} from earlier builds")
        for _, _, r, p in photos:
            if got.get(p) and not r.get("opening"): r["tags"] = got[p]
        tag_order = [n for n in sets if any(n in r.get("tags", []) for _, _, r, _ in photos)]
    # leave out (album.json "leaveOut": {"repeats": true, "labels": ["Decorations"]}): repeat shots of one moment
    # (the sharpest stays) and photos whose MAIN scene label is listed (decorations, empty hall). Nothing is deleted:
    # the list goes to --left-out, and the Cloudflare build moves those originals to <group>/backup/<kind>/.
    lo, left, drop = cfg.get("leaveOut") or {}, [], {}
    if lo:
        kept = []
        for t, n, r, p in photos:
            if n.startswith("0000-") or n[4:7] == "-p-":  # opening pictures (posters) and photos shown from another album's folder always stay
                r.pop("alt", None); kept.append((t, n, r, p)); continue
            kind = "repeat shots" if lo.get("repeats") and r.get("alt") else \
                   "decorations and empty hall" if r.get("tags") and r["tags"][0] in lo.get("labels", []) and "_empty" in r["tags"] else ""
            if kind: left.append({"name": n, "kind": kind})
            else: kept.append((t, n, r, p))
        photos = kept
        for r in [x[2] for x in photos]: r.pop("alt", None)
        tag_order = [g for g in tag_order if any(g in x[2].get("tags", []) for x in photos)]
        counts = {}
        for x in left: counts[x["kind"]] = counts.get(x["kind"], 0) + 1
        print(f"::notice title=Left out of the album::{len(photos)} photos kept; " + (", ".join(f"{v} {k}" for k, v in counts.items()) or "none left out"))
    if a.left_out:
        json.dump(left, open(a.left_out, "w"))
    for x in photos:
        if "_empty" in x[2].get("tags", []):
            x[2]["tags"] = [g for g in x[2]["tags"] if g != "_empty"]
            if not x[2]["tags"]: del x[2]["tags"]
    tag_order = [g for g in tag_order if g != "_empty"]
    # album.json "oneCopy": true: the same picture uploaded twice (same photo under two names, or in two sections,
    # e.g. a party photo that also landed in a picnic year) shows once. Kept: the copy in a Holidays year over a
    # picnic year, then the bigger file. Nothing is moved or deleted; every hidden copy is listed in the log.
    if cfg.get("oneCopy"):
        from photos import same_picture_groups
        cands = [(n, r, p) for _, n, r, p in photos if not r.get("opening")]
        drop = {}
        for grp in same_picture_groups([p for _, _, p in cands]):
            items = [cands[i] for i in grp]
            # (named "best", not "keep": "keep" is the set of encrypted files to keep, and reusing the name made
            # every new photo's files get deleted before upload, so new photos showed as empty squares)
            best = max(items, key=lambda x: (x[0][4:7] != "-p-", os.path.getsize(x[2])))
            for x in items:
                if x is not best: drop[x[0]] = best[0]
        photos = [x for x in photos if x[1] not in drop]
        tag_order = [g for g in tag_order if any(g in x[2].get("tags", []) for x in photos)]
        print(f"::notice title=Same picture twice::{len(drop)} second copies hidden (originals untouched); {len(photos)} photos shown")
        for k, (n, kept) in enumerate(sorted(drop.items())):
            print(f"  hidden {n}  (same as {kept})")
        if a.dupes_out: json.dump(drop, open(a.dupes_out, "w"), indent=1)
    # album.json "autoShows": [{"id", "name"}]: a ready slideshow of every year with clear photos only, one per
    # look-alike set (the same people in the same spot, e.g. 4 shots of one speaker or one couple at the backdrop)
    for auto in cfg.get("autoShows", []):
        from photos import pick_clear
        # optional filters: "years": ["2024", "2025"]; "picnics": false (party only) or true (picnics only)
        ids = pick_clear([(n, r, p) for _, n, r, p in photos if not r.get("opening")
                          and (not auto.get("years") or n[:4] in auto["years"])
                          and (not auto.get("tag") or auto["tag"] in r.get("tags", []))
                          and ("picnics" not in auto or (n[4:7] == "-p-" or (n[:4] < "2024")) == bool(auto["picnics"]))])
        cfg.setdefault("shows", []).append({"id": auto["id"], "name": auto["name"], "ids": ids})
        print(f"::notice title=Slideshows::{auto['name']}: {len(ids)} photos (clear, no look-alikes)")
    photos = [(t, n, r) for t, n, r, _ in photos]
    # show items may name a photo by its picture ("dh": 64-bit difference hash) instead of its id, so a show made
    # from one copy of the photos (e.g. Google Drive) still finds them after they are re-uploaded under other names
    if any("dh" in i for sh in cfg.get("shows", []) for i in sh.get("items", [])):
        def dh(path):
            im = Image.open(path); im.draft("L", (160, 160)); im = im.convert("L").resize((9, 8))
            px = list(im.getdata()); return sum(1 << k for k in range(64) if px[(k // 8) * 9 + k % 8] > px[(k // 8) * 9 + k % 8 + 1])
        hs = []
        for _, n, r in photos:
            try: hs.append((dh(os.path.join(a.src, n)), r["id"]))
            except Exception: pass
        miss = 0
        for sh in cfg["shows"]:
            for i in sh["items"]:
                if "dh" in i:
                    h = int(i.pop("dh"), 16); best = min(hs, key=lambda x: bin(x[0] ^ h).count("1")) if hs else None
                    if best and bin(best[0] ^ h).count("1") <= 8: i["id"] = best[1]
                    else: miss += 1
            sh["items"] = [i for i in sh["items"] if "id" in i or "card" in i]
        print(f"::notice title=Slideshows::matched show pictures by look; {miss} not found")
    album = {k: cfg[k] for k in ("title", "date", "eyebrow", "cover", "theme", "note", "closing", "live", "liveUntil", "shows") if k in cfg}
    # "gone": photos this build did not show (second copies, left out), so a photo an organiser's page added
    # at once (added.bin) is not shown again once the build has judged it
    gone = sorted({photo_id(n) for n in drop} | {photo_id(x["name"]) for x in left})
    album.update({"photos": [r for _, _, r in photos], "count": len(photos), "music": music, **({"tags": tag_order} if tag_order else {}),
                  **({"gone": gone} if gone else {})})
    # the organisers' "Remove from album" list as it is now: pages use it when the live list can't be loaded,
    # so a removed photo never comes back because of a failed request
    hidden = removed_list(key, os.path.basename(os.path.normpath(a.out)))
    if hidden is not None:
        album["hidden"] = hidden
    with open(f"{a.out}/e/album.bin", "wb") as fh:
        fh.write(seal(key, json.dumps(album, separators=(",", ":")).encode()))

    # the album key, locked with the password
    salt = secrets.token_bytes(16)
    kdf = PBKDF2HMAC(algorithm=hashes.SHA256(), length=32, salt=salt, iterations=ITER)
    wrapped = seal(kdf.derive(pw.encode()), key)
    with open(f"{a.out}/lock.json", "w") as fh:
        heart = hashlib.sha256(hashlib.sha256(key + b"otonus-hearts").hexdigest().encode()).hexdigest()
        json.dump({"v": 1, "kdf": "PBKDF2-SHA256", "iter": ITER, "salt": b64(salt), "key": b64(wrapped), "heart": heart,
                   "title": cfg.get("lockTitle", "Private album"), **({"org": cfg["org"]} if cfg.get("org") else {})}, fh)

    for f in os.listdir(f"{a.out}/e"):
        if f.endswith(".bin") and f != "album.bin" and f[:-4] not in keep:
            os.remove(f"{a.out}/e/{f}")
            state.pop(f[:-4], None)
    with open(state_path, "w") as fh:
        json.dump(state, fh)
    # every file the album needs (checked online after the upload, beside the key, never in the public folder)
    with open(a.key + ".needed", "w") as fh:
        fh.write("".join(f"{s_}-{r['id']}.bin\n" for _, _, r in photos for s_ in ("full", "thumb")))
    # the page: the shared gallery page, switched to locked mode, assets from ../assets/
    # album.json "page": settings for the page itself (hideTags, hideShowsBefore ...)
    here = os.path.dirname(os.path.abspath(__file__))
    page = open(os.path.join(here, "..", "web", "index.html")).read()
    page = page.replace('src="assets/', 'src="../assets/').replace("<script>", "<script>window.GALLERY=" + json.dumps({"locked": True, **({"files": a.files} if a.files else {}), **cfg.get("page", {})}) + ";</script>\n<script>", 1)
    page = page.replace("<title>Otonus Gallery</title>", f"<title>{cfg.get('lockTitle', 'Private album')} · Otonus</title>", 1)
    # link preview for WhatsApp etc.: a picture that is NOT private (the album's poster, never a guest photo)
    share = cfg.get("share")
    if share:
        import html
        im = Image.open(os.path.join(os.path.dirname(a.album), share["image"])).convert("RGB")
        r = 1200 / 630
        w, h = im.size
        box = (0, int((h - w / r) / 2), w, int((h + w / r) / 2)) if w / h < r else (int((w - h * r) / 2), 0, int((w + h * r) / 2), h)
        im.crop(box).resize((1200, 630), Image.LANCZOS).save(f"{a.out}/og.jpg", "JPEG", quality=84, optimize=True)
        url = share["url"].rstrip("/") + "/"
        e = lambda x: html.escape(x, quote=True)
        tags = (f'<meta property="og:type" content="website">\n<meta property="og:title" content="{e(share.get("title", cfg.get("lockTitle", "")))}">\n'
                + (f'<meta property="og:description" content="{e(share["text"])}">\n' if share.get("text") else "")
                + f'<meta property="og:image" content="{url}og.jpg?v={hashlib.md5(open(f"{a.out}/og.jpg", "rb").read()).hexdigest()[:8]}">\n'
                + f'<meta property="og:image:width" content="1200">\n<meta property="og:image:height" content="630">\n<meta property="og:url" content="{url}">\n'
                + '<meta name="twitter:card" content="summary_large_image">\n')
        page = page.replace("<title>", tags + "<title>", 1)
    with open(f"{a.out}/index.html", "w") as fh:
        fh.write(page)
    print(f"{len(photos)} photos ({reps} repeat shots marked), {len(music)} songs -> {a.out}")


if __name__ == "__main__":
    main()
