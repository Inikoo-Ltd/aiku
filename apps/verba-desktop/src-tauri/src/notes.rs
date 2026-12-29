use std::num::NonZeroU32;
use std::sync::{Mutex, MutexGuard};
use std::time::{Duration, SystemTime};

use ring::aead::{Aad, LessSafeKey, Nonce, UnboundKey, AES_256_GCM};
use ring::rand::{SecureRandom, SystemRandom};
use ring::{digest, hmac, pbkdf2};
use serde::{Deserialize, Serialize};
use tauri::webview::WebviewBuilder;
use tauri::{AppHandle, Emitter, LogicalPosition, LogicalSize, Manager, Url, Webview, WebviewUrl};
use tauri_plugin_dialog::{DialogExt, MessageDialogButtons};
use zeroize::Zeroizing;

use crate::MAIN_WINDOW;

const VIEW: &str = "notes";
const PAGE: &str = "/notes.html";
const FORMAT: u32 = 1;
const FEWEST_ITERATIONS: u32 = 600_000;
const MOST_ITERATIONS: u32 = 10_000_000;
const IDLE_LIMIT: Duration = Duration::from_secs(300);
const LOCK_GRACE: Duration = Duration::from_secs(10);
const TICK: Duration = Duration::from_secs(2);
const SLEPT_AFTER: Duration = Duration::from_secs(30);
const CLIPBOARD_KEPT: Duration = Duration::from_secs(30);
const CLOSE_WAIT: Duration = Duration::from_secs(4);
const RECOVERY_LETTERS: &[u8; 32] = b"0123456789ABCDEFGHJKMNPQRSTVWXYZ";
const BASE64: &[u8; 64] = b"ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";

const WRONG: &str = "wrong";
const LOCKED: &str = "locked";
const REFUSED: &str = "refused";
const UPDATE: &str = "update";
const FAILED: &str = "failed";
const UNOPENABLE: &str = "unopenable";

type Result<T> = std::result::Result<T, &'static str>;
type DataKey = Zeroizing<[u8; 32]>;

#[derive(Clone)]
struct Held {
    key: DataKey,
    key_id: String,
    user_id: u64,
    proof: Zeroizing<String>,
}

impl Held {
    fn new(key: DataKey, key_id: &str, user_id: u64) -> Held {
        let key_id = key_id.to_lowercase();
        let signer = hmac::Key::new(hmac::HMAC_SHA256, key.as_ref());
        let signed = hmac::sign(&signer, format!("verba-notes|{FORMAT}|write|{key_id}|{user_id}").as_bytes());
        let proof = Zeroizing::new(to_base64(signed.as_ref()));
        Held { key, key_id, user_id, proof }
    }
}

struct Vault {
    active: Option<Held>,
    pending: Option<Held>,
    used_at: SystemTime,
    wipes: u64,
}

impl Vault {
    fn wipe(&mut self) {
        self.active = None;
        self.pending = None;
        self.wipes += 1;
    }

    fn is_unused_for(&self, limit: Duration) -> bool {
        self.used_at.elapsed().map_or(true, |idle| idle >= limit)
    }

    /// The page is asked to lock at the limit. When it does not answer, the key goes anyway a moment later.
    fn expire(&mut self) {
        if self.is_unused_for(IDLE_LIMIT + LOCK_GRACE) {
            self.wipe();
        }
    }

    /// The key is kept for a moment, also after a long sleep, so the page can seal what was typed.
    fn must_lock(&mut self, has_slept: bool) -> bool {
        let must_lock = (self.active.is_some() || self.pending.is_some()) && (has_slept || self.is_unused_for(IDLE_LIMIT));
        if must_lock && has_slept {
            self.used_at = SystemTime::now();
        }
        must_lock
    }
}

pub struct Notes(Mutex<Vault>);

impl Default for Notes {
    fn default() -> Self {
        Notes(Mutex::new(Vault { active: None, pending: None, used_at: SystemTime::now(), wipes: 0 }))
    }
}

impl Notes {
    fn vault(&self) -> MutexGuard<'_, Vault> {
        let mut vault = self.0.lock().unwrap_or_else(|poisoned| poisoned.into_inner());
        vault.expire();
        vault
    }

    fn touch(&self) -> MutexGuard<'_, Vault> {
        let mut vault = self.vault();
        vault.used_at = SystemTime::now();
        vault
    }

    /// Working out a key takes a moment: when the notes were locked, closed or signed out meanwhile, it is not kept.
    fn unless_wiped_since(&self, wipes: u64) -> Result<MutexGuard<'_, Vault>> {
        let vault = self.touch();
        if vault.wipes == wipes { Ok(vault) } else { Err(LOCKED) }
    }
}

#[derive(Deserialize)]
pub struct LockedKey {
    key_id: String,
    format: u32,
    iterations: u32,
    salt: String,
    passphrase_nonce: String,
    passphrase_wrapped_key: String,
    recovery_nonce: String,
    recovery_wrapped_key: String,
}

#[derive(Serialize)]
pub struct PassphraseLock {
    iterations: u32,
    salt: String,
    passphrase_nonce: String,
    passphrase_wrapped_key: String,
}

#[derive(Serialize)]
pub struct NewKey {
    key_id: String,
    format: u32,
    #[serde(flatten)]
    lock: PassphraseLock,
    recovery_nonce: String,
    recovery_wrapped_key: String,
    write_proof: String,
}

#[derive(Serialize)]
pub struct Made {
    locked: NewKey,
    recovery_key: String,
}

