<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->date('monthly_commission_from')->nullable();
        });

        Schema::table('agent_monthly_invoices', function (Blueprint $table) {
            $table->dropUnique(['agent_id', 'type', 'month', 'organisation_id']);
            $table->index(['agent_id', 'type', 'month']);
            $table->unique(['agent_id', 'reference']);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('agent_monthly_invoice_id')->nullable()->index();
            $table->foreign('agent_monthly_invoice_id')->references('id')->on('agent_monthly_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['agent_monthly_invoice_id']);
            $table->dropColumn('agent_monthly_invoice_id');
        });

        Schema::table('agent_monthly_invoices', function (Blueprint $table) {
            $table->dropUnique(['agent_id', 'reference']);
            $table->dropIndex(['agent_id', 'type', 'month']);
            $table->unique(['agent_id', 'type', 'month', 'organisation_id']);
        });

        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn('monthly_commission_from');
        });
    }
};
