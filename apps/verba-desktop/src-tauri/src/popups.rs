use serde_json::Value;
use tauri::AppHandle;
#[cfg(not(target_os = "macos"))]
use tauri::Emitter;

#[cfg(not(target_os = "macos"))]
const POPUP_FOLLOWED_EVENT: &str = "popup-followed";

#[tauri::command]
pub fn show_popup(app: AppHandle, title: String, body: String, chat: Value) -> Result<(), String> {
    show(app, &title, &body, chat)
}

#[cfg(not(target_os = "macos"))]
fn open_from_popup(app: &AppHandle, chat: &Value) {
    crate::show_main_window(app);
    let _ = app.emit_to(crate::MAIN_WINDOW, POPUP_FOLLOWED_EVENT, chat);
}

#[cfg(target_os = "macos")]
fn show(app: AppHandle, title: &str, body: &str, _chat: Value) -> Result<(), String> {
    use tauri_plugin_notification::NotificationExt;
    app.notification()
        .builder()
        .title(title)
        .body(body)
        .show()
        .map_err(|error| error.to_string())
}

#[cfg(windows)]
fn show(app: AppHandle, title: &str, body: &str, chat: Value) -> Result<(), String> {
    use tauri_winrt_notification::Toast;
    let identifier = app.config().identifier.clone();
    let app_id = if runs_installed() { identifier.as_str() } else { Toast::POWERSHELL_APP_ID };
    Toast::new(app_id)
        .title(title)
        .text1(body)
        .on_activated(move |_action| {
            open_from_popup(&app, &chat);
            Ok(())
        })
        .show()
        .map_err(|error| format!("{error:?}"))
}

#[cfg(windows)]
fn runs_installed() -> bool {
    let Ok(exe) = tauri::utils::platform::current_exe() else {
        return false;
    };
    let folder = exe.parent().map(|folder| folder.display().to_string()).unwrap_or_default();
    let separator = std::path::MAIN_SEPARATOR;
    !(folder.ends_with(&format!("{separator}target{separator}debug")) || folder.ends_with(&format!("{separator}target{separator}release")))
}

#[cfg(not(any(windows, target_os = "macos")))]
fn show(app: AppHandle, title: &str, body: &str, chat: Value) -> Result<(), String> {
    let mut notification = notify_rust::Notification::new();
    notification.summary(title).body(body).auto_icon().action("default", "Verba");
    let handle = notification.show().map_err(|error| error.to_string())?;
    std::thread::spawn(move || {
        handle.wait_for_action(|action| {
            if action == "default" {
                open_from_popup(&app, &chat);
            }
        })
    });
    Ok(())
}
