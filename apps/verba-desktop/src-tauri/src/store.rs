use std::path::PathBuf;
use std::sync::Mutex;

use rusqlite::{params, Connection, ErrorCode};
use serde::{Deserialize, Serialize};
use tauri::{AppHandle, Manager};

const SCHEMA_VERSION: i64 = 3;

const SCHEMA_STEPS: &[&str] = &[
    "CREATE TABLE IF NOT EXISTS messages (chat TEXT NOT NULL, id INTEGER NOT NULL, sealed TEXT NOT NULL, PRIMARY KEY (chat, id)) WITHOUT ROWID",
    "CREATE TABLE IF NOT EXISTS preferences (key TEXT PRIMARY KEY, value TEXT NOT NULL) WITHOUT ROWID",
    "CREATE TABLE IF NOT EXISTS opened_chats (chat TEXT PRIMARY KEY, opened_at INTEGER NOT NULL) WITHOUT ROWID",
];
const KEEP_PER_CHAT: i64 = 200;
const KEEP_UNOPENED_SECONDS: i64 = 60 * 24 * 60 * 60;
const STORED_CHATS: &str = "WITH RECURSIVE stored (chat) AS (SELECT MIN(chat) FROM messages UNION ALL SELECT (SELECT MIN(chat) FROM messages WHERE chat > stored.chat) FROM stored WHERE stored.chat IS NOT NULL) SELECT chat FROM stored WHERE chat IS NOT NULL";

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

fn prepare(connection: &mut Connection) -> rusqlite::Result<()> {
    connection.pragma_update(None, "journal_mode", "WAL")?;
    connection.pragma_update(None, "synchronous", "NORMAL")?;
    connection.busy_timeout(std::time::Duration::from_secs(5))?;
    let transaction = connection.transaction()?;
    for step in SCHEMA_STEPS {
        transaction.execute_batch(step)?;
    }
    let version: i64 = transaction.pragma_query_value(None, "user_version", |row| row.get(0))?;
    if version < SCHEMA_VERSION {
        transaction.pragma_update(None, "user_version", SCHEMA_VERSION)?;
    }
    transaction.commit()
}

fn seconds_now() -> i64 {
    std::time::SystemTime::now().duration_since(std::time::UNIX_EPOCH).map_or(0, |elapsed| elapsed.as_secs() as i64)
}

fn stored_chats(connection: &Connection) -> rusqlite::Result<Vec<String>> {
    let mut statement = connection.prepare(STORED_CHATS)?;
    let chats = statement.query_map([], |row| row.get(0))?;
    chats.collect()
}

fn mark_opened(connection: &Connection, chat: &str, now: i64) -> rusqlite::Result<()> {
    connection
        .execute("INSERT INTO opened_chats (chat, opened_at) VALUES (?1, ?2) ON CONFLICT (chat) DO UPDATE SET opened_at = excluded.opened_at", params![chat, now])
        .map(|_| ())
}

fn forget_chat(connection: &mut Connection, chat: &str) -> rusqlite::Result<()> {
    let transaction = connection.transaction()?;
    transaction.execute("DELETE FROM messages WHERE chat = ?1", params![chat])?;
    transaction.execute("DELETE FROM opened_chats WHERE chat = ?1", params![chat])?;
    transaction.commit()
}

fn forget_unopened(connection: &mut Connection, now: i64) -> rusqlite::Result<()> {
    for chat in stored_chats(connection)? {
        connection.execute("INSERT INTO opened_chats (chat, opened_at) VALUES (?1, ?2) ON CONFLICT (chat) DO NOTHING", params![chat, now])?;
        let opened_at: i64 = connection.query_row("SELECT opened_at FROM opened_chats WHERE chat = ?1", params![chat], |row| row.get(0))?;
        if opened_at < now - KEEP_UNOPENED_SECONDS {
            forget_chat(connection, &chat)?;
        }
    }
    Ok(())
}

fn is_unreadable(error: &rusqlite::Error) -> bool {
    matches!(error.sqlite_error_code(), Some(ErrorCode::DatabaseCorrupt | ErrorCode::NotADatabase))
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
        let mut connection = Connection::open(path)?;
        prepare(&mut connection)?;
        Ok(connection)
    };
    let mut connection = match open(&file) {
        Ok(connection) => connection,
        Err(error) if is_unreadable(&error) => {
            let _ = std::fs::remove_file(&file);
            let _ = std::fs::remove_file(file.with_extension("sqlite-wal"));
            let _ = std::fs::remove_file(file.with_extension("sqlite-shm"));
            open(&file).map_err(|error| error.to_string())?
        }
        Err(error) => return Err(error.to_string()),
    };
    let _ = forget_unopened(&mut connection, seconds_now());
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
    with_store(user_id, |connection| forget_chat(connection, &chat))
}

#[tauri::command]
pub fn store_chats(user_id: u64) -> Result<Vec<String>, String> {
    with_store(user_id, |connection| stored_chats(connection))
}

