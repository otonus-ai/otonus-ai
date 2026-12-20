"""Build twice on the same photos: the second build redoes nothing that is already online, redoes any photo whose
copies are missing online (the "empty square" bug), keeps every new photo's files for upload, and lists hidden
second copies as "gone". Run: python3 gallery/tests/test_build_incremental.py"""
import base64, json, os, shutil, subprocess, sys, tempfile

from PIL import Image
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

HERE = os.path.dirname(os.path.abspath(__file__))
TOOLS = os.path.join(HERE, "..", "tools")
sys.path.insert(0, TOOLS)
from added import to_delete  # noqa: E402


def photo(path, colour, size=(800, 600), dot=None):
    im = Image.new("RGB", size, colour)
    for x in range(0, size[0], 40):  # some texture so photos are not all alike
        for y in range(0, size[1], 40):
            im.putpixel((x, y), (255 - colour[0], 255 - colour[1], 255 - colour[2]))
    if dot:
        for x in range(dot[0], dot[0] + 120):
            for y in range(dot[1], dot[1] + 120):
                im.putpixel((x, y), (250, 250, 250))
    im.save(path, "JPEG", quality=90)


def build(d, have=None):
    args = [sys.executable, os.path.join(TOOLS, "build_locked.py"), "--src", f"{d}/src", "--album", f"{d}/album.json",
            "--key", f"{d}/album.key", "--out", f"{d}/out"]
    if have is not None:
        open(f"{d}/have", "w").write("\n".join(have)); args += ["--have", f"{d}/have"]
    r = subprocess.run(args, capture_output=True, text=True, env={**os.environ, "GALLERY_PASSWORD": "testpass123"})
    assert r.returncode == 0, r.stdout + r.stderr
    made = sorted(f for f in os.listdir(f"{d}/out/e") if f != "album.bin")
    return made, r.stdout


def album(d):
    key = base64.b64decode(open(f"{d}/album.key").read().strip())
    b = open(f"{d}/out/e/album.bin", "rb").read()
    return json.loads(AESGCM(key).decrypt(b[:12], b[12:], None))


def extra_checks(d):
    """a broken photo and an iPhone HEIC in the album: the build finishes, shows the HEIC, names the broken one;
    member names ride along; the removed-photos list is baked in; the list of needed files is written"""
    import http.server, threading
    import pillow_heif
    shutil.rmtree(f"{d}/out", ignore_errors=True)
    open(f"{d}/src/2026-broken.jpg", "wb").write(b"\xff\xd8\xff\xe0 not really a photo")
    pillow_heif.from_pillow(Image.new("RGB", (640, 480), (200, 120, 40))).save(f"{d}/src/2026-m-0123456789abcdef0123.heic")
    json.dump({"2026-m-0123456789abcdef0123.heic": "Ann Lee"}, open(f"{d}/src/.by.json", "w"))
    key = base64.b64decode(open(f"{d}/album.key").read().strip())
    import hashlib
    tok = hashlib.sha256(key + b"otonus-hearts").hexdigest()
    seen = {}
    class H(http.server.BaseHTTPRequestHandler):
        def do_GET(self):
            seen["t"] = self.headers.get("x-t"); seen["path"] = self.path
            body = json.dumps({"hidden": ["2025-a"]}).encode()
            self.send_response(200); self.send_header("content-type", "application/json"); self.end_headers(); self.wfile.write(body)
        def log_message(self, *a): pass
    srv = http.server.HTTPServer(("127.0.0.1", 0), H); threading.Thread(target=srv.serve_forever, daemon=True).start()
    os.environ["GALLERY_SITE"] = f"http://127.0.0.1:{srv.server_port}/"
    try:
        made, log = build(d)
    finally:
        srv.shutdown(); os.environ.pop("GALLERY_SITE")
    a = album(d)
    ids = {p["id"]: p for p in a["photos"]}
    assert "2026-m-0123456789abcdef0123" in ids and ids["2026-m-0123456789abcdef0123"].get("by") == "Ann Lee", ids
    assert "2026-broken" not in ids and "could not be read" in log and "2026-broken.jpg" in log, log
    assert a.get("hidden") == ["2025-a"] and seen["t"] == tok and "t=" not in seen["path"], (a.get("hidden"), seen)
    needed = open(f"{d}/album.key.needed").read().split()
    assert "full-2026-m-0123456789abcdef0123.bin" in needed and len(needed) == 2 * len(a["photos"])
    os.remove(f"{d}/src/2026-broken.jpg")


def main():
    d = tempfile.mkdtemp()
    try:
        os.makedirs(f"{d}/src")
        photo(f"{d}/src/2025-a.jpg", (200, 30, 30), dot=(100, 100))
        photo(f"{d}/src/2025-b.jpg", (30, 160, 60), dot=(500, 300))
        photo(f"{d}/src/2026-c.jpg", (30, 60, 200), dot=(300, 50))
        groups = {"2025-A": "Holidays 2025", "2025-B": "Holidays 2025", "2026-C": "Holidays 2026"}
        json.dump({"title": "T", "years": "g/", "groups": groups, "oneCopy": True}, open(f"{d}/album.json", "w"))
        made1, _ = build(d, have=[])
        assert len(made1) == 6, made1                      # 3 photos x (full + thumb), made and kept for upload
        online = made1[:]
        shutil.rmtree(f"{d}/out/e"); os.makedirs(f"{d}/out/e")  # like the Cloudflare build: uploaded, then removed here
        made2, _ = build(d, have=online)
        assert made2 == [], made2                          # nothing redone
        online.remove("thumb-2026-c.bin")                  # a copy that never made it online
        made3, _ = build(d, have=online)
        assert made3 == ["full-2026-c.bin", "thumb-2026-c.bin"], made3
        shutil.copy(f"{d}/src/2025-a.jpg", f"{d}/src/2026-copy-of-a.jpg")  # the same picture uploaded again
        groups["2026-COPY-OF-A"] = "Holidays 2026"; json.dump({"title": "T", "years": "g/", "groups": groups, "oneCopy": True}, open(f"{d}/album.json", "w"))
        build(d, have=online + made3)
        a = album(d)
        ids = [p["id"] for p in a["photos"]]
        assert len(ids) == 3 and len(a.get("gone", [])) == 1, (ids, a.get("gone"))
        # records of photos shown at once: deleted only once the live album has them or set them aside; never for age
        recs = ["2026-c", a["gone"][0], "2026-new", "2026-old-but-not-built"]
        assert to_delete(recs, a) == sorted(["2026-c", a["gone"][0]])
        # a new password (new key) must redo every photo, even though the old files are online
        all_online = sorted(set(online + made3 + ["full-2026-copy-of-a.bin", "thumb-2026-copy-of-a.bin"]))
        shutil.rmtree(f"{d}/out/e"); os.makedirs(f"{d}/out/e")
        made5, out5 = build(d, have=all_online)
        assert made5 == [], made5
        open(f"{d}/album.key", "w").write(base64.b64encode(os.urandom(32)).decode())
        shutil.rmtree(f"{d}/out/e"); os.makedirs(f"{d}/out/e")
        made6, out6 = build(d, have=all_online)
        assert len(made6) == 8 and "every photo is made again" in out6, (made6, out6)
        extra_checks(d)
        print("build incremental tests passed")
    finally:
        shutil.rmtree(d, ignore_errors=True)


main()
