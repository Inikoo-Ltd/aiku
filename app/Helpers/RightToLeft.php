<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 27 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Helpers;

use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Mccarlosen\LaravelMpdf\LaravelMpdf;

/**
 * Customer documents and emails written in a right-to-left language (INI-790). Nothing here touches a document or an
 * email in any other language: each entry point hands back what it was given, or makes the call it always made.
 */
final class RightToLeft
{
    private const string DIRECTION_MARK = '<html dir="rtl"';

    /**
     * The font of the PDFs has no Urdu letters such as U+06C1, so Urdu takes another one that ships with mPDF.
     */
    private const array PDF_FONTS = ['ur' => 'xbriyaz'];

    /**
     * A th rule that aligns its headers left, when the rule is for headers alone and so its cells follow the direction.
     */
    private const string LEFT_ALIGNED_HEADERS = '/((?<![\w-])(?<!,)(?<!,\s)th(?:\.[\w-]+)?\s*\{[^{}]*?text-align\s*:\s*)left\b/i';

    private const string BRACKETED_ELEMENT = '/\(\s*(<(small|b|strong|span|em)\b[^>]*>)\s*([^<]*?)\s*(<\/\2>)\s*\)/iu';

    private const string LEFT_TO_RIGHT_MARK = "\u{200E}";

    private const string RIGHT_TO_LEFT_DOT = "\u{200F}·\u{200F}";

    private const string TAG = '<[a-z\/!?](?:"[^"]*"|\'[^\']*\'|[^\'">])*+>';

    private const string CURRENCY_ENTITY = '&(?:pound|euro|yen|dollar|cent|#163|#8364|#165|#36|#xa3|#x20ac);';

    private const string LEFT_TO_RIGHT_RUN = '/(?<![{\p{Latin}\p{N}&#])(?:\((?=[\p{Latin}\p{N}\p{Sc}#+\-−&]))?(?:[+\-−]\s?(?=[\p{N}\p{Sc}&]))?(?:'.self::CURRENCY_ENTITY.'\s?(?=\p{N}))?[\p{Latin}\p{N}\p{Sc}#](?:[^\p{Arabic}\p{Hebrew}<>{}]*[\p{Latin}\p{N}\p{Sc}%).:!?])?(?![\p{Latin}\p{N}]{0,12};)/iu';

    /**
     * The PDF of a view in the language the caller has just set as the app locale.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $config
     */
    public static function loadPdfView(string $view, array $data, array $config): LaravelMpdf
    {
        if (!WebsiteLanguage::isRightToLeft()) {
            return PDF::loadView($view, $data, [], $config);
        }

        return PDF::loadHTML(self::pdfPage(view($view, $data)->render()), $config);
    }

    /**
     * The same for a page the caller has rendered itself.
     *
     * @param  array<string, mixed>  $config
     */
    public static function loadPdfHtml(string $html, array $config): LaravelMpdf
    {
        return PDF::loadHTML(WebsiteLanguage::isRightToLeft() ? self::pdfPage($html) : $html, $config);
    }

    /**
     * The same for a view written into the PDF piece by piece.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $config
     */
    public static function chunkLoadPdfView(string $separator, string $view, array $data, array $config): LaravelMpdf
    {
        if (!WebsiteLanguage::isRightToLeft()) {
            return PDF::chunkLoadView($separator, $view, $data, [], $config);
        }

        return PDF::chunkLoadHTML($separator, self::pdfPage(view($view, $data)->render()), $config);
    }

    private static function pdfPage(string $html): string
    {
        $html = self::document($html);
        $font = self::PDF_FONTS[app()->getLocale()] ?? null;

        if (!$font) {
            return $html;
        }

        return str_replace(['font-family: sans-serif', '</head>'], ['font-family: '.$font, '<style>body, td, th { font-family: '.$font.'; }</style></head>'], $html);
    }

    /**
     * A whole HTML page for a PDF, mirrored by its direction, with codes, numbers, amounts and addresses kept in reading
     * order. Italics become upright: the slanted cut of the PDF font has no Arabic or Hebrew letters and prints boxes. Letter
     * spacing goes: it pulls joined Arabic letters apart.
     * Headers aligned left move right, over their cells, and brackets around an element move inside it so they stay paired.
     */
    public static function document(string $html): string
    {
        $html = (string) preg_replace(
            ['/font-style\s*:\s*italic/i', '/letter-spacing\s*:[^;"\'}<]+/i', self::LEFT_ALIGNED_HEADERS, self::BRACKETED_ELEMENT],
            ['font-style:normal', 'letter-spacing:normal', '$1right', '$1($3)$4'],
            $html
        );

        return self::keepLeftToRightRunsInOrder(self::withDirection($html));
    }

