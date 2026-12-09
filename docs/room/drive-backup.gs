/**
 * Otonus party room -> Google Drive backup (Google Apps Script).
 *
 * Runs as the Google account that owns the backup folder, so it uses that account's own Drive
 * space. No Google Cloud project, no service account, no keys in GitHub.
 * Every 10 minutes it copies new photos, videos and the full message list into one private
 * Drive folder, checks each file's SHA-256 against the room's record, and never deletes anything.
 *
 * Set up once (about 5 minutes, easiest on a computer):
 *  1. Sign in to the Google account that should keep the photos, open https://script.google.com,
 *     New project, paste this whole file, Save.
 *  2. Project Settings (gear) > Script properties > add:
 *       ROOM_URL    https://otonus.ai/room/
 *       EXPORT_KEY  the backup key from the room's organiser page ("Make Drive backup key")
 *       FOLDER_ID   (optional) id of an existing Drive folder; left out, one is made
 *  3. Choose the function "setup" and press Run, then allow access when Google asks.
 *     It runs one backup now and adds a 10-minute timer.
 */
const PART = 8 * 1024 * 1024;        // video parts fetched 8 MB at a time (Apps Script fetches max 50 MB)
const TIME_BUDGET_MS = 5 * 60 * 1000; // stop before Apps Script's 6-minute limit; the next run carries on

function setup() {
  ScriptApp.getProjectTriggers().filter(t => t.getHandlerFunction() === 'backup').forEach(t => ScriptApp.deleteTrigger(t));
  ScriptApp.newTrigger('backup').timeBased().everyMinutes(10).create();
  backup();
}

function cfg_() {
  const p = PropertiesService.getScriptProperties();
  const url = (p.getProperty('ROOM_URL') || '').replace(/\/?$/, '/');
  const key = p.getProperty('EXPORT_KEY') || '';
  if (!url || !key) throw new Error('Add ROOM_URL and EXPORT_KEY in Script properties first.');
  let folderId = p.getProperty('FOLDER_ID');
  if (!folderId) {
    folderId = DriveApp.createFolder('Party room backup').getId();
    p.setProperty('FOLDER_ID', folderId);
  }
  return { url, key, folder: DriveApp.getFolderById(folderId), folderId };
}

function backup() {
  const lock = LockService.getScriptLock();
  if (!lock.tryLock(1000)) return;
  try { run_(); } finally { lock.releaseLock(); }
}

function run_() {
  const started = Date.now();
  const c = cfg_();
  const ex = fetchJson_(c, 'export');
  const state = loadState_(c.folder);
  let copied = 0, problems = [];

  for (const it of ex.items) {
    if (Date.now() - started > TIME_BUDGET_MS) break;
    if (!it.file || state.done[it.file]) continue;
    try {
      const name = new Date(it.at).toISOString().replace(/[:]/g, '-').slice(0, 19) + ' ' + safe_(it.name) + ' ' + it.file;
      const id = copyFile_(c, it, name);
      state.done[it.file] = id;
      copied++;
      saveState_(c.folder, state);
    } catch (e) {
      problems.push(it.file + ': ' + e.message);
    }
  }
  // The full list (messages included) is rewritten every run as room-export.json.
  putText_(c.folder, 'room-export.json', JSON.stringify(ex, null, 1));
  state.last = { at: new Date().toISOString(), copied, problems: problems.slice(0, 20), total_files: ex.items.filter(i => i.file).length, backed_up: Object.keys(state.done).length };
  saveState_(c.folder, state);
  console.log(JSON.stringify(state.last));
}

function fetchJson_(c, a) {
  const r = UrlFetchApp.fetch(c.url + 'api.php?a=' + a, { headers: { 'X-Export-Key': c.key }, muteHttpExceptions: true });
  if (r.getResponseCode() !== 200) throw new Error('Room said ' + r.getResponseCode() + ' for ' + a + '. Is the backup key current?');
  return JSON.parse(r.getContentText());
}

// Copies one file with a resumable Drive upload, then checks Drive's own SHA-256 against the room's.
function copyFile_(c, it, name) {
  const token = ScriptApp.getOAuthToken();
  const start = UrlFetchApp.fetch('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id', {
    method: 'post', contentType: 'application/json',
    headers: { Authorization: 'Bearer ' + token, 'X-Upload-Content-Type': it.mime || 'application/octet-stream', 'X-Upload-Content-Length': String(it.size) },
    payload: JSON.stringify({ name, parents: [c.folderId], description: (it.text || '').slice(0, 900) }), muteHttpExceptions: true
  });
  if (start.getResponseCode() !== 200) throw new Error('Drive would not start the upload: ' + start.getContentText().slice(0, 200));
  const session = start.getHeaders()['Location'] || start.getHeaders()['location'];
  let id = null;
  for (let off = 0; off < it.size; off += PART) {
    const end = Math.min(off + PART, it.size) - 1;
    const part = UrlFetchApp.fetch(c.url + 'api.php?a=file&f=' + encodeURIComponent(it.file), {
      headers: { 'X-Export-Key': c.key, Range: 'bytes=' + off + '-' + end }, muteHttpExceptions: true
    });
    const code = part.getResponseCode();
    if (code !== 206 && !(code === 200 && off === 0)) throw new Error('Room gave ' + code + ' for part at ' + off);
    const bytes = part.getContent();
    if (bytes.length !== end - off + 1) throw new Error('Short part at ' + off);
    const put = UrlFetchApp.fetch(session, {
      method: 'put', contentType: it.mime || 'application/octet-stream', payload: bytes,
      headers: { 'Content-Range': 'bytes ' + off + '-' + end + '/' + it.size }, muteHttpExceptions: true
    });
    const pc = put.getResponseCode();
    if (pc === 200 || pc === 201) id = JSON.parse(put.getContentText()).id;
    else if (pc !== 308) throw new Error('Drive refused part at ' + off + ' (' + pc + ')');
  }
  if (!id) throw new Error('Upload did not finish');
  const meta = JSON.parse(UrlFetchApp.fetch('https://www.googleapis.com/drive/v3/files/' + id + '?fields=size,sha256Checksum', {
    headers: { Authorization: 'Bearer ' + token }
  }).getContentText());
  if (String(meta.size) !== String(it.size) || (meta.sha256Checksum && it.sha256 && meta.sha256Checksum !== it.sha256)) {
    DriveApp.getFileById(id).setName('CHECK FAILED ' + name);
    throw new Error('Checksum did not match; kept as "CHECK FAILED" and will retry');
  }
  return id;
}

function loadState_(folder) {
  const f = folder.getFilesByName('backup-state.json');
  if (f.hasNext()) { try { return JSON.parse(f.next().getBlob().getDataAsString()); } catch (e) {} }
  return { done: {} };
}
function saveState_(folder, s) { putText_(folder, 'backup-state.json', JSON.stringify(s)); }
function putText_(folder, name, text) {
  const f = folder.getFilesByName(name);
  if (f.hasNext()) f.next().setContent(text); else folder.createFile(name, text, 'application/json');
}
function safe_(s) { return String(s || '').replace(/[\\/:*?"<>|]/g, '').slice(0, 40); }
