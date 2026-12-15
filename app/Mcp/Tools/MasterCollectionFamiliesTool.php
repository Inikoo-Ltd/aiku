<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 15 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Masters\MasterCollection\AttachModelToMasterCollection;
use App\Actions\Masters\MasterCollection\DetachMasterModelFromMasterCollection;
use App\Enums\Catalogue\MasterProductCategory\MasterProductCategoryTypeEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\Catalogue\Collection;
use App\Models\Masters\MasterCollection;
use App\Models\Masters\MasterProductCategory;
use App\Models\Masters\MasterShop;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection as LaravelCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * HELP-5273. Adds and removes families of a master collection, as the master collection page does: every shop
 * collection following master items gets the change. A shop collection that does not follow master items, or a
 * shop without the family, is left as it is and the plan says so.
 */
#[Description('Shows or changes the families of a master collection (a collection shared by every shop of a master shop, e.g. Valentine\'s Day). Give the collection by code, name or the URL of its page on any shop website. Called without add or remove it lists the families in the collection in their order and the shop collections following it. With add and/or remove (family codes, any case) and no request_text it returns the plan: the families already in, those to add or remove, codes that are not families, and per shop what will change; show it to the user. To write, call again with the same add/remove and request_text, the user\'s confirmation in their own words. Added families go at the end; the rest keep their order. Every change is logged and can be reverted with ai-changes-tool. Only for users enrolled to change product families through their assistant, with master edit permission.')]
class MasterCollectionFamiliesTool extends Tool
{
    use WithMcpPermissions;
    use WithMcpChangeLog;

    public const int MAX_FAMILIES = 100;

    public function handle(Request $request): Response
    {
        $request->validate([
            'collection'   => ['required', 'string', 'max:500'],
            'master_shop'  => ['sometimes', 'string'],
            'add'          => ['sometimes', 'array', 'max:'.self::MAX_FAMILIES],
            'add.*'        => ['string'],
            'remove'       => ['sometimes', 'array', 'max:'.self::MAX_FAMILIES],
            'remove.*'     => ['string'],
            'request_text' => ['sometimes', 'string', 'max:4000'],
        ]);

        $user = $request->user();
        if (!$user?->can_use_mcp_web) {
            return Response::error('Changing collections is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page (Can change product families).');
        }
        if (!$this->userCan($request, 'masters.edit')) {
            return Response::error('Master collections are changed on the master catalogue, which needs master edit permission this user does not have. Nothing was changed.');
        }

        $masterCollection = $this->findMasterCollection($request);
        if ($masterCollection instanceof Response) {
            return $masterCollection;
        }

        $current = $masterCollection->masterFamilies()->orderBy('master_collection_has_models.id')->get(['master_product_categories.id', 'master_product_categories.code']);
        $shopCollections = $masterCollection->childrenCollections()->with('shop:id,code')->orderBy('shop_id')->get();

        $overview = [
            'master_collection' => ['code' => $masterCollection->code, 'name' => $masterCollection->name, 'master_shop' => $masterCollection->masterShop->code],
            'families'          => $current->pluck('code')->all(),
            'shop_collections'  => $shopCollections->map(fn (Collection $collection) => [
                'shop'                 => $collection->shop->code,
                'code'                 => $collection->code,
                'follows_master_items' => !$collection->not_follow_master_items,
            ])->all(),
        ];

        if (!$request->has('add') && !$request->has('remove')) {
            return Response::json([...$overview, 'note' => 'Pass add and/or remove with family codes to plan a change.']);
        }

        $add    = $this->families($masterCollection->masterShop, $request->get('add', []));
        $remove = $this->families($masterCollection->masterShop, $request->get('remove', []));

        if ($both = $add['found']->pluck('code')->intersect($remove['found']->pluck('code'))->all()) {
            return Response::error('These families are both in add and remove: '.implode(', ', $both).'. Nothing was changed.');
        }

        $currentIds = $current->pluck('id');
        $toAdd      = $add['found']->reject(fn (MasterProductCategory $family) => $currentIds->contains($family->id))->values();
        $toRemove   = $remove['found']->filter(fn (MasterProductCategory $family) => $currentIds->contains($family->id))->values();

        $plan = [
            ...$overview,
            'already_in'     => $add['found']->filter(fn (MasterProductCategory $family) => $currentIds->contains($family->id))->pluck('code')->values()->all(),
            'to_add'         => $toAdd->pluck('code')->all(),
            'to_remove'      => $toRemove->pluck('code')->all(),
            'not_in'         => $remove['found']->reject(fn (MasterProductCategory $family) => $currentIds->contains($family->id))->pluck('code')->values()->all(),
            'not_families'   => [...$add['unknown'], ...$remove['unknown']],
            'ambiguous'      => [...$add['ambiguous'], ...$remove['ambiguous']],
            'shops'          => $this->shopPlan($shopCollections, $toAdd, $toRemove),
        ];
        unset($plan['shop_collections']);

        if ($toAdd->isEmpty() && $toRemove->isEmpty()) {
            return Response::json([...$plan, 'changed' => false, 'note' => 'Nothing to change.']);
        }

        if (!$request->get('request_text')) {
            return Response::json([...$plan, 'changed' => false, 'note' => 'Nothing was changed. Show the user this plan, including any codes that are not families; once they confirm, call again with the same add/remove and request_text.']);
        }

        DB::transaction(fn () => $this->recordChange(
            $request,
            McpChangeTypeEnum::MASTER_COLLECTION_FAMILIES,
            'Master collection '.$masterCollection->code.' ('.$masterCollection->masterShop->code.')'
                .($toAdd->isNotEmpty() ? ' add '.$toAdd->pluck('code')->implode(', ') : '')
                .($toRemove->isNotEmpty() ? ' remove '.$toRemove->pluck('code')->implode(', ') : ''),
            ['master_collection_id' => $masterCollection->id, 'collection_ids' => $shopCollections->reject(fn (Collection $collection) => $collection->not_follow_master_items)->pluck('id')->values()->all()],
            function () use ($masterCollection, $toAdd, $toRemove) {
                foreach ($toAdd as $family) {
                    AttachModelToMasterCollection::make()->action($masterCollection, $family);
                }
                foreach ($toRemove as $family) {
                    DetachMasterModelFromMasterCollection::make()->action($masterCollection, $family);
                }
            },
            ['master_shop' => $masterCollection->masterShop->code]
        ));

        return Response::json([
            ...$plan,
            'families'      => $masterCollection->masterFamilies()->orderBy('master_collection_has_models.id')->pluck('master_product_categories.code')->all(),
            'changed'       => (bool) $this->mcpChange,
            'change_log_id' => $this->mcpChange?->id,
            'note'          => 'The collection pages refresh in the next minutes.',
        ]);
    }

