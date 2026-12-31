pub fn name() -> String {
    gethostname::gethostname().to_string_lossy().into_owned()
}

#[cfg(windows)]
pub fn is_sleep_off() -> Option<bool> {
    use windows::core::GUID;
    use windows::Win32::Foundation::{LocalFree, HLOCAL};
    use windows::Win32::System::Power::{PowerGetActiveScheme, PowerReadACValueIndex};

    const SLEEP_SETTINGS: GUID = GUID::from_u128(0x238c9fa8_0aad_41ed_83f4_97be242c8f20);
    const SLEEP_AFTER: GUID = GUID::from_u128(0x29f6c1db_86da_48c5_9fdb_f2b67b1f44da);

    unsafe {
        let mut scheme: *mut GUID = std::ptr::null_mut();
        PowerGetActiveScheme(None, &mut scheme).ok().ok()?;
        let mut seconds = 0;
        let answer = PowerReadACValueIndex(None, Some(scheme), Some(&SLEEP_SETTINGS), Some(&SLEEP_AFTER), &mut seconds);
        let _ = LocalFree(Some(HLOCAL(scheme.cast())));
        (answer.0 == 0).then_some(seconds == 0)
    }
}

#[cfg(not(windows))]
pub fn is_sleep_off() -> Option<bool> {
    None
}

#[cfg(windows)]
pub fn is_allowed_by_an_administrator() -> bool {
    use windows::core::w;
    use windows::Win32::Foundation::CloseHandle;
    use windows::Win32::System::Threading::{GetExitCodeProcess, WaitForSingleObject, INFINITE};
    use windows::Win32::UI::Shell::{ShellExecuteExW, SEE_MASK_NOCLOSEPROCESS, SHELLEXECUTEINFOW};
    use windows::Win32::UI::WindowsAndMessaging::SW_HIDE;

    let mut request = SHELLEXECUTEINFOW {
        cbSize: size_of::<SHELLEXECUTEINFOW>() as u32,
        fMask: SEE_MASK_NOCLOSEPROCESS,
        lpVerb: w!("runas"),
        lpFile: w!("cmd.exe"),
        lpParameters: w!("/d /c exit 0"),
        nShow: SW_HIDE.0,
        ..Default::default()
    };
    unsafe {
        if ShellExecuteExW(&mut request).is_err() || request.hProcess.is_invalid() {
            return false;
        }
        WaitForSingleObject(request.hProcess, INFINITE);
        let mut code = 1;
        let is_read = GetExitCodeProcess(request.hProcess, &mut code).is_ok();
        let _ = CloseHandle(request.hProcess);
        is_read && code == 0
    }
}

#[cfg(not(windows))]
pub fn is_allowed_by_an_administrator() -> bool {
    true
}