#[derive(Deserialize)]
pub struct SealedNote {
    id: String,
    key_id: String,
    version: u64,
    nonce: String,
    ciphertext: String,
}

#[derive(Serialize)]
pub struct Sealed {
    key_id: String,
    nonce: String,
    ciphertext: String,
    write_proof: String,
}

#[derive(Serialize)]
pub struct WriteProof {
    key_id: String,
    write_proof: String,
}

#[derive(Serialize)]
pub struct Resealed {
    id: String,
    version: u64,
    nonce: String,
    ciphertext: String,
}

#[derive(Serialize)]
pub struct Reset {
    #[serde(flatten)]
    made: Made,
    notes: Vec<Resealed>,
}

enum Secret {
    Passphrase(Zeroizing<String>),
    Recovery(Zeroizing<String>),
}

fn secret_of(passphrase: Option<String>, recovery_key: Option<String>) -> Result<Secret> {
    match (passphrase, recovery_key) {
        (Some(passphrase), None) => Ok(Secret::Passphrase(Zeroizing::new(passphrase))),
        (None, Some(recovery_key)) => Ok(Secret::Recovery(Zeroizing::new(recovery_key))),
        _ => Err(FAILED),
    }
}

fn to_base64(bytes: &[u8]) -> String {
    let mut text = String::with_capacity(bytes.len().div_ceil(3) * 4);
    for chunk in bytes.chunks(3) {
        let group = chunk.iter().enumerate().fold(0u32, |group, (place, byte)| group | u32::from(*byte) << (16 - 8 * place));
        for place in 0..4 {
            text.push(if place <= chunk.len() { BASE64[(group >> (18 - 6 * place)) as usize & 63] as char } else { '=' });
        }
    }
    text
}

fn from_base64(text: &str) -> Result<Vec<u8>> {
    let mut bytes = Vec::with_capacity(text.len() / 4 * 3);
    let (mut group, mut bits) = (0u32, 0u32);
    for letter in text.trim_end_matches('=').bytes() {
        let value = BASE64.iter().position(|known| *known == letter).ok_or(FAILED)?;
        group = (group << 6 | value as u32) & 0xFFFF;
        bits += 6;
        if bits >= 8 {
            bits -= 8;
            bytes.push((group >> bits) as u8);
        }
    }
    Ok(bytes)
}

fn random<const LENGTH: usize>() -> Result<[u8; LENGTH]> {
    let mut bytes = [0; LENGTH];
    SystemRandom::new().fill(&mut bytes).map_err(|_| FAILED)?;
    Ok(bytes)
}

fn new_key_id() -> Result<String> {
    let mut bytes = random::<16>()?;
    bytes[6] = bytes[6] & 0x0F | 0x40;
    bytes[8] = bytes[8] & 0x3F | 0x80;
    let hex: String = bytes.iter().map(|byte| format!("{byte:02x}")).collect();
    Ok(format!("{}-{}-{}-{}-{}", &hex[..8], &hex[8..12], &hex[12..16], &hex[16..20], &hex[20..]))
}

fn aes(key: &[u8]) -> Result<LessSafeKey> {
    UnboundKey::new(&AES_256_GCM, key).map(LessSafeKey::new).map_err(|_| FAILED)
}

fn seal(key: &[u8], plain: &[u8], label: &str) -> Result<(String, String)> {
    let nonce = random::<12>()?;
    let mut sealed = plain.to_vec();
    aes(key)?
        .seal_in_place_append_tag(Nonce::assume_unique_for_key(nonce), Aad::from(label.as_bytes()), &mut sealed)
        .map_err(|_| FAILED)?;
    Ok((to_base64(&nonce), to_base64(&sealed)))
}

fn unseal(key: &[u8], nonce: &str, sealed: &str, label: &str) -> Result<Zeroizing<Vec<u8>>> {
    let nonce: [u8; 12] = from_base64(nonce)?.try_into().map_err(|_| FAILED)?;
    let mut bytes = Zeroizing::new(from_base64(sealed)?);
    let length = aes(key)?
        .open_in_place(Nonce::assume_unique_for_key(nonce), Aad::from(label.as_bytes()), &mut bytes)
        .map_err(|_| WRONG)?
        .len();
    bytes.truncate(length);
    Ok(bytes)
}

fn key_label(lock: &str, key_id: &str, user_id: u64) -> String {
    format!("verba-notes|{FORMAT}|key|{lock}|{}|{user_id}", key_id.to_lowercase())
}

fn note_label(key_id: &str, note_id: &str, user_id: u64, version: u64) -> String {
    format!("verba-notes|{FORMAT}|note|{}|{}|{user_id}|{version}", key_id.to_lowercase(), note_id.to_lowercase())
}

fn key_from_passphrase(passphrase: &str, salt: &[u8], iterations: u32) -> Result<DataKey> {
    if !(FEWEST_ITERATIONS..=MOST_ITERATIONS).contains(&iterations) {
        return Err(REFUSED);
    }
    let mut key = Zeroizing::new([0; 32]);
    let rounds = NonZeroU32::new(iterations).ok_or(REFUSED)?;
    pbkdf2::derive(pbkdf2::PBKDF2_HMAC_SHA256, rounds, salt, passphrase.as_bytes(), key.as_mut());
    Ok(key)
}

fn check_byte(secret: &[u8]) -> u8 {
    digest::digest(&digest::SHA256, secret).as_ref()[0]
}

