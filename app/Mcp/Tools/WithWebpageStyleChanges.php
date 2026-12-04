<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Models\Web\WebBlockType;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Block styles the assistant may change: the background, text colour, padding, margin and border of a block's Layout
 * panel (data.fieldValue.container.properties), written where the workshop writes them and read back by getStyles
 * in styles.ts, which takes a screen's own value first, then desktop, then the block's. Only the groups the block or
 * its type's default already has, so a block whose component ignores a group is never given one. No free CSS,
 * fonts, shadows or background pictures.
 */
trait WithWebpageStyleChanges
{
    public const string STYLE_ROOT = 'data.fieldValue.container.properties';

    public const array SCREENS = ['desktop', 'tablet', 'mobile'];

    public const array SIDES = ['top', 'right', 'bottom', 'left'];

    public const array CORNERS = ['topleft', 'topright', 'bottomright', 'bottomleft'];

    /**
     * @return array<string, array{group: string, leaves: array<int, string>, rule: string, unit?: string}>
     */
    public static function webpageStyleProperties(): array
    {
        $sides = fn (string $group, int $max) => [
            $group             => ['group' => $group, 'leaves' => array_map(fn ($side) => "$side.value", self::SIDES), 'rule' => "px:0:$max", 'unit' => 'unit'],
            ...collect(self::SIDES)->mapWithKeys(fn ($side) => ["{$group}_$side" => ['group' => $group, 'leaves' => ["$side.value"], 'rule' => "px:0:$max", 'unit' => 'unit']])->all(),
        ];

        return [
            'background_color' => ['group' => 'background', 'leaves' => ['color'], 'rule' => 'background'],
            'text_color'       => ['group' => 'text', 'leaves' => ['color'], 'rule' => 'color'],
            ...$sides('padding', 200),
            ...$sides('margin', 200),
            'border_width'     => ['group' => 'border', 'leaves' => array_map(fn ($side) => "$side.value", self::SIDES), 'rule' => 'px:0:20', 'unit' => 'unit'],
            'border_color'     => ['group' => 'border', 'leaves' => ['color'], 'rule' => 'color'],
            'border_radius'    => ['group' => 'border', 'leaves' => array_map(fn ($corner) => "rounded.$corner.value", self::CORNERS), 'rule' => 'px:0:100', 'unit' => 'rounded.unit'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function webpageStyleCatalogue(): array
    {
        return collect(self::webpageStyleProperties())->map(fn (array $definition) => match (true) {
            $definition['rule'] === 'background' => 'hex colour such as #F5E6D3, or transparent',
            $definition['rule'] === 'color'      => 'hex colour such as #333333',
            default                              => 'whole pixels from '.str_replace(':', ' to ', Str::after($definition['rule'], 'px:')),
        })->all();
    }

    /**
     * The style groups a block may change: those its layout or its type's default already has.
     *
     * @return array<int, string>
     */
    protected static function styleGroups(array $layout, ?array $defaultLayout): array
    {
        $groups = array_unique(collect(self::webpageStyleProperties())->pluck('group')->all());
        $present = array_keys(array_filter([...(array) Arr::get($defaultLayout ?? [], self::STYLE_ROOT), ...(array) Arr::get($layout, self::STYLE_ROOT)], fn ($value) => $value !== null));

        return array_values(array_intersect($groups, $present));
    }

    /**
     * What the block shows on desktop for each property it may change.
     *
     * @return array<string, mixed>
     */
    protected static function currentStyles(array $layout, ?array $defaultLayout): array
    {
        $groups = self::styleGroups($layout, $defaultLayout);

        return collect(self::webpageStyleProperties())
            ->filter(fn (array $definition) => in_array($definition['group'], $groups, true))
            ->map(fn (array $definition) => self::desktopValue($layout, $definition['group'], $definition['leaves'][0]))
            ->all();
    }

    private static function desktopValue(array $layout, string $group, string $leaf, string $screen = 'desktop'): mixed
    {
        $properties = (array) Arr::get($layout, self::STYLE_ROOT);

        return data_get($properties, "$group.$screen.$leaf") ?? data_get($properties, "$group.desktop.$leaf") ?? data_get($properties, "$group.$leaf");
    }

    private function styleBlock(array &$blocks, array $change, ?WebBlockType $type): string
    {
        $index  = $this->unlockedBlock($blocks, $change, 'restyle');
        $block  = &$blocks[$index];
        $styles = $change['styles'] ?? [];
        $screen = (string) ($change['screen'] ?? 'all');
        if (!is_array($styles) || $styles === []) {
            throw new DomainException('style needs styles, e.g. {"background_color": "#F5E6D3"}');
        }
        if ($screen !== 'all' && !in_array($screen, self::SCREENS, true)) {
            throw new DomainException('screen must be all, desktop, tablet or mobile');
        }

        $definitions = self::webpageStyleProperties();
        $groups      = self::styleGroups($block['layout'], $type ? self::defaultLayout($type) : null);
        $changed     = [];
        foreach ($styles as $property => $value) {
            $definition = $definitions[$property] ?? null;
            if (!$definition) {
                throw new DomainException("$property is not a style that can be changed; use one of style_properties");
            }
            if (!in_array($definition['group'], $groups, true)) {
                throw new DomainException("a {$block['type']} block has no {$definition['group']} setting in its Layout panel");
            }

            $before    = self::desktopValue($block['layout'], $definition['group'], $definition['leaves'][0], $screen === 'all' ? 'desktop' : $screen);
            $value     = $this->checkedStyleValue($property, $definition['rule'], $value);
            $this->writeStyle($block['layout'], $definition, $value, $screen);
            $changed[] = "$property ".($before ?? '-')." → $value";
        }

        return $this->describeBlock($block).' '.($screen === 'all' ? '' : "($screen) ").implode(', ', $changed);
    }

    private function checkedStyleValue(string $property, string $rule, mixed $value): int|string
    {
        if (str_starts_with($rule, 'px:')) {
            [, $min, $max] = explode(':', $rule);
            if (!is_numeric($value) || (int) $value != $value || $value < $min || $value > $max) {
                throw new DomainException("$property is a whole number of pixels from $min to $max");
            }

            return (int) $value;
        }

        $value = is_string($value) ? strtoupper(trim($value)) : '';
        if ($rule === 'background' && $value === 'TRANSPARENT') {
            return 'transparent';
        }
        if (!preg_match('/^#([0-9A-F]{3}|[0-9A-F]{6})$/', $value)) {
            throw new DomainException("$property is a hex colour such as #333333".($rule === 'background' ? ', or transparent' : ''));
        }

        return $value;
    }

    /**
     * Sets the value on the block, and on every screen that has its own, so what the person asked for shows
     * everywhere; with one screen, only that screen gets it.
     */
    private function writeStyle(array &$layout, array $definition, int|string $value, string $screen): void
    {
        $groupPath = self::STYLE_ROOT.'.'.$definition['group'];
        $group     = (array) Arr::get($layout, $groupPath);
        $targets   = $screen === 'all'
            ? ['', ...array_map(fn ($screen) => "$screen.", array_filter(self::SCREENS, fn ($screen) => is_array($group[$screen] ?? null)))]
            : ["$screen."];

        if ($definition['group'] === 'background' && $screen !== 'all' && !is_array($group[$screen] ?? null)) {
            $group[$screen] = Arr::except($group, self::SCREENS);
        }

        foreach ($targets as $prefix) {
            if (isset($definition['unit'])) {
                $unit = data_get($group, $prefix.$definition['unit']);
                if ($unit !== null && $unit !== 'px') {
                    throw new DomainException("the {$definition['group']} of this block is set in $unit; change it in the workshop");
                }
                data_set($group, $prefix.$definition['unit'], 'px');
            }
            if ($definition['group'] === 'background') {
                data_set($group, $prefix.'type', 'color');
            }
            foreach ($definition['leaves'] as $leaf) {
                data_set($group, $prefix.$leaf, $value);
            }
        }

        Arr::set($layout, $groupPath, $group);
    }
}
