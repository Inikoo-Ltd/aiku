<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Box;

use App\Models\Dispatching\Box;
use App\Models\SysAdmin\Organisation;

class GetParcelPresets
{
    /**
     * HELP-5354. The organisation's boxes, as the Preset size list of the parcel windows; empty when it has none.
     *
     * @return array<int, array{label: string, weight: null, dimensions: array{int, int, int}}>
     */
    public static function options(Organisation $organisation): array
    {
        return Box::where('organisation_id', $organisation->id)
            ->orderBy('name')
            ->get(['name', 'width', 'depth', 'height'])
            ->map(fn (Box $box) => [
                'label'      => $box->name,
                'weight'     => null,
                'dimensions' => [$box->width, $box->depth, $box->height],
            ])
            ->all();
    }
}
