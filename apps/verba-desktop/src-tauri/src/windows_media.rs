use tauri::plugin::{Builder, TauriPlugin};
use tauri::Runtime;
use webview2_com::Microsoft::Web::WebView2::Win32::{
    ICoreWebView2PermissionRequestedEventArgs, COREWEBVIEW2_PERMISSION_KIND, COREWEBVIEW2_PERMISSION_KIND_CAMERA,
    COREWEBVIEW2_PERMISSION_KIND_MICROPHONE, COREWEBVIEW2_PERMISSION_STATE_ALLOW,
};
use webview2_com::PermissionRequestedEventHandler;

pub fn init<R: Runtime>() -> TauriPlugin<R> {
    Builder::new("windows-media")
        .on_webview_ready(|webview| {
            let _ = webview.with_webview(|platform| unsafe {
                let Ok(core) = platform.controller().CoreWebView2() else {
                    return;
                };
                let handler = PermissionRequestedEventHandler::create(Box::new(|_, request| {
                    if let Some(request) = request {
                        allow_calls(&request);
                    }
                    Ok(())
                }));
                let mut token = 0i64;
                let _ = core.add_PermissionRequested(&handler, &mut token);
            });
        })
        .build()
}

unsafe fn allow_calls(request: &ICoreWebView2PermissionRequestedEventArgs) {
    let mut kind = COREWEBVIEW2_PERMISSION_KIND::default();
    if request.PermissionKind(&mut kind).is_err() {
        return;
    }
    if kind == COREWEBVIEW2_PERMISSION_KIND_MICROPHONE || kind == COREWEBVIEW2_PERMISSION_KIND_CAMERA {
        let _ = request.SetState(COREWEBVIEW2_PERMISSION_STATE_ALLOW);
    }
}