fn write_recovery_key(secret: &[u8]) -> Zeroizing<String> {
    let mut letters = String::new();
    let (mut group, mut bits) = (0u32, 0u32);
    for byte in secret.iter().copied().chain([check_byte(secret)]) {
        group = (group << 8 | u32::from(byte)) & 0xFFFF;
        bits += 8;
        while bits >= 5 {
            bits -= 5;
            letters.push(RECOVERY_LETTERS[(group >> bits) as usize & 31] as char);
        }
    }
    if bits > 0 {
        letters.push(RECOVERY_LETTERS[(group << (5 - bits)) as usize & 31] as char);
    }
    let groups: Vec<&str> = letters.as_bytes().chunks(4).filter_map(|chunk| std::str::from_utf8(chunk).ok()).collect();
    Zeroizing::new(groups.join("-"))
}

fn read_recovery_key(text: &str) -> Result<DataKey> {
    let mut bytes = Zeroizing::new(Vec::with_capacity(33));
    let (mut group, mut bits, mut count) = (0u32, 0u32, 0);
    for letter in text.to_uppercase().chars().filter(|letter| letter.is_ascii_alphanumeric()) {
        let letter = match letter {
            'O' => '0',
            'I' | 'L' => '1',
            other => other,
        };
        let value = RECOVERY_LETTERS.iter().position(|known| *known as char == letter).ok_or(WRONG)?;
        group = (group << 5 | value as u32) & 0xFFFF;
        bits += 5;
        count += 1;
        if bits >= 8 && bytes.len() < 33 {
            bits -= 8;
            bytes.push((group >> bits) as u8);
        }
    }
    if count != 53 || bytes.len() != 33 || check_byte(&bytes[..32]) != bytes[32] {
        return Err(WRONG);
    }
    let mut secret = Zeroizing::new([0; 32]);
    secret.copy_from_slice(&bytes[..32]);
    Ok(secret)
}

fn open_data_key(locked: &LockedKey, secret: &Secret, user_id: u64) -> Result<DataKey> {
    if locked.format != FORMAT {
        return Err(UPDATE);
    }
    let plain = match secret {
        Secret::Passphrase(passphrase) => {
            let lock = key_from_passphrase(passphrase, &from_base64(&locked.salt)?, locked.iterations)?;
            unseal(lock.as_ref(), &locked.passphrase_nonce, &locked.passphrase_wrapped_key, &key_label("passphrase", &locked.key_id, user_id))
        }
        Secret::Recovery(recovery_key) => {
            let lock = read_recovery_key(recovery_key)?;
            unseal(lock.as_ref(), &locked.recovery_nonce, &locked.recovery_wrapped_key, &key_label("recovery", &locked.key_id, user_id))
        }
    }
    .map_err(|_| WRONG)?;
    let mut key = Zeroizing::new([0; 32]);
    if plain.len() != key.len() {
        return Err(WRONG);
    }
    key.copy_from_slice(&plain);
    Ok(key)
}

fn lock_with_passphrase(data_key: &[u8], passphrase: &str, key_id: &str, user_id: u64) -> Result<PassphraseLock> {
    let salt = random::<16>()?;
    let lock = key_from_passphrase(passphrase, &salt, FEWEST_ITERATIONS)?;
    let (nonce, wrapped) = seal(lock.as_ref(), data_key, &key_label("passphrase", key_id, user_id))?;
    Ok(PassphraseLock { iterations: FEWEST_ITERATIONS, salt: to_base64(&salt), passphrase_nonce: nonce, passphrase_wrapped_key: wrapped })
}

fn make(passphrase: &str, user_id: u64) -> Result<(Held, Made)> {
    let key_id = new_key_id()?;
    let data_key: DataKey = Zeroizing::new(random()?);
    let recovery: DataKey = Zeroizing::new(random()?);
    let (recovery_nonce, recovery_wrapped_key) = seal(recovery.as_ref(), data_key.as_ref(), &key_label("recovery", &key_id, user_id))?;
    let lock = lock_with_passphrase(data_key.as_ref(), passphrase, &key_id, user_id)?;
    let held = Held::new(data_key, &key_id, user_id);
    let locked = NewKey {
        key_id: key_id.clone(),
        format: FORMAT,
        lock,
        recovery_nonce,
        recovery_wrapped_key,
        write_proof: held.proof.to_string(),
    };
    let recovery_key = write_recovery_key(recovery.as_ref()).to_string();
    Ok((held, Made { locked, recovery_key }))
}

fn open_note(held: &Held, note: &SealedNote) -> Option<String> {
    if note.key_id.to_lowercase() != held.key_id {
        return None;
    }
    let label = note_label(&held.key_id, &note.id, held.user_id, note.version);
    let plain = unseal(held.key.as_ref(), &note.nonce, &note.ciphertext, &label).ok()?;
    std::str::from_utf8(&plain).ok().map(str::to_string)
}

fn seal_note(held: &Held, note_id: &str, version: u64, plain: &str) -> Result<Sealed> {
    let (nonce, ciphertext) = seal(held.key.as_ref(), plain.as_bytes(), &note_label(&held.key_id, note_id, held.user_id, version))?;
    Ok(Sealed { key_id: held.key_id.clone(), nonce, ciphertext, write_proof: held.proof.to_string() })
}

