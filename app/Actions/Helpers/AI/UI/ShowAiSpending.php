<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\AI\UI;

use App\Actions\OrgAction;
use App\Actions\UI\WithInertia;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Helpers\TimeSeriesPeriodCalculator;
use App\InertiaTable\InertiaTable;
use App\Models\Helpers\AiTimeSeries;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\JsonResource;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowAiSpending extends OrgAction
{
    use WithInertia;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->hasGroupAccess();
    }

    /**
     * @var array{today: float, week: float, month: float, year: float, calls_month: int, tokens_month: int}
     */
    private array $totals;

    private const array SPEND_COLUMNS = [
        'today' => TimeSeriesFrequencyEnum::DAILY,
        'week'  => TimeSeriesFrequencyEnum::WEEKLY,
        'month' => TimeSeriesFrequencyEnum::MONTHLY,
        'year'  => TimeSeriesFrequencyEnum::YEARLY,
    ];

    public function handle(): LengthAwarePaginator
    {
        $this->totals = $this->getTotals();

        return QueryBuilder::for($this->currentRecords())
            ->select('ai_time_series.feature')
            ->selectRaw($this->spendSql())
            ->groupBy('ai_time_series.feature')
            ->defaultSort('-year')
            ->allowedSorts(['today', 'week', 'month', 'year', 'calls_month', 'tokens_month'])
            ->withPaginator(null, tableName: request()->route()?->getName())
            ->withQueryString();
    }

    /**
     * @return array{today: float, week: float, month: float, year: float, calls_month: int, tokens_month: int}
     */
    public function getTotals(): array
    {
        $totals = $this->currentRecords()->toBase()->selectRaw($this->spendSql())->first();

        return [
            'today'        => (float) $totals->today,
            'week'         => (float) $totals->week,
            'month'        => (float) $totals->month,
            'year'         => (float) $totals->year,
            'calls_month'  => (int) $totals->calls_month,
            'tokens_month' => (int) $totals->tokens_month,
        ];
    }

    private function currentRecords(): Builder
    {
        return AiTimeSeries::query()
            ->join('ai_time_series_records', 'ai_time_series_records.ai_time_series_id', 'ai_time_series.id')
            ->where(function ($where) {
                foreach (self::SPEND_COLUMNS as $frequency) {
                    $where->orWhere(function ($current) use ($frequency) {
                        $current->where('ai_time_series_records.frequency', $frequency->singleLetter())
                            ->where('ai_time_series_records.period', TimeSeriesPeriodCalculator::resolvePeriodFromDate(now(), $frequency)['period']);
                    });
                }
            });
    }

    private function spendSql(): string
    {
        $sql = [];
        foreach (self::SPEND_COLUMNS as $column => $frequency) {
            $sql[] = "coalesce(sum(ai_time_series_records.cost) filter (where ai_time_series_records.frequency = '{$frequency->singleLetter()}'), 0) as $column";
        }
        $monthly = TimeSeriesFrequencyEnum::MONTHLY->singleLetter();
        $sql[]   = "coalesce(sum(ai_time_series_records.number_calls) filter (where ai_time_series_records.frequency = '$monthly'), 0) as calls_month";
        $sql[]   = "coalesce(sum(ai_time_series_records.prompt_tokens + ai_time_series_records.completion_tokens) filter (where ai_time_series_records.frequency = '$monthly'), 0) as tokens_month";

        return implode(', ', $sql);
    }

    public function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table->withLabelRecord([__('feature'), __('features')])
                ->withEmptyState(['title' => __('No AI calls recorded yet')])
                ->withFooterRows(['data' => [['label' => __('Total'), ...$this->totals]]]);

            $table->column(key: 'label', label: __('Used for'), canBeHidden: false);
            $table->column(key: 'today', label: __('Today'), canBeHidden: false, sortable: true, type: 'number');
            $table->column(key: 'week', label: __('This week'), canBeHidden: false, sortable: true, type: 'number');
            $table->column(key: 'month', label: __('This month'), canBeHidden: false, sortable: true, type: 'number');
            $table->column(key: 'year', label: __('This year'), canBeHidden: false, sortable: true, type: 'number');
            $table->column(key: 'calls_month', label: __('Calls this month'), sortable: true, type: 'number');
            $table->column(key: 'tokens_month', label: __('Tokens this month'), sortable: true, type: 'number');
        };
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle();
    }

    public function htmlResponse(LengthAwarePaginator $features, ActionRequest $request): Response
    {
        $dashboard = ShowAiDashboard::make();

        $features->getCollection()->transform(fn ($row) => [
            'feature'      => $row->feature,
            'label'        => $dashboard->featureLabel($row->feature),
            'today'        => (float) $row->today,
            'week'         => (float) $row->week,
            'month'        => (float) $row->month,
            'year'         => (float) $row->year,
            'calls_month'  => (int) $row->calls_month,
            'tokens_month' => (int) $row->tokens_month,
        ]);

        $title = __('Spending');

        return Inertia::render(
            'Ai/Spending',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'model' => __('AI'),
                    'icon'  => [
                        'icon'  => ['fal', 'fa-coins'],
                        'title' => $title,
                    ],
                ],
                'totals'      => $this->totals,
                'features'    => JsonResource::collection($features),
                'models'      => fn () => $dashboard->getModels(),
            ]
        )->table($this->tableStructure());
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(
            ShowAiDashboard::make()->getBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name' => 'grp.ai.spending',
                        ],
                        'label' => __('Spending'),
                    ],
                ],
            ]
        );
    }
}
