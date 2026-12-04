use keyring::{Entry, Error};

const KEYCHAIN_SERVICE: &str = "io.aiku.verba";
const ALLOWED_NAMES: [&str; 2] = ["session-token", "local-data-key"];

fn entry_for(name: &str) -> Result<Entry, String> {
    if !ALLOWED_NAMES.contains(&name) {
        return Err(format!("{name} is not a Verba secret"));
    }
    Entry::new(KEYCHAIN_SERVICE, name).map_err(|error| error.to_string())
}

#[tauri::command]
pub fn secret_get(name: String) -> Result<Option<String>, String> {
    match entry_for(&name)?.get_password() {
        Ok(value) => Ok(Some(value)),
        Err(Error::NoEntry) => Ok(None),
        Err(error) => Err(error.to_string()),
    }
}

#[tauri::command]
pub fn secret_set(name: String, value: String) -> Result<(), String> {
    entry_for(&name)?
        .set_password(&value)
        .map_err(|error| error.to_string())
}

#[tauri::command]
pub fn secret_delete(name: String) -> Result<(), String> {
    match entry_for(&name)?.delete_credential() {
        Ok(()) | Err(Error::NoEntry) => Ok(()),
        Err(error) => Err(error.to_string()),
    }
}
