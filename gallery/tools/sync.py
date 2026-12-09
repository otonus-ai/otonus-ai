#!/usr/bin/env python3
"""Otonus Gallery sync: Google Drive folders -> small fast copies in Cloudflare R2.

Each subfolder of the Drive root folder is one album. Only new or changed photos are downloaded
(compared by Drive file id + md5), photos deleted from Drive are removed from the album.
Needs rclone with two remotes configured by the workflow: `drive:` (service account, read-only,
root_folder_id = the "Otonus Gallery" folder) and `r2:` (S3 API, R2 token for the bucket).
Never prints album links/codes: this repo and its Action logs are public.
"""
import json, os, re, secrets, subprocess, sys, tempfile, concurrent.futures as cf
from photos import PHOTO_EXT, make_web_copies, photo_id

MUSIC_DIR = "Music"
AUDIO_TYPES = {"mp3": "audio/mpeg", "m4a": "audio/mp4", "aac": "audio/aac", "ogg": "audio/ogg", "opus": "audio/ogg"}
AUDIO_EXT = tuple("." + e for e in AUDIO_TYPES)

BUCKET = os.environ.get("R2_BUCKET", "otonus-gallery")
DRY = "--dry-run" in sys.argv
ONLY = next((a.split("=", 1)[1] for a in sys.argv if a.startswith("--only=")), None)


def rclone(*args, capture=True, check=True):
    r = subprocess.run(["rclone", *args], capture_output=capture, text=True)
    if check and r.returncode != 0:
        raise RuntimeError(f"rclone {args[0]} failed: {r.stderr.strip()[:500]}")
    return r.stdout if capture else ""


def r2_json(key, default):
    r = subprocess.run(["rclone", "cat", f"r2:{BUCKET}/{key}"], capture_output=True, text=True)
    return json.loads(r.stdout) if r.returncode == 0 and r.stdout.strip() else default


def r2_put_json(key, data):
    with tempfile.NamedTemporaryFile("w", suffix=".json", delete=False) as f:
        json.dump(data, f, indent=1)
    if not DRY:
        rclone("copyto", f.name, f"r2:{BUCKET}/{key}", "--header-upload", "Content-Type: application/json")
    os.unlink(f.name)


def slugify(name):
    return re.sub(r"[^a-z0-9]+", "-", name.lower()).strip("-")[:60] or "album"


def _work(job):
    src, out, fid, f, pid, md5 = job
    meta = make_web_copies(os.path.join(src, f["Name"]), f"{out}/full/{pid}.webp", f"{out}/thumb/{pid}.webp")
    return fid, {"id": pid, "md5": md5, "name": f["Name"], **meta}


def sync_music(folder, slug, known):
    """Songs for the slideshow: the album's "Music" subfolder in Drive, played in file-name order.
    Copied as they are (no re-encoding); changed files are re-copied, removed ones deleted."""
    out = rclone("lsjson", f"drive:{folder}/{MUSIC_DIR}", "--files-only", "--hash", "--no-mimetype", check=False)
    try:
        files = [f for f in json.loads(out or "[]") if f["Name"].lower().endswith(AUDIO_EXT)]
    except ValueError:
        files = []
    seen, used = set(), {v["id"] for v in known.values()}
    for f in files:
        md5 = (f.get("Hashes") or {}).get("md5")
        ext = f["Name"].rsplit(".", 1)[1].lower()
        old = known.get(f["ID"])
        seen.add(f["ID"])
        if old and old["md5"] == md5:
            old["name"] = f["Name"]
            continue
        tid = old["id"] if old else photo_id(f["Name"])
        if not old and tid in used:
            tid = f"{tid}-{f['ID'][-6:].lower()}"
        used.add(tid)
        print(f"[{slug}] song: {f['Name']}")
        if not DRY:
            rclone("copyto", f"drive:{folder}/{MUSIC_DIR}/{f['Name']}", f"r2:{BUCKET}/gallery/{slug}/music/{tid}.{ext}",
                   "--header-upload", f"Content-Type: {AUDIO_TYPES[ext]}", capture=False)
        known[f["ID"]] = {"id": tid, "ext": ext, "md5": md5, "name": f["Name"]}
    for fid in [k for k in known if k not in seen]:
        gone = known.pop(fid)
        if not DRY:
            rclone("deletefile", f"r2:{BUCKET}/gallery/{slug}/music/{gone['id']}.{gone['ext']}", check=False)
    return [{"id": v["id"], "ext": v["ext"], "title": v["name"].rsplit(".", 1)[0]}
            for v in sorted(known.values(), key=lambda v: v["name"].lower())]


