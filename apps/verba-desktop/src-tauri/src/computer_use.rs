#[cfg(target_os = "macos")]
fn unused_ms() -> Option<u64> {
    const WHOLE_SESSION: i32 = 0;
    const ANY_INPUT: u32 = u32::MAX;

    #[link(name = "CoreGraphics", kind = "framework")]
    extern "C" {
        fn CGEventSourceSecondsSinceLastEventType(state: i32, event_type: u32) -> f64;
    }

    let seconds = unsafe { CGEventSourceSecondsSinceLastEventType(WHOLE_SESSION, ANY_INPUT) };
    (seconds.is_finite() && seconds >= 0.0).then(|| (seconds * 1000.0) as u64)
}

#[cfg(windows)]
fn unused_ms() -> Option<u64> {
    #[repr(C)]
    struct LastInput {
        size: u32,
        at: u32,
    }

    #[link(name = "user32")]
    extern "system" {
        fn GetLastInputInfo(last: *mut LastInput) -> i32;
    }

    #[link(name = "kernel32")]
    extern "system" {
        fn GetTickCount() -> u32;
    }

    let mut last = LastInput { size: std::mem::size_of::<LastInput>() as u32, at: 0 };
    let is_known = unsafe { GetLastInputInfo(&mut last) } != 0;
    is_known.then(|| u64::from(unsafe { GetTickCount() }.wrapping_sub(last.at)))
}

#[cfg(not(any(windows, target_os = "macos")))]
fn unused_ms() -> Option<u64> {
    None
}

/// How long nobody touched the keyboard or the mouse, in any app. Nothing where the system does not say (Linux).
#[tauri::command]
pub fn computer_unused_ms() -> Option<u64> {
    unused_ms()
}

#[cfg(all(test, any(windows, target_os = "macos")))]
mod tests {
    #[test]
    fn the_system_says_how_long_the_computer_is_unused() {
        assert!(super::unused_ms().is_some());
    }
}
