"""Make web copies of one photo: full (long side 2048 px) and thumb (480 px), WebP, no metadata."""
import re
from datetime import datetime
from PIL import Image, ImageOps

try:  # iPhone HEIC support when pillow-heif is installed
    from pillow_heif import register_heif_opener
    register_heif_opener()
except ImportError:
    pass

FULL, THUMB = 2048, 480
PHOTO_EXT = (".jpg", ".jpeg", ".png", ".webp", ".heic", ".heif")


def photo_id(name: str) -> str:
    base = name.rsplit(".", 1)[0].lower()
    return re.sub(r"[^a-z0-9_-]+", "-", base).strip("-")[:80] or "photo"


def taken_at(im) -> str | None:
    try:
        exif = im.getexif()
        raw = exif.get_ifd(0x8769).get(36867) or exif.get(306)  # DateTimeOriginal, else DateTime
        return datetime.strptime(raw, "%Y:%m:%d %H:%M:%S").isoformat() if raw else None
    except Exception:
        return None


def make_web_copies(src_path: str, full_path: str, thumb_path: str, full=FULL, thumb=THUMB) -> dict:
    with Image.open(src_path) as im:
        when = taken_at(im)
        im = ImageOps.exif_transpose(im).convert("RGB")  # rotate the right way up, drop EXIF/GPS
        big = im.copy()
        big.thumbnail((full, full), Image.LANCZOS)
        big.save(full_path, "WEBP", quality=80, method=5)
        small = im.copy()
        small.thumbnail((thumb, thumb), Image.LANCZOS)
        small.save(thumb_path, "WEBP", quality=72, method=5)
        return {"w": big.width, "h": big.height, "taken": when}



def look(src_path: str):
    """A small fingerprint of the middle of a photo (where the people stand): its light pattern, its
    colours and how sharp it is. Used only to spot repeat shots taken seconds apart; nothing here
    knows or tries to know who is in the photo."""
    import numpy as np
    with Image.open(src_path) as im:
        im = ImageOps.exif_transpose(im).convert("RGB")
        im.thumbnail((256, 256))
        w, h = im.size
        mid = im.crop((int(w * .2), int(h * .15), int(w * .8), int(h * .95)))
        g = np.asarray(mid.convert("L").resize((48, 64)), float)
        shape = (g - g.mean()) / (g.std() + 1e-6)
        colour = np.asarray(mid.resize((24, 32)), float) / 255
        k = np.asarray(mid.convert("L"), float)
        lap = k[1:-1, 1:-1] * 4 - k[:-2, 1:-1] - k[2:, 1:-1] - k[1:-1, :-2] - k[1:-1, 2:]
        return shape, colour, float(lap.var())


def same_moment(dt, a, b):
    """Tuned on the 2025 party photos: misses some repeats rather than hiding a different photo."""
    if dt is None or dt < 0:
        return False
    colour = float(abs(a[1] - b[1]).mean())
    shape = float((a[0] * b[0]).mean())
    return (dt <= 40 and colour <= .10) or (dt <= 12 and colour <= .15 and shape >= .6)


def mark_repeats(items):
    """items: [(taken_iso, src_path, rec)] sorted by time. Shots of one moment (same pose seconds apart)
    form a run; every photo in a run except the sharpest gets rec["alt"] = 1, so the slideshow can play
    one photo per moment. Returns how many were marked."""
    from datetime import datetime
    t = lambda s: datetime.fromisoformat(s).timestamp() if s else None
    runs, cur, prev = [], [], None
    for taken, path, rec in items:
        f, now = look(path), t(taken)
        joined = bool(prev) and now is not None and prev[0] is not None and same_moment(now - prev[0], f, prev[1])
        if not joined and cur:
            runs.append(cur); cur = []
        cur.append((f[2], rec))
        prev = (now, f)
    if cur:
        runs.append(cur)
    n = 0
    for run in runs:
        best = max(run, key=lambda x: x[0])[1]
        for _, rec in run:
            rec.pop("alt", None)
            if rec is not best:
                rec["alt"] = 1; n += 1
    return n