def sync_album(folder, registry):
    slug = slugify(folder)
    files = json.loads(rclone("lsjson", f"drive:{folder}", "--files-only", "--hash", "--no-mimetype"))
    photos = {f["ID"]: f for f in files if f["Name"].lower().endswith(PHOTO_EXT)}
    skipped = [f["Name"] for f in files if not f["Name"].lower().endswith(PHOTO_EXT)]
    manifest = r2_json(f"_private/{slug}/manifest.json", {"files": {}})
    known = manifest["files"]

    # stable, unique photo ids
    used = {v["id"] for k, v in known.items() if k in photos}
    todo = []
    for fid, f in photos.items():
        md5 = (f.get("Hashes") or {}).get("md5")
        old = known.get(fid)
        if old and old.get("md5") == md5:
            continue
        pid = old["id"] if old else photo_id(f["Name"])
        if not old and pid in used:
            pid = f"{pid}-{fid[-6:].lower()}"
        used.add(pid)
        todo.append((fid, f, pid, md5))
    gone = [fid for fid in known if fid not in photos]
    print(f"[{slug}] {len(photos)} photos in Drive: {len(todo)} new/changed, {len(gone)} removed, {len(skipped)} non-photo files skipped")
    if DRY:
        return slug

    with tempfile.TemporaryDirectory() as tmp:
        src, out = os.path.join(tmp, "src"), os.path.join(tmp, "out")
        for d in (src, f"{out}/full", f"{out}/thumb"):
            os.makedirs(d, exist_ok=True)
        if todo:
            # download by name list; rclone does the transfers in parallel
            lst = os.path.join(tmp, "files.txt")
            with open(lst, "w") as fh:
                fh.write("\n".join(f["Name"] for _, f, _, _ in todo))
            rclone("copy", f"drive:{folder}", src, "--files-from", lst, "--transfers", "8", capture=False)

            jobs = [(src, out, *item) for item in todo]
            with cf.ProcessPoolExecutor() as ex:
                for fid, rec in ex.map(_work, jobs):
                    known[fid] = rec
            rclone("copy", out, f"r2:{BUCKET}/gallery/{slug}", "--transfers", "16",
                   "--header-upload", "Content-Type: image/webp", capture=False)
        for fid in gone:
            pid = known.pop(fid)["id"]
            for size in ("full", "thumb"):
                rclone("deletefile", f"r2:{BUCKET}/gallery/{slug}/{size}/{pid}.webp", check=False)

    recs = sorted(known.values(), key=lambda r: (r.get("taken") or "", r["name"]))
    album = r2_json(f"gallery/{slug}/album.json", {})
    album.update({"title": album.get("title") or folder, "count": len(recs),
                  "photos": [{"id": r["id"], "w": r["w"], "h": r["h"]} for r in recs]})
    if recs and not album.get("date"):
        album["date"] = (recs[0].get("taken") or "")[:10] or None
    album["music"] = sync_music(folder, slug, manifest.setdefault("music", {}))
    if album.get("cover") not in {r["id"] for r in recs}:
        album["cover"] = recs[0]["id"] if recs else None
    r2_put_json(f"_private/{slug}/manifest.json", {"folder": folder, "files": known, "music": manifest["music"]})
    r2_put_json(f"gallery/{slug}/album.json", album)
    if slug not in registry:
        registry[slug] = {"code": secrets.token_urlsafe(18), "title": folder, "created": album.get("date")}
        print(f"[{slug}] new album registered (link is shown on the admin page, not here)")
    return slug


def main():
    folders = [d.rstrip("/") for d in rclone("lsf", "drive:", "--dirs-only").splitlines()]
    folders = [d for d in folders if not d.startswith("_") and (not ONLY or slugify(d) == ONLY)]
    registry = r2_json("_private/albums.json", {})
    before = json.dumps(registry, sort_keys=True)
    for folder in folders:
        sync_album(folder, registry)
    if json.dumps(registry, sort_keys=True) != before:
        # re-read just before writing so an admin change made during the sync is not lost
        latest = r2_json("_private/albums.json", {})
        for slug, a in registry.items():
            latest.setdefault(slug, a)
        r2_put_json("_private/albums.json", latest)
    print(f"done: {len(folders)} album folder(s)")


if __name__ == "__main__":
    main()
