<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Illuminate\Support\Str;
use WeakMap;

/**
 * Rough rendered height of custom mailshot HTML (HELP-5225), so repeated sizes, lines and line breaks cannot push the
 * unsubscribe part out of sight. One instance per estimate: it caches per element and holds nothing between requests.
 */
class MailshotHtmlHeight
{
    public const int LINE_PIXELS = 20;

    public const int EMAIL_WIDTH = 600;

    public const array UNRENDERED_TAGS = ['head', 'style', 'script', 'title', 'meta', 'link', 'template', 'noscript'];

    public const array HEADING_SCALES = ['h1' => 2, 'h2' => 1.5, 'h3' => 1.17, 'h5' => 0.83, 'h6' => 0.67, 'small' => 0.83, 'sub' => 0.83, 'sup' => 0.83];

    public const array BLOCK_TAGS = ['table', 'tr', 'td', 'th', 'caption', 'div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'center', 'pre', 'hr'];

    private WeakMap $styles;

    private WeakMap $lineHeights;

    private WeakMap $fontSizes;

    private WeakMap $widths;

    private WeakMap $holdsBlocks;

    public function __construct(private readonly float $width = self::EMAIL_WIDTH)
    {
        $this->styles      = new WeakMap();
        $this->lineHeights = new WeakMap();
        $this->fontSizes   = new WeakMap();
        $this->widths      = new WeakMap();
        $this->holdsBlocks = new WeakMap();
    }

    /**
     * Rough height in pixels, laid out like a mail client would: a box is as tall as its declared height or its content,
     * whichever is more, plus vertical padding, margins and borders; blocks stack, the cells of a row sit side by side
     * unless a display style lets them stack, and text takes as many lines as it wraps to at its real font size in the
     * width left for it.
     */
    public function of(string $html): float
    {
        return $this->contentHeight($this->container($html));
    }

    public function largestFont(string $html): float
    {
        return max([0, ...array_map(fn (Element $element) => $this->fontPixels($element), iterator_to_array($this->container($html)->getElementsByTagName('*')))]);
    }

    private function container(string $html): Element
    {
        $container = HTMLDocument::createEmpty()->createElement('div');
        $container->setAttribute('style', 'width:'.max(1, round($this->width)).'px');
        $container->innerHTML = $html;

        return $container;
    }

    private function elementHeight(Element $element): float
    {
        if (in_array($element->localName, self::UNRENDERED_TAGS, true) || ($this->style($element)['display'] ?? '') === 'none') {
            return 0;
        }

        $height = max($this->declaredHeight($element), $this->contentHeight($element)) + $this->boxSpacing($element);

        if ($element->localName === 'tr') {
            $table   = $element->closest('table');
            $spacing = $this->pixelSizes($this->style($table)['border-spacing'] ?? '');
            $height += 2 * $this->firstPixels((string) $table?->getAttribute('cellpadding'))
                + $this->firstPixels((string) $table?->getAttribute('cellspacing'))
                + ($spacing[1] ?? $spacing[0] ?? 0);
        }

        return $height;
    }

    private function contentHeight(Element $element): float
    {
        if ($element->localName === 'br') {
            return $this->lineHeight($element);
        }

        $children    = iterator_to_array($element->childNodes);
        $boxes       = array_values(array_filter($children, fn (Node $child) => $child instanceof Element && $this->holdsBlocks($child)));
        $inlineNodes = array_values(array_filter($children, fn (Node $child) => !in_array($child, $boxes, true)));
        $boxHeights  = array_map(fn (Element $box) => $this->elementHeight($box), $boxes);

        $height = ($this->cellsSideBySide($element) ? max([0, ...$boxHeights]) : $this->stackedHeight($boxes, $boxHeights, $this->availableWidth($element))) + $this->inlineHeight($inlineNodes, $element);

        if (in_array($element->localName, self::BLOCK_TAGS, true) && !$boxes) {
            return max($this->lineHeight($element), $height);
        }

        return $height;
    }

    /**
     * Boxes stack, except inline-blocks of a declared width, which sit side by side while they fit in the width.
     *
     * @param  array<int, Element>  $boxes
     * @param  array<int, float>  $boxHeights
     */
    private function stackedHeight(array $boxes, array $boxHeights, float $available): float
    {
        $height    = 0.0;
        $rowWidth  = 0.0;
        $rowHeight = 0.0;
        foreach ($boxes as $index => $box) {
            $width = $this->inlineBoxWidth($box, $available);
            if ($width === null || ($rowWidth > 0 && $rowWidth + $width > $available + 1)) {
                $height += $rowHeight;
                $rowWidth = $rowHeight = 0.0;
            }
            if ($width === null) {
                $height += $boxHeights[$index];

                continue;
            }
            $rowWidth += $width;
            $rowHeight = max($rowHeight, $boxHeights[$index]);
        }

        return $height + $rowHeight;
    }

    private function inlineBoxWidth(Element $box, float $available): ?float
    {
        $style = $this->style($box);
        if (!in_array($style['display'] ?? '', ['inline-block', 'inline-table'], true)) {
            return null;
        }

        foreach ([$style['width'] ?? '', $style['max-width'] ?? '', (string) $box->getAttribute('width')] as $declared) {
            $declared = trim($declared);
            if (preg_match('/^(\d*\.?\d+)%$/', $declared, $percent)) {
                return $available * (float) $percent[1] / 100 + $this->horizontalSpacing($style);
            }
            if (preg_match('/^\d*\.?\d+(px)?$/', $declared)) {
                return $this->firstPixels($declared) + $this->horizontalSpacing($style);
            }
        }

        return null;
    }

    private function computeHoldsBlocks(Element $element): bool
    {
        return in_array($element->localName, self::BLOCK_TAGS, true) || $element->querySelector(implode(',', self::BLOCK_TAGS)) !== null;
    }

    private function cellsSideBySide(Element $row): bool
    {
        return $row->localName === 'tr'
            && !array_filter(iterator_to_array($row->childNodes), fn (Node $cell) => $cell instanceof Element && isset($this->style($cell)['display']));
    }

    /**
     * Text and inline tags side by side: as many lines as the text wraps to at its largest font and letter spacing in the
     * width left, plus every <br> (and every newline where whitespace is kept), plus the heights and spacing of inline boxes.
     *
     * @param  array<int, Node>  $nodes
     */
    private function inlineHeight(array $nodes, Element $parent): float
    {
        $elements = [];
        $text     = '';
        foreach ($nodes as $node) {
            $text .= $node->textContent;
            if ($node instanceof Element) {
                $elements = [...$elements, $node, ...iterator_to_array($node->getElementsByTagName('*'))];
            }
        }

        $lineBreaks = count(array_filter($elements, fn (Element $element) => $element->localName === 'br'));
        if ($this->keepsWhitespace($parent, $elements)) {
            $lineBreaks += substr_count($text, "\n");
        }

        $styled      = [$parent, ...$elements];
        $visibleText = trim((string) preg_replace('/\s+/u', ' ', $text));
        $glyphWidth  = max(array_map(fn (Element $element) => $this->fontPixels($element) * 0.6 + $this->letterSpacing($element), $styled));
        $perLine     = max(1, (int) floor($this->availableWidth($parent) / $glyphWidth));
        $lines       = ($visibleText === '' ? 0 : (int) ceil(mb_strlen($visibleText) / $perLine)) + $lineBreaks;

        $boxes = array_sum(array_map(fn (Element $element) => $this->declaredHeight($element) + $this->boxSpacing($element), $elements));

        return $lines * max(array_map(fn (Element $element) => $this->lineHeight($element), $styled)) + $boxes;
    }

    /**
     * @param  array<int, Element>  $inlineElements
     */
    private function keepsWhitespace(Element $parent, array $inlineElements): bool
    {
        $keeps = fn (Element $element) => $element->localName === 'pre'
            || preg_match('/^(pre|pre-wrap|pre-line|break-spaces)$/', $this->style($element)['white-space'] ?? '');

        for ($ancestor = $parent; $ancestor !== null; $ancestor = $ancestor->parentElement) {
            if ($keeps($ancestor)) {
                return true;
            }
        }

        return (bool) array_filter($inlineElements, $keeps);
    }

    private function declaredHeight(Element $element): float
    {
        $style = $this->style($element);

        return max($this->firstPixels($style['height'] ?? ''), $this->firstPixels($style['min-height'] ?? ''), $this->firstPixels((string) $element->getAttribute('height')));
    }

    private function boxSpacing(Element $element): float
    {
        $style = $this->style($element);

        return $this->verticalSpacing($style) + $this->firstPixels(ltrim($style['vertical-align'] ?? '', '-'));
    }

    /**
     * One line: the line height or font size in force, at least LINE_PIXELS.
     */
    private function computeLineHeight(Element $element): float
    {
        $font       = $this->fontPixels($element);
        $lineHeight = $element;
        while ($lineHeight !== null && !isset($this->style($lineHeight)['line-height'])) {
            $lineHeight = $lineHeight->parentElement;
        }
        $declared = $lineHeight ? $this->style($lineHeight)['line-height'] : '';

        $pixels = match (true) {
            (bool) preg_match('/^(\d*\.?\d+)$/', $declared, $size)     => (float) $size[1] * $font,
            (bool) preg_match('/^(\d*\.?\d+)em$/', $declared, $size)   => (float) $size[1] * $font,
            (bool) preg_match('/^(\d*\.?\d+)%$/', $declared, $size)    => (float) $size[1] / 100 * $font,
            default                                                    => $this->firstPixels($declared),
        };

        return max(self::LINE_PIXELS, $pixels, $font * 1.2);
    }

    /**
     * The font size in force: em and % of the parent's, the legacy <font size>, and the larger defaults of headings.
     */
    private function computeFontPixels(Element $element): float
    {
        $inherited = $element->parentElement ? $this->fontPixels($element->parentElement) : 16.0;
        $declared  = $this->style($element)['font-size'] ?? '';

        if (preg_match('/^(\d*\.?\d+)(em|%)$/', $declared, $size)) {
            return $inherited * (float) $size[1] / ($size[2] === '%' ? 100 : 1);
        }
        if ($declared !== '' && $this->firstPixels($declared) > 0) {
            return $this->firstPixels($declared);
        }
        if ($element->localName === 'font' && preg_match('/^\s*([+-]?)(\d+)\s*$/', (string) $element->getAttribute('size'), $size)) {
            $level = $size[1] === '' ? (int) $size[2] : 3 + ($size[1] === '+' ? 1 : -1) * (int) $size[2];

            return [10, 13, 16, 18, 24, 32, 48][max(1, min(7, $level)) - 1];
        }

        return $inherited * (self::HEADING_SCALES[$element->localName] ?? 1);
    }

    private function letterSpacing(Element $element): float
    {
        $declared = $this->style($element)['letter-spacing'] ?? '';

        return str_starts_with($declared, '-') ? 0 : (str_ends_with($declared, 'em') ? (float) $declared * $this->fontPixels($element) : $this->firstPixels($declared));
    }

    /**
     * The width left for content: the parent's, cut to a declared width (or a cell's share of its row) and less the
     * horizontal padding, margins, borders and cell padding.
     */
    private function computeAvailableWidth(Element $element): float
    {
        $width = $element->parentElement ? $this->availableWidth($element->parentElement) : self::EMAIL_WIDTH;
        $style = $this->style($element);
        $tag   = $element->localName;

        $declaredWidths = [$style['width'] ?? '', $style['max-width'] ?? '', (string) $element->getAttribute('width')];
        if (in_array($tag, ['td', 'th'], true) && !array_filter($declaredWidths, fn (string $declared) => trim($declared) !== '')) {
            $width /= max(1, $element->parentElement?->childElementCount ?? 1);
        }
        $parentWidth = $width;
        foreach ($declaredWidths as $declared) {
            $declared = trim($declared);
            if (preg_match('/^(\d*\.?\d+)%$/', $declared, $percent)) {
                $width = min($width, $parentWidth * (float) $percent[1] / 100);
            } elseif (preg_match('/^\d*\.?\d+(px)?$/', $declared)) {
                $width = min($width, $this->firstPixels($declared));
            }
        }

        $width -= $this->horizontalSpacing($style);
        if (in_array($tag, ['td', 'th'], true)) {
            $width -= 2 * $this->firstPixels((string) $element->closest('table')?->getAttribute('cellpadding'));
        }

        return max(1, $width);
    }

    /**
     * @return array<string, string>
     */
    private function style(?Element $element): array
    {
        if ($element === null) {
            return [];
        }

        return $this->styles[$element] ??= $this->styleDeclarations((string) $element->getAttribute('style'));
    }

    /**
     * @return array<string, string>
     */
    private function styleDeclarations(string $style): array
    {
        $declarations = [];
        foreach (explode(';', $style) as $declaration) {
            if (str_contains($declaration, ':')) {
                $declarations[strtolower(trim(Str::before($declaration, ':')))] = strtolower(trim(preg_replace('/!\s*important\s*$/i', '', Str::after($declaration, ':'))));
            }
        }

        return $declarations;
    }

    private function verticalSpacing(array $style): float
    {
        $spacing = 2 * $this->firstPixels($style['border'] ?? '');
        foreach (['padding', 'margin', 'border-width'] as $shorthand) {
            $sizes = $this->pixelSizes($style[$shorthand] ?? '');
            $spacing += count($sizes) >= 3 ? $sizes[0] + $sizes[2] : 2 * ($sizes[0] ?? 0);
        }
        foreach (['padding-top', 'padding-bottom', 'margin-top', 'margin-bottom', 'border-top', 'border-bottom', 'border-top-width', 'border-bottom-width'] as $side) {
            $spacing += $this->firstPixels($style[$side] ?? '');
        }

        return $spacing;
    }

    private function horizontalSpacing(array $style): float
    {
        $spacing = 2 * $this->firstPixels($style['border'] ?? '');
        foreach (['padding', 'margin', 'border-width'] as $shorthand) {
            $sizes = $this->pixelSizes($style[$shorthand] ?? '');
            $spacing += match (count($sizes)) {
                0       => 0,
                1       => 2 * $sizes[0],
                2, 3    => 2 * $sizes[1],
                default => $sizes[1] + $sizes[3],
            };
        }
        foreach (['padding-left', 'padding-right', 'margin-left', 'margin-right', 'border-left', 'border-right', 'border-left-width', 'border-right-width'] as $side) {
            $spacing += $this->firstPixels($style[$side] ?? '');
        }

        return $spacing;
    }

    private function firstPixels(string $value, float $unitlessScale = 1): float
    {
        return $this->pixelSizes($value, $unitlessScale)[0] ?? 0;
    }

    /**
     * Every length in a value in pixels; colours are skipped and % counts as nothing, being relative.
     *
     * @return array<int, float>
     */
    private function pixelSizes(string $value, float $unitlessScale = 1): array
    {
        preg_match_all('/(\d*\.?\d+)([a-z%]*)/', (string) preg_replace('/#[0-9a-f]+|\brgba?\([^)]*\)/', '', strtolower($value)), $sizes, PREG_SET_ORDER);

        return array_map(fn (array $size) => (float) $size[1] * match ($size[2]) {
            ''          => $unitlessScale,
            'px'        => 1,
            'pt'        => 4 / 3,
            'em', 'rem' => 16,
            default     => 0,
        }, $sizes);
    }

    private function lineHeight(Element $element): float
    {
        return $this->lineHeights[$element] ??= $this->computeLineHeight($element);
    }

    private function fontPixels(Element $element): float
    {
        return $this->fontSizes[$element] ??= $this->computeFontPixels($element);
    }

    private function availableWidth(Element $element): float
    {
        return $this->widths[$element] ??= $this->computeAvailableWidth($element);
    }

    private function holdsBlocks(Element $element): bool
    {
        return $this->holdsBlocks[$element] ??= $this->computeHoldsBlocks($element);
    }
}
