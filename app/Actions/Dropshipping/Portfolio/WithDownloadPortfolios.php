<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 08-05-2025, Bali, Indonesia
 * GitHub: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Dropshipping\Portfolio;

use App\Actions\Catalogue\Product\GetProductsSafetyData;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Exports\Catalogue\ProductsExport;
use App\Exports\Marketing\DataFeedsMapping;
use App\Helpers\NaturalLanguage;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerSalesChannel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

trait WithDownloadPortfolios
{
    use DataFeedsMapping;

    /**
     * WooCommerce and WordPress importers refuse an image link whose filename has no extension
     */
    public function feedImageUrl(?string $url): ?string
    {
        return ProductsExport::jpgUrl($url);
    }

    public function handle(
        CustomerSalesChannel $customerSalesChannel,
        string $exportType = 'portfolio_csv',
        mixed $columns = null,
        mixed $productStates = null,
        array $productAvailability = [],
        bool $includeBundles = false
    ): BinaryFileResponse|Response|string {
        $filename = 'portfolio_data_feed_'.$customerSalesChannel->customer->slug.'_'.now()->format('Ymd').'.csv';

        $isExtendedProperties = $exportType === 'portfolio_csv_extended_properties';
        $headers              = $isExtendedProperties ? $this->headingsExtendedProperties($columns) : $this->headings();
        if (!$isExtendedProperties) {
            $referenceHeader = 'Product user reference';
            array_splice($headers, 2, 0, [$referenceHeader]);
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'csv');
        $file     = fopen($tempFile, 'w');
        fputcsv($file, $headers, ',', '"', '');

        $normalizedProductStates = $this->normalizeProductStates($productStates);

        $portfolios = DB::table('portfolios')
            ->select([
                ...array_diff(static::DATA_FEED_PRODUCT_COLUMNS, ['products.web_images']),
                DB::raw(
                    "case when jsonb_typeof(products.web_images->'all') = 'array' then (
                        select jsonb_build_object('all', coalesce(jsonb_agg(jsonb_build_object('original', jsonb_build_object('original', image->'original'->'original')) order by position), '[]'::jsonb))
                        from jsonb_array_elements(products.web_images->'all') with ordinality as images(image, position)
                    ) else products.web_images end as web_images"
                ),
                'products.status',
                'family.code as family_code',
                'family.name as family_name',
                'department.code as department_code',
                'department.name as department_name',
                'sub_department.code as subdepartment_code',
                'sub_department.name as subdepartment_name',
                'portfolios.reference',
                'portfolios.id as portfolio_id',
                DB::raw(Product::sellableThroughSalesChannelsSql().' as is_for_sale'),
            ])
            ->leftJoin('products', 'portfolios.item_id', '=', 'products.id')
            ->leftJoin('product_categories as department', 'products.department_id', '=', 'department.id')
            ->leftJoin('product_categories as sub_department', 'products.sub_department_id', '=', 'sub_department.id')
            ->leftJoin('product_categories as family', 'products.family_id', '=', 'family.id')
            ->where('customer_sales_channel_id', $customerSalesChannel->id)
            ->where('portfolios.status', true)
            ->when(!$includeBundles, function (Builder $query) {
                return $query->where('portfolios.is_bundle', false);
            })
            ->when(count($normalizedProductStates) > 0, function (Builder $query) use ($normalizedProductStates) {
                return $query->whereIn('products.state', $normalizedProductStates);
            });

        if (in_array('exclude_not_for_sale', $productAvailability)) {
            $portfolios = $portfolios
                ->whereRaw(Product::sellableThroughSalesChannelsSql());
        }

        if (in_array('only_not_for_sale', $productAvailability)) {
            $portfolios = $portfolios
                ->whereRaw('not '.Product::sellableThroughSalesChannelsSql());
        }

        if (in_array('exclude_out_of_stocks', $productAvailability)) {
            $portfolios = $portfolios
                ->where('products.available_quantity', '>', 0);
        }

        foreach ($this->withSafetyData($portfolios->lazyById(2000, 'portfolios.id', 'portfolio_id')) as $row) {
            if ($isExtendedProperties) {
                $mappedData = $this->mapExtendedProperties($row, $columns);
            } else {
                $mappedData = $this->map($row);
                array_splice($mappedData, 2, 0, [$row->reference ?? '']);
            }
            fputcsv($file, $mappedData, ',', '"', '');
        }

        fclose($file);

        if ($exportType === 'csv_content') {
            $content = file_get_contents($tempFile);
            unlink($tempFile);

            return $content;
        }

        app()->terminating(fn () => is_file($tempFile) && @unlink($tempFile));

