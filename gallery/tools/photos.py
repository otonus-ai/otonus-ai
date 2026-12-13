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


def pick_clear(items, same=.86, grid=.16, blur=.4):
    """items: [(name, rec, src_path)] in album order. Keeps one photo per look-alike set and leaves out
    clearly blurry ones; returns the kept ids in album order. Look-alike = the middle of the picture
    (where people stand: their clothes and pose, and the spot) has nearly the same colours, compared
    only within one year. Picture likeness only: it does not know who anyone is, so the same couple
    photographed in two different places is NOT caught. Tuned on the 2025 party photos (23 of 23
    look-alike pairs were true repeats)."""
    import numpy as np
    feats = {}
    for n, r, p in items:
        try:
            with Image.open(p) as im:
                im = ImageOps.exif_transpose(im).convert("RGB"); im.thumbnail((256, 256)); w, h = im.size
                c = im.crop((int(w * .3), int(h * .3), int(w * .7), int(h * .9)))
                col = np.asarray(c.resize((8, 12)), float) / 255
                hsv = np.asarray(c.convert("HSV").resize((40, 60)), float).reshape(-1, 3)[:, :2]
                hist = np.histogramdd(hsv, bins=(12, 4), range=((0, 256), (0, 256)))[0].ravel(); hist /= hist.sum()
                k = np.asarray(im.convert("L"), float)
                lap = k[1:-1, 1:-1] * 4 - k[:-2, 1:-1] - k[2:, 1:-1] - k[1:-1, :-2] - k[1:-1, 2:]
                feats[n] = (col, hist, float(lap.var()))
        except Exception:
            pass
    keep = set()
    for y in sorted({n[:4] for n, _, _ in items}):
        ns = [n for n, _, _ in items if n[:4] == y and n in feats]
        if not ns: continue
        med = sorted(feats[n][2] for n in ns)[len(ns) // 2]
        kept = []
        for n in sorted(ns, key=lambda n: -feats[n][2]):  # sharpest first, so the clearest of a set stays
            f = feats[n]
            if f[2] < blur * med: continue
            if any(np.minimum(f[1], feats[m][1]).sum() >= same and abs(f[0] - feats[m][0]).mean() <= grid for m in kept): continue
            kept.append(n)
        keep.update(kept)
    return [r["id"] for n, r, _ in items if n in keep]


def same_picture_groups(paths, bits=5):
    """Groups of files that are the same picture (re-saved, resized or renamed copies): 256-bit difference hash
    of the whole picture within `bits` (re-saved copies differ by 0-4; two shots seconds apart by 6+), same
    orientation. Picture likeness only. Returns lists of indexes."""
    hs = []
    for p in paths:
        try:
            with Image.open(p) as im:
                im = ImageOps.exif_transpose(im); w, h = im.size
                im.draft("L", (256, 256)); g = im.convert("L").resize((17, 16))
                px = list(g.getdata())
                hs.append((sum(1 << k for k in range(256) if px[(k // 16) * 17 + k % 16] > px[(k // 16) * 17 + k % 16 + 1]), w >= h))
        except Exception:
            hs.append(None)
    parent = list(range(len(paths)))
    def root(i):
        while parent[i] != i: parent[i] = parent[parent[i]]; i = parent[i]
        return i
    for i in range(len(hs)):
        if hs[i] is None: continue
        for j in range(i + 1, len(hs)):
            if hs[j] is None or hs[i][1] != hs[j][1]: continue
            if bin(hs[i][0] ^ hs[j][0]).count("1") <= bits: parent[root(j)] = root(i)
    out = {}
    for i in range(len(hs)):
        if hs[i] is not None: out.setdefault(root(i), []).append(i)
    return [g for g in out.values() if len(g) > 1]
