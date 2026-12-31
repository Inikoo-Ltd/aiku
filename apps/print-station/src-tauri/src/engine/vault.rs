use std::sync::Mutex;

const SERVICE: &str = "io.aiku.tinta";

pub trait Vault: Send + Sync {
    fn token(&self) -> Option<String>;
    fn keep(&self, token: &str) -> bool;
    fn forget(&self);
}

pub struct SystemVault {
    server: String,
}

impl SystemVault {
    pub fn new(server: &str) -> Self {
        Self { server: server.to_string() }
    }

    fn entry(&self) -> Option<keyring::Entry> {
        keyring::Entry::new(SERVICE, &self.server).ok()
    }
}

impl Vault for SystemVault {
    fn token(&self) -> Option<String> {
        self.entry()?.get_password().ok()
    }

    fn keep(&self, token: &str) -> bool {
        self.entry().is_some_and(|entry| entry.set_password(token).is_ok())
    }

    fn forget(&self) {
        if let Some(entry) = self.entry() {
            let _ = entry.delete_credential();
        }
    }
}

#[derive(Default)]
pub struct MemoryVault(Mutex<Option<String>>);

impl Vault for MemoryVault {
    fn token(&self) -> Option<String> {
        self.0.lock().unwrap().clone()
    }

    fn keep(&self, token: &str) -> bool {
        *self.0.lock().unwrap() = Some(token.to_string());
        true
    }

    fn forget(&self) {
        *self.0.lock().unwrap() = None;
    }
}