/// Windows serves the app's own pages over http, the other systems over the tauri scheme.
fn is_notes_page(url: &Url, dev_server: Option<&Url>) -> bool {
    let origin = |url: &Url| (url.scheme().to_string(), url.host_str().map(str::to_string), url.port());
    let (scheme, host) = if cfg!(windows) { ("http", "tauri.localhost") } else { ("tauri", "localhost") };
    let is_app_page = origin(url) == (scheme.to_string(), Some(host.to_string()), None);
    url.path() == PAGE && (is_app_page || dev_server.is_some_and(|dev_server| origin(url) == origin(dev_server)))
}

fn shows_the_notes_page(app: &AppHandle, url: tauri::Result<Url>) -> bool {
    let dev_server = app.config().build.dev_url.as_ref().filter(|_| cfg!(debug_assertions));
    url.is_ok_and(|url| is_notes_page(&url, dev_server))
}

/// The main page may open windows with any name, so the name alone proves nothing: only Rust can put a view inside the main window.
fn is_ours(view: &Webview) -> bool {
    view.label() == VIEW && view.window().label() == MAIN_WINDOW
}

fn only_the_notes_view(webview: &Webview) -> Result<()> {
    if is_ours(webview) && shows_the_notes_page(webview.app_handle(), webview.url()) {
        Ok(())
    } else {
        Err(REFUSED)
    }
}

async fn away_from_the_view<T: Send + 'static>(work: impl FnOnce() -> Result<T> + Send + 'static) -> Result<T> {
    tauri::async_runtime::spawn_blocking(work).await.map_err(|_| FAILED)?
}

#[tauri::command]
pub async fn notes_make_key(webview: Webview, notes: tauri::State<'_, Notes>, passphrase: String, user_id: u64) -> Result<Made> {
    only_the_notes_view(&webview)?;
    let wipes = notes.touch().wipes;
    let passphrase = Zeroizing::new(passphrase);
    let (held, made) = away_from_the_view(move || make(&passphrase, user_id)).await?;
    notes.unless_wiped_since(wipes)?.pending = Some(held);
    Ok(made)
}

#[tauri::command]
pub async fn notes_unlock(webview: Webview, notes: tauri::State<'_, Notes>, key: LockedKey, user_id: u64, passphrase: Option<String>, recovery_key: Option<String>) -> Result<()> {
    only_the_notes_view(&webview)?;
    let wipes = notes.touch().wipes;
    let secret = secret_of(passphrase, recovery_key)?;
    let held = away_from_the_view(move || {
        let data_key = open_data_key(&key, &secret, user_id)?;
        Ok(Held::new(data_key, &key.key_id, user_id))
    })
    .await?;
    notes.unless_wiped_since(wipes)?.active = Some(held);
    Ok(())
}

#[tauri::command]
pub fn notes_accept(webview: Webview, notes: tauri::State<'_, Notes>, key_id: String) -> Result<bool> {
    only_the_notes_view(&webview)?;
    let mut vault = notes.touch();
    if vault.pending.as_ref().is_some_and(|held| held.key_id == key_id) {
        vault.active = vault.pending.take();
        return Ok(true);
    }
    Ok(false)
}

#[tauri::command]
pub fn notes_seal(webview: Webview, notes: tauri::State<'_, Notes>, note_id: String, version: u64, plain: String) -> Result<Sealed> {
    only_the_notes_view(&webview)?;
    let plain = Zeroizing::new(plain);
    let vault = notes.touch();
    seal_note(vault.active.as_ref().ok_or(LOCKED)?, &note_id, version, &plain)
}

#[tauri::command]
pub fn notes_write_proof(webview: Webview, notes: tauri::State<'_, Notes>) -> Result<WriteProof> {
    only_the_notes_view(&webview)?;
    let vault = notes.touch();
    let held = vault.active.as_ref().ok_or(LOCKED)?;
    Ok(WriteProof { key_id: held.key_id.clone(), write_proof: held.proof.to_string() })
}

#[tauri::command]
pub fn notes_open(webview: Webview, state: tauri::State<'_, Notes>, notes: Vec<SealedNote>) -> Result<Vec<Option<String>>> {
    only_the_notes_view(&webview)?;
    let vault = state.vault();
    let held = vault.active.as_ref().ok_or(LOCKED)?;
    Ok(notes.iter().map(|note| open_note(held, note)).collect())
}

#[tauri::command]
pub async fn notes_change_passphrase(
    webview: Webview,
    notes: tauri::State<'_, Notes>,
    key: LockedKey,
    user_id: u64,
    passphrase: Option<String>,
    recovery_key: Option<String>,
    new_passphrase: String,
) -> Result<PassphraseLock> {
    only_the_notes_view(&webview)?;
    drop(notes.touch());
    let secret = secret_of(passphrase, recovery_key)?;
    let new_passphrase = Zeroizing::new(new_passphrase);
    away_from_the_view(move || {
        let data_key = open_data_key(&key, &secret, user_id)?;
        lock_with_passphrase(data_key.as_ref(), &new_passphrase, &key.key_id, user_id)
    })
    .await
}

