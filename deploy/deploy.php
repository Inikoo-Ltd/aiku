<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 05 Jan 2024 14:23:05 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace Deployer;

// Default is 300s; the octane-anchor rsync of a full release is disk-bound and
// can exceed that on the HDD staging box (esp. during RAID resync). Harmless on
// fast prod hosts — only allows a slow command to finish instead of being killed.
set('default_timeout', 2400);

// Added on top of the -A and ControlMaster options deployer builds from
// forward_agent/ssh_multiplexing. A task that runs silent for minutes (composer's
// autoload dump, the anchor rsync) leaves the channel idle long enough to be
// dropped, which surfaces as "exit code -1 (Unknown error)". 30s probes, giving up
// after 10 minutes unanswered.
set('ssh_arguments', [
    '-o ServerAliveInterval=30',
    '-o ServerAliveCountMax=20',
]);

set('update_code_strategy', 'clone');

if ($gitHttpAuth = getenv('GIT_HTTP_AUTH')) {
    set('env', [
        'GIT_CONFIG_COUNT' => '1',
        'GIT_CONFIG_KEY_0' => 'http.https://github.com/.extraheader',
        'GIT_CONFIG_VALUE_0' => "AUTHORIZATION: basic $gitHttpAuth",
    ]);
}

set('bin/php', function () {
    return '/usr/bin/php8.4';
});


desc('Check for changes in frontend');
task('deploy:check-fe-changes', function () {
    try {
        $prevHash = trim(run('cat {{previous_release}}/REVISION'));
    } catch (\Throwable $e) {
        $prevHash = null;
    }

    if (!empty($prevHash)) {
        try {
            $changedFiles = run("cd {{release_path}} && git diff --name-only $prevHash HEAD");
        } catch (\Throwable $e) {
            writeln('Previous release hash not .git folder. Assuming front-end changed.');
            $changedFiles = 'resources'; // force detection
        }
    } else {
        $changedFiles = 'resources'; // force detection
    }

    $triggerFiles    = ['resources', 'vite.', 'package.json', 'package-lock.json', 'patches/', 'lang/', 'build-parallel.mjs', 'deploy/precompress-assets.mjs', 'tailwind.', 'postcss.config', 'tsconfig.json', 'public/chat-widget', 'public/appointment-widget'];
    $frontEndChanged = false;
    foreach ($triggerFiles as $triggerFile) {
        if (str_contains($changedFiles, $triggerFile)) {
            $frontEndChanged = true;
            break;
        }
    }

    set('front_end_changed', $frontEndChanged);

    writeln(sprintf('Front-end changes detected: %s', $frontEndChanged ? 'yes' : 'no'));
});


desc('🚡 Migrating database');
task('deploy:migrate', function () {
    if (currentHost()->get('environment') === 'production' && currentHost()->getAlias() !== 'aiku') {
        writeln('Skipping migrate on production host '.currentHost()->getAlias());

        return;
    }

    if (currentHost()->get('environment') === 'staging' && test('[ -e /run/refresh-staging.lock ] && ! flock -n /run/refresh-staging.lock true')) {
        throw error('The weekly staging refresh is restoring the database. Rerun this deploy when it finishes (~/logs/refresh-staging.log).');
    }

    artisan('migrate --force', ['skipIfNoEnv', 'showOutput'])();
    artisan('mcp:sync-sql-roles', ['skipIfNoEnv', 'showOutput'])();
});

desc('Stop active cache warming crawls early in deployment');
task('deploy:stop-crawls', function () {
    artisan('crawl:stop', ['skipIfNoEnv', 'showOutput'])();
})->select('env=prod')->once();


desc('Modified npm:install');
task('npm:my_install', function () {
    run('cd {{release_path}} && {{bin/npm}} ci');
});