#[tauri::command]
pub fn store_opened(user_id: u64, chat: String) -> Result<(), String> {
    with_store(user_id, |connection| mark_opened(connection, &chat, seconds_now()))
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

#[cfg(test)]
mod tests {
    use super::*;

    fn version_of(connection: &Connection) -> i64 {
        connection.pragma_query_value(None, "user_version", |row| row.get(0)).unwrap()
    }

    fn count(connection: &Connection, table: &str) -> i64 {
        connection.query_row(&format!("SELECT COUNT(*) FROM {table}"), [], |row| row.get(0)).unwrap()
    }

    #[test]
    fn a_new_file_gets_every_table_and_the_current_version() {
        let mut connection = Connection::open_in_memory().unwrap();
        prepare(&mut connection).unwrap();
        assert_eq!(version_of(&connection), SCHEMA_VERSION);
        assert_eq!(count(&connection, "messages"), 0);
        assert_eq!(count(&connection, "preferences"), 0);
    }

    #[test]
    fn a_file_from_the_first_schema_keeps_its_messages() {
        let mut connection = Connection::open_in_memory().unwrap();
        connection.execute_batch("CREATE TABLE messages (chat TEXT NOT NULL, id INTEGER NOT NULL, sealed TEXT NOT NULL, PRIMARY KEY (chat, id)) WITHOUT ROWID; INSERT INTO messages VALUES ('chat', 1, 'sealed'); PRAGMA user_version = 1;").unwrap();
        prepare(&mut connection).unwrap();
        assert_eq!(count(&connection, "messages"), 1);
        assert_eq!(count(&connection, "preferences"), 0);
        assert_eq!(version_of(&connection), SCHEMA_VERSION);
    }

    #[test]
    fn a_file_from_a_newer_app_is_used_as_it_is() {
        let mut connection = Connection::open_in_memory().unwrap();
        connection
            .execute_batch(
                "CREATE TABLE messages (chat TEXT NOT NULL, id INTEGER NOT NULL, sealed TEXT NOT NULL, edited_at INTEGER, PRIMARY KEY (chat, id)) WITHOUT ROWID;
                 CREATE TABLE preferences (key TEXT PRIMARY KEY, value TEXT NOT NULL) WITHOUT ROWID;
                 CREATE TABLE outbox (id INTEGER PRIMARY KEY, body TEXT NOT NULL);
                 INSERT INTO messages VALUES ('chat', 1, 'sealed', 5);
                 INSERT INTO preferences VALUES ('emoji.tone', '3');
                 INSERT INTO outbox VALUES (1, 'waiting');
                 PRAGMA user_version = 9;",
            )
            .unwrap();
        prepare(&mut connection).unwrap();
        assert_eq!(version_of(&connection), 9);
        assert_eq!(count(&connection, "messages"), 1);
        assert_eq!(count(&connection, "outbox"), 1);
        let sealed: String = connection.query_row("SELECT sealed FROM messages WHERE chat = 'chat' AND id = 1", [], |row| row.get(0)).unwrap();
        assert_eq!(sealed, "sealed");
        connection.execute("INSERT INTO messages (chat, id, sealed) VALUES ('chat', 2, 'newer') ON CONFLICT (chat, id) DO UPDATE SET sealed = excluded.sealed", []).unwrap();
        let tone: String = connection.query_row("SELECT value FROM preferences WHERE key = 'emoji.tone'", [], |row| row.get(0)).unwrap();
        assert_eq!(tone, "3");
    }

    #[test]
    fn opening_again_changes_nothing() {
        let mut connection = Connection::open_in_memory().unwrap();
        prepare(&mut connection).unwrap();
        connection.execute("INSERT INTO messages (chat, id, sealed) VALUES ('chat', 1, 'sealed')", []).unwrap();
        connection.execute("INSERT INTO preferences (key, value) VALUES ('emoji.tone', '2')", []).unwrap();
        prepare(&mut connection).unwrap();
        prepare(&mut connection).unwrap();
        assert_eq!(count(&connection, "messages"), 1);
        assert_eq!(count(&connection, "preferences"), 1);
        assert_eq!(version_of(&connection), SCHEMA_VERSION);
    }

    #[test]
    fn every_stored_chat_is_listed_once() {
        let mut connection = Connection::open_in_memory().unwrap();
        prepare(&mut connection).unwrap();
        assert!(stored_chats(&connection).unwrap().is_empty());
        connection.execute_batch("INSERT INTO messages (chat, id, sealed) VALUES ('slack:7', 1766465432123456, 'a'), ('01CHAT', 1, 'b'), ('01CHAT', 2, 'c'), ('slack:12', 1, 'd')").unwrap();
        assert_eq!(stored_chats(&connection).unwrap(), ["01CHAT", "slack:12", "slack:7"]);
    }

    #[test]
    fn only_chats_not_opened_for_sixty_days_are_dropped() {
        let mut connection = Connection::open_in_memory().unwrap();
        connection.execute_batch("CREATE TABLE messages (chat TEXT NOT NULL, id INTEGER NOT NULL, sealed TEXT NOT NULL, PRIMARY KEY (chat, id)) WITHOUT ROWID; INSERT INTO messages VALUES ('from an older app', 1, 'a'), ('old', 1, 'b'), ('recent', 1, 'c'); PRAGMA user_version = 2;").unwrap();
        prepare(&mut connection).unwrap();
        let now = 2_000_000_000;
        mark_opened(&connection, "old", now - KEEP_UNOPENED_SECONDS - 1).unwrap();
        mark_opened(&connection, "recent", now - KEEP_UNOPENED_SECONDS + 1).unwrap();
        forget_unopened(&mut connection, now).unwrap();
        assert_eq!(stored_chats(&connection).unwrap(), ["from an older app", "recent"]);
        assert_eq!(count(&connection, "opened_chats"), 2);
        mark_opened(&connection, "recent", now).unwrap();
        forget_unopened(&mut connection, now + KEEP_UNOPENED_SECONDS + 1).unwrap();
        assert!(stored_chats(&connection).unwrap().is_empty());
    }

    #[test]
    fn only_a_damaged_file_counts_as_unreadable() {
        let damaged = rusqlite::Error::SqliteFailure(rusqlite::ffi::Error::new(rusqlite::ffi::SQLITE_NOTADB), None);
        let busy = rusqlite::Error::SqliteFailure(rusqlite::ffi::Error::new(rusqlite::ffi::SQLITE_BUSY), None);
        assert!(is_unreadable(&damaged));
        assert!(!is_unreadable(&busy));
    }
}
