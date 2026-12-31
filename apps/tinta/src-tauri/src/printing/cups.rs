use std::io::Write;
use std::process::{Command, Output, Stdio};

use super::{InstalledPrinter, Outcome, Paper, PrintRequest, Problem};

const TENTHS_PER_POINT: f64 = 254.0 / 72.0;
const TENTHS_PER_INCH: f64 = 254.0;

const KNOWN_PAPERS: [(&str, u32, u32); 7] =
    [("A3", 2970, 4200), ("A4", 2100, 2970), ("A5", 1480, 2100), ("A6", 1050, 1480), ("Letter", 2159, 2794), ("Legal", 2159, 3556), ("4x6", 1016, 1524)];

fn run(program: &str, arguments: &[&str]) -> Option<Output> {
    Command::new(program).args(arguments).env("LC_ALL", "C").stdin(Stdio::null()).output().ok()
}

fn answer_of(program: &str, arguments: &[&str]) -> String {
    run(program, arguments).filter(|output| output.status.success()).map(|output| String::from_utf8_lossy(&output.stdout).into_owned()).unwrap_or_default()
}

pub fn names() -> Vec<String> {
    answer_of("lpstat", &["-e"]).lines().map(str::trim).filter(|name| !name.is_empty()).map(str::to_string).collect()
}

pub fn installed() -> Vec<InstalledPrinter> {
    let answer = answer_of("lpstat", &["-d"]);
    let default = answer.split_once(':').map(|(_, name)| name.trim());
    names()
        .into_iter()
        .map(|name| InstalledPrinter { is_default: default == Some(name.as_str()), papers: papers_in(&answer_of("lpoptions", &["-p", &name, "-l"])), name })
        .collect()
}

fn papers_in(options: &str) -> Vec<Paper> {
    options
        .lines()
        .find(|line| line.starts_with("PageSize/") || line.starts_with("media/"))
        .and_then(|line| line.split_once(':'))
        .map(|(_, choices)| choices)
        .unwrap_or_default()
        .split_whitespace()
        .map(|choice| choice.trim_start_matches('*'))
        .filter(|choice| !choice.starts_with("Custom"))
        .map(|name| {
            let size = size_in(name);
            Paper { name: name.to_string(), width: size.map(|(width, _)| width), height: size.map(|(_, height)| height) }
        })
        .collect()
}

fn size_in(name: &str) -> Option<(u32, u32)> {
    if let Some((_, width, height)) = KNOWN_PAPERS.iter().find(|(known, _, _)| name == *known) {
        return Some((*width, *height));
    }
    if let Some((width, height)) = name.strip_prefix('w').and_then(|size| size.split_once('h')) {
        return tenths(width, height, TENTHS_PER_POINT);
    }
    let size = name.rsplit('_').next().unwrap_or(name);
    if let Some(size) = size.strip_suffix("mm") {
        return size.split_once('x').and_then(|(width, height)| tenths(width, height, 10.0));
    }
    let (width, height) = size.strip_suffix("in")?.split_once('x')?;
    tenths(width, height, TENTHS_PER_INCH)
}

fn tenths(width: &str, height: &str, factor: f64) -> Option<(u32, u32)> {
    let read = |text: &str| text.trim_end_matches("mm").parse::<f64>().ok().filter(|length| *length > 0.0).map(|length| (length * factor).round() as u32);
    Some((read(width)?, read(height)?))
}

pub fn problem_of(printer: &str) -> Option<Problem> {
    if !names().iter().any(|name| name == printer) {
        return Some(Problem::PrinterGone);
    }
    problem_in(&answer_of("lpstat", &["-l", "-p", printer]))
}

fn problem_in(status: &str) -> Option<Problem> {
    let alerts = status.lines().find_map(|line| line.trim().strip_prefix("Alerts:")).unwrap_or_default();
    if ["media-empty", "media-needed"].iter().any(|alert| alerts.contains(alert)) {
        return Some(Problem::OutOfPaper);
    }
    if alerts.contains("offline") || alerts.contains("shutdown") {
        return Some(Problem::PrinterOff);
    }
    let is_stopped = status.lines().next().is_some_and(|line| line.contains(" disabled "));
    let needs_a_hand = ["media-jam", "door-open", "cover-open"].iter().any(|alert| alerts.contains(alert));
    (is_stopped || needs_a_hand).then_some(Problem::PrinterRefused)
}

pub fn print(request: &PrintRequest) -> Outcome {
    if !request.pdf.starts_with(b"%PDF") {
        return Outcome::NotPrinted(Problem::Unreadable);
    }
    let file = tempfile::Builder::new().prefix("tinta-").suffix(".pdf").tempfile().and_then(|mut file| file.write_all(&request.pdf).map(|()| file));
    let Ok(file) = file else {
        return Outcome::NotPrinted(Problem::PrinterRefused);
    };
    let path = file.path().to_string_lossy().into_owned();
    let media = request.paper.as_ref().map(|paper| format!("media={paper}"));
    let mut arguments = vec!["-d", &request.printer, "-t", &request.title];
    if let Some(media) = &media {
        arguments.extend(["-o", media]);
    }
    if request.is_shrunk_to_fit {
        arguments.extend(["-o", "fit-to-page"]);
    }
    arguments.extend(["--", &path]);
    match run("lp", &arguments) {
        Some(output) if output.status.success() => Outcome::Printed,
        _ => Outcome::NotPrinted(Problem::PrinterRefused),
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn papers_come_with_their_size_in_tenths_of_a_millimetre() {
        let papers = papers_in("Resolution/Resolution: *203dpi\nPageSize/Media Size: *w288h432 A6 100x150mm oe_4x6-label_4x6in Custom.WIDTHxHEIGHT Odd\n");
        let sizes: Vec<_> = papers.iter().map(|paper| (paper.name.as_str(), paper.width, paper.height)).collect();
        assert_eq!(
            sizes,
            [
                ("w288h432", Some(1016), Some(1524)),
                ("A6", Some(1050), Some(1480)),
                ("100x150mm", Some(1000), Some(1500)),
                ("oe_4x6-label_4x6in", Some(1016), Some(1524)),
                ("Odd", None, None),
            ]
        );
    }

    #[test]
    fn the_alerts_of_a_printer_say_why_it_does_not_print() {
        assert_eq!(problem_in("printer Zebra is idle.  enabled since today\n\tAlerts: none\n"), None);
        assert_eq!(problem_in("printer Zebra is idle.  enabled since today\n\tAlerts: media-empty-error\n"), Some(Problem::OutOfPaper));
        assert_eq!(problem_in("printer Zebra is idle.  enabled since today\n\tAlerts: offline-report\n"), Some(Problem::PrinterOff));
        assert_eq!(problem_in("printer Zebra disabled since today -\n\tPaused\n"), Some(Problem::PrinterRefused));
    }
}
