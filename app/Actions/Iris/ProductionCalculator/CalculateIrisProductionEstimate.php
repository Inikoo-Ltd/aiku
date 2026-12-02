<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Iris\ProductionCalculator;

use App\Actions\IrisAction;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * Own-brand production calculator (HELP-5066). Everyone gets the level their order reaches and
 * how far the next level is; prices only go to a signed-in customer, and only through this
 * JSON endpoint, because storefront HTML is cached at the edge for logged-out visitors.
 */
class CalculateIrisProductionEstimate extends IrisAction
{
    public const string WHITE_LABEL = 'white_label';
    public const string LIBRARY = 'library';
    public const string BESPOKE = 'bespoke';

    public const array PRODUCT_TYPE_DEFAULTS = [
        'bath_bombs' => [
            'price_low'       => 1.00,
            'price_high'      => 1.20,
            'batch_minimum'   => 350,
            'bespoke_minimum' => 1000,
            'development_fee' => 150,
        ],
    ];

    public const array SETTING_KEYS = ['price_low', 'price_high', 'batch_minimum', 'bespoke_minimum', 'development_fee'];

    public static function productTypeLabels(): array
    {
        return [
            'bath_bombs' => __('Bath bombs'),
        ];
    }

    /**
     * @return array{price_low: float, price_high: float, batch_minimum: int, bespoke_minimum: float, development_fee: float}
     */
    public static function settings(Website $website, string $productType): array
    {
        $settings = array_merge(
            self::PRODUCT_TYPE_DEFAULTS[$productType],
            array_filter((array) data_get($website->settings, "production_calculator.$productType", []), fn ($value) => is_numeric($value))
        );

        return [
            'price_low'       => min((float) $settings['price_low'], (float) $settings['price_high']),
            'price_high'      => max((float) $settings['price_low'], (float) $settings['price_high']),
            'batch_minimum'   => (int) $settings['batch_minimum'],
            'bespoke_minimum' => (float) $settings['bespoke_minimum'],
            'development_fee' => (float) $settings['development_fee'],
        ];
    }

    /**
     * @param array{product_type: string, designs: int, pieces: int, is_new: bool} $modelData
     *
     * @return array<string, mixed>
     */
    public function handle(Website $website, array $modelData, bool $withPrices): array
    {
        $settings = self::settings($website, $modelData['product_type']);
        $designs  = (int) $modelData['designs'];
        $pieces   = (int) $modelData['pieces'];
        $isNew    = (bool) Arr::get($modelData, 'is_new', false);

        $midPrice             = ($settings['price_low'] + $settings['price_high']) / 2;
        $bespokePiecesMinimum = max($settings['batch_minimum'], $midPrice > 0 ? (int) ceil(round($settings['bespoke_minimum'] / $midPrice, 6)) : $settings['batch_minimum']);

        $level = $this->level($pieces, $settings['batch_minimum'], $bespokePiecesMinimum);

        $nextLevel = match ($level) {
            self::WHITE_LABEL => $this->level($settings['batch_minimum'], $settings['batch_minimum'], $bespokePiecesMinimum),
            self::LIBRARY     => self::BESPOKE,
            default           => null,
        };

        $result = [
            'product_type'            => $modelData['product_type'],
            'designs'                 => $designs,
            'pieces'                  => $pieces,
            'is_new'                  => $isNew,
            'level'                   => $level,
            'next_level'              => $nextLevel,
            'pieces_to_next_level'    => match ($nextLevel) {
                self::LIBRARY => $settings['batch_minimum'] - $pieces,
                self::BESPOKE => $bespokePiecesMinimum - $pieces,
                default       => null,
            },
            'batch_minimum'           => $settings['batch_minimum'],
            'bespoke_pieces_minimum'  => $bespokePiecesMinimum,
            'bespoke_minimum'         => $settings['bespoke_minimum'],
            'needs_bespoke_for_new'   => $isNew && $level !== self::BESPOKE,
            'has_development_fee'     => $isNew && $level === self::BESPOKE,
            'currency_code'           => $website->shop->currency->code,
            'shows_prices'            => $withPrices,
        ];

        if (!$withPrices) {
            return $result;
        }

        $developmentFee = $result['has_development_fee'] ? round($settings['development_fee'] * $designs, 2) : 0.0;

        return [
            ...$result,
            'price_per_piece_low'  => $settings['price_low'],
            'price_per_piece_high' => $settings['price_high'],
            'per_design_low'       => round($settings['price_low'] * $pieces, 2),
            'per_design_high'      => round($settings['price_high'] * $pieces, 2),
            'total_low'            => round($settings['price_low'] * $pieces * $designs, 2),
            'total_high'           => round($settings['price_high'] * $pieces * $designs, 2),
            'development_fee'      => $settings['development_fee'],
            'development_fee_total' => $developmentFee,
            'estimate_low'         => round($settings['price_low'] * $pieces * $designs + $developmentFee, 2),
            'estimate_high'        => round($settings['price_high'] * $pieces * $designs + $developmentFee, 2),
        ];
    }

    private function level(int $pieces, int $batchMinimum, int $bespokePiecesMinimum): string
    {
        return match (true) {
            $pieces < $batchMinimum         => self::WHITE_LABEL,
            $pieces < $bespokePiecesMinimum => self::LIBRARY,
            default                         => self::BESPOKE,
        };
    }

    public static function inputRules(): array
    {
        return [
            'product_type' => ['required', 'string', Rule::in(array_keys(self::PRODUCT_TYPE_DEFAULTS))],
            'designs'      => ['required', 'integer', 'min:1', 'max:100'],
            'pieces'       => ['required', 'integer', 'min:1', 'max:1000000'],
            'is_new'       => ['sometimes', 'boolean'],
        ];
    }

    public function rules(): array
    {
        return self::inputRules();
    }

    public function asController(ActionRequest $request): array
    {
        $this->initialisation($request);

        return $this->handle($this->website, $this->validatedData, $this->signedInCustomerId() !== null);
    }
}
