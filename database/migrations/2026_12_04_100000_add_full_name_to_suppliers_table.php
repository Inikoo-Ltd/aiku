<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 18:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * suppliers.name is the nickname when staff set one, so screens showing it lost the supplier's real
 * name and screens showing the company name lost the nickname. full_name is both, "Official name
 * (Nickname)", derived in the database so every staff list and page reads the same thing.
 */
return new class () extends Migration {
    private const string OFFICIAL_NAME = "coalesce(nullif(company_name, ''), nullif(contact_name, ''), name)";

    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('full_name', 600)->nullable()->storedAs(
                'case when lower(trim(name)) is distinct from lower(trim('.self::OFFICIAL_NAME.')) then '.self::OFFICIAL_NAME." || ' (' || name || ')' else name end"
            );
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('full_name');
        });
    }
};
