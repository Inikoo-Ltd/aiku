<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 19 Nov 2024 11:08:59 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\WithDispatchedEmailArchiveRead;
use App\InertiaTable\InertiaTable;
use App\Models\Comms\DispatchedEmail;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Ordering\Order;
use App\Models\Procurement\PurchaseOrder;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class IndexDispatchedEmailsInOrder extends OrgAction
{
    use WithDispatchedEmailArchiveRead;

    public function handle(Order|PurchaseOrder|DeliveryNote $parent, $prefix = null): LengthAwarePaginator
    {

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $connection = $this->dispatchedEmailReadConnection('model_has_dispatched_emails', [
            'model_type' => class_basename($parent),
            'model_id'   => $parent->id,
        ]);

        $queryBuilder = QueryBuilder::for(DispatchedEmail::on($connection));
        $queryBuilder->join('model_has_dispatched_emails', function ($join) use ($parent) {
            $join->on('dispatched_emails.id', '=', 'model_has_dispatched_emails.dispatched_email_id')
                ->where('model_has_dispatched_emails.model_type', '=', class_basename($parent))
                ->where('model_has_dispatched_emails.model_id', '=', $parent->id);
        })
            ->leftJoin('email_addresses', 'dispatched_emails.email_address_id', '=', 'email_addresses.id')
            ->leftJoin('email_copies', 'dispatched_emails.id', '=', 'email_copies.dispatched_email_id');

        return $queryBuilder
            ->defaultSort('-sent_at')
            ->select([
                'dispatched_emails.id',
                'dispatched_emails.state',
                'dispatched_emails.mask_as_spam',
                'dispatched_emails.number_email_tracking_events',
                'dispatched_emails.sent_at as sent_at',
                'dispatched_emails.number_reads',
                'dispatched_emails.number_clicks',
                'email_addresses.email as email_address',
                'email_copies.subject as subject',
                'email_copies.body as body_preview',
                'email_copies.is_body_encoded',
                'dispatched_emails.outbox_id',
                DB::raw("dispatched_emails.data->>'email_type' as email_type"),
            ])
            ->allowedSorts(['number_email_tracking_events', 'sent_at', 'number_reads', 'mask_as_spam', 'number_clicks', 'email_addresses.email_address'])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure($prefix = null): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix . 'Page');
            }
            $table->column(key: 'type', label: '', canBeHidden: false, type: 'icon');
            $table->column(key: 'state', label: __('State'), canBeHidden: false, type: 'icon');
            $table->column(key: 'subject', label: __('Subject'), canBeHidden: false, sortable: true);
            $table->column(key: 'email_address', label: __('Email'), canBeHidden: false, sortable: true);
            $table->column(key: 'sent_at', label: __('Sent Date'), canBeHidden: false, sortable: true);
            $table->column(key: 'number_email_tracking_events', label: __('Events'), canBeHidden: false, sortable: true);
            $table->column(key: 'number_reads', label: __('Reads'), canBeHidden: false, sortable: true)
                ->column(key: 'number_clicks', label: __('clicks'), canBeHidden: false, sortable: true);
            $table->defaultSort('-sent_at');
        };
    }
}
