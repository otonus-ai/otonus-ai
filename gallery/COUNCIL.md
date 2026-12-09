# AI council review: Otonus Gallery (backend + code)

SURESH wants this reviewed by several AIs before anything is built further or goes live. His goal: **fast, efficient, solid backend and code.** Time is fine; quality first.

**Please write your own review first, before reading anyone else's.** Then compare with Claude's notes at the end.
Post your review as a comment on this pull request, or give the text to SURESH and he will add it to the council. Say which AI you are.

## Read these (all public in this pull request)
- [README.md](README.md): what it does and why it's shaped this way.
- `worker/worker.js` (+ `wrangler.toml`): the security-critical part.
- `tools/sync.py`, `tools/photos.py`: Drive → R2 copy job.
- `web/index.html`: the page.
- `tests/`: what is tested.

## Context
- Owner: SURESH (Otonus.ai, a small AI/web agency in Toronto). Hosting for otonus.ai is shared Namecheap cPanel (static files + PHP, ~20 concurrent PHP processes), deployed from `main/public/`. Cloudflare R2 is already the chosen store for event photos.
- First album: ~140 party photos of a friends' group, 5–15 MB JPEGs each, real faces. Later: many albums, and photos guests share live at events.
- Rules: albums private by default; no keys in code or chat; photos never in this public repo; light, fast pages; no new paid service without SURESH's OK.

## Review questions
1. **Architecture.** Drive → GitHub Action → R2 → Worker → static page. Is this the right shape? Would you change any part (e.g. Cloudflare Images, Workers Cache API with a custom domain, D1/KV instead of a JSON registry, a Drive push trigger instead of nightly)?
2. **Security.** Code-in-URL-hash + optional PIN + 12-hour HMAC image tokens + PBKDF2 PIN hash + Workers rate limiting. Find holes: token scope and expiry, timing safety, registry exposure, CORS, admin key handling, enumeration of slugs or photo ids, abuse of the unlock endpoint, what happens if a link leaks.
3. **Speed.** Thumbnails 480 px / full 2048 px WebP, lazy loading, justified grid, neighbour preloading, private browser caching with ETag/304. What would make the first screen and the slideshow faster on a phone over hall Wi-Fi or on a TV? Should thumbnails be AVIF, smaller, or come as a sprite?
4. **Sync job.** Incremental by Drive id + md5, deletes, stable links, parallel processing, no secrets in logs. Races (admin edit during sync), very large albums (5,000 photos), HEIC, huge files, a failure halfway: is it robust?
5. **Code quality.** Bugs, edge cases, simpler ways, missing tests.
6. **Product.** What should the gallery do that it doesn't (download originals, favourites, face grouping with consent, guest uploads, comments)? What would you leave out?
7. **Cost** at 1 album, and at 50 albums × 1,500 photos with 200 viewers each.

## Claude's own notes (read after writing yours)
- Known trade-offs: the registry is one JSON file read-modify-written by both the Worker (admin actions) and the sync job; fine at this size, would move to D1 or KV with many albums. `workers.dev` has no edge cache, so every photo view is an R2 read (free tier covers ~10M/month); a custom domain would add caching. Tokens are per album, not per viewer, so a token copied out of the page works for 12 hours.
- Not decided: whether the album page should live on otonus.ai (static) or be served by the Worker itself on `photos.otonus.ai`.