desc('🏗️ Build vue app');
task('deploy:build', function () {
    $frontEndChanged = get('front_end_changed');
    if (!$frontEndChanged) {
        $requiredArtifacts = [
            '{{previous_release}}/public/retina',
            '{{previous_release}}/public/iris/assets',
            '{{previous_release}}/public/grp',
            '{{previous_release}}/public/pupil',
            '{{previous_release}}/public/aiku-public',
            '{{previous_release}}/public/chat-widget/v1.js',
            '{{previous_release}}/public/appointment-widget/v1.js',
            '{{previous_release}}/bootstrap/ssr',
        ];
        foreach ($requiredArtifacts as $artifact) {
            if (!test("[ -e $artifact ]")) {
                writeln("Previous release is missing $artifact (failed/cancelled/first deploy). Forcing build.");
                $frontEndChanged = true;
                set('front_end_changed', true);
                break;
            }
        }
    }
    if ($frontEndChanged) {
        run("cd {{release_path}} && NODE_OPTIONS=--max-old-space-size=12288 {{bin/npm}} run build.parallel");
        // Brotli 11 copies for nginx (brotli_static) of what this build made. It runs before the
        // old assets are carried forward: those arrive with the .br they were built with, and the
        // old chunks that never had one are not compressed now. Never fatal: a file without a .br
        // goes out plain, as before.
        $carryForwardExcludes = "--exclude='*.map'";
        try {
            writeln(run(
                'cd {{release_path}} && UV_THREADPOOL_SIZE=$(nproc) nice -n 10 node deploy/precompress-assets.mjs '
                .'public/retina/assets public/iris/assets public/grp/assets public/pupil/assets public/aiku-public/assets '
                .'public/chat-widget public/appointment-widget',
                timeout: 600
            ));
        } catch (\Throwable $e) {
            // Some files of this build have no .br of their own now. The previous release's .br
            // must not land beside one of them: a name that stays while its content changes (the
            // x.rtl.css twins) would go out with the old bytes. So no .br is carried this time.
            $carryForwardExcludes .= " --exclude='*.br'";
            writeln('<comment>precompress-assets skipped: '.$e->getMessage().'</comment>');
        }
        // --link-dest is followed by a space, not "=": the deploy path starts with "~" and the
        // shell only expands it at the start of a word. Written as --link-dest=~/... rsync was
        // given a folder that does not exist and copied every old asset into every release.
        run(
            'for dir in retina iris grp pupil aiku-public; do '
            .'if [ -d {{previous_release}}/public/$dir/assets ]; then '
            .'rsync -a --ignore-existing '.$carryForwardExcludes.' --link-dest {{previous_release}}/public/$dir/assets/ {{previous_release}}/public/$dir/assets/ {{release_path}}/public/$dir/assets/; '
            .'fi; done'
        );
    } else {
        // No FE changes: reuse built assets from the previous release. The two widgets too: they
        // are built, not kept in git, and without them this release would have no widget at all.
        writeln('No front-end changes detected. Reusing built assets from previous release if available.');
        run(
            'cd {{release_path}}/public && for dir in retina iris grp pupil aiku-public chat-widget appointment-widget; do '
            .'rsync -a --link-dest {{previous_release}}/public/$dir/ {{previous_release}}/public/$dir/ $dir/ || exit 1; done'
        );

        run(
            'cd {{release_path}}/bootstrap && rsync -a {{previous_release}}/bootstrap/ssr . '
        );
    }
});

desc('Set release');
task('deploy:set-release', function () {
    // sed -i replaces the shared .env symlink with a per-release regular file (the
    // symlink is left behind as .env~). Deliberate, do not "fix" with
    // --follow-symlinks: it is what lets a live release be tuned in place
    // (horizon workers and the like) while shared/.env stays the baseline the next
    // deploy resets to. The cost is that shared/.env edits land one deploy later.
    run("cd {{release_path}} && sed -i~ '/^RELEASE=/s/=.*/=\"{{release_semver}}\"/' .env   ");
});


desc('Sync octane anchor: code first, then the Composer and Laravel lists that point to it');
task('deploy:sync-octane-anchor', function () {
    // Runs silent for 16+ minutes on the staging HDD (158k files, ~670kB/s). The ssh
    // keepalives set at the top of this file are what keeps the channel from being
    // dropped underneath it — don't add progress output for that, it costs ~100k lines
    // of CI log per deploy.
    run("rsync -ahHq --force --exclude=/vendor/composer --exclude=/vendor/autoload.php --exclude=/bootstrap/cache {{release_path}}/ {{deploy_path}}/anchor/octane");
    run("cd {{release_path}} && rsync -ahHqR --delay-updates vendor/autoload.php vendor/composer bootstrap/cache {{deploy_path}}/anchor/octane/");
});

