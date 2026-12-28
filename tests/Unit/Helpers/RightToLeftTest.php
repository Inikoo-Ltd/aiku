<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Helpers\RightToLeft;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Mccarlosen\LaravelMpdf\LaravelMpdf;

const LRM = "\u{200E}";

function builderEmail(): string
{
    return '<!DOCTYPE html><html lang="en"><head><style>.a{text-align:left}</style></head><body>'
        .'<table align="left" style="padding:0 0 0 5px;direction:ltr;text-align:left;background-image:url(\'https://x.test/arrow-left.png\')"><tr>'
        .'<td style="padding-left:20px;border-right:1px solid #fff;color:brightblue">[Customer Name]</td></tr></table></body></html>';
}

test('an email in a left to right language is handed back as it was given', function (string $locale) {
    $html = builderEmail();

    expect(RightToLeft::markEmail($locale, $html))->toBe($html)
        ->and(RightToLeft::email($html))->toBe($html)
        ->and(RightToLeft::email(str_replace('[Customer Name]', 'Freya, +44 114 272 9165, 31 Main Street', $html)))->not->toContain(LRM)
        ->and(RightToLeft::markEmail($locale, null))->toBeNull();
})->with(['en', 'de', 'pl', 'bg', 'el', 'zh-Hant', 'th']);

test('an email in a right to left language is mirrored once its merge tags are filled', function (string $locale) {
    $marked = RightToLeft::markEmail($locale, builderEmail());

    expect($marked)->toBe(str_replace('<html lang="en">', '<html dir="rtl" lang="en">', builderEmail()))
        ->and($marked)->toContain('[Customer Name]');

    $sent = RightToLeft::email(str_replace('[Customer Name]', 'مرحبا Freya, +44 114 272 9165', $marked));

    expect($sent)->toContain('<style>.a{text-align:right}</style>')
        ->toContain('align="right"')
        ->toContain('padding:0 5px 0 0;direction:rtl;text-align:right')
        ->toContain("url('https://x.test/arrow-left.png')")
        ->toContain('padding-right:20px;border-left:1px solid #fff;color:brightblue')
        ->toContain('مرحبا '.LRM.'Freya, +44 114 272 9165'.LRM.'</td>');
})->with(['ar', 'he', 'ur']);

test('mirroring an email changes the declarations of a style block and never its selectors', function () {
    $css  = '.row-left .column-1 td{padding:10px 20px!important}.icons-right a,.x .y .z .w{margin:0 1px 2px 3px;float:left}@media (max-width:605px){.stack .left{text-align:left!important;padding:0 0 0 5px}}';
    $sent = RightToLeft::email('<html dir="rtl"><head><style>'.$css.'</style></head><body></body></html>');

    expect($sent)->toBe('<html dir="rtl"><head><style>.row-left .column-1 td{padding:10px 20px!important}.icons-right a,.x .y .z .w{margin:0 3px 2px 1px;float:right}@media (max-width:605px){.stack .left{text-align:right!important;padding:0 5px 0 0}}</style></head><body></body></html>');
});

