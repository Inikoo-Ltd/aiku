<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Models\Accounting\Invoice;
use App\Models\Accounting\InvoiceTransaction;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SendNoBareRecords
{
    public const string STAFF = 'staff';

    private const array STAFF_ONLY_NOTES = [
        'internal_notes',
        'warehouse_internal_notes',
        'private_warehouse_note',
        'deleted_note',
    ];

    private const array STAFF_ONLY_FIGURES = [
        Order::class              => ['commission_amount', 'profit_amount', 'margin', 'payment_data'],
        Transaction::class        => ['commission_amount', 'profit_amount', 'margin'],
        Invoice::class            => ['commission_amount', 'profit_amount', 'margin', 'payment_data'],
        InvoiceTransaction::class => ['commission_amount', 'profit_amount', 'margin'],
    ];

    public function handle(Request $request, Closure $next, ?string $audience = null): Response
    {
        $response      = $next($request);
        $isInertiaSave = $request->hasHeader('X-Inertia') && !$request->isMethodSafe();

        if (!$response instanceof JsonResponse || ($audience === self::STAFF && !$isInertiaSave) || !$this->isBareRecord($response)) {
            return $response;
        }

        if ($isInertiaSave) {
            return redirect()->back(303);
        }

        $records = $response->getOriginalContent();

        return $response->setData(
            $records instanceof Collection
                ? $records->map(fn (Model $record) => $this->attributesWithoutStaffOnlyColumns($record))->all()
                : $this->attributesWithoutStaffOnlyColumns($records)
        );
    }

    private function isBareRecord(JsonResponse $response): bool
    {
        $original = $response->getOriginalContent();

        return ($original instanceof Model || $original instanceof Collection)
            && $original->toJson($response->getEncodingOptions()) === $response->getContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function attributesWithoutStaffOnlyColumns(Model $record): array
    {
        return $record->withoutRelations()->makeHidden([
            ...self::STAFF_ONLY_NOTES,
            ...(self::STAFF_ONLY_FIGURES[$record::class] ?? []),
        ])->attributesToArray();
    }
}
