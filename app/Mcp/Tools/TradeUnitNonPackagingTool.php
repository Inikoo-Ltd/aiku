<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Goods\TradeUnit\UpdateTradeUnit;
use App\Enums\Goods\TradeUnit\TradeUnitNonPackagingMaterialEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\Goods\TradeUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

/**
 * Non-packaging materials (manuals, instructions, leaflets) of trade units, the same grams per unit as the
 * Non-packaging materials section of the trade unit's Edit page. Weights measured on an SKO are shared between its
 * units; only the materials sent change, the others stay.
 */
#[Description('Records the Non-packaging materials of trade units (EPR): what comes with a unit but is not packaging, such as manuals, instructions and leaflets, the same as the Non-packaging materials section on the trade unit\'s Edit page. Each item names a SKO code (or a trade_unit code) and its lines: material (one of: paper, glass, pet, pe, pp, ps, pvc, pa; plastic of unknown type = pe), weight_g of one piece, quantity (default 1) and an optional description (Manual) to help you match the lines; it is not stored, only the grams per material are. Weights of a SKO are what was weighed on the whole SKO and are shared between its units; weights of a trade unit are per unit. Lines of the same material are added up, and the total replaces what the trade unit had for that material: materials not sent stay as they are, and weight_g 0 clears a material. There is no metal or textile section: tell the user rather than guessing one. Items already holding the same weights are skipped as unchanged; two items giving the same trade unit different weights per unit for a material are both skipped. Up to 100 items per call. Only call after the user confirmed the codes and weights in their own words, passing their request text. Logged in the AI changes log and revertable.')]
class TradeUnitNonPackagingTool extends AikuOrgStockDiscontinueTool
{
    use WithMcpChangeLog;

