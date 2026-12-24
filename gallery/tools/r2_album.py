"""Run by .github/workflows/gallery-r2-build.yml: prepare one album that lives in Cloudflare R2.
  report <album_dir> <src_dir>          -> print counts as GitHub notices
  prepare <album_dir> <src_dir> <work>  -> work/album.json (+art, music list) and work/album.key
The album key is made from the password and the album name (PBKDF2), so no key has to be stored:
the same password always gives the same key, and a new password re-locks everything."""
import hashlib, json, os, re, shutil, sys, base64
PHOTO = (".jpg", ".jpeg", ".png", ".webp", ".heic", ".heif")

def photos(src):
    return sorted(f for f in os.listdir(src) if f.lower().endswith(PHOTO))

cmd, album_dir, src = sys.argv[1], sys.argv[2], sys.argv[3]
slug = os.path.basename(os.path.normpath(album_dir))
def flatten(src, origin=None, prefix=""):
    """photos may sit in subfolders (pt1, pt2 ...): bring them up one level; music/ stays as it is.
    origin (dict): file name here -> its path in R2 (prefix + path inside the folder), so left-out photos can be moved to backup/"""
    other = {}
    if origin is not None:
        for f in os.listdir(src):
            if f.lower().endswith(PHOTO): origin[f] = prefix + f
    for root, dirs, files in os.walk(src, topdown=False):
        rel = os.path.relpath(root, src)
        if rel == "." or rel.split(os.sep)[0] in ("music", "_y"):
            continue
        for f in files:
            if not f.lower().endswith(PHOTO):
                ext = f.rsplit(".", 1)[-1].lower(); other[ext] = other.get(ext, 0) + 1; continue
            dest = os.path.join(src, f)
            if os.path.exists(dest):
                dest = os.path.join(src, rel.replace(os.sep, "-") + "-" + f)
            os.replace(os.path.join(root, f), dest)
            if origin is not None: origin[os.path.basename(dest)] = prefix + rel.replace(os.sep, "/") + "/" + f
    for f in os.listdir(src):
        if os.path.isfile(os.path.join(src, f)) and not f.lower().endswith(PHOTO) and not f.startswith("."):
            ext = f.rsplit(".", 1)[-1].lower(); other[ext] = other.get(ext, 0) + 1
    if other:
        print(f"::notice title={slug}::Not photos, left out: " + ", ".join(f"{n} .{e}" for e, n in sorted(other.items())))


def rclone(*args):
    import subprocess
    r = subprocess.run(["rclone", *args, "--retries", "2"], capture_output=True, text=True)
    if r.returncode:
        raise SystemExit(f"::error title={slug}::rclone {args[0]} failed: {r.stderr.strip()[-200:]}")
    return r.stdout


def year_title(cfg, y):
    """section title of a year: "sectionTitleUpTo": {"2023": "Gatherings {year}"} gives years up to 2023 their own title"""
    for up, t in sorted(cfg.get("sectionTitleUpTo", {}).items()):
        if int(y) <= int(up):
            return t.format(year=y)
    return cfg.get("sectionTitle", "{year}").format(year=y)


def old_name(path):
    """reads the words on a poster (tesseract, if installed) and returns an old name it carries, else "" """
    import shutil as sh, subprocess
    if not sh.which("tesseract"):
        return ""
    t = subprocess.run(["tesseract", path, "-", "--psm", "11"], capture_output=True, text=True).stdout.lower()
    t = re.sub(r"[^a-z]", "", t)
    return next((w for w in ("christmas", "xmas", "hitachi") if w in t), "")