#[tauri::command]
#[allow(clippy::too_many_arguments)]
pub async fn notes_reset(
    webview: Webview,
    state: tauri::State<'_, Notes>,
    key: LockedKey,
    user_id: u64,
    passphrase: Option<String>,
    recovery_key: Option<String>,
    new_passphrase: String,
    notes: Vec<SealedNote>,
) -> Result<Reset> {
    only_the_notes_view(&webview)?;
    let wipes = state.touch().wipes;
    let secret = secret_of(passphrase, recovery_key)?;
    let new_passphrase = Zeroizing::new(new_passphrase);
    let (held, reset) = away_from_the_view(move || {
        let old = Held::new(open_data_key(&key, &secret, user_id)?, &key.key_id, user_id);
        let (held, made) = make(&new_passphrase, user_id)?;
        let resealed = notes
            .iter()
            .map(|note| {
                let plain = Zeroizing::new(open_note(&old, note).ok_or(UNOPENABLE)?);
                let sealed = seal_note(&held, &note.id, note.version + 1, &plain)?;
                Ok(Resealed { id: note.id.clone(), version: note.version + 1, nonce: sealed.nonce, ciphertext: sealed.ciphertext })
            })
            .collect::<Result<Vec<_>>>()?;
        Ok((held, Reset { made, notes: resealed }))
    })
    .await?;
    state.unless_wiped_since(wipes)?.pending = Some(held);
    Ok(reset)
}

#[tauri::command]
pub fn notes_lock(webview: Webview, notes: tauri::State<'_, Notes>) -> Result<()> {
    only_the_notes_view(&webview)?;
    notes.vault().wipe();
    Ok(())
}

#[tauri::command]
pub fn notes_is_unlocked(webview: Webview, notes: tauri::State<'_, Notes>, used: bool) -> Result<bool> {
    only_the_notes_view(&webview)?;
    let vault = if used { notes.touch() } else { notes.vault() };
    Ok(vault.active.is_some())
}

#[tauri::command]
pub fn notes_copy(webview: Webview, notes: tauri::State<'_, Notes>, text: String) -> Result<bool> {
    only_the_notes_view(&webview)?;
    let text = Zeroizing::new(text);
    drop(notes.touch());
    let Some(copied) = clipboard::write_concealed(&webview, &text) else {
        return Ok(false);
    };
    std::thread::spawn(move || {
        std::thread::sleep(CLIPBOARD_KEPT);
        clipboard::clear_if_still(copied);
    });
    Ok(true)
}

/// Where the notes sit in the main window, in the window's own points.
#[derive(Clone, Copy, Deserialize)]
pub struct Area {
    x: f64,
    y: f64,
    width: f64,
    height: f64,
    zoom: f64,
}

fn only_the_main_view(webview: &Webview) -> Result<()> {
    if webview.label() == MAIN_WINDOW { Ok(()) } else { Err(REFUSED) }
}

fn put(view: &Webview, area: Area) {
    let _ = view.set_position(LogicalPosition::new(area.x, area.y));
    let _ = view.set_size(LogicalSize::new(area.width, area.height));
    let _ = view.set_zoom(area.zoom);
}

/// Async on purpose: on Windows a web view made from a synchronous command never appears.
#[tauri::command]
pub async fn open_notes(webview: Webview, app: AppHandle, area: Area) -> Result<()> {
    only_the_main_view(&webview)?;
    if let Some(view) = app.get_webview(VIEW) {
        if is_ours(&view) && shows_the_notes_page(&app, view.url()) {
            put(&view, area);
            let _ = view.show();
            let _ = view.set_focus();
            return Ok(());
        }
        let _ = if is_ours(&view) { view.close() } else { view.window().destroy() };
        forget_keys(&app);
        wait_while(&app, |app| app.get_webview(VIEW).is_some()).await;
    }
    let view = webview
        .window()
        .add_child(WebviewBuilder::new(VIEW, WebviewUrl::App("notes.html".into())).disable_drag_drop_handler(), LogicalPosition::new(area.x, area.y), LogicalSize::new(area.width, area.height))
        .map_err(|_| FAILED)?;
    put(&view, area);
    let _ = view.set_focus();
    Ok(())
}

/// Without an area the notes step aside for something Verba shows in front of them.
#[tauri::command]
pub async fn place_notes(webview: Webview, app: AppHandle, area: Option<Area>, takes_focus: bool) -> Result<()> {
    only_the_main_view(&webview)?;
    let Some(view) = app.get_webview(VIEW) else {
        return Ok(());
    };
    if let Some(area) = area {
        put(&view, area);
        let _ = view.show();
    } else {
        let _ = view.hide();
    }
    if takes_focus {
        let _ = if area.is_some() { view.set_focus() } else { webview.set_focus() };
    }
    Ok(())
}

#[tauri::command]
pub async fn leave_notes(webview: Webview, app: AppHandle) -> Result<()> {
    only_the_main_view(&webview)?;
    if let Some(view) = app.get_webview(VIEW) {
        let _ = view.hide();
        let _ = webview.set_focus();
        lock_soon(&app);
    }
    Ok(())
}

#[tauri::command]
pub async fn close_notes(webview: Webview, app: AppHandle) -> Result<()> {
    only_the_main_view(&webview)?;
    if app.get_webview(VIEW).is_some() {
        let _ = app.emit_to(VIEW, "notes:close", ());
        wait_while(&app, |app| app.get_webview(VIEW).is_some()).await;
        if let Some(view) = app.get_webview(VIEW) {
            let _ = view.close();
        }
    }
    forget_keys(&app);
    Ok(())
}

/// The notes page says that everything is saved and it can go.
#[tauri::command]
pub async fn notes_done(webview: Webview, app: AppHandle) -> Result<()> {
    only_the_notes_view(&webview)?;
    forget_keys(&app);
    webview.close().map_err(|_| FAILED)
}

