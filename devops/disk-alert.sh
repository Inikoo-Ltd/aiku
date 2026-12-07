#!/bin/bash
#
# Disk usage alert. Posts to Discord when a local filesystem crosses the threshold,
# and once more when it recovers.
#
# Exists because on 27 Aug 2026 helio's root disk reached 99% with nobody paged:
# Redis could not write its snapshot, refused every write, and the whole site
# returned 500 until a snapshot squeaked through. The disk had been filling for
# weeks. Nothing watched it.
#
# Deliberately standalone — no PHP, no Redis, no Horizon, no Laravel scheduler.
# This has to work in exactly the situation where those are broken. The only thing
# it borrows from the app is the Discord webhook, read straight out of the .env
# file: the same one MonitorWebpageUptime posts site-down alerts to, so these land
# where people are already looking and there is no second secret to rotate.
#
# Install: see devops/cron/disk-alert.
#
# Usage: disk-alert.sh [--dry-run] [--self-test] [--test] [--smartd]
#   --smartd   post the disk health warning smartd passes in (devops/smartd/50aiku-disk-alert)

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
ALERT_ROLE=${DISK_ALERT_ROLE:-<@&1164019425154969600>}
STATE_DIR=${DISK_ALERT_STATE_DIR:-/var/tmp/aiku-disk-alert}
ENV_FILE=${DISK_ALERT_ENV_FILE:-/home/aiku/aiku/current/.env}
SMARTD_IGNORE=${DISK_ALERT_SMARTD_IGNORE:-/etc/aiku-smartd-ignore}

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
    [ -r "$ENV_FILE" ] || return
    sed -n "s/^$1=//p" "$ENV_FILE" | head -1 | tr -d '\042\047\r'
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

notify() {
    local text=$1 critical=${2:-0} url payload code

    if [ "$DRY_RUN" = 1 ]; then
        printf 'WOULD SEND: %s\n' "$text"
        return 0
    fi

    # Reuses the webhook the uptime monitor already posts to (MonitorWebpageUptime),
    # so these land in the channel people are already watching and there is no second
    # credential to rotate.
    url=${DISK_ALERT_WEBHOOK:-$(env_value DISCORD_WEBHOOK_URL)}

    if [ -z "$url" ]; then
        fallback "$text" 'no DISCORD_WEBHOOK_URL available'
        return 1
    fi

    # The role is pinged only when it is genuinely urgent. A disk at 85% is a chore;
    # at the critical mark it is minutes from taking Redis and the site down, which
    # is the same severity the uptime monitor pings for.
    if [ "$critical" = 1 ] && [ -n "$ALERT_ROLE" ]; then
        text="$text $ALERT_ROLE"
    fi

    payload=$(printf '{"content": %s}' "$(json_string "$text")")
    code=$(curl -sS -m 15 -o /dev/null -w '%{http_code}' -X POST \
        -H 'Content-type: application/json' --data "$payload" "$url" 2>&1)

    # Discord answers 204 on success. Anything else (bad webhook, deleted channel,
    # rate limit) must be surfaced — alerting that fails quietly is the bug this
    # whole script exists to prevent.
    case $code in
        2*) return 0 ;;
        *) fallback "$text" "Discord returned HTTP $code"; return 1 ;;
    esac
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

# Also raises the alert in aiku's Verba Alerts feed (INI-665), keyed per host and mount so
# a repeat adds to the open alert and the recovery resolves it. It needs aiku up, so it
# never replaces the channels above; a failure here only lands in the fallback log.
aiku_alert() {
    local key=$1 state=$2 text=$3 url token title body payload code
    [ "$DRY_RUN" = 1 ] && { printf 'WOULD RAISE IN AIKU (%s, %s)\n' "$key" "$state"; return 0; }

    token=${DISK_ALERT_AIKU_TOKEN:-$(env_value SERVER_ALERTS_TOKEN)}
    url=${DISK_ALERT_AIKU_URL:-https://$(env_value APP_DOMAIN)/webhooks/server-alerts}
    [ -n "$token" ] || return 0

    title=$(printf '%s' "$text" | head -1)
    body=$(printf '%s' "$text" | tail -n +2)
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
                    notify "$message" 1
                else
                    message="⚠️ **Disk filling — ${host}**"$'\n'"**Mount:** ${mount}"$'\n'"**Used:** ${pct}%"$'\n'"**Free:** $(human_kb "$avail")"
                    notify "$message"
                fi
                aiku_alert "disk:${host}:${mount}" firing "$message"
                printf '%s %s\n' "$level" "$now" > "$state_file"
                ;;
            recovered)
                message="✅ **Disk recovered — ${host}**"$'\n'"**Mount:** ${mount}"$'\n'"**Used:** ${pct}%"$'\n'"**Free:** $(human_kb "$avail")"
                notify "$message"
                aiku_alert "disk:${host}:${mount}" resolved "$message"
                rm -f "$state_file"
                ;;
        esac
    done < <(usage_report)
}

