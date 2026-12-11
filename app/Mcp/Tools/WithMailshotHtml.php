<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use Dom\Comment;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Normalizer;

/**
 * Custom HTML the assistant may put in a mailshot (HELP-5225). Email layout tags and inline styles only. Links and
 * pictures are checked like those of the other blocks. The HTML is parsed and saved as the parser writes it back, so an
 * unclosed tag or comment cannot swallow the unsubscribe part below it. It can never mention unsubscribe: that part
 * stays aiku's.
 */
trait WithMailshotHtml
{
    public const int MAX_HTML_LENGTH = 100000;

    public const array HTML_TAGS = [
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'caption', 'colgroup', 'col',
        'div', 'span', 'p', 'br', 'hr', 'a', 'img', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'small', 'sup', 'sub', 'ul', 'ol', 'li', 'blockquote', 'center', 'font', 'pre', 'code',
    ];

    public const array HTML_ATTRIBUTES = [
        'style', 'align', 'valign', 'width', 'height', 'border', 'cellpadding', 'cellspacing', 'bgcolor', 'color', 'face', 'size',
        'colspan', 'rowspan', 'role', 'dir', 'lang', 'title', 'alt', 'href', 'src', 'target',
    ];

    public const array STYLE_PROPERTIES = [
        'color', 'background-color', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height', 'text-align', 'text-decoration',
        'text-transform', 'text-indent', 'letter-spacing', 'vertical-align', 'width', 'max-width', 'min-width', 'height', 'min-height', 'display',
        'table-layout', 'border-collapse', 'border-spacing', 'white-space', 'word-break', 'overflow-wrap', 'mso-line-height-rule', 'mso-table-lspace', 'mso-table-rspace',
    ];

    public const string STYLE_PROPERTY_PATTERN = '/^(padding|margin)(-(top|right|bottom|left))?$|^border(-(top|right|bottom|left))?(-(width|style|color))?$|^border(-(top|bottom)-(left|right))?-radius$/';

    /**
     * Sizes stay within what an email layout needs, so no block pushes the unsubscribe part out of sight.
     */
    public const int MAX_LAYOUT_PIXELS = 1200;

    public const int MAX_SPACING_PIXELS = 200;

    public const array LAYOUT_SIZE_PROPERTIES = ['width', 'min-width', 'max-width', 'height', 'min-height'];

    public const array SIZE_ATTRIBUTES = ['width' => self::MAX_LAYOUT_PIXELS, 'height' => self::MAX_LAYOUT_PIXELS, 'cellpadding' => 100, 'cellspacing' => 100, 'border' => 100];

    public const array SHRINKING_TAGS = ['small', 'sub', 'sup'];

    /**
     * How tall all the custom HTML of one email may get, roughly: sizes alone are capped, but repeated they could still
     * push the unsubscribe part out of sight.
     */
    public const int MAX_HTML_HEIGHT = 15000;

