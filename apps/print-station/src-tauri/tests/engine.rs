use std::collections::VecDeque;
use std::io::{BufRead, BufReader, Read, Write};
use std::net::TcpListener;
use std::sync::{Arc, Mutex};
use std::thread;

use serde_json::{json, Value};
use tinta_lib::engine::vault::{MemoryVault, Vault};
use tinta_lib::engine::{ConnectAnswer, Engine, Hand, Snapshot};
use tinta_lib::printing::{InstalledPrinter, Outcome, PrintRequest, Printing, Problem};

const PDF: &str = "JVBERi0xLjQ=";

#[derive(Default)]
struct Script {
    asked: Vec<(String, Value)>,
    answers: VecDeque<(&'static str, u16, Value)>,
    prints: Vec<Value>,
}

#[derive(Clone, Default)]
struct FakeAiku(Arc<Mutex<Script>>);

impl FakeAiku {
    fn start(&self) -> String {
        let listener = TcpListener::bind("127.0.0.1:0").unwrap();
        let address = format!("http://{}", listener.local_addr().unwrap());
        let fake = self.clone();
        thread::spawn(move || {
            for stream in listener.incoming() {
                let mut stream = stream.unwrap();
                let mut reader = BufReader::new(stream.try_clone().unwrap());
                let mut first = String::new();
                reader.read_line(&mut first).unwrap();
                let mut length = 0;
                loop {
                    let mut line = String::new();
                    reader.read_line(&mut line).unwrap();
                    if line.trim().is_empty() {
                        break;
                    }
                    if let Some(value) = line.to_ascii_lowercase().strip_prefix("content-length:") {
                        length = value.trim().parse().unwrap();
                    }
                }
                let mut body = vec![0; length];
                reader.read_exact(&mut body).unwrap();
                let call = first.rsplit_once(" HTTP").unwrap().0.replace("/app/api/print-station", "");
                let (status, answer) = fake.answer(&call, serde_json::from_slice(&body).unwrap_or(Value::Null));
                let answer = answer.to_string();
                write!(stream, "HTTP/1.1 {status} X\r\nContent-Type: application/json\r\nContent-Length: {}\r\nConnection: close\r\n\r\n{answer}", answer.len()).unwrap();
            }
        });
        address
    }

    fn answer(&self, call: &str, body: Value) -> (u16, Value) {
        let mut script = self.0.lock().unwrap();
        script.asked.push((call.to_string(), body));
        if let Some(place) = script.answers.iter().position(|(wanted, _, _)| *wanted == call) {
            let (_, status, answer) = script.answers.remove(place).unwrap();
            return (status, answer);
        }
        match call {
            "POST /pair" => (200, json!({ "token": "secret", "station": { "id": 1, "name": "Bench 1" }, "poll_seconds": 2 })),
            "POST /jobs/claim" => (200, json!({ "jobs": [] })),
            call if call.starts_with("GET ") => {
                (200, json!({ "name": "Bench 1", "printers": [{ "id": 5, "name": "Zebra", "paper": null, "through": "station" }], "prints": script.prints }))
            }
            _ => (200, json!({})),
        }
    }

    fn next(&self, call: &'static str, status: u16, answer: Value) {
        self.0.lock().unwrap().answers.push_back((call, status, answer));
    }

    fn calls(&self, call: &str) -> Vec<Value> {
        self.0.lock().unwrap().asked.iter().filter(|(asked, _)| asked == call).map(|(_, body)| body.clone()).collect()
    }

    fn give(&self, id: i64) {
        self.next("POST /jobs/claim", 200, json!({ "jobs": [{ "id": id, "printer": "Zebra", "title": format!("Label {id}"), "options": { "paper": "A6", "fit_to_page": false }, "pdf_base64": PDF }] }));
        self.0.lock().unwrap().prints.push(print_in_aiku(id, "claimed"));
    }
}

fn print_in_aiku(id: i64, state: &str) -> Value {
    json!({
        "id": id, "kind": "shipment_label", "title": format!("Label {id}"), "printer": "Zebra", "paper": "A6", "asked_by": "Arya",
        "asked_at": "2026-12-31T10:00:00Z", "taken_at": "2026-12-31T10:00:01Z", "finished_at": null, "state": state,
        "printnode_failed": false, "has_no_answer": false, "is_cancelled": false, "problem": null
    })
}

#[derive(Clone, Default)]
struct FakePrinting(Arc<Mutex<(Vec<PrintRequest>, VecDeque<Outcome>)>>);

impl Printing for FakePrinting {
    fn names(&self) -> Vec<String> {
        vec!["Zebra".into()]
    }

