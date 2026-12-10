# Otonus Gallery

Private photo albums on otonus.ai. Photos go into Google Drive (one folder per album); a nightly job makes small fast copies in Cloudflare R2; a light Otonus page shows each album as a grid, a full-screen swipe viewer and a TV slideshow. Albums are private: an unguessable link, and optionally a PIN.

**Status:** draft for review by SURESH's AI council (see [COUNCIL.md](COUNCIL.md)). Nothing here is deployed: `gallery/` is outside `public/`, so the site updater ignores it.

## How it fits together

```
Google Drive "Otonus Gallery"/<album folder>/*.jpg        (originals stay here)
        │  nightly GitHub Action (.github/workflows/gallery-sync.yml)
        │  rclone pulls only new/changed photos (Drive id + md5), Pillow makes
        │  2048 px + 480 px WebP, strips EXIF/GPS, fixes rotation
        ▼
Cloudflare R2 bucket "otonus-gallery" (private, no public URL)
   gallery/<slug>/album.json, thumb/<id>.webp, full/<id>.webp
   _private/albums.json  (album code, PIN hash; never served)
        │  Cloudflare Worker (gallery/worker/worker.js), free tier
        │  GET  /api/a/<code>          → album + 12-hour signed token
        │  POST /api/a/<code>/unlock   → PIN check (PBKDF2, 5 tries/min)
        │  GET  /img/<slug>/<size>/<id>.webp?t=… → photo, only with a valid token
        ▼
otonus.ai/gallery/#<code>   (gallery/web/index.html, a static page on cPanel)
```

Why this shape: Drive is good storage but a poor web server (5–15 MB originals, 403 on embedding, throttling). R2 has no download fees. The Worker keeps the bucket private and does the security checks in about 200 lines with no server to run. The page is one static file, so the shared cPanel host does almost nothing.

## Locked albums on plain hosting (what runs today)

No Cloudflare needed: `gallery/tools/build_locked.py` makes small web copies (1600 px + 420 px thumbs), encrypts every file with a random album key (AES-256-GCM) and locks that key with the album password (PBKDF2-SHA256, 310k rounds). The output goes to `public/gallery/<slug>/` and deploys with the normal otonus.ai updater. The public repo and the server only hold locked files; the page (`gallery/web/index.html` in locked mode) unlocks them in the browser after the password, and remembers it on that device. The album key, password and source list live outside the repo (Claude project files), so photos can be added later without changing the password. Changing the password = rebuild with a new one (old links keep working, old password stops). The Cloudflare design below is the later option for thousands of photos.

## Slideshow music and album look

- **Music:** put MP3 or M4A songs in a folder called `Music` inside the album's Drive folder. The nightly copy adds them (as they are, no re-encoding). The slideshow plays them in file-name order (name them `01 ...`, `02 ...`), loops, pauses with the slideshow and has a mute button. With one song, photo timing is paced so the album fits the song (3.5 to 8 s a photo). Songs stream with byte ranges, so iPhones play them and nothing downloads until Play is pressed. Film songs are copyrighted: fine for a private album among friends, not for a public page.
- **Theme:** `album.theme` in `album.json` can set `colors`, `banner` (with `bannerRatio`), `garland`, `footer` and `snow: true` (light canvas snowfall over the banner, ~45 flakes, stops when off-screen or the tab is hidden, off for reduce-motion).

## Files

| Path | What it is |
|---|---|
| `web/index.html` | The gallery page: PIN gate, cover + title card with an optional round group badge (`album.badge`) and an optional per-album theme (`album.theme`: colours, banner, garland, footer art, all stored as images in `full/`), justified photo grid with lazy thumbnails, light full-screen viewer (swipe, keys, neighbour preloading), TV slideshow (cross-fade, fullscreen, screen wake lock). No libraries. |
| `worker/worker.js`, `worker/wrangler.toml` | Cloudflare Worker: album lookup by code, PIN unlock with rate limit, signed image URLs, ETag/304, admin API (`x-admin-key`): list, set/clear PIN, new link, hide, title, video link. |
| `tools/sync.py`, `tools/photos.py` | Drive → R2 sync. Incremental, deletes photos removed from Drive, keeps album links stable, never prints codes (public repo, public Action logs). |
| `tests/worker.test.mjs` | 8 tests for the Worker with a fake R2 (`node --test gallery/tests/*.test.mjs`). |
| `tests/test_sync.py` | Sync test with a fake rclone on local folders: first run, no-change run, changed + deleted photo, dry run. |
| `.github/workflows/gallery-sync.yml`, `gallery-worker.yml` | Nightly/on-demand sync; Worker deploy on change (runs the tests first). |

