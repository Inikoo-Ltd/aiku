<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Web\SeoAiPrompt;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use App\Services\SeoApi\SeoApiBudget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Fetch data: queues the AI visibility jobs for one SEO site now instead of waiting for the scheduler.
 * It asks ChatGPT the prompts that are due and fetches the LLM Mentions figures of our domain and
 * the competitors, which is at most once a day, so pressing twice costs nothing more.
 */
class RunSeoAiVisibility extends OrgAction
{
    use WithSeoSiteAuthorisation;

    /**
     * @throws ValidationException
     */
    public function handle(SeoSite $site): int
    {
        if (!DataForSeoClient::make()) {
            throw ValidationException::withMessages(['fetch' => __('DataForSEO is not set up, so nothing is fetched.')]);
        }

        if (SeoApiBudget::isReached()) {
            throw ValidationException::withMessages(['fetch' => __('The monthly SEO API budget is spent, so nothing is fetched.')]);
        }

        $asked = AskSeoAiPrompts::run($site);
        FetchSeoAiMentions::dispatch($site, today());

        return $asked;
    }

    public static function nextPromptDate(SeoSite $site): ?Carbon
    {
        $lastRun = SeoAiPrompt::where('seo_site_id', $site->id)->where('is_active', true)->min('last_run_at');

        return $lastRun ? Carbon::parse($lastRun)->addDays(AskSeoAiPrompts::DAYS_BETWEEN_RUNS) : null;
    }

    /**
     * @throws ValidationException
     */
    public function asController(SeoSite $seoSite, ActionRequest $request): int
    {
        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($seoSite);
    }

    public function htmlResponse(int $asked): RedirectResponse
    {
        if ($asked) {
            return back()->with('notification', [
                'status'      => 'success',
                'title'       => trans_choice('Sending :count prompt to ChatGPT|Sending :count prompts to ChatGPT', $asked, ['count' => $asked]),
                'description' => __('The answers and the mentions of this site and its competitors appear within a few minutes.'),
            ]);
        }

        $beingAsked = SeoAiPrompt::where('seo_site_id', $this->site->id)
            ->where('is_active', true)
            ->where('queued_at', '>=', now()->subHours(AskSeoAiPrompts::STALE_HOURS))
            ->count();

        if ($beingAsked) {
            return back()->with('notification', [
                'status'      => 'info',
                'title'       => trans_choice(':count prompt is still being asked|:count prompts are still being asked', $beingAsked, ['count' => $beingAsked]),
                'description' => __('ChatGPT has not answered yet; the answers appear within a few minutes. The mentions of this site and its competitors are being fetched.'),
            ]);
        }

        $next = self::nextPromptDate($this->site);

        return back()->with('notification', [
            'status'      => 'info',
            'title'       => __('No prompt is due'),
            'description' => $next
                ? __('Each prompt is asked once a week; the next can be asked on :date. The mentions of this site and its competitors are being fetched.', ['date' => $next->isoFormat('LL')])
                : __('Add an active prompt to ask ChatGPT. The mentions of this site and its competitors are being fetched.'),
        ]);
    }
}
