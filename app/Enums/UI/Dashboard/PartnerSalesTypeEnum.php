<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\UI\Dashboard;

/**
 * Which sales to our own organisations (partners) are added to the sales to customers.
 */
enum PartnerSalesTypeEnum: string
{
    case EXTERNAL = 'external';
    case PRODUCTION = 'production';
    case ALL = 'all';

    /**
     * Sales analysis links saved before there were three choices carry partners=1 or partners=0.
     */
    public static function fromRequest(mixed $value): ?self
    {
        return match (true) {
            $value === null || $value === '' => null,
            in_array($value, [true, 1, '1'], true) => self::ALL,
            in_array($value, [false, 0, '0'], true) => self::EXTERNAL,
            is_string($value) => self::tryFrom($value),
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::EXTERNAL => __('Customer sales'),
            self::PRODUCTION => __('+ Production'),
            self::ALL => __('+ Intercompany'),
        };
    }

    public function tooltip(): string
    {
        return match ($this) {
            self::EXTERNAL => __('Customer sales (outside our group)'),
            self::PRODUCTION => __('Customer sales + own-production sales to our companies'),
            self::ALL => __('Customer sales + all product sales to our companies'),
        };
    }

    /**
     * @return array<int, array{value: string, label: string, tooltip: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => [
            'value'   => $type->value,
            'label'   => $type->label(),
            'tooltip' => $type->tooltip(),
        ], self::cases());
    }
}
