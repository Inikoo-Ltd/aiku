<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('leave_approvers', function (Blueprint $table) {
            $table->string('department')->nullable()->comment('EmployeeDepartmentEnum; null = every department');
        });
    }

    public function down(): void
    {
        Schema::table('leave_approvers', function (Blueprint $table) {
            $table->dropColumn('department');
        });
    }
};
