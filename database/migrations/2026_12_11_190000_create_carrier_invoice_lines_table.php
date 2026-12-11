<?php

/*
 * Author: Raul Perusquia
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('carrier_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('organisation_id');
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->unsignedBigInteger('received_e_invoice_id')->nullable()->index()->comment('the detail PDF it was read from');
            $table->foreign('received_e_invoice_id')->references('id')->on('received_e_invoices')->nullOnDelete();
            $table->string('carrier', 16);
            $table->string('invoice_number', 32);
            $table->string('kind', 16)->comment('shipment: an expedition we sent, billed; inbound: one sent to us, billed; claim: money the carrier paid back for one');
            $table->unsignedSmallInteger('position');
            $table->string('agency', 8)->nullable()->comment('carrier agency that billed the expedition; another than ours means a parcel sent to us');
            $table->string('expedition', 16)->index();
            $table->string('albaran', 16)->nullable();
            $table->string('department', 64)->nullable()->comment('reference printed by the carrier, as typed when the label was made outside Aiku');
            $table->date('sent_on')->nullable();
            $table->unsignedSmallInteger('parcels')->nullable();
            $table->decimal('kg', 10, 1)->nullable();
            $table->decimal('amount', 12, 2)->comment('net of VAT, in the invoice currency');
            $table->unsignedBigInteger('shipment_id')->nullable()->index();
            $table->foreign('shipment_id')->references('id')->on('shipments')->nullOnDelete();
            $table->string('matched_by', 16)->nullable()->comment('expedition, albaran, tracking or order');
            $table->timestampsTz();
            $table->unique(['organisation_id', 'carrier', 'invoice_number', 'position']);
            $table->index(['organisation_id', 'invoice_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carrier_invoice_lines');
    }
};
