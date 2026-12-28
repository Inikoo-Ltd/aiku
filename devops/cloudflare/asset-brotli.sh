#!/bin/bash
#
# Let a zone that has Cache Reserve switched on still get our pre-compressed scripts and styles, or take that off again.
#
# The deploy writes a Brotli 11 .br beside every .js, .css, .svg and .json of the five apps and the two widgets
# (deploy/precompress-assets.mjs) and nginx sends it to whoever asks with Accept-Encoding: br. Cloudflare normally
# asks with "gzip, br" and hands our file on untouched. With Cache Reserve on, it asks for every file type it caches
# by default WITHOUT Accept-Encoding (documented under Cache Reserve, Limits), so nginx answers plain and Cloudflare
# compresses the file itself at a low level: about 20% more bytes per script. Pages and .json are not affected.
#
# The rule in asset-brotli-rules.json takes .js, .css and .svg under those folders out of Cache Reserve
# (cache_reserve.eligible false). "cache": true changes nothing for them, they are cached by default already.
# Everything else the zone caches (the media images above all) stays in Cache Reserve.
#
# A new folder with .br files (another app, another widget) must be added to the expression, or its files stay
# plain on that zone: tests/JavaScript/precompressAssets.test.ts fails until it is.
# A file the edge already holds plain stays plain until that copy expires; a new file name switches at once.
# Never "Purge Everything" for this: a purge also empties Cache Reserve for what it matches.
#
# Unlike edge-cache.sh this adds, updates or removes only its own rule and leaves the zone's other cache rules alone.
# Zones without Cache Reserve (the storefront zones) do not need it.
#
# Usage: CLOUDFLARE_API_TOKEN=... asset-brotli.sh <zone_id> [--off]

set -euo pipefail

ZONE=${1:?zone id}
MODE=${2:-on}
TOKEN=${CLOUDFLARE_API_TOKEN:?set CLOUDFLARE_API_TOKEN}
API="https://api.cloudflare.com/client/v4/zones/$ZONE/rulesets"
PHASE=http_request_cache_settings
RULE=$(jq -c --arg phase "$PHASE" '.[$phase].rules[0]' "$(dirname "$0")/asset-brotli-rules.json")
OURS='Assets and widgets: bypass Cache Reserve'

cf() {
    curl -sS -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' "$@"
}

report() {
    jq -r --arg did "$1" 'if .success then "\($did): \(.result.rules // [] | length) cache rule(s) on the zone" else "\($did) FAILED: \(.errors)" end'
}

ENTRYPOINT=$(cf "$API/phases/$PHASE/entrypoint")
RULESET=$(jq -r '.result.id // empty' <<<"$ENTRYPOINT")
EXISTING=$(jq -r --arg ours "$OURS" '[.result.rules // [] | .[] | select((.description // "") | startswith($ours)) | .id] | first // empty' <<<"$ENTRYPOINT")

if [ "$MODE" = "--off" ]; then
    if [ -z "$EXISTING" ]; then
        echo "the rule is not on $ZONE, nothing to remove"
    else
        cf -X DELETE "$API/$RULESET/rules/$EXISTING" | report removed
    fi
elif [ -z "$RULESET" ]; then
    cf -X PUT "$API/phases/$PHASE/entrypoint" -d "{\"rules\":[$RULE]}" | report added
elif [ -z "$EXISTING" ]; then
    cf -X POST "$API/$RULESET/rules" -d "$RULE" | report added
else
    cf -X PATCH "$API/$RULESET/rules/$EXISTING" -d "$RULE" | report updated
fi
