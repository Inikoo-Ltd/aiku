#!/bin/bash
#
# Disk usage alert. Raises it in aiku's Verba Alerts feed when a local filesystem crosses the
# threshold, and resolves it when it recovers (INI-665). A critical alert also goes to Pushover
# (INI-624), as an emergency that repeats until someone acknowledges it: Pushover runs outside
# our servers, so it still rings when aiku is down. Discord, where these went first, is closed
# (INI-626).
#
# Exists because on 27 Aug 2026 helio's root disk reached 99% with nobody paged:
# Redis could not write its snapshot, refused every write, and the whole site
# returned 500 until a snapshot squeaked through. The disk had been filling for
# weeks. Nothing watched it.
#
# Deliberately standalone — no PHP, no Redis, no Horizon, no Laravel scheduler.
# This has to work in exactly the situation where those are broken. It reads its keys from
# /etc/aiku-alerts.env (PUSHOVER_APP_TOKEN, PUSHOVER_USER_KEY, SERVER_ALERTS_TOKEN and
# SERVER_ALERTS_URL), and from the app's .env the aiku token and APP_DOMAIN when that file
# has none.
#
# Install: see devops/cron/disk-alert.
#
# Usage: disk-alert.sh [--dry-run] [--self-test] [--test] [--smartd]
#   --smartd   send the disk health warning smartd passes in (devops/smartd/50aiku-disk-alert)

set -uo pipefail

THRESHOLD=${DISK_ALERT_THRESHOLD:-85}
REALERT_HOURS=${DISK_ALERT_REALERT_HOURS:-6}
REALERT_POINTS=${DISK_ALERT_REALERT_POINTS:-3}
CRITICAL=${DISK_ALERT_CRITICAL:-95}
# Free-space mode, for a big disk kept deliberately full (helio's NightOwl retention):
# setting DISK_ALERT_MIN_FREE_GB replaces the percentages with GB free, and the
# recovery only fires above DISK_ALERT_CLEAR_FREE_GB so pruning cannot make it flap.
MIN_FREE_GB=${DISK_ALERT_MIN_FREE_GB:-}
CRITICAL_FREE_GB=${DISK_ALERT_CRITICAL_FREE_GB:-40}
CLEAR_FREE_GB=${DISK_ALERT_CLEAR_FREE_GB:-150}
REALERT_GB=${DISK_ALERT_REALERT_GB:-25}
STATE_DIR=${DISK_ALERT_STATE_DIR:-/var/tmp/aiku-disk-alert}
ENV_FILE=${DISK_ALERT_ENV_FILE:-/home/aiku/aiku/current/.env}
SMARTD_IGNORE=${DISK_ALERT_SMARTD_IGNORE:-/etc/aiku-smartd-ignore}
PUSHOVER_ENV_FILE=${DISK_ALERT_PUSHOVER_ENV_FILE:-/etc/aiku-alerts.env}
PUSHOVER_API=${DISK_ALERT_PUSHOVER_API:-https://api.pushover.net/1/messages.json}

DRY_RUN=0
MODE=run
for arg in "$@"; do
    case $arg in
        --dry-run)   DRY_RUN=1 ;;
        --test)      MODE=test ;;
        --self-test) MODE=self-test ;;
        --smartd)    MODE=smartd ;;
    esac
done

raw_df() {
    if [ -n "${DISK_ALERT_DF_OVERRIDE:-}" ]; then
        printf '%s\n' "$DISK_ALERT_DF_OVERRIDE"
        return
    fi
    # Local filesystems only: a full NFS share or backup mount is somebody else's
    # problem and would drown the real signal.
    df -P -x tmpfs -x devtmpfs -x squashfs -x efivarfs -x nfs -x nfs4 -x cifs -x overlay -x fuse.sshfs 2>/dev/null
}

usage_report() {
    raw_df | awk 'NR > 1 && $5 ~ /%$/ { gsub(/%/, "", $5); print $6, $5, $4 }'
}

