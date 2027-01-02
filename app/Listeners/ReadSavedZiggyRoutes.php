<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 02 Jan 2027 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2027, Raul A Perusquia Flores
 */

namespace App\Listeners;

use App\Support\SavedZiggyRoutes;

class ReadSavedZiggyRoutes
{
    public function handle(): void
    {
        SavedZiggyRoutes::read();
    }
}
