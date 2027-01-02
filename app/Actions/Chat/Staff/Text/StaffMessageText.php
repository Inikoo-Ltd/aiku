<?php

/*
 * Author: Louis Perez <https://github.com/louis-perez>
 * Created: Fri, 18 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Inikoo LTD
 */

namespace App\Actions\Chat\Staff\Text;

use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Http\Request;

/**
 * What StaffMessageResource sends of a message's words (.ai/rules/verba-text.md): nodes and plain text of the body,
 * of each translation and of the replied-to message. A page is parsed once and kept on that request only (Octane: never
 * in a static); a message outside a prepared page, as in a broadcast, is parsed on its own.
 */
class StaffMessageText
{
    private const string REQUEST_KEY = 'verba-text';

    private const string PREVIEWS_KEY = 'verba-text-previews';

    public static function viewerOf(?Request $request): ?User
    {
        $viewer = $request?->user() ?? auth()->user();

        return $viewer instanceof User ? $viewer : null;
    }

    /**
     * @param  iterable<StaffConversation>  $conversations
     */
    public static function preparePreviews(?Request $request, iterable $conversations, ?User $viewer = null): void
    {
        $items = [];
        foreach ($conversations as $conversation) {
            $text = self::lastMessageText($conversation);
            if ($text !== null) {
                $items[$conversation->id] = ['text' => $text, 'mentions' => [], 'is_old' => true];
            }
        }
        if ($items === [] || !$request) {
            return;
        }

        $previews = array_map(fn (array $nodes) => ParseVerbaText::plainText($nodes), ParseVerbaText::make()->many($items, $viewer ?? self::viewerOf($request)));
        $request->attributes->set(self::PREVIEWS_KEY, array_replace($request->attributes->get(self::PREVIEWS_KEY, []), $previews));
    }

    public static function previewOf(StaffConversation $conversation, ?Request $request = null): ?string
    {
        $text = self::lastMessageText($conversation);
        if ($text === null) {
            return null;
        }
        $prepared = $request?->attributes->get(self::PREVIEWS_KEY, [])[$conversation->id] ?? null;

        return $prepared ?? ParseVerbaText::plainText(ParseVerbaText::make()->nodes($text, viewer: self::viewerOf($request)));
    }

    private static function lastMessageText(StaffConversation $conversation): ?string
    {
        $text = StaffCall::entryText($conversation->getAttribute('last_message_body'));

        return $text === null || $text === '' ? null : (string) $text;
    }

    /**
     * @param  iterable<StaffMessage>  $messages
     */
    public static function prepare(?Request $request, iterable $messages, ?User $viewer = null): void
    {
        $items = [];
        $ids   = [];
        foreach ($messages as $message) {
            $ids[] = $message->id;
            $items += self::itemsOf($message);
        }
        if ($items === []) {
            return;
        }

        $nodes = ParseVerbaText::make()->many($items, $viewer ?? self::viewerOf($request));
        if ($request) {
            $request->attributes->set(self::REQUEST_KEY, array_replace($request->attributes->get(self::REQUEST_KEY, []), self::byMessage($ids, $nodes, self::oldAppBodies($messages))));
        }
    }

    /**
     * @return array{nodes: list<array<string, mixed>>, plain: string, translations: array<int, list<array<string, mixed>>>, parent_plain: string|null, body_for_old_apps: string}
     */
    public static function of(StaffMessage $message, ?Request $request = null): array
    {
        $prepared = $request?->attributes->get(self::REQUEST_KEY, [])[$message->id] ?? null;
        if ($prepared !== null) {
            return $prepared;
        }

        $nodes = ParseVerbaText::make()->many(self::itemsOf($message), self::viewerOf($request));

        return self::byMessage([$message->id], $nodes, self::oldAppBodies([$message]))[$message->id];
    }

    public static function shownBody(StaffMessage $message): string
    {
        return $message->staff_call_id ? (string) StaffCall::entryText($message->body) : (string) $message->body;
    }

    /**
     * The words an app installed before v1 shows and edits: body with every <@id> as that person's @handle again.
     */
    public static function forOldApps(StaffMessage $message): string
    {
        return self::oldAppBodies([$message])[$message->id];
    }

    /**
     * @param  iterable<StaffMessage>  $messages
     * @return array<int, string>
     */
    private static function oldAppBodies(iterable $messages): array
    {
        $bodies = [];
        foreach ($messages as $message) {
            $bodies[$message->id] = self::shownBody($message);
        }
        $v1 = array_filter($bodies, fn (string $body, int $id) => str_contains($body, '<@'), ARRAY_FILTER_USE_BOTH);

        return array_replace($bodies, WriteVerbaText::forOldApps($v1));
    }

    public static function quotedParent(StaffMessage $message): ?StaffMessage
    {
        return $message->parent_id && $message->relationLoaded('parent') && $message->parent && $message->parent->staff_conversation_id === $message->staff_conversation_id
            ? $message->parent
            : null;
    }

    /**
     * @return array<string, array{text: string, mentions: list<int>, is_old: bool}>
     */
    private static function itemsOf(StaffMessage $message): array
    {
        $items = ['b'.$message->id => ParseVerbaText::itemOf($message, self::shownBody($message))];
        if ($message->relationLoaded('translations')) {
            foreach ($message->translations as $translation) {
                $items['t'.$message->id.'-'.$translation->language_id] = [...ParseVerbaText::itemOf($message, (string) $translation->body), 'is_old' => true];
            }
        }
        $parent = self::quotedParent($message);
        if ($parent) {
            $items['p'.$message->id] = ParseVerbaText::itemOf($parent, self::shownBody($parent));
        }

        return $items;
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int|string, list<array<string, mixed>>>  $nodes
     * @param  array<int, string>  $oldAppBodies
     * @return array<int, array{nodes: list<array<string, mixed>>, plain: string, translations: array<int, list<array<string, mixed>>>, parent_plain: string|null, body_for_old_apps: string}>
     */
    private static function byMessage(array $ids, array $nodes, array $oldAppBodies): array
    {
        $translations = [];
        foreach ($nodes as $key => $translationNodes) {
            if (preg_match('/^t(\d+)-(\d+)$/', (string) $key, $match)) {
                $translations[(int) $match[1]][(int) $match[2]] = $translationNodes;
            }
        }

        $byMessage = [];
        foreach ($ids as $id) {
            $body           = $nodes['b'.$id] ?? [];
            $byMessage[$id] = [
                'nodes'        => $body,
                'plain'        => ParseVerbaText::plainText($body),
                'translations' => $translations[$id] ?? [],
                'parent_plain' => isset($nodes['p'.$id]) ? ParseVerbaText::plainText($nodes['p'.$id]) : null,
                'body_for_old_apps' => $oldAppBodies[$id] ?? '',
            ];
        }

        return $byMessage;
    }
}
