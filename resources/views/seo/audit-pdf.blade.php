@php
    $scoreMeta = [
        'site_health'      => [__('Site Health'), __('Aiku crawler')],
        'visibility'       => [__('Visibility'), __('DataForSEO Labs and AI mentions, tracked keywords')],
        'authority_rating' => [__('Authority Rating'), __('DataForSEO Backlinks')],
    ];
    $figureLabels = [
        'keywords' => __('Organic keywords'), 'estimated_traffic' => __('Estimated traffic'), 'traffic_value' => __('Traffic value (USD)'),
        'top_3' => __('Keywords in the top 3'), 'top_10' => __('Keywords in the top 10'),
        'new_keywords' => __('New keywords'), 'up_keywords' => __('Keywords moved up'), 'down_keywords' => __('Keywords moved down'), 'lost_keywords' => __('Lost keywords'),
        'paid_keywords' => __('Paid keywords'), 'paid_traffic' => __('Paid traffic'), 'paid_traffic_value' => __('Paid traffic cost (USD)'),
        'rank' => __('DataForSEO rank (includes group links)'), 'backlinks' => __('Backlinks'), 'referring_domains' => __('Referring domains'),
        'referring_main_domains' => __('Referring main domains'), 'broken_backlinks' => __('Broken backlinks'), 'spam_score' => __('Spam score'),
        'ai_mentions' => __('AI mentions'), 'ai_search_volume' => __('AI search volume'),
        'ai_overview_keywords' => __('AI Overview citations'), 'ai_overview_traffic' => __('AI Overview traffic'),
        'chatgpt_mention_rate' => __('Named by ChatGPT (%)'), 'chatgpt_citation_rate' => __('Cited by ChatGPT (%)'),
        'cannibalised_keywords' => __('Keywords lost to our other domains'), 'cannibalised_traffic' => __('Traffic at stake to our other domains'),
        'ga4_organic_sessions' => __('Organic sessions, last 28 days (GA4)'), 'ga4_organic_conversions' => __('Organic conversions, last 28 days (GA4)'),
    ];
    $componentLabels = [
        'O1' => __('Non-brand traffic'), 'O2' => __('Keywords in the top 10'), 'O3' => __('Share of voice, tracked keywords'),
        'A1' => __('AI mentions'), 'A2' => __('AI Overview share'), 'link_power' => __('Link power'), 'link_health' => __('Link health'), 'crawl' => __('Audit crawl'),
    ];
    $reasons = [
        'too_few_pages' => __('Not shown: fewer than 50 pages were crawled.'),
        'no_audit_crawl' => __('Not shown yet: the site has not been crawled.'),
        'blocked_by_site' => __('Blocked by site: it refused our crawler (401/403 or a firewall).'),
        'blocked' => __('Blocked: the site kept answering 429 or 503, so the crawl stopped.'),
        'blocked_by_robots' => __('Not shown: robots.txt does not let our crawler open any page.'),
    ];
    $gates = [
        'homepage_blocked_by_robots' => __('robots.txt blocks the homepage'),
        'homepage_unavailable' => __('The homepage does not answer 200 or is not indexable'),
        'error_urls' => __('A fifth or more of the crawled URLs fail'),
        'homepage_not_https' => __('The homepage is not served over HTTPS'),
    ];
    $bandColour = fn ($band) => ['excellent' => '#15803d', 'good' => '#16a34a', 'fair' => '#b45309', 'weak' => '#b91c1c'][$band] ?? '#6b7280';
    $n = fn ($value) => is_numeric($value) ? \Illuminate\Support\Number::format((float) $value, maxPrecision: 2, locale: app()->getLocale()) : '-';
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale(app()->getLocale() === 'en' ? 'en_GB' : app()->getLocale())->isoFormat('ll') : '-';
    $change = function ($current, $previous) use ($n) {
        if (!is_numeric($current) || !is_numeric($previous) || (float) $current === (float) $previous) {
            return ['', '#6b7280'];
        }
        $difference = round($current - $previous, 2);

        return [($difference > 0 ? '+' : '').$n($difference), $difference > 0 ? '#15803d' : '#b91c1c'];
    };
    $componentLabel = fn (array $component) => $component['label'] ?? ($componentLabels[$component['key'] ?? ''] ?? ($component['key'] ?? ''));
    $site = $figures['site'] ?? [];
    $performance = $figures['performance'] ?? [];
    $profile = $figures['profile'] ?? null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('SEO audit') }} {{ $site['domain'] ?? '' }}</title>
    <style>
        body { font-family: sans-serif; font-size: 9pt; color: #1f2937; }
        h1 { font-size: 18pt; margin: 0; }
        h2 { font-size: 11pt; margin: 14pt 0 4pt; color: #374151; }
        .muted { color: #6b7280; }
        .small { font-size: 7.5pt; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 3pt 4pt; vertical-align: top; }
        th { text-align: left; font-weight: normal; color: #6b7280; font-size: 8pt; border-bottom: 0.5pt solid #d1d5db; }
        .rows td { border-bottom: 0.5pt solid #f3f4f6; }
        .num { text-align: right; }
        .card { border: 0.5pt solid #e5e7eb; padding: 6pt; }
        .big { font-size: 22pt; font-weight: bold; }
        .source { font-size: 7.5pt; color: #6b7280; margin-top: 3pt; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td>
                <h1>{{ $site['domain'] ?? '' }}</h1>
                <div class="muted">{{ collect([__('SEO audit'), $date($audit->finished_at), $figures['country_code'] ?? null, $audit->plan ? Str::ucfirst(__($audit->plan->value)) : null])->filter()->implode(' · ') }}</div>
            </td>
            <td class="num muted small">
                {{ __('Score formula') }} {{ $audit->formula_version ?? '-' }}<br>
                @if ($comparison)
                    {{ __('Compared with the audit of :date', ['date' => $date($comparison['previous_date'])]) }}
                    @if ($comparison['formula_changed'])<br><span style="color:#b45309">{{ __('The two audits use different score formulas.') }}</span>@endif
                @endif
            </td>
        </tr>
    </table>

    @if (!empty($summary['sentences']))
        <h2>{{ __('Summary and recommendations') }}</h2>
        <p style="margin:0">{{ implode(' ', $summary['sentences']) }}</p>
        @if ($summary['recommendations'])
            <table class="rows" style="margin-top:6pt">
                <tr><th style="width:4%"></th><th>{{ __('What to do first') }}</th><th>{{ __('Score') }}</th><th class="num">{{ __('Points lost') }}</th></tr>
                @foreach ($summary['recommendations'] as $recommendation)
                    <tr>
                        <td class="muted">{{ $loop->iteration }}.</td>
                        <td>{{ $recommendation['text'] }}</td>
                        <td class="muted">{{ $recommendation['score'] }}</td>
                        <td class="num" style="color:#b91c1c">{{ $recommendation['points'] === null ? '' : '−'.$n($recommendation['points']) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
    @endif

    <h2>{{ __('Scores') }}</h2>
    <table>
        <tr>
            @foreach ($scoreMeta as $key => [$label, $source])
                @php $score = $scores[$key] ?? null; @endphp
                <td class="card" style="width:33%">
                    <strong>{{ $label }}</strong><br><span class="small muted">{{ $source }}</span>
                    @if ($score)
                        @if ($score['gate'])<div class="small" style="color:#b91c1c">{{ $gates[$score['gate']] ?? $score['gate'] }}</div>@endif
                        @if ($score['score'] !== null)
                            <div><span class="big" style="color:{{ $bandColour($score['band']) }}">{{ round($score['score']) }}</span>
                                <span style="color:{{ $bandColour($score['band']) }}">{{ __(ucfirst($score['band'] ?? '')) }}</span>
                                @if ($score['margin']) <span class="small muted">± {{ $n($score['margin']) }}</span>@endif
                                @php [$text, $colour] = $change($score['score'], $score['previous_score']); @endphp
                                @if ($text) <span style="color:{{ $colour }}">{{ $text }}</span>@endif
                            </div>
                        @else
                            <div class="muted">{{ $reasons[$score['details']['reason'] ?? ''] ?? __('Not available for this audit.') }}</div>
                        @endif
                        @if (isset($score['details']['sub_scores']))
                            <div class="small muted">{{ __('Technical :technical · On-page :on_page', ['technical' => $n($score['details']['sub_scores']['technical']), 'on_page' => $n($score['details']['sub_scores']['on_page'])]) }}</div>
                        @endif
                        @if ($score['benchmark'])
                            <div class="small muted">{{ match ($score['benchmark']['type'] ?? null) { 'competitors' => __('Against :count competitors', ['count' => $score['benchmark']['domains']]), 'country' => __('Against :count sites of the same country', ['count' => $score['benchmark']['domains']]), default => __('No benchmark: fewer than 3 domains to compare with') } }}</div>
                        @endif
                        @if ($score['missing'])
                            <div class="small" style="color:#b45309">{{ __('Not available: :parts', ['parts' => collect($score['missing'])->map(fn ($key) => $componentLabels[$key] ?? $key)->implode(', ')]) }}</div>
                        @endif
                        @php $lost = collect($score['components'])->filter(fn ($c) => ($c['points_lost'] ?? 0) > 0)->sortByDesc('points_lost')->take(5); @endphp
                        @if ($lost->isNotEmpty())
                            <table class="rows small" style="margin-top:4pt">
                                <tr><th colspan="2">{{ __('Most points lost') }}</th></tr>
                                @foreach ($lost as $component)
                                    <tr>
                                        <td>{{ $componentLabel($component) }}
                                            @if (!empty($component['pages'])) <span class="muted">· {{ __(':count pages', ['count' => $component['pages']]) }}</span>
                                            @elseif (array_key_exists('value', $component)) <span class="muted">· {{ $n($component['value']) }}@if (array_key_exists('benchmark_median', $component)) / {{ __('median') }} {{ $n($component['benchmark_median']) }}@endif</span>@endif
                                        </td>
                                        <td class="num" style="color:#b91c1c">−{{ $n($component['points_lost']) }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                    @else
                        <div class="muted">{{ __('Not available for this audit.') }}</div>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>

    <h2>{{ __('Summary') }}</h2>
    <table>
        <tr>
            @foreach (['keywords', 'estimated_traffic', 'traffic_value', 'paid_traffic'] as $key)
                <td class="card" style="width:25%">
                    <span class="small muted">{{ $figureLabels[$key] }}</span><br>
                    <span style="font-size:14pt;font-weight:bold">{{ str_ends_with($key, 'value') && is_numeric($site[$key] ?? null) ? '$' : '' }}{{ $n($site[$key] ?? null) }}</span>
                    @if ($comparison)
                        @php [$text, $colour] = $change($comparison['figures'][$key]['current'] ?? null, $comparison['figures'][$key]['previous'] ?? null); @endphp
                        <span style="color:{{ $colour }}">{{ $text }}</span>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>
    <div class="source">{{ __('Estimated traffic: monthly visits from Google. Traffic value: what that traffic would cost in Google Ads.') }}</div>

    @if (array_filter($performance))
        <h2>{{ __('Core Web Vitals') }}</h2>
        <table>
            <tr>
                @foreach (['mobile' => __('Mobile'), 'desktop' => __('Desktop')] as $device => $label)
                    @php $speed = $performance[$device] ?? null; @endphp
                    <td class="card" style="width:50%">
                        <strong>{{ $label }}</strong>
                        @if ($speed)
                            <div>LCP {{ $speed['lcp_ms'] !== null ? $n($speed['lcp_ms'] / 1000).' s' : '-' }}
                                · INP {{ $speed['inp_ms'] !== null ? $n($speed['inp_ms']).' ms' : '-' }}
                                · CLS {{ $n($speed['cls']) }}</div>
                            <div class="small muted">{{ $speed['field_scope'] === 'visitors' ? __("Measured in our own visitors' browsers: Chrome has too few users of this site.") : __('Chrome users of the whole site, from the Chrome UX Report.') }}</div>
                        @else
                            <div class="muted">{{ $chromeAnswered ? __('Chrome has too few users of this site to report it.') : __('Not measured: the Chrome UX Report did not answer for this audit.') }}</div>
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
        <div class="source">{{ __('Source: Chrome UX Report, real users over 28 days, :date.', ['date' => $date($performance['mobile']['date'] ?? $performance['desktop']['date'] ?? null)]) }}</div>
    @endif

    @php $aiKeys = array_values(array_filter(['ai_overview_keywords', 'ai_mentions', 'chatgpt_mention_rate'], fn ($key) => is_numeric($site[$key] ?? null))); @endphp
    @if ($aiKeys)
        <h2>{{ __('AI visibility') }}</h2>
        <table>
            <tr>
                @foreach ($aiKeys as $key)
                    <td class="card" style="width:{{ intdiv(100, count($aiKeys)) }}%">
                        <span class="small muted">{{ $figureLabels[$key] }}</span><br>
                        <span style="font-size:14pt;font-weight:bold">{{ $n($site[$key]) }}{{ $key === 'chatgpt_mention_rate' ? '%' : '' }}</span>
                        @if ($comparison)
                            @php [$text, $colour] = $change($comparison['figures'][$key]['current'] ?? null, $comparison['figures'][$key]['previous'] ?? null); @endphp
                            <span style="color:{{ $colour }}">{{ $text }}</span>
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
        @php $cited = array_slice(array_values(array_filter($figures['top_keywords'] ?? [], fn ($keyword) => $keyword['in_ai_overview'] ?? false)), 0, 5); @endphp
        @if ($cited)
            <div class="small">{{ __('Top keywords citing the site in an AI Overview') }}: {{ implode(', ', array_column($cited, 'keyword')) }}</div>
        @endif
        <div class="source">{{ __('Source: DataForSEO Labs (AI Overview citations) and LLM Mentions, ChatGPT answers to our prompts over 28 days.') }}</div>
    @endif

    @if ($profile)
        <h2>{{ __('Domain') }}</h2>
        <table>
            <tr>
                <td class="card" style="width:35%">
                    @if (($profile['whois_included'] ?? true) === false)
                        <span class="muted">{{ __('WHOIS is included in the Paid plan.') }}</span>
                    @else
                        <span class="muted">{{ __('Registrar') }}</span> {{ $profile['registrar'] ?? '-' }}<br>
                        <span class="muted">{{ __('Registered') }}</span> {{ $date($profile['registered_at']) }}<br>
                        <span class="muted">{{ __('Expires') }}</span> {{ $date($profile['expires_at']) }}
                        <div class="source">{{ __('WHOIS from DataForSEO, :date.', ['date' => $date($profile['whois_date'] ?? null)]) }}</div>
                    @endif
                </td>
                <td class="card">
                    <strong>{{ __('Technologies') }}</strong><br>
                    @forelse (collect($profile['technologies'] ?? [])->flatMap(fn ($kinds) => $kinds) as $kind => $names)
                        <span class="muted">{{ ucfirst(str_replace('_', ' ', $kind)) }}</span> {{ implode(', ', $names) }}<br>
                    @empty
                        <span class="muted">{{ __('DataForSEO has not detected the technologies of this site.') }}</span>
                    @endforelse
                    <div class="source">{{ __('Source: DataForSEO Domain Analytics, :date.', ['date' => $date($profile['technologies_date'] ?? null)]) }}</div>
                </td>
            </tr>
        </table>
    @endif

    @if (($site['ga4_organic_sessions'] ?? null) !== null)
        <h2>{{ __('Google Analytics 4') }}</h2>
        <p>{{ __('Last 28 days: :sessions organic sessions and :conversions organic conversions. Source: Google Analytics 4.', ['sessions' => $n($site['ga4_organic_sessions']), 'conversions' => $n($site['ga4_organic_conversions'] ?? null)]) }}</p>
    @endif

    @if (($site['cannibalised_keywords'] ?? null) !== null)
        <h2>{{ __('Cannibalisation') }}</h2>
        <p>{{ __(':count keywords where another of our domains ranks above this site in its market, :traffic visits a month at stake.', ['count' => $n($site['cannibalised_keywords']), 'traffic' => $n($site['cannibalised_traffic'] ?? null)]) }}</p>
        @if (!empty($figures['cannibalisation']))
            <table class="rows">
                <tr><th>{{ __('Keyword') }}</th><th>{{ __('Our other domain') }}</th><th class="num">{{ __('Its position') }}</th><th class="num">{{ __('Our position') }}</th><th class="num">{{ __('Traffic at stake') }}</th></tr>
                @foreach ($figures['cannibalisation'] as $row)
                    <tr>
                        <td>{{ $row['keyword'] }}</td>
                        <td>{{ $row['sibling_domain'] }}</td>
                        <td class="num">{{ $row['sibling_position'] }}</td>
                        <td class="num">{{ $row['position'] ?? '-' }}</td>
                        <td class="num">{{ $n($row['traffic']) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
        <div class="source">{{ __('Source: ranked keywords of our domains in the same language, DataForSEO Labs.') }}</div>
    @endif

    @if (!empty($site['positions']))
        <h2>{{ __('Organic positions') }}</h2>
        <table class="rows">
            <tr>@foreach ($site['positions'] as $range => $count)<th class="num">{{ str_replace('_', '–', $range) }}</th>@endforeach</tr>
            <tr>@foreach ($site['positions'] as $count)<td class="num">{{ $n($count) }}</td>@endforeach</tr>
        </table>
        <div class="source">{{ __('Since the previous DataForSEO update: :new new, :up up, :down down, :lost lost.', ['new' => $n($site['new_keywords'] ?? null), 'up' => $n($site['up_keywords'] ?? null), 'down' => $n($site['down_keywords'] ?? null), 'lost' => $n($site['lost_keywords'] ?? null)]) }}</div>
    @endif

    <h2>{{ __('Figures') }}</h2>
    <table class="rows">
        <tr>
            <th>{{ __('Figure') }}</th>
            <th class="num">{{ $date($audit->finished_at) }}</th>
            @if ($comparison)<th class="num">{{ $date($comparison['previous_date']) }}</th><th class="num">{{ __('Change') }}</th>@endif
        </tr>
        @foreach ($figureLabels as $key => $label)
            <tr>
                <td>{{ $label }}</td>
                <td class="num">{{ $n($site[$key] ?? null) }}</td>
                @if ($comparison)
                    @php [$text, $colour] = $change($comparison['figures'][$key]['current'] ?? null, $comparison['figures'][$key]['previous'] ?? null); @endphp
                    <td class="num muted">{{ $n($comparison['figures'][$key]['previous'] ?? null) }}</td>
                    <td class="num" style="color:{{ $colour }}">{{ $text }}</td>
                @endif
            </tr>
        @endforeach
    </table>
    <div class="source">{{ __('Source: DataForSEO. Keywords from :overview, backlinks from :backlinks, AI mentions from :ai. Figures differ from Semrush, which uses other data.', ['overview' => $date($site['data_dates']['overview'] ?? null), 'backlinks' => $date($site['data_dates']['backlinks'] ?? null), 'ai' => $date($site['data_dates']['ai'] ?? null)]) }}</div>

    @if (!empty($figures['top_keywords']))
        <h2>{{ __('Top organic keywords') }}</h2>
        <table class="rows small">
            <tr><th>{{ __('Keyword') }}</th><th>{{ __('Page') }}</th><th class="num">{{ __('Position') }}</th><th class="num">{{ __('Volume') }}</th><th class="num">{{ __('Est. traffic') }}</th></tr>
            @foreach (array_slice($figures['top_keywords'], 0, $topKeywords) as $keyword)
                <tr>
                    <td>{{ $keyword['keyword'] }}@if (in_array('ai_overview', $keyword['serp_features'] ?? [], true)) <span class="muted">({{ __('AI') }})</span>@endif</td>
                    <td class="muted">{{ Str::limit(preg_replace('#^https?://(www\.)?#', '', (string) $keyword['url']), 60) }}</td>
                    <td class="num">{{ $keyword['position'] }}</td>
                    <td class="num">{{ $n($keyword['search_volume']) }}</td>
                    <td class="num">{{ $n($keyword['estimated_traffic']) }}</td>
                </tr>
            @endforeach
        </table>
        <div class="source">{{ __('The :count keywords that bring the most estimated traffic; (:ai): the results page shows an AI Overview. Source: DataForSEO Labs.', ['count' => min($topKeywords, count($figures['top_keywords'])), 'ai' => __('AI')]) }}</div>
    @endif

    @if (!empty($figures['top_pages']))
        <h2>{{ __('Top pages') }}</h2>
        <table class="rows small">
            <tr><th>{{ __('Page') }}</th><th class="num">{{ __('Keywords') }}</th><th class="num">{{ __('Est. traffic') }}</th></tr>
            @foreach ($figures['top_pages'] as $page)
                <tr>
                    <td>{{ Str::limit(preg_replace('#^https?://(www\.)?#', '', (string) $page['url']), 90) }}</td>
                    <td class="num">{{ $n($page['keywords']) }}</td>
                    <td class="num">{{ $n($page['estimated_traffic']) }}</td>
                </tr>
            @endforeach
        </table>
        <div class="source">{{ __('Estimated traffic of the stored keywords landing on each page; source: DataForSEO Labs.') }}</div>
    @endif

    @if (!empty($figures['competitors']))
        <h2>{{ __('Competitors') }}</h2>
        <table class="rows">
            <tr><th>{{ __('Domain') }}</th><th class="num">{{ $figureLabels['keywords'] }}</th><th class="num">{{ $figureLabels['estimated_traffic'] }}</th><th class="num">{{ $figureLabels['top_10'] }}</th><th class="num">{{ $figureLabels['referring_main_domains'] }}</th><th class="num">{{ $figureLabels['ai_mentions'] }}</th><th class="num">{{ $figureLabels['ai_overview_keywords'] }}</th></tr>
            @foreach ([$site, ...$figures['competitors']] as $index => $row)
                <tr @if ($index === 0) style="font-weight:bold" @endif>
                    <td>{{ $row['domain'] ?? '' }}</td>
                    <td class="num">{{ $n($row['keywords'] ?? null) }}</td>
                    <td class="num">{{ $n($row['estimated_traffic'] ?? null) }}</td>
                    <td class="num">{{ $n($row['top_10'] ?? null) }}</td>
                    <td class="num">{{ $n($row['referring_main_domains'] ?? null) }}</td>
                    <td class="num">{{ $n($row['ai_mentions'] ?? null) }}</td>
                    <td class="num">{{ $n($row['ai_overview_keywords'] ?? null) }}</td>
                </tr>
            @endforeach
        </table>
        <div class="source">{{ __('Source: DataForSEO Labs, Backlinks, AI mentions and AI Overview citations.') }}</div>
    @endif

    <p class="small muted" style="margin-top:16pt">{{ __('Generated by aiku on :date. Every figure carries its source and data date; figures differ from Semrush, which uses other data.', ['date' => $date(now())]) }}</p>
</body>
</html>
