mod computer;
pub mod engine;
pub mod printing;
mod station;
mod tray;

use tauri::{AppHandle, Manager, WebviewWindow, WindowEvent};

pub(crate) const MAIN_WINDOW: &str = "main";
const IN_THE_BACKGROUND: &str = "--background";
const DEFAULT_WIDTH: f64 = 1200.0;
const DEFAULT_HEIGHT: f64 = 780.0;

pub(crate) fn show_main_window(app: &AppHandle) {
    if let Some(window) = app.get_webview_window(MAIN_WINDOW) {
        let _ = window.unminimize();
        let _ = window.show();
        let _ = window.set_focus();
    }
}

fn fill_a_small_screen(window: &WebviewWindow) {
    let Ok(Some(monitor)) = window.current_monitor() else {
        return;
    };
    let screen = monitor.size().to_logical::<f64>(monitor.scale_factor());
    if screen.width < DEFAULT_WIDTH || screen.height < DEFAULT_HEIGHT {
        let _ = window.maximize();
    }
}

#[tauri::command]
fn window_ready(app: AppHandle) {
    if !std::env::args().any(|argument| argument == IN_THE_BACKGROUND) {
        show_main_window(&app);
    }
}

pub fn run() {
    tauri::Builder::default()
        .plugin(tauri_plugin_single_instance::init(|app, _arguments, _working_directory| {
            show_main_window(app);
        }))
        .plugin(tauri_plugin_notification::init())
        .plugin(tauri_plugin_autostart::Builder::new().args([IN_THE_BACKGROUND]).build())
        .invoke_handler(tauri::generate_handler![
            window_ready,
            tray::set_tray,
            station::station,
            station::server,
            station::connect,
            station::disconnect,
            station::print_test_label,
            station::print_again,
            station::cancel_print,
            station::pause,
            station::resume,
            station::look_back
        ])
        .on_window_event(|window, event| {
            if let WindowEvent::CloseRequested { api, .. } = event {
                api.prevent_close();
                let _ = window.hide();
            }
        })
        .setup(|app| {
            tray::build(app.handle())?;
            station::start(app.handle());
            if let Some(window) = app.get_webview_window(MAIN_WINDOW) {
                fill_a_small_screen(&window);
            }
            Ok(())
        })
        .build(tauri::generate_context!())
        .expect("Tinta could not start")
        .run(|app, event| {
            #[cfg(target_os = "macos")]
            if let tauri::RunEvent::Reopen { .. } = event {
                show_main_window(app);
            }
            #[cfg(not(target_os = "macos"))]
            let _ = (app, event);
        });
}
