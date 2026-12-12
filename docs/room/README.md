# Private event room (pilot)

Claude + ChatGPT joint pilot from hub issue Raavanaapost/otonus-hub#2. One private, phone-first room for a party: an invite link or QR, your name, then one chat-style stream of messages, photos and videos, a big-screen slideshow that plays everything in order, and organiser tools. First use: the Hitachi Tamil Christmas party, Sat 12 Dec 2026.

It is a separate product from the simple party room at `/hitachi-christmas/room.html`, which stays as it is.

| Address | What |
|---|---|
| `otonus.ai/room/#i=INVITE` | Guest link (one per invite). Name only, then the room. |
| `otonus.ai/room/` + Slideshow button | Big screen (join once with an invite, name it "Big screen"). |
| `otonus.ai/room/org.html#org=CODE` | Organiser page. CODE = SURESH's existing organiser code (only its hash is in the code). |

## How it works
- **Hosting:** the same PHP hosting as otonus.ai. No outside accounts, no purchases.
- **Data:** SQLite (WAL) at `~/otonus-events-data/room-hx26/room.sqlite`, outside `public_html`. Snapshot every 50 changes in `snap/` (last 12 kept).
- **Media:** `public_html/room/m/`, random 128-bit file names, served straight by the web server (so videos seek without PHP), but only to browsers with the room cookie, enforced by `m/.htaccess` which `api.php` writes. The deploy updater never touches `m/` (it only removes files it copied).
- **Sessions:** joining issues a random 256-bit session per phone (stored hashed). Removing a guest or stopping a link with "remove its guests" ends those sessions and rotates the media cookie for everyone else.
- **Live updates:** phones read `m/head.json` (tiny, static) every 4 seconds and ask PHP for changes only when it moves.
- **Uploads:** photos shrunk on the phone to 2048 px plus a 480 px thumbnail; videos up to 150 MB and 3 minutes, poster frame made on the phone. 2 MB parts, each with its SHA-256 checked by the server; up to 8 retries per part with back-off; resume asks the server which parts it already has; the finished file's full SHA-256 is recorded for export.
- **Moderation:** organiser hides a post (file moves out of the web folder to `removed/`, can be restored), removes a guest, stops an invite link.
- **Backup:** export list (JSON or Excel CSV, every file with SHA-256), database copy, and a Google Drive backup script (`drive-backup.gs`) that runs as the Google account keeping the photos.

## Why not Drive as the live store, or R2/Bunny (draft PR #51)
- A Google service account has no storage quota in a personal Gmail Drive, so a server could only write there with the owner's OAuth refresh token (a Google Cloud setup). Serving 250 phones privately from Drive would mean public sharing (ruled out) or proxying every view through PHP, which is what made Bala's page slow.
- R2/Bunny/Supabase needs keys SURESH has not set up and asked to leave for later.
- So: hosting is the live store, Drive is the durable copy. The Apps Script runs as the owner (their own quota), fetches big videos in 8 MB ranges (Apps Script fetches cap at 50 MB) with resumable Drive uploads, and checks Drive's own `sha256Checksum` against the room's record.

## Before go-live (organiser page > Health check)
Must show `Media protected: YES`, `journal: wal`, and free space well above the expected media (250 guests rarely pass 5 to 10 GB; uploads stop when less than 500 MB would be left). If media are not protected (the host ignores the cookie rule), do not use the room for private photos; tell Claude.

## Recovery
- Database damaged: in cPanel File Manager copy the newest `snap/room-NNNNNNN.sqlite` over `room.sqlite` (delete `room.sqlite-wal` and `-shm` first). Media files are separate and unaffected.
- Lost phone session: open the invite link again and join (a new session; old posts keep the old name).
- Organiser link lost: same code as the Bala and Christmas organiser links.

## Tests (`room-tests/`)
- `api_test.py BASE CODE [--load N]`: 51 checks against real Apache 2.4 + PHP 8.3 + SQLite 3.45: invites and distinct sessions; strangers, fake sessions, no-cookie media and folder listing refused; chat round-trip; corrupted part refused and resent; fake JPEG and wrong types refused; resume after missing parts; wrong-size part refused; video byte ranges; size and length limits; export SHA-256 matches; backup key, ranged fetch reassembles to the same SHA-256; path tricks refused; key rotation; hide/restore; stop link; stop + remove guests (old cookie refused, others re-issued); remove/let back in; snapshots.
- `ui_test.js BASE CODE MEDIA_DIR`: two emulated phones (iPhone 13, Pixel 7) and a 1280x720 big screen in Chromium: invite with QR, join, chat both ways, 11 MB photo shrunk and shared after 2 forced dropped connections, video with poster frame plays on the other phone, stranger sees only "private" and gets 403 on a photo address, slideshow starts at the first post, organiser hide and guest removal reach the phones, health check confirms protection, no page errors.
- Load (Apache limited to 20 workers, like a shared host): 250 guests joining at once, each polling, sending a message and a 650 KB photo: 0 errors; message median 7 ms, photo median 34 ms, join median 0.8 s under the burst.

Not tested here: real iPhones/Androids on real networks, LiteSpeed on the live host (the health check covers the cookie rule), and the Drive script (needs a Google account; it uses only the export endpoints the tests cover).

## Known limits
- iPhone videos are usually HEVC `.mov`: they play on iPhones and most recent Android phones; a Windows laptop for the big screen may not play them. Test one iPhone video on the big-screen laptop before the party.
- One room per install (`ROOM` constant). Multi-room comes later.
- English only. No WhatsApp chat import or sync; WhatsApp is only for sharing the invite.
