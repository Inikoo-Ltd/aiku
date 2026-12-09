use std::path::PathBuf;
use std::sync::Mutex;

use rusqlite::{params, Connection};
use serde::{Deserialize, Serialize};
use tauri::{AppHandle, Manager};

const SCHEMA_VERSION: i64 = 2;
const KEEP_PER_CHAT: i64 = 1000;

struct OpenStore {
    user_id: u64,
    connection: Connection,
}

static STORE: Mutex<Option<OpenStore>> = Mutex::new(None);

#[derive(Deserialize)]
pub struct StoredRowIn {
    id: i64,
    sealed: String,
}

#[derive(Serialize)]
pub struct StoredRowOut {
    id: i64,
    sealed: String,
}

fn file_for(app: &AppHandle, user_id: u64) -> Result<PathBuf, String> {
    let folder = app.path().app_data_dir().map_err(|error| error.to_string())?;
    std::fs::create_dir_all(&folder).map_err(|error| error.to_string())?;
    Ok(folder.join(format!("verba-store-{user_id}.sqlite")))
}

fn prepare(connection: &Connection) -> rusqlite::Result<()> {
    connection.pragma_update(None, "journal_mode", "WAL")?;
    connection.pragma_update(None, "synchronous", "NORMAL")?;
    let version: i64 = connection.pragma_query_value(None, "user_version", |row| row.get(0))?;
    if version != SCHEMA_VERSION {
        if version != 1 {
            connection.execute_batch(
                "DROP TABLE IF EXISTS messages;
                 CREATE TABLE messages (chat TEXT NOT NULL, id INTEGER NOT NULL, sealed TEXT NOT NULL, PRIMARY KEY (chat, id)) WITHOUT ROWID;",
            )?;
        }
        connection.execute_batch("CREATE TABLE IF NOT EXISTS preferences (key TEXT PRIMARY KEY, value TEXT NOT NULL) WITHOUT ROWID;")?;
        connection.pragma_update(None, "user_version", SCHEMA_VERSION)?;
    }
    Ok(())
}

fn with_store<T>(user_id: u64, work: impl FnOnce(&mut Connection) -> rusqlite::Result<T>) -> Result<T, String> {
    let mut guard = STORE.lock().map_err(|error| error.to_string())?;
    let store = guard.as_mut().filter(|store| store.user_id == user_id).ok_or_else(|| "The local store is not open.".to_string())?;
    work(&mut store.connection).map_err(|error| error.to_string())
}

#[tauri::command]
pub fn store_open(app: AppHandle, user_id: u64) -> Result<(), String> {
    let mut guard = STORE.lock().map_err(|error| error.to_string())?;
    if guard.as_ref().is_some_and(|store| store.user_id == user_id) {
        return Ok(());
    }
    *guard = None;
    let file = file_for(&app, user_id)?;
    let open = |path: &PathBuf| -> rusqlite::Result<Connection> {
        let connection = Connection::open(path)?;
        prepare(&connection)?;
        Ok(connection)
    };
    let connection = match open(&file) {
        Ok(connection) => connection,
        Err(_) => {
            let _ = std::fs::remove_file(&file);
            let _ = std::fs::remove_file(file.with_extension("sqlite-wal"));
            let _ = std::fs::remove_file(file.with_extension("sqlite-shm"));
            open(&file).map_err(|error| error.to_string())?
        }
    };
    *guard = Some(OpenStore { user_id, connection });
    Ok(())
}

#[tauri::command]
pub fn store_read(user_id: u64, chat: String, limit: i64) -> Result<Vec<StoredRowOut>, String> {
    with_store(user_id, |connection| {
        let mut statement = connection.prepare("SELECT id, sealed FROM (SELECT id, sealed FROM messages WHERE chat = ?1 ORDER BY id DESC LIMIT ?2) ORDER BY id ASC")?;
        let rows = statement.query_map(params![chat, limit], |row| Ok(StoredRowOut { id: row.get(0)?, sealed: row.get(1)? }))?;
        rows.collect()
    })
}

#[tauri::command]
pub fn store_write(user_id: u64, chat: String, rows: Vec<StoredRowIn>, forget_between: Option<(i64, i64)>, forget_all: Option<bool>) -> Result<(), String> {
    with_store(user_id, |connection| {
        let transaction = connection.transaction()?;
        if forget_all.unwrap_or(false) {
            transaction.execute("DELETE FROM messages WHERE chat = ?1", params![chat])?;
        } else if let Some((from, to)) = forget_between {
            transaction.execute("DELETE FROM messages WHERE chat = ?1 AND id BETWEEN ?2 AND ?3", params![chat, from, to])?;
        }
        {
            let mut insert = transaction.prepare("INSERT INTO messages (chat, id, sealed) VALUES (?1, ?2, ?3) ON CONFLICT (chat, id) DO UPDATE SET sealed = excluded.sealed")?;
            for row in &rows {
                insert.execute(params![chat, row.id, row.sealed])?;
            }
        }
        transaction.execute(
            "DELETE FROM messages WHERE chat = ?1 AND id NOT IN (SELECT id FROM messages WHERE chat = ?1 ORDER BY id DESC LIMIT ?2)",
            params![chat, KEEP_PER_CHAT],
        )?;
        transaction.commit()
    })
}

#[tauri::command]
pub fn store_get_preference(user_id: u64, key: String) -> Result<Option<String>, String> {
    with_store(user_id, |connection| {
        let mut statement = connection.prepare("SELECT value FROM preferences WHERE key = ?1")?;
        let mut rows = statement.query(params![key])?;
        rows.next()?.map(|row| row.get(0)).transpose()
    })
}

#[tauri::command]
pub fn store_set_preference(user_id: u64, key: String, value: String) -> Result<(), String> {
    with_store(user_id, |connection| {
        connection
            .execute("INSERT INTO preferences (key, value) VALUES (?1, ?2) ON CONFLICT (key) DO UPDATE SET value = excluded.value", params![key, value])
            .map(|_| ())
    })
}

#[tauri::command]
pub fn store_forget_chat(user_id: u64, chat: String) -> Result<(), String> {
    with_store(user_id, |connection| connection.execute("DELETE FROM messages WHERE chat = ?1", params![chat]).map(|_| ()))
}

#[tauri::command]
pub fn store_erase(app: AppHandle, user_id: u64) -> Result<(), String> {
    if let Ok(mut guard) = STORE.lock() {
        if guard.as_ref().is_some_and(|store| store.user_id == user_id) {
            *guard = None;
        }
    }
    let file = file_for(&app, user_id)?;
    for path in [file.clone(), file.with_extension("sqlite-wal"), file.with_extension("sqlite-shm")] {
        if path.exists() {
            std::fs::remove_file(&path).map_err(|error| error.to_string())?;
        }
    }
    Ok(())
}