desc('Remove deleted classes from the octane anchor before anything starts from it: a starting artisan loads every file in app/Actions');
task('deploy:prune-octane-anchor-app', function () {
    run("rsync -ahHq --delete {{release_path}}/app/ {{deploy_path}}/anchor/octane/app");
});

desc('Remove from the octane anchor what the release no longer has, once no old worker needs it');
task('deploy:prune-octane-anchor', function () {
    run("rsync -ahHq --delete {{release_path}}/ {{deploy_path}}/anchor/octane");
});

desc('Restart the NightOwl agent so it picks up the synced anchor');
task('deploy:restart-owl', function () {
    // The agent is a daemon: sync-octane-anchor replaces the code on disk but the
    // running process keeps serving the previous release from memory. Nothing else
    // in the deploy signals it, so without this it runs stale until it happens to
    // die. Non-fatal like the other supervisorctl calls — a box where the program
    // is not installed must not fail the deploy.
    //
    // Gated on the agent's own code and config, because the restart is not free:
    // it closes the listener on 127.0.0.1:2407, and every process shipping
    // telemetry in that window logs a MultiIngest connection-refused and drops its
    // batch. Nothing crashes (MultiIngest swallows transport failures on every path
    // but ping()), but the telemetry is gone. Nothing else in the deploy reaches
    // the daemon: it boots Laravel once at startup and its runtime is its own
    // classes over raw PDO, so an unchanged package plus an unchanged config means
    // an unchanged process. Its own VersionDriftWatcher warns if this ever misses.
    $checksum = function (string $path): string {
        $cmd = 'find '.$path.'/vendor/nightowl/agent '.$path.'/config/nightowl.php'
            .' -type f -exec sha1sum {} + 2>/dev/null | cut -d" " -f1 | sort | sha1sum';

        try {
            return trim(run("bash -c '".$cmd."'"));
        } catch (\Throwable $e) {
            writeln('Error computing NightOwl agent checksum: '.$e->getMessage());

            return '';
        }
    };

    $current  = $checksum('{{release_path}}');
    $previous = has('previous_release') ? $checksum('{{previous_release}}') : '';

    if ($current !== '' && $current === $previous) {
        writeln('NightOwl agent unchanged. Skipping restart.');

        return;
    }

    run("bash -c 'sudo /usr/bin/supervisorctl status aiku-owl | grep -q STOPPED || sudo /usr/bin/supervisorctl restart aiku-owl || true'");
});

desc('Stops inertia SSR server');
task('artisan:inertia:stop-ssr', artisan('inertia:stop-ssr'))->select('env=prod');


desc('Refresh vue after deployment');
task('artisan:refresh_vue', artisan('deploy:refresh_vue'))->select('env=prod');


desc('Refresh vue after deployment');
task('deploy:refresh-vue', function () {
    $frontEndChanged = get('front_end_changed');
    if ($frontEndChanged) {
        try {
            invoke('artisan:refresh_vue');
        } catch (\Throwable $e) {
            writeln('<comment>refresh_vue broadcast skipped (soketi unreachable): '.$e->getMessage().'</comment>');
        }
    } else {
        writeln('Skipping refresh vue: no changes detected');
    }
});

desc('Reload octane after deployment');
task('artisan:octane:reload', function () {
    // Non-fatal: if octane isn't running (fresh box / supervisor will start it),
    // reload has nothing to signal — don't fail the whole deploy over it.
    try {
        artisan('octane:reload', ['skipIfNoEnv', 'showOutput'])();
    } catch (\Throwable $e) {
        writeln('<comment>octane:reload skipped: '.$e->getMessage().'</comment>');
    }

    if (has('octane_replica_state_file')) {
        $stateFile = '{{deploy_path}}/shared/storage/{{octane_replica_state_file}}';
        if (test("[ -f $stateFile ]")) {
            run('cd {{release_or_current_path}} && PROCESS_OCTANE_STATE_FILE={{octane_replica_state_file}} {{bin/php}} artisan octane:reload');
        }
    }
});

