<?php

/*
 * Author: Eka Yudinata
 * Created: Tue, 29 Dec 2026
 * Copyright (c) 2026, Eka Yudinata
 */

namespace App\Actions\Catalogue\Product\UI;

use App\Enums\UI\Catalogue\ProductTabsEnum;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The product setting page became the Edit Page tab of the product (HELP-5395). Staff tasks and
 * bookmarks still hold the old address, whose ?tab= named the section to open.
 */
class RedirectProductSettingToEditPage
{
    use AsAction;

    private const array SECTIONS = [
        'seo_review' => 'seo_review',
        'validation' => 'webmaster_validation',
        'issues'     => 'issues',
    ];

    public function asController(ActionRequest $request): RedirectResponse
    {
        return redirect()->route('grp.org.shops.show.catalogue.products.all_products.show', [
            ...$request->route()->originalParameters(),
            'tab'     => ProductTabsEnum::EDIT_PAGE->value,
            'section' => Arr::get(self::SECTIONS, $request->string('tab')->toString(), 'page_setting'),
        ]);
    }
}