    fn installed(&self) -> Vec<InstalledPrinter> {
        vec![InstalledPrinter { name: "Zebra".into(), is_default: true, papers: vec![] }]
    }

    fn problem_of(&self, _: &str) -> Option<Problem> {
        None
    }

    fn print(&self, request: &PrintRequest) -> Outcome {
        let mut fake = self.0.lock().unwrap();
        fake.0.push(request.clone());
        fake.1.pop_front().unwrap_or(Outcome::Printed)
    }
}

struct Bench {
    aiku: FakeAiku,
    printing: FakePrinting,
    engine: Engine,
}

fn connected_bench() -> Bench {
    let aiku = FakeAiku::default();
    let printing = FakePrinting::default();
    let engine = Engine::new(&aiku.start(), "TABLE01".into(), Box::new(MemoryVault::default()), Box::new(printing.clone()), |_| {});
    assert_eq!(engine.connect("AAAA2222"), ConnectAnswer::Connected);
    Bench { aiku, printing, engine }
}

impl Bench {
    fn snapshot(&self) -> Snapshot {
        self.engine.snapshot().unwrap()
    }

    fn hand(&self, id: i64) -> Option<Hand> {
        self.snapshot().prints.iter().find(|print| print.print.id == id).unwrap().hand
    }

    fn printed(&self) -> usize {
        self.printing.0.lock().unwrap().0.len()
    }

