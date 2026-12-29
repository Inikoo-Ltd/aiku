<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 23 Aug 2026 14:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\AikuPublic;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class BlogPosts
{
    /**
     * URL suffix => language shown in the switcher. Keys match the app's locale files.
     */
    public const array LANGUAGES = [
        'zh-hans' => [
            'name'   => '中文',
            'notice' => '本页为方便阅读而翻译。如有出入，以英文版为准。',
            'stale'  => '英文原文在本译文之后已有更新。请以英文版为准。',
        ],
        'id' => [
            'name'   => 'Bahasa Indonesia',
            'notice' => 'Diterjemahkan untuk kemudahan. Bila ada perbedaan, versi bahasa Inggris yang berlaku.',
            'stale'  => 'Versi bahasa Inggris telah berubah setelah terjemahan ini dibuat. Versi bahasa Inggris yang berlaku.',
        ],
        'es' => [
            'name'   => 'Español',
            'notice' => 'Traducido por comodidad. Si algo difiere, la versión en inglés es la que prevalece.',
            'stale'  => 'El original en inglés ha cambiado desde esta traducción. La versión en inglés es la que prevalece.',
        ],
        'hi' => [
            'name'   => 'हिन्दी',
            'notice' => 'सुविधा के लिए अनूदित। किसी भी भिन्नता की स्थिति में अंग्रेज़ी संस्करण ही मान्य है।',
            'stale'  => 'इस अनुवाद के बाद अंग्रेज़ी मूल में बदलाव हुआ है। अंग्रेज़ी संस्करण ही मान्य है।',
        ],
        'ne' => [
            'name'   => 'नेपाली',
            'notice' => 'सुविधाका लागि अनुवाद गरिएको। कुनै भिन्नता भएमा अङ्ग्रेजी संस्करण नै मान्य हुनेछ।',
            'stale'  => 'यस अनुवादपछि अङ्ग्रेजी मूल परिवर्तन भएको छ। अङ्ग्रेजी संस्करण नै मान्य हुनेछ।',
        ],
        'sk' => [
            'name'   => 'Slovenčina',
            'notice' => 'Preložené pre pohodlie. V prípade rozdielov platí anglická verzia.',
            'stale'  => 'Anglický originál sa od tohto prekladu zmenil. Platí anglická verzia.',
        ],
        'ro' => [
            'name'   => 'Română',
            'notice' => 'Tradus pentru comoditate. În caz de diferențe, versiunea în engleză prevalează.',
            'stale'  => 'Originalul în engleză s-a schimbat de la această traducere. Versiunea în engleză prevalează.',
        ],
        'pl' => [
            'name'   => 'Polski',
            'notice' => 'Przetłumaczono dla wygody. W razie rozbieżności obowiązuje wersja angielska.',
            'stale'  => 'Angielski oryginał zmienił się od czasu tego tłumaczenia. Obowiązuje wersja angielska.',
        ],
        'lv' => [
            'name'   => 'Latviešu',
            'notice' => 'Tulkots ērtībai. Ja ir atšķirības, noteicošā ir versija angļu valodā.',
            'stale'  => 'Angļu oriģināls kopš šī tulkojuma ir mainījies. Noteicošā ir versija angļu valodā.',
        ],
        'cs' => [
            'name'   => 'Čeština',
            'notice' => 'Přeloženo pro pohodlí. V případě rozdílů platí anglická verze.',
            'stale'  => 'Anglický originál se od tohoto překladu změnil. Platí anglická verze.',
        ],
        'hu' => [
            'name'   => 'Magyar',
            'notice' => 'A kényelem kedvéért lefordítva. Eltérés esetén az angol változat az irányadó.',
            'stale'  => 'Az angol eredeti a fordítás óta megváltozott. Az angol változat az irányadó.',
        ],
        'de' => [
            'name'   => 'Deutsch',
            'notice' => 'Zur besseren Lesbarkeit übersetzt. Bei Abweichungen gilt die englische Fassung.',
            'stale'  => 'Das englische Original wurde seit dieser Übersetzung geändert. Es gilt die englische Fassung.',
        ],
        'fr' => [
            'name'   => 'Français',
            'notice' => 'Traduit pour plus de commodité. En cas de différence, la version anglaise fait foi.',
            'stale'  => 'L’original anglais a changé depuis cette traduction. La version anglaise fait foi.',
        ],
        'pt' => [
            'name'   => 'Português',
            'notice' => 'Traduzido para sua comodidade. Em caso de diferença, prevalece a versão em inglês.',
            'stale'  => 'O original em inglês mudou desde esta tradução. Prevalece a versão em inglês.',
        ],
        'it' => [
            'name'   => 'Italiano',
            'notice' => 'Tradotto per comodità. In caso di differenze, prevale la versione inglese.',
            'stale'  => 'L’originale inglese è cambiato dopo questa traduzione. Prevale la versione inglese.',
        ],
        'nl' => [
            'name'   => 'Nederlands',
            'notice' => 'Vertaald voor het gemak. Bij verschillen geldt de Engelse versie.',
            'stale'  => 'Het Engelse origineel is na deze vertaling gewijzigd. De Engelse versie geldt.',
        ],
    ];

    public const string DROPSHIPPING_DOCS = 'dropshipping/docs';

    public const string FULFILMENT_DOCS = 'fulfilment/docs';

    /**
     * @return Collection<int, array{slug:string,title:string,summary:string,date:Carbon,tags:array<int,string>,body:string,html:string}>
     */
    public static function all(string $dir = 'blog'): Collection
    {
        return self::everything($dir)
            ->where('lang', 'en')
            ->values();
    }

    /**
     * Every file including translations. Only the language switcher needs these.
     */
    public static function everything(string $dir = 'blog'): Collection
    {
        $files = File::glob(self::directory($dir).'/*.md');

        return collect(Cache::remember('aiku-public-posts:'.self::contentHash($files), now()->addDay(), fn () => array_map(fn (string $path) => self::parse($path), $files)))
            ->reject(fn (array $post) => $post['date']->isFuture())
            ->sortByDesc('date')
            ->values();
    }

    /**
     * The same article in every language it exists in, English first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function translations(array $doc, string $dir = 'blog'): Collection
    {
        return self::everything($dir)
            ->where('base_slug', $doc['base_slug'])
            ->sortBy(fn (array $other) => $other['lang'] === 'en' ? '' : $other['lang'])
            ->values();
    }

    public static function find(string $slug, string $dir = 'blog'): ?array
    {
        $path = self::directory($dir)."/{$slug}.md";

        $post = preg_match('/^[a-z0-9-]+$/', $slug) && File::isFile($path) ? self::parse($path) : null;

        return $post && $post['date']->isFuture() ? null : $post;
    }

    public static function helpFor(?string $routeName, ?string $language = null): ?array
    {
        if (!$routeName) {
            return null;
        }

        $docs = collect(self::helpIndex());

        $match = $docs->where('lang', 'en')
            ->flatMap(fn (array $doc) => collect($doc['help_routes'])->map(fn (string $prefix) => ['prefix' => $prefix, 'doc' => $doc]))
            ->filter(fn (array $candidate) => str_starts_with($routeName, $candidate['prefix']))
            ->sortByDesc(fn (array $candidate) => strlen($candidate['prefix']))
            ->first();

        if (!$match) {
            return null;
        }

        $doc = $match['doc'];
        if ($language && strtolower($language) !== 'en') {
            $doc = $docs->where('base_slug', $doc['base_slug'])->firstWhere('lang', strtolower($language)) ?? $doc;
        }

        return [
            'title' => $doc['title'],
            'url' => 'https://'.config('app.domain').'/docs/'.$doc['slug'],
        ];
    }

    /**
     * Shared by every grp request, which cannot afford to parse every doc's markdown each time.
     * Keyed by the files and their mtimes so an edited doc is picked up at once, and by the date
     * because a doc dated in the future stays hidden until its day comes.
     *
     * @return array<int, array{slug: string, base_slug: string, lang: string, title: string, help_routes: array<int, string>}>
     */
    private static function helpIndex(): array
    {
        return Cache::remember('grp-help-index:'.self::version('docs'), now()->addDay(), fn () => collect(File::glob(self::directory('docs').'/*.md'))
            ->map(fn (string $path) => self::frontMatter($path, File::get($path))[0])
            ->reject(fn (array $doc) => $doc['date']->isFuture())
            ->sortByDesc('date')
            ->values()
            ->map(fn (array $doc) => Arr::only($doc, ['slug', 'base_slug', 'lang', 'title', 'help_routes']))
            ->all());
    }

    /**
     * Changes when any file in the directory is added, removed or edited, and each day, because a doc
     * dated in the future appears on its day.
     */
    public static function version(string $dir = 'blog'): string
    {
        return md5(today()->toDateString().'|'.self::contentHash(File::glob(self::directory($dir).'/*.md')));
    }

    /**
     * Every deploy clones afresh and gives each file a new mtime, so keying caches on mtimes emptied them
     * several times a day. The contents key them instead; the mtimes only say when to hash them again.
     *
     * @param  array<int, string>  $files
     */
    public static function contentHash(array $files): string
    {
        $stamp = md5(implode('|', array_map(fn (string $path) => $path.':'.File::lastModified($path), $files)));

        return Cache::remember('aiku-public-content:'.$stamp, now()->addDay(), fn () => md5(implode('|', array_map(fn (string $path) => Str::after($path, base_path()).':'.File::hash($path), $files))));
    }

    /**
     * str_word_count only sees Latin letters, which reads every Devanagari or Chinese
     * article as "1 min". Chinese is counted per character, everything else per token.
     */
    private static function readingMinutes(string $body): int
    {
        $plain = trim(strip_tags($body));
        $han = preg_match_all('/\p{Han}/u', $plain);

        $minutes = $han > 50
            ? $han / 400
            : count(preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY)) / 220;

        return max(1, (int) round($minutes));
    }

    private static function directory(string $dir): string
    {
        return str_contains($dir, '/') ? resource_path("markdown/{$dir}") : resource_path("markdown/aiku-public/{$dir}");
    }

    private static function parse(string $path): array
    {
        [$post, $body] = self::frontMatter($path, File::get($path));

        return [
            ...$post,
            'body' => $body,
            'reading_minutes' => self::readingMinutes($body),
            'html' => Str::markdown($body),
        ];
    }

    /**
     * What the file says about itself, without turning its text into HTML, which is nearly all of the cost of parse().
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private static function frontMatter(string $path, string $raw): array
    {
        preg_match('/^---\n(.*?)\n---\n(.*)$/s', $raw, $matches);
        $meta = collect(explode("\n", $matches[1]))
            ->mapWithKeys(function (string $line) {
                [$key, $value] = array_map('trim', explode(':', $line, 2));

                return [$key => $value];
            });

        $slug = basename($path, '.md');
        $lang = collect(array_keys(self::LANGUAGES))->first(fn (string $code) => str_ends_with($slug, '-'.$code)) ?? 'en';

        return [[
            'slug' => $slug,
            'lang' => $lang,
            'base_slug' => $lang === 'en' ? $slug : Str::beforeLast($slug, '-'.$lang),
            'source_date' => isset($meta['source_date']) ? Carbon::parse($meta['source_date']) : null,
            'title' => $meta['title'],
            'summary' => $meta['summary'],
            'date' => Carbon::parse($meta['date']),
            'tags' => array_map('trim', explode(',', $meta['tags'] ?? '')),
            'help_routes' => array_values(array_filter(array_map('trim', explode(',', $meta['help_routes'] ?? '')))),
            'shops' => array_values(array_filter(array_map('trim', explode(',', $meta['shops'] ?? '')))),
            'videos' => array_values(array_filter(array_map('trim', explode(',', $meta['videos'] ?? '')))),
            'category' => $meta['category'] ?? null,
            'audience' => $meta['audience'] ?? null,
            'series' => $meta['series'] ?? null,
            'series_order' => (int) ($meta['order'] ?? 0),
        ], $matches[2]];
    }
}
