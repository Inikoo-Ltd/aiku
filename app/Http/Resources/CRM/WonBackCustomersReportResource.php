<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\CRM;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WonBackCustomersReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug'  => $this->slug,
            'code'  => $this->code,
            'name'  => $this->name,
            'total' => (int) $this->total,
            ...collect(range(1, 12))->mapWithKeys(fn (int $month) => ["month_$month" => $this->{"month_$month"}])->all(),
        ];
    }
}