/// Verba's own shortcuts, pressed while the notes have the keyboard.
#[tauri::command]
pub fn notes_shortcut(webview: Webview, app: AppHandle, key: String) -> Result<()> {
    only_the_notes_view(&webview)?;
    if !["j", "/", "=", "+", "-", "_", "0"].contains(&key.as_str()) {
        return Err(REFUSED);
    }
    app.emit_to(MAIN_WINDOW, "notes:shortcut", key).map_err(|_| FAILED)
}

pub fn lock_soon(app: &AppHandle) {
    ask_to_lock(app, "notes:left");
}

/// The page seals what was typed and then locks. When it does not answer, the key goes anyway.
fn ask_to_lock(app: &AppHandle, request: &str) {
    if app.get_webview(VIEW).is_none() {
        forget_keys(app);
        return;
    }
    let wipes = app.state::<Notes>().vault().wipes;
    let _ = app.emit_to(VIEW, request, ());
    let app = app.clone();
    std::thread::spawn(move || {
        std::thread::sleep(CLOSE_WAIT);
        let state = app.state::<Notes>();
        let mut vault = state.vault();
        if vault.wipes == wipes {
            vault.wipe();
            drop(vault);
            let _ = app.emit_to(VIEW, "notes:locked", ());
        }
    });
}

async fn wait_while(app: &AppHandle, is_so: fn(&AppHandle) -> bool) {
    let app = app.clone();
    let _ = away_from_the_view(move || {
        let started = SystemTime::now();
        while is_so(&app) && started.elapsed().is_ok_and(|waited| waited < CLOSE_WAIT) {
            std::thread::sleep(Duration::from_millis(100));
        }
        Ok(())
    })
    .await;
}

/// Saves what was typed before Verba goes, and asks when that is not possible.
pub fn quit(app: &AppHandle) {
    let app = app.clone();
    tauri::async_runtime::spawn(async move {
        if app.get_webview(VIEW).is_some() {
            let _ = app.emit_to(VIEW, "notes:close", ());
            wait_while(&app, |app| app.get_webview(VIEW).is_some()).await;
            forget_keys(&app);
        }
        let asking = app.clone();
        let may_quit = app.get_webview(VIEW).is_none()
            || away_from_the_view(move || {
                Ok(asking
                    .dialog()
                    .message("Some of your notes may not be saved yet.")
                    .title("Quit Verba?")
                    .buttons(MessageDialogButtons::OkCancelCustom("Quit anyway".into(), "Cancel".into()))
                    .blocking_show())
            })
            .await
            .unwrap_or(true);
        if may_quit {
            app.exit(0);
        }
    });
}

fn forget_keys(app: &AppHandle) {
    app.state::<Notes>().vault().wipe();
}

pub fn watch_for_idle_and_sleep(app: AppHandle) {
    std::thread::spawn(move || {
        let mut ticked_at = SystemTime::now();
        loop {
            std::thread::sleep(TICK);
            crate::computer_sleep::look();
            let has_slept = ticked_at.elapsed().map_or(true, |gap| gap > SLEPT_AFTER);
            ticked_at = SystemTime::now();
            let must_lock = {
                let state = app.state::<Notes>();
                let mut vault = state.0.lock().unwrap_or_else(|poisoned| poisoned.into_inner());
                vault.must_lock(has_slept)
            };
            if must_lock {
                ask_to_lock(&app, "notes:lock");
            } else if has_slept {
                let _ = app.emit_to(VIEW, "notes:locked", ());
            }
            let has_key = {
                let state = app.state::<Notes>();
                let vault = state.vault();
                vault.active.is_some() || vault.pending.is_some()
            };
            if has_key && app.get_window(MAIN_WINDOW).is_some_and(|window| !window.is_visible().unwrap_or(true)) {
                lock_soon(&app);
            }
        }
    });
}

#[cfg(target_os = "macos")]
mod clipboard {
    use std::ffi::{c_char, c_void, CStr, CString};

    type Id = *mut c_void;

    #[link(name = "AppKit", kind = "framework")]
    extern "C" {}

    #[link(name = "objc")]
    extern "C" {
        fn objc_getClass(name: *const c_char) -> Id;
        fn sel_registerName(name: *const c_char) -> Id;
        fn objc_msgSend();
        fn objc_autoreleasePoolPush() -> Id;
        fn objc_autoreleasePoolPop(pool: Id);
    }

    unsafe fn send(receiver: Id, selector: &CStr) -> Id {
        let call: unsafe extern "C" fn(Id, Id) -> Id = std::mem::transmute(objc_msgSend as unsafe extern "C" fn());
        call(receiver, sel_registerName(selector.as_ptr()))
    }

    unsafe fn text(value: &CStr) -> Id {
        let call: unsafe extern "C" fn(Id, Id, *const c_char) -> Id = std::mem::transmute(objc_msgSend as unsafe extern "C" fn());
        call(objc_getClass(c"NSString".as_ptr()), sel_registerName(c"stringWithUTF8String:".as_ptr()), value.as_ptr())
    }

    unsafe fn set(pasteboard: Id, value: &CStr, kind: &CStr) -> bool {
        let call: unsafe extern "C" fn(Id, Id, Id, Id) -> bool = std::mem::transmute(objc_msgSend as unsafe extern "C" fn());
        call(pasteboard, sel_registerName(c"setString:forType:".as_ptr()), text(value), text(kind))
    }

    unsafe fn with_pasteboard<T>(work: impl FnOnce(Id) -> T) -> T {
        let pool = objc_autoreleasePoolPush();
        let done = work(send(objc_getClass(c"NSPasteboard".as_ptr()), c"generalPasteboard"));
        objc_autoreleasePoolPop(pool);
        done
    }

