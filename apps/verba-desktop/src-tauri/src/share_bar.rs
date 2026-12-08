#[cfg(target_os = "windows")]
mod windows_bar {
    use std::time::{Duration, Instant};
    use windows_sys::Win32::Foundation::{BOOL, HWND, LPARAM, RECT};
    use windows_sys::Win32::UI::WindowsAndMessaging::{
        EnumWindows, GetWindowRect, GetWindowTextW, IsIconic, IsWindowVisible, ShowWindowAsync, SW_HIDE,
    };

    const ORIGINS: [&str; 3] = ["http://tauri.localhost", "https://tauri.localhost", "tauri.localhost"];
    const MAX_BAR_HEIGHT: i32 = 240;
    const WATCH_FOR: Duration = Duration::from_secs(120);
    const LOOK_EVERY: Duration = Duration::from_millis(150);

    unsafe extern "system" fn hide_if_share_bar(window: HWND, found: LPARAM) -> BOOL {
        if IsWindowVisible(window) == 0 || IsIconic(window) != 0 {
            return 1;
        }
        let mut title = [0u16; 256];
        let length = GetWindowTextW(window, title.as_mut_ptr(), title.len() as i32);
        if length <= 0 {
            return 1;
        }
        let title = String::from_utf16_lossy(&title[..length as usize]);
        if !ORIGINS.iter().any(|origin| title.starts_with(origin)) {
            return 1;
        }
        let mut rect: RECT = std::mem::zeroed();
        if GetWindowRect(window, &mut rect) == 0 || rect.bottom - rect.top > MAX_BAR_HEIGHT {
            return 1;
        }
        ShowWindowAsync(window, SW_HIDE);
        *(found as *mut bool) = true;
        0
    }

    pub fn hide_when_it_appears() {
        std::thread::spawn(|| {
            let started = Instant::now();
            while started.elapsed() < WATCH_FOR {
                let mut found = false;
                unsafe {
                    EnumWindows(Some(hide_if_share_bar), &mut found as *mut bool as LPARAM);
                }
                if found {
                    return;
                }
                std::thread::sleep(LOOK_EVERY);
            }
        });
    }
}

#[tauri::command]
pub fn hide_share_bar() {
    #[cfg(target_os = "windows")]
    windows_bar::hide_when_it_appears();
}
