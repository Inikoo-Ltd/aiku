<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 21 Dec 2026 23:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Spatie\Sluggable\Actions\GenerateSlugAction;
use Spatie\Sluggable\SlugOptions;

/**
 * laravel-sluggable 6 looks for a free slug with one "slug like 'x-%'" query. Our slug columns are
 * collated und_ns, which no index serves for a prefix, so on orders or invoices that query reads
 * the whole table for every new record. This keeps what version 3 did: one indexed lookup per
 * candidate, and the same numbers. Set in config/sluggable.php for every model.
 */
class GenerateSlugWithIndexLookups extends GenerateSlugAction
{
    public function makeUnique(string $slug, Model $model, SlugOptions $options): string
    {
        return $this->makeUniqueIterative($slug, $model, $options);
    }
}
