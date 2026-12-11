<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoDomainProfile;
use App\Services\DataForSeo\DataForSeoClient;
use App\Services\DataForSeo\DataForSeoException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The technologies a domain's site is built with and its WHOIS record (registrar, registered and
 * expiry dates), from DataForSEO Domain Analytics (INI-682). Both change rarely and WHOIS costs ten
 * times the technologies, so each is fetched again only after its own number of days. WHOIS is
 * Paid only (INI-676).
 */
class FetchDomainProfile
{
    use AsObject;

    public const int TECHNOLOGIES_FRESH_DAYS = 30;

    public const int WHOIS_FRESH_DAYS = 90;

    /**
     * @throws DataForSeoException
     */
    public function handle(string $domain, bool $withWhois = true): ?SeoDomainProfile
    {
        $domain  = StoreSerpResult::normaliseDomain($domain);
        $profile = SeoDomainProfile::firstOrNew(['domain' => $domain]);
        $client  = DataForSeoClient::make();

        if ($domain === '' || !$client) {
            return $profile->exists ? $profile : null;
        }

        if (self::isDue($profile->technologies_date, self::TECHNOLOGIES_FRESH_DAYS)) {
            $result = Arr::first($client->live('domain_analytics/technologies/domain_technologies/live', ['target' => $domain])) ?? [];

            // Null when DataForSEO has not seen the site: kept as no data, not fetched again until due
            $profile->technologies      = Arr::get($result, 'technologies');
            $profile->technologies_date = today();
        }

        if ($withWhois && self::isDue($profile->whois_date, self::WHOIS_FRESH_DAYS)) {
            $result = Arr::first($client->live('domain_analytics/whois/overview/live', ['filters' => [['domain', '=', $domain]], 'limit' => 1])) ?? [];
            $whois  = Arr::get($result, 'items.0') ?? [];
            $date   = fn (string $key) => Arr::get($whois, $key) ? Carbon::parse(Arr::get($whois, $key)) : null;

            $profile->registrar        = Arr::get($whois, 'registrar');
            $profile->registered_at    = $date('created_datetime');
            $profile->expires_at       = $date('expiration_datetime');
            $profile->whois_changed_at = $date('changed_datetime');
            $profile->whois_date       = today();
        }

        try {
            $profile->save();
        } catch (UniqueConstraintViolationException) {
            SeoDomainProfile::where('domain', $domain)->update(Arr::except($profile->getDirty(), ['domain', 'created_at']));
            $profile = SeoDomainProfile::where('domain', $domain)->first();
        }

        return $profile;
    }

    public static function isDue(?Carbon $date, int $freshDays): bool
    {
        return $date === null || $date->lt(today()->subDays($freshDays - 1));
    }
}
