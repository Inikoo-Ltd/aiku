<?php

namespace App\Actions\Reports;

use App\Actions\Accounting\Reports\Intrastat\UI\IndexIntrastatExportReport;
use App\Actions\Accounting\Reports\Intrastat\UI\IndexIntrastatImportReport;
use App\Actions\Accounting\Reports\MontanaInvoices\UI\IndexMontanaInvoicesReport;
use App\Actions\Accounting\Reports\SageInvoices\UI\IndexSageInvoicesReport;
use App\Actions\Dispatching\Reports\IndexPackerPerformanceReport;
use App\Actions\Dispatching\Reports\IndexPickerPerformanceReport;
use App\Actions\OrgAction;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Http\Resources\SysAdmin\OverviewResource;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;

class GetReports extends OrgAction
{
    use WithActionUpdate;
    use WithNoStrictRules;

    public function handle(Organisation $organisation): AnonymousResourceCollection
    {
        $sections = $this->getSection($organisation);

        $dataRaw = collect($sections)->map(function ($data, $section) {
            return (object)[
                'section' => $section,
                'data'    => collect($data)->map(function ($item) {
                    return (object)$item;
                }),
            ];
        });

        return OverviewResource::collection($dataRaw);
    }

    public function getSection(Organisation $organisation): array
    {
        return [
            __('Reports') => $this->getReportsSections($organisation),
        ];
    }

    /**
     * The reports index is opened about once a day, so an hourly cache would always be cold:
     * the counts are served stale for up to a week and refreshed after the response.
     *
     * @return array<string, int>
     */
    public static function reportCounts(Organisation $organisation): array
    {
        return Cache::flexible('reports-index-counts:'.$organisation->id, [3600, 7 * 86400], fn () => [
            'intrastat_exports' => IndexIntrastatExportReport::make()->inReports($organisation),
            'intrastat_imports' => IndexIntrastatImportReport::make()->inReports($organisation),
            'sage_invoices' => IndexSageInvoicesReport::make()->inReports($organisation),
            'montana_invoices' => IndexMontanaInvoicesReport::make()->inReports($organisation),
            'picker_performance' => IndexPickerPerformanceReport::make()->inReports($organisation),
            'packer_performance' => IndexPackerPerformanceReport::make()->inReports($organisation),
        ]);
    }

    protected function getReportsSections(Organisation $organisation): array
    {
        $counts = self::reportCounts($organisation);

        return [
            [
                'name'  => __('Intrastat Exports'),
                'icon'  => 'fal fa-file-export',
                'route' => route('grp.org.reports.intrastat.exports', $organisation),
                'count' => $counts['intrastat_exports'],
            ],
            [
                'name'  => __('Intrastat Imports'),
                'icon'  => 'fal fa-file-import',
                'route' => route('grp.org.reports.intrastat.imports', $organisation),
                'count' => $counts['intrastat_imports'],
            ],
            [
                'name'  => __('Billing region & tax code'),
                'icon'  => 'fal fa-globe-europe',
                'route' => route('grp.org.reports.billing-region-tax-code', $organisation),
                'count' => null,
            ],
            [
                'name'  => __('Sage Invoices'),
                'icon'  => 'fal fa-file-invoice',
                'route' => route('grp.org.reports.sage-invoices', $organisation),
                'count' => $counts['sage_invoices'],
            ],
            [
                'name'  => __('Montana Invoices'),
                'icon'  => 'fal fa-file-invoice',
                'route' => route('grp.org.reports.montana-invoices', $organisation),
                'count' => $counts['montana_invoices'],
            ],
            [
                'name'  => __('Picker Performance'),
                'icon'  => 'fal fa-dolly',
                'route' => route('grp.org.reports.picker-performance', $organisation),
                'count' => $counts['picker_performance'],
            ],
            [
                'name'  => __('Packer Performance'),
                'icon'  => 'fal fa-box-open',
                'route' => route('grp.org.reports.packer-performance', $organisation),
                'count' => $counts['packer_performance'],
            ],
            [
                'name'  => __('Home vs pickup point'),
                'icon'  => 'fal fa-mailbox',
                'route' => route('grp.org.reports.shipment-delivery-type', $organisation),
                'count' => null,
            ],
            [
                'name'  => __('Packaging EPR'),
                'icon'  => 'fal fa-boxes',
                'route' => route('grp.org.reports.packaging', $organisation),
                'count' => 4,
            ],
            [
                'name'  => __('UK Manufacturing Survey'),
                'icon'  => 'fal fa-industry',
                'route' => route('grp.org.reports.uk-manufacturing-survey', $organisation),
                'count' => null,
            ],
            [
                'name'  => __('Cost of goods sold'),
                'icon'  => 'fal fa-coins',
                'route' => route('grp.org.reports.cogs', $organisation),
                'count' => null,
            ],
            [
                'name'  => __('Customer Credit'),
                'icon'  => 'fal fa-credit-card',
                'route' => route('grp.org.reports.customer-credit', $organisation),
                'count' => null,
            ],
            [
                'name'  => __('Customers won back'),
                'icon'  => 'fal fa-user-check',
                'route' => route('grp.org.reports.customers-won-back', $organisation),
                'count' => null,
            ],
        ];
    }
}
