<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('stock_delivery_claims', function (Blueprint $table) {
            $table->unsignedInteger('replacement_delivery_note_id')->nullable()->index()
                ->comment('intercompany: replacement delivery note the partner sends for this claim');
            $table->foreign('replacement_delivery_note_id')->references('id')->on('delivery_notes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_delivery_claims', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replacement_delivery_note_id');
        });
    }
};
