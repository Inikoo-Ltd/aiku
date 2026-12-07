---
paths:
  - 'devops/**'
---

# Devops

## Rebooting boro or litio: ordering, checks, recovery
supervisor must stay ordered After= Postgres, both Redis and MySQL (devops/systemd/supervisor.conf), and postgresql@/redis-server@ must wait for network-online (wait-for-network.conf). Without the ordering, a reboot stops everything at once, Horizon/Octane hang on dead connections and the reboot sits out the 1 h drain window. Without the network wait, the queue Redis (6380) and Postgres can't bind 10.0.0.3. Both caused the 55 min outage on 24 Oct 2026 (INI-099). Do not lower stopwaitsecs=3600; it is deliberate (6a31378a2d2).
Sessions live in their own persisted Redis on boro (redis-server@sessions, 6381, AOF). Never point the sessions connection back at the cache Redis on 6379: it runs without saves since 28 Sep 2026, so every restart there logs everyone out.
Before rebooting either host: horizon:pause on BOTH. After a boro boot, check `ss -ltn` shows 10.0.0.3:5432 and :6380, litio's replica is streaming and Horizon is running.
Stuck reboot (ping OK, SSH drops connections, Postgres closed) = usually a stuck SHUTDOWN. Use Robot > Rescue > vKVM + hardware reset; don't wait for the physical KVM. In the vKVM's GRUB, add systemd.debug-shell=1 and boot with F10 (the console swallows Ctrl); the shell is on Alt+F9.

## Varnish never answers a logged-in page request with a 304
The Cloudflare edge adds Last-Modified to the logged-out HTML it stores (origin sends none), so browsers keep that copy with a validator and revalidate it after login. Varnish answers If-Modified-Since from the object's age, so a 304 made the browser show its logged-out page to a logged-in customer (HELP-4671). vcl_recv drops If-Modified-Since and If-None-Match when X-Logged-Status is In; keep that, and never add Last-Modified or ETag to pages that differ by login state. Test: devops/varnish/tests/logged_in_revalidation.vtc. A VCL change is live only after it is applied and reloaded on both litio and boro.

## MySQL runs only on litio, without binary logs
Aurora's MySQL lives only on litio (10.0.0.1). boro's stale replica, which had not changed since Feb 2025, was removed with its data on 14 Nov 2026 (INI-258), and litio runs with disable_log_bin because nothing replicates from it. Don't reinstall MySQL on boro or turn binlog back on without a replica that needs it. mysql.service in supervisor.conf's After= is a no-op on boro and is kept for litio. On litio the default `php` CLI is 7.4 (for Aurora): run aiku artisan there with `php8.4`.

## soketi runs on Node 24 only through the uWebSockets.js override
soketi is unmaintained (last release 1.6.1, Mar 2024) and pins uWebSockets.js v20.10.0, which ships binaries for Node 14/16/18 only. devops/soketi/package.json overrides it with the v20.71.0 tarball (binaries for ABI 127/137/147 = Node 22/24/26); install with `npm ci --omit=dev --ignore-scripts` in /opt/soketi-1.6.1, never `npm install -g` (global installs ignore overrides). Bumping Node: first check that the uWS tag has a uws_linux_x64_<process.versions.modules>.node. Replacing soketi with a maintained Pusher-protocol server is the long-term fix.

## Browsershot's Chrome needs its libraries and the AppArmor profile on Ubuntu 24.04
puppeteer's chrome-headless-shell (Browsershot: DPD GB labels, pallet-return labels, PDFs) needs libnspr4, libnss3, ATK/AT-SPI, the X11 libs, libgbm1 and libasound2t64, plus devops/apparmor/chrome-headless-shell. Without the profile, Ubuntu 24.04's apparmor_restrict_unprivileged_userns=1 kills it with "No usable sandbox!". Never work around that with --no-sandbox. setup-server.sh places the profile, build-image.sh installs both, and the profile covers /home/aiku and /home/staging. helio staging had neither until 19 Nov 2026 (INI-384). Test: as the app user, run tinker with Browsershot::html("<h1>ok</h1>")->pdf().

## A second Inertia SSR server needs --no-stop-before-start
`inertia:start-ssr` first calls `inertia:stop-ssr`, which sends `/shutdown` to inertia.ssr.url (the primary, 13714). Any extra SSR program, such as the standby `inertia-ssr-production-standby` on 13716 (INERTIA_SSR_PORT, read at runtime by ssr-iris.js), must pass `--no-stop-before-start`, or every start or autorestart kills the primary. The deploy restarts the standby first, then the primary. ReportingSsrGateway retries only a refused connection (cURL errno 7) on INERTIA_SSR_STANDBY_URL, never a timeout. Install the standby only after a deploy whose bundle reads INERTIA_SSR_PORT; an older bundle would bind 13714 and fight the primary.

## soketi's query string decoder is our own folder, installed beside package.json
7 Dec 2026. soketi parses the query string of every HTTP API request before checking its signature, with query-string 7 and decode-uri-component 0.2.2. In a local copy of the install, one unsigned request with a malformed query string froze the whole process for seconds, and haproxy-litio.cfg sends every path of soketi.aiku.io to soketi with no source restriction. The fixed decode-uri-component (0.5.1) is ESM only and query-string 7 cannot call it, so devops/soketi/package.json points the dependency at devops/soketi/decode-uri-component (decodeURIComponent, raw string on failure). `npm ci` links that folder, so it must be copied to /opt/soketi-1.6.1 with package.json and package-lock.json (build-image.sh does). Never remove that override or the folder while soketi 1.6.1 is in use. Test: tests/JavaScript/soketiQueryDecoding.test.ts. The other overrides (axios 0.36.0, js-yaml, basic-ftp, uuid) only quiet unused code paths: webhooks are off and pm2 is not used. After changing any override, install with `npm ci --omit=dev --ignore-scripts` on Node 24 in a scratch folder and check a presence subscribe and a signed trigger before touching litio.
