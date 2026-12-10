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
def flatten(src):
    """photos may sit in subfolders (pt1, pt2 ...): bring them up one level; music/ stays as it is"""
    other = {}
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


if cmd == "fetch":
    # album.json: "originals": "<folder>/"  -> that one folder
    #             "years": "<group>/"        -> every <year>/ folder of the group, one section per year
    #                                          ("sectionTitle": "Christmas {year}"), file names get the year in front
    #             "musicFrom": "<group>/music/" -> the slideshow songs (played in file-name order)
    cfg = json.load(open(os.path.join(album_dir, "album.json")))
    B = "r2:otonus-originals/"
    os.makedirs(src, exist_ok=True)
    if cfg.get("originals"):
        rclone("copy", B + cfg["originals"], src, "--transfers", "16", "--fast-list")
        flatten(src)
    if cfg.get("years"):
        groups = {}
        years = sorted(d.strip("/") for d in rclone("lsf", "--dirs-only", B + cfg["years"]).split() if re.fullmatch(r"(19|20)\d\d/", d))
        for y in years:
            yd = os.path.join(src, "_y", y)
            rclone("copy", B + cfg["years"] + y + "/", yd, "--transfers", "16", "--fast-list")
            flatten(yd)
            n = 0
            for f in sorted(os.listdir(yd)):
                if f.lower().endswith(PHOTO):
                    os.replace(os.path.join(yd, f), os.path.join(src, f"{y}-{f}"))
                    groups[f"{y}-{f}".rsplit(".", 1)[0].upper()] = cfg.get("sectionTitle", "{year}").format(year=y); n += 1
            print(f"::notice title={slug}::{y}: {n} photos")
        shutil.rmtree(os.path.join(src, "_y"), ignore_errors=True)
        json.dump(groups, open(os.path.join(src, ".groups.json"), "w"))
    if cfg.get("musicFrom"):
        rclone("copy", B + cfg["musicFrom"], os.path.join(src, "music"), "--include", "*.{mp3,m4a,MP3,M4A}")
elif cmd == "flatten":
    flatten(src)
elif cmd == "report":
    ps = photos(src) if os.path.isdir(src) else []
    size = sum(os.path.getsize(os.path.join(src, p)) for p in ps)
    music = os.listdir(os.path.join(src, "music")) if os.path.isdir(os.path.join(src, "music")) else []
    print(f"::notice title={slug}::{len(ps)} photos ({size / 1e9:.2f} GB), {len(music)} songs in R2 originals")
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
    mdir = os.path.join(src, "music")
    if os.path.isdir(mdir):
        for f in sorted(os.listdir(mdir)):
            shutil.move(os.path.join(mdir, f), os.path.join(work, f))
        cfg["music"] = sorted(f for f in os.listdir(work) if f.lower().endswith((".mp3", ".m4a")))
    json.dump(cfg, open(os.path.join(work, "album.json"), "w"), ensure_ascii=False)
    pw = os.environ["GALLERY_PASSWORD"]
    key = hashlib.pbkdf2_hmac("sha256", pw.encode(), f"otonus-album:{slug}".encode(), 310_000, 32)
    open(os.path.join(work, "album.key"), "w").write(base64.b64encode(key).decode())
