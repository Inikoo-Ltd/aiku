use tauri::{AppHandle, WebviewWindow};

use crate::TRAY_ID;

#[cfg(target_os = "windows")]
fn unread_dot() -> tauri::image::Image<'static> {
    const SIZE: u32 = 32;
    let centre = (SIZE as f32 - 1.0) / 2.0;
    let radius = SIZE as f32 / 2.0 - 1.0;
    let mut pixels = Vec::with_capacity((SIZE * SIZE * 4) as usize);
    for y in 0..SIZE {
        for x in 0..SIZE {
            let distance = ((x as f32 - centre).powi(2) + (y as f32 - centre).powi(2)).sqrt();
            if distance <= radius - 3.0 {
                pixels.extend_from_slice(&[0xcd, 0x25, 0x53, 0xff]);
            } else if distance <= radius {
                pixels.extend_from_slice(&[0xff, 0xff, 0xff, 0xff]);
            } else {
                pixels.extend_from_slice(&[0, 0, 0, 0]);
            }
        }
    }
    tauri::image::Image::new_owned(pixels, SIZE, SIZE)
}

#[tauri::command]
pub fn set_unread_count(app: AppHandle, window: WebviewWindow, count: u32) -> Result<(), String> {
    #[cfg(target_os = "windows")]
    window
        .set_overlay_icon(if count > 0 { Some(unread_dot()) } else { None })
        .map_err(|error| error.to_string())?;

    #[cfg(not(target_os = "windows"))]
    window
        .set_badge_count(if count > 0 { Some(i64::from(count)) } else { None })
        .map_err(|error| error.to_string())?;

    if let Some(tray) = app.tray_by_id(TRAY_ID) {
        let tooltip = if count > 0 {
            format!("Verba · {count} unread")
        } else {
            "Verba".to_string()
        };
        let _ = tray.set_tooltip(Some(tooltip));
    }

    Ok(())
}
