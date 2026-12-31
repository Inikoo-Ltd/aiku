#[cfg(not(windows))]
mod cups;
#[cfg(windows)]
mod windows;

#[cfg(not(windows))]
use cups as system;
#[cfg(windows)]
use windows as system;

use serde::Serialize;

#[derive(Clone, Debug, PartialEq, Serialize)]
pub struct Paper {
    pub name: String,
    pub width: Option<u32>,
    pub height: Option<u32>,
}

#[derive(Clone, Debug, PartialEq, Serialize)]
pub struct InstalledPrinter {
    pub name: String,
    pub is_default: bool,
    pub papers: Vec<Paper>,
}

#[derive(Clone, Debug, Default)]
pub struct PrintRequest {
    pub printer: String,
    pub title: String,
    pub pdf: Vec<u8>,
    pub paper: Option<String>,
    pub is_shrunk_to_fit: bool,
}

#[derive(Clone, Copy, Debug, Eq, PartialEq, Serialize)]
#[serde(rename_all = "snake_case")]
pub enum Problem {
    OutOfPaper,
    PrinterOff,
    PrinterGone,
    Unreadable,
    PrinterRefused,
}

impl Problem {
    pub fn code(self) -> &'static str {
        match self {
            Problem::OutOfPaper => "out_of_paper",
            Problem::PrinterOff => "printer_off",
            Problem::PrinterGone => "printer_gone",
            Problem::Unreadable => "unreadable",
            Problem::PrinterRefused => "printer_refused",
        }
    }
}

#[derive(Clone, Copy, Debug, Eq, PartialEq)]
pub enum Outcome {
    Printed,
    NotPrinted(Problem),
    Unsure,
}

pub trait Printing: Send + Sync {
    fn names(&self) -> Vec<String>;
    fn installed(&self) -> Vec<InstalledPrinter>;
    fn problem_of(&self, printer: &str) -> Option<Problem>;
    fn print(&self, request: &PrintRequest) -> Outcome;
}

pub struct ThisComputer;

impl Printing for ThisComputer {
    fn names(&self) -> Vec<String> {
        system::names()
    }

    fn installed(&self) -> Vec<InstalledPrinter> {
        system::installed()
    }

    fn problem_of(&self, printer: &str) -> Option<Problem> {
        system::problem_of(printer)
    }

    fn print(&self, request: &PrintRequest) -> Outcome {
        match system::problem_of(&request.printer) {
            Some(problem) => Outcome::NotPrinted(problem),
            None => system::print(request),
        }
    }
}

#[cfg(windows)]
pub use windows::print_to_file;