if cmd == "fetch":
    # album.json: "originals": "<folder>/"  -> that one folder
    #             "years": "<group>/"        -> every <year>/ folder of the group, one section per year
    #                                          ("sectionTitle": "Christmas {year}"), file names get the year in front
    #             "musicFrom": "<group>/music/" -> the slideshow songs (played in file-name order)
    cfg = json.load(open(os.path.join(album_dir, "album.json")))
    B = "r2:otonus-originals/"
    origin = {}
    os.makedirs(src, exist_ok=True)
    if cfg.get("originals"):
        rclone("copy", B + cfg["originals"], src, "--transfers", "16", "--fast-list")
        flatten(src, origin, cfg["originals"])
    if cfg.get("years"):
        groups = {}
        # "years": "<group>/" plus "moreYears": [{"root": "<group>/picnic/", "title": "Picnic {year}", "tag": "p"}]:
        # every <year>/ folder of each root becomes a section; file names get "<year>-" (+ "<tag>-") in front
        roots = [{"root": cfg["years"], "title": None, "tag": ""}] + cfg.get("moreYears", [])
        for R in roots:
            root, tag = R["root"], (R.get("tag") + "-") if R.get("tag") else ""
            years = sorted(d.strip("/") for d in rclone("lsf", "--dirs-only", B + root).split() if re.fullmatch(r"(19|20)\d\d/", d))
            for y in years:
                yd = os.path.join(src, "_y", tag + y)
                rclone("copy", B + root + y + "/", yd, "--transfers", "16", "--fast-list")
                os.makedirs(yd, exist_ok=True)
                o = {}; flatten(yd, o, root + y + "/")
                n = 0
                for f in sorted(os.listdir(yd)):
                    if f.lower().endswith(PHOTO):
                        nm = f"{y}-{tag}{f}"
                        os.replace(os.path.join(yd, f), os.path.join(src, nm)); origin[nm] = o.get(f, root + y + "/" + f)
                        groups[nm.rsplit(".", 1)[0].upper()] = R["title"].format(year=y) if R["title"] else year_title(cfg, y); n += 1
                print(f"::notice title={slug}::{root}{y}: {n} photos")
        shutil.rmtree(os.path.join(src, "_y"), ignore_errors=True)
        json.dump(groups, open(os.path.join(src, ".groups.json"), "w"))
    if cfg.get("opening"):
        # "opening": "<group>/posters/": these pictures open the album and the slideshow (section "openingTitle"),
        # named 0000-... so they sort first; never left out as repeats or decorations
        od = os.path.join(src, "_o")
        os.makedirs(od, exist_ok=True)
        rclone("copy", B + cfg["opening"], od, "--transfers", "8")
        o = {}; flatten(od, o, cfg["opening"])
        gj = os.path.join(src, ".groups.json")
        groups = json.load(open(gj)) if os.path.exists(gj) else {}
        n = 0
        # "openingArt": pictures kept with the album in the repo (e.g. the current poster) come first;
        # "openingMatch": only posters from R2 whose file name holds this word (e.g. "holiday") are used
        for f in cfg.get("openingArt", []):
            shutil.copy(os.path.join(album_dir, f), os.path.join(src, f"0000-0-{f}"))
            groups[f"0000-0-{f}".rsplit(".", 1)[0].upper()] = cfg.get("openingTitle", "Posters"); n += 1
            print(f"::notice title={slug}::Opening picture {n}: {f} (kept with the album)")
        for f in sorted(os.listdir(od)):
            om = cfg.get("openingMatch"); om = [om] if isinstance(om, str) else (om or [])  # one word or a list of words
            if om and not any(w in re.sub(r"[^a-z]", "", o.get(f, f).lower()) for w in om):
                continue
            if f.lower().endswith(PHOTO):
                low = re.sub(r"[^a-z]", "", o.get(f, f).lower())  # the file name counts too (tesseract misses fancy lettering)
                bad = next((w for w in ("christmas", "xmas", "hitachi") if w in low), "") or ("" if "holiday" in low else old_name(os.path.join(od, f)))  # a name with "Holidays" is trusted
                if bad:  # an old poster (says "Christmas" or the old company name): never opens an album
                    print(f"::warning title={slug}::Poster {o.get(f, f)} left out: it says {bad}"); continue
                print(f"::notice title={slug}::Opening picture {n + 1}: {o.get(f, f)}")
                os.replace(os.path.join(od, f), os.path.join(src, f"0000-{f}")); origin[f"0000-{f}"] = o.get(f, cfg["opening"] + f)
                groups[f"0000-{f}".rsplit(".", 1)[0].upper()] = cfg.get("openingTitle", "Posters"); n += 1
        shutil.rmtree(od, ignore_errors=True)
        json.dump(groups, open(gj, "w"))
        print(f"::notice title={slug}::Opening pictures: {n}")
    json.dump(origin, open(os.path.join(src, ".origin.json"), "w"))
    if cfg.get("musicFrom"):
        rclone("copy", B + cfg["musicFrom"], os.path.join(src, "music"), "--include", "*.{mp3,m4a,MP3,M4A}")
    if cfg.get("videosFrom"):
        # "videosFrom": "<group>/videos/": short web-ready clips (.mp4, with an optional <name>.jpg cover) for the album's Videos section
        rclone("copy", B + cfg["videosFrom"], os.path.join(src, "videos"), "--include", "*.{mp4,MP4,jpg,JPG}", "--transfers", "16")
elif cmd == "flatten":
    flatten(src)
elif cmd == "report":
    ps = photos(src) if os.path.isdir(src) else []
    size = sum(os.path.getsize(os.path.join(src, p)) for p in ps)
    music = os.listdir(os.path.join(src, "music")) if os.path.isdir(os.path.join(src, "music")) else []
    vids = [f for f in os.listdir(os.path.join(src, "videos")) if f.lower().endswith(".mp4")] if os.path.isdir(os.path.join(src, "videos")) else []
    print(f"::notice title={slug}::{len(ps)} photos ({size / 1e9:.2f} GB), {len(music)} songs, {len(vids)} videos in R2 originals")
