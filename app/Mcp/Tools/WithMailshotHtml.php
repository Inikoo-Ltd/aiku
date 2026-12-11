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
use Illuminate\Support\Str;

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
        $words = preg_replace('/[\x{00AD}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', html_entity_decode($html).' '.$container->textContent);
        if (Str::contains($words, 'unsubscribe', true)) {
            throw new DomainException('custom HTML cannot mention unsubscribe: the unsubscribe part is aiku\'s and stays below it');
        }

        return $html;
    }

    private function checkHtmlNode(Node $node, array $context): void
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
                default  => null,
            };
        }

        foreach ($node->childNodes as $child) {
            $this->checkHtmlNode($child, $context);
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
            if (preg_match('/[\\\\<>]|\/\*/', $value) || (preg_match('/["\']/', $value) && $property !== 'font-family') || preg_match('/(?<!rgb|rgba)\(/', $value)) {
                throw new DomainException("'".trim($declaration)."' is not allowed: style values are plain sizes, colours (hex, rgb or rgba) and words; pictures go in <img> tags");
            }

            $hidden = match (true) {
                $property === 'display' && $value === 'none'                         => true,
                $property === 'color' && $value === 'transparent'                    => true,
                $property === 'font-size' && $this->cssPixels($value) < 8            => true,
                $property === 'line-height' && $this->cssPixels($value) <= 0         => true,
                (str_starts_with($property, 'margin') || $property === 'text-indent') && str_contains($value, '-') => true,
                default                                                              => false,
            };
            if ($hidden) {
                throw new DomainException("'".trim($declaration)."' is not allowed: custom HTML cannot hide text, shrink it out of sight or move over the rest of the email");
            }
        }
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
