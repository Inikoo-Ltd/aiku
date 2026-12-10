<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 21 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Web\SeoSite;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * Stops tracking many keywords at once, in every country, language and device they are tracked in.
 */
class DeleteSeoTrackedKeywords extends OrgAction
{
    use WithSeoSiteAuthorisation;

    public const int MAX_KEYWORDS = 1000;

    /**
     * @param  array<int, string>  $keywords
     */
    public function handle(SeoSite $site, array $keywords): int
    {
        $trackedKeywords = $site->trackedKeywords()->whereIn('keyword', $keywords)->get();

        $trackedKeywords->each->delete();

        return $trackedKeywords->pluck('keyword')->unique()->count();
    }

    public function rules(): array
    {
        return [
            'keywords'   => ['required', 'array', 'min:1', 'max:'.self::MAX_KEYWORDS],
            'keywords.*' => ['string', 'max:255'],
        ];
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): int
    {
        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($seoSite, $this->validatedData['keywords']);
    }

    public function htmlResponse(int $removed): RedirectResponse
    {
        return back()->with('notification', [
            'status' => 'success',
            'title'  => __('Stopped tracking :count keywords', ['count' => $removed]),
        ]);
    }
}
