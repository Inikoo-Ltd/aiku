<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Box\UI;

use App\Models\Dispatching\Box;
use Illuminate\Support\Str;

class BoxFormFields
{
    /**
     * Width, depth and height in the order the parcel windows read them: length × width × height.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function fields(?Box $box = null): array
    {
        return [
            'name'   => [
                'type'     => 'input',
                'label'    => __('Name'),
                'required' => true,
                'value'    => $box?->name ?? '',
            ],
            'width'  => [
                'type'     => 'input_number',
                'label'    => __('Length (cm)'),
                'required' => true,
                'value'    => $box?->width,
            ],
            'depth'  => [
                'type'     => 'input_number',
                'label'    => __('Width (cm)'),
                'required' => true,
                'value'    => $box?->depth,
            ],
            'height' => [
                'type'     => 'input_number',
                'label'    => __('Height (cm)'),
                'required' => true,
                'value'    => $box?->height,
            ],
            'stock'  => [
                'type'     => 'input_number',
                'label'    => __('Stock'),
                'value'    => $box?->stock ?? 0,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function validationAttributes(): array
    {
        return array_map(
            fn (array $field) => Str::lower(trim(preg_replace('/[(（].*$/u', '', $field['label']))),
            self::fields()
        );
    }
}