    private function findMasterCollection(Request $request): MasterCollection|Response
    {
        $groupId = $request->user()->group_id;
        $given   = trim((string) $request->string('collection'));

        $query = MasterCollection::where('group_id', $groupId)
            ->where(fn ($query) => $query->whereRaw('lower(code) = ?', [Str::lower($given)])
                ->orWhereRaw('lower(slug) = ?', [Str::lower($given)])
                ->orWhereRaw('lower(name) = ?', [Str::lower($given)]));

        if ($request->has('master_shop')) {
            $masterShop = $this->masterShop($groupId, (string) $request->string('master_shop'));
            if (!$masterShop) {
                return Response::error("'{$request->string('master_shop')}' is not a master shop. Master shops: ".MasterShop::where('group_id', $groupId)->pluck('code')->implode(', ').'.');
            }
            $query->where('master_shop_id', $masterShop->id);
        }

        $found = $query->with('masterShop:id,code')->orderBy('id')->get();
        if ($found->count() > 1) {
            return Response::error("More than one master collection is called '$given': "
                .$found->map(fn (MasterCollection $masterCollection) => "{$masterCollection->code} ({$masterCollection->name}) in master shop {$masterCollection->masterShop->code}")->implode('; ')
                .'. Pass master_shop, or the URL of the collection page.');
        }

        if ($found->isEmpty() && (Str::contains($given, '/') || preg_match('/^[\w-]+(\.[\w-]+)+$/', $given))) {
            return $this->findByUrl($groupId, $given);
        }

        return $found->first() ?? Response::error("No master collection is called '$given'. Give its code, name or the URL of its page on a shop website.");
    }

    private function findByUrl(int $groupId, string $given): MasterCollection|Response
    {
        $parts = parse_url(Str::contains($given, '://') ? $given : 'https://'.$given);
        $host  = Str::lower(preg_replace('/^www\./i', '', $parts['host'] ?? ''));
        $path  = trim($parts['path'] ?? '', '/');

        $website = Website::where('group_id', $groupId)->whereRaw('lower(domain) in (?, ?)', [$host, 'www.'.$host])->first();
        if (!$website) {
            return Response::error("'$host' is not a website of this group. Nothing was changed.");
        }
        if ($path === '') {
            return Response::error('That is the home page of '.$website->domain.'; give the URL of the collection page. Nothing was changed.');
        }

        $pages = Webpage::where('website_id', $website->id)->where('model_type', 'Collection');
        $webpages = (clone $pages)->whereRaw('lower(url) = ?', [Str::lower($path)])->get();
        if ($webpages->isEmpty()) {
            $webpages = (clone $pages)->whereRaw('lower(url) = ?', [Str::lower(Str::afterLast($path, '/'))])->get();
        }
        if ($webpages->count() > 1) {
            return Response::error("More than one collection page on {$website->domain} matches /$path; give the master collection code instead. Nothing was changed.");
        }
        $webpage = $webpages->first();
        $collection = $webpage ? Collection::find($webpage->model_id) : null;
        if (!$collection) {
            return Response::error("No collection page at /$path on {$website->domain}. Nothing was changed.");
        }

        return $collection->masterCollection
            ?? Response::error("The collection {$collection->code} on {$website->domain} has no master collection: it is changed on that shop only, not with this tool. Nothing was changed.");
    }