desc('Save ssr checksums');
task('deploy:save-ssr-checksums', function () {
    $manifestPath       = '{{release_path}}/bootstrap/ssr/ssr-manifest.json';
    $irisPath           = '{{release_path}}/bootstrap/ssr/ssr-iris.mjs';
    $clientManifestPath = '{{release_path}}/public/iris/manifest.json';
    $shopRootTemplate   = '{{release_path}}/resources/views/app-iris.blade.php';
    $shopTemplatePaths  = '{{release_path}}/resources/views/app-iris.blade.php {{release_path}}/resources/views/partials/*.blade.php';

    $manifestChecksum       = '';
    $irisChecksum           = '';
    $clientManifestChecksum = '';
    $shopTemplatesChecksum  = '';

    try {
        if (test('[ -f '.$manifestPath.' ]')) {
            $manifestChecksum = trim(run("sha256sum $manifestPath | awk '{print $1}'"));
        } else {
            writeln("Warning: $manifestPath not found");
        }
    } catch (\Throwable $e) {
        writeln('Error computing manifest checksum: '.$e->getMessage());
    }

    try {
        if (test('[ -f '.$irisPath.' ]')) {
            $irisChecksum = trim(run("sha256sum $irisPath | awk '{print $1}'"));
        } else {
            writeln("Warning: $irisPath not found");
        }
    } catch (\Throwable $e) {
        writeln('Error computing iris checksum: '.$e->getMessage());
    }

    try {
        if (test('[ -f '.$clientManifestPath.' ]')) {
            $clientManifestChecksum = trim(run("sha256sum $clientManifestPath | awk '{print $1}'"));
        } else {
            writeln("Warning: $clientManifestPath not found");
        }
    } catch (\Throwable $e) {
        writeln('Error computing client manifest checksum: '.$e->getMessage());
    }

    try {
        if (test('[ -f '.$shopRootTemplate.' ]')) {
            $shopTemplatesChecksum = trim(run("cat $shopTemplatePaths | sha256sum | awk '{print $1}'"));
        } else {
            writeln("Warning: $shopRootTemplate not found");
        }
    } catch (\Throwable $e) {
        writeln('Error computing shop templates checksum: '.$e->getMessage());
    }

    $checksumFile = '{{release_path}}/SSR_CHECKSUM';

    if ($manifestChecksum === '' || $irisChecksum === '' || $clientManifestChecksum === '' || $shopTemplatesChecksum === '') {
        writeln('One or more SSR checksum components missing; not writing SSR_CHECKSUM so downstream tasks err on flushing/restarting.');
        run('rm -f '.$checksumFile);

        return;
    }

    $combined = hash('sha256', $manifestChecksum.'|'.$irisChecksum.'|'.$clientManifestChecksum.'|'.$shopTemplatesChecksum);
    run('printf %s '.escapeshellarg($combined).' > '.$checksumFile);
    writeln('SSR checksum saved to '.$checksumFile);
});


set('ssr_live_checksum_file', '{{deploy_path}}/.dep/SSR_LIVE_CHECKSUM');

desc('Flush varnish cache if the ssr checksum differs from the last deploy that got this far');
task(
    'deploy:flush-varnish',
    function () {
        $currentFile  = '{{release_path}}/SSR_CHECKSUM';
        $previousFile = '{{ssr_live_checksum_file}}';

        $current  = '';
        $previous = '';

        // Read current checksum
        try {
            if (test('[ -f '.$currentFile.' ]')) {
                $current = trim(run('cat '.$currentFile));
            } else {
                writeln('SSR checksum: current file not found, will trigger cache flush.');
            }
        } catch (\Throwable $e) {
            writeln('Error reading current SSR checksum: '.$e->getMessage());
        }

        // Read previous checksum
        try {
            if (test('[ -f '.$previousFile.' ]')) {
                $previous = trim(run('cat '.$previousFile));
            } else {
                writeln('SSR checksum: previous file not found, will trigger cache flush.');
            }
        } catch (\Throwable $e) {
            writeln('Error reading previous SSR checksum: '.$e->getMessage());
        }

        $shouldFlush = false;

        if ($previous === '' || $current === '' || $previous !== $current) {
            $shouldFlush = true;
        }

        if ($shouldFlush) {
            writeln('SSR checksum changed (or missing). Flushing Varnish cache via artisan varnish...');

            run('sleep 2');
            run('cd {{release_path}} && pwd && ./restart_varnish.sh');
            if (currentHost()->get('environment') === 'production') {
                artisan('cloudflare:purge-host', ['skipIfNoEnv', 'showOutput'])();
            }
            if (currentHost()->get('environment') === 'production' && currentHost()->getAlias() !== 'aiku') {
                run('sleep 2');
                artisan('crawl --deployment', ['skipIfNoEnv', 'showOutput'])();
            }
        } else {
            writeln('SSR checksum unchanged. Skipping Varnish cache flush.');
        }

        run("cp $currentFile $previousFile || rm -f $previousFile");
    }
);