# Reads a variable out of the app's .env without sourcing it (that file holds plenty
# this script has no business evaluating).
env_value() {
    local file=${2:-$ENV_FILE}
    [ -r "$file" ] || return
    sed -n "s/^$1=//p" "$file" | head -1 | tr -d '\042\047\r'
}

plain_text() {
    printf '%s' "$1" | sed -e 's/\*\*//g' -e 's/`//g'
}

# The keys go in on stdin as a curl config: on the command line any user on the box could
# read them with ps.
push_alert() {
    local text=$1 priority=$2 token user title message retry expire code
    token=$(env_value PUSHOVER_APP_TOKEN "$PUSHOVER_ENV_FILE")
    user=$(env_value PUSHOVER_USER_KEY "$PUSHOVER_ENV_FILE")
    [ -n "$token" ] && [ -n "$user" ] || return 0

    title=$(plain_text "$text" | head -1)
    message=$(plain_text "$text" | tail -n +2)
    message=${message:-$title}
    set -- --form-string "title=${title:0:250}" --form-string "message=${message:0:1024}" --form-string "priority=$priority"
    if [ "$priority" = 2 ]; then
        retry=$(env_value PUSHOVER_RETRY "$PUSHOVER_ENV_FILE")
        expire=$(env_value PUSHOVER_EXPIRE "$PUSHOVER_ENV_FILE")
        set -- "$@" --form-string "retry=${retry:-60}" --form-string "expire=${expire:-3600}"
    fi

    code=$(printf 'form-string = "token=%s"\nform-string = "user=%s"\n' "$token" "$user" |
        curl -sS -m 15 -o /dev/null -w '%{http_code}' -K - "$@" "$PUSHOVER_API" 2>&1)
    case $code in
        2*) return 0 ;;
        *) fallback "$text" "Pushover returned HTTP $code"; return 1 ;;
    esac
}

# A raw newline inside a JSON string is invalid and the whole alert would be
# rejected, so multi-line messages need theirs escaped alongside quotes and
# backslashes. awk rather than sed: BSD sed rejects the multi-line join syntax, and
# this runs on Linux but is developed and tested on a Mac.
json_string() {
    printf '%s' "$1" | awk '
        BEGIN { ORS = ""; print "\"" }
        { gsub(/\\/, "\\\\"); gsub(/"/, "\\\""); if (NR > 1) print "\\n"; print $0 }
        END { print "\"" }
    '
}

# Last resort so an alert is never lost: syslog, plus stderr so cron mails root.
fallback() {
    logger -t aiku-disk-alert "$1 ($2)"
    printf 'aiku-disk-alert: %s (%s)\n' "$1" "$2" >&2
}

# priority is Pushover's: 2 for an emergency, 0 for a test, empty to keep it off the phones.
notify() {
    local text=$1 priority=$2 key=$3 state=${4:-firing} status=0

    if [ "$DRY_RUN" = 1 ]; then
        printf 'WOULD SEND: %s\n' "$text"
        aiku_alert "$key" "$state" "$text"
        return 0
    fi

    if [ -n "$priority" ]; then
        push_alert "$text" "$priority" || status=1
    fi
    aiku_alert "$key" "$state" "$text" || status=1
    return $status
}

# A test is raised in aiku and resolved at once, so it shows it got through without leaving an
# open alert behind.
notify_test() {
    local text=$1 key=$2 status=0
    notify "$text" 0 "$key" || status=1
    notify "$text" '' "$key" resolved || status=1
    return $status
}

human_kb() {
    awk -v kb="$1" 'BEGIN {
        split("K M G T", unit, " ")
        i = 1
        while (kb >= 1024 && i < 4) { kb /= 1024; i++ }
        printf "%.0f%s", kb, unit[i]
    }'
}

# Decides what to do about one filesystem, given its previous state.
# Echoes: alert | realert | recovered | quiet
decide() {
    local pct=$1 prev_pct=$2 prev_ts=$3 now=$4

    if [ "$pct" -lt "$THRESHOLD" ]; then
        [ -n "$prev_pct" ] && { echo recovered; return; }
        echo quiet
        return
    fi

    [ -z "$prev_pct" ] && { echo alert; return; }
    [ "$pct" -ge $((prev_pct + REALERT_POINTS)) ] && { echo realert; return; }
    [ "$((now - prev_ts))" -ge $((REALERT_HOURS * 3600)) ] && { echo realert; return; }

    echo quiet
}

