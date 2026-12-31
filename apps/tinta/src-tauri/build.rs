use std::fs;

const SETTING: &str = "VITE_AIKU_API_BASE_URL";
const LOCAL_AIKU: &str = "https://app.aiku.test";

fn main() {
    println!("cargo:rerun-if-changed=../.env.local");
    println!("cargo:rerun-if-env-changed={SETTING}");
    let server = std::env::var(SETTING).ok().or_else(server_in_env_file).unwrap_or_else(|| LOCAL_AIKU.to_string());
    println!("cargo:rustc-env=TINTA_SERVER={}", server.trim_end_matches('/'));
    tauri_build::build()
}

fn server_in_env_file() -> Option<String> {
    let content = fs::read_to_string("../.env.local").ok()?;
    let value = content.lines().find_map(|line| line.trim().strip_prefix(SETTING)?.trim_start().strip_prefix('='))?;
    let value = value.trim().trim_matches('"').trim_matches('\'');
    (!value.is_empty()).then(|| value.to_string())
}
