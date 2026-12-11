<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('bank_payee_tax_ids', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('organisation_id');
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->string('tax_id')->comment('country code, colon, then the VAT or tax number in upper case letters and digits');
            $table->unsignedBigInteger('bank_payee_id')->index();
            $table->foreign('bank_payee_id')->references('id')->on('bank_payees')->cascadeOnDelete();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'tax_id']);
        });

        Schema::table('received_e_invoices', function (Blueprint $table) {
            $table->string('supplier_tax_id')->nullable()->index()->comment('supplier VAT or tax number normalised as bank_payee_tax_ids.tax_id');
            $table->unsignedBigInteger('bank_payee_id')->nullable()->index();
            $table->foreign('bank_payee_id')->references('id')->on('bank_payees')->nullOnDelete();
            $table->unsignedBigInteger('duplicate_of_id')->nullable()->index()->comment('another copy of the same document (same supplier, number and type): only the first is counted');
            $table->foreign('duplicate_of_id')->references('id')->on('received_e_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('received_e_invoices', function (Blueprint $table) {
            $table->dropForeign(['duplicate_of_id']);
            $table->dropForeign(['bank_payee_id']);
            $table->dropColumn(['supplier_tax_id', 'bank_payee_id', 'duplicate_of_id']);
        });

        Schema::dropIfExists('bank_payee_tax_ids');
    }
};