desc('Restart Inertia SSR by supervisorctl');
task('deploy:restart-ssr-by-supervisorctl', function () {
    $currentFile  = '{{release_path}}/SSR_CHECKSUM';
    $previousFile = '{{ssr_live_checksum_file}}';

    $current  = '';
    $previous = '';

    // Read current checksum
    try {
        if (test('[ -f '.$currentFile.' ]')) {
            $current = trim(run('cat '.$currentFile));
        } else {
            writeln('SSR checksum: current file not found, will trigger restart ssr.');
        }
    } catch (\Throwable $e) {
        writeln('Error reading current SSR checksum: '.$e->getMessage());
    }

    // Read previous checksum
    try {
        if (test('[ -f '.$previousFile.' ]')) {
            $previous = trim(run('cat '.$previousFile));
        } else {
            writeln('SSR checksum: previous file not found, will trigger ssr restart.');
        }
    } catch (\Throwable $e) {
        writeln('Error reading previous SSR checksum: '.$e->getMessage());
    }

    $shouldRestartSSR = false;

    if ($previous === '' || $current === '' || $previous !== $current) {
        $shouldRestartSSR = true;
    }

    $standbyPort = ssrStandbyPort();

    if ($shouldRestartSSR) {
        if ($standbyPort !== null) {
            restartSsrProgram(SSR_STANDBY_PROGRAM);
            ensureSsrAnswers(SSR_STANDBY_PROGRAM, $standbyPort);
        }
        restartSsrProgram(SSR_PRIMARY_PROGRAM);
    }

    /*
     * The port is baked into the bundle at build time from VITE_INERTIA_SSR_PORT
     * (resources/js/ssr-iris.js), and staging does not use production's port, so
     * read it from the release .env rather than assuming 13714.
     */
    $ssrPort = trim(run(
        "cd {{release_path}} && (grep -E '^VITE_INERTIA_SSR_PORT=' .env || true)"
        ." | head -1 | cut -d= -f2 | tr -d '\"'"
    ));
    if ($ssrPort === '') {
        $ssrPort = '13714';
    }

    ensureSsrAnswers(SSR_PRIMARY_PROGRAM, $ssrPort);
    if ($standbyPort !== null) {
        ensureSsrAnswers(SSR_STANDBY_PROGRAM, $standbyPort);
    }

    /*
     * A healthy SSR server can still draw every page wrong: on 2026-10-15 a Vue
     * bump made every storefront #app read "[object Promise]" while /health said
     * OK. Fetch a real storefront page from this box's Octane and look inside #app.
     */
    $ssrCheckHost = get('ssr_check_host', '');
    if ($ssrCheckHost === '') {
        return;
    }
    $octanePort = trim(run(
        "cd {{release_path}} && (grep -E '^OCTANE_PORT=' .env || true) | head -1 | cut -d= -f2 | tr -d '\"'"
    )) ?: '8000';
    $html = run(
        "curl -sS -m 20 --retry 2 -H 'Host: $ssrCheckHost' -H 'X-Forwarded-Proto: https' http://127.0.0.1:$octanePort/ || true"
    );
    $problem = storefrontSsrProblem($html);
    writeln('SSR output on '.currentHost()->getAlias().' ('.$ssrCheckHost.'): '.($problem ?? 'OK'));
    if ($problem !== null) {
        throw new \RuntimeException('Storefront SSR output is broken on '.currentHost()->getAlias().' ('.$ssrCheckHost.'): '.$problem);
    }
})->select('env=prod|staging');