        return response()->download($tempFile, $filename, [
            'Content-Type'  => 'text/csv',
            'Cache-Control' => 'max-age=0',
        ])->deleteFileAfterSend();
    }

    public function headingsExtendedProperties(mixed $columns = null): array
    {
        $headings = $this->extendedPropertiesHeadingMap();
        $keys     = $this->filterExtendedColumns($columns, array_keys($headings));

        return array_map(fn ($key) => $headings[$key], $keys);
    }

    public function mapExtendedProperties($row, mixed $columns = null): array
    {
        $values = $this->extendedPropertiesValueMap($row);
        $keys   = $this->filterExtendedColumns($columns, array_keys($values));

        return array_map(fn ($key) => $values[$key], $keys);
    }

    private function extendedPropertiesHeadingMap(): array
    {
        return [
            'product_code'            => 'Product code',
            'product_user_reference'  => 'Product user reference',
            'department_code'         => 'Department code',
            'department_name'         => 'Department name',
            'subdepartment_code'      => 'Sub Department code',
            'subdepartment_name'      => 'Sub Department name',
            'family_code'             => 'Family code',
            'family_name'             => 'Family name',
            'product_name'            => 'Product name',
            'barcode'                 => 'Barcode (EAN/GTIN)',
            'materials_ingredients'   => 'Materials/Ingredients',
            'unit_dimensions'         => 'Unit dimensions',
            'unit_net_weight'         => 'Unit net weight (kg)',
            'package_weight_shipping' => 'Package weight (shipping)',
            'country_of_origin'       => 'Country of origin',
            'tariff_code'             => 'Tariff code',
            'duty_rate'               => 'Duty rate',
            'hts_us'                  => 'HTS US',
            'available_quantity'      => 'Stock',
            'status'                  => 'Status',
            'for_sale'                => 'For sale',
            'data_updated'            => 'Data updated',
            ...GetProductsSafetyData::HEADINGS,
        ];
    }

    private function extendedPropertiesValueMap(object $row): array
    {
        $dimensions = NaturalLanguage::make()->dimensions($row->marketing_dimensions);

        return [
            'product_code'            => $row->code,
            'product_user_reference'  => $row->reference ?? '',
            'department_code'         => $row->department_code ?? '',
            'department_name'         => $row->department_name ?? '',
            'subdepartment_code'      => $row->subdepartment_code ?? '',
            'subdepartment_name'      => $row->subdepartment_name ?? '',
            'family_code'             => $row->family_code ?? '',
            'family_name'             => $row->family_name ?? '',
            'product_name'            => $row->name,
            'barcode'                 => $row->barcode ?? '',
            'materials_ingredients'   => $row->marketing_ingredients ?? '',
            'unit_dimensions'         => $dimensions,
            'unit_net_weight'         => $row->marketing_weight / 1000,
            'package_weight_shipping' => $row->gross_weight / 1000,
            'country_of_origin'       => $row->country_of_origin ?? '',
            'tariff_code'             => $row->tariff_code ?? '',
            'duty_rate'               => $row->duty_rate ?? '',
            'hts_us'                  => $row->hts_us ?? '',
            'available_quantity'      => $row->available_quantity,
            'status'                  => $row->status === 'out-of-stock' ? 'Out of stock' : 'In stock',
            'for_sale'                => $row->is_for_sale ? 'Yes' : 'No',
            'data_updated'            => $row->updated_at,
            ...$this->safetyDataValues($row),
        ];
    }

    private function filterExtendedColumns(mixed $columns, array $available): array
    {
        $requested = $this->normalizeColumns($columns);

        if (count($requested) === 0) {
            return $available;
        }

        return array_values(array_intersect($available, $requested));
    }

    private function normalizeColumns(mixed $columns): array
    {
        if (is_string($columns)) {
            $columns = array_filter(array_map('trim', explode(',', $columns)));
        }

        if (!is_array($columns)) {
            return [];
        }

        $columns = array_filter($columns, fn ($value) => is_string($value) && $value !== '');

        return array_values(array_unique($columns));
    }

    public function normalizeProductStates(mixed $productStates): array
    {
        if (is_string($productStates)) {
            $productStates = array_filter(array_map('trim', explode(',', $productStates)));
        }

        if (!is_array($productStates)) {
            return [];
        }

        $productStates = array_filter($productStates, fn ($value) => is_string($value) && $value !== '');
        $productStates = array_values(array_unique($productStates));

        return array_values(array_intersect(ProductStateEnum::values(), $productStates));
    }

    /**
     * @return array{0: string, 1: mixed, 2: mixed, 3: array, 4: bool}
     */
    protected function getDownloadPortfoliosInput($request): array
    {
        return [
            (string)$request->input('type', 'portfolio_csv'),
            $request->input('columns'),
            $request->input('product_states'),
            $request->input('product_availability') ?? [],
            $request->boolean('include_bundles'),
        ];
    }
}
