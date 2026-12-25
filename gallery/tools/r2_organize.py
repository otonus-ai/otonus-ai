"""Sort a group's inbox (downloaded to a local folder) into a clean layout. Prints one move per line:
  <path inside inbox>\t<new path inside the group>
Photos go to <year>/ by the date the camera wrote (EXIF), else a year in their folder or file name,
else undated/. Songs go to music/, videos to videos/, anything else to other/. Names that would clash
get the inbox folder name in front. Nothing here looks at who is in a photo."""
import os, re, subprocess, sys, tempfile
from PIL import Image

PHOTO = (".jpg", ".jpeg", ".png", ".webp", ".heic", ".heif")
AUDIO = (".mp3", ".m4a", ".aac", ".wav", ".ogg", ".flac")
VIDEO = (".mp4", ".mov", ".m4v", ".avi", ".mkv", ".3gp", ".webm")
try:
    from pillow_heif import register_heif_opener
    register_heif_opener()
except ImportError:
    pass


def year_of(path, rel):
    # an inbox folder named for a party, like "Holidays 2026" (where approved member photos go), decides the year:
    # a guest's phone photo taken earlier must still land in that party's year
    m = re.match(r"(?i)holidays\s+((?:19|20)\d\d)/", rel)
    if m:
        return m.group(1)
    try:
        with Image.open(path) as im:
            ex = im.getexif()
            raw = ex.get_ifd(0x8769).get(36867) or ex.get(306)
            if raw and re.match(r"(19|20)\d\d:", raw):
                return raw[:4]
    except Exception:
        pass
    # no camera date: the LAST year named in the path wins (2024/2025/x.jpg is a 2025 photo)
    ys = re.findall(r"(?<!\d)(20[0-4]\d|19[89]\d)(?!\d)", rel) or re.findall(r"(?<!\d)(20[0-4]\d)(?:0[1-9]|1[0-2])[0-3]\d", rel)
    return ys[-1] if ys else "undated"  # second form: WhatsApp / phone names like IMG-20251213-WA0001


def event_of(rel, events):
    """an inbox folder named like an event (e.g. "Picnic photos") keeps its photos apart: <event>/<year>/"""
    folders = os.path.dirname(rel).lower()
    for ev, words in (events or {}).items():
        if any(w in folders for w in words):
            return ev
    return ""


def plan(inbox, existing, events=None):
    taken, out = set(existing), []
    for root, _, files in os.walk(inbox):
        for f in sorted(files):
            p = os.path.join(root, f)
            rel = os.path.relpath(p, inbox)
            low = f.lower()
            if low.endswith(PHOTO):
                ev = event_of(rel, events)
                folder = f"{ev}/{year_of(p, rel)}" if ev else year_of(p, rel)
            elif low.endswith(AUDIO):
                folder = "music"
            elif low.endswith(VIDEO):
                folder = "videos"
            elif f.startswith(".") or low in ("thumbs.db", "desktop.ini"):
                continue
            else:
                folder = "other"
            dest = f"{folder}/{f}"
            if dest in taken:
                dest = f"{folder}/{os.path.dirname(rel).replace(os.sep, '-') or 'inbox'}-{f}"
            n = 2
            while dest in taken:
                base, ext = os.path.splitext(f); dest = f"{folder}/{base}-{n}{ext}"; n += 1
            taken.add(dest)
            out.append((rel, dest))
    return out


def taken_day(head, name):
    """YYYY-MM-DD from the camera date in the first bytes of a photo, else from a date in the file name, else "" """
    import io
    try:
        ex = Image.open(io.BytesIO(head)).getexif()
        d = (ex.get_ifd(0x8769).get(36867) or ex.get(306) or "").strip()
        if re.match(r"(19|20)\d\d:\d\d:\d\d", d):
            return d[:10].replace(":", "-")
    except Exception:
        pass
    m = re.search(r"(?<!\d)(20[0-4]\d)(0[1-9]|1[0-2])([0-3]\d)(?!\d)", name)
    return f"{m.group(1)}-{m.group(2)}-{m.group(3)}" if m else ""


