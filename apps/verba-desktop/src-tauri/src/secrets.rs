use keyring::{Entry, Error};

const ALLOWED_NAMES: [&str; 2] = ["session-token", "local-data-key"];

fn entry_for(app: &tauri::AppHandle, name: &str) -> Result<Entry, String> {
    if !ALLOWED_NAMES.contains(&name) {
        return Err(format!("{name} is not a Verba secret"));
    }
    Entry::new(&app.config().identifier, name).map_err(|error| error.to_string())
}

#[tauri::command]
pub fn secret_get(app: tauri::AppHandle, name: String) -> Result<Option<String>, String> {
    match entry_for(&app, &name)?.get_password() {
        Ok(value) => Ok(Some(value)),
        Err(Error::NoEntry) => Ok(None),
        Err(error) => Err(error.to_string()),
    }
}

#[tauri::command]
pub fn secret_set(app: tauri::AppHandle, name: String, value: String) -> Result<(), String> {
    entry_for(&app, &name)?
        .set_password(&value)
        .map_err(|error| error.to_string())
}

#[tauri::command]
pub fn secret_delete(app: tauri::AppHandle, name: String) -> Result<(), String> {
    match entry_for(&app, &name)?.delete_credential() {
        Ok(()) | Err(Error::NoEntry) => Ok(()),
        Err(error) => Err(error.to_string()),
    }
}
