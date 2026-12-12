# Otonus Events live room (new design, not live)

One QR, guests type only their name, then everyone shares photos, videos, voice and written wishes in one chat-style room.
Built after Bala's party page got slow (audit: hub `council/event-media-01/claude.md`). Nothing in this folder is served by otonus.ai: the updater only copies `public/`.

## How it stays fast
- **Photos are shrunk on the phone** (about 2048 px, WebP or JPEG, plus a 480 px thumbnail) before sending. A 13 MB photo becomes about 0.3 to 1.4 MB.
- **Phones upload straight to storage**: photos and voice to Cloudflare R2 with one-hour signed links, videos to Bunny Stream with resumable (tus) uploads. Our server never carries the bytes.
- **Videos** are converted by Bunny into streaming sizes that play on every phone, with a poster picture made on the phone so the tile shows at once.
- **The feed** shows thumbnails lazily, 30 at a time; the full photo or video loads only when tapped.
- **Live updates**: the server writes the newest 40 posts to one small file in R2 (`rooms/<slug>/latest.json`); every phone checks it every 6 seconds. No server call, no connection limit.
- **Upload queue**: 2 files at a time, progress per file, automatic retries, waits for the network to come back.

## Pieces
| File | What it is |
|---|---|
| `index.html` | The room page (join with a name, chat-style feed, add photos/videos, write, record a 30-second voice wish). Open as `index.html?e=<event-slug>`. |
| `media.js` | Phone-side shrinking, video poster, upload queue, tus client. No libraries. |
| `functions/room/` | Supabase Edge Function `room` (deployed to project `otonus-events`, `pnehvzkbsjultvsjcexz`). Signs uploads, saves posts, publishes `latest.json`, takes Bunny's webhook. |
| `sql/001_room.sql` | Tables `events`, `guests`, `items` (applied). Row level security on, no public access: only the function reads and writes. |
| `dev/` | Local stand-in for R2 and Bunny (checks signatures the same way), an end-to-end test with two phones, a 250-phone load test, and an AWS SigV4 test vector. |

## Run the tests
```
cd room
node --experimental-strip-types dev/sigv4.test.mjs
node --experimental-strip-types dev/e2e.mjs <folder with p0.jpg p1.jpg p2.jpg v.webm>
node --experimental-strip-types dev/load.mjs 250
node --experimental-strip-types dev/server.mjs   # then open http://localhost:8787/?e=test-party
```

## Setup still needed (SURESH, accounts and keys never go in this repo)
1. **Cloudflare R2**: bucket `otonus-events`, an API token with Object Read & Write for that bucket, and this CORS policy on the bucket (Settings, CORS policy):
   `[{"AllowedOrigins":["https://otonus.ai"],"AllowedMethods":["GET","PUT","HEAD"],"AllowedHeaders":["content-type","cache-control"],"MaxAgeSeconds":86400}]`
2. **Bunny Stream**: library `otonus-events`; Webhook URL `https://pnehvzkbsjultvsjcexz.supabase.co/functions/v1/room?hook=bunny`.
3. **Supabase secrets** (project otonus-events, Edge Functions, Secrets): `R2_ACCOUNT_ID`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET` (= otonus-events), `BUNNY_LIBRARY_ID`, `BUNNY_API_KEY`, `BUNNY_CDN_HOST` (the library's CDN hostname, like vz-xxxx.b-cdn.net).
4. Events are added in the database for now (a test event `otonus-test` exists). Organiser sign-in and the create-event flow come with the platform front page.

## Not done yet
Organiser tools (hide a post, download everything, big-screen slideshow), sign-in for organisers, a delete-after date for each event, real-phone tests on iPhone and Android.
