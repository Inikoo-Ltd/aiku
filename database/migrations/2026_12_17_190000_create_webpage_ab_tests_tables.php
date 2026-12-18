<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('webpage_ab_tests', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('group_id')->index();
            $table->foreign('group_id')->references('id')->on('groups');
            $table->unsignedSmallInteger('organisation_id')->index();
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->unsignedSmallInteger('shop_id')->index();
            $table->foreign('shop_id')->references('id')->on('shops');
            $table->unsignedSmallInteger('website_id')->index();
            $table->foreign('website_id')->references('id')->on('websites');
            $table->unsignedInteger('webpage_id')->index();
            $table->foreign('webpage_id')->references('id')->on('webpages')->cascadeOnDelete();
            $table->string('name');
            $table->string('state')->default('draft')->index();
            $table->string('device_scope')->default('all');
            $table->unsignedSmallInteger('minimum_days')->default(28);
            $table->unsignedInteger('minimum_new_visitors_per_variant')->default(500);
            $table->unsignedBigInteger('winner_variant_id')->nullable();
            $table->dateTimeTz('started_at')->nullable();
            $table->dateTimeTz('stopped_at')->nullable();
            $table->jsonb('data')->default('{}');
            $table->timestampsTz();
        });

        Schema::create('webpage_ab_test_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('webpage_ab_test_id');
            $table->foreign('webpage_ab_test_id')->references('id')->on('webpage_ab_tests')->cascadeOnDelete();
            $table->string('code', 1);
            $table->string('label');
            $table->boolean('is_control')->default(false);
            $table->unsignedSmallInteger('traffic_percent');
            $table->unsignedInteger('source_webpage_id')->nullable()->index();
            $table->foreign('source_webpage_id')->references('id')->on('webpages')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['webpage_ab_test_id', 'code']);
        });

        Schema::table('webpage_ab_tests', function (Blueprint $table) {
            $table->foreign('winner_variant_id')->references('id')->on('webpage_ab_test_variants')->nullOnDelete();
        });

        Schema::create('webpage_ab_test_exposures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('webpage_ab_test_id');
            $table->foreign('webpage_ab_test_id')->references('id')->on('webpage_ab_tests')->cascadeOnDelete();
            $table->unsignedBigInteger('webpage_ab_test_variant_id')->index();
            $table->foreign('webpage_ab_test_variant_id')->references('id')->on('webpage_ab_test_variants')->cascadeOnDelete();
            $table->uuid('visitor_uuid');
            $table->unsignedBigInteger('website_visitor_id')->nullable()->index();
            $table->foreign('website_visitor_id')->references('id')->on('website_visitors')->nullOnDelete();
            $table->unsignedInteger('web_user_id')->nullable()->index();
            $table->foreign('web_user_id')->references('id')->on('web_users')->nullOnDelete();
            $table->string('device_class', 8);
            $table->boolean('is_new_visitor')->default(true);
            $table->unsignedInteger('number_clicks')->default(0);
            $table->jsonb('clicks')->default('{}');
            $table->dateTimeTz('first_exposed_at');
            $table->timestampsTz();
            $table->unique(['webpage_ab_test_id', 'visitor_uuid']);
            $table->index(['visitor_uuid']);
        });

        Schema::table('web_vital_samples', function (Blueprint $table) {
            $table->unsignedBigInteger('webpage_ab_test_variant_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('web_vital_samples', function (Blueprint $table) {
            $table->dropColumn('webpage_ab_test_variant_id');
        });
        Schema::dropIfExists('webpage_ab_test_exposures');
        Schema::table('webpage_ab_tests', function (Blueprint $table) {
            $table->dropForeign(['winner_variant_id']);
        });
        Schema::dropIfExists('webpage_ab_test_variants');
        Schema::dropIfExists('webpage_ab_tests');
    }
};
