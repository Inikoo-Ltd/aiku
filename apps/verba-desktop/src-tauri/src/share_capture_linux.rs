use serde::Serialize;
use tauri::ipc::{Channel, InvokeResponseBody, Response};

const USE_SYSTEM_PICKER: &str = "On Linux the system picker shares the screen.";

#[derive(Serialize)]
pub struct ShareSource {}

#[tauri::command]
pub fn list_share_sources() -> Result<Vec<ShareSource>, String> {
    Err(USE_SYSTEM_PICKER.to_string())
}

#[tauri::command]
pub async fn share_source_thumbnail(id: String) -> Result<Response, String> {
    let _ = id;
    Err(USE_SYSTEM_PICKER.to_string())
}

#[tauri::command]
pub fn start_share_capture(id: String, fps: u32, on_frame: Channel<InvokeResponseBody>) -> Result<(), String> {
    let _ = (id, fps, on_frame);
    Err(USE_SYSTEM_PICKER.to_string())
}

#[tauri::command]
pub fn stop_share_capture() {}