def split_out(bucket, g, so):
    import datetime, time
    to, log, touched = so["to"].strip("/"), [], set()
    years = [d.strip("/") for d in rclone("lsf", "--dirs-only", f"{bucket}/{g}/", check=False).split() if re.fullmatch(r"(19|20)\d\d/", d)]
    for y in years:
        if int(y) <= int(so["upToYear"]):
            for f in rclone("lsf", "-R", "--files-only", f"{bucket}/{g}/{y}/", check=False).splitlines():
                log.append((f"{g}/{y}/{f}", f"{g}/{to}/{y}/{f}"))
            rclone("move", f"{bucket}/{g}/{y}/", f"{bucket}/{g}/{to}/{y}/", "--transfers", "16", "--fast-list")
            touched |= {y, to}
    for y in so.get("partyYears", []):
        files = [f for f in rclone("lsf", "-R", "--files-only", f"{bucket}/{g}/{y}/", check=False).splitlines() if f.lower().endswith(PHOTO)]
        days = {}
        for f in files:
            head = subprocess.run(["rclone", "cat", "--count", "196608", f"{bucket}/{g}/{y}/{f}"], capture_output=True).stdout
            days[f] = taken_day(head, os.path.basename(f))
        count = {}
        for d in days.values():
            if d: count[d] = count.get(d, 0) + 1
        if not count:
            continue
        party = max(count, key=count.get)
        p0 = datetime.date.fromisoformat(party)
        keep = {(p0 + datetime.timedelta(days=k)).isoformat() for k in range(-1, 8)}  # photos shared in the week after the party stay
        go = [f for f, d in days.items() if d and d not in keep]
        print(f"::notice title={g} {y}::Party night {party} ({count[party]} photos) and the week after stay in {y}/; {len(go)} photos from other days move to {to}/{y}/; {sum(1 for d in days.values() if not d)} without a date stay")
        for f in go:
            rclone("moveto", f"{bucket}/{g}/{y}/{f}", f"{bucket}/{g}/{to}/{y}/{f}")
            log.append((f"{g}/{y}/{f}", f"{g}/{to}/{y}/{f}"))
        if go: touched |= {y, to}
    stamp = time.strftime("%Y-%m-%d %H:%M UTC", time.gmtime())
    old = rclone("cat", f"{bucket}/{g}/{to}/moved-in.txt", check=False)
    with tempfile.NamedTemporaryFile("w", delete=False, suffix=".txt") as fh:
        fh.write(old + "".join(f"{stamp}\t{a}\t->\t{b}\n" for a, b in log)); tmpf = fh.name
    rclone("copyto", tmpf, f"{bucket}/{g}/{to}/moved-in.txt")
    print(f"::notice title={g}::Moved {len(log)} picnic photos into {g}/{to}/ (nothing deleted; list in {to}/moved-in.txt)")
    return touched


def rclone(*args, check=True):
    import subprocess
    r = subprocess.run(["rclone", *args, "--retries", "2"], capture_output=True, text=True)
    if check and r.returncode:
        raise RuntimeError(r.stderr.strip()[-300:])
    return r.stdout


