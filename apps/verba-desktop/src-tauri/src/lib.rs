mod computer_sleep;
mod computer_use;
mod crash_reporting;
mod downloads;
mod popups;
mod secrets;
#[cfg(target_os = "linux")]
mod linux_media;
mod notes;
mod share_bar;
mod store;
#[cfg_attr(target_os = "linux", path = "share_capture_linux.rs")]
mod share_capture;
mod unread;

use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::Mutex;
use std::time::{Duration, Instant};
use tauri::menu::{Menu, MenuItem, MenuItemKind, PredefinedMenuItem};
use tauri::webview::{PermissionKind, PermissionResponse};
use tauri::tray::{MouseButton, MouseButtonState, TrayIconBuilder, TrayIconEvent};
use tauri::{AppHandle, Emitter, Manager, WindowEvent};
use tauri_plugin_autostart::MacosLauncher;

pub const TRAY_ID: &str = "verba";
pub(crate) const MAIN_WINDOW: &str = "main";
const CALL_WINDOW: &str = "call";
const STARTED_HIDDEN_FLAG: &str = "--hidden";

const FULLSCREEN_SETTLED: Duration = Duration::from_millis(900);
const FULLSCREEN_LIMIT: Duration = Duration::from_secs(5);
const FULLSCREEN_STEP: Duration = Duration::from_millis(100);

static HIDE_PENDING: AtomicBool = AtomicBool::new(false);
static LAST_RESIZE: Mutex<Option<Instant>> = Mutex::new(None);

fn note_resize() {
    if let Ok(mut last) = LAST_RESIZE.lock() {
        *last = Some(Instant::now());
    }
}

fn hide_main_window(window: &tauri::Window) {
    if HIDE_PENDING.load(Ordering::SeqCst) {
        return;
    }
    if !window.is_fullscreen().unwrap_or(false) {
        let _ = window.hide();
        return;
    }
    HIDE_PENDING.store(true, Ordering::SeqCst);
    note_resize();
    let _ = window.set_fullscreen(false);
    let window = window.clone();
    std::thread::spawn(move || {
        let started = Instant::now();
        while started.elapsed() < FULLSCREEN_LIMIT {
            std::thread::sleep(FULLSCREEN_STEP);
            let last = LAST_RESIZE.lock().ok().and_then(|last| *last);
            if last.is_none_or(|last| last.elapsed() >= FULLSCREEN_SETTLED) {
                break;
            }
        }
        if HIDE_PENDING.swap(false, Ordering::SeqCst) {
            let _ = window.hide();
        }
    });
}

const CLOSE_WINDOW_ID: &str = "close-window";
const QUIT_ID: &str = "quit";

fn build_mac_menu(app: &AppHandle) -> tauri::Result<()> {
    let menu = Menu::default(app)?;
    for item in menu.items()? {
        let MenuItemKind::Submenu(submenu) = item else {
            continue;
        };
        for (position, entry) in submenu.items()?.into_iter().enumerate() {
            let MenuItemKind::Predefined(entry) = entry else {
                continue;
            };
            if entry.text()?.replace('&', "") == "Close Window" {
                submenu.remove(&entry)?;
                submenu.insert(&MenuItem::with_id(app, CLOSE_WINDOW_ID, "Close Window", true, Some("CmdOrCtrl+W"))?, position)?;
            } else if entry.text()?.starts_with("Quit") {
                submenu.remove(&entry)?;
                submenu.insert(&MenuItem::with_id(app, QUIT_ID, "Quit Verba", true, Some("CmdOrCtrl+Q"))?, position)?;
            }
        }
    }
    app.set_menu(menu)?;
    Ok(())
}

fn close_focused_window(app: &AppHandle) {
    let Some(window) = app.windows().into_values().find(|window| window.is_focused().unwrap_or(false)) else {
        return;
    };
    match window.label() {
        CALL_WINDOW => {
            let _ = app.emit_to(CALL_WINDOW, "call:small", ());
        }
        _ => {
            let _ = window.close();
        }
    }
}

pub(crate) fn show_main_window(app: &AppHandle) {
    HIDE_PENDING.store(false, Ordering::SeqCst);
    if let Some(window) = app.get_window(MAIN_WINDOW) {
        let _ = window.unminimize();
        let _ = window.show();
        let _ = window.set_focus();
    }
}

