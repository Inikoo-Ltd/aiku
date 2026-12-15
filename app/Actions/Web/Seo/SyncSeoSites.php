<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Enums\Web\Seo\SeoSiteStatusEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Models\SysAdmin\Group;
use App\Models\Web\SeoSite;
use App\Models\Web\Website;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Keeps one Internal SEO site per Aiku website, plus the group domains that are not Aiku websites,
 * so links between our own sites are never counted as external (INI-677).
 */
class SyncSeoSites
{
    use AsAction;

    /** Group businesses whose websites are not in Aiku; their links to AW sites are our own. */
    public const array GROUP_DOMAINS = [
        'hatinest.co.uk',
        'eazycolours.co.uk',
        'holland-pearse.com',
        'emmyjaneboutique.com',
    ];

    /** Country and language of the group domains outside Aiku, all British businesses. */
    public const array GROUP_DOMAINS_MARKET = ['GB', 'en'];

    public string $commandSignature = 'seo:sync_sites';

    public string $commandDescription = 'Create or update the Internal SEO sites from Aiku websites and the group domains';

    public function handle(): int
    {
        $synced = 0;

        Website::with('shop.country', 'shop.language')
            ->orderByRaw('state = ? desc', [WebsiteStateEnum::LIVE->value])
            ->orderBy('id')
            ->each(function (Website $website) use (&$synced) {
                try {
                    $synced += (int) (bool) $this->syncWebsite($website);
                } catch (UniqueConstraintViolationException $e) {
                    report($e);
                }
            });

        SeoSite::where('ownership', SeoSiteOwnershipEnum::INTERNAL)
            ->where('status', SeoSiteStatusEnum::ACTIVE)
            ->whereNotNull('website_id')
            ->whereDoesntHave('website')
            ->update(['status' => SeoSiteStatusEnum::INACTIVE]);

        $group = Group::orderBy('id')->first();

        foreach ($group ? self::GROUP_DOMAINS : [] as $domain) {
            $this->syncGroupDomain($group, $domain);
            $synced++;
        }

        return $synced;
    }

    /**
     * A group domain outside Aiku is one internal SEO site in its market. When the same domain was
     * also added as an external site, that site, which holds the audits, becomes the internal one.
     */
    public function syncGroupDomain(Group $group, string $domain): SeoSite
    {
        [$countryCode, $languageCode] = self::GROUP_DOMAINS_MARKET;

        $sites    = SeoSite::where('group_id', $group->id)->where('domain', $domain)->whereNull('website_id')->orderBy('id')->get();
        $site     = $sites->firstWhere('country_code', $countryCode) ?? $sites->first() ?? new SeoSite(['brand_terms' => self::brandTerms($domain)]);
        $leftover = $sites->reject(fn (SeoSite $other) => $other->is($site));

        foreach ($leftover as $other) {
            $this->moveSeoSiteData($other, $site);
            $other->delete();
        }

        $site->fill([
            'group_id'      => $group->id,
            'domain'        => $domain,
            'ownership'     => SeoSiteOwnershipEnum::INTERNAL,
            'status'        => SeoSiteStatusEnum::ACTIVE,
            'plan'          => null,
            'country_code'  => $countryCode,
            'language_code' => $languageCode,
        ])->save();

        return $site;
    }

    private function moveSeoSiteData(SeoSite $from, SeoSite $to): void
    {
        $tables = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('column_name', 'seo_site_id')
            ->pluck('table_name');

        foreach ($tables as $table) {
            DB::table($table)->where('seo_site_id', $from->id)->update(['seo_site_id' => $to->id]);
        }
    }

    /**
     * The Internal SEO site of a website; null when its domain already belongs to another website.
     */
    public function syncWebsite(Website $website): ?SeoSite
    {
        $domain      = StoreSerpResult::normaliseDomain($website->domain);
        $countryCode = $website->shop?->country?->code;

        $site = SeoSite::where('website_id', $website->id)->first()
            ?? SeoSite::where('group_id', $website->group_id)->where('domain', $domain)->where('country_code', $countryCode)->first()
            ?? new SeoSite(['brand_terms' => self::brandTerms($domain)]);

        if ($site->website_id && $site->website_id !== $website->id) {
            return null;
        }

        $site->fill([
            'group_id'      => $website->group_id,
            'domain'        => $domain,
            'ownership'     => SeoSiteOwnershipEnum::INTERNAL,
            'status'        => $website->state === WebsiteStateEnum::LIVE ? SeoSiteStatusEnum::ACTIVE : SeoSiteStatusEnum::INACTIVE,
            'country_code'  => $countryCode,
            'language_code' => $website->shop?->language?->code ? strtolower($website->shop->language->code) : null,
            'website_id'    => $website->id,
            'shop_id'       => $website->shop_id,
        ])->save();

        return $site;
    }

    /**
     * Brand terms guessed from the domain name (awgifts.sk → awgifts; aw-dropship.eu → aw-dropship, aw dropship).
     *
     * @return array<int, string>
     */
    public static function brandTerms(string $domain): array
    {
        $name = Str::before(StoreSerpResult::normaliseDomain($domain), '.');

        return $name === '' ? [] : array_values(array_unique([$name, str_replace('-', ' ', $name)]));
    }

    public function asCommand(Command $command): int
    {
        $command->line($this->handle().' SEO sites synced');

        return 0;
    }
}