test('Latin runs of a right to left document keep their reading order and nothing else is touched', function () {
    $page = fn (string $body) => '<html><head><title>GB1</title><style>td { border-left: 1px }</style></head><body>'.$body.'</body></html>';
    $out  = fn (string $body) => str_replace(['<html dir="rtl"><head><title>GB1</title><style>td { border-left: 1px }</style></head><body>', '</body></html>'], '', RightToLeft::document($page($body)));

    expect(RightToLeft::document($page('')))->toBe('<html dir="rtl"><head><title>GB1</title><style>td { border-left: 1px }</style></head><body></body></html>')
        ->and($out('<td>31 Main Street</td>'))->toBe('<td>'.LRM.'31 Main Street'.LRM.'</td>')
        ->and($out('<td>الهاتف: +44 114 272 9165</td>'))->toBe('<td>الهاتف: '.LRM.'+44 114 272 9165'.LRM.'</td>')
        ->and($out('<td>الوزن: <b>12 kg</b></td>'))->toBe('<td>الوزن: <b>'.LRM.'12 kg'.LRM.'</b></td>')
        ->and($out('<td>- £19.53</td>'))->toBe('<td>'.LRM.'- £19.53'.LRM.'</td>')
        ->and($out('<b>Freya</b> (105752)<br>'))->toBe('<b>'.LRM.'Freya'.LRM.'</b> '.LRM.'(105752)'.LRM.'<br>')
        ->and($out('<td>VAT 20% (المعدل:20%)</td>'))->toBe('<td>'.LRM.'VAT 20%'.LRM.' (المعدل:'.LRM.'20%'.LRM.')</td>')
        ->and($out('<td>Tom &amp; Co &#039;x&#039;</td>'))->toBe('<td>'.LRM.'Tom &amp; Co &#039;x'.LRM.'&#039;</td>')
        ->and($out('<td>الصفحة {PAGENO} من {nbpg}</td>'))->toBe('<td>الصفحة {PAGENO} من {nbpg}</td>')
        ->and($out('<td class="left" style="text-align:left">الوصف</td>'))->toBe('<td class="left" style="text-align:left">الوصف</td>')
        ->and($out('<span style="font-style:italic">ملاحظة</span>'))->toBe('<span style="font-style:normal">ملاحظة</span>')
        ->and($out('<style>.x1 { left: 2px }</style><td>مرحبا</td>'))->toBe('<style>.x1 { left: 2px }</style><td>مرحبا</td>');
});

test('mirroring an email never reaches into a comment, an attribute, a link, a font name or the words themselves', function () {
    $email = fn (string $head, string $body) => '<html dir="rtl"><head>'.$head.'</head><body>'.$body.'</body></html>';
    $same  = fn (string $head, string $body) => expect(RightToLeft::email($email($head, $body)))->toBe($email($head, $body));

    $same('', '<!--[if gte mso 9]><xml><o:PixelsPerInch>96</o:PixelsPerInch></xml><![endif]--><!-- note: 12 > 3 keep left -->');
    $same('', '<!--[if mso]><v:roundrect href="https://x.test/12"><center>50%</center></v:roundrect><![endif]-->');
    $same('', '<a title="a > b 12" href="https://x.test/p/12?a=1&amp;b=2">مرحبا</a><img alt="5 > 3" src="https://x.test/i/12.png" width="600">');
    $same('', '<td data-style="left" class="left">مرحبا</td><a href="https://x.test/?style=">مرحبا</a>');
    $same('', '<textarea>31 Main Street</textarea><pre>12 kg</pre>');
    $same('<style>@font-face{font-family:"Right Grotesk"}a:after{content:"left"}p{font-family:Left Bank,serif}</style>', '');
    $same('', '<p style="padding: calc(1px + 2px) 3px;font-family:\'Left Bank\'">مرحبا</p>');

    expect(RightToLeft::email($email('', '<p>Write style="float:left" to float left</p>')))->toContain('style="float:left" to float left')
        ->and(RightToLeft::email($email('', '<td align=\'left\' style=\'float:left\'>&pound;12.50 و &euro; 3</td>')))
        ->toBe($email('', '<td align=\'right\' style=\'float:right\'>'.LRM.'&pound;12.50'.LRM.' و '.LRM.'&euro; 3'.LRM.'</td>'))
        ->and(RightToLeft::document('<htmlpageheader name="h"></htmlpageheader>'))->toBe('<htmlpageheader name="h"></htmlpageheader>');

    $started = microtime(true);
    $long    = $email('', '<p>'.str_repeat('a;', 20000).'</p><p>'.str_repeat('a', 300000).';</p>');
    expect(str_replace(LRM, '', RightToLeft::email($long)))->toBe($long)
        ->and(microtime(true) - $started)->toBeLessThan(3);
});

test('a PDF takes the call it always took unless the language is right to left', function () {
    $view   = 'invoices.templates.pdf.tax-rows';
    $data   = ['invoice' => (object) ['taxCategory' => null, 'tax_amount' => 0, 'currency' => null], 'rows' => []];
    $config = ['title' => 'GB1', 'margin_left' => 8];

    app()->setLocale('en');
    PDF::shouldReceive('loadView')->once()->with($view, $data, [], $config)->andReturn(new LaravelMpdf());
    PDF::shouldReceive('loadHTML')->never();
    RightToLeft::loadPdfView($view, $data, $config);
});