    /**
     * @param  array{link_domains: array<int, string>, media_host: ?string, email_pictures: array<int, string>}  $context
     */
    protected function checkedHtml(string $html, array $context): string
    {
        $html = trim($html);
        if ($html === '' || mb_strlen($html) > self::MAX_HTML_LENGTH) {
            throw new DomainException('html is required, up to '.self::MAX_HTML_LENGTH.' characters');
        }
        if (Str::contains($html, 'unsubscribe', true)) {
            throw new DomainException('custom HTML cannot mention unsubscribe: the unsubscribe part is aiku\'s and stays below it');
        }

        if (preg_match('/<body[\s>]/i', $html)) {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
            foreach ($document->head?->childNodes ?? [] as $element) {
                if ($element instanceof Element && !in_array($element->localName, ['meta', 'title'], true)) {
                    throw new DomainException('<'.$element->localName.'> in the head is not allowed: put styles inline, only what is inside <body> goes into the block');
                }
            }
            $html = (string) $document->body?->innerHTML;
        }

        $container            = HTMLDocument::createEmpty()->createElement('div');
        $container->innerHTML = $html;
        foreach ($container->childNodes as $node) {
            $this->checkHtmlNode($node, $context);
        }

        $html = trim($container->innerHTML);
        if ($html === '' || mb_strlen($html) > self::MAX_HTML_LENGTH) {
            throw new DomainException('html is required, up to '.self::MAX_HTML_LENGTH.' characters');
        }
        if (Str::contains($this->readableWords(html_entity_decode($html).' '.$container->textContent), 'unsubscribe', true)) {
            throw new DomainException('custom HTML cannot mention unsubscribe: the unsubscribe part is aiku\'s and stays below it');
        }
        if ((new MailshotHtmlHeight())->largestFont($html) > self::MAX_SPACING_PIXELS) {
            throw new DomainException('text in custom HTML can be at most '.self::MAX_SPACING_PIXELS.'px high, sizes in em and % included');
        }
        if (self::estimatedHtmlHeight($html) > self::MAX_HTML_HEIGHT) {
            throw new DomainException(self::tooTallMessage());
        }

        return $html;
    }

    public static function tooTallMessage(): string
    {
        return 'the custom HTML of this email would be too tall: its sizes, lines and line breaks add up to more than '.self::MAX_HTML_HEIGHT.'px, which pushes the unsubscribe part out of sight; make the design shorter';
    }

    /**
     * Rough height of every custom HTML block the assistant may change in this email, each at the width of its column.
     * $estimates keeps the estimates of one run of changes, by HTML and width, so unchanged blocks are not measured again.
     *
     * @param  array<string, float>  $estimates
     */
    public static function customHtmlHeight(array $layout, array &$estimates = []): float
    {
        $editable = self::htmlBlocks($layout);
        $height   = 0.0;
        foreach (Arr::get($layout, 'page.rows', []) as $rowIndex => $row) {
            foreach (Arr::get($row, 'columns', []) as $columnIndex => $column) {
                foreach (Arr::get($column, 'modules', []) as $moduleIndex => $module) {
                    $moduleId = self::moduleId($module, $rowIndex, $columnIndex, $moduleIndex);
                    if (isset($editable[$moduleId])) {
                        $width = MailshotHtmlHeight::EMAIL_WIDTH * self::columnWidthPercent($column) / 100;
                        $height += $estimates[md5($editable[$moduleId]).'@'.$width] ??= self::estimatedHtmlHeight($editable[$moduleId], $width);
                    }
                }
            }
        }

        return $height;
    }

    public static function estimatedHtmlHeight(string $html, float $width = MailshotHtmlHeight::EMAIL_WIDTH): float
    {
        return (new MailshotHtmlHeight($width))->of($html);
    }

    /**
     * The text as a reader sees it: compatibility forms folded (fullwidth letters) and invisible characters and
     * combining marks taken out, so they cannot split a word the reader still reads whole.
     */
    private function readableWords(string $text): string
    {
        $folded = Normalizer::normalize($text, Normalizer::FORM_KD) ?: $text;

        return (string) preg_replace('/[\p{Mn}\p{Me}\p{Cf}\x{115F}\x{1160}\x{3164}\x{FFA0}]+/u', '', $folded);
    }

    private function checkHtmlNode(Node $node, array $context, bool $insideShrinkingTag = false): void
    {
        if ($node instanceof Text) {
            return;
        }
        if ($node instanceof Comment) {
            throw new DomainException('HTML comments are not allowed, Outlook conditional comments included');
        }
        if (!$node instanceof Element) {
            throw new DomainException('only tags and text are allowed in custom HTML');
        }

        $tag = $node->localName;
        if (!in_array($tag, self::HTML_TAGS, true)) {
            throw new DomainException('<'.$tag.'> is not allowed in custom HTML; use '.implode(', ', self::HTML_TAGS).' with inline styles');
        }
        $isShrinkingTag = in_array($tag, self::SHRINKING_TAGS, true);
        if ($isShrinkingTag && $insideShrinkingTag) {
            throw new DomainException('<'.$tag.'> inside <small>, <sub> or <sup> is not allowed: the text would shrink out of sight');
        }

        $this->checkHtmlAttributes($node, $tag, $context);

        foreach ($node->childNodes as $child) {
            $this->checkHtmlNode($child, $context, $insideShrinkingTag || $isShrinkingTag);
        }
    }