const SSR_PRIMARY_PROGRAM = 'inertia-ssr-production';
const SSR_STANDBY_PROGRAM = 'inertia-ssr-production-standby';

/*
 * The standby SSR server keeps pages server rendered while the primary restarts
 * (ReportingSsrGateway). It takes part only once both halves exist on the host:
 * INERTIA_SSR_STANDBY_URL in the release .env and its supervisor program.
 */
function ssrStandbyPort(): ?string
{
    $standbyUrl = trim(run(
        "cd {{release_path}} && (grep -E '^INERTIA_SSR_STANDBY_URL=' .env || true)"
        ." | head -1 | cut -d= -f2- | tr -d '\"'"
    ));
    if ($standbyUrl === '') {
        return null;
    }

    $status = run("bash -c 'sudo /usr/bin/supervisorctl status ".SSR_STANDBY_PROGRAM." || true'");
    if (str_contains($status, 'no such process')) {
        writeln('<comment>INERTIA_SSR_STANDBY_URL is set but '.SSR_STANDBY_PROGRAM.' is not installed on '.currentHost()->getAlias().'; restarting the primary alone.</comment>');

        return null;
    }

    return (string) (parse_url($standbyUrl, PHP_URL_PORT) ?: '13716');
}

function restartSsrProgram(string $program): void
{
    // ponytail: wrap in bash -c so the command does not start with "sudo" —
    // Deployer's run() treats any failing sudo command as "needs password" and
    // crashes on {{remote_user}}, masking a transient supervisorctl non-zero exit.
    run("bash -c 'sudo /usr/bin/supervisorctl restart $program || true'");

    // ponytail: SSR is slow to stop on some hosts (STOPPING lingers after
    // restart returns), so poll up to 60s instead of a single status check.
    $status = run(
        "bash -c 'for i in \$(seq 1 30); do "
        ."s=\$(sudo /usr/bin/supervisorctl status $program); "
        ."case \$s in *RUNNING*) echo \"\$s\"; exit 0;; esac; "
        ."sleep 2; done; echo \"\$s\"; exit 0'"
    );
    if (!str_contains($status, 'RUNNING')) {
        run("bash -c 'sudo /usr/bin/supervisorctl start $program || true'");
        $status = run("bash -c 'sleep 3; sudo /usr/bin/supervisorctl status $program || true'");
    }

    writeln($status);
    if (!str_contains($status, 'RUNNING')) {
        throw new \RuntimeException('SSR failed to restart: '.$status);
    }
}

/*
 * Always verify the SSR server answers, even when no restart was needed:
 * supervisor can report RUNNING while the port is dead, and a daemon that
 * died between deploys would otherwise stay dead through every
 * no-frontend-change deploy (helio served CSR silently until 2026-07-13).
 */
function ensureSsrAnswers(string $program, string $port): void
{
    $waitForHealth = fn () => run(
        "bash -c 'for i in \$(seq 1 15); do "
        ."curl -fsS -m 2 http://127.0.0.1:$port/health >/dev/null 2>&1 && { echo OK; exit 0; }; "
        ."sleep 2; done; echo DEAD; exit 0'"
    );

    $health = $waitForHealth();
    if (!str_contains($health, 'OK')) {
        run("bash -c 'sudo /usr/bin/supervisorctl restart $program || true'");
        $health = $waitForHealth();
    }
    writeln("SSR health ($program) on ".currentHost()->getAlias().': '.$health);
    if (!str_contains($health, 'OK')) {
        throw new \RuntimeException("Inertia SSR server ($program) is not answering on 127.0.0.1:$port on host ".currentHost()->getAlias());
    }
}

function storefrontSsrProblem(string $html): ?string
{
    if (!preg_match('/<div\b[^>]*\bid="app"[^>]*>(.{0,200})/s', $html, $matches)) {
        return 'no #app element in the page';
    }
    if (str_contains($matches[1], '[object ')) {
        return '#app contains "'.strtok($matches[1], '<').'"';
    }
    if (str_starts_with(ltrim($matches[1]), '</div>')) {
        return '#app is empty (page not server rendered)';
    }

    return null;
}

