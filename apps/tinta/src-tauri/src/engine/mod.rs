pub mod aiku;
pub mod vault;

use std::collections::{HashMap, HashSet, VecDeque};
use std::sync::{Arc, Condvar, Mutex, MutexGuard};
use std::thread;
use std::time::{Duration, Instant};

use serde::Serialize;
use time::format_description::well_known::Rfc3339;
use time::OffsetDateTime;

use crate::printing::{InstalledPrinter, Outcome, PrintRequest, Printing, Problem};
use aiku::{Aiku, Refusal, StationPrint, StationPrinter};
use vault::Vault;

const ASK_EVERY: Duration = Duration::from_secs(2);
const LOOK_AT_PRINTERS_EVERY: Duration = Duration::from_secs(5);
const LIST_PRINTERS_EVERY: Duration = Duration::from_secs(600);
const REFRESH_EVERY: Duration = Duration::from_secs(15);
const KEPT_FOR_ANOTHER_PRINT: usize = 100;
const DAYS_SHOWN: u32 = 2;
const TRIES_PER_REPORT: u32 = 5;

#[derive(Clone, Copy, Debug, Eq, PartialEq, Serialize)]
#[serde(rename_all = "camelCase")]
pub enum Hand {
    Waiting,
    Printing,
    Sent,
    NotPrinted,
    Unsure,
    Cancelled,
}

#[derive(Clone, Copy, Debug, Eq, PartialEq)]
enum Report {
    Printed,
    NotPrinted(Problem),
    Cancelled,
}

#[derive(Clone, Debug, PartialEq, Serialize)]
pub struct ShownPrint {
    #[serde(flatten)]
    pub print: StationPrint,
    pub hand: Option<Hand>,
    pub can_print_again: bool,
    pub is_asked_again: bool,
}

#[derive(Clone, Debug, PartialEq, Serialize)]
pub struct ShownPrinter {
    #[serde(flatten)]
    pub printer: StationPrinter,
    pub problem: Option<Problem>,
}

#[derive(Clone, Debug, PartialEq, Serialize)]
pub struct Snapshot {
    pub name: String,
    pub computer_name: String,
    pub is_online: bool,
    pub is_aiku_in_trouble: bool,
    pub last_seen_at: String,
    pub paused_until: Option<String>,
    pub printers: Vec<ShownPrinter>,
    pub prints: Vec<ShownPrint>,
}

#[derive(Clone, Copy, Debug, Eq, PartialEq, Serialize)]
#[serde(rename_all = "camelCase")]
pub enum ConnectAnswer {
    Connected,
    WrongCode,
    NoInternet,
    TooManyTries,
    NotAvailable,
    AikuProblem,
    NotKept,
}

#[derive(Default)]
struct State {
    token: Option<String>,
    name: String,
    is_online: bool,
    is_aiku_in_trouble: bool,
    last_seen_at: String,
    paused_until: Option<OffsetDateTime>,
    days: u32,
    printers: Vec<StationPrinter>,
    prints: Vec<StationPrint>,
    local_prints: Vec<StationPrint>,
    hands: HashMap<i64, Hand>,
    asked_again: HashSet<i64>,
    queue: VecDeque<i64>,
    requests: HashMap<i64, Arc<PrintRequest>>,
    kept: VecDeque<i64>,
    reports: VecDeque<(i64, Report)>,
    refused_reports: u32,
    problems: HashMap<String, Problem>,
    listed: Vec<InstalledPrinter>,
    listed_at: Option<Instant>,
    looked_at: Option<Instant>,
    refreshed_at: Option<Instant>,
    is_called: bool,
    is_asking_once: bool,
    local_id: i64,
}

struct Shared {
    state: Mutex<State>,
    contact: Condvar,
    printer: Condvar,
    aiku: Aiku,
    vault: Box<dyn Vault>,
    printing: Box<dyn Printing>,
    tell: Box<dyn Fn(Option<Snapshot>) + Send + Sync>,
    computer_name: String,
    told: Mutex<Option<Option<Snapshot>>>,
}

#[derive(Clone)]
pub struct Engine(Arc<Shared>);

fn now() -> String {
    text_of(OffsetDateTime::now_utc())
}

fn text_of(moment: OffsetDateTime) -> String {
    moment.format(&Rfc3339).unwrap_or_default()
}

fn is_due(last: Option<Instant>, every: Duration) -> bool {
    last.is_none_or(|last| last.elapsed() >= every)
}