    fn outcome(&self, outcome: Outcome) {
        self.printing.0.lock().unwrap().1.push_back(outcome);
    }
}

#[test]
fn a_code_connects_the_computer_and_its_printers_are_listed_once() {
    let bench = connected_bench();
    bench.engine.keep_in_touch_once();
    bench.engine.keep_in_touch_once();

    let paired = &bench.aiku.calls("POST /pair")[0];
    assert_eq!((paired["code"].as_str(), paired["computer_name"].as_str()), (Some("AAAA2222"), Some("TABLE01")));
    assert_eq!(bench.aiku.calls("PUT /printers"), [json!({ "printers": [{ "name": "Zebra", "is_default": true, "papers": [] }] })]);
    assert_eq!(bench.aiku.calls("POST /jobs/claim").len(), 2);
    assert_eq!(bench.snapshot().printers[0].printer.name, "Zebra");
}

#[test]
fn a_refused_code_says_why() {
    let aiku = FakeAiku::default();
    let engine = Engine::new(&aiku.start(), "TABLE01".into(), Box::new(MemoryVault::default()), Box::new(FakePrinting::default()), |_| {});
    for (status, answer) in [(422, ConnectAnswer::WrongCode), (429, ConnectAnswer::TooManyTries), (404, ConnectAnswer::NotAvailable), (500, ConnectAnswer::AikuProblem)] {
        aiku.next("POST /pair", status, json!({}));
        assert_eq!(engine.connect("AAAA2222"), answer);
    }
    assert!(engine.snapshot().is_none());
}

#[test]
fn a_print_comes_out_once_and_is_reported() {
    let bench = connected_bench();
    bench.aiku.give(7);
    bench.engine.keep_in_touch_once();
    assert_eq!(bench.hand(7), Some(Hand::Waiting));
    assert!(bench.engine.print_next());
    assert!(!bench.engine.print_next());
    assert_eq!(bench.hand(7), Some(Hand::Sent));

    let request = bench.printing.0.lock().unwrap().0[0].clone();
    assert_eq!((request.pdf.as_slice(), request.paper.as_deref(), request.is_shrunk_to_fit), (b"%PDF-1.4".as_slice(), Some("A6"), false));

    bench.aiku.next("POST /jobs/7/result", 503, json!({}));
    bench.engine.keep_in_touch_once();
    assert!(!bench.snapshot().is_online);
    bench.engine.keep_in_touch_once();
    bench.engine.keep_in_touch_once();
    assert_eq!(bench.aiku.calls("POST /jobs/7/result"), vec![json!({ "printed": true, "error": null }); 2]);
    assert!(bench.snapshot().is_online);
    assert_eq!(bench.printed(), 1);
}

#[test]
fn a_print_that_did_not_come_out_says_why_and_an_unsure_one_says_nothing() {
    let bench = connected_bench();
    bench.outcome(Outcome::NotPrinted(Problem::OutOfPaper));
    bench.outcome(Outcome::Unsure);
    for id in [7, 8] {
        bench.aiku.give(id);
        bench.engine.keep_in_touch_once();
        bench.engine.print_next();
        bench.engine.keep_in_touch_once();
    }
    assert_eq!(bench.aiku.calls("POST /jobs/7/result"), [json!({ "printed": false, "error": "out_of_paper" })]);
    assert!(bench.aiku.calls("POST /jobs/8/result").is_empty());
    assert_eq!(bench.hand(8), Some(Hand::Unsure));
}

#[test]
fn a_result_aiku_keeps_refusing_does_not_hold_up_the_rest() {
    let bench = connected_bench();
    bench.aiku.give(7);
    bench.engine.keep_in_touch_once();
    bench.engine.print_next();
    for _ in 0..5 {
        bench.aiku.next("POST /jobs/7/result", 500, json!({}));
        bench.engine.keep_in_touch_once();
    }
    bench.aiku.give(8);
    bench.engine.keep_in_touch_once();
    assert!(bench.engine.print_next());
    assert_eq!(bench.printed(), 2);
}

#[test]
fn a_cancelled_print_does_not_come_out() {
    let bench = connected_bench();
    bench.aiku.give(7);
    bench.engine.keep_in_touch_once();
    bench.engine.cancel(7);
    assert!(!bench.engine.print_next());
    bench.engine.keep_in_touch_once();
    assert_eq!(bench.aiku.calls("POST /jobs/7/cancel").len(), 1);
    assert_eq!(bench.printed(), 0);
}

#[test]
fn a_print_can_be_printed_again_from_this_computer_without_telling_aiku() {
    let bench = connected_bench();
    bench.aiku.give(7);
    bench.engine.keep_in_touch_once();
    bench.engine.print_next();
    bench.engine.keep_in_touch_once();
    assert!(bench.engine.print_again(7));
    assert!(bench.engine.print_next());
    bench.engine.keep_in_touch_once();
    assert_eq!(bench.printed(), 2);
    assert_eq!(bench.aiku.calls("POST /jobs/7/result").len(), 1);
    assert_eq!(bench.hand(-1), Some(Hand::Sent));
    assert!(!bench.engine.print_again(99));
}

#[test]
fn a_paused_computer_takes_nothing_until_it_goes_on() {
    let bench = connected_bench();
    bench.engine.pause(15);
    bench.engine.keep_in_touch_once();
    assert!(bench.aiku.calls("POST /jobs/claim").is_empty());
    bench.engine.resume();
    bench.engine.keep_in_touch_once();
    assert_eq!(bench.aiku.calls("POST /jobs/claim").len(), 1);
}

#[test]
fn a_token_aiku_no_longer_knows_is_forgotten() {
    let aiku = FakeAiku::default();
    let vault = Arc::new(MemoryVault::default());
    struct Kept(Arc<MemoryVault>);
    impl Vault for Kept {
        fn token(&self) -> Option<String> {
            self.0.token()
        }
        fn keep(&self, token: &str) -> bool {
            self.0.keep(token)
        }
        fn forget(&self) {
            self.0.forget();
        }
    }
    vault.keep("old");
    let engine = Engine::new(&aiku.start(), "TABLE01".into(), Box::new(Kept(vault.clone())), Box::new(FakePrinting::default()), |_| {});
    assert!(engine.snapshot().is_some());
    aiku.next("POST /jobs/claim", 401, json!({}));
    engine.keep_in_touch_once();
    assert!(engine.snapshot().is_none());
    assert_eq!(vault.token(), None);
}