    private function checkHtmlAttributes(Element $node, string $tag, array $context): void
    {
        foreach ($node->attributes as $attribute) {
            $name  = strtolower($attribute->name);
            $value = (string) $attribute->value;
            if (!in_array($name, self::HTML_ATTRIBUTES, true)) {
                throw new DomainException('the '.$name.' attribute is not allowed in custom HTML');
            }

            match ($name) {
                'style'  => $this->checkInlineStyle($value),
                'href'   => $tag === 'a' ? $this->checkedLink($value, $context) : throw new DomainException('href is only allowed on <a>'),
                'src'    => $tag === 'img' ? $this->checkedPicture($value, $context) : throw new DomainException('src is only allowed on <img>'),
                'target' => in_array($value, ['_blank', '_self'], true) ? null : throw new DomainException('target may only be _blank or _self'),
                default  => isset(self::SIZE_ATTRIBUTES[$name]) ? $this->checkSizeAttribute($name, $value) : null,
            };
        }
    }

    private function checkSizeAttribute(string $name, string $value): void
    {
        $value = trim($value);
        $fits  = match (true) {
            (bool) preg_match('/^(\d*\.?\d+)%$/', $value, $percent)      => (float) $percent[1] <= 100,
            (bool) preg_match('/^(\d*\.?\d+)(px)?$/', $value, $pixels)   => (float) $pixels[1] <= self::SIZE_ATTRIBUTES[$name],
            default                                                      => false,
        };
        if (!$fits) {
            throw new DomainException("$name=\"$value\" is not allowed: $name is a number of pixels up to ".self::SIZE_ATTRIBUTES[$name].' or a percentage up to 100%');
        }
    }

    /**
     * Only the properties email layouts need, with plain values: no functions but colours, no quotes but font names,
     * so nothing loads from outside, and nothing is hidden, shrunk out of sight or painted over the rest of the email.
     */
    private function checkInlineStyle(string $style): void
    {
        foreach (explode(';', $style) as $declaration) {
            if (trim($declaration) === '') {
                continue;
            }
            $property = strtolower(trim(Str::before($declaration, ':')));
            $value    = strtolower(trim(preg_replace('/!\s*important\s*$/i', '', Str::after($declaration, ':'))));

            if (!in_array($property, self::STYLE_PROPERTIES, true) && !preg_match(self::STYLE_PROPERTY_PATTERN, $property)) {
                throw new DomainException("the style property $property is not allowed in custom HTML; use ".implode(', ', self::STYLE_PROPERTIES).', padding, margin and border');
            }
            if (preg_match('/[\\\\<>]|\/\*/', $value) || (preg_match('/["\']/', $value) && $property !== 'font-family') || str_contains((string) preg_replace('/\brgba?\(/', '', $value), '(')) {
                throw new DomainException("'".trim($declaration)."' is not allowed: style values are plain sizes, colours (hex, rgb or rgba) and words; pictures go in <img> tags");
            }

            if ($this->hidesText($property, $value)) {
                throw new DomainException("'".trim($declaration)."' is not allowed: custom HTML cannot hide text, shrink it out of sight or move over the rest of the email");
            }

            $this->checkStyleSizes($property, $value, trim($declaration));
        }
    }