# Same verdicts as decide, from KB free instead of percent used.
decide_free() {
    local avail=$1 prev_avail=$2 prev_ts=$3 now=$4
    local gb=1048576

    if [ "$avail" -ge $((MIN_FREE_GB * gb)) ]; then
        if [ -n "$prev_avail" ]; then
            [ "$avail" -ge $((CLEAR_FREE_GB * gb)) ] && { echo recovered; return; }
            echo quiet
            return
        fi
        echo quiet
        return
    fi

    [ -z "$prev_avail" ] && { echo alert; return; }
    [ "$avail" -le $((prev_avail - REALERT_GB * gb)) ] && { echo realert; return; }
    [ "$((now - prev_ts))" -ge $((REALERT_HOURS * 3600)) ] && { echo realert; return; }

    echo quiet
}

# Raises the alert in aiku's Verba Alerts feed (INI-665), keyed so a repeat adds to the open
# alert and the recovery resolves it. Warnings reach only aiku, so a missing token is reported
# like any other failure. helio's app .env is staging's: there SERVER_ALERTS_TOKEN and
# SERVER_ALERTS_URL go in /etc/aiku-alerts.env.
aiku_alert() {
    local key=$1 state=$2 text=$3 url token domain title body payload code
    [ "$DRY_RUN" = 1 ] && { printf 'WOULD RAISE IN AIKU (%s, %s)\n' "$key" "$state"; return 0; }

    token=${DISK_ALERT_AIKU_TOKEN-$(env_value SERVER_ALERTS_TOKEN "$PUSHOVER_ENV_FILE")}
    token=${token:-$(env_value SERVER_ALERTS_TOKEN)}
    url=${DISK_ALERT_AIKU_URL-$(env_value SERVER_ALERTS_URL "$PUSHOVER_ENV_FILE")}
    if [ -z "$url" ]; then
        domain=$(env_value APP_DOMAIN)
        url=${domain:+https://$domain/webhooks/server-alerts}
    fi
    if [ -z "$token" ] || [ -z "$url" ]; then
        fallback "$text" "no SERVER_ALERTS_TOKEN or aiku address in $PUSHOVER_ENV_FILE or $ENV_FILE"
        return 1
    fi

    title=$(printf '%s' "$text" | head -1)
    title=${title:0:250}
    body=$(printf '%s' "$text" | tail -n +2)
    body=${body:0:4000}
    payload=$(printf '{"key": %s, "state": %s, "title": %s, "body": %s}' \
        "$(json_string "$key")" "$(json_string "$state")" "$(json_string "$title")" "$(json_string "$body")")
    # The token goes in on stdin: on the command line any user on the box could read it with ps.
    code=$(printf 'Authorization: Bearer %s\n' "$token" | curl -sS -m 15 -o /dev/null -w '%{http_code}' -X POST \
        -H 'Content-type: application/json' -H 'Accept: application/json' -H @- \
        --data "$payload" "$url" 2>&1)
    case $code in
        2*) return 0 ;;
        *) fallback "$title" "aiku returned HTTP $code"; return 1 ;;
    esac
}

