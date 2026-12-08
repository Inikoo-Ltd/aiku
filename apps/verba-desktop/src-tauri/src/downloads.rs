use std::collections::HashSet;
use std::path::PathBuf;
use std::sync::Mutex;

use tauri::ipc::{InvokeBody, Request};

static SAVED: Mutex<Option<HashSet<PathBuf>>> = Mutex::new(None);

fn remember(path: &PathBuf) {
    if let Ok(mut saved) = SAVED.lock() {
        saved.get_or_insert_with(HashSet::new).insert(path.clone());
    }
}

fn was_saved_here(path: &str) -> Option<PathBuf> {
    let path = PathBuf::from(path);
    let saved = SAVED.lock().ok()?;
    saved.as_ref()?.contains(&path).then_some(path)
}

#[tauri::command]
pub fn save_download(request: Request<'_>) -> Result<(), String> {
    let target = request
        .headers()
        .get("x-save-path")
        .and_then(|value| value.to_str().ok())
        .map(|value| percent_decode(value))
        .ok_or_else(|| "No place to save the file was given.".to_string())?;
    let InvokeBody::Raw(bytes) = request.body() else {
        return Err("The file could not be read.".to_string());
    };
    let path = PathBuf::from(&target);
    std::fs::write(&path, bytes).map_err(|error| error.to_string())?;
    remember(&path);
    Ok(())
}

#[tauri::command]
pub fn open_download(path: String) -> Result<(), String> {
    let path = was_saved_here(&path).ok_or_else(|| "That file was not saved by Verba.".to_string())?;
    tauri_plugin_opener::open_path(path, None::<&str>).map_err(|error| error.to_string())
}

#[tauri::command]
pub fn show_download(path: String) -> Result<(), String> {
    let path = was_saved_here(&path).ok_or_else(|| "That file was not saved by Verba.".to_string())?;
    tauri_plugin_opener::reveal_item_in_dir(path).map_err(|error| error.to_string())
}

fn percent_decode(value: &str) -> String {
    let bytes = value.as_bytes();
    let mut decoded = Vec::with_capacity(bytes.len());
    let mut index = 0;
    while index < bytes.len() {
        if bytes[index] == b'%' && index + 2 < bytes.len() {
            if let Ok(byte) = u8::from_str_radix(&value[index + 1..index + 3], 16) {
                decoded.push(byte);
                index += 3;
                continue;
            }
        }
        decoded.push(bytes[index]);
        index += 1;
    }
    String::from_utf8_lossy(&decoded).into_owned()
}
