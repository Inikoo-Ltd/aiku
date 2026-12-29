use std::sync::Mutex;
use std::time::{Duration, Instant, SystemTime};

const LEAST_SLEEP: Duration = Duration::from_secs(5);
const LONGEST_AWAKE_GAP: Duration = Duration::from_secs(20);

#[derive(Clone, Copy)]
struct Look {
    wall: SystemTime,
    running: Instant,
}

struct SleepMeter {
    last: Option<Look>,
    slept: Duration,
}

static METER: Mutex<SleepMeter> = Mutex::new(SleepMeter { last: None, slept: Duration::ZERO });

impl SleepMeter {
    fn look(&mut self, now: Look, clock_runs_in_sleep: bool) -> Duration {
        if let Some(last) = self.last.replace(now) {
            let passed = now.wall.duration_since(last.wall).unwrap_or_default();
            let running = now.running.saturating_duration_since(last.running);
            let awake = if clock_runs_in_sleep { running.min(LONGEST_AWAKE_GAP) } else { running };
            let asleep = passed.saturating_sub(awake);
            if asleep >= LEAST_SLEEP {
                self.slept += asleep;
            }
        }
        self.slept
    }
}

pub fn look() -> Duration {
    let now = Look { wall: SystemTime::now(), running: Instant::now() };
    METER.lock().unwrap_or_else(|poisoned| poisoned.into_inner()).look(now, cfg!(windows))
}

#[tauri::command]
pub fn computer_slept_ms() -> u64 {
    look().as_millis() as u64
}

#[cfg(test)]
mod tests {
    use super::*;

    fn slept_after(wall_seconds: u64, running_seconds: u64, clock_runs_in_sleep: bool) -> u64 {
        let start = Look { wall: SystemTime::now(), running: Instant::now() };
        let mut meter = SleepMeter { last: None, slept: Duration::ZERO };
        meter.look(start, clock_runs_in_sleep);
        let later = Look { wall: start.wall + Duration::from_secs(wall_seconds), running: start.running + Duration::from_secs(running_seconds) };
        meter.look(later, clock_runs_in_sleep).as_secs()
    }

    #[test]
    fn a_slow_timer_on_an_awake_computer_is_not_sleep() {
        assert_eq!(slept_after(73, 73, false), 0);
        assert_eq!(slept_after(5, 5, true), 0);
        assert_eq!(slept_after(12, 12, true), 0);
    }

    #[test]
    fn a_computer_that_slept_is_noticed_whether_or_not_its_clock_stopped() {
        assert_eq!(slept_after(5840, 40, false), 5800);
        assert_eq!(slept_after(5840, 5840, true), 5820);
        assert_eq!(slept_after(30, 2, false), 28);
    }
}
