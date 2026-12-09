use tauri::{AppHandle, WebviewWindow};

use crate::TRAY_ID;

#[cfg(target_os = "windows")]
mod badge {
    const SIZE: u32 = 32;
    const SAMPLES: u32 = 4;
    const BADGE_RED: [f32; 3] = [225.0, 29.0, 72.0];
    const EDGE_RED: [f32; 3] = [159.0, 18.0, 57.0];
    const TEXT_WHITE: [f32; 3] = [255.0, 255.0, 255.0];
    const EDGE_WIDTH: f32 = 1.2;
    const RADIUS: f32 = 10.5;
    const CENTRE_X: f32 = SIZE as f32 - RADIUS - 0.5;
    const CENTRE_Y: f32 = RADIUS + 0.5;
    const GLYPH_COLUMNS: f32 = 5.0;
    const GLYPH_ROWS: f32 = 7.0;
    const GLYPH_GAP: f32 = 1.0;
    const STROKE_GROWTH: f32 = 0.12;

    fn glyph(character: char) -> [u8; 7] {
        match character {
            '0' => [0b01110, 0b10001, 0b10001, 0b10001, 0b10001, 0b10001, 0b01110],
            '1' => [0b00100, 0b01100, 0b00100, 0b00100, 0b00100, 0b00100, 0b01110],
            '2' => [0b01110, 0b10001, 0b00001, 0b00010, 0b00100, 0b01000, 0b11111],
            '3' => [0b11110, 0b00001, 0b00001, 0b01110, 0b00001, 0b00001, 0b11110],
            '4' => [0b00010, 0b00110, 0b01010, 0b10010, 0b11111, 0b00010, 0b00010],
            '5' => [0b11111, 0b10000, 0b11110, 0b00001, 0b00001, 0b10001, 0b01110],
            '6' => [0b00110, 0b01000, 0b10000, 0b11110, 0b10001, 0b10001, 0b01110],
            '7' => [0b11111, 0b00001, 0b00010, 0b00100, 0b01000, 0b01000, 0b01000],
            '8' => [0b01110, 0b10001, 0b10001, 0b01110, 0b10001, 0b10001, 0b01110],
            '9' => [0b01110, 0b10001, 0b10001, 0b01111, 0b00001, 0b00010, 0b01100],
            '+' => [0b00000, 0b00100, 0b00100, 0b11111, 0b00100, 0b00100, 0b00000],
            _ => [0; 7],
        }
    }

    fn label_for(count: u32) -> Vec<char> {
        if count > 9 {
            vec!['9', '+']
        } else {
            count.to_string().chars().collect()
        }
    }

    struct Label {
        glyphs: Vec<[u8; 7]>,
        cell: f32,
        left: f32,
        top: f32,
    }

    impl Label {
        fn new(count: u32) -> Self {
            let characters = label_for(count);
            let cell = if characters.len() > 1 { 1.45 } else { 2.0 };
            let width = characters.len() as f32 * GLYPH_COLUMNS * cell + (characters.len() as f32 - 1.0) * GLYPH_GAP * cell;
            let height = GLYPH_ROWS * cell;
            Label {
                glyphs: characters.into_iter().map(glyph).collect(),
                cell,
                left: CENTRE_X - width / 2.0,
                top: CENTRE_Y - height / 2.0,
            }
        }

        fn covers(&self, x: f32, y: f32) -> bool {
            let row_position = (y - self.top) / self.cell;
            let stride = GLYPH_COLUMNS + GLYPH_GAP;
            let column_position = (x - self.left) / self.cell;
            if row_position < -STROKE_GROWTH || column_position < -STROKE_GROWTH {
                return false;
            }
            self.glyphs.iter().enumerate().any(|(index, rows)| {
                let local_column = column_position - index as f32 * stride;
                rows.iter().enumerate().any(|(row, bits)| {
                    (0..5).any(|column| {
                        bits & (1 << (4 - column)) != 0
                            && local_column >= column as f32 - STROKE_GROWTH
                            && local_column < column as f32 + 1.0 + STROKE_GROWTH
                            && row_position >= row as f32 - STROKE_GROWTH
                            && row_position < row as f32 + 1.0 + STROKE_GROWTH
                    })
                })
            })
        }
    }