def run(config, changed_file, bucket="r2:otonus-originals"):
    """For every group in gallery/r2-groups.json: move old top-level folders in ("legacy"), then sort the
    group's inbox/. Writes the names of groups that changed, one per line, to changed_file."""
    import json, tempfile
    changed = []
    for g, opt in json.load(open(config))["groups"].items():
        moved, touched = 0, set()
        for old, new in opt.get("legacy", {}).items():
            if rclone("lsf", "-R", "--files-only", f"{bucket}/{old}", check=False).strip():
                rclone("move", f"{bucket}/{old}", f"{bucket}/{g}/{new}", "--transfers", "16", "--fast-list")
                print(f"::notice title={g}::Moved {old} to {g}/{new}"); moved += 1; touched.add(new.strip("/").split("/")[0])
        # one-time re-sort of a folder by date (e.g. a 2025 folder made inside 2024/): it goes back through the inbox
        for folder in opt.get("resort", []):
            mark = f"{bucket}/{g}/.resorted-{folder.strip('/').replace('/', '-')}"
            if not rclone("lsf", mark, check=False).strip():
                rclone("move", f"{bucket}/{g}/{folder}", f"{bucket}/{g}/inbox/{folder}", "--transfers", "16", "--fast-list")
                rclone("touch", mark)
                print(f"::notice title={g}::Re-sorting {folder} by date taken")
        # one-time split (r2-groups "splitOut"): picnic photos that were sorted into year folders move to <to>/<year>/.
        # Years up to "upToYear" move whole; in each "partyYears" folder the busiest day (the party night), the day before
        # and the week after stay, other dated photos move, undated ones stay. Every move is logged in <to>/moved-in.txt.
        so = opt.get("splitOut")
        if so and not rclone("lsf", f"{bucket}/{g}/{so['marker']}", check=False).strip():
            touched |= split_out(bucket, g, so); moved += 1
            rclone("touch", f"{bucket}/{g}/{so['marker']}")
        # things dropped in the wrong place go through the inbox too (moved, never deleted):
        # "adoptRoot": files and folders at the top of the bucket (not a group, not a legacy folder),
        # and loose files or unknown folders at the top of the group (e.g. tamils-in-railway/IMG_1.jpg, tamils-in-railway/Posters/)
        cfgs = json.load(open(config))["groups"]
        loose = []
        if opt.get("adoptRoot"):
            for e in rclone("lsf", f"{bucket}/", check=False).splitlines():
                # "_..." folders (_private, _state) are the system's own: never sorted
                if e and e.rstrip("/") not in cfgs and e not in opt.get("legacy", {}) and not e.startswith((".", "_")):
                    loose.append((f"{bucket}/{e}", e))
        known = {"inbox", "music", "videos", "other", "undated", "backup", "uploads", *opt.get("events", {})}  # uploads/ = members' photos waiting for an organiser (upload worker)
        for e in rclone("lsf", f"{bucket}/{g}/", check=False).splitlines():
            n = e.rstrip("/")
            if e and not e.startswith((".", "_")) and n not in known and not re.fullmatch(r"(19|20)\d\d", n):
                loose.append((f"{bucket}/{g}/{e}", e))
        for src, e in loose:
            if e.endswith("/"):
                rclone("move", src, f"{bucket}/{g}/inbox/{e}", "--transfers", "16", "--fast-list")
            else:
                rclone("moveto", src, f"{bucket}/{g}/inbox/{e}")
        if loose:
            print(f"::notice title={g}::Found {len(loose)} files or folders outside the inbox; sorting them now: " + ", ".join(e for _, e in loose[:40]) + (" ..." if len(loose) > 40 else ""))
        files = [l for l in rclone("lsf", "-R", "--files-only", f"{bucket}/{g}/inbox/", check=False).splitlines() if l and not os.path.basename(l).startswith(".")]
        if not rclone("lsf", f"{bucket}/{g}/inbox/.keep", check=False).strip():
            rclone("touch", f"{bucket}/{g}/inbox/.keep", check=False)  # so the empty inbox shows in Cloudflare
        if files:
            with tempfile.TemporaryDirectory() as tmp:
                rclone("copy", f"{bucket}/{g}/inbox/", tmp, "--transfers", "16", "--exclude", ".keep")
                existing = [l for l in rclone("lsf", "-R", "--files-only", f"{bucket}/{g}/", "--exclude", "inbox/**").splitlines() if l]
                steps = plan(tmp, existing, opt.get("events"))
            for a, b in steps:
                rclone("moveto", f"{bucket}/{g}/inbox/{a}", f"{bucket}/{g}/{b}")
            where = {}
            for _, b in steps:
                where[b.split("/")[0]] = where.get(b.split("/")[0], 0) + 1; touched.add(b.split("/")[0])
            print(f"::notice title={g} inbox::Sorted {len(steps)} files: " + ", ".join(f"{n} to {k}/" for k, n in sorted(where.items())))
            moved += len(steps)
        if moved:  # the group, and each folder in it that got files (so only those albums rebuild)
            changed += [g] + [f"{g}/{t}" for t in sorted(touched)]
    for g in json.load(open(config))["groups"]:  # what is where now (folder: files)
        count = {}
        for l in rclone("lsf", "-R", "--files-only", f"{bucket}/{g}/", check=False).splitlines():
            d = "/".join(l.split("/")[:-1][:3]) or "(top)"
            count[d] = count.get(d, 0) + 1
        print(f"::notice title={g} folders::" + ", ".join(f"{d}: {n}" for d, n in sorted(count.items())))
    open(changed_file, "w").write("".join(f"{g}\n" for g in changed))


if __name__ == "__main__" and sys.argv[1] == "run":  # python3 r2_organize.py run gallery/r2-groups.json /tmp/changed
    run(sys.argv[2], sys.argv[3])
elif __name__ == "__main__":
    inbox, existing_list = sys.argv[1], sys.argv[2]
    existing = [l.strip() for l in open(existing_list) if l.strip()] if os.path.exists(existing_list) else []
    for a, b in plan(inbox, existing):
        print(f"{a}\t{b}")
