vcl 4.1;

import std;
import querystring;
import directors;

# Base Varnish 8 configuration for Iris/Laravel
# - Separates cache by login state using X-Varnish-Logged-In (derived from iris_vua cookie)
# - Caches only GET/HEAD and bypasses admin/API and authenticated traffic
# - Long TTL for static assets
# - Safe PURGE (BAN) from localhost/private networks

acl cache_warmer {
    "127.0.0.1";
    "::1";
    # Add the real IP(s) that run cache_warmer.sh
    # "10.0.0.10";
}

probe replica_pool_probe {
    .request =
        "HEAD / HTTP/1.1"
        "Host: app.aiku.io"
        "Connection: close";
    .expected_response = 302;
    .interval = 2s;
    .timeout = 2s;
    .window = 5;
    .threshold = 3;
}

backend litio {
    # logged-out page builds: litio Octane replica pool (reads litio DB replica); litio_in stays on primary pool
    .host = "{{VARNISH_HOST_LITIO}}";
    .port = "{{VARNISH_PORT_LITIO_REPLICA}}";
    .probe = replica_pool_probe;
    .connect_timeout = 1s;
    .first_byte_timeout = 30s;
    .between_bytes_timeout = 30s;
}

backend litio_in {
    .host = "{{VARNISH_HOST_LITIO}}";
    .port = "{{VARNISH_PORT_LITIO}}";
    .connect_timeout = 1s;
    .first_byte_timeout = 30s;
    .between_bytes_timeout = 30s;
}

backend boro {
    .host = "{{VARNISH_HOST_BORO}}";
    .port = "8080";
    .connect_timeout = 1s;
    .first_byte_timeout = 30s;
    .between_bytes_timeout = 30s;

}

backend boro_in {
    .host = "{{VARNISH_HOST_BORO}}";
    .port = "8080";
    .connect_timeout = 1s;
    .first_byte_timeout = 30s;
    .between_bytes_timeout = 30s;

}

acl purge {
    "127.0.0.1";
    "::1";
    # RFC1918 private networks
    "10.0.0.0"/8;
}

sub vcl_init {
    # Create a new filter for tracking parameters
    new tracking_params_filter = querystring.filter();

    # Add specific query string parameters to strip

    # google adds
    tracking_params_filter.add_string("gad_source");
    tracking_params_filter.add_string("gad_campaignid");
    tracking_params_filter.add_string("gclid");
    tracking_params_filter.add_string("gbraid");
    tracking_params_filter.add_string("wbraid");

    #meta
    tracking_params_filter.add_string("fbclid");
    tracking_params_filter.add_glob("utm_*");

    #bing
    tracking_params_filter.add_string("msclkid");

    #debug. Do not remove testa: Cloudflare gives far scraper countries their own edge copy by adding
    # testa=far (devops/cloudflare/edge-cache-rules.json), and relies on it being stripped here.

    tracking_params_filter.add_string("testa");
    tracking_params_filter.add_string("testb");


    new logged_in_vdir = directors.random();
    logged_in_vdir.add_backend(litio_in,80);
    logged_in_vdir.add_backend(boro_in,20);

    # replica pool down -> litio primary pool (litio_in), not boro
    new logged_out_litio = directors.fallback();
    logged_out_litio.add_backend(litio);
    logged_out_litio.add_backend(litio_in);

    new logged_out_vdir = directors.random();
    logged_out_vdir.add_backend(logged_out_litio.backend(),80);
    logged_out_vdir.add_backend(boro,20);

}


sub normalize_accept_encoding {
    if (req.http.Accept-Encoding) {
        if (req.url ~ "\.(jpg|jpeg|png|gif|svg|webp|ico)(\?.*)?$") {
            # Images are usually already compressed
            unset req.http.Accept-Encoding;
        } else {
            # Only keep gzip, brotli
            if (req.http.Accept-Encoding ~ "br") {
                set req.http.Accept-Encoding = "br";
            } elseif (req.http.Accept-Encoding ~ "gzip") {
                set req.http.Accept-Encoding = "gzip";
            } else {
                unset req.http.Accept-Encoding;
            }
        }
    }
}

