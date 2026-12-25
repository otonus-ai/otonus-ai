"""The prepare step reads who added each member photo ("m-<hash>" files) from the originals' private metadata.
Runs gallery/tools/r2_album.py fetch against a tiny fake rclone. Run: python3 gallery/tests/test_r2_names.py"""
import json, os, shutil, subprocess, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
FAKE = r'''#!/usr/bin/env python3
import json, os, shutil, sys
R = os.environ["FAKE_R2"]; a = sys.argv[1:]; cmd = a[0]
pos = [x for i, x in enumerate(a[1:]) if not x.startswith("-") and (i == 0 or a[i] not in ("--transfers", "--include", "--retries"))]
p = lambda s: os.path.join(R, s.split(":", 1)[1].split("/", 1)[1]) if s.startswith("r2:") else s
if cmd == "lsf": print("\n".join(d + "/" for d in sorted(os.listdir(p(pos[0]))) if os.path.isdir(os.path.join(p(pos[0]), d))))
elif cmd == "copy": shutil.copytree(p(pos[0]), pos[1], dirs_exist_ok=True, ignore=shutil.ignore_patterns("*.meta"))
elif cmd == "lsjson":
    d = p(pos[0]); out = []
    for n in sorted(os.listdir(d)):
        if n.endswith(".meta") or not n.startswith("m-"): continue
        m = os.path.join(d, n + ".meta")
        out.append({"Name": n, "Metadata": json.load(open(m)) if os.path.exists(m) else {}})
    print(json.dumps(out))
'''


def main():
    d = tempfile.mkdtemp()
    try:
        bin_ = os.path.join(d, "bin"); os.makedirs(bin_); open(os.path.join(bin_, "rclone"), "w").write(FAKE); os.chmod(os.path.join(bin_, "rclone"), 0o755)
        y = os.path.join(d, "r2", "g", "2026"); os.makedirs(y)
        open(os.path.join(y, "m-aaaa.jpg"), "wb").write(b"\xff\xd8\xff1")
        json.dump({"name": "Ann Lee", "file": "IMG_1.jpg", "content-type": "image/jpeg"}, open(os.path.join(y, "m-aaaa.jpg.meta"), "w"))
        open(os.path.join(y, "m-bbbb.jpg"), "wb").write(b"\xff\xd8\xff2")   # no name on it
        open(os.path.join(y, "IMG_9.jpg"), "wb").write(b"\xff\xd8\xff3")    # an old-style file: never named
        alb = os.path.join(d, "albums", "alb"); os.makedirs(alb)
        json.dump({"years": "g/", "sectionTitle": "Holidays {year}"}, open(os.path.join(alb, "album.json"), "w"))
        src = os.path.join(d, "src")
        r = subprocess.run([sys.executable, os.path.join(HERE, "..", "tools", "r2_album.py"), "fetch", alb, src], capture_output=True, text=True,
                           env={**os.environ, "PATH": bin_ + os.pathsep + os.environ["PATH"], "FAKE_R2": os.path.join(d, "r2")})
        assert r.returncode == 0, r.stdout + r.stderr
        by = json.load(open(os.path.join(src, ".by.json")))
        assert by == {"2026-m-aaaa.jpg": "Ann Lee"}, by
        assert sorted(f for f in os.listdir(src) if not f.startswith(".")) == ["2026-IMG_9.jpg", "2026-m-aaaa.jpg", "2026-m-bbbb.jpg"]
        print("r2 names tests passed")
    finally:
        shutil.rmtree(d, ignore_errors=True)


main()