    pub fn write_concealed(_webview: &tauri::Webview, value: &str) -> Option<isize> {
        let value = zeroize::Zeroizing::new(CString::new(value.replace('\0', "")).ok()?.into_bytes_with_nul());
        let value = CStr::from_bytes_with_nul(&value).ok()?;
        unsafe {
            with_pasteboard(|pasteboard| {
                send(pasteboard, c"clearContents");
                let is_written = set(pasteboard, value, c"public.utf8-plain-text");
                set(pasteboard, c"", c"org.nspasteboard.ConcealedType");
                is_written.then(|| send(pasteboard, c"changeCount") as isize)
            })
        }
    }

    pub fn clear_if_still(copied: isize) {
        unsafe {
            with_pasteboard(|pasteboard| {
                if send(pasteboard, c"changeCount") as isize == copied {
                    send(pasteboard, c"clearContents");
                }
            })
        }
    }
}

#[cfg(windows)]
mod clipboard {
    use windows_sys::Win32::Foundation::{GlobalFree, HWND};
    use windows_sys::Win32::System::DataExchange::{CloseClipboard, EmptyClipboard, GetClipboardSequenceNumber, OpenClipboard, RegisterClipboardFormatW, SetClipboardData};
    use windows_sys::Win32::System::Memory::{GlobalAlloc, GlobalLock, GlobalUnlock, GMEM_MOVEABLE};

    const UNICODE_TEXT: u32 = 13;

    fn wide(text: &str) -> Vec<u16> {
        text.encode_utf16().chain([0]).collect()
    }

    unsafe fn put(format: u32, bytes: *const u8, length: usize) -> bool {
        let memory = GlobalAlloc(GMEM_MOVEABLE, length);
        if memory.is_null() {
            return false;
        }
        let target = GlobalLock(memory);
        if target.is_null() {
            GlobalFree(memory);
            return false;
        }
        std::ptr::copy_nonoverlapping(bytes, target.cast::<u8>(), length);
        GlobalUnlock(memory);
        if SetClipboardData(format, memory).is_null() {
            GlobalFree(memory);
            return false;
        }
        true
    }

    pub fn write_concealed(webview: &tauri::Webview, value: &str) -> Option<isize> {
        let owner = webview.window().hwnd().ok()?.0 as HWND;
        let value = zeroize::Zeroizing::new(wide(value));
        let no = 0u32.to_le_bytes();
        unsafe {
            if OpenClipboard(owner) == 0 {
                return None;
            }
            EmptyClipboard();
            for name in ["ExcludeClipboardContentFromMonitorProcessing", "CanIncludeInClipboardHistory", "CanUploadToCloudClipboard"] {
                put(RegisterClipboardFormatW(wide(name).as_ptr()), no.as_ptr(), no.len());
            }
            let is_written = put(UNICODE_TEXT, value.as_ptr().cast(), value.len() * 2);
            CloseClipboard();
            is_written.then(|| GetClipboardSequenceNumber() as isize)
        }
    }

    pub fn clear_if_still(copied: isize) {
        unsafe {
            if GetClipboardSequenceNumber() as isize == copied && OpenClipboard(std::ptr::null_mut()) != 0 {
                EmptyClipboard();
                CloseClipboard();
            }
        }
    }
}

#[cfg(not(any(target_os = "macos", windows)))]
mod clipboard {
    pub fn write_concealed(_webview: &tauri::Webview, _value: &str) -> Option<isize> {
        None
    }

    pub fn clear_if_still(_copied: isize) {}
}

#[cfg(test)]
mod tests {
    use super::*;
    use serde_json::Value;

    fn fixture() -> Value {
        serde_json::from_str(include_str!("../../../../tests/fixtures/verba-notes-format-1.json")).unwrap()
    }

    fn text(value: &Value) -> String {
        value.as_str().unwrap().to_string()
    }

    fn open_with(passphrase: Option<String>, recovery_key: Option<String>) -> Held {
        let fixture = fixture();
        let locked: LockedKey = serde_json::from_value(fixture["key"].clone()).unwrap();
        let user_id = fixture["user_id"].as_u64().unwrap();
        let key = open_data_key(&locked, &secret_of(passphrase, recovery_key).unwrap(), user_id).unwrap();
        Held::new(key, &locked.key_id, user_id)
    }

    #[test]
    fn the_fixture_opens_with_both_secrets_and_nothing_else() {
        let fixture = fixture();
        let sealed: SealedNote = serde_json::from_value(fixture["sealed"].clone()).unwrap();
        let by_passphrase = open_with(Some(text(&fixture["passphrase"])), None);
        let by_recovery = open_with(None, Some(text(&fixture["recovery_key"])));
        let typed_loosely = text(&fixture["recovery_key"]).to_lowercase().replace('-', " ").replace('0', "o").replace('1', "l");
        let by_loose_recovery = open_with(None, Some(typed_loosely));

        for held in [&by_passphrase, &by_recovery, &by_loose_recovery] {
            let plain = open_note(held, &sealed).unwrap();
            assert_eq!(serde_json::from_str::<Value>(&plain).unwrap(), fixture["note"]);

            let again = seal_note(held, &sealed.id, sealed.version + 1, &plain).unwrap();
            let saved = SealedNote { id: sealed.id.clone(), key_id: again.key_id, version: sealed.version + 1, nonce: again.nonce, ciphertext: again.ciphertext };
            assert_eq!(serde_json::from_str::<Value>(&open_note(held, &saved).unwrap()).unwrap(), fixture["note"]);
        }

        let other = |change: fn(&mut SealedNote)| {
            let mut note: SealedNote = serde_json::from_value(fixture["sealed"].clone()).unwrap();
            change(&mut note);
            open_note(&by_passphrase, &note)
        };
        assert!(other(|note| note.version += 1).is_none());
        assert!(other(|note| note.id = "01mamcgebc6rptv1m556mwmd49".into()).is_none());
        assert!(other(|note| note.key_id = "234e025a-d7dd-41ff-91dd-c6afdf9cb977".into()).is_none());
        assert!(open_note(&Held { user_id: 8, ..by_passphrase.clone() }, &sealed).is_none());
        assert!(open_note(&Held { key_id: "234e025a-d7dd-41ff-91dd-c6afdf9cb977".into(), ..by_passphrase.clone() }, &sealed).is_none());
    }