impl Engine {
    pub fn new(server: &str, computer_name: String, vault: Box<dyn Vault>, printing: Box<dyn Printing>, tell: impl Fn(Option<Snapshot>) + Send + Sync + 'static) -> Self {
        let state = State { token: vault.token(), is_online: true, last_seen_at: now(), days: DAYS_SHOWN, ..State::default() };
        Self(Arc::new(Shared {
            state: Mutex::new(state),
            contact: Condvar::new(),
            printer: Condvar::new(),
            aiku: Aiku::new(server),
            vault,
            printing,
            tell: Box::new(tell),
            computer_name,
            told: Mutex::new(None),
        }))
    }

    pub fn start(&self) {
        let contact = self.clone();
        thread::spawn(move || contact.keep_in_touch());
        let printer = self.clone();
        thread::spawn(move || printer.keep_printing());
    }

    fn state(&self) -> MutexGuard<'_, State> {
        self.0.state.lock().unwrap_or_else(|poisoned| poisoned.into_inner())
    }

    fn call(&self) {
        self.state().is_called = true;
        self.0.contact.notify_all();
    }

    pub fn snapshot(&self) -> Option<Snapshot> {
        let state = self.state();
        state.token.as_ref()?;
        let shown = |print: &StationPrint| ShownPrint {
            print: print.clone(),
            hand: state.hands.get(&print.id).copied(),
            can_print_again: state.requests.contains_key(&print.id),
            is_asked_again: state.asked_again.contains(&print.id),
        };
        Some(Snapshot {
            name: if state.name.is_empty() { self.0.computer_name.clone() } else { state.name.clone() },
            computer_name: self.0.computer_name.clone(),
            is_online: state.is_online,
            is_aiku_in_trouble: state.is_aiku_in_trouble,
            last_seen_at: state.last_seen_at.clone(),
            paused_until: state.paused_until.map(text_of),
            printers: state.printers.iter().map(|printer| ShownPrinter { printer: printer.clone(), problem: state.problems.get(&printer.name).copied() }).collect(),
            prints: state.local_prints.iter().chain(&state.prints).map(shown).collect(),
        })
    }

    fn tell_window(&self) {
        let mut told = self.0.told.lock().unwrap_or_else(|poisoned| poisoned.into_inner());
        let snapshot = self.snapshot();
        let is_news = match (told.as_ref(), &snapshot) {
            (Some(Some(before)), Some(after)) => Snapshot { last_seen_at: String::new(), ..before.clone() } != Snapshot { last_seen_at: String::new(), ..after.clone() },
            (Some(None), None) => false,
            _ => true,
        };
        if is_news {
            *told = Some(snapshot.clone());
            (self.0.tell)(snapshot);
        }
    }

    pub fn connect(&self, code: &str) -> ConnectAnswer {
        let (token, name) = match self.0.aiku.pair(code, &self.0.computer_name) {
            Ok(paired) => paired,
            Err(Refusal::Unreachable) => return ConnectAnswer::NoInternet,
            Err(Refusal::Refused(422)) => return ConnectAnswer::WrongCode,
            Err(Refusal::Refused(429)) => return ConnectAnswer::TooManyTries,
            Err(Refusal::Refused(404)) => return ConnectAnswer::NotAvailable,
            Err(_) => return ConnectAnswer::AikuProblem,
        };
        if !self.0.vault.keep(&token) {
            let _ = self.0.aiku.disconnect(&token);
            return ConnectAnswer::NotKept;
        }
        *self.state() = State { token: Some(token), name, is_online: true, last_seen_at: now(), days: DAYS_SHOWN, ..State::default() };
        self.tell_window();
        self.call();
        ConnectAnswer::Connected
    }

    pub fn disconnect(&self) -> bool {
        let Some(token) = self.state().token.clone() else {
            return true;
        };
        if matches!(self.0.aiku.disconnect(&token), Err(Refusal::Unreachable | Refusal::Refused(_))) {
            return false;
        }
        self.forget(&token);
        true
    }

    fn forget(&self, token: &str) {
        {
            let mut state = self.state();
            if state.token.as_deref() != Some(token) {
                return;
            }
            self.0.vault.forget();
            *state = State { days: DAYS_SHOWN, ..State::default() };
        }
        self.tell_window();
    }

    pub fn pause(&self, minutes: u32) {
        self.state().paused_until = Some(OffsetDateTime::now_utc() + Duration::from_secs(u64::from(minutes) * 60));
        self.tell_window();
    }

    pub fn resume(&self) {
        self.state().paused_until = None;
        self.tell_window();
        self.call();
    }

    pub fn look_back(&self, days: u32) {
        {
            let mut state = self.state();
            if days <= state.days {
                return;
            }
            state.days = days;
            state.refreshed_at = None;
        }
        self.call();
    }

    pub fn print_again(&self, print_id: i64) -> bool {
        {
            let mut state = self.state();
            let Some(request) = state.requests.get(&print_id).cloned() else {
                return false;
            };
            let Some(original) = state.local_prints.iter().chain(&state.prints).find(|print| print.id == print_id).cloned() else {
                return false;
            };
            state.local_id -= 1;
            let id = state.local_id;
            let copy = StationPrint { id, kind: original.kind, title: original.title, printer: original.printer, paper: original.paper, asked_by: Some(self.0.computer_name.clone()), asked_at: now(), taken_at: Some(now()), state: "claimed".into(), ..StationPrint::default() };
            state.local_prints.insert(0, copy);
            state.asked_again.insert(print_id);
            state.take(id, request);
        }
        self.0.printer.notify_all();
        self.tell_window();
        true
    }

    pub fn cancel(&self, print_id: i64) {
        {
            let mut state = self.state();
            if matches!(state.hands.get(&print_id), Some(hand) if *hand != Hand::Waiting) {
                return;
            }
            state.queue.retain(|id| *id != print_id);
            state.finish(print_id, Hand::Cancelled, Some(Report::Cancelled));
        }
        self.tell_window();
        self.call();
    }

    pub fn test_label(&self, printer_id: i64) -> bool {
        let Some(token) = self.state().token.clone() else {
            return false;
        };
        let is_asked = self.0.aiku.test_label(&token, printer_id).is_ok();
        if is_asked {
            self.state().is_asking_once = true;
            self.call();
        }
        is_asked
    }

    fn keep_in_touch(&self) {
        self.tell_window();
        loop {
            self.keep_in_touch_once();
            let state = self.state();
            let (mut state, _) = self.0.contact.wait_timeout_while(state, ASK_EVERY, |state| !state.is_called).unwrap_or_else(|poisoned| poisoned.into_inner());
            state.is_called = false;
        }
    }

    pub fn keep_in_touch_once(&self) {
        let (token, is_paused) = {
            let mut state = self.state();
            if state.paused_until.is_some_and(|until| until <= OffsetDateTime::now_utc()) {
                state.paused_until = None;
            }
            let is_asking_once = std::mem::take(&mut state.is_asking_once);
            (state.token.clone(), state.paused_until.is_some() && !is_asking_once)
        };
        let Some(token) = token else {
            return;
        };
        let answer = self.send_reports(&token).and_then(|()| if is_paused { Ok(false) } else { self.exchange(&token).map(|()| true) });
        match answer {
            Ok(has_asked) => {
                let mut state = self.state();
                if has_asked && state.token.as_ref() == Some(&token) {
                    state.is_online = true;
                    state.is_aiku_in_trouble = false;
                    state.last_seen_at = now();
                }
            }
            Err(Refusal::NotPaired) => self.forget(&token),
            Err(refusal) => {
                eprintln!("aiku could not be asked: {refusal:?}");
                let mut state = self.state();
                state.is_online = false;
                state.is_aiku_in_trouble = refusal != Refusal::Unreachable;
                state.listed_at = None;
                state.refreshed_at = None;
            }
        }
        self.tell_window();
    }

    fn send_reports(&self, token: &str) -> Result<(), Refusal> {
        loop {
            let Some((print_id, report)) = self.state().reports.front().copied() else {
                return Ok(());
            };
            let answer = match report {
                Report::Printed => self.0.aiku.report(token, print_id, None),
                Report::NotPrinted(problem) => self.0.aiku.report(token, print_id, Some(problem.code())),
                Report::Cancelled => self.0.aiku.cancel(token, print_id),
            };
            let mut state = self.state();
            if matches!(answer, Err(Refusal::Refused(_))) {
                state.refused_reports += 1;
            }
            match answer {
                Err(Refusal::Refused(status)) if !matches!(status, 404 | 422) && state.refused_reports < TRIES_PER_REPORT => return Err(Refusal::Refused(status)),
                Err(Refusal::Refused(_)) | Ok(()) => {
                    state.refused_reports = 0;
                    state.reports.pop_front();
                    state.refreshed_at = None;
                }
                Err(refusal) => return Err(refusal),
            }
        }
    }

    fn exchange(&self, token: &str) -> Result<(), Refusal> {
        self.look_at_printers(token)?;
        let claimed = self.0.aiku.claim(token)?;
        if !claimed.is_empty() {
            let mut state = self.state();
            for (print_id, request) in claimed {
                state.take(print_id, Arc::new(request));
            }
            state.refreshed_at = None;
            drop(state);
            self.0.printer.notify_all();
        }
        let days = {
            let state = self.state();
            if !is_due(state.refreshed_at, REFRESH_EVERY) {
                return Ok(());
            }
            state.days
        };
        let view = self.0.aiku.view(token, days)?;
        let mut state = self.state();
        state.name = view.name;
        state.printers = view.printers;
        state.prints = view.prints;
        state.refreshed_at = Some(Instant::now());
        state.let_go_of_finished_prints();
        Ok(())
    }

    fn look_at_printers(&self, token: &str) -> Result<(), Refusal> {
        if !is_due(self.state().looked_at, LOOK_AT_PRINTERS_EVERY) {
            return Ok(());
        }
        let names = self.0.printing.names();
        let (is_list_due, printers) = {
            let state = self.state();
            let is_changed = names.len() != state.listed.len() || names.iter().any(|name| !state.listed.iter().any(|printer| printer.name == *name));
            (is_changed || is_due(state.listed_at, LIST_PRINTERS_EVERY), state.printers.clone())
        };
        let problems = printers.iter().filter_map(|printer| Some((printer.name.clone(), self.0.printing.problem_of(&printer.name)?))).collect();
        self.state().problems = problems;
        if is_list_due {
            let installed = self.0.printing.installed();
            self.0.aiku.list_printers(token, &installed)?;
            let mut state = self.state();
            state.listed = installed;
            state.listed_at = Some(Instant::now());
            state.refreshed_at = None;
        }
        self.state().looked_at = Some(Instant::now());
        Ok(())
    }

    fn keep_printing(&self) {
        loop {
            let state = self.state();
            drop(self.0.printer.wait_while(state, |state| state.queue.is_empty()).unwrap_or_else(|poisoned| poisoned.into_inner()));
            self.print_next();
        }
    }

    pub fn print_next(&self) -> bool {
        let (print_id, request) = {
            let mut state = self.state();
            let Some(print_id) = state.queue.pop_front() else {
                return false;
            };
            let Some(request) = state.requests.get(&print_id).cloned() else {
                return true;
            };
            state.hands.insert(print_id, Hand::Printing);
            (print_id, request)
        };
        self.tell_window();
        let outcome = std::panic::catch_unwind(std::panic::AssertUnwindSafe(|| self.0.printing.print(&request))).unwrap_or(Outcome::Unsure);
        {
            let mut state = self.state();
            match outcome {
                Outcome::Printed => state.finish(print_id, Hand::Sent, Some(Report::Printed)),
                Outcome::NotPrinted(problem) => {
                    state.finish(print_id, Hand::NotPrinted, Some(Report::NotPrinted(problem)));
                    if let Some(print) = state.local_prints.iter_mut().find(|print| print.id == print_id) {
                        print.problem = Some(problem.code().to_string());
                    }
                }
                Outcome::Unsure => state.finish(print_id, Hand::Unsure, None),
            }
            state.looked_at = None;
        }
        self.tell_window();
        self.call();
        true
    }
}

