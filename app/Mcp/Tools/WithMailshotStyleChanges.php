<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Styles the assistant may set, each written where the Email Workshop's properties panel writes it and limited to the
 * values that panel offers. No free CSS, no fonts, no background images, and nothing on a locked block or row, so the
 * unsubscribe part cannot be hidden.
 */
trait WithMailshotStyleChanges
{
    public const array ALIGNMENTS = ['left', 'center', 'right'];

    public const array LINE_HEIGHTS = ['100%', '120%', '150%', '180%', '200%'];

    public const array FONT_WEIGHTS = ['400', '700'];

    /**
     * Each property names where it is written (relative to the block, the row or the email) and which values it takes.
     *
     * @return array<string, array{path: string, rule: string, part?: int}>
     */
    public static function styleProperties(string $target): array
    {
        $padding = fn (string $path) => [
            'padding-top'    => ['path' => "$path.padding-top", 'rule' => 'px:0:120'],
            'padding-right'  => ['path' => "$path.padding-right", 'rule' => 'px:0:120'],
            'padding-bottom' => ['path' => "$path.padding-bottom", 'rule' => 'px:0:120'],
            'padding-left'   => ['path' => "$path.padding-left", 'rule' => 'px:0:120'],
        ];
        $text = fn (string $type, array $properties) => [
            ...Arr::only([
                'color'          => ['path' => "descriptor.$type.style.color", 'rule' => 'color'],
                'font-size'      => ['path' => "descriptor.$type.style.font-size", 'rule' => 'px:8:72'],
                'font-weight'    => ['path' => "descriptor.$type.style.font-weight", 'rule' => 'enum:'.implode(',', self::FONT_WEIGHTS)],
                'text-align'     => ['path' => "descriptor.$type.style.text-align", 'rule' => 'enum:'.implode(',', self::ALIGNMENTS)],
                'line-height'    => ['path' => "descriptor.$type.style.line-height", 'rule' => 'enum:'.implode(',', self::LINE_HEIGHTS)],
                'letter-spacing' => ['path' => "descriptor.$type.style.letter-spacing", 'rule' => 'px:-5:20'],
            ], $properties),
            ...$padding('descriptor.style'),
        ];

        return match ($target) {
            'heading'   => $text('heading', ['color', 'font-size', 'font-weight', 'text-align', 'letter-spacing']),
            'paragraph' => $text('paragraph', ['color', 'font-size', 'font-weight', 'text-align', 'line-height']),
            'text'      => $text('text', ['color', 'font-size', 'font-weight', 'text-align', 'line-height', 'letter-spacing']),
            'list'      => $text('list', ['color', 'font-size', 'line-height']),
            'button'    => [
                'background-color'     => ['path' => 'descriptor.button.style.background-color', 'rule' => 'color'],
                'color'                => ['path' => 'descriptor.button.style.color', 'rule' => 'color'],
                'font-size'            => ['path' => 'descriptor.button.style.font-size', 'rule' => 'px:8:72'],
                'border-radius'        => ['path' => 'descriptor.button.style.border-radius', 'rule' => 'px:0:60'],
                'text-align'           => ['path' => 'descriptor.style.text-align', 'rule' => 'enum:'.implode(',', self::ALIGNMENTS)],
                'inner-padding-top'    => ['path' => 'descriptor.button.style.padding-top', 'rule' => 'px:0:60'],
                'inner-padding-right'  => ['path' => 'descriptor.button.style.padding-right', 'rule' => 'px:0:60'],
                'inner-padding-bottom' => ['path' => 'descriptor.button.style.padding-bottom', 'rule' => 'px:0:60'],
                'inner-padding-left'   => ['path' => 'descriptor.button.style.padding-left', 'rule' => 'px:0:60'],
                ...$padding('descriptor.style'),
            ],
            'divider'   => [
                'line-thickness' => ['path' => 'descriptor.divider.style.border-top', 'rule' => 'px:1:20', 'part' => 0],
                'line-style'     => ['path' => 'descriptor.divider.style.border-top', 'rule' => 'enum:solid,dashed,dotted', 'part' => 1],
                'line-color'     => ['path' => 'descriptor.divider.style.border-top', 'rule' => 'color', 'part' => 2],
                'width'          => ['path' => 'descriptor.divider.style.width', 'rule' => 'percent:5:100'],
                'text-align'     => ['path' => 'descriptor.computedStyle.align', 'rule' => 'enum:'.implode(',', self::ALIGNMENTS)],
                ...$padding('descriptor.style'),
            ],
            'spacer'    => [
                'height' => ['path' => 'descriptor.spacer.style.height', 'rule' => 'px:0:300'],
            ],
            'image'     => [
                'width'         => ['path' => 'descriptor.image.percWidth', 'rule' => 'image-width'],
                'text-align'    => ['path' => 'descriptor.computedStyle.class', 'rule' => 'image-align'],
                'border-radius' => ['path' => 'descriptor.style.border-radius', 'rule' => 'px:0:60'],
                ...$padding('descriptor.style'),
            ],
            'row'       => [
                'background-color'         => ['path' => 'container.style.background-color', 'rule' => 'background'],
                'content-background-color' => ['path' => 'content.style.background-color', 'rule' => 'background'],
                'border-radius'            => ['path' => 'content.style.border-radius', 'rule' => 'px:0:60'],
                'vertical-align'           => ['path' => 'content.computedStyle.verticalAlign', 'rule' => 'enum:top,middle,bottom'],
            ],
            'email'     => [
                'background-color'         => ['path' => 'page.body.container.style.background-color', 'rule' => 'background'],
                'content-background-color' => ['path' => 'page.body.content.computedStyle.messageBackgroundColor', 'rule' => 'background'],
            ],
            default     => [],
        };
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function styleCatalogue(): array
    {
        return collect(['email', 'row', 'heading', 'paragraph', 'text', 'list', 'button', 'image', 'divider', 'spacer'])
            ->mapWithKeys(fn (string $target) => [$target => [...array_keys(self::styleProperties($target)), ...(isset(self::styleProperties($target)['padding-top']) ? ['padding'] : [])]])
            ->all();
    }

    private function styleItem(array &$layout, array $change, array $aliases): string
    {
        $styles = $change['styles'] ?? [];
        if (!is_array($styles) || !$styles) {
            throw new DomainException('styles is required: a list of {property, value}');
        }

        if (($change['id'] ?? null) === 'email') {
            if ($this->hasLegacyUnsubscribe($layout)) {
                throw new DomainException('this email keeps its unsubscribe link in custom HTML that takes the email colours, so the email background cannot change here; change it in the workshop');
            }
            $applied = $this->applyStyles($layout, 'email', $styles);

            return 'style the email: '.$applied;
        }

        $found = $this->locate($layout, $change['id'] ?? null, $aliases);

        if ($found['kind'] === 'row') {
            if ($this->rowIsLocked($layout['page']['rows'][$found['row']])) {
                throw new DomainException('that row holds the unsubscribe part or another locked block and cannot be restyled');
            }
            $applied = $this->applyStyles($layout['page']['rows'][$found['row']], 'row', $styles);

            return 'style row '.($found['row'] + 1).': '.$applied;
        }

        $module = $this->assertBlockFree($layout, $found);
        $block  = self::blockType($module);
        if (!self::styleProperties($block)) {
            throw new DomainException('a '.$block.' block cannot be restyled here; change it in the workshop');
        }
        $applied = $this->applyStyles($layout['page']['rows'][$found['row']]['columns'][$found['column']]['modules'][$found['module']], $block, $styles);

        return Str::squish('style '.$block.' '.$this->quoted($module).': '.$applied);
    }

    private function applyStyles(array &$target, string $kind, array $styles): string
    {
        $properties = self::styleProperties($kind);
        $applied    = [];

        foreach ($styles as $style) {
            $property = (string) Arr::get($style, 'property');
            $value    = trim((string) Arr::get($style, 'value'));
            $expanded = $property === 'padding' && isset($properties['padding-top']) ? ['padding-top', 'padding-right', 'padding-bottom', 'padding-left'] : [$property];

            foreach ($expanded as $name) {
                $definition = $properties[$name] ?? throw new DomainException("'$property' cannot be set on a $kind; it takes ".implode(', ', self::styleCatalogue()[$kind] ?? []));
                $this->setStyle($target, $definition, $this->styleValue($definition['rule'], $value, $name));
            }
            $applied[] = "$property $value";
        }

        return implode(', ', $applied);
    }

    private function setStyle(array &$target, array $definition, string|int $value): void
    {
        if ($definition['rule'] === 'image-width') {
            data_set($target, $definition['path'], $value);
            data_set($target, 'descriptor.computedStyle.class', $this->imageAlignment($target).' fixedwidth');

            return;
        }

        if ($definition['rule'] === 'image-align') {
            data_set($target, $definition['path'], $value.' fixedwidth');

            return;
        }

        if (isset($definition['part'])) {
            $parts                      = array_pad(explode(' ', (string) data_get($target, $definition['path'], '')), 3, '');
            $defaults                   = ['1px', 'solid', '#BBBBBB'];
            $parts                      = array_map(fn (string $part, int $index) => $part === '' ? $defaults[$index] : $part, array_slice($parts, 0, 3), [0, 1, 2]);
            $parts[$definition['part']] = $value;
            data_set($target, $definition['path'], implode(' ', $parts));

            return;
        }

        data_set($target, $definition['path'], $value);
    }

    private function imageAlignment(array $module): string
    {
        $class = (string) data_get($module, 'descriptor.computedStyle.class', 'center');

        return collect(['left', 'right'])->first(fn (string $align) => str_contains($class, $align)) ?? 'center';
    }

    private function styleValue(string $rule, string $value, string $property): string|int
    {
        [$type, $first, $second] = array_pad(explode(':', $rule, 3), 3, null);
        $number                  = preg_match('/^(-?\d{1,3})(px|%)?$/', $value, $matches) ? (int) $matches[1] : null;

        return match (true) {
            $type === 'color' && (bool) preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value)                               => $value,
            $type === 'background' && ($value === 'transparent' || preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value)) => $value,
            $type === 'px' && $number !== null && ($matches[2] ?? 'px') === 'px' && $number >= (int) $first && $number <= (int) $second => $number.'px',
            $type === 'percent' && $number !== null && ($matches[2] ?? '%') === '%' && $number >= (int) $first && $number <= (int) $second => $number.'%',
            $type === 'image-width' && $number !== null && ($matches[2] ?? '%') === '%' && $number >= 5 && $number <= 100   => $number,
            $type === 'image-align' && in_array($value, self::ALIGNMENTS, true)                                             => $value,
            $type === 'enum' && in_array($value, explode(',', $first), true)                                                => $value,
            default                                                                                                         => throw new DomainException("'$value' is not a valid $property: ".$this->ruleHint($type, $first, $second)),
        };
    }

    private function ruleHint(string $type, ?string $first, ?string $second): string
    {
        return match ($type) {
            'color'       => 'use a hex colour such as #1A73E8',
            'background'  => 'use a hex colour such as #F5F5F5, or transparent',
            'px'          => "use $first to {$second}px",
            'percent', 'image-width' => 'use '.($first ?? 5).' to '.($second ?? 100).'%',
            'image-align' => 'use '.implode(', ', self::ALIGNMENTS),
            default       => 'use '.str_replace(',', ', ', (string) $first),
        };
    }

    private function hasLegacyUnsubscribe(array $layout): bool
    {
        return collect(Arr::get($layout, 'page.rows', []))->contains(fn (array $row) => collect($row['columns'] ?? [])->contains(
            fn (array $column) => collect($column['modules'] ?? [])->contains(fn (array $module) => self::blockType($module) === 'html' && Str::contains((string) Arr::get($module, 'descriptor.html.html'), 'unsubscribe', true))
        ));
    }
}