sub set_login_flag_from_cookie {

    if (req.http.Cookie ~ "(?i)(^|; )iris_vua") {
        set req.http.X-Logged-Status = "In";
    } else {
        set req.http.X-Logged-Status = "Out";
    }
}

sub vcl_recv {

    unset req.http.X-Stripped-Query;

    # HELP-5338 A/B tests: the Cloudflare edge adds aiku_ab=<test>-<arm> to a tested page's URL, so each
    # arm has its own edge copy. The arm leaves the URL here (query only, any spelling), so it never
    # reaches Inertia's page URL, and becomes X-Aiku-Ab further down only for logged-out people
    # (never bots), the only visitors the edge splits. A client cannot send X-Aiku-Ab itself.
    unset req.http.X-Aiku-Ab;
    unset req.http.X-Aiku-Ab-Asked;
    if (req.url ~ "\?(.*&)?aiku_ab=[0-9]{1,9}-[a-e](&|$)") {
        set req.http.X-Aiku-Ab-Asked = regsub(req.url, "^[^?]*\?(.*&)?aiku_ab=([0-9]{1,9}-[a-e])(&.*)?$", "\2");
    }
    if (req.url ~ "\?.*(?i)aiku(_|%5f)ab") {
        set req.url = regsuball(req.url, "(?i)([?&])aiku(_|%5f)ab[^&]*&?", "\1");
        set req.url = regsub(req.url, "[?&]+$", "");
    }

    # Allow BAN from trusted IPs
    if (req.method == "BAN") {
        if (client.ip !~ purge) {
            return (synth(405, "Not allowed"));
        }
        if(req.http.x-ban-webpage){
            ban("obj.http.x-aiku-webpage == "+req.http.x-ban-webpage);
            return(synth(200, "Ban webpage "+req.http.x-ban-webpage));
        }

        if(req.http.x-ban-host && req.http.x-ban-url){
            ban("obj.http.x-aiku-host == "+req.http.x-ban-host+" && obj.http.x-aiku-url == "+req.http.x-ban-url);
            return(synth(200, "Ban URL "+req.http.x-ban-host+req.http.x-ban-url));
        }

        if(req.http.x-ban-website){
            ban("obj.http.x-aiku-website == "+req.http.x-ban-website);
            return(synth(200, "Ban website "+req.http.x-ban-website));
        }

        if(req.http.x-ban-all){
            ban("obj.http.x-aiku-website ~ .");
            return(synth(200, "Ban all websites"));
        }

        return (synth(200, "Banned (aiku)"));
    }

    if (req.method == "PURGE") {
        # 3. Security: Check ACL and token
        if (!client.ip ~ purge) {
            return (synth(405, "Not Allowed"));
        }
        return (purge);
    }

    # Determine login header (used by app, backend selection, and cache key)
    # If the warm-up header is present, trust it and bypass cookie derivation
    if (req.http.X-Warm-Logged-Status) {
        if (client.ip ~ cache_warmer && req.http.X-Warm-Logged-Status ~ "^(In|Out)$") {
            set req.http.X-Logged-Status = req.http.X-Warm-Logged-Status;
        } else {
            unset req.http.X-Warm-Logged-Status;
            call set_login_flag_from_cookie;
        }
    } else {
        call set_login_flag_from_cookie;
    }

    # Bots run no JavaScript, so old JS in an old page can't break anything for them:
    # they get their own copy of logged-out pages, which the deploy flush in
    # restart_varnish.sh spares (x-aiku-bot-copy). Search engines and the cache warmer
    # stay with people, so a template change reaches Google at once. So does our own
    # Site Audit (AikuSiteAuditBot): it reports what Google gets, and from the people
    # copy the Cloudflare edge answers most of its pages without a render.
    unset req.http.X-Aiku-Bot;
    if (req.http.X-Logged-Status == "Out"
        && req.http.User-Agent ~ "(?i)(bot|crawl|spider|scrap|slurp|python|curl|wget|go-http|java/|node-fetch|axios|php-requests|libwww|okhttp|headless|ChatGPT-User|Perplexity-User|meta-externalagent|facebookexternalhit|importer)"
        && req.http.User-Agent !~ "(?i)(googlebot|google-|googleother|adsbot|mediapartners|storebot|bingbot|bingpreview|msnbot|adidxbot|yandex|baiduspider|applebot|duckduck|seznam|petalbot|yeti|sogou|qwant|aiku-cache-warmer|aikusiteauditbot|cubot)") {
        set req.http.X-Aiku-Bot = "1";
    }

    if (req.http.X-Aiku-Ab-Asked && req.http.X-Logged-Status == "Out" && !req.http.X-Aiku-Bot) {
        set req.http.X-Aiku-Ab = req.http.X-Aiku-Ab-Asked;
    }
    unset req.http.X-Aiku-Ab-Asked;

    # Select backend weights based on the derived login status
    if (req.http.X-Logged-Status == "In") {
        set req.backend_hint = logged_in_vdir.backend();
    } else {
        set req.backend_hint = logged_out_vdir.backend();
    }

    # If X-Original-Referer is missing but Referer is present, copy it
    if (!req.http.X-Original-Referer && req.http.Referer) {
        set req.http.X-Original-Referer = req.http.Referer;
    }

    # Only cache GET/HEAD
    if (req.method != "GET" && req.method != "HEAD") {
        return (pass);
    }

    # Do not cache unsubscribe.php
    if (req.url ~ "^/unsubscribe\.php(\?.*)?$") {
        return (pass);
    }

    # Aiku non-cacheable iris paths
    if (req.url ~ "^/(app|json|disclosure|unsubscribe|locale|models|catalogue|invoice|attachment)(/|$)") {
        return (pass);
    }

    # Common non-cacheable paths
    if (req.url ~ "^/(admin|json|nova|api|horizon|telescope)(/|$)") {
        return (pass);
    }

    # If Authorization present, don't cache
    if (req.http.Authorization) {
        return (pass);
    }

    # Log the stripped parameters to a new header, e.g., X-Stripped-Query
    # Use the 'keep' mode in extract() to preserve original values (correct vmod call syntax)
    set req.http.X-Stripped-Query = tracking_params_filter.extract(req.url, keep);

    # Apply the filtering, which modifies req.url by removing the specified parameters
    set req.url = tracking_params_filter.apply(req.url);

    # Optional: Remove the trailing question mark if the query string is now empty
    if (req.url ~ "\?$") {
        set req.url = regsub(req.url, "\?$", "");
    }

    # Remove tracking query string parameters used by analytics tools
    if (req.url ~ "(\?|&)(_branch_match_id|_bta_[a-z]+|_bta_c|_bta_tid|_ga|_gl|_ke|_kx|campid|cof|customid|cx|dclid|dm_i|ef_id|epik|fbclid|gad_source|gclsrc|gdffi|gdfms|gdftrk|hsa_acc|hsa_ad|hsa_cam|hsa_grp|hsa_kw|hsa_mt|hsa_net|hsa_src|hsa_tgt|hsa_ver|ie|igshid|irclickid|matomo_campaign|matomo_cid|matomo_content|matomo_group|matomo_keyword|matomo_medium|matomo_placement|matomo_source|mc_[a-z]+|mc_cid|mc_eid|mkcid|mkevt|mkrid|mkwid|msclkid|mtm_campaign|mtm_cid|mtm_content|mtm_group|mtm_keyword|mtm_medium|mtm_placement|mtm_source|nb_klid|ndclid|origin|pcrid|piwik_campaign|piwik_keyword|piwik_kwd|pk_campaign|pk_keyword|pk_kwd|redirect_log_mongo_id|redirect_mongo_id|rtid|s_kwcid|sb_referer_host|sccid|si|siteurl|sms_click|sms_source|sms_uph|srsltid|toolid|trk_contact|trk_module|trk_msg|trk_sid|ttclid|twclid|utm_[a-z]+|utm_campaign|utm_content|utm_creative_format|utm_id|utm_marketing_tactic|utm_medium|utm_source|utm_source_platform|utm_term|vmcid|yclid|zanpid)=") {
        set req.url = regsuball(req.url, "(_branch_match_id|_bta_[a-z]+|_bta_c|_bta_tid|_ga|_gl|_ke|_kx|campid|cof|customid|cx|dclid|dm_i|ef_id|epik|fbclid|gad_source|gclsrc|gdffi|gdfms|gdftrk|hsa_acc|hsa_ad|hsa_cam|hsa_grp|hsa_kw|hsa_mt|hsa_net|hsa_src|hsa_tgt|hsa_ver|ie|igshid|irclickid|matomo_campaign|matomo_cid|matomo_content|matomo_group|matomo_keyword|matomo_medium|matomo_placement|matomo_source|mc_[a-z]+|mc_cid|mc_eid|mkcid|mkevt|mkrid|mkwid|msclkid|mtm_campaign|mtm_cid|mtm_content|mtm_group|mtm_keyword|mtm_medium|mtm_placement|mtm_source|nb_klid|ndclid|origin|pcrid|piwik_campaign|piwik_keyword|piwik_kwd|pk_campaign|pk_keyword|pk_kwd|redirect_log_mongo_id|redirect_mongo_id|rtid|s_kwcid|sb_referer_host|sccid|si|siteurl|sms_click|sms_source|sms_uph|srsltid|toolid|trk_contact|trk_module|trk_msg|trk_sid|ttclid|twclid|utm_[a-z]+|utm_campaign|utm_content|utm_creative_format|utm_id|utm_marketing_tactic|utm_medium|utm_source|utm_source_platform|utm_term|vmcid|yclid|zanpid)=[-_A-z0-9+(){}%.*]+&?", "");
        set req.url = regsub(req.url, "[?|&]+$", "");
    }

    # Normalize
    set req.http.host = std.tolower(req.http.host);
    call normalize_accept_encoding;

    # Sort query string for better cache hit ratio; keeps semantics
    set req.url = std.querysort(req.url);

    # Do not cache static files: always pass through Varnish
    if (req.url ~ "\.(pdf|csv|css|js|mjs|map|jpg|jpeg|png|gif|svg|webp|avif|ico|woff|woff2|ttf|eot|otf)(\?.*)?$") {
        return (pass);
    }

    # The Cloudflare edge adds Last-Modified to the logged-out copy it keeps, so a browser
    # that stored that copy revalidates it after login. A 304 here would make it show its
    # logged-out page to a logged-in customer: they always get the full page.
    if (req.http.X-Logged-Status == "In") {
        unset req.http.If-Modified-Since;
        unset req.http.If-None-Match;
    }

    return (hash);
}