impl State {
    fn take(&mut self, print_id: i64, request: Arc<PrintRequest>) {
        self.requests.insert(print_id, request);
        self.hands.insert(print_id, Hand::Waiting);
        self.queue.push_back(print_id);
        self.kept.push_back(print_id);
        while self.kept.len() > KEPT_FOR_ANOTHER_PRINT {
            let Some(place) = self.kept.iter().position(|id| !matches!(self.hands.get(id), Some(Hand::Waiting | Hand::Printing))) else {
                return;
            };
            if let Some(oldest) = self.kept.remove(place) {
                self.requests.remove(&oldest);
            }
        }
    }

    fn finish(&mut self, print_id: i64, hand: Hand, report: Option<Report>) {
        self.hands.insert(print_id, hand);
        if print_id >= 0 {
            self.reports.extend(report.map(|report| (print_id, report)));
        } else if let Some(print) = self.local_prints.iter_mut().find(|print| print.id == print_id) {
            print.finished_at = Some(now());
        }
    }

    fn let_go_of_finished_prints(&mut self) {
        let is_open = |id: &i64| self.prints.iter().any(|print| print.id == *id && matches!(print.state.as_str(), "claimed" | "queued"));
        let reported: HashSet<i64> = self.reports.iter().map(|(id, _)| *id).collect();
        let settled: Vec<i64> = self
            .hands
            .iter()
            .filter(|(id, hand)| **id >= 0 && !matches!(hand, Hand::Waiting | Hand::Printing) && !reported.contains(id) && !is_open(id))
            .map(|(id, _)| *id)
            .collect();
        for id in settled {
            self.hands.remove(&id);
        }
    }
}
