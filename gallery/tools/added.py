"""Photos an organiser's page added at once (gallery/<slug>/e/added.bin in the public bucket, locked with the album key).
The gallery build makes those photos properly from the originals; this takes them off the list once the LIVE album
(the one people see now, on otonus.ai) has them, or once the build decided not to show them ("gone": second copies,
left out). Only the live album counts, so a photo never disappears in the minutes before a new build goes live.

  python3 gallery/tools/added.py prune <slug> <album.key file>     (needs rclone remote r2:, as in the build)
"""
import base64, hashlib, json, os, secrets, subprocess, sys, tempfile, urllib.request

from cryptography.hazmat.primitives.ciphers.aead import AESGCM

SITE = os.environ.get("GALLERY_SITE", "https://otonus.ai/gallery/")
BUCKET = os.environ.get("GALLERY_PUBLIC_BUCKET", "r2:otonus-gallery")


def open_box(key, b):
    return AESGCM(key).decrypt(b[:12], b[12:], None)


def seal(key, data):
    iv = secrets.token_bytes(12)
    return iv + AESGCM(key).encrypt(iv, data, None)


def rclone(*a, check=True):
    r = subprocess.run(["rclone", *a, "--retries", "2"], capture_output=True)
    if check and r.returncode:
        sys.exit(f"rclone {a[0]} failed: {r.stderr.decode()[-300:]}")
    return r


def keep_list(added, live):
    """The added photos the live album does not have yet and did not set aside."""
    done = {p["id"] for p in live.get("photos", [])} | set(live.get("gone", []))
    return [p for p in added.get("photos", []) if p.get("id") not in done]


def prune(slug, key_file):
    key = base64.b64decode(open(key_file).read().strip())
    path = f"{BUCKET}/gallery/{slug}/e/added.bin"
    got = rclone("cat", path, check=False)
    if got.returncode or not got.stdout:
        return print(f"::notice title={slug}::No photos waiting on the added-at-once list")
    raw = got.stdout
    added = json.loads(open_box(key, raw))
    req = urllib.request.Request(f"{SITE}{slug}/e/album.bin?t={secrets.token_hex(4)}", headers={"user-agent": "otonus-gallery-build"})
    live = json.loads(open_box(key, urllib.request.urlopen(req, timeout=60).read()))
    keep = keep_list(added, live)
    if len(keep) == len(added.get("photos", [])):
        return print(f"::notice title={slug}::{len(keep)} photos on the added-at-once list, none in the live album yet")
    # someone may have added photos since we read the list: then leave it for the next build
    now = rclone("cat", path, check=False).stdout
    if hashlib.md5(now).digest() != hashlib.md5(raw).digest():
        return print(f"::notice title={slug}::The added-at-once list changed while checking; left as is")
    if keep:
        with tempfile.NamedTemporaryFile(delete=False) as fh:
            fh.write(seal(key, json.dumps({**added, "photos": keep}, separators=(",", ":")).encode()))
        rclone("copyto", fh.name, path, "--header-upload", "Cache-Control: no-cache")
        os.remove(fh.name)
    else:
        rclone("deletefile", path)
    print(f"::notice title={slug}::{len(added['photos']) - len(keep)} photos added at once are now in the album; {len(keep)} still waiting")


if __name__ == "__main__" and len(sys.argv) == 4 and sys.argv[1] == "prune":
    prune(sys.argv[2], sys.argv[3])