    pub fn image(count: u32) -> tauri::image::Image<'static> {
        let label = Label::new(count);
        let mut pixels = Vec::with_capacity((SIZE * SIZE * 4) as usize);
        for y in 0..SIZE {
            for x in 0..SIZE {
                let mut colour = [0.0f32; 3];
                let mut covered = 0.0f32;
                for sample_y in 0..SAMPLES {
                    for sample_x in 0..SAMPLES {
                        let point_x = x as f32 + (sample_x as f32 + 0.5) / SAMPLES as f32;
                        let point_y = y as f32 + (sample_y as f32 + 0.5) / SAMPLES as f32;
                        let distance = ((point_x - CENTRE_X).powi(2) + (point_y - CENTRE_Y).powi(2)).sqrt();
                        if distance > RADIUS {
                            continue;
                        }
                        let sample_colour = if label.covers(point_x, point_y) {
                            TEXT_WHITE
                        } else if distance > RADIUS - EDGE_WIDTH {
                            EDGE_RED
                        } else {
                            BADGE_RED
                        };
                        colour.iter_mut().zip(sample_colour).for_each(|(total, part)| *total += part);
                        covered += 1.0;
                    }
                }
                if covered == 0.0 {
                    pixels.extend_from_slice(&[0, 0, 0, 0]);
                    continue;
                }
                let alpha = covered / (SAMPLES * SAMPLES) as f32;
                pixels.extend(colour.iter().map(|total| (total / covered).round() as u8));
                pixels.push((alpha * 255.0).round() as u8);
            }
        }
        tauri::image::Image::new_owned(pixels, SIZE, SIZE)
    }
}

#[tauri::command]
pub fn set_unread_count(app: AppHandle, window: WebviewWindow, count: u32) -> Result<(), String> {
    #[cfg(target_os = "windows")]
    window
        .set_overlay_icon(if count > 0 { Some(badge::image(count)) } else { None })
        .map_err(|error| error.to_string())?;

    #[cfg(not(target_os = "windows"))]
    window
        .set_badge_count(if count > 0 { Some(i64::from(count)) } else { None })
        .map_err(|error| error.to_string())?;

    if let Some(tray) = app.tray_by_id(TRAY_ID) {
        if let Some(base) = app.default_window_icon() {
            let icon = if count > 0 { with_dot(base) } else { base.clone().to_owned() };
            let _ = tray.set_icon(Some(icon));
        }
        let tooltip = if count > 0 {
            format!("Verba · {count} unread")
        } else {
            "Verba".to_string()
        };
        let _ = tray.set_tooltip(Some(tooltip));
    }

    Ok(())
}

fn with_dot(base: &tauri::image::Image<'_>) -> tauri::image::Image<'static> {
    let width = base.width();
    let height = base.height();
    let mut pixels = base.rgba().to_vec();
    let size = width.min(height) as f32;
    let radius = size * 0.24;
    let ring = (size * 0.06).max(1.0);
    let centre_x = width as f32 - radius - ring;
    let centre_y = radius + ring;
    for y in 0..height {
        for x in 0..width {
            let distance = ((x as f32 + 0.5 - centre_x).powi(2) + (y as f32 + 0.5 - centre_y).powi(2)).sqrt();
            let index = ((y * width + x) * 4) as usize;
            if distance <= radius {
                let edge = (radius - distance).clamp(0.0, 1.0);
                let blend = |under: u8, over: f32| (under as f32 * (1.0 - edge) + over * edge).round() as u8;
                pixels[index] = blend(pixels[index], 225.0);
                pixels[index + 1] = blend(pixels[index + 1], 29.0);
                pixels[index + 2] = blend(pixels[index + 2], 72.0);
                pixels[index + 3] = pixels[index + 3].max((edge * 255.0) as u8);
            } else if distance <= radius + ring {
                pixels[index + 3] = (pixels[index + 3] as f32 * ((distance - radius) / ring).clamp(0.0, 1.0)) as u8;
            }
        }
    }
    tauri::image::Image::new_owned(pixels, width, height)
}