# Proves the webhook end to end without pretending anything is wrong. An earlier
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
        summary="$summary"$'\n'"Warns under ${MIN_FREE_GB}G free, 🚨 pings under ${CRITICAL_FREE_GB}G, clears over ${CLEAR_FREE_GB}G. This is a test — nothing is wrong."
    else
        summary="$summary"$'\n'"Warns at ${THRESHOLD}%, 🚨 pings at ${CRITICAL}%. This is a test — nothing is wrong."
    fi
    notify "$summary"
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
        notify "🧪 **Disk health alert test — ${host}**"$'\n'"**Device:** ${device}"$'\n'"smartd reaches Discord. This is a test — nothing is wrong."
        return
    fi

    notify "🚨 **Disk health — ${host}** 🚨"$'\n'"**Device:** ${device}"$'\n'"**Warning:** ${message}"$'\n'"Detail: \`smartctl -a ${SMARTD_DEVICE:-<device>}\`. A disk that fails takes its RAID half with it; plan the replacement." 1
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

    # A mangled payload is rejected by Discord and the alert is lost, so the escaping
    # of everything the real messages contain is checked here.
    check "$(json_string 'plain')"              '"plain"'          'json quotes a plain string'
    check "$(json_string 'a "quoted" word')"    '"a \"quoted\" word"' 'json escapes double quotes'
    check "$(json_string 'back\slash')"         '"back\\slash"'    'json escapes backslashes'
    check "$(json_string "one"$'\n'"two")"      '"one\ntwo"'       'json escapes newlines (messages are multi-line)'

    local envfile
    envfile=$(mktemp)
    printf 'OTHER=x\nDISCORD_WEBHOOK_URL="https://discord.com/api/webhooks/1/abc"\nAPP_ENV=production\n' > "$envfile"
    check "$(ENV_FILE=$envfile env_value DISCORD_WEBHOOK_URL)" 'https://discord.com/api/webhooks/1/abc' 'reads a quoted env value'
    check "$(ENV_FILE=$envfile env_value APP_ENV)"             'production'  'reads an unquoted env value'
    check "$(ENV_FILE=$envfile env_value NOT_THERE)"           ''            'missing env var is empty'
    check "$(ENV_FILE=/nonexistent env_value DISCORD_WEBHOOK_URL)" ''        'unreadable env file is empty'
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
    DISK_ALERT_AIKU_TOKEN='' ENV_FILE=/nonexistent aiku_alert 'disk:box:/' firing 'x'
    check "$(cat "$aikusent")" '' 'no aiku call without a token'
    DISK_ALERT_AIKU_TOKEN=tok DISK_ALERT_AIKU_URL=https://aiku.example/webhooks/server-alerts aiku_alert 'disk:box:/' resolved "✅ **Disk recovered — box**"$'\n'"**Used:** 70%"
    check "$(grep -c -x -e 'Authorization: Bearer tok' -e 'https://aiku.example/webhooks/server-alerts' "$aikusent")" 2 'aiku gets the token and its webhook'
    check "$(grep -c 'Bearer' "$aikusent")" 1 'the token is sent once, on stdin, not as an argument'
    check "$(grep -c -x -e '@-' "$aikusent")" 1 'curl reads the token header from stdin'
    check "$(grep -o '"key": "disk:box:/", "state": "resolved"' "$aikusent")" '"key": "disk:box:/", "state": "resolved"' 'aiku gets the key and the state'
    check "$(grep -o '"body": "\*\*Used:\*\* 70%"' "$aikusent")" '"body": "**Used:** 70%"' 'the first line is the title, the rest the body'
    unset -f curl
    rm -f "$aikusent"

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
