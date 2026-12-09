"""Run: python3 gallery/tests/test_sync.py  (needs Pillow). Uses a fake rclone on local folders."""
import json, os, subprocess, sys, tempfile
from PIL import Image
HERE = os.path.dirname(os.path.abspath(__file__))
TOOLS = os.path.join(HERE, "..", "tools")

def run(env, *extra):
    r = subprocess.run([sys.executable, "sync.py", *extra], cwd=TOOLS, env=env, capture_output=True, text=True)
    assert r.returncode == 0, r.stderr
    return r.stdout

with tempfile.TemporaryDirectory() as t:
    drive, r2 = os.path.join(t, "drive"), os.path.join(t, "r2")
    album = os.path.join(drive, "Christmas Party 2025")
    os.makedirs(album); os.makedirs(os.path.join(drive, "_skip me")); os.makedirs(r2)
    for i, size in enumerate([(4000, 3000), (3000, 4000), (800, 600)]):
        Image.new("RGB", size, (40 * i, 120, 200)).save(os.path.join(album, f"IMG_{i}.JPG"))
    open(os.path.join(album, "video.mp4"), "wb").write(b"x")
    env = {**os.environ, "PATH": os.path.join(HERE, "fakebin") + os.pathsep + os.environ["PATH"], "FAKE_DRIVE": drive, "FAKE_R2": r2}

    out = run(env)
    assert "3 new/changed" in out and "1 non-photo" in out, out
    slug = "christmas-party-2025"
    a = json.load(open(os.path.join(r2, "gallery", slug, "album.json")))
    assert a["count"] == 3 and a["title"] == "Christmas Party 2025"
    assert max(a["photos"][0]["w"], a["photos"][0]["h"]) == 2048
    assert {p["id"] for p in a["photos"]} == {"img_0", "img_1", "img_2"}
    im = Image.open(os.path.join(r2, "gallery", slug, "thumb", "img_1.webp"))
    assert max(im.size) == 480 and im.format == "WEBP"
    reg = json.load(open(os.path.join(r2, "_private", "albums.json")))
    assert len(reg[slug]["code"]) >= 22 and reg[slug]["code"] not in out, "code must never be printed"
    assert not os.path.exists(os.path.join(r2, "gallery", "skip-me"))

    out = run(env)  # nothing changed -> nothing downloaded
    assert "0 new/changed, 0 removed" in out, out
    code = json.load(open(os.path.join(r2, "_private", "albums.json")))[slug]["code"]

    os.remove(os.path.join(album, "IMG_2.JPG"))
    Image.new("RGB", (500, 500), (1, 2, 3)).save(os.path.join(album, "IMG_0.JPG"))  # changed
    out = run(env)
    assert "1 new/changed, 1 removed" in out, out
    a = json.load(open(os.path.join(r2, "gallery", slug, "album.json")))
    assert a["count"] == 2 and not os.path.exists(os.path.join(r2, "gallery", slug, "full", "img_2.webp"))
    assert json.load(open(os.path.join(r2, "_private", "albums.json")))[slug]["code"] == code, "link stays the same"

    # songs in the album's Music folder: copied in file-name order, removed when deleted in Drive
    mus = os.path.join(album, "Music"); os.makedirs(mus)
    open(os.path.join(mus, "02 Our Song.mp3"), "wb").write(b"ID3two")
    open(os.path.join(mus, "01 Opening.m4a"), "wb").write(b"one")
    open(os.path.join(mus, "notes.txt"), "w").write("x")
    run(env)
    a = json.load(open(os.path.join(r2, "gallery", slug, "album.json")))
    assert [m["title"] for m in a["music"]] == ["01 Opening", "02 Our Song"], a["music"]
    assert a["music"][1] == {"id": "02-our-song", "ext": "mp3", "title": "02 Our Song"}
    assert open(os.path.join(r2, "gallery", slug, "music", "02-our-song.mp3"), "rb").read() == b"ID3two"
    os.remove(os.path.join(mus, "01 Opening.m4a"))
    run(env)
    a = json.load(open(os.path.join(r2, "gallery", slug, "album.json")))
    assert [m["id"] for m in a["music"]] == ["02-our-song"]
    assert not os.path.exists(os.path.join(r2, "gallery", slug, "music", "01-opening.m4a"))

    out = run(env, "--dry-run")
    assert "0 new/changed" in out
print("sync tests passed")
