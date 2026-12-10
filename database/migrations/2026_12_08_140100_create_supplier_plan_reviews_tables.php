<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanVersionStateEnum;
use App\Stubs\Migrations\HasGroupOrganisationRelationship;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    use HasGroupOrganisationRelationship;

    public function up(): void
    {
        Schema::create('supplier_plan_reviews', function (Blueprint $table) {
            $table->increments('id');
            $table = $this->groupOrgRelationship($table);

            $table->unsignedInteger('supplier_id')->index();
            $table->foreign('supplier_id')->references('id')->on('suppliers');
            $table->unsignedInteger('org_supplier_id')->unique();
            $table->foreign('org_supplier_id')->references('id')->on('org_suppliers');

            $table->string('state')->default(SupplierPlanReviewStateEnum::NOT_REQUESTED->value)->index();
            $table->dateTimeTz('requested_at')->nullable();
            $table->date('respond_by')->nullable()->comment('when the supplier asked for an answer');
            $table->text('request_note')->nullable()->comment('what the supplier wrote with its request');
            $table->unsignedInteger('supplier_share_link_id')->nullable();
            $table->foreign('supplier_share_link_id')->references('id')->on('supplier_share_links')->nullOnDelete();
            $table->unsignedInteger('supplier_portal_contact_id')->nullable();
            $table->foreign('supplier_portal_contact_id')->references('id')->on('supplier_portal_contacts')->nullOnDelete();

            $table->unsignedInteger('published_version_id')->nullable();
            $table->jsonb('data')->default('{}');
            $table->timestampsTz();
            $table->index(['organisation_id', 'state']);
        });

        Schema::create('supplier_plan_versions', function (Blueprint $table) {
            $table->increments('id');
            $table = $this->groupOrgRelationship($table);

            $table->unsignedInteger('supplier_plan_review_id')->index();
            $table->foreign('supplier_plan_review_id')->references('id')->on('supplier_plan_reviews')->cascadeOnDelete();
            $table->unsignedInteger('org_supplier_id')->index();
            $table->foreign('org_supplier_id')->references('id')->on('org_suppliers');
            $table->unsignedSmallInteger('number');
            $table->string('state')->default(SupplierPlanVersionStateEnum::DRAFT->value)->index();
            $table->string('decision')->comment('reviewed or deferred');
            $table->text('supplier_message')->nullable()->comment('what the supplier reads');
            $table->text('internal_note')->nullable()->comment('never shown to the supplier');
            $table->date('next_review_on')->nullable();
            $table->jsonb('assumptions')->comment('the plan settings the system estimate was worked out with');

            $table->unsignedInteger('created_by_user_id')->nullable();
            $table->foreign('created_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('published_by_user_id')->nullable();
            $table->foreign('published_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->dateTimeTz('published_at')->nullable();
            $table->dateTimeTz('superseded_at')->nullable();
            $table->timestampsTz();
            $table->unique(['supplier_plan_review_id', 'number']);
        });

        Schema::table('supplier_plan_reviews', function (Blueprint $table) {
            $table->foreign('published_version_id')->references('id')->on('supplier_plan_versions')->nullOnDelete();
        });

        Schema::create('supplier_plan_version_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('supplier_plan_version_id')->index();
            $table->foreign('supplier_plan_version_id')->references('id')->on('supplier_plan_versions')->cascadeOnDelete();
            $table->unsignedInteger('supplier_product_id')->index();
            $table->foreign('supplier_product_id')->references('id')->on('supplier_products');

            $table->string('estimate_status')->comment('estimate or no_order, from the system');
            $table->string('estimate_reason')->nullable();
            $table->date('estimate_order_on')->nullable();
            $table->date('estimate_order_from')->nullable();
            $table->date('estimate_order_to')->nullable();
            $table->decimal('estimate_units_low', 16, 3)->default(0);
            $table->decimal('estimate_units', 16, 3)->default(0);
            $table->decimal('estimate_units_high', 16, 3)->default(0);
            $table->jsonb('estimate_assumptions')->comment('lead time, daily usage, stock held and coming, forecast source and flags');

            $table->string('decision');
            $table->decimal('units', 16, 3)->default(0);
            $table->date('order_from')->nullable();
            $table->date('order_to')->nullable();
            $table->text('supplier_feedback')->nullable()->comment('what the supplier reads');
            $table->text('internal_note')->nullable()->comment('never shown to the supplier');
            $table->timestampsTz();
            $table->unique(['supplier_plan_version_id', 'supplier_product_id']);
        });
    }

    public function down(): void
    {
        Schema::table('supplier_plan_reviews', function (Blueprint $table) {
            $table->dropForeign(['published_version_id']);
        });
        Schema::dropIfExists('supplier_plan_version_lines');
        Schema::dropIfExists('supplier_plan_versions');
        Schema::dropIfExists('supplier_plan_reviews');
    }
};