    public function handle(Request $request): Response
    {
        $request->validate([
            'organisation'                => ['required', 'string'],
            'items'                       => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sko'                 => ['required_without:items.*.trade_unit', 'nullable', 'string'],
            'items.*.trade_unit'          => ['required_without:items.*.sko', 'nullable', 'string'],
            'items.*.lines'               => ['required', 'array', 'min:1', 'max:30'],
            'items.*.lines.*.material'    => ['required', Rule::enum(TradeUnitNonPackagingMaterialEnum::class)],
            'items.*.lines.*.weight_g'    => ['required', 'numeric', 'min:0', 'max:100000'],
            'items.*.lines.*.quantity'    => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:1000'],
            'items.*.lines.*.description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'request_text'                => ['required', 'string', 'max:4000'],
        ]);

        if (!$request->user()?->can_use_mcp_goods) {
            return Response::error('Recording non-packaging materials is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
        }

        if (!$this->userCan($request, 'goods.edit') && !$this->userCan($request, 'compliance.edit')) {
            return Response::error('Recording non-packaging materials needs goods or compliance edit permission, which this user does not have. Nothing was changed.');
        }

        $organisation = $this->organisationByCode($request);
        if (!$organisation) {
            return $this->organisationNotFoundError($request);
        }

        $items = collect($request->get('items'))->map(fn (array $item) => [
            'sko'        => trim((string)($item['sko'] ?? '')),
            'trade_unit' => trim((string)($item['trade_unit'] ?? '')),
            'lines'      => $item['lines'],
        ]);

        $skoCodes = $items->pluck('sko')->filter()->all();
        [$orgStocks, $missingSkos] = $skoCodes ? $this->orgStocksByCodes($organisation, $skoCodes) : [new EloquentCollection(), []];
        $orgStocks = $orgStocks->load('tradeUnits')->keyBy('code');

        $tradeUnitCodes = $items->filter(fn (array $item) => !$item['sko'])->pluck('trade_unit')->unique()->values();
        $tradeUnits     = $tradeUnitCodes->isEmpty() ? collect() : TradeUnit::where('group_id', $organisation->group_id)
            ->whereIn(DB::raw('lower(code)'), $tradeUnitCodes->map(fn (string $code) => strtolower($code))->all())
            ->get()
            ->keyBy(fn (TradeUnit $tradeUnit) => strtolower($tradeUnit->code));
        $missingTradeUnits = $tradeUnitCodes->reject(fn (string $code) => $tradeUnits->has(strtolower($code)))->values()->all();

        if ($missingSkos || $missingTradeUnits) {
            return Response::error(collect([
                $missingSkos ? 'Unknown SKO codes in '.$organisation->code.': '.implode(', ', $missingSkos).'.' : null,
                $missingTradeUnits ? 'Unknown trade unit codes: '.implode(', ', $missingTradeUnits).'.' : null,
            ])->filter()->implode(' ').' Nothing was changed.');
        }

        $results = $items->map(function (array $item) use ($orgStocks, $tradeUnits) {
            if (!$item['sko']) {
                $tradeUnit = $tradeUnits[strtolower($item['trade_unit'])];

                return ['trade_unit' => $tradeUnit->code, 'model' => $tradeUnit, 'units' => 1.0, 'grams' => $this->gramsPerUnit($item['lines'], 1.0)];
            }

            $orgStock = $orgStocks[$item['sko']];
            if ($orgStock->tradeUnits->count() !== 1) {
                return ['sko' => $orgStock->code, 'result' => 'skipped', 'reason' => 'Non-packaging materials can only be entered for an SKO made of one trade unit; send its trade units instead'];
            }

            /** @var TradeUnit $tradeUnit */
            $tradeUnit = $orgStock->tradeUnits->first();
            $units     = max(1.0, (float)$tradeUnit->pivot->quantity);

            return [
                'sko'        => $orgStock->code,
                'trade_unit' => $tradeUnit->code,
                'model'      => $tradeUnit,
                'units'      => $units,
                'grams'      => $this->gramsPerUnit($item['lines'], $units),
            ];
        })->all();

        foreach ($results as $index => $result) {
            $tooSmall = !isset($result['result']) && collect($result['grams'])->contains(
                fn (float $grams, string $material) => $grams == 0.0 && collect($items[$index]['lines'])->where('material', $material)->sum(fn (array $line) => (float)$line['weight_g']) > 0
            );
            if ($tooSmall) {
                $results[$index] += ['result' => 'skipped', 'reason' => 'A weight is too small to record per unit'];
            }
        }

        // Two items reaching the same trade unit (a single and an outer SKO) must agree, or neither is saved.
        collect($results)->filter(fn (array $result) => !isset($result['result']))
            ->groupBy(fn (array $result) => $result['model']->id, preserveKeys: true)
            ->filter(fn (Collection $group) => $group->flatMap(fn (array $result) => collect($result['grams'])->map(fn (float $grams, string $material) => $material.':'.$grams)->values())->unique()->map(fn (string $pair) => strstr($pair, ':', true))->duplicates()->isNotEmpty())
            ->each(function (Collection $group) use (&$results) {
                foreach ($group->keys() as $index) {
                    $results[$index] += ['result' => 'skipped', 'reason' => 'Another item in this call gives trade unit '.$results[$index]['trade_unit'].' different weights per unit'];
                }
            });

        $toSave = collect($results)->filter(fn (array $result) => !isset($result['result']))->keys();

        if ($toSave->isNotEmpty()) {
            $tradeUnitIds = $toSave->map(fn (int $index) => $results[$index]['model']->id)->unique()->sort()->values()->all();

            DB::transaction(function () use ($request, $organisation, $toSave, $tradeUnitIds, &$results) {
                $this->recordChange(
                    $request,
                    McpChangeTypeEnum::TRADE_UNIT_NON_PACKAGING,
                    'Non-packaging materials in '.$organisation->code.': '.$toSave->map(fn (int $index) => $results[$index]['sko'] ?? $results[$index]['trade_unit'])->implode(', '),
                    ['trade_unit_ids' => $tradeUnitIds],
                    function () use ($toSave, &$results) {
                        foreach ($toSave as $index) {
                            /** @var TradeUnit $tradeUnit */
                            $tradeUnit = $results[$index]['model']->refresh();
                            $current   = Arr::get($tradeUnit->compliance ?? [], 'non_packaging_materials', []);
                            $changes   = collect($results[$index]['grams'])
                                ->reject(fn (float $grams, string $material) => round((float)($current[$material] ?? 0), 6) === $grams)
                                ->mapWithKeys(fn (float $grams, string $material) => [TradeUnitNonPackagingMaterialEnum::from($material)->field() => $grams]);

                            if ($changes->isNotEmpty()) {
                                UpdateTradeUnit::make()->action($tradeUnit, $changes->all(), strict: false);
                            }
                            $results[$index]['result'] = $changes->isNotEmpty() ? 'recorded' : 'unchanged';
                        }
                    }
                );
            });
        }

        return Response::json([
            'organisation'  => $organisation->code,
            'items'         => collect($results)
                ->map(fn (array $result) => Arr::except($result, ['model', 'units', 'grams']) + (isset($result['grams']) ? ['grams_per_unit' => $result['grams']] : []))
                ->values()->all(),
            'change_log_id' => $this->mcpChange?->id,
        ]);
    }

    /**
     * Grams per unit of each material sent: lines of the same material added up and shared between the units.
     *
     * @return array<string, float>
     */
    private function gramsPerUnit(array $lines, float $units): array
    {
        return collect($lines)
            ->groupBy('material')
            ->map(fn (Collection $lines) => round($lines->sum(fn (array $line) => (float)$line['weight_g'] * (float)(Arr::get($line, 'quantity') ?: 1)) / $units, 6))
            ->all();
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'organisation' => $schema->string()->description('Organisation code or slug the SKO codes belong to')->required(),
            'items'        => $schema->array()->items($schema->object([
                'sko'        => $schema->string()->description('SKO code; its weights are shared between the units of the SKO'),
                'trade_unit' => $schema->string()->description('Trade unit code, instead of sko; its weights are per unit'),
                'lines'      => $schema->array()->items($schema->object([
                    'material'    => $schema->string()->description('paper, glass, pet, pe, pp, ps, pvc or pa')->required(),
                    'weight_g'    => $schema->number()->description('Weight of one piece in grams; 0 clears the material')->required(),
                    'quantity'    => $schema->number()->description('How many of these pieces; default 1'),
                    'description' => $schema->string()->description('What it is, e.g. "Manual"'),
                ]))->description('Non-packaging pieces of this SKO or trade unit')->required(),
            ]))->description('Up to 100 SKOs or trade units')->required(),
            'request_text' => $schema->string()->description('The user\'s request, verbatim, kept in the change log')->required(),
        ];
    }
}