## Setup (SURESH, once; keys never go in chat or in this repo)
1. **Cloudflare:** create R2 bucket `otonus-gallery`; an R2 API token with Object Read & Write for that bucket; an API token with "Workers Scripts: Edit".
2. **Google Cloud:** a free service account with the Drive API on; share the Drive folder "Otonus Gallery" with its email as Viewer.
3. **GitHub secrets** (repo Settings → Secrets → Actions): `GALLERY_DRIVE_SA_JSON`, `GALLERY_DRIVE_ROOT_ID`, `GALLERY_R2_ACCOUNT_ID`, `GALLERY_R2_ACCESS_KEY_ID`, `GALLERY_R2_SECRET_ACCESS_KEY`, `GALLERY_CF_API_TOKEN`.
4. **Worker secrets** (Cloudflare dashboard → the worker → Settings → Variables): `TOKEN_SECRET`, `ADMIN_KEY` (long random strings).
5. Set the repo variable `GALLERY_ENABLED` to `true` (Settings → Secrets and variables → Actions → Variables), run "Gallery sync", then open the admin list to get each album's private link.

## Cost (estimates)
First album (~140 photos ≈ 60 MB of web copies): inside R2's free 10 GB and free operations, Worker free tier (100,000 requests/day). 50 albums of 1,500 photos ≈ 34 GB ≈ US$0.40/month. Originals stay in Drive.

## Not done yet (on purpose, waiting for the council)
Admin page UI (the API exists), album groups/tags beyond the preview, video (Bunny Stream link per album), joining event-room uploads into albums, a custom domain `photos.otonus.ai` for edge caching (needs otonus.ai DNS on Cloudflare), real-phone tests.

## Choosing photos and saved slideshows
- When an album is built, repeat shots of one moment (same pose, seconds apart) are marked, judged only by
  time taken and picture likeness, never by who is in them (`photos.py` `same_moment`, tuned to miss rather
  than hide a different photo). The slideshow plays one photo per moment by default (sharpest kept); a tick
  in the setup sheet turns this off. `"keep": [ids]` in album.json un-marks a photo, `"repeats": false` turns it off.
- "New slideshow" opens a picker: tick photos, name it. Anyone can keep slideshows on their own device.
- Organisers share them with everyone: open the album once with `#org=CODE` (the page remembers it and
  clears it from the address bar). CODE is any organiser code of the event named in album.json `"org"`
  (for 2025: tamils-christmas, so SURESH's code and helper codes made on its admin page). Shared slideshows
  live in `otonus-events-data/gallery-<slug>/shows.json` via `public/gallery/shows.php` (max 12).

## Albums from Cloudflare R2 (no Drive, no size limit)
SURESH uploads originals to the private bucket `otonus-originals/<folder>/` (optional `music/` inside).
`gallery/albums/<slug>/album.json` (committed, no secrets) names `"originals": "<folder>/"` and
`"passwordSecret": "GALLERY_PW_..."` (a GitHub secret he types himself; lowercased, 10+ characters; add one env line per album in the workflow).
`.github/workflows/gallery-r2-build.yml` reports what is in R2 on every push that touches an album, and on
main builds the locked album, uploads the .bin files to `otonus-gallery`, and commits only index.html,
lock.json and e/album.bin. The album key comes from the password (PBKDF2 with the slug), so no key file.

## One inbox per group, sorted for you (Cloudflare R2)

- The owner drops everything (photos, songs, videos, in any folders) into `otonus-originals/<group>/inbox/`. Groups are listed in `gallery/r2-groups.json`.
- Every 30 minutes the "Gallery album from Cloudflare R2" workflow sorts the inbox (`tools/r2_organize.py`): photos to `<group>/<year>/` by the date the camera wrote (or a date in the file name, e.g. WhatsApp `IMG-20251213-WA0001`), undated photos to `undated/`, songs to `music/`, videos to `videos/`, anything else to `other/`. Nothing is deleted; names that clash get a prefix.
- Then it rebuilds only the albums whose folders got new files.
- An album can use one folder (`"originals": "<group>/2024/"`) or every year of a group (`"years": "<group>/"`, one section per year, titled by `"sectionTitle": "Christmas {year}"`), and take its songs from `"musicFrom": "<group>/music/"` (played in file-name order: 01, 02 ...).

## Scene labels, live party photos, USB

- `"labels": true` in album.json gives each photo one or two scene labels (`tools/labels.py`, open CLIP model; default set for a friends' party: Dinner, Dancing, Stage and speeches, Games, Group photos, Couples, Friends, Kids, Decorations). Another kind of event gives its own set: `"labels": {"Cake cutting": ["a person cutting a birthday cake"], ...}`. It matches the scene only, never faces or people. Labels show as buttons in the album and in the slideshow setup.
- `"live": "../../<party>/room.php"` (+ `"liveUntil"`): while the slideshow plays, photos guests post in the party room slip in next, marked "Live tonight · name".
- Slideshow setup → "Download for USB": one zip with the slideshow as set up (photos as JPG, title cards, songs) and `Play slideshow.html`, a player that runs from the USB stick with no internet.