run_checks() {
    local host now mount pct avail state_file prev_pct prev_ts verdict level is_critical avail_checked message
    host=$(hostname -s 2>/dev/null || hostname)
    now=$(date +%s)
    mkdir -p "$STATE_DIR" 2>/dev/null

    while read -r mount pct avail; do
        [ -z "${mount:-}" ] && continue
        state_file="$STATE_DIR/$(printf '%s' "$mount" | tr '/' '_')"

        prev_pct=''
        prev_ts=0
        if [ -r "$state_file" ]; then
            read -r prev_pct prev_ts < "$state_file"
        fi

        if [ -n "$MIN_FREE_GB" ]; then
            # A small mount like /boot always has little free in GB; it only counts once
            # it is also past the percentage threshold.
            [ "$pct" -lt "$THRESHOLD" ] && avail_checked=$((CLEAR_FREE_GB * 1048576)) || avail_checked=$avail
            verdict=$(decide_free "$avail_checked" "$prev_pct" "$prev_ts" "$now")
            level=$avail
            [ "$avail_checked" -lt $((CRITICAL_FREE_GB * 1048576)) ] && is_critical=1 || is_critical=0
        else
            verdict=$(decide "$pct" "$prev_pct" "$prev_ts" "$now")
            level=$pct
            [ "$pct" -ge "$CRITICAL" ] && is_critical=1 || is_critical=0
        fi

        case $verdict in
            alert|realert)
                if [ "$is_critical" = 1 ]; then
                    message="🚨 **Disk critical — ${host}** 🚨"$'\n'"**Mount:** ${mount}"$'\n'"**Used:** ${pct}%"$'\n'"**Free:** $(human_kb "$avail")"$'\n'"A full disk stops Redis writes and takes the site down. Free space now."
                    notify "$message" 2 "disk:${host}:${mount}"
                else
                    message="⚠️ **Disk filling — ${host}**"$'\n'"**Mount:** ${mount}"$'\n'"**Used:** ${pct}%"$'\n'"**Free:** $(human_kb "$avail")"
                    notify "$message" '' "disk:${host}:${mount}"
                fi
                printf '%s %s\n' "$level" "$now" > "$state_file"
                ;;
            recovered)
                message="✅ **Disk recovered — ${host}**"$'\n'"**Mount:** ${mount}"$'\n'"**Used:** ${pct}%"$'\n'"**Free:** $(human_kb "$avail")"
                notify "$message" '' "disk:${host}:${mount}" resolved
                rm -f "$state_file"
                ;;
        esac
    done < <(usage_report)
}

# Proves both channels end to end without pretending anything is wrong. An earlier
# version forced the threshold to 0 so every filesystem "alerted", which produced
# messages identical to real ones for healthy mounts — unreadable as a test, and
# alarming to anyone else in the channel.
send_test() {
    local host summary mount pct avail
    host=$(hostname -s 2>/dev/null || hostname)
    summary="🧪 **Disk alert test — ${host}**"

    while read -r mount pct avail; do
        [ -z "${mount:-}" ] && continue
        summary="$summary"$'\n'"\`${mount}\` ${pct}% used, $(human_kb "$avail") free"
    done < <(usage_report)

    if [ -n "$MIN_FREE_GB" ]; then
        summary="$summary"$'\n'"Warns under ${MIN_FREE_GB}G free, 🚨 rings Pushover under ${CRITICAL_FREE_GB}G, clears over ${CLEAR_FREE_GB}G. This is a test — nothing is wrong."
    else
        summary="$summary"$'\n'"Warns at ${THRESHOLD}%, 🚨 rings Pushover at ${CRITICAL}%. This is a test — nothing is wrong."
    fi
    notify_test "$summary" "disk-test:${host}"
}

# Called by smartd (devops/smartd/50aiku-disk-alert) with the warning in SMARTD_* variables.
# A worn disk already known and accepted keeps raising the same warning; its line in
# $SMARTD_IGNORE (one extended regex per line) silences exactly that text, so any other
# warning from the same disk still gets through.
smartd_alert() {
    local host message=${SMARTD_MESSAGE:-no message from smartd} device=${SMARTD_DEVICESTRING:-${SMARTD_DEVICE:-unknown}}
    host=$(hostname -s 2>/dev/null || hostname)

    if [ -r "$SMARTD_IGNORE" ] && printf '%s\n' "$message" | grep -q -E -f "$SMARTD_IGNORE"; then
        [ "$DRY_RUN" = 1 ] || logger -t aiku-disk-alert "smartd warning ignored by ${SMARTD_IGNORE}: ${device}: ${message}"
        return 0
    fi

    if [ "${SMARTD_FAILTYPE:-}" = EmailTest ]; then
        notify_test "🧪 **Disk health alert test — ${host}**"$'\n'"**Device:** ${device}"$'\n'"smartd reaches the alert channels. This is a test — nothing is wrong." "smartd-test:${host}:${device}"
        return
    fi

    notify "🚨 **Disk health — ${host}** 🚨"$'\n'"**Device:** ${device}"$'\n'"**Warning:** ${message}"$'\n'"Detail: \`smartctl -a ${SMARTD_DEVICE:-<device>}\`. A disk that fails takes its RAID half with it; plan the replacement." 2 "smartd:${host}:${device}"
}