set('keep_releases', 20);

set('shared_dirs', ['storage', 'private', 'local_storage']);
set('shared_files', [
    'isdoc-pdf',
    'rgb.icc',
    'rr',
    '.rr.yaml',
    '.env',
    '.env.testing',
    '.user.ini',
    'restart_varnish.sh'
]);

task('debug:writable', function () {
    $dirs = get('writable_dirs');
    writeln("Writable directories: ".implode(', ', $dirs));
});

$defaultWritableDirs = get('writable_dirs');

set('writable_dirs', function () use ($defaultWritableDirs) {
    if (currentHost()->getAlias() === 'aiku_litio') {
        return ['bootstrap/cache'];
    }

    return $defaultWritableDirs;
});

desc('List the command actions of this release, so a starting artisan does not load every file in app/Actions to find them');
task('artisan:action-commands:cache', artisan('action-commands:cache', ['showOutput']));

desc('Work out once the list of routes Ziggy gives the browser, from the routes just cached, so an Octane worker reads it when it starts');
task('artisan:ziggy-routes:cache', artisan('ziggy-routes:cache', ['showOutput']));

desc('👩🏼‍💻 One server only view cache ');
task('deploy:view-cache', function () {
    if (currentHost()->get('environment') === 'production' && currentHost()->getAlias() !== 'aiku') {
        writeln('Skipping migrate on slave host '.currentHost()->getAlias());

        return;
    }

    artisan('view:cache', ['skipIfNoEnv', 'showOutput'])();
});

desc('Log deployment');
task('artisan:log-app-deployment', artisan('deploy:record-deployment --commit={{release_revision}}'))->select('env=prod');


desc('Log app deployment');
task('deploy:log-app-deployment', function () {
    if (currentHost()->get('environment') === 'production' && currentHost()->getAlias() !== 'aiku') {
        writeln('Skipping log deployment on production host '.currentHost()->getAlias());

        return;
    }
    invoke('artisan:log-app-deployment');
});


desc('Artisan Setup guess language');
task('artisan:translations:setup-guess-language', artisan('translations:setup-guess-language'))->select('env=prod');


desc('Setup guess language');
task('deploy:translations:setup-guess-language', function () {
    invoke('artisan:translations:setup-guess-language');
});


desc('Index engineering notes into Typesense');
task('deploy:aiku-public:index-notes', function () {
    try {
        artisan('aiku-public:index-notes', ['skipIfNoEnv', 'showOutput'])();
    } catch (\Throwable $e) {
        writeln('<comment>aiku-public:index-notes skipped: '.$e->getMessage().'</comment>');
    }
});

desc('Purge the dropshipping websites /docs from Varnish when the guides changed');
task('deploy:iris-docs:purge-varnish', function () {
    try {
        $prevHash = trim(run('cat {{previous_release}}/REVISION'));
        $changed  = trim(run("cd {{release_path}} && git diff --name-only $prevHash HEAD -- resources/markdown/dropshipping"));
    } catch (\Throwable $e) {
        $changed = 'unknown';
    }

    if ($changed === '') {
        writeln('Dropshipping docs unchanged. Skipping purge.');

        return;
    }

    try {
        artisan('iris:purge-docs', ['skipIfNoEnv', 'showOutput'])();
    } catch (\Throwable $e) {
        writeln('<comment>iris:purge-docs skipped: '.$e->getMessage().'</comment>');
    }
})->once();

desc('Submit public URLs to IndexNow');
task('deploy:aiku-public:indexnow', function () {
    try {
        artisan('aiku-public:indexnow', ['skipIfNoEnv', 'showOutput'])();
    } catch (\Throwable $e) {
        writeln('<comment>aiku-public:indexnow skipped: '.$e->getMessage().'</comment>');
    }
});


desc('Strip node_modules from all but the 5 newest releases');
task('deploy:prune-node-modules', function () {
    run("ls -1t {{deploy_path}}/releases | tail -n +6 | while read r; do rm -rf \"{{deploy_path}}/releases/\$r/node_modules\"; done");
});

