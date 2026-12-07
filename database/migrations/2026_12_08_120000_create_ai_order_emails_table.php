<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('ai_order_emails', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('shop_id');
            $table->foreign('shop_id')->references('id')->on('shops');
            $table->unsignedInteger('fulfilment_customer_id')->index();
            $table->foreign('fulfilment_customer_id')->references('id')->on('fulfilment_customers');
            $table->string('gmail_message_id')->unique();
            $table->string('gmail_thread_id')->index();
            $table->boolean('is_first_in_thread');
            $table->string('from')->nullable();
            $table->string('subject')->nullable();
            $table->text('body');
            $table->jsonb('files');
            $table->timestampTz('received_at')->nullable();
            $table->string('state')->index();
            $table->unsignedInteger('pallet_return_id')->nullable();
            $table->foreign('pallet_return_id')->references('id')->on('pallet_returns')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_order_emails');
    }
};
