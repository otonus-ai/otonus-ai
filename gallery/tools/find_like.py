"""Read-only: find the album photos that look like given pictures (16x16 dHash), print their ids. Nothing is changed.
  GALLERY_PASSWORD=... python3 find_like.py <slug> <hexhash> [...]"""
import hashlib, io, json, os, sys, urllib.request
import numpy as np
from PIL import Image
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

slug, refs = sys.argv[1], [int(h, 16) for h in sys.argv[2:]]
pw = os.environ["GALLERY_PASSWORD"].strip().lower()
key = hashlib.pbkdf2_hmac("sha256", pw.encode(), f"otonus-album:{slug}".encode(), 310_000, 32)
get = lambda u: urllib.request.urlopen(urllib.request.Request(u, headers={"user-agent": "otonus-gallery-build"}), timeout=60).read()
box = lambda b: AESGCM(key).decrypt(b[:12], b[12:], None)
album = json.loads(box(get(f"https://otonus.ai/gallery/{slug}/e/album.bin")))
files = os.environ.get("FILES_URL", "https://pub-4e20e57207aa4499b4835c72000132fb.r2.dev")


def dh(im, n=16):
    g = np.asarray(im.convert("L").resize((n + 1, n), Image.LANCZOS), dtype=np.int16)
    return int("".join("1" if b else "0" for b in (g[:, 1:] > g[:, :-1]).flatten()), 2)


best = {i: [] for i in range(len(refs))}
for p in album["photos"]:
    try:
        h = dh(Image.open(io.BytesIO(box(get(f"{files}/gallery/{slug}/e/thumb-{p['id']}.bin")))))
    except Exception as e:
        print(f"skip {p['id']}: {e}"); continue
    for i, r in enumerate(refs):
        best[i].append((bin(h ^ r).count("1"), p["id"], p.get("group", "")))
for i in best:
    for d, pid, g in sorted(best[i])[:4]:
        print(f"::notice title={slug} ref {i}::{d:3d} bits  {pid}  [{g}]")