test('a right to left PDF is written from the mirrored page, and only Urdu changes font', function (string $locale, bool $changesFont) {
    view()->addNamespace('rtl-test', sys_get_temp_dir());
    file_put_contents(sys_get_temp_dir().'/right-to-left-pdf.blade.php', '<html><head></head><body><p style="font-family: sans-serif;">{{ $code }}</p></body></html>');

    app()->setLocale($locale);
    PDF::shouldReceive('loadView')->never();
    PDF::shouldReceive('loadHTML')->once()->withArgs(function (string $html, array $config) use ($changesFont) {
        expect($html)->toStartWith('<html dir="rtl"><head>')
            ->toContain(LRM.'GB-01'.LRM)
            ->and(str_contains($html, 'xbriyaz'))->toBe($changesFont)
            ->and($config)->toBe(['title' => 'GB1']);

        return true;
    })->andReturn(new LaravelMpdf());

    RightToLeft::loadPdfView('rtl-test::right-to-left-pdf', ['code' => 'GB-01'], ['title' => 'GB1']);
})->with([['ar', false], ['he', false], ['ur', true]]);

test('a PDF written piece by piece takes the call it always took unless the language is right to left', function () {
    view()->addNamespace('rtl-test', sys_get_temp_dir());
    file_put_contents(sys_get_temp_dir().'/right-to-left-chunks.blade.php', '<html><head></head><body><p>{{ $code }}</p><html-separator/><p>31 Main Street</p></body></html>');
    $data = ['code' => 'GB-01'];

    app()->setLocale('en');
    PDF::shouldReceive('chunkLoadView')->once()->with('<html-separator/>', 'rtl-test::right-to-left-chunks', $data, [], ['title' => 'GB1'])->andReturn(new LaravelMpdf());
    RightToLeft::chunkLoadPdfView('<html-separator/>', 'rtl-test::right-to-left-chunks', $data, ['title' => 'GB1']);

    app()->setLocale('he');
    PDF::shouldReceive('chunkLoadHTML')->once()->with('<html-separator/>', '<html dir="rtl"><head></head><body><p>'.LRM.'GB-01'.LRM.'</p><html-separator/><p>'.LRM.'31 Main Street'.LRM.'</p></body></html>', ['title' => 'GB1'])->andReturn(new LaravelMpdf());
    RightToLeft::chunkLoadPdfView('<html-separator/>', 'rtl-test::right-to-left-chunks', $data, ['title' => 'GB1']);
});

test('a page the caller rendered keeps its call unless the language is right to left', function () {
    $html   = '<html><head></head><body><p>GB-01</p></body></html>';
    $config = ['format' => 'A4'];

    app()->setLocale('en');
    PDF::shouldReceive('loadHTML')->once()->with($html, $config)->andReturn(new LaravelMpdf());
    RightToLeft::loadPdfHtml($html, $config);

    app()->setLocale('ar');
    PDF::shouldReceive('loadHTML')->once()->with('<html dir="rtl"><head></head><body><p>'.LRM.'GB-01'.LRM.'</p></body></html>', $config)->andReturn(new LaravelMpdf());
    RightToLeft::loadPdfHtml($html, $config);
});

test('a mirrored page moves left aligned headers right and keeps brackets paired around an element', function () {
    $html = '<html><head><style>table.lines th { text-align: left; } th.right { text-align: right; } td, th { text-align: left; } h1 { letter-spacing: 1pt; }</style></head><body><p>(<small>Lawnmower 38kg</small>)</p></body></html>';

    expect(RightToLeft::document($html))
        ->toContain('table.lines th { text-align: right; }')
        ->toContain('th.right { text-align: right; }')
        ->toContain('h1 { letter-spacing:normal; }')
        ->toContain('td, th { text-align: left; }')
        ->toContain('<small>'.LRM.'(Lawnmower 38kg)'.LRM.'</small>');
});

test('a dot between two items reads right to left, so a day stays with its month', function () {
    expect(RightToLeft::document('<html><body><p>PO-11 · 8 أكتوبر</p></body></html>'))
        ->toContain('<p>'.LRM.'PO-11'.LRM." \u{200F}·\u{200F} ".LRM.'8'.LRM.' أكتوبر</p>');
});
