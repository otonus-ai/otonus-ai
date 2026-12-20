# End-to-end test of members adding photos (fake upload service + fake Cloudflare, real page in Chromium)

Needs a built test album (password `testpass123`) at `$SITE/rep2/` with `e/album.bin`, its key in `album.key`, and
Playwright. The paths are set for the sandbox where it was run (`/tmp/e3`); copy this folder there.

    node srv.mjs &      # site on :8301 (with stand-ins for shows.php / hearts.php), upload service + public bucket on :8192
    node t.js           # 19 checks: members at once, same photo twice, names, 600 waiting photos, remove all from one person,
                        # removed list failing to load, close/reopen, service down, picture retry, no token in addresses