sub vcl_purge {
    return (synth(200, "Purged (aiku)"));
}

sub vcl_hash {
    hash_data(req.http.host);
    hash_data(req.url);

    # Only bot copies get an extra key, so people's cache keys stay as they were.
    if (req.http.X-Aiku-Bot) {
        hash_data("Bot");
    }

    # Only A/B test arms get an extra key (HELP-5338), so other cache keys stay as they were.
    if (req.http.X-Aiku-Ab) {
        hash_data("Ab");
        hash_data(req.http.X-Aiku-Ab);
    }

    # Categorize requests into two hash buckets based on X-Inertia header.
    if (req.http.X-Inertia) {
        hash_data("Inertia");
    } else {
        hash_data("Direct");
    }


    # Inertia-specific headers to prevent mixing JSON partials/versioned payloads
    if (req.http.X-Inertia-Version) { hash_data(req.http.X-Inertia-Version); }
    if (req.http.X-Inertia-Partial-Component) { hash_data(req.http.X-Inertia-Partial-Component); }
    if (req.http.X-Inertia-Partial-Data) { hash_data(req.http.X-Inertia-Partial-Data); }
    if (req.http.X-Inertia-Partial-Except) {
        hash_data(req.http.X-Inertia-Partial-Except);
    }

    return (lookup);
}

