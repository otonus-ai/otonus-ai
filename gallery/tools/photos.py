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