#[tauri::command]
fn report_problem(app: tauri::AppHandle, message: String) {
    eprintln!("[verba window] {message}");
    let Ok(folder) = app.path().app_log_dir() else {
        return;
    };
    if std::fs::create_dir_all(&folder).is_err() {
        return;
    }
    let file = folder.join("verba.log");
    if std::fs::metadata(&file).map(|meta| meta.len() > 1_000_000).unwrap_or(false) {
        let _ = std::fs::rename(&file, folder.join("verba.old.log"));
    }
    let seconds = std::time::SystemTime::now().duration_since(std::time::UNIX_EPOCH).map(|elapsed| elapsed.as_secs()).unwrap_or(0);
    if let Ok(mut log) = std::fs::OpenOptions::new().create(true).append(true).open(&file) {
        use std::io::Write;
        let _ = writeln!(log, "{seconds} {message}");
    }
}

#[tauri::command]
fn was_started_hidden() -> bool {
    std::env::args().any(|argument| argument == STARTED_HIDDEN_FLAG)
}

const TRAY_SECTIONS: [(&str, &str); 6] = [
    ("home", "Home"),
    ("verbs", "Verbs"),
    ("ops", "V·Ops"),
    ("desks", "V·Desks"),
    ("activity", "Activity"),
    ("calls", "Calls"),
];

struct TrayItems {
    open: MenuItem<tauri::Wry>,
    pause: MenuItem<tauri::Wry>,
    settings: MenuItem<tauri::Wry>,
    updates: MenuItem<tauri::Wry>,
    quit: MenuItem<tauri::Wry>,
    sections: Vec<MenuItem<tauri::Wry>>,
}

#[tauri::command]
fn set_tray_labels(items: tauri::State<'_, TrayItems>, open: String, pause: String, settings: String, updates: String, quit: String, sections: Option<Vec<String>>) {
    let _ = items.open.set_text(open);
    let _ = items.pause.set_text(pause);
    let _ = items.settings.set_text(settings);
    let _ = items.updates.set_text(updates);
    let _ = items.quit.set_text(quit);
    for (item, label) in items.sections.iter().zip(sections.unwrap_or_default()) {
        let _ = item.set_text(label);
    }
}

fn build_tray(app: &AppHandle) -> tauri::Result<()> {
    let open = MenuItem::with_id(app, "open", "Open Verba", true, None::<&str>)?;
    let pause = MenuItem::with_id(app, "pause-popups", "Pause pop-ups for 1 hour", true, None::<&str>)?;
    let settings = MenuItem::with_id(app, "go:settings", "Settings", true, None::<&str>)?;
    let updates = MenuItem::with_id(app, "go:updates", "Check for updates", true, None::<&str>)?;
    let quit = MenuItem::with_id(app, QUIT_ID, "Quit Verba", true, None::<&str>)?;
    let sections = TRAY_SECTIONS
        .iter()
        .map(|(id, label)| MenuItem::with_id(app, format!("go:{id}"), *label, true, None::<&str>))
        .collect::<tauri::Result<Vec<_>>>()?;
    app.manage(TrayItems {
        open: open.clone(),
        pause: pause.clone(),
        settings: settings.clone(),
        updates: updates.clone(),
        quit: quit.clone(),
        sections: sections.clone(),
    });
    let separator_after_open = PredefinedMenuItem::separator(app)?;
    let separator_after_sections = PredefinedMenuItem::separator(app)?;
    let mut entries: Vec<&dyn tauri::menu::IsMenuItem<tauri::Wry>> = vec![&open, &separator_after_open];
    entries.extend(sections.iter().map(|item| item as &dyn tauri::menu::IsMenuItem<tauri::Wry>));
    entries.push(&separator_after_sections);
    let menu = Menu::with_items(
        app,
        &[
            &entries[..],
            &[
            &pause,
            &PredefinedMenuItem::separator(app)?,
            &settings,
            &updates,
            &PredefinedMenuItem::separator(app)?,
            &quit,
            ],
        ]
        .concat(),
    )?;

    let mut tray = TrayIconBuilder::with_id(TRAY_ID)
        .tooltip("Verba")
        .menu(&menu)
        .show_menu_on_left_click(false)
        .on_menu_event(|app, event| match event.id.as_ref() {
            "open" => show_main_window(app),
            "pause-popups" => {
                let _ = app.emit("pause-popups", ());
            }
            QUIT_ID => notes::quit(app),
            other => {
                if let Some(section) = other.strip_prefix("go:") {
                    show_main_window(app);
                    let _ = app.emit("go-section", section.to_string());
                }
            }
        })
        .on_tray_icon_event(|tray, event| {
            if let TrayIconEvent::Click {
                button: MouseButton::Left,
                button_state: MouseButtonState::Up,
                ..
            } = event
            {
                show_main_window(tray.app_handle());
            }
        });

    if let Some(icon) = app.default_window_icon() {
        tray = tray.icon(icon.clone());
    }

    tray.build(app)?;
    Ok(())
}

