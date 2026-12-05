<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 10 Aug 2026 00:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrder\Search;

use Lorisleiva\Actions\Concerns\AsObject;

class GetPurchaseOrderSearchSchema
{
    use AsObject;

    /**
     * What the supplier portal may search by: everything but the description, which the supplier never reads.
     */
    public const string SUPPLIER_QUERY_BY = 'reference,parent_code,parent_name,agent_order_reference';

    public function handle(): array
    {
        return [
            'collection-schema' => [
                'fields'                => [
                    [
                        'name' => 'id',
                        'type' => 'string',
                    ],
                    [
                        'name' => 'organisation_id',
                        'type' => 'int32',
                    ],
                    [
                        'name' => 'state',
                        'type' => 'string',
                    ],
                    [
                        'name' => 'reference',
                        'type' => 'string',
                    ],
                    [
                        'name' => 'slug',
                        'type' => 'string',
                    ],
                    [
                        'name' => 'parent_code',
                        'type' => 'string',
                    ],
                    [
                        'name' => 'parent_name',
                        'type' => 'string',
                    ],
                    [
                        'name'     => 'agent_order_reference',
                        'type'     => 'string',
                        'optional' => true,
                    ],
                    [
                        'name'     => 'description',
                        'type'     => 'string',
                        'optional' => true,
                    ],
                    [
                        'name' => 'created_at',
                        'type' => 'int64',
                    ],
                    [
                        'name'     => 'agent_id',
                        'type'     => 'int64',
                        'optional' => true,
                    ],
                    [
                        'name'     => 'supplier_id',
                        'type'     => 'int64',
                        'optional' => true,
                    ],
                    [
                        'name'     => '__soft_deleted',
                        'type'     => 'int32',
                        'optional' => true,
                    ],
                ],
                'default_sorting_field' => 'created_at',
            ],
            'search-parameters' => [
                'query_by' => 'reference,parent_code,parent_name,agent_order_reference,description'
            ],
        ];
    }
}
