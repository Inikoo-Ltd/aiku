<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 07 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use Lorisleiva\Actions\ActionRequest;

trait WithSeoEditAuthorisation
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        // The group SEO team works on every shop's SEO from the SEO menu (INI-715)
        return $this->canEditSeo($request->user(), $this->shop) || $this->canViewGroupSeo($request->user());
    }
}
