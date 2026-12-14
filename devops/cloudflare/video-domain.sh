#!/bin/bash
#
# Protect the video domain (the public domain of the video bucket, v.awreels.com) from bots, or take that off again.
#
# Writes the rules in video-domain-rules.json (with __HOST__ replaced) into the zone's http_request_transform,
# http_request_firewall_custom and http_ratelimit phases:
#   - the query string is dropped, so ?anything cannot skip the edge copy and read the bucket on every request
#   - the crawlers blocked on the storefront zones (INI-193) are blocked here too
#   - one address may ask for at most 150 video file requests in 10 seconds (posters are not counted)
# Video bandwidth from the bucket is free; a read that misses the edge is the only cost (HELP-5255).
#
# The zone is in the separate video Cloudflare account, so the token must be one of that account's.
# Those PUTs replace every rule in the phase, so the script stops if the zone already has rules there that are not ours.
#
# Usage: CLOUDFLARE_API_TOKEN=... video-domain.sh <zone_id> <host> [--off]
#   host  the video domain, e.g. v.awreels.com
#   --off empties the three phases (rollback)

set -euo pipefail

ZONE=${1:?zone id}
HOST=${2:?host, e.g. v.awreels.com}
MODE=${3:-on}
TOKEN=${CLOUDFLARE_API_TOKEN:?set CLOUDFLARE_API_TOKEN}
API="https://api.cloudflare.com/client/v4/zones/$ZONE/rulesets/phases"
RULES="$(dirname "$0")/video-domain-rules.json"
PHASES="http_request_transform http_request_firewall_custom http_ratelimit"

cf() {
    curl -sS -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' "$@"
}

for PHASE in $PHASES; do
    CURRENT=$(cf "$API/$PHASE/entrypoint")
    if ! echo "$CURRENT" | jq -e '.success or (.errors | any(.code == 10003))' > /dev/null; then
        echo "$PHASE: cannot read the zone's rules, stopping: $(echo "$CURRENT" | jq -c '.errors')" >&2
        exit 1
    fi
    FOREIGN=$(echo "$CURRENT" | jq -r '[.result.rules // [] | .[] | select(.description | startswith("aiku video:") | not) | .description] | join("; ")')
    if [ -n "$FOREIGN" ]; then
        echo "$PHASE on $ZONE has rules that are not ours, not touching it: $FOREIGN" >&2
        exit 1
    fi
done

for PHASE in $PHASES; do
    if [ "$MODE" = "--off" ]; then
        BODY='{"rules":[]}'
    else
        BODY=$(jq -c --arg host "$HOST" --arg phase "$PHASE" '.[$phase] | walk(if type == "string" then gsub("__HOST__"; $host) else . end)' "$RULES")
    fi
    cf -X PUT "$API/$PHASE/entrypoint" -d "$BODY" | jq -r --arg phase "$PHASE" 'if .success then "\($phase): \(.result.rules | length) rule(s)" else "\($phase) FAILED: \(.errors)" end'
done
