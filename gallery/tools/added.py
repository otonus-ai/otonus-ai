"""Photos shown at once (before a build): their sender's page put locked copies and a record marker
gallery/<slug>/e/add/<id>.bin in the public bucket. The gallery build makes those photos properly from the originals;
this deletes a record only once the LIVE album (the one people see now, on otonus.ai) has that photo or set it aside
("gone": second copies, left out). There is no age limit: a record whose photo isn't built yet stays shown however long
that takes (ids come from the photo's bytes, so the build always gives it the same id).
Write tickets older than 2 days (otonus-originals <group>/uploads/fast/<slug>/) are deleted.

  python3 gallery/tools/added.py prune <slug> <album.key file> <group>    (needs rclone remote r2:, as in the build)
"""
import base64, json, os, secrets, subprocess, sys, urllib.request

from cryptography.hazmat.primitives.ciphers.aead import AESGCM

SITE = os.environ.get("GALLERY_SITE", "https://otonus.ai/gallery/")
BUCKET = os.environ.get("GALLERY_PUBLIC_BUCKET", "r2:otonus-gallery")
ORIG = os.environ.get("GALLERY_ORIG_BUCKET", "r2:otonus-originals")


def open_box(key, b):
    return AESGCM(key).decrypt(b[:12], b[12:], None)


def rclone(*a, check=True):
    r = subprocess.run(["rclone", *a, "--retries", "2"], capture_output=True)
    if check and r.returncode:
        sys.exit(f"rclone {a[0]} failed: {r.stderr.decode()[-300:]}")
    return r


def to_delete(records, live):
    """records: ids waiting. Returns the ids the live album now has (or set aside), whose records can go."""
    have = {p["id"] for p in live.get("photos", [])} | set(live.get("gone", []))
    return sorted(i for i in records if i in have)


def prune(slug, key_file, group):
    key = base64.b64decode(open(key_file).read().strip())
    pre = f"{BUCKET}/gallery/{slug}/e/add/"
    got = rclone("lsjson", pre, check=False)
    rows = json.loads(got.stdout or b"[]") if not got.returncode else []
    records = [r["Name"][:-4] for r in rows if r.get("Name", "").endswith(".bin")]
    if records:
        req = urllib.request.Request(f"{SITE}{slug}/e/album.bin?t={secrets.token_hex(4)}", headers={"user-agent": "otonus-gallery-build"})
        live = json.loads(open_box(key, urllib.request.urlopen(req, timeout=60).read()))
        done = to_delete(records, live)
        for i in done:
            rclone("deletefile", pre + i + ".bin")
        print(f"::notice title={slug}::{len(done)} photos shown at once are now in the album; {len(records) - len(done)} still waiting for a build")
    else:
        print(f"::notice title={slug}::No photos waiting to be made properly")
    rclone("delete", f"{ORIG}/{group}/uploads/fast/{slug}/", "--min-age", "2d", check=False)


if __name__ == "__main__" and len(sys.argv) == 5 and sys.argv[1] == "prune":
    prune(sys.argv[2], sys.argv[3], sys.argv[4])