    /**
     * Marks an email body as right to left before its merge tags are filled; self::email() finishes it afterwards.
     */
    public static function markEmail(string $locale, ?string $html): ?string
    {
        return $html !== null && WebsiteLanguage::isRightToLeft($locale) ? self::withDirection($html) : $html;
    }

    /**
     * A marked email, once its merge tags are filled: left and right swap in its styles, and Latin runs keep their order.
     */
    public static function email(string $html): string
    {
        if (!str_contains($html, self::DIRECTION_MARK)) {
            return $html;
        }

        $mirrored = preg_replace_callback(
            '/(<style\b[^>]*>)(.*?)(?=<\/style>)/isu',
            fn (array $match) => $match[1].(preg_replace_callback('/\{[^{}]*}/u', fn (array $rules) => self::mirrorCss($rules[0]), $match[2]) ?? $match[2]),
            $html
        );
        $mirrored = preg_replace_callback('/'.self::TAG.'/iu', fn (array $tag) => self::mirrorTag($tag[0]), $mirrored ?? $html);

        return self::keepLeftToRightRunsInOrder($mirrored ?? $html);
    }

    private static function withDirection(string $html): string
    {
        return (string) preg_replace('/<html\b(?![^>]*\sdir=)/i', self::DIRECTION_MARK, $html, 1);
    }

    /**
     * Only the style and align attributes of the tag itself: never a data-style, a link or the words of the email.
     */
    private static function mirrorTag(string $tag): string
    {
        $mirrored = preg_replace_callback(
            ['/(\sstyle\s*=\s*")([^"]*)/iu', '/(\sstyle\s*=\s*\')([^\']*)/iu'],
            fn (array $match) => $match[1].self::mirrorCss($match[2]),
            $tag
        );

        return preg_replace_callback('/(\salign=["\'])(left|right)(?=["\'])/i', fn (array $match) => $match[1].(strtolower($match[2]) === 'left' ? 'right' : 'left'), $mirrored ?? $tag) ?? $tag;
    }

    private static function mirrorCss(string $css): string
    {
        $mirrored = preg_replace('/\b(padding|margin)\s*:\s*([^\s;{}()]+)\s+([^\s;{}()]+)\s+([^\s;{}()]+)\s+([^\s;!{}()]+)/i', '$1:$2 $5 $4 $3', $css) ?? $css;
        $mirrored = preg_replace('/\bdirection\s*:\s*ltr\b/i', 'direction:rtl', $mirrored) ?? $mirrored;

        return preg_replace_callback(
            '/url\([^)]*\)(*SKIP)(*F)|"[^"]*"(*SKIP)(*F)|\'[^\']*\'(*SKIP)(*F)|\bfont(?:-family)?\s*:[^;}]*(*SKIP)(*F)|(?<![a-z])(left|right)(?![a-z])/i',
            fn (array $match) => strtolower($match[1]) === 'left' ? 'right' : 'left',
            $mirrored
        ) ?? $css;
    }

    /**
     * In a right-to-left paragraph "31 Main Street" reads "Main Street 31" and "+44 114" reads "114 44+". A left-to-right
     * mark on each side of such a run keeps it as written. Only the words of the body are touched: never a tag, a comment
     * (Outlook's own blocks are comments), a style or a script. A "·" separates items that read right to left: in "PO-11 · 8
     * أكتوبر" the day belongs to the month, not to the reference.
     */
    private static function keepLeftToRightRunsInOrder(string $html): string
    {
        $parts = preg_split('/(?=<body\b)/i', $html, 2);
        if (count($parts) !== 2) {
            return $html;
        }

        $markRun = function (array $run): string {
            $unopened = max(0, substr_count($run[0], ')') - substr_count($run[0], '('));
            $kept     = rtrim($run[0], ')');
            $closing  = strlen($run[0]) - strlen($kept);
            $outside  = min($unopened, $closing);

            return self::LEFT_TO_RIGHT_MARK.$kept.str_repeat(')', $closing - $outside).self::LEFT_TO_RIGHT_MARK.str_repeat(')', $outside);
        };

        $body = preg_replace_callback(
            '/<!--.*?-->(*SKIP)(*F)|<(style|script|textarea|pre|title)\b.*?<\/\1>(*SKIP)(*F)|'.self::TAG.'(*SKIP)(*F)|<[^<]*(*SKIP)(*F)|[^<]+/isu',
            fn (array $text) => implode(self::RIGHT_TO_LEFT_DOT, array_map(
                fn (string $item) => preg_replace_callback(self::LEFT_TO_RIGHT_RUN, $markRun, $item) ?? $item,
                explode('·', $text[0])
            )),
            $parts[1]
        );

        return $parts[0].($body ?? $parts[1]);
    }
}
