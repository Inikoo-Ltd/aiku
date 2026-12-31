use serde::Deserialize;
use tauri::image::Image;
use tauri::menu::{Menu, MenuItem, PredefinedMenuItem};
use tauri::tray::{MouseButton, MouseButtonState, TrayIconBuilder, TrayIconEvent};
use tauri::{AppHandle, Emitter, Manager, State, Wry};

use crate::show_main_window;

const TRAY_ID: &str = "tinta";
const TRAY_ACTION: &str = "tray-action";
const OPEN: &str = "open";

#[derive(Clone, Copy, Deserialize)]
#[serde(rename_all = "kebab-case")]
pub enum TrayState {
    Ready,
    PrinterProblem,
    NoInternet,
    NotConnected,
    Paused,
}

impl TrayState {
    fn icon(self) -> tauri::Result<Image<'static>> {
        let bytes: &'static [u8] = match self {
            Self::Ready => include_bytes!("../tray/ready.png"),
            Self::PrinterProblem => include_bytes!("../tray/printer-problem.png"),
            Self::NoInternet => include_bytes!("../tray/no-internet.png"),
            Self::NotConnected => include_bytes!("../tray/not-connected.png"),
            Self::Paused => include_bytes!("../tray/paused.png"),
        };
        Image::from_bytes(bytes)
    }
}

#[derive(Deserialize)]
#[serde(rename_all = "camelCase")]
pub struct TrayContent {
    state: TrayState,
    status: String,
    counts: String,
    open: String,
    test: String,
    pause: String,
    copy: String,
    is_connected: bool,
}

pub struct TrayItems {
    status: MenuItem<Wry>,
    counts: MenuItem<Wry>,
    open: MenuItem<Wry>,
    test: MenuItem<Wry>,
    pause: MenuItem<Wry>,
    copy: MenuItem<Wry>,
}

#[tauri::command]
pub fn set_tray(app: AppHandle, items: State<'_, TrayItems>, content: TrayContent) {
    let _ = items.status.set_text(&content.status);
    let _ = items.counts.set_text(&content.counts);
    let _ = items.open.set_text(&content.open);
    let _ = items.test.set_text(&content.test);
    let _ = items.pause.set_text(&content.pause);
    let _ = items.copy.set_text(&content.copy);
    for item in [&items.test, &items.pause, &items.copy] {
        let _ = item.set_enabled(content.is_connected);
    }
    if let Some(tray) = app.tray_by_id(TRAY_ID) {
        let _ = tray.set_icon(content.state.icon().ok());
        let _ = tray.set_tooltip(Some(format!("Tinta: {}", content.status)));
    }
}

pub fn build(app: &AppHandle) -> tauri::Result<()> {
    let item = |id: &str, label: &str, is_enabled: bool| MenuItem::with_id(app, id, label, is_enabled, None::<&str>);
    let items = TrayItems {
        status: item("status", "Tinta", false)?,
        counts: item("counts", " ", false)?,
        open: item(OPEN, "Open Tinta", true)?,
        test: item("test", "Print a test label", false)?,
        pause: item("pause", "Pause for 15 minutes", false)?,
        copy: item("copy", "Copy details for support", false)?,
    };
    let menu = Menu::with_items(
        app,
        &[
            &items.status,
            &items.counts,
            &PredefinedMenuItem::separator(app)?,
            &items.open,
            &items.test,
            &items.pause,
            &PredefinedMenuItem::separator(app)?,
            &items.copy,
        ],
    )?;
    app.manage(items);

    TrayIconBuilder::with_id(TRAY_ID)
        .icon(TrayState::NotConnected.icon()?)
        .tooltip("Tinta")
        .menu(&menu)
        .show_menu_on_left_click(false)
        .on_menu_event(|app, event| match event.id.as_ref() {
            OPEN => show_main_window(app),
            action => {
                let _ = app.emit(TRAY_ACTION, action);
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
        })
        .build(app)?;
    Ok(())
}
