use serde::Serialize;
use tauri::async_runtime::spawn_blocking;
use tauri::{AppHandle, Emitter, Manager, State};
use tauri_plugin_autostart::ManagerExt;

use crate::computer;
use crate::engine::vault::SystemVault;
use crate::engine::{ConnectAnswer, Engine, Snapshot};
use crate::printing::ThisComputer;

const SERVER: &str = env!("TINTA_SERVER");
const CHANGED: &str = "station-changed";

#[derive(Clone, Serialize)]
pub struct Station {
    #[serde(flatten)]
    snapshot: Snapshot,
    server: &'static str,
    starts_with_computer: bool,
    is_sleep_off: Option<bool>,
}

fn station_from(app: &AppHandle, snapshot: Option<Snapshot>) -> Option<Station> {
    Some(Station {
        snapshot: snapshot?,
        server: SERVER,
        starts_with_computer: app.autolaunch().is_enabled().unwrap_or(false),
        is_sleep_off: computer::is_sleep_off(),
    })
}

pub fn start(app: &AppHandle) {
    let window = app.clone();
    let engine = Engine::new(SERVER, computer::name(), Box::new(SystemVault::new(SERVER)), Box::new(ThisComputer), move |snapshot| {
        let _ = window.emit(CHANGED, station_from(&window, snapshot));
    });
    app.manage(engine.clone());
    engine.start();
}

async fn ask<T: Send + 'static>(engine: &State<'_, Engine>, question: impl FnOnce(Engine) -> T + Send + 'static) -> Result<T, ()> {
    let engine = engine.inner().clone();
    spawn_blocking(move || question(engine)).await.map_err(|_| ())
}

#[tauri::command]
pub fn station(app: AppHandle, engine: State<'_, Engine>) -> Option<Station> {
    station_from(&app, engine.snapshot())
}

#[tauri::command]
pub fn server() -> &'static str {
    SERVER
}

#[tauri::command]
pub async fn connect(app: AppHandle, engine: State<'_, Engine>, code: String) -> Result<ConnectAnswer, ()> {
    let answer = ask(&engine, move |engine| engine.connect(&code)).await?;
    if answer == ConnectAnswer::Connected && !cfg!(debug_assertions) {
        let _ = app.autolaunch().enable();
    }
    Ok(answer)
}

#[tauri::command]
pub async fn disconnect(app: AppHandle, engine: State<'_, Engine>) -> Result<bool, ()> {
    let is_disconnected = ask(&engine, |engine| computer::is_allowed_by_an_administrator() && engine.disconnect()).await?;
    if is_disconnected {
        let _ = app.autolaunch().disable();
    }
    Ok(is_disconnected)
}

#[tauri::command]
pub async fn print_test_label(engine: State<'_, Engine>, printer_id: i64) -> Result<bool, ()> {
    ask(&engine, move |engine| engine.test_label(printer_id)).await
}

#[tauri::command]
pub fn print_again(engine: State<'_, Engine>, print_id: i64) -> bool {
    engine.print_again(print_id)
}

#[tauri::command]
pub fn cancel_print(engine: State<'_, Engine>, print_id: i64) {
    engine.cancel(print_id);
}

#[tauri::command]
pub fn pause(engine: State<'_, Engine>, minutes: u32) {
    engine.pause(minutes);
}

#[tauri::command]
pub fn resume(engine: State<'_, Engine>) {
    engine.resume();
}

#[tauri::command]
pub fn look_back(engine: State<'_, Engine>, days: u32) {
    engine.look_back(days);
}
