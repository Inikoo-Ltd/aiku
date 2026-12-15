<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HELP-5246: a design section's packaging supplier becomes a real supplier, and each artwork keeps the supplier
 * product it is bought as, so labels and boxes are priced and ordered from the Design tab.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('product_development_design_sections', function (Blueprint $table) {
            $table->unsignedInteger('packaging_supplier_id')->nullable()->index();
            $table->foreign('packaging_supplier_id')->references('id')->on('suppliers')->nullOnDelete();
        });

        Schema::table('product_development_artworks', function (Blueprint $table) {
            $table->unsignedInteger('supplier_product_id')->nullable()->index();
            $table->foreign('supplier_product_id')->references('id')->on('supplier_products')->nullOnDelete();
        });

        $this->matchTypedSuppliers();
    }

    /**
     * A section whose typed supplier matches exactly one supplier of the group by code, name or company takes it.
     */
    private function matchTypedSuppliers(): void
    {
        $sections = DB::table('product_development_design_sections')
            ->join('product_developments', 'product_developments.id', 'product_development_design_sections.product_development_id')
            ->whereNotNull('product_development_design_sections.packaging_supplier')
            ->get(['product_development_design_sections.id', 'product_development_design_sections.packaging_supplier', 'product_developments.group_id']);

        foreach ($sections as $section) {
            $typed     = mb_strtolower(trim($section->packaging_supplier));
            $suppliers = DB::table('suppliers')
                ->where('group_id', $section->group_id)
                ->whereNull('deleted_at')
                ->where(fn ($query) => $query
                    ->whereRaw('lower(code) = ?', [$typed])
                    ->orWhereRaw('lower(name) = ?', [$typed])
                    ->orWhereRaw('lower(company_name) = ?', [$typed]))
                ->limit(2)
                ->pluck('id');

            if ($suppliers->count() === 1) {
                DB::table('product_development_design_sections')->where('id', $section->id)->update(['packaging_supplier_id' => $suppliers->first()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('product_development_artworks', function (Blueprint $table) {
            $table->dropForeign(['supplier_product_id']);
            $table->dropColumn('supplier_product_id');
        });

        Schema::table('product_development_design_sections', function (Blueprint $table) {
            $table->dropForeign(['packaging_supplier_id']);
            $table->dropColumn('packaging_supplier_id');
        });
    }
};