sub vcl_backend_response {

    set beresp.http.X-Aiku-Host = bereq.http.host;
    set beresp.http.X-Aiku-Url = bereq.url;

    # Deploy flushes spare bot copies, so they live 3 days at most. The header also tells
    # Cloudflare never to store them, or a person could get a bot's pre-deploy page.
    if (bereq.http.X-Aiku-Bot) {
        set beresp.http.X-Aiku-Bot-Copy = "1";
    }

    # Never store responses that the backend marks private or uncacheable.
    #   if (beresp.http.Cache-Control ~ "(?i)(private|no-store|no-cache)") {
    #       set beresp.ttl = 0s;
    #       set beresp.uncacheable = true;
    #       return (deliver);
    #   }

    # Never store responses that set cookies.
    #   if (beresp.http.Set-Cookie) {
    #       set beresp.ttl = 0s;
    #       set beresp.uncacheable = true;
    #       return (deliver);
    #   }

    # Drawn in the browser because the SSR server was down: serve it, never store it.
    if (beresp.http.X-Aiku-Ssr-Fallback) {
        set beresp.ttl = 0s;
        set beresp.uncacheable = true;
        return (deliver);
    }

    # Inertia/version conflict responses should never be stored.
    if (beresp.status == 409) {
        set beresp.ttl = 0s;
        set beresp.uncacheable = true;
        return (deliver);
    }

    if (  beresp.status == 303 || beresp.status == 307 || beresp.status == 308) {
        set beresp.ttl = 0s;
        set beresp.uncacheable = true;
        return (deliver);
    }

    # Handle self-redirects and potential loops.
    # Compare with trailing slashes stripped: the app rtrims the request URL when
    # checking canonicals, so "/foo" -> "/foo/" (and "/" -> "https://host") are
    # self-redirects the exact string comparison used to miss.
    if (beresp.status == 301 || beresp.status == 302) {
        set bereq.http.X-Aiku-Loop-Location = regsub(beresp.http.Location, "/+$", "");
        set bereq.http.X-Aiku-Loop-Url = regsub(bereq.url, "/+$", "");

        if (bereq.retries == 0 && (
            bereq.http.X-Aiku-Loop-Location == bereq.http.X-Aiku-Loop-Url ||
            bereq.http.X-Aiku-Loop-Location == "https://" + bereq.http.host + bereq.http.X-Aiku-Loop-Url ||
            bereq.http.X-Aiku-Loop-Location == "http://" + bereq.http.host + bereq.http.X-Aiku-Loop-Url
        )) {
            unset bereq.http.X-Aiku-Loop-Location;
            unset bereq.http.X-Aiku-Loop-Url;
            return (retry);
        }

        unset bereq.http.X-Aiku-Loop-Location;
        unset bereq.http.X-Aiku-Loop-Url;

        if (bereq.retries > 0) {
            set beresp.ttl = 0s;
            set beresp.uncacheable = true;
            return (deliver);
        }

        # Cache redirects if explicitly allowed by the app via X-Aiku-Cacheable-Redirect header
        if (beresp.http.X-Aiku-Cacheable-Redirect == "1") {
            set beresp.ttl = 10d;
            set beresp.grace = 2m;
            set beresp.keep = 10m;
            call cap_bot_copy_ttl;
            unset beresp.http.X-Aiku-Cacheable-Redirect;
            return (deliver);
        }
    }

    # Cache 404s briefly to reduce repeated backend misses.
    if (beresp.status == 404) {
        set beresp.ttl = 6h;
        set beresp.grace = 1m;
        return (deliver);
    }

    # Avoid caching unexpected statuses by default.
    if (beresp.status != 200) {
        set beresp.ttl = 0s;
        set beresp.uncacheable = true;
        return (deliver);
    }

    # Split the cache by login state only for pages the app marks as different
    # when logged in (X-Is-Diff response header). Varnish stores one variant per
    # X-Logged-Status value, which vcl_recv derives from the iris_vua cookie.
    if (beresp.http.X-Is-Diff == "Y") {
        if (beresp.http.Vary) {
            set beresp.http.Vary = beresp.http.Vary + ", X-Logged-Status";
        } else {
            set beresp.http.Vary = "X-Logged-Status";
        }
    }

    # Do not cache JSON unless it is an explicit Inertia request.
    if (beresp.http.Content-Type ~ "(?i)application/json" && !bereq.http.X-Inertia) {
        set beresp.ttl = 0s;
        set beresp.uncacheable = true;
        return (deliver);
    }

    # Only cache Inertia JSON when Laravel explicitly marks it safe.
    if (bereq.http.X-Inertia) {
        if (
            beresp.http.X-Inertia &&
            beresp.http.X-Aiku-Cacheable-Inertia == "1" &&
            beresp.http.Content-Type ~ "(?i)application/json"
        ) {
            set beresp.ttl = 10d;
            set beresp.grace = 1m;
            set beresp.do_gzip = true;
            call set_reviews_ttl;
            call cap_bot_copy_ttl;


            if (beresp.http.Vary) {
                set beresp.http.Vary = beresp.http.Vary + ", X-Inertia, X-Inertia-Version, X-Inertia-Partial-Component, X-Requested-With";
            } else {
                set beresp.http.Vary = "X-Inertia, X-Inertia-Version, X-Inertia-Partial-Component, X-Requested-With";
            }

            unset beresp.http.X-Aiku-Cacheable-Inertia;

              # Enable gzip on text-like content
                if (beresp.http.Content-Type ~ "(text|javascript|json|xml|svg|font|css)") {
                    set beresp.do_gzip = true;
                }

            return (deliver);
        } else {
            set beresp.ttl = 0s;
            set beresp.uncacheable = true;
            return (deliver);
        }
    }

    # Default TTL for dynamic content
    set beresp.ttl = 10d;
    set beresp.grace = 2m;
    set beresp.keep = 10m;
    call set_reviews_ttl;
    call cap_bot_copy_ttl;


    # Enable gzip on text-like content
    if (beresp.http.Content-Type ~ "(text|javascript|json|xml|svg|font|css)") {
        set beresp.do_gzip = true;
    }

    return (deliver);
}