    private function masterShop(int $groupId, string $given): ?MasterShop
    {
        $given = Str::lower($given);

        return MasterShop::where('group_id', $groupId)
            ->where(fn ($query) => $query->whereRaw('lower(slug) = ?', [$given])->orWhereRaw('lower(code) = ?', [$given]))
            ->first();
    }

    /**
     * Family codes match without case; a code two families of the master shop share in different case is ambiguous.
     *
     * @param  array<int, string>  $codes
     * @return array{found: LaravelCollection<int, MasterProductCategory>, unknown: array<int, string>, ambiguous: array<int, string>}
     */
    private function families(MasterShop $masterShop, array $codes): array
    {
        $codes = collect($codes)->map(fn ($code) => trim((string) $code))->filter()->unique(fn (string $code) => Str::lower($code))->values();

        $byCode = MasterProductCategory::where('master_shop_id', $masterShop->id)
            ->where('type', MasterProductCategoryTypeEnum::FAMILY)
            ->whereIn(DB::raw('lower(code)'), $codes->map(fn (string $code) => Str::lower($code))->all())
            ->orderBy('id')
            ->get(['id', 'code', 'master_shop_id'])
            ->groupBy(fn (MasterProductCategory $family) => Str::lower($family->code));

        $found     = collect();
        $unknown   = [];
        $ambiguous = [];
        foreach ($codes as $code) {
            $matches = $byCode->get(Str::lower($code));
            if (!$matches) {
                $unknown[] = $code;
            } elseif ($matches->count() > 1) {
                $ambiguous[] = $code.' ('.$matches->pluck('code')->implode(', ').')';
            } else {
                $found->push($matches->first());
            }
        }

        return ['found' => $found, 'unknown' => $unknown, 'ambiguous' => $ambiguous];
    }

    /**
     * What each shop collection gets, as AttachModelToMasterCollection and DetachMasterModelFromMasterCollection do it.
     *
     * @param  LaravelCollection<int, Collection>  $shopCollections
     * @param  LaravelCollection<int, MasterProductCategory>  $toAdd
     * @param  LaravelCollection<int, MasterProductCategory>  $toRemove
     */
    private function shopPlan(LaravelCollection $shopCollections, LaravelCollection $toAdd, LaravelCollection $toRemove): array
    {
        $masterFamilyIds = $toAdd->merge($toRemove)->pluck('id');
        $shopFamilies    = DB::table('product_categories')
            ->whereIn('master_product_category_id', $masterFamilyIds)
            ->whereIn('shop_id', $shopCollections->pluck('shop_id'))
            ->whereNull('deleted_at')
            ->get(['id', 'shop_id', 'master_product_category_id']);
        $inCollections = DB::table('collection_has_models')
            ->whereIn('collection_id', $shopCollections->pluck('id'))
            ->where('model_type', 'ProductCategory')
            ->whereIn('model_id', $shopFamilies->pluck('id'))
            ->get(['collection_id', 'model_id']);

        return $shopCollections->map(function (Collection $collection) use ($toAdd, $toRemove, $shopFamilies, $inCollections) {
            $shopFamily = fn (MasterProductCategory $family) => $shopFamilies->first(fn ($row) => $row->shop_id === $collection->shop_id && $row->master_product_category_id === $family->id);
            $inIt       = fn ($row) => $row && $inCollections->contains(fn ($pivot) => $pivot->collection_id === $collection->id && $pivot->model_id === $row->id);

            $row = ['shop' => $collection->shop->code, 'collection' => $collection->code];
            if ($collection->not_follow_master_items) {
                return [...$row, 'unchanged' => 'does not follow master items'];
            }

            return array_filter([
                ...$row,
                'adds'           => $toAdd->filter(fn ($family) => $shopFamily($family) && !$inIt($shopFamily($family)))->pluck('code')->values()->all(),
                'already_has'    => $toAdd->filter(fn ($family) => $inIt($shopFamily($family)))->pluck('code')->values()->all(),
                'removes'        => $toRemove->filter(fn ($family) => $inIt($shopFamily($family)))->pluck('code')->values()->all(),
                'not_in_shop'    => $toAdd->merge($toRemove)->reject(fn ($family) => $shopFamily($family))->pluck('code')->values()->all(),
            ], fn ($value) => $value !== []);
        })->values()->all();
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'collection'   => $schema->string()->description('Master collection code or name, or the URL of the collection page on a shop website, e.g. https://www.ancientwisdom.biz/valentines-day')->required(),
            'master_shop'  => $schema->string()->description('Master shop slug or code, e.g. aw; only needed when two master shops have a collection with that code or name'),
            'add'          => $schema->array()->items($schema->string())->description('Master family codes to add, any case; those already in are left as they are'),
            'remove'       => $schema->array()->items($schema->string())->description('Master family codes to take out'),
            'request_text' => $schema->string()->description('The user\'s confirmation, verbatim, kept in the change log; required to write'),
        ];
    }
}
