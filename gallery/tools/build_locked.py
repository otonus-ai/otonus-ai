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
    keep, photos, skip = set(), [], set(cfg.get("skip", []))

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
            h = hashlib.md5(open(p, "rb").read()).hexdigest()
            meta_key = f"meta:{pid}"
            if state.get(f"full-{pid}") != h or meta_key not in state:
                meta = make_web_copies(p, f"{tmp}/f.webp", f"{tmp}/t.webp", full=a.full, thumb=a.thumb)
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
            if n.startswith("0000-"):  # opening picture (poster): first slide of every slideshow, album cover
                rec["opening"] = 1
            photos.append((m.get("taken") or "", n, rec, p))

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

        # videos (album.json "videosFrom", copied next to album.json under videos/): short web-ready .mp4 clips,
        # each locked like the photos; <name>.jpg is its cover. "videoInfo": {"<name>": {"title", "date", "tall"}}.
        # They show in their own Videos section and play one after another; the photo slideshow is unchanged.
        videos, vdir = [], os.path.join(os.path.dirname(a.album), "videos")
        if os.path.isdir(vdir):
            info = cfg.get("videoInfo", {})
            for f in sorted(os.listdir(vdir)):
                if not f.lower().endswith(".mp4"): continue
                base = f.rsplit(".", 1)[0]
                if base in skip: continue
                vid = "v" + hashlib.md5(base.encode()).hexdigest()[:12]
                p = os.path.join(vdir, f)
                put(f"video-{vid}", lambda p=p: open(p, "rb").read(), hashlib.md5(open(p, "rb").read()).hexdigest())
                rec = {"id": vid, **{k: v for k, v in info.get(base, {}).items() if k in ("title", "date", "tall")}}
                cov = os.path.join(vdir, base + ".jpg")
                if os.path.exists(cov):
                    def poster(cov=cov):
                        im = Image.open(cov).convert("RGB"); im.thumbnail((a.thumb * 2, a.thumb * 2), Image.LANCZOS)
                        im.save(f"{tmp}/vp.webp", "WEBP", quality=80); return open(f"{tmp}/vp.webp", "rb").read()
                    put(f"thumb-{vid}", poster, hashlib.md5(open(cov, "rb").read()).hexdigest()); rec["poster"] = 1
                videos.append((info.get(base, {}).get("sort", base), rec))
            # newest first unless album.json "videoOrder": "oldest"
            videos.sort(key=lambda x: x[0], reverse=cfg.get("videoOrder") != "oldest")
            videos = [r for _, r in videos]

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
        got = label_photos([p for _, _, _, p in photos], sets)
        for _, _, r, p in photos:
            if got.get(p) and not r.get("opening"): r["tags"] = got[p]
        tag_order = [n for n in sets if any(n in r.get("tags", []) for _, _, r, _ in photos)]
    # leave out (album.json "leaveOut": {"repeats": true, "labels": ["Decorations"]}): repeat shots of one moment
    # (the sharpest stays) and photos whose MAIN scene label is listed (decorations, empty hall). Nothing is deleted:
    # the list goes to --left-out, and the Cloudflare build moves those originals to <group>/backup/<kind>/.
    lo, left = cfg.get("leaveOut") or {}, []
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
    album.update({"photos": [r for _, _, r in photos], "count": len(photos), "music": music, **({"tags": tag_order} if tag_order else {}),
                  **({"videos": videos} if videos else {})})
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
    print(f"{len(photos)} photos ({reps} repeat shots marked), {len(music)} songs, {len(videos)} videos -> {a.out}")


if __name__ == "__main__":
    main()
