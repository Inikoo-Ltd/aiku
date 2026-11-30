<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Random numbers, never worked out from the name: a name cannot be tried against them. Read only logins see bank
     * lines through the view, where anything not plainly money received hides who was paid.
     */
    public function up(): void
    {
        Schema::create('bank_payee_aliases', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->string('payee_key');
            $table->unsignedBigInteger('number')->default(DB::raw('(floor(random() * 900000000) + 100000000)::bigint'))->unique();
            $table->unique(['group_id', 'payee_key']);
        });

        DB::statement("insert into bank_payee_aliases (group_id, payee_key)
            select distinct group_id, payee_key from bank_transactions where payee_key is not null order by group_id, payee_key
            on conflict do nothing");

        $incoming = fn (string $column) => "case when bank_transactions.direction = 'in' then bank_transactions.$column end as $column";

        DB::statement("create view bank_transactions_masked with (security_barrier = true) as
            select
                bank_transactions.id, bank_transactions.group_id, bank_transactions.organisation_id, bank_transactions.bank_connection_id,
                bank_transactions.provider_type, bank_transactions.direction, bank_transactions.amount, bank_transactions.fee_amount,
                bank_transactions.currency_id, bank_transactions.status, bank_transactions.booked_at, bank_transactions.created_at,
                bank_transactions.updated_at, bank_transactions.provider_updated_at, bank_transactions.match_state, bank_transactions.matched_at,
                bank_transactions.payment_id, bank_transactions.bank_fee_payment_id, bank_transactions.out_category,
                case
                    when bank_transactions.direction = 'in' then bank_transactions.counterparty_name
                    else concat_ws(' ', case when bank_transactions.out_category = 'staff' then 'Employee' else 'Payee' end, bank_payee_aliases.number::text)
                end as counterparty,
                bank_payees.source as payee_source,
                {$incoming('order_id')}, {$incoming('provider_transaction_id')}, {$incoming('account_reference')},
                {$incoming('counterparty_account')}, {$incoming('reference')}, {$incoming('description')},
                {$incoming('data')}, {$incoming('match_data')}, {$incoming('staff_hint')}
            from bank_transactions
            left join bank_payee_aliases on bank_payee_aliases.group_id = bank_transactions.group_id and bank_payee_aliases.payee_key = bank_transactions.payee_key
            left join bank_payees on bank_payees.group_id = bank_transactions.group_id and bank_payees.key = bank_transactions.payee_key");
    }

    public function down(): void
    {
        DB::statement('drop view if exists bank_transactions_masked');
        Schema::dropIfExists('bank_payee_aliases');
    }
};
