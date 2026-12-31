use std::time::Duration;

use base64::{engine::general_purpose::STANDARD, Engine as _};
use serde::de::DeserializeOwned;
use serde::{Deserialize, Serialize};
use serde_json::{json, Value};
use ureq::tls::{RootCerts, TlsConfig, TlsProvider};
use ureq::{Agent, Body, http::Response};

use crate::printing::{InstalledPrinter, PrintRequest};

const CONNECT_TIMEOUT: Duration = Duration::from_secs(5);
const ANSWER_TIMEOUT: Duration = Duration::from_secs(20);
const LARGEST_ANSWER: u64 = 200 * 1024 * 1024;

#[derive(Clone, Copy, Debug, Eq, PartialEq)]
pub enum Refusal {
    Unreachable,
    NotPaired,
    Refused(u16),
}

#[derive(Clone, Debug, Deserialize, PartialEq, Serialize)]
pub struct StationPrinter {
    pub id: i64,
    pub name: String,
    pub paper: Option<String>,
    pub through: Option<String>,
}

#[derive(Clone, Debug, Default, Deserialize, PartialEq, Serialize)]
pub struct StationPrint {
    pub id: i64,
    pub kind: Option<String>,
    pub title: String,
    pub printer: String,
    pub paper: Option<String>,
    pub asked_by: Option<String>,
    pub asked_at: String,
    pub taken_at: Option<String>,
    pub finished_at: Option<String>,
    pub state: String,
    pub printnode_failed: bool,
    pub has_no_answer: bool,
    pub is_cancelled: bool,
    pub problem: Option<String>,
}

#[derive(Clone, Debug, Deserialize)]
pub struct StationView {
    pub name: String,
    pub printers: Vec<StationPrinter>,
    pub prints: Vec<StationPrint>,
}

#[derive(Deserialize)]
struct Paired {
    token: String,
    station: PairedStation,
}

#[derive(Deserialize)]
struct PairedStation {
    name: String,
}

#[derive(Deserialize)]
struct Claimed {
    jobs: Vec<ClaimedJob>,
}

#[derive(Deserialize)]
struct ClaimedJob {
    id: i64,
    printer: String,
    title: String,
    options: Value,
    pdf_base64: Option<String>,
}

pub struct Aiku {
    agent: Agent,
    address: String,
}

impl Aiku {
    pub fn new(server: &str) -> Self {
        let tls = TlsConfig::builder().provider(TlsProvider::NativeTls).root_certs(RootCerts::PlatformVerifier).build();
        let agent = Agent::config_builder()
            .tls_config(tls)
            .timeout_connect(Some(CONNECT_TIMEOUT))
            .timeout_global(Some(ANSWER_TIMEOUT))
            .http_status_as_error(false)
            .max_redirects(0)
            .max_redirects_will_error(false)
            .user_agent(concat!("Tinta/", env!("CARGO_PKG_VERSION")))
            .build()
            .into();
        Self { agent, address: format!("{}/app/api/print-station", server.trim_end_matches('/')) }
    }

    fn read<T: DeserializeOwned>(answer: Result<Response<Body>, ureq::Error>) -> Result<T, Refusal> {
        let mut answer = answer.map_err(|error| {
            eprintln!("aiku did not answer: {error}");
            Refusal::Unreachable
        })?;
        match answer.status().as_u16() {
            200..=299 => answer.body_mut().with_config().limit(LARGEST_ANSWER).read_json().map_err(|_| Refusal::Unreachable),
            401 => Err(Refusal::NotPaired),
            status => Err(Refusal::Refused(status)),
        }
    }

    fn post<T: DeserializeOwned>(&self, token: &str, path: &str, body: &Value) -> Result<T, Refusal> {
        Self::read(self.agent.post(format!("{}{path}", self.address)).header("Authorization", bearer(token)).header("Accept", "application/json").send_json(body))
    }

    pub fn pair(&self, code: &str, computer_name: &str) -> Result<(String, String), Refusal> {
        let body = json!({ "code": code, "computer_name": computer_name, "platform": std::env::consts::OS });
        let paired: Paired = Self::read(self.agent.post(format!("{}/pair", self.address)).header("Accept", "application/json").send_json(&body))?;
        Ok((paired.token, paired.station.name))
    }

    pub fn view(&self, token: &str, days: u32) -> Result<StationView, Refusal> {
        Self::read(self.agent.get(format!("{}?days={days}", self.address)).header("Authorization", bearer(token)).header("Accept", "application/json").call())
    }

    pub fn disconnect(&self, token: &str) -> Result<(), Refusal> {
        Self::read::<Value>(self.agent.delete(&self.address).header("Authorization", bearer(token)).header("Accept", "application/json").call()).map(|_| ())
    }

    pub fn list_printers(&self, token: &str, printers: &[InstalledPrinter]) -> Result<(), Refusal> {
        let body = json!({ "printers": printers });
        Self::read::<Value>(self.agent.put(format!("{}/printers", self.address)).header("Authorization", bearer(token)).header("Accept", "application/json").send_json(&body)).map(|_| ())
    }

    pub fn claim(&self, token: &str) -> Result<Vec<(i64, PrintRequest)>, Refusal> {
        let claimed: Claimed = self.post(token, "/jobs/claim", &json!({}))?;
        Ok(claimed.jobs.into_iter().map(request_from).collect())
    }

    pub fn report(&self, token: &str, print_id: i64, problem: Option<&str>) -> Result<(), Refusal> {
        self.post::<Value>(token, &format!("/jobs/{print_id}/result"), &json!({ "printed": problem.is_none(), "error": problem })).map(|_| ())
    }

    pub fn cancel(&self, token: &str, print_id: i64) -> Result<(), Refusal> {
        self.post::<Value>(token, &format!("/jobs/{print_id}/cancel"), &json!({})).map(|_| ())
    }

    pub fn test_label(&self, token: &str, printer_id: i64) -> Result<(), Refusal> {
        self.post::<Value>(token, &format!("/printers/{printer_id}/test-label"), &json!({})).map(|_| ())
    }
}

fn bearer(token: &str) -> String {
    format!("Bearer {token}")
}

fn request_from(job: ClaimedJob) -> (i64, PrintRequest) {
    let is_flag_on = |flag: &Value| flag.as_bool().unwrap_or_else(|| flag.as_i64() == Some(1));
    let request = PrintRequest {
        printer: job.printer,
        title: job.title,
        pdf: pdf_from(&job.pdf_base64.unwrap_or_default()),
        paper: job.options.get("paper").and_then(Value::as_str).map(str::to_string),
        is_shrunk_to_fit: job.options.get("fit_to_page").is_none_or(is_flag_on),
    };
    (job.id, request)
}

fn pdf_from(text: &str) -> Vec<u8> {
    let text = text.rsplit(',').next().unwrap_or_default();
    let clean: String = text.chars().filter(|letter| !letter.is_ascii_whitespace()).collect();
    STANDARD.decode(clean).unwrap_or_default()
}
