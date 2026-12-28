<?php

namespace App\Actions\Reports\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithOrgReportsAuthorisation;
use App\Actions\UI\Reports\IndexReports;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class IndexUkManufacturingSurveyReport extends OrgAction
{
    use WithOrgReportsAuthorisation;
    use AsAction;

    public function asController(Organisation $organisation, ActionRequest $request): Organisation
    {
        $this->initialisation($organisation, $request);

        return $organisation;
    }

    public function htmlResponse(Organisation $organisation, ActionRequest $request): Response
    {
        return Inertia::render(
            'Org/Reports/UkManufacturingSurveyReport',
            [
                'breadcrumbs'   => $this->getBreadcrumbs($request->route()->getName(), $request->route()->originalParameters()),
                'title'         => __('UK Manufacturing Survey'),
                'pageHead'      => [
                    'icon'  => [
                        'icon'  => ['fal', 'fa-industry'],
                        'title' => __('UK Manufacturing Survey'),
                    ],
                    'title' => __('UK Manufacturing Survey'),
                ],
                'downloadRoute' => [
                    'name'       => 'grp.org.reports.uk-manufacturing-survey.export',
                    'parameters' => $request->route()->originalParameters(),
                ],
                'rangePresets'  => $this->rangePresets(),
            ]
        );
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    private function rangePresets(): array
    {
        $year    = now()->year;
        $presets = [
            ['label' => __('Current month'), 'value' => 'current-month'],
            ['label' => __('Last month'), 'value' => 'last-month'],
        ];

        foreach (range(1, now()->quarter) as $quarter) {
            $presets[] = ['label' => __('Q:quarter :year', ['quarter' => $quarter, 'year' => $year]), 'value' => 'q'.$quarter];
        }

        $presets[] = ['label' => __('Year to date'), 'value' => 'ytd'];
        $presets[] = ['label' => __(':year (full year)', ['year' => $year - 1]), 'value' => 'last-year'];

        if (now()->month === 12) {
            $presets[] = ['label' => __(':year (full year)', ['year' => $year]), 'value' => 'full-year'];
        }

        return $presets;
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return array_merge(
            IndexReports::make()->getBreadcrumbs($routeName, $routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'icon'  => 'fal fa-industry',
                        'label' => __('UK Manufacturing Survey'),
                        'route' => [
                            'name'       => 'grp.org.reports.uk-manufacturing-survey',
                            'parameters' => $routeParameters,
                        ],
                    ],
                ],
            ]
        );
    }
}