desc('Deploys your project');
$deploySteps = [
    'deploy:unlock',
    'debug:writable',
    'deploy:prepare',
    'deploy:vendors',
    'deploy:stop-crawls',
    'deploy:set-release',
    'artisan:storage:link',
    'artisan:config:cache',
    'artisan:action-commands:cache',
    'artisan:route:cache',
    'artisan:ziggy-routes:cache',
    'deploy:view-cache',
    'artisan:event:cache',
    'deploy:migrate',
    'deploy:check-fe-changes',
    'deploy:build',
    'deploy:save-ssr-checksums',
    'deploy:publish',
    'deploy:prune-node-modules',
    'artisan:horizon:terminate',
    'deploy:sync-octane-anchor',
    'artisan:octane:reload',
    'deploy:prune-octane-anchor-app',
    'deploy:restart-owl',
    'deploy:restart-ssr-by-supervisorctl',
    'deploy:log-app-deployment',
    'deploy:refresh-vue',
    'deploy:flush-varnish',
    'deploy:iris-docs:purge-varnish',
    'deploy:translations:setup-guess-language',
    'deploy:aiku-public:index-notes',
    'deploy:aiku-public:indexnow',
    'deploy:prune-octane-anchor',
];

task('deploy', $deploySteps);

// ponytail: fire-and-forget, 3s cap, never fails the deploy. aiku reloads itself
// mid-deploy, so a report sent while Octane restarts is simply lost; the GitHub
// webhook still shows the run's real outcome.
function reportDeployProgress(string $task, string $state, int $index, int $total): void
{
    $runId = getenv('GITHUB_RUN_ID');
    $token = getenv('DEVOPS_TOKEN');
    if (!$runId || !$token || currentHost()->get('environment') !== 'production') {
        return;
    }

    @file_get_contents(getenv('DEPLOY_PROGRESS_URL') ?: 'https://aiku.io/devops/deploy-progress', false, stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\nAccept: application/json\r\nX-DEVOPS-TOKEN: $token\r\n",
            'content'       => json_encode(['run_id' => (int) $runId, 'task' => $task, 'state' => $state, 'host' => currentHost()->getAlias(), 'index' => $index, 'total' => $total]),
            'timeout'       => 3,
            'ignore_errors' => true,
        ],
    ]));
}

foreach ($deploySteps as $position => $deployStep) {
    before($deployStep, fn () => reportDeployProgress($deployStep, 'start', $position + 1, count($deploySteps)));
    after($deployStep, fn () => reportDeployProgress($deployStep, 'done', $position + 1, count($deploySteps)));
}

// ponytail: same as the stock cleanup, plus two things it lacks. A release is
// skipped while any process still has its cwd inside it -- horizon workers and
// crons keep running from the release they started in, and rm there deletes the
// shared-storage symlink, which the live app instantly recreates as a real
// directory (ENOTEMPTY, and feeds written into a dead release). And a release
// that cannot be removed warns instead of failing the whole deploy at its last
// task.
task('deploy:cleanup', function () {
    run('cd {{deploy_path}} && if [ -e release ]; then rm release; fi');

    $keep = (int) get('keep_releases');
    if ($keep <= 0) {
        return;
    }

    foreach (array_slice(get('releases_list'), $keep) as $release) {
        $path = '{{deploy_path}}/releases/'.$release;
        $busy = trim(run("bash -c 'ls -l /proc/*/cwd 2>/dev/null | grep -c \"$(readlink -f $path)\"' || true"));
        // ponytail: Inertia SSR (node/bun) has cwd / but lazy-loads chunks from the release
        // named on its command line; [r] keeps pgrep from matching this very shell.
        $ssrBusy = trim(run("bash -c 'pgrep -fc \"[r]eleases/$release/bootstrap/ssr/\"' || true"));
        if (($busy !== '0' && $busy !== '') || ($ssrBusy !== '0' && $ssrBusy !== '')) {
            writeln("<comment>Keeping release $release: $busy process(es) still running from it.</comment>");
            continue;
        }

        run("rm -rf $path || echo 'could not remove release $release'");
    }
});
