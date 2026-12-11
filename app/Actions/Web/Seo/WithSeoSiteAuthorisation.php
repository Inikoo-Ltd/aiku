<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Models\Web\SeoSite;
use Lorisleiva\Actions\ActionRequest;

/**
 * SEO is a group tool of the SEO team (INI-708): an action on an SEO site, internal or external, is
 * allowed to the group SEO team, not per shop.
 */
trait WithSeoSiteAuthorisation
{
    use WithShopPpcPermissions;

    protected SeoSite $site;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->canViewGroupSeo($request->user());
    }
}
