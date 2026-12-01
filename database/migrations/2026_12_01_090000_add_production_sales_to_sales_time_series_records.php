<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    private const array CURRENCY_COLUMNS = ['sales_org_currency_production', 'sales_grp_currency_production'];

    private array $tables = [
        'shop_time_series_records'             => ['sales_production', ...self::CURRENCY_COLUMNS],
        'invoice_category_time_series_records' => ['sales_production', ...self::CURRENCY_COLUMNS],
        'platform_time_series_records'         => ['sales_production', ...self::CURRENCY_COLUMNS],
        'brand_time_series_records'            => ['sales_production', ...self::CURRENCY_COLUMNS],
        'sales_channel_time_series_records'    => ['sales_production', ...self::CURRENCY_COLUMNS],
        'organisation_time_series_records'     => self::CURRENCY_COLUMNS,
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName => $salesColumns) {
            Schema::table($tableName, function (Blueprint $table) use ($salesColumns) {
                foreach ($salesColumns as $column) {
                    $table->decimal($column, 16)->default(0);
                }
                $table->unsignedInteger('invoices_production')->default(0);
                $table->unsignedInteger('refunds_production')->default(0);
            });
        }

        $this->setOwnProduction('Aroma', ['all' => true]);

        $teaBrandId = DB::table('brands')->where('slug', 'mandala-leaves')->value('id');
        if ($teaBrandId) {
            $this->setOwnProduction('ES', ['brand_ids' => [(int) $teaBrandId]]);
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName => $salesColumns) {
            Schema::table($tableName, function (Blueprint $table) use ($salesColumns) {
                $table->dropColumn([...$salesColumns, 'invoices_production', 'refunds_production']);
            });
        }

        DB::table('organisations')->whereIn('code', ['Aroma', 'ES'])->update(['settings' => DB::raw("settings #- '{sales,own_production}'")]);
    }

    private function setOwnProduction(string $organisationCode, array $ownProduction): void
    {
        DB::update(
            "update organisations
            set settings = settings || jsonb_build_object('sales', coalesce(settings->'sales', '{}'::jsonb) || jsonb_build_object('own_production', ?::jsonb))
            where code = ? and jsonb_typeof(settings) = 'object'",
            [json_encode($ownProduction), $organisationCode]
        );
    }
};
