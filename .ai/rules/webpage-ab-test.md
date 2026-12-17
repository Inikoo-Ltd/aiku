---
paths:
  - 'app/Actions/Web/WebpageAbTest/**'
---

# Webpage Ab Test

## A/B test arms: edge rule, Varnish and app must agree on aiku_ab
HELP-5338 (17 Dec 2026). Free Cloudflare has no custom cache key, so StartWebpageAbTest writes one URL rewrite rule per arm (description prefix "aiku iris: A/B test ") into each zone's http_request_transform entrypoint with the website's own token: logged-out people only (no iris_vua, not bots/search engines/ASN 15169/aiku-cache-warmer), sticky by the iris_ab_<test> cookie the page sets (matched with `http.cookie contains`, the cookie map field may not be on Free), else hash_in_range(0, 100, cf.random_seed) (max is exclusive). At most 8 arms run per website (Free caps transform rules per zone). The rewrite replaces the query, so it re-applies the tracking rule's remove_query_args (read at runtime from devops/cloudflare/edge-cache-rules.json) plus aiku_ab, then appends &aiku_ab=<test>-<arm>. Varnish strips aiku_ab from the query (any spelling) and sets X-Aiku-Ab only for logged-out non-bot requests, then hashes it: a fake iris_vua cookie plus aiku_ab once stored the control page under an arm key. Never trust a client X-Aiku-Ab; the app reads the query only outside production. Start and Stop break the tested page's caches. ShowIrisWebpage reads the header and serves the version page's published blocks. Renaming aiku_ab, the cookie or the rule prefix means changing all three. Re-running devops/cloudflare/edge-cache.sh on a zone replaces its transform rules and drops running tests' arms: Stop and Start the test after it. SyncWebpageAbTestEdgeRules refuses to run outside production (local DBs hold real zone tokens). Tests: WebsiteTest "HELP-5338", devops/varnish/tests/ab_test_arms.vtc.
