<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 11-10-2024, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2024
 *
*/

namespace App\Actions\Web\Webpage;

use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Web\Webpage;

class StoreWebpageHasRedirect extends OrgAction
{
    use WithActionUpdate;

    private Webpage $webpage;


    public function handle(Webpage $webpage, array $modelData): array
    {
        return $modelData;
    }

    public function action(Webpage $webpage, array $modelData): array
    {
        return $this->handle($webpage, $modelData);
    }
}
