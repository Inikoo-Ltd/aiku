use std::cell::RefCell;
use std::panic;
use std::sync::atomic::{AtomicU64, AtomicUsize, Ordering};

use sentry::protocol::{Event, User};
use sentry::types::Dsn;

const LONGEST_MESSAGE: usize = 500;
const MOST_REPORTS_A_RUN: usize = 10;
const UNWRAP_MESSAGES: [&str; 2] = ["called `Option::unwrap()` on a `None` value", "called `Result::unwrap()` on an `Err` value"];

static SIGNED_IN_USER: AtomicU64 = AtomicU64::new(0);
static PANICS: AtomicUsize = AtomicUsize::new(0);

thread_local! {
    static PANICKED_AT: RefCell<Option<String>> = const { RefCell::new(None) };
}

#[tauri::command]
pub fn set_crash_report_user(user_id: Option<u64>) {
    SIGNED_IN_USER.store(user_id.unwrap_or(0), Ordering::Relaxed);
}

pub fn start() {
    let Some(dsn) = option_env!("VITE_SENTRY_DSN").and_then(|dsn| dsn.parse::<Dsn>().ok()) else {
        return;
    };
    let print_only = panic::take_hook();
    if let Ok(guard) = panic::catch_unwind(|| start_sentry(dsn)) {
        std::mem::forget(guard);
        limit_reports(print_only);
    }
}

#[allow(deprecated)]
fn start_sentry(dsn: Dsn) -> sentry::ClientInitGuard {
    let _ = rustls::crypto::ring::default_provider().install_default();
    let guard = sentry::init((
        dsn,
        sentry::ClientOptions::new()
            .release(concat!("verba-desktop@", env!("CARGO_PKG_VERSION")))
            .environment(if cfg!(debug_assertions) { "local" } else { "production" })
            .max_breadcrumbs(0)
            .before_send(|event| Some(without_private_data(event))),
    ));
    sentry::configure_scope(|scope| scope.set_tag("side", "app"));
    guard
}

type PanicHook = Box<dyn Fn(&panic::PanicHookInfo<'_>) + Send + Sync>;

fn limit_reports(print_only: PanicHook) {
    let report_and_print = panic::take_hook();
    panic::set_hook(Box::new(move |info| {
        if PANICS.fetch_add(1, Ordering::Relaxed) >= MOST_REPORTS_A_RUN {
            return print_only(info);
        }
        let place = info.location().map(|place| format!("{}:{}", place.file(), place.line()));
        PANICKED_AT.with(|panicked_at| panicked_at.replace(place));
        report_and_print(info);
    }));
}

fn without_private_data(mut event: Event<'static>) -> Event<'static> {
    let user_id = SIGNED_IN_USER.load(Ordering::Relaxed);
    event.user = Some(User {
        id: (user_id != 0).then(|| user_id.to_string()),
        other: [("geo".to_string(), serde_json::json!({}))].into(),
        ..Default::default()
    });
    if let Some(place) = PANICKED_AT.with(|panicked_at| panicked_at.take()) {
        event.tags.insert("panicked_at".into(), place);
    }
    event.server_name = None;
    event.extra.clear();
    event.message = event.message.as_deref().map(without_private_text);
    for exception in event.exception.iter_mut() {
        exception.value = exception.value.as_deref().map(without_private_text);
    }
    event
}

fn without_private_text(text: &str) -> String {
    let known = UNWRAP_MESSAGES.into_iter().find(|message| text.starts_with(message)).unwrap_or("");
    let rest = &text[known.len()..];
    let cleaned = match rest.find(['"', '“', '”', '`']) {
        Some(quote) => format!("{known}{}…", &rest[..quote]),
        None => text.to_string(),
    };
    cleaned.chars().take(LONGEST_MESSAGE).collect()
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn a_report_carries_no_text_from_a_chat_and_no_computer_name() {
        SIGNED_IN_USER.store(42, Ordering::Relaxed);
        let mut event = Event::new();
        event.server_name = Some("Someones-MacBook".into());
        event.extra.insert("body".into(), "secret".into());
        event.exception = vec![sentry::protocol::Exception {
            ty: "panic".into(),
            value: Some("byte index 5 is not a char boundary; it is inside 'é' of `the secret plan`".into()),
            ..Default::default()
        }]
        .into();

        let sent = without_private_data(event);

        assert_eq!(sent.server_name, None);
        assert!(sent.extra.is_empty());
        assert_eq!(sent.user.and_then(|user| user.id).as_deref(), Some("42"));
        assert_eq!(sent.exception[0].value.as_deref(), Some("byte index 5 is not a char boundary; it is inside 'é' of …"));
        assert_eq!(without_private_text(r#"bad value <p("never closed"#), "bad value <p(…");
        assert_eq!(without_private_text("called `Option::unwrap()` on a `None` value"), "called `Option::unwrap()` on a `None` value");
        assert_eq!(without_private_text(r#"called `Result::unwrap()` on an `Err` value: Error("a name")"#), "called `Result::unwrap()` on an `Err` value: Error(…");
    }
}
