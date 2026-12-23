<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Goods\TradeUnit\UpdateTradeUnit;
use App\Enums\Goods\TradeUnit\TradeUnitBatteryTypeEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\Goods\TradeUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * The same field as Batteries and accumulators on the trade unit's Edit page, for many trade units at once.
 * Clearing is asked for with an explicit "none", so an item without a battery type can only ever show.
 */
#[Description('Shows or sets the battery and accumulator type (portable, up to 5 kg) of trade units, the same as the Batteries and accumulators section on the trade unit\'s Edit page. Up to 100 trade unit codes per call. An item without battery_type only shows the current value. battery_type is one of: znc (ZnC / ZnCl), almn (alkaline, AlMn / NiZn), li (Li), li_socl2 (Li-SoCl2), li_ion (Li-Ion / Li-Pol), nimh (NiMH), ago (AgO), znair (ZnAir), pb (Pb), nicd (NiCd), other, or none to clear it. Never guess the type: ask the user. An unknown or repeated code refuses the whole call; trade units already holding the type are reported as unchanged. Only save after showing the user the old and new values and they confirmed in their own words, passing their request text. Logged in the AI changes log and revertable.')]
class TradeUnitBatteryTypeTool extends Tool
{
    use WithMcpPermissions;
    use WithMcpChangeLog;

    private const string CLEAR = 'none';

    public function handle(Request $request): Response
    {
        $request->validate([
            'items'                => ['required', 'array', 'min:1', 'max:100'],
            'items.*.trade_unit'   => ['required', 'string'],
            'items.*.battery_type' => ['nullable', 'string', Rule::in([...TradeUnitBatteryTypeEnum::values(), self::CLEAR])],
            'request_text'         => ['sometimes', 'string', 'max:4000'],
        ]);

        $user = $request->user();
        if (!$user?->can_use_mcp_goods) {
            return Response::error('Battery types of trade units are not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
        }

        if (!$this->userCan($request, 'goods.edit') && !$this->userCan($request, 'compliance.edit')) {
            return Response::error('Battery types need goods or compliance edit permission, which this user does not have. Nothing was changed.');
        }

        $items = collect($request->get('items'))->values()->map(fn (array $item) => [
            'trade_unit'   => $item['trade_unit'],
            'battery_type' => filled($item['battery_type'] ?? null) ? $item['battery_type'] : null,
            'key'          => strtolower(trim($item['trade_unit'])),
        ]);

        $repeated = $items->pluck('key')->duplicates()->unique();
        if ($repeated->isNotEmpty()) {
            return Response::error('Sent more than once: '.$repeated->implode(', ').'. Nothing was changed.');
        }

        $tradeUnits = TradeUnit::where('group_id', $user->group_id)
            ->whereIn(DB::raw('lower(code)'), $items->pluck('key')->all())
            ->get()
            ->keyBy(fn (TradeUnit $tradeUnit) => strtolower($tradeUnit->code));

        $unknown = $items->reject(fn (array $item) => $tradeUnits->has($item['key']));
        if ($unknown->isNotEmpty()) {
            return Response::error('Unknown trade unit codes: '.$unknown->pluck('trade_unit')->implode(', ').'. Nothing was changed.');
        }

        $current = $tradeUnits->map(fn (TradeUnit $tradeUnit) => data_get($tradeUnit->compliance, 'batteries.type'));
        $toSave  = $items->filter(fn (array $item) => isset($item['battery_type']) && $item['battery_type'] !== ($current[$item['key']] ?? self::CLEAR));

        if ($toSave->isNotEmpty()) {
            if (!trim((string) $request->get('request_text'))) {
                return Response::error('request_text is required when saving. Nothing was changed.');
            }

            DB::transaction(fn () => $this->recordChange(
                $request,
                McpChangeTypeEnum::TRADE_UNIT_BATTERY_TYPE,
                'Battery type: '.$toSave->map(fn (array $item) => $tradeUnits[$item['key']]->code)->implode(', '),
                ['trade_unit_ids' => $toSave->map(fn (array $item) => $tradeUnits[$item['key']]->id)->sort()->values()->all()],
                fn () => $toSave->each(fn (array $item) => UpdateTradeUnit::make()->action(
                    $tradeUnits[$item['key']]->refresh(),
                    ['battery_type' => $item['battery_type'] === self::CLEAR ? null : $item['battery_type']],
                    strict: false
                ))
            ));
        }

        return Response::json([
            'items' => $items->map(fn (array $item, int $index) => [
                'trade_unit'   => $tradeUnits[$item['key']]->code,
                'battery_type' => $item['battery_type'] ?? $current[$item['key']] ?? self::CLEAR,
                ...(isset($item['battery_type']) ? [
                    'before' => $current[$item['key']] ?? self::CLEAR,
                    'result' => $toSave->has($index) ? 'saved' : 'unchanged',
                ] : []),
            ])->all(),
            'change_log_id' => $this->mcpChange?->id,
        ]);
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'items'        => $schema->array()->items($schema->object([
                'trade_unit'   => $schema->string()->description('Trade unit code, e.g. AATOM-37')->required(),
                'battery_type' => $schema->string()->enum([...TradeUnitBatteryTypeEnum::values(), self::CLEAR])->description('Battery type to save, none to clear it. Omit to only show the current value'),
            ]))->description('Up to 100 trade units')->required(),
            'request_text' => $schema->string()->description('The user\'s request, verbatim, kept in the change log; required when saving'),
        ];
    }
}
