<?php

/*
 * Author: Raul Perusquia
 * Created: Fri, 25 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('fetch_stacks');
        Schema::dropIfExists('delivery_note_stats');
    }

    public function down(): void
    {
    }
};