#[cfg_attr(mobile, tauri::mobile_entry_point)]
pub fn run() {
    crash_reporting::start();
    tauri::Builder::default()
        .on_permission_request(|_, kind| match kind {
            PermissionKind::Microphone | PermissionKind::Camera | PermissionKind::DisplayCapture => PermissionResponse::Allow,
            _ => PermissionResponse::Default,
        })
        .plugin(tauri_plugin_single_instance::init(|app, _arguments, _working_directory| {
            show_main_window(app);
        }))
        .plugin(media_plugin())
        .plugin(tauri_plugin_autostart::init(
            MacosLauncher::LaunchAgent,
            Some(vec![STARTED_HIDDEN_FLAG]),
        ))
        .plugin(tauri_plugin_http::init())
        .plugin(tauri_plugin_notification::init())
        .plugin(tauri_plugin_opener::init())
        .plugin(tauri_plugin_dialog::init())
        .plugin(tauri_plugin_updater::Builder::new().build())
        .plugin(tauri_plugin_process::init())
        .invoke_handler(tauri::generate_handler![
            downloads::save_download,
            store::store_open,
            store::store_read,
            store::store_write,
            store::store_forget_chat,
            store::store_chats,
            store::store_opened,
            store::store_get_preference,
            store::store_set_preference,
            store::store_erase,
            downloads::open_download,
            downloads::show_download,
            secrets::secret_get,
            secrets::secret_set,
            secrets::secret_delete,
            unread::set_unread_count,
            was_started_hidden,
            report_problem,
            crash_reporting::set_crash_report_user,
            computer_sleep::computer_slept_ms,
            computer_use::computer_unused_ms,
            popups::show_popup,
            set_tray_labels,
            share_bar::hide_share_bar,
            share_capture::list_share_sources,
            share_capture::share_source_thumbnail,
            share_capture::start_share_capture,
            share_capture::stop_share_capture,
            notes::open_notes,
            notes::place_notes,
            notes::leave_notes,
            notes::close_notes,
            notes::notes_done,
            notes::notes_shortcut,
            notes::notes_make_key,
            notes::notes_unlock,
            notes::notes_accept,
            notes::notes_seal,
            notes::notes_write_proof,
            notes::notes_open,
            notes::notes_change_passphrase,
            notes::notes_reset,
            notes::notes_lock,
            notes::notes_is_unlocked,
            notes::notes_copy,
        ])
        .manage(notes::Notes::default())
        .on_window_event(|window, event| {
            if window.label() != MAIN_WINDOW {
                return;
            }
            match event {
                WindowEvent::CloseRequested { api, .. } => {
                    api.prevent_close();
                    notes::lock_soon(window.app_handle());
                    hide_main_window(window);
                }
                WindowEvent::Resized(_) => note_resize(),
                _ => {}
            }
        })
        .on_menu_event(|app, event| {
            if event.id.as_ref() == CLOSE_WINDOW_ID {
                close_focused_window(app);
            }
        })
        .setup(|app| {
            build_tray(app.handle())?;
            notes::watch_for_idle_and_sleep(app.handle().clone());
            if cfg!(target_os = "macos") {
                build_mac_menu(app.handle())?;
            }
            Ok(())
        })
        .build(tauri::generate_context!())
        .expect("Verba could not start")
        .run(|app, event| {
            #[cfg(target_os = "macos")]
            if let tauri::RunEvent::Reopen { .. } = event {
                show_main_window(app);
            }
            #[cfg(not(target_os = "macos"))]
            let _ = (app, event);
        });
}

#[cfg(target_os = "linux")]
fn media_plugin<R: tauri::Runtime>() -> tauri::plugin::TauriPlugin<R> {
    linux_media::init()
}

#[cfg(not(target_os = "linux"))]
fn media_plugin<R: tauri::Runtime>() -> tauri::plugin::TauriPlugin<R> {
    tauri::plugin::Builder::new("media").build()
}
