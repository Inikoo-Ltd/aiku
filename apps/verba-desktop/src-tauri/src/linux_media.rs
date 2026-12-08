use tauri::plugin::{Builder, TauriPlugin};
use tauri::Runtime;

pub fn init<R: Runtime>() -> TauriPlugin<R> {
    Builder::new("linux-media")
        .on_webview_ready(|webview| {
            let _ = webview.with_webview(|platform| allow_calls(&platform.inner()));
        })
        .build()
}

fn allow_calls(webview: &webkit2gtk::WebView) {
    use webkit2gtk::{PermissionRequestExt, SettingsExt, WebViewExt};

    if let Some(settings) = WebViewExt::settings(webview) {
        settings.set_enable_media_stream(true);
        settings.set_enable_webrtc(true);
    }
    webview.connect_permission_request(|_, request| {
        request.allow();
        true
    });
}
