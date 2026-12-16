<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 15 Dec 2026 14:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\DevOps\GitHub;

use Illuminate\Support\Facades\Http;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class IsCommitOnGitHubMain
{
    use AsAction;

    /**
     * Asks GitHub whether the commit is on main: true when it is, false when GitHub does not know
     * the commit (never pushed, or rewritten by a rebase before the push) or it is not an ancestor
     * of main, null when GitHub cannot answer (no repo set, offline, rate limited). Callers refuse
     * only a false, so an outage of GitHub never blocks the work.
     */
    public function handle(string $commit, string $branch = 'main'): ?bool
    {
        $repo = config('services.github.repo');
        if (!$repo) {
            return null;
        }

        try {
            $request  = Http::connectTimeout(5)->timeout(10)->acceptJson();
            $request  = config('services.github.token') ? $request->withToken(config('services.github.token')) : $request;
            $response = $request->get("https://api.github.com/repos/$repo/compare/$commit...$branch");
        } catch (Throwable) {
            return null;
        }

        if ($response->status() === 404) {
            return false;
        }
        if (!$response->successful()) {
            return null;
        }

        return match ($response->json('status')) {
            'ahead', 'identical' => true,
            'behind', 'diverged' => false,
            default => null,
        };
    }
}
