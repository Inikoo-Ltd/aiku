<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Call;

use App\Models\Chat\StaffCall;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Throwable;

class StaffCallRoom
{
    public const string HOST_TOPIC = 'host';

    public const array ALL_SOURCES = ['microphone', 'camera', 'screen_share', 'screen_share_audio'];

    public const array WITHOUT_SCREEN = ['microphone', 'camera'];

    /**
     * @return list<string>
     */
    public static function sourcesFor(bool $isMicBlocked, bool $isScreenBlocked): array
    {
        return array_values(array_filter(self::ALL_SOURCES, fn (string $source) => !($isMicBlocked && $source === 'microphone')
            && !($isScreenBlocked && in_array($source, ['screen_share', 'screen_share_audio'], true))));
    }

    /**
     * Turns off one kind of track a person publishes (their microphone, or their screen), as the call server sees it.
     * False when the call server could not be asked; true when there was nothing to turn off, also when the person is not
     * connected right now: what the host took is kept by aiku and left out of their next token.
     *
     * @param  list<string>  $sources
     */
    public static function muteSources(StaffCall $call, string $identity, array $sources): bool
    {
        $participant = self::call($call, 'GetParticipant', ['room' => $call->room, 'identity' => $identity]);
        if ($participant === null) {
            return false;
        }
        $wanted = array_map('strtoupper', $sources);
        foreach ((array) ($participant['tracks'] ?? []) as $track) {
            $source = strtoupper((string) ($track['source'] ?? ''));
            if (!in_array($source, $wanted, true) || ($track['muted'] ?? false)) {
                continue;
            }
            if (self::call($call, 'MutePublishedTrack', ['room' => $call->room, 'identity' => $identity, 'track_sid' => $track['sid'], 'muted' => true]) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $sources
     */
    public static function allowSources(StaffCall $call, string $identity, array $sources): bool
    {
        return self::call($call, 'UpdateParticipant', [
            'room'       => $call->room,
            'identity'   => $identity,
            'permission' => [
                'can_subscribe'       => true,
                'can_publish'         => true,
                'can_publish_data'    => true,
                'can_publish_sources' => array_map('strtoupper', $sources),
            ],
        ]) !== null;
    }

    /**
     * A data message on the host topic to one person, so their app can say what the host did.
     *
     * @param  array<string, mixed>  $notice
     */
    public static function tell(StaffCall $call, string $identity, array $notice): bool
    {
        return self::call($call, 'SendData', [
            'room'                  => $call->room,
            'data'                  => base64_encode((string) json_encode($notice)),
            'kind'                  => 'RELIABLE',
            'destination_identities' => [$identity],
            'topic'                 => self::HOST_TOPIC,
        ]) !== null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>|null
     */
    private static function call(StaffCall $call, string $method, array $body): ?array
    {
        try {
            $response = Http::timeout(4)
                ->withToken(self::adminToken($call))
                ->post(self::apiUrl().'/twirp/livekit.RoomService/'.$method, $body);

            if ($response->status() === 404 && $response->json('code') === 'not_found') {
                return [];
            }

            return $response->successful() ? (array) $response->json() : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function apiUrl(): string
    {
        return rtrim(preg_replace('#^ws(s?)://#', 'http$1://', (string) config('services.livekit.url')), '/');
    }

    private static function adminToken(StaffCall $call): string
    {
        return JWT::encode([
            'iss'   => config('services.livekit.api_key'),
            'nbf'   => time() - 5,
            'exp'   => time() + 60,
            'video' => ['room' => $call->room, 'roomAdmin' => true],
        ], config('services.livekit.api_secret'), 'HS256');
    }
}