sub cap_bot_copy_ttl {
    if (bereq.http.X-Aiku-Bot && beresp.ttl > 3d) {
        set beresp.ttl = 3d;
    }
}

sub set_reviews_ttl {
    if (bereq.url ~ "^/(reviews|customer-reviews)(/|\?|$)") {
        set beresp.ttl = 5m;
    }
}

sub vcl_deliver {

    # Strip Set-Cookie on cache hits only
    if (obj.hits > 0) {
        unset resp.http.Set-Cookie;
    }

    # Add debug headers (can be removed in production)
    if (obj.hits > 0) {
        set resp.http.X-Cache = "HIT";
    } else {
        set resp.http.X-Cache = "MISS";
    }
    set resp.http.X-Cache-Hits = obj.hits;

    if (req.http.X-Original-Referer) {
        set resp.http.X-Original-Referer = req.http.X-Original-Referer;
    }

    if (req.http.X-Stripped-Query) {
        set resp.http.X-Traffic-Sources = req.http.X-Stripped-Query;
    }

    if (resp.status == 301 || resp.status == 302 || resp.status == 303 || resp.status == 307 || resp.status == 308) {
        if (!resp.http.Cache-Control) {
            set resp.http.Cache-Control = "no-store";
        }

        set req.http.X-Aiku-Ad-Params = regsub(req.http.X-Stripped-Query, "^\?", "");
        set req.http.X-Aiku-Location-Host = std.tolower(regsub(resp.http.Location, "^https?://([^/?#]+).*$", "\1"));
        if (req.http.X-Aiku-Ad-Params ~ "." && resp.http.Location && resp.http.Location !~ "#"
            && (resp.http.Location ~ "^/($|[^/])" || req.http.X-Aiku-Location-Host == req.http.host)) {
            if (resp.http.Location ~ "\?") {
                set resp.http.Location = resp.http.Location + "&" + req.http.X-Aiku-Ad-Params;
            } else {
                set resp.http.Location = resp.http.Location + "?" + req.http.X-Aiku-Ad-Params;
            }
        }
    }
    unset resp.http.X-Aiku-Cacheable-Redirect;
    unset resp.http.X-Aiku-Cacheable-Inertia;
    unset resp.http.X-Aiku-Host;
    unset resp.http.X-Aiku-Url;
    set resp.http.Via = "varnish";
}

sub vcl_synth {
    if (resp.status == 200 && resp.reason == "Purged") {
        set resp.http.Content-Type = "text/plain; charset=utf-8";
        synthetic("Purged");
        return (deliver);
    }
}