    private function hidesText(string $property, string $value): bool
    {
        return match (true) {
            $property === 'display' && $value === 'none'                         => true,
            $property === 'color' && $this->isSeeThrough($value)                 => true,
            $property === 'font-size' && ($this->cssPixels($value) < 8 || $this->shrinksParentText($value)) => true,
            $property === 'line-height' && $this->lineHeightPixels($value) < 8   => true,
            $property === 'letter-spacing' && str_starts_with($value, '-') && $this->cssPixels(ltrim($value, '-')) > 2 => true,
            (str_starts_with($property, 'margin') || $property === 'text-indent') && str_contains($value, '-') => true,
            default                                                              => false,
        };
    }

    private function checkStyleSizes(string $property, string $value, string $declaration): void
    {
        $isLayoutSize = in_array($property, self::LAYOUT_SIZE_PROPERTIES, true);
        if (!$isLayoutSize && !preg_match('/^(padding|margin|border|text-indent|letter-spacing|font-size|line-height|vertical-align)/', $property)) {
            return;
        }

        $limit = $isLayoutSize ? self::MAX_LAYOUT_PIXELS : self::MAX_SPACING_PIXELS;
        preg_match_all('/(\d*\.?\d+)([a-z%]*)/', (string) preg_replace('/#[0-9a-f]+|\brgba?\([^)]*\)/', '', $value), $sizes, PREG_SET_ORDER);
        foreach ($sizes as [, $number, $unit]) {
            $pixels = match ($unit) {
                '', 'px'    => (float) $number,
                'pt'        => (float) $number * 4 / 3,
                'em', 'rem' => (float) $number * 16,
                '%'         => $property === 'font-size' ? (float) $number * 0.16 : ((float) $number <= 100 ? 0 : INF),
                default     => INF,
            };
            if ($pixels > $limit) {
                throw new DomainException("'$declaration' is not allowed: sizes are px, pt, em, rem or % (up to 100%), at most ".self::MAX_LAYOUT_PIXELS.'px for widths and heights and '.self::MAX_SPACING_PIXELS.'px for spacing, borders and text, so nothing pushes the rest of the email out of sight');
            }
        }
    }

    /**
     * Text colour at less than half opacity: transparent, rgba/rgb with alpha, or #rgba / #rrggbbaa.
     */
    private function isSeeThrough(string $colour): bool
    {
        if ($colour === 'transparent') {
            return true;
        }
        if (preg_match('/^#([0-9a-f]{4}|[0-9a-f]{8})$/', $colour, $hex)) {
            $alpha = strlen($hex[1]) === 4 ? hexdec($hex[1][3]) / 15 : hexdec(substr($hex[1], 6, 2)) / 255;

            return $alpha < 0.5;
        }
        if (preg_match('/^rgba?\((.*)\)$/', $colour, $rgb)) {
            $channels = preg_split('/\s*[,\/]\s*|\s+/', trim($rgb[1]));
            if (count($channels) === 4) {
                $alpha = str_ends_with($channels[3], '%') ? (float) $channels[3] / 100 : (float) $channels[3];

                return $alpha < 0.5;
            }
        }

        return false;
    }

    /**
     * em and % sizes below the parent's shrink again in every nested tag, so only px, pt, rem or growing em/% pass.
     */
    private function shrinksParentText(string $value): bool
    {
        return preg_match('/^(\d*\.?\d+)\s*(em|%)$/', $value, $size) === 1 && (float) $size[1] < ($size[2] === '%' ? 100 : 1);
    }

    private function lineHeightPixels(string $value): float
    {
        return match (true) {
            $value === 'normal'                         => 16,
            (bool) preg_match('/^\d*\.?\d+$/', $value) => (float) $value * 16,
            default                                     => $this->cssPixels($value),
        };
    }

    private function cssPixels(string $value): float
    {
        if (!preg_match('/^(\d*\.?\d+)\s*(px|pt|em|rem|%)?$/', $value, $size)) {
            throw new DomainException("'$value' is not a size: use px, pt, em, rem or %");
        }

        return (float) $size[1] * match ($size[2] ?? '') {
            'em', 'rem' => 16,
            '%'         => 0.16,
            default     => 1,
        };
    }
}
