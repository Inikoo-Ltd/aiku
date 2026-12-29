<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 11 Jan 2024 03:24:21 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Accounting\CreditTransaction\ExportCustomerCredit;
use App\Actions\Accounting\CreditTransaction\UI\IndexCustomerCredit;
use App\Actions\Accounting\Reports\BillingRegionTaxCategory\UI\IndexBillingRegionTaxCategoryInvoices;
use App\Actions\Accounting\Reports\BillingRegionTaxCategory\UI\IndexBillingRegionTaxCategoryReport;
use App\Actions\Accounting\Reports\Intrastat\ExportIntrastatAeat;
use App\Actions\Accounting\Reports\Intrastat\ExportIntrastatArrivalsAeat;
use App\Actions\Accounting\Reports\Intrastat\ExportIntrastatExcel;
use App\Actions\Accounting\Reports\Intrastat\ExportIntrastatImportExcel;
use App\Actions\Accounting\Reports\Intrastat\ExportIntrastatXml;
use App\Actions\Accounting\Reports\Intrastat\ExportIntrastatXmlSlovakia;
use App\Actions\Accounting\Reports\Intrastat\UI\IndexIntrastatExportReport;
use App\Actions\Accounting\Reports\Intrastat\UI\IndexIntrastatImportReport;
use App\Actions\Accounting\Reports\MontanaInvoices\ExportMontanaInvoices;
use App\Actions\Accounting\Reports\MontanaInvoices\UI\IndexMontanaInvoicesReport;
use App\Actions\Accounting\Reports\SageInvoices\ExportSageInvoices;
use App\Actions\Accounting\Reports\SageInvoices\UI\IndexSageInvoicesReport;
use App\Actions\CRM\WonBackCustomer\UI\IndexWonBackCustomersReport;
use App\Actions\Dispatching\Reports\IndexPackerPerformanceReport;
use App\Actions\Dispatching\Reports\IndexPickerPerformanceReport;
use App\Actions\Dispatching\Reports\IndexShipmentDeliveryTypeReport;
use App\Actions\Reports\DownloadPackagingReport;
use App\Actions\Reports\ExportCostOfGoodsSold;
use App\Actions\Reports\ExportCostOfGoodsSoldMargin;
use App\Actions\Reports\ExportUkManufacturingSurvey;
use App\Actions\Reports\ExportEprSnapshot;
use App\Actions\Reports\ExportEuPackagingReturn;
use App\Actions\Reports\ExportUkPackagingReturn;
use App\Actions\Reports\GetEprImportCartons;
use App\Actions\Reports\UI\IndexCostOfGoodsSoldReport;
use App\Actions\Reports\UI\IndexPackagingReport;
use App\Actions\Reports\UI\IndexUkManufacturingSurveyReport;
use App\Actions\UI\Reports\IndexReports;
use Illuminate\Support\Facades\Route;

Route::get('/', IndexReports::class)->name('index');

Route::get('/picker-performance', IndexPickerPerformanceReport::class)->name('picker-performance');
Route::get('/packer-performance', IndexPackerPerformanceReport::class)->name('packer-performance');
Route::get('/shipment-delivery-type', IndexShipmentDeliveryTypeReport::class)->name('shipment-delivery-type');

Route::get('/intrastat/exports', IndexIntrastatExportReport::class)->name('intrastat.exports');
Route::get('/intrastat/exports/export-xml', ExportIntrastatXml::class)->name('intrastat.exports.export');
Route::get('/intrastat/exports/export-slovakia', ExportIntrastatXmlSlovakia::class)->name('intrastat.exports.export-slovakia');
Route::get('/intrastat/exports/export-aeat', ExportIntrastatAeat::class)->name('intrastat.exports.export-aeat');
Route::get('/intrastat/exports/export-excel', ExportIntrastatExcel::class)->name('intrastat.exports.export-excel');

Route::get('/intrastat/imports', IndexIntrastatImportReport::class)->name('intrastat.imports');
Route::get('/intrastat/imports/export-aeat', ExportIntrastatArrivalsAeat::class)->name('intrastat.imports.export-aeat');
Route::get('/intrastat/imports/export-excel', ExportIntrastatImportExcel::class)->name('intrastat.imports.export-excel');

Route::get('/billing-region-tax-code', IndexBillingRegionTaxCategoryReport::class)->name('billing-region-tax-code');
Route::get('/billing-region-tax-code/{billingRegion}/{taxCategory:id}', IndexBillingRegionTaxCategoryInvoices::class)->name('billing-region-tax-code.invoices')->withoutScopedBindings();

Route::get('/sage-invoices', IndexSageInvoicesReport::class)->name('sage-invoices');
Route::get('/sage-invoices/export', ExportSageInvoices::class)->name('sage-invoices.export');

Route::get('/montana-invoices', IndexMontanaInvoicesReport::class)->name('montana-invoices');
Route::get('/montana-invoices/export', ExportMontanaInvoices::class)->name('montana-invoices.export');

Route::get('/packaging', IndexPackagingReport::class)->name('packaging');
Route::get('/packaging/download', DownloadPackagingReport::class)->name('packaging.download');
Route::get('/packaging/uk-return', ExportUkPackagingReturn::class)->name('packaging.uk-return');
Route::get('/packaging/eu-return', ExportEuPackagingReturn::class)->name('packaging.eu-return');
Route::get('/packaging/import-cartons', GetEprImportCartons::class)->name('packaging.import-cartons');
Route::get('/packaging/snapshots/{eprSnapshot:id}', ExportEprSnapshot::class)->name('packaging.snapshot')->withoutScopedBindings();

Route::get('/uk-manufacturing-survey', IndexUkManufacturingSurveyReport::class)->name('uk-manufacturing-survey');
Route::get('/uk-manufacturing-survey/export', ExportUkManufacturingSurvey::class)->name('uk-manufacturing-survey.export');

Route::get('/customer-credit', IndexCustomerCredit::class)->name('customer-credit');
Route::get('/customer-credit/export', ExportCustomerCredit::class)->name('customer-credit.export');

Route::get('/customers-won-back', IndexWonBackCustomersReport::class)->name('customers-won-back');

Route::get('/cogs', IndexCostOfGoodsSoldReport::class)->name('cogs');
Route::get('/cogs/export', ExportCostOfGoodsSold::class)->name('cogs.export');
Route::get('/cogs/margin-export', ExportCostOfGoodsSoldMargin::class)->name('cogs.margin_export');