elif cmd == "backup":
    # move the photos the build left out (repeat shots, decorations / empty hall) to <group>/backup/<kind>/ in R2.
    # Nothing is deleted; each move is logged in <group>/backup/moved.txt (from -> to) so it can be put back.
    left = json.load(open(sys.argv[4])) if os.path.exists(sys.argv[4]) else []
    origin = json.load(open(os.path.join(src, ".origin.json"))) if os.path.exists(os.path.join(src, ".origin.json")) else {}
    B, log, n = "r2:otonus-originals/", [], 0
    import datetime
    stamp = datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%d %H:%M UTC")
    for x in left:
        frm = origin.get(x["name"])
        if not frm or "/backup/" in frm: continue
        group, rest = frm.split("/", 1)
        to = f"{group}/backup/{x['kind']}/{rest}"
        rclone("moveto", B + frm, B + to); log.append(f"{stamp}\t{frm}\t->\t{to}"); n += 1
    if log:
        group = log[0].split("\t")[1].split("/", 1)[0]
        old = os.path.join(src, ".moved-old.txt")
        try: open(old, "w").write(rclone("cat", B + group + "/backup/moved.txt"))
        except SystemExit: open(old, "w").write("")
        open(old, "a").write("\n".join(log) + "\n")
        rclone("copyto", old, B + group + "/backup/moved.txt")
    print(f"::notice title={slug}::Moved {n} left-out photos to backup/ in Cloudflare (nothing deleted; list in backup/moved.txt)")
elif cmd == "pwcheck":
    # "samePasswordAs": "<other album slug>": build only if this password opens that album too (one password for all)
    cfg = json.load(open(os.path.join(album_dir, "album.json")))
    other = cfg.get("samePasswordAs")
    if other:
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
        L = json.load(open(os.path.join("public/gallery", other, "lock.json")))
        k = hashlib.pbkdf2_hmac("sha256", os.environ["GALLERY_PASSWORD"].encode(), base64.b64decode(L["salt"]), L["iter"], 32)
        w = base64.b64decode(L["key"])
        try:
            AESGCM(k).decrypt(w[:12], w[12:], None)
        except Exception:
            print(f"::warning title={slug}::Not built: its password secret does not open {other} yet (one password for all albums). Set the secret to that album's password first.")
            sys.exit(1)
elif cmd == "seal":
    from cryptography.hazmat.primitives.ciphers.aead import AESGCM
    song = sys.argv[3]
    k = hashlib.pbkdf2_hmac("sha256", os.environ["GALLERY_PASSWORD"].encode(), f"otonus-song:{slug}".encode(), 310_000, 32)
    iv = os.urandom(12)
    open(os.path.join(album_dir, os.path.basename(song) + ".sealed"), "wb").write(iv + AESGCM(k).encrypt(iv, open(song, "rb").read(), None))
elif cmd == "prepare":
    work = sys.argv[4]
    cfg = json.load(open(os.path.join(album_dir, "album.json")))
    os.makedirs(work, exist_ok=True)
    for f in cfg.get("art", {}).values():
        shutil.copy(os.path.join(album_dir, f), os.path.join(work, os.path.basename(f)))
    cfg["art"] = {k: os.path.basename(v) for k, v in cfg.get("art", {}).items()}
    gj = os.path.join(src, ".groups.json")
    if os.path.exists(gj):  # one section per year
        cfg["groups"] = {**json.load(open(gj)), **cfg.get("groups", {})}
    if cfg.get("share"):
        shutil.copy(os.path.join(album_dir, cfg["share"]["image"]), os.path.join(work, "share.jpg"))
        cfg["share"]["image"] = "share.jpg"
    vdir = os.path.join(src, "videos")
    if os.path.isdir(vdir):  # clips go to the build as they are (already web-ready)
        shutil.move(vdir, os.path.join(work, "videos"))
    mdir = os.path.join(src, "music")
    if os.path.isdir(mdir):
        for f in sorted(os.listdir(mdir)):
            shutil.move(os.path.join(mdir, f), os.path.join(work, f))
        cfg["music"] = sorted(f for f in os.listdir(work) if f.lower().endswith((".mp3", ".m4a")))
    pw = os.environ["GALLERY_PASSWORD"]
    # "sealedMusic": songs kept in the (public) repo locked with the album password (AES-GCM, key from
    # PBKDF2(password, "otonus-song:<slug>")); they play first. Made with: r2_album.py seal <album_dir> <song>
    sealed = []
    for f in cfg.get("sealedMusic", []):
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
        k = hashlib.pbkdf2_hmac("sha256", pw.encode(), f"otonus-song:{slug}".encode(), 310_000, 32)
        b = open(os.path.join(album_dir, f), "rb").read()
        name = f[:-len(".sealed")] if f.endswith(".sealed") else f
        open(os.path.join(work, name), "wb").write(AESGCM(k).decrypt(b[:12], b[12:], None)); sealed.append(name)
    if sealed:
        cfg["music"] = sealed + [m for m in cfg.get("music", []) if m not in sealed]
    json.dump(cfg, open(os.path.join(work, "album.json"), "w"), ensure_ascii=False)
    key = hashlib.pbkdf2_hmac("sha256", pw.encode(), f"otonus-album:{slug}".encode(), 310_000, 32)
    open(os.path.join(work, "album.key"), "w").write(base64.b64encode(key).decode())
