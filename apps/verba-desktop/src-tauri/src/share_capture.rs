use std::io::Cursor;
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::{Arc, Mutex};
use std::thread;
use std::time::{Duration, Instant};

use image::codecs::jpeg::JpegEncoder;
use image::imageops::FilterType;
use image::{DynamicImage, RgbaImage};
use serde::Serialize;
use tauri::ipc::{Channel, InvokeResponseBody, Response};
use xcap::{Monitor, Window};

const THUMBNAIL_WIDTH: u32 = 320;
const THUMBNAIL_QUALITY: u8 = 70;
const FRAME_QUALITY: u8 = 72;
const MAX_FRAME_WIDTH: u32 = 1920;
const MIN_WINDOW_SIZE: u32 = 120;
const MAX_FAILED_FRAMES: u32 = 30;
const OWN_WINDOW_TITLES: [&str; 2] = ["Verba", "Call with"];

static RUNNING: Mutex<Option<Arc<AtomicBool>>> = Mutex::new(None);

#[derive(Serialize)]
pub struct ShareSource {
    id: String,
    kind: &'static str,
    name: String,
    app: String,
    width: u32,
    height: u32,
    is_primary: bool,
}

enum Target {
    Screen(Monitor),
    Window(Window),
}

impl Target {
    fn is_waiting(&self) -> bool {
        match self {
            Target::Screen(_) => false,
            Target::Window(window) => window.is_minimized().unwrap_or(false),
        }
    }

    fn capture(&self) -> Option<RgbaImage> {
        match self {
            Target::Screen(monitor) => monitor.capture_image().ok(),
            Target::Window(window) => window.capture_image().ok(),
        }
    }
}

fn is_own_window(title: &str, app: &str) -> bool {
    app.to_lowercase().contains("verba") || OWN_WINDOW_TITLES.iter().any(|own| title == *own || title.starts_with(&format!("{own} ")))
}

fn shareable_windows() -> Vec<Window> {
    Window::all()
        .unwrap_or_default()
        .into_iter()
        .filter(|window| {
            let title = window.title().unwrap_or_default();
            let app = window.app_name().unwrap_or_default();
            !title.trim().is_empty()
                && !window.is_minimized().unwrap_or(true)
                && window.width().unwrap_or(0) >= MIN_WINDOW_SIZE
                && window.height().unwrap_or(0) >= MIN_WINDOW_SIZE
                && !is_own_window(&title, &app)
        })
        .collect()
}

fn find_target(id: &str) -> Option<Target> {
    let (kind, raw) = id.split_once(':')?;
    let wanted: u32 = raw.parse().ok()?;
    match kind {
        "screen" => Monitor::all().ok()?.into_iter().find(|monitor| monitor.id().ok() == Some(wanted)).map(Target::Screen),
        "window" => Window::all().ok()?.into_iter().find(|window| window.id().ok() == Some(wanted)).map(Target::Window),
        _ => None,
    }
}

fn jpeg(image: RgbaImage, max_width: u32, quality: u8) -> Option<Vec<u8>> {
    let image = DynamicImage::ImageRgba8(image);
    let image = if image.width() > max_width {
        let height = (image.height() as u64 * max_width as u64 / image.width() as u64).max(1) as u32;
        image.resize_exact(max_width, height, FilterType::Triangle)
    } else {
        image
    };
    let mut bytes = Vec::new();
    JpegEncoder::new_with_quality(&mut Cursor::new(&mut bytes), quality)
        .encode_image(&image.to_rgb8())
        .ok()?;
    Some(bytes)
}

fn readable_app_name(app: &str, title: &str) -> String {
    let app = app.trim();
    if !app.contains('\\') && !app.contains('/') {
        return app.to_string();
    }
    if let Some((_, last)) = title.rsplit_once(" - ") {
        let last = last.trim();
        if !last.is_empty() && last.len() <= 40 {
            return last.to_string();
        }
    }
    std::path::Path::new(app)
        .file_stem()
        .and_then(|stem| stem.to_str())
        .unwrap_or_default()
        .to_string()
}

#[tauri::command]
pub fn list_share_sources() -> Vec<ShareSource> {
    let screens = Monitor::all().unwrap_or_default().into_iter().filter_map(|monitor| {
        Some(ShareSource {
            id: format!("screen:{}", monitor.id().ok()?),
            kind: "screen",
            name: monitor.name().unwrap_or_default(),
            app: String::new(),
            width: monitor.width().unwrap_or(0),
            height: monitor.height().unwrap_or(0),
            is_primary: monitor.is_primary().unwrap_or(false),
        })
    });
    let windows = shareable_windows().into_iter().filter_map(|window| {
        let title = window.title().unwrap_or_default();
        let app = readable_app_name(&window.app_name().unwrap_or_default(), &title);
        Some(ShareSource {
            id: format!("window:{}", window.id().ok()?),
            kind: "window",
            name: title,
            app,
            width: window.width().unwrap_or(0),
            height: window.height().unwrap_or(0),
            is_primary: false,
        })
    });
    screens.chain(windows).collect()
}

#[tauri::command]
pub async fn share_source_thumbnail(id: String) -> Result<Response, String> {
    tauri::async_runtime::spawn_blocking(move || {
        let target = find_target(&id).ok_or("That screen or window is no longer there.")?;
        let image = target.capture().ok_or("It could not be captured.")?;
        jpeg(image, THUMBNAIL_WIDTH, THUMBNAIL_QUALITY).map(Response::new).ok_or_else(|| "It could not be captured.".to_string())
    })
    .await
    .map_err(|error| error.to_string())?
}

#[tauri::command]
pub fn start_share_capture(id: String, fps: u32, on_frame: Channel<InvokeResponseBody>) -> Result<(), String> {
    stop_share_capture();
    if find_target(&id).is_none() {
        return Err("That screen or window is no longer there.".to_string());
    }
    let running = Arc::new(AtomicBool::new(true));
    *RUNNING.lock().map_err(|error| error.to_string())? = Some(running.clone());
    let frame_time = Duration::from_millis(1000 / u64::from(fps.clamp(1, 30)));
    thread::spawn(move || {
        let Some(target) = find_target(&id) else {
            running.store(false, Ordering::Relaxed);
            return;
        };
        let mut failures = 0;
        while running.load(Ordering::Relaxed) {
            let started = Instant::now();
            match target.capture().and_then(|image| jpeg(image, MAX_FRAME_WIDTH, FRAME_QUALITY)) {
                Some(bytes) => {
                    failures = 0;
                    if on_frame.send(InvokeResponseBody::Raw(bytes)).is_err() {
                        break;
                    }
                }
                None => {
                    if target.is_waiting() {
                        failures = 0;
                    } else {
                        failures += 1;
                    }
                    if failures > MAX_FAILED_FRAMES {
                        let _ = on_frame.send(InvokeResponseBody::Json("\"ended\"".to_string()));
                        break;
                    }
                }
            }
            if let Some(rest) = frame_time.checked_sub(started.elapsed()) {
                thread::sleep(rest);
            }
        }
        running.store(false, Ordering::Relaxed);
    });
    Ok(())
}

#[tauri::command]
pub fn stop_share_capture() {
    if let Ok(mut running) = RUNNING.lock() {
        if let Some(flag) = running.take() {
            flag.store(false, Ordering::Relaxed);
        }
    }
}