    #[test]
    fn a_weak_lock_a_wrong_secret_and_another_format_are_refused() {
        let fixture = fixture();
        let passphrase = Secret::Passphrase(Zeroizing::new(text(&fixture["passphrase"])));
        let locked = |field: &str, value: Value| {
            let mut key = fixture["key"].clone();
            key[field] = value;
            serde_json::from_value::<LockedKey>(key).unwrap()
        };

        assert_eq!(open_data_key(&locked("iterations", 599_999.into()), &passphrase, 7).err(), Some(REFUSED));
        assert_eq!(open_data_key(&locked("iterations", 10_000_001.into()), &passphrase, 7).err(), Some(REFUSED));
        assert_eq!(open_data_key(&locked("format", 2.into()), &passphrase, 7).err(), Some(UPDATE));
        assert_eq!(open_data_key(&locked("format", 1.into()), &passphrase, 8).err(), Some(WRONG));
        assert_eq!(read_recovery_key("2M17").err(), Some(WRONG));
        let recovery_key = text(&fixture["recovery_key"]);
        assert_eq!(write_recovery_key(read_recovery_key(&recovery_key).unwrap().as_ref()).as_str(), recovery_key);
    }

    #[test]
    fn a_new_key_opens_with_both_of_its_secrets() {
        let (held, made) = make("copper river lantern candle fable stone amber", 7).unwrap();
        let locked: LockedKey = serde_json::from_value(serde_json::to_value(&made.locked).unwrap()).unwrap();
        let secrets = [secret_of(Some("copper river lantern candle fable stone amber".into()), None), secret_of(None, Some(made.recovery_key.clone()))];

        for secret in secrets {
            assert_eq!(open_data_key(&locked, &secret.unwrap(), 7).unwrap().as_ref(), held.key.as_ref());
        }
        assert_eq!(serde_json::to_value(&made.locked).unwrap()["write_proof"], held.proof.as_str());
        assert_eq!(made.recovery_key.len(), 66);
        assert_eq!(to_base64(&from_base64("AQI=").unwrap()), "AQI=");
    }

    #[test]
    fn the_write_proof_is_the_one_in_the_fixture() {
        let fixture = fixture();
        let held = open_with(Some(text(&fixture["passphrase"])), None);
        assert_eq!(held.proof.as_str(), text(&fixture["write_proof"]));
    }

    #[test]
    fn only_the_apps_own_notes_page_is_answered() {
        let url = |text: &str| Url::parse(text).unwrap();
        let app_page = if cfg!(windows) { "http://tauri.localhost/notes.html" } else { "tauri://localhost/notes.html" };
        let dev_server = url("http://localhost:1420");
        assert!(is_notes_page(&url(app_page), None));
        assert!(is_notes_page(&url("http://localhost:1420/notes.html"), Some(&dev_server)));
        for other in ["http://localhost:1420/notes.html", "http://localhost:1421/notes.html", "https://example.com/notes.html", "tauri://localhost/index.html"] {
            assert!(!is_notes_page(&url(other), None), "{other}");
        }
    }

    #[test]
    fn five_minutes_without_use_drops_the_key() {
        let notes = Notes::default();
        notes.touch().active = Some(Held::new(Zeroizing::new([1; 32]), "key", 7));
        assert!(notes.vault().active.is_some());

        assert!(!notes.vault().must_lock(false));

        notes.0.lock().unwrap().used_at = SystemTime::now() - IDLE_LIMIT;
        assert!(notes.vault().must_lock(false));
        assert!(notes.vault().active.is_some());

        notes.0.lock().unwrap().used_at = SystemTime::now() - IDLE_LIMIT - LOCK_GRACE;
        assert!(notes.vault().active.is_none());
    }

    #[test]
    fn after_a_long_sleep_the_page_can_still_seal_what_was_typed() {
        let notes = Notes::default();
        notes.touch().active = Some(Held::new(Zeroizing::new([1; 32]), "key", 7));
        notes.0.lock().unwrap().used_at = SystemTime::now() - IDLE_LIMIT * 10;

        assert!(notes.0.lock().unwrap().must_lock(true));
        assert!(notes.vault().active.is_some());
    }

    #[test]
    fn a_key_worked_out_while_the_notes_were_locked_is_not_kept() {
        let notes = Notes::default();
        let wipes = notes.touch().wipes;
        assert!(notes.unless_wiped_since(wipes).is_ok());
        notes.vault().wipe();
        assert_eq!(notes.unless_wiped_since(wipes).err(), Some(LOCKED));
    }
}
