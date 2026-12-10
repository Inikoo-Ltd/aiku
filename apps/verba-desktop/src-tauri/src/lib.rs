mod downloads;
mod popups;
mod secrets;
#[cfg(target_os = "linux")]
mod linux_media;
mod share_bar;
mod store;
#[cfg_attr(target_os = "linux", path = "share_capture_linux.rs")]
mod share_capture;
mod unread;

use tauri::menu::{Menu, MenuItem, PredefinedMenuItem};
use tauri::webview::{PermissionKind, PermissionResponse};
use tauri::tray::{MouseButton, MouseButtonState, TrayIconBuilder, TrayIconEvent};
use tauri::{AppHandle, Emitter, Manager, WindowEvent};
use tauri_plugin_autostart::MacosLauncher;

pub const TRAY_ID: &str = "verba";
pub(crate) const MAIN_WINDOW: &str = "main";
const STARTED_HIDDEN_FLAG: &str = "--hidden";

pub(crate) fn show_main_window(app: &AppHandle) {
    if let Some(window) = app.get_webview_window(MAIN_WINDOW) {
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
    quit: MenuItem<tauri::Wry>,
    sections: Vec<MenuItem<tauri::Wry>>,
}

#[tauri::command]
fn set_tray_labels(items: tauri::State<'_, TrayItems>, open: String, pause: String, quit: String, sections: Option<Vec<String>>) {
    let _ = items.open.set_text(open);
    let _ = items.pause.set_text(pause);
    let _ = items.quit.set_text(quit);
    for (item, label) in items.sections.iter().zip(sections.unwrap_or_default()) {
        let _ = item.set_text(label);
    }
}

fn build_tray(app: &AppHandle) -> tauri::Result<()> {
    let open = MenuItem::with_id(app, "open", "Open Verba", true, None::<&str>)?;
    let pause = MenuItem::with_id(app, "pause-popups", "Pause pop-ups for 1 hour", true, None::<&str>)?;
    let quit = MenuItem::with_id(app, "quit", "Quit Verba", true, None::<&str>)?;
    let sections = TRAY_SECTIONS
        .iter()
        .map(|(id, label)| MenuItem::with_id(app, format!("go:{id}"), *label, true, None::<&str>))
        .collect::<tauri::Result<Vec<_>>>()?;
    app.manage(TrayItems { open: open.clone(), pause: pause.clone(), quit: quit.clone(), sections: sections.clone() });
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
            "quit" => app.exit(0),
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
            popups::show_popup,
            set_tray_labels,
            share_bar::hide_share_bar,
            share_capture::list_share_sources,
            share_capture::share_source_thumbnail,
            share_capture::start_share_capture,
            share_capture::stop_share_capture,
        ])
        .on_window_event(|window, event| {
            if let (WindowEvent::CloseRequested { api, .. }, MAIN_WINDOW) = (event, window.label()) {
                api.prevent_close();
                let _ = window.hide();
            }
        })
        .setup(|app| {
            build_tray(app.handle())?;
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
