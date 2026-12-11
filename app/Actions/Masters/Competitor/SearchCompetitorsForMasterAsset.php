<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\Competitor;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithMastersEditAuthorisation;
use App\Models\Masters\Competitor;
use App\Models\Masters\MasterAsset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

/**
 * "Search competitors" on a master product with no competitor prices (HELP-5221): looks for this one product at
 * every competitor of its master shop that is read automatically, as the weekly runs do: their feed is matched,
 * their website is searched. What is found arrives as suggestions to confirm. Competitors whose prices are
 * checked by hand are left to the person, through "Add a price by hand". Asked again within the hour, it
 * does nothing, so repeated clicks do not pay for the same search twice.
 */
class SearchCompetitorsForMasterAsset extends OrgAction
{
    use WithMastersEditAuthorisation;

    public const int REPEAT_AFTER_MINUTES = 60;

    /**
     * @return array{competitors: int, already_searching: bool}
     */
    public function handle(MasterAsset $masterAsset): array
    {
        $competitors = self::automaticCompetitors($masterAsset);

        if (!Cache::add('competitor-search:'.$masterAsset->id, true, now()->addMinutes(self::REPEAT_AFTER_MINUTES))) {
            return ['competitors' => $competitors->count(), 'already_searching' => true];
        }

        foreach ($competitors as $competitor) {
            if ($competitor->feed_url) {
                MatchCompetitorProducts::dispatch($competitor, [$masterAsset->id]);
            } else {
                ResearchCompetitorPrices::dispatch($competitor, [$masterAsset->id]);
            }
        }

        return ['competitors' => $competitors->count(), 'already_searching' => false];
    }

    /**
     * The competitors of the master shop read without a person: with a feed or a website search.
     *
     * @return \Illuminate\Support\Collection<int, Competitor>
     */
    public static function automaticCompetitors(MasterAsset $masterAsset): \Illuminate\Support\Collection
    {
        return Competitor::where('master_shop_id', $masterAsset->master_shop_id)
            ->where('prices_by_hand', false)
            ->where(fn ($query) => $query->whereNotNull('feed_url')->orWhereNotNull('search_url'))
            ->get();
    }

    /**
     * @return array{competitors: int, already_searching: bool}
     */
    public function asController(MasterAsset $masterAsset, ActionRequest $request): array
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($masterAsset);
    }

    /**
     * @param  array{competitors: int, already_searching: bool}  $result
     * @return array{competitors: int, already_searching: bool}
     */
    public function jsonResponse(array $result): array
    {
        return $result;
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