self_test() {
    local failures=0
    check() {
        local got=$1 want=$2 what=$3
        if [ "$got" = "$want" ]; then
            printf '  ok    %s\n' "$what"
        else
            printf '  FAIL  %s (got %s, want %s)\n' "$what" "$got" "$want"
            failures=$((failures + 1))
        fi
    }

    THRESHOLD=85 REALERT_HOURS=6 REALERT_POINTS=3

    check "$(decide 42 '' 0 1000000)"           quiet     'quiet below threshold'
    check "$(decide 85 '' 0 1000000)"           alert     'alerts exactly at threshold'
    check "$(decide 91 '' 0 1000000)"           alert     'alerts above threshold'
    check "$(decide 91 91 1000000 1000060)"     quiet     'no repeat a minute later'
    check "$(decide 94 91 1000000 1000060)"     realert   're-alerts when 3 points worse'
    check "$(decide 93 91 1000000 1000060)"     quiet     'does not re-alert on 2 points'
    check "$(decide 91 91 1000000 1021700)"     realert   're-alerts after 6 hours'
    check "$(decide 70 91 1000000 1000060)"     recovered 'recovery when back under'
    check "$(decide 70 '' 0 1000000)"           quiet     'no recovery without a prior alert'

    local g=1048576
    MIN_FREE_GB=100 CRITICAL_FREE_GB=40 CLEAR_FREE_GB=150 REALERT_GB=25
    check "$(decide_free $((264 * g)) '' 0 1000000)"                quiet     'free mode: quiet with 264G free'
    check "$(decide_free $((90 * g)) '' 0 1000000)"                 alert     'free mode: alerts under 100G'
    check "$(decide_free $((85 * g)) $((90 * g)) 1000000 1000060)"  quiet     'free mode: no repeat on 5G'
    check "$(decide_free $((60 * g)) $((90 * g)) 1000000 1000060)"  realert   'free mode: re-alerts 25G worse'
    check "$(decide_free $((120 * g)) $((90 * g)) 1000000 1000060)" quiet     'free mode: no recovery between 100G and 150G'
    check "$(decide_free $((160 * g)) $((90 * g)) 1000000 1000060)" recovered 'free mode: recovers over 150G'
    MIN_FREE_GB=''

    # A mangled payload is rejected by aiku and the alert is lost, so the escaping
    # of everything the real messages contain is checked here.
    check "$(json_string 'plain')"              '"plain"'          'json quotes a plain string'
    check "$(json_string 'a "quoted" word')"    '"a \"quoted\" word"' 'json escapes double quotes'
    check "$(json_string 'back\slash')"         '"back\\slash"'    'json escapes backslashes'
    check "$(json_string "one"$'\n'"two")"      '"one\ntwo"'       'json escapes newlines (messages are multi-line)'

    local envfile
    envfile=$(mktemp)
    printf 'OTHER=x\nAPP_DOMAIN="app.aiku.example"\nAPP_ENV=production\n' > "$envfile"
    check "$(ENV_FILE=$envfile env_value APP_DOMAIN)"          'app.aiku.example' 'reads a quoted env value'
    check "$(ENV_FILE=$envfile env_value APP_ENV)"             'production'  'reads an unquoted env value'
    check "$(ENV_FILE=$envfile env_value NOT_THERE)"           ''            'missing env var is empty'
    check "$(ENV_FILE=/nonexistent env_value APP_DOMAIN)"      ''            'unreadable env file is empty'
    rm -f "$envfile"

    # end to end through the df parser, with no webhook and no state
    local out
    out=$(DISK_ALERT_STATE_DIR=$(mktemp -d) \
          DISK_ALERT_DF_OVERRIDE=$'Filesystem 1024-blocks Used Available Capacity Mounted\n/dev/md2 950000000 940000000 9231000 99% /\n/dev/md1 1000000 200000 800000 22% /boot' \
          DRY_RUN=1 bash "$0" --dry-run)
    case $out in
        *'**Used:** 99%'*) printf '  ok    end to end alerts on the full filesystem\n' ;;
        *) printf '  FAIL  end to end (got: %s)\n' "$out"; failures=$((failures + 1)) ;;
    esac
    case $out in
        *'/boot'*) printf '  FAIL  end to end alerted on a healthy filesystem\n'; failures=$((failures + 1)) ;;
        *) printf '  ok    end to end stays quiet on the healthy filesystem\n' ;;
    esac

    local ignore
    ignore=$(mktemp)
    printf 'Critical Warning \\(0x04\\)\n' > "$ignore"
    check "$(DRY_RUN=1 SMARTD_IGNORE=$ignore SMARTD_DEVICESTRING=/dev/nvme0 SMARTD_MESSAGE='Device: /dev/nvme0, Critical Warning (0x04): Reliability' smartd_alert)" \
        '' 'a smartd warning listed in the ignore file stays quiet'
    case $(DRY_RUN=1 SMARTD_IGNORE=$ignore SMARTD_DEVICESTRING=/dev/nvme0 SMARTD_MESSAGE='Device: /dev/nvme0, Critical Warning (0x05): LowSpare, Reliability' smartd_alert) in
        *'**Warning:** Device: /dev/nvme0, Critical Warning (0x05)'*) printf '  ok    a new warning from the same disk still alerts\n' ;;
        *) printf '  FAIL  a new warning from the same disk still alerts\n'; failures=$((failures + 1)) ;;
    esac
    case $(DRY_RUN=1 SMARTD_IGNORE=/nonexistent SMARTD_FAILTYPE=EmailTest SMARTD_DEVICESTRING=/dev/nvme1 smartd_alert) in
        *'Disk health alert test'*) printf '  ok    the smartd test message is a test, not an alarm\n' ;;
        *) printf '  FAIL  the smartd test message is a test, not an alarm\n'; failures=$((failures + 1)) ;;
    esac
    rm -f "$ignore"

    local aikusent
    aikusent=$(mktemp)
    curl() { { printf '%s\n' "$@"; cat; } > "$aikusent"; printf 200; }
    logger() { :; }
    check "$(DISK_ALERT_AIKU_TOKEN='' PUSHOVER_ENV_FILE=/nonexistent ENV_FILE=/nonexistent aiku_alert 'disk:box:/' firing 'x' 2>&1)" \
        'aiku-disk-alert: x (no SERVER_ALERTS_TOKEN or aiku address in /nonexistent or /nonexistent)' 'without a token the alert goes to the fallback'
    unset -f logger
    check "$(cat "$aikusent")" '' 'no aiku call without a token'
    local alertsenv
    alertsenv=$(mktemp)
    printf 'SERVER_ALERTS_TOKEN=fromfile\nSERVER_ALERTS_URL=https://prod.example/webhooks/server-alerts\n' > "$alertsenv"
    unset DISK_ALERT_AIKU_TOKEN DISK_ALERT_AIKU_URL
    PUSHOVER_ENV_FILE=$alertsenv ENV_FILE=/nonexistent aiku_alert 'disk:box:/' firing 'x'
    check "$(grep -c -x -e 'Authorization: Bearer fromfile' -e 'https://prod.example/webhooks/server-alerts' "$aikusent")" 2 'the token and address in /etc/aiku-alerts.env come first'
    rm -f "$alertsenv"
    DISK_ALERT_AIKU_TOKEN=tok DISK_ALERT_AIKU_URL=https://aiku.example/webhooks/server-alerts aiku_alert 'disk:box:/' resolved "✅ **Disk recovered — box**"$'\n'"**Used:** 70%"
    check "$(grep -c -x -e 'Authorization: Bearer tok' -e 'https://aiku.example/webhooks/server-alerts' "$aikusent")" 2 'aiku gets the token and its webhook'
    check "$(grep -c 'Bearer' "$aikusent")" 1 'the token is sent once, on stdin, not as an argument'
    check "$(grep -c -x -e '@-' "$aikusent")" 1 'curl reads the token header from stdin'
    check "$(grep -o '"key": "disk:box:/", "state": "resolved"' "$aikusent")" '"key": "disk:box:/", "state": "resolved"' 'aiku gets the key and the state'
    check "$(grep -o '"body": "\*\*Used:\*\* 70%"' "$aikusent")" '"body": "**Used:** 70%"' 'the first line is the title, the rest the body'
    unset -f curl
    rm -f "$aikusent"

    local pushenv sent
    pushenv=$(mktemp)
    sent=$(mktemp)
    curl() { { printf '%s\n' "$@"; cat; } > "$sent"; printf 200; }
    PUSHOVER_ENV_FILE=/nonexistent push_alert 'x' 0
    check "$(cat "$sent")" '' 'no Pushover call without a token'
    printf 'PUSHOVER_APP_TOKEN=app\nPUSHOVER_USER_KEY="group"\n' > "$pushenv"
    PUSHOVER_ENV_FILE=$pushenv push_alert "🚨 **Disk critical — box** 🚨"$'\n'"**Used:** 99%"$'\n'"Free \`/\` now." 2
    check "$(grep -c -x -e 'form-string = "token=app"' -e 'form-string = "user=group"' "$sent")" 2 'Pushover gets the keys on stdin'
    check "$(grep -c -x -e 'token=app' -e 'user=group' "$sent")" 0 'the keys are not curl arguments'
    check "$(grep -c -x -e 'priority=2' -e 'retry=60' -e 'expire=3600' "$sent")" 3 'a critical alert is an emergency with retry and expire'
    check "$(grep -x 'title=.*' "$sent")" 'title=🚨 Disk critical — box 🚨' 'the first line is the title, without markdown'
    check "$(sed -n '/^message=/,/^--form-string$/p' "$sent" | head -2 | tr '\n' '|')" 'message=Used: 99%|Free / now.|' 'the rest is the message'
    PUSHOVER_ENV_FILE=$pushenv push_alert '✅ **Disk recovered — box**' 0
    check "$(grep -c -x -e 'priority=0' -e 'message=✅ Disk recovered — box' "$sent")" 2 'a one-line alert repeats its title as the message'
    check "$(grep -c '^retry=' "$sent")" 0 'only emergencies carry retry'
    unset -f curl
    rm -f "$pushenv" "$sent"

    local routed
    push_alert() { printf 'pushover %s|' "$2"; }
    aiku_alert() { printf 'aiku %s %s|' "$1" "$2"; }
    check "$(notify 'x' 2 'disk:box:/')"                 'pushover 2|aiku disk:box:/ firing|' 'a critical alert rings Pushover and is raised in aiku'
    check "$(notify 'x' '' 'disk:box:/')"                'aiku disk:box:/ firing|'            'a warning stays off the phones and is raised in aiku'
    check "$(notify 'x' '' 'disk:box:/' resolved)"       'aiku disk:box:/ resolved|'          'a recovery resolves the aiku alert'
    check "$(notify_test 'x' 'disk-test:box')"           'pushover 0|aiku disk-test:box firing|aiku disk-test:box resolved|' 'a test reaches both and leaves no open alert'
    routed=$(SMARTD_IGNORE=/nonexistent SMARTD_DEVICESTRING=/dev/nvme1 SMARTD_MESSAGE='failing' smartd_alert)
    check "${routed/smartd:*:\/dev\/nvme1/smartd:host:/dev/nvme1}" 'pushover 2|aiku smartd:host:/dev/nvme1 firing|' 'a smartd warning rings Pushover and is raised in aiku'
    unset -f push_alert aiku_alert

    [ "$failures" = 0 ] && { printf 'all checks passed\n'; return 0; }
    printf '%s check(s) failed\n' "$failures"
    return 1
}

case $MODE in
    self-test) self_test ;;
    test)      send_test ;;
    smartd)    smartd_alert ;;
    *)         run_checks ;;
esac
