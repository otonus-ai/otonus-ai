"""Refresh the page of already-built albums with the current gallery/web/index.html, keeping each
album's own settings (window.GALLERY line, title, link-preview tags). No photos are touched.
  python3 gallery/tools/repage.py public/gallery/<slug> [...]"""
import os, re, sys

here = os.path.dirname(os.path.abspath(__file__))
tpl = open(os.path.join(here, "..", "web", "index.html")).read()
for d in sys.argv[1:]:
    old = open(os.path.join(d, "index.html")).read()
    cfg = re.search(r"<script>window\.GALLERY=.*?;</script>\n", old).group(0)
    title = re.search(r"<title>.*?</title>", old).group(0)
    meta = "".join(re.findall(r'<meta (?:property="og:[^"]+"|name="twitter:card")[^>]*>\n', old))
    page = tpl.replace('src="assets/', 'src="../assets/').replace("<script>", cfg + "<script>", 1)
    page = page.replace("<title>Otonus Gallery</title>", meta + title, 1)
    open(os.path.join(d, "index.html"), "w").write(page)
    print("refreshed", d)
