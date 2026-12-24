<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Dec 2026 00:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Notes;

use Illuminate\Http\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The web page of My notes (INI-788). It is its own document, never an Inertia page: the Content-Security-Policy that keeps
 * scripts of others away from the notes key belongs to the document.
 */
class ShowStaffNotesPage
{
    use AsAction;

    public function asController(ActionRequest $request): Response
    {
        $user = $request->user();

        return response()->view('verba-notes', [
            'data' => [
                'user_id'    => $user->id,
                'username'   => $user->username,
                'notes_url'  => route('grp.chat.staff.notes.index', absolute: false),
                'back_url'   => route('grp.chat.staff.index', absolute: false),
                'app_theme'  => $user->settings['app_theme'] ?? null,
                'chat_theme' => $user->settings['chat_theme'] ?? 'classic',
            ],
        ])->withHeaders([
            'Cache-Control'           => 'no-store, private',
            'Referrer-Policy'         => 'no-referrer',
            'Content-Security-Policy' => $this->contentSecurityPolicy(),
        ]);
    }

    private function contentSecurityPolicy(): string
    {
        $dev = $this->devServerSources();

        $policy = [
            'default-src'     => ["'none'"],
            'script-src'      => ["'self'", ...$dev['http']],
            'style-src'       => ["'self'", "'unsafe-inline'", ...$dev['http']],
            'font-src'        => ["'self'", ...$dev['http']],
            'img-src'         => ["'self'", 'data:', ...$dev['http']],
            'connect-src'     => ["'self'", $this->liveUpdatesSource(), ...$dev['http'], ...$dev['ws']],
            'base-uri'        => ["'none'"],
            'form-action'     => ["'none'"],
            'frame-ancestors' => ["'none'"],
        ];

        return collect($policy)->map(fn (array $sources, string $directive) => $directive.' '.implode(' ', array_filter($sources)))->implode('; ');
    }

    private function liveUpdatesSource(): string
    {
        $client = config('broadcasting.client');
        $scheme = ($client['scheme'] ?: 'https') === 'https' ? 'wss' : 'ws';
        $host   = $client['host'] ?: 'ws-'.($client['cluster'] ?: 'mt1').'.pusher.com';

        return $scheme.'://'.$host.':'.($client['port'] ?: 6002);
    }

    /**
     * @return array{http: list<string>, ws: list<string>}
     */
    private function devServerSources(): array
    {
        $hotFile = public_path('grp.hot');
        if (!app()->environment('local') || !is_file($hotFile)) {
            return ['http' => [], 'ws' => []];
        }

        $origin = rtrim(trim((string) file_get_contents($hotFile)), '/');

        return ['http' => [$origin], 'ws' => [(string) preg_replace('/^http/', 'ws', $origin)]];
    }
}
