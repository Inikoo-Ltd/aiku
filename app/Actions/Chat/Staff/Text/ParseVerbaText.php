<?php

/*
 * Author: Louis Perez <https://github.com/louis-perez>
 * Created: Fri, 18 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Inikoo LTD
 */

namespace App\Actions\Chat\Staff\Text;

use App\Actions\Chat\Staff\Slack\FormatSlackMessages;
use App\Actions\Chat\Staff\Slack\ResolveSlackEmoji;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Verba text v1 (.ai/rules/verba-text.md) to the node tree FormatSlackMessages gives Slack messages, so one renderer
 * draws both. A body saved before v1 (format null) is read the same way, except that an @handle naming someone in the
 * message's mentions becomes a user node. People, conversations and emoji are looked up once for a whole page.
 */
class ParseVerbaText
{
    use AsObject;

    private const int MAX_DEPTH = 8;

    private const int LARGEST_USER_ID = 32767;

    private const array MARKERS = ['**' => 'bold', '__' => 'bold', '~~' => 'strike', '*' => 'bold', '_' => 'italic', '~' => 'strike'];

    private const string ATOM = '`([^`\n]+)`'
        .'|<@(\d+|here|channel)>'
        .'|<#([0-9A-HJKMNP-TV-Z]{26})>'
        .'|\[([^\[\]\n]+)\]\(((?:https?:\/\/|mailto:)[^\s()<>]+)\)'
        .'|(?<![\w\/@.:])(https?:\/\/[^\s<>]+)'
        .'|:([a-z0-9_+\'-]+):(?::(skin-tone-[2-6]):)?';

    private const string OLD_HANDLE = '|(?<![\w@])@([\pL\pN._-]+)';

    private const string LIST_LINE = '/^([ \t]*)(?:([•◦▪*+-])|(\d+)[.)]) (.*)$/u';

    private const string DIVIDER_LINE = '/^\s{0,3}([-*_])(?:\s*\1){2,}\s*$/';

    private const string HEADING_LINE = '/^\s{0,3}#{1,6}\s+(.+?)(?:\s+#+)?\s*$/u';

    private const string TRAILING = '/[.,;:!?\'"*_~]+$/';

    /** @var list<array<string, mixed>> */
    private array $atoms = [];

    private bool $readsHandles = false;

    /** @var array<int, true> */
    private array $userIds = [];

    /** @var array<string, true> */
    private array $conversationUlids = [];

    /** @var array<string, true> */
    private array $emojiNames = [];

    /** @var array<int|string, list<int>> */
    private array $mentionsByKey = [];

    /**
     * @param  iterable<StaffMessage>  $messages
     * @return array<int, list<array<string, mixed>>> nodes by message id
     */
    public function handle(iterable $messages, ?User $viewer = null): array
    {
        $items = [];
        foreach ($messages as $message) {
            $items[$message->id] = self::itemOf($message, (string) $message->body);
        }

        return $this->many($items, $viewer);
    }

    /**
     * @param  array<int|string, array{text: string, mentions: list<int>, is_old: bool}>  $items
     * @return array<int|string, list<array<string, mixed>>> nodes by the same keys
     */
    public function many(array $items, ?User $viewer = null): array
    {
        $this->reset();
        $parsed = [];
        foreach ($items as $key => $item) {
            $parsed[$key] = $this->parse($key, $item['text'], $item['mentions'], $item['is_old']);
        }

        return $this->resolve($parsed, $viewer);
    }

    /**
     * @return array{text: string, mentions: list<int>, is_old: bool}
     */
    public static function itemOf(StaffMessage $message, string $text): array
    {
        return [
            'text'     => $text,
            'mentions' => array_values(array_map('intval', (array) ($message->mentions ?? []))),
            'is_old'   => $message->getAttribute('format') === null,
        ];
    }

    /**
     * @param  list<int>  $mentionedUserIds
     * @return list<array<string, mixed>>
     */
    public function nodes(string $text, array $mentionedUserIds = [], bool $isOld = false, ?User $viewer = null): array
    {
        $this->reset();

        return $this->resolve([0 => $this->parse(0, $text, $mentionedUserIds, $isOld)], $viewer)[0];
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    public static function plainText(array $nodes): string
    {
        return trim(FormatSlackMessages::plainText($nodes));
    }

    private function reset(): void
    {
        $this->userIds           = [];
        $this->conversationUlids = [];
        $this->emojiNames        = [];
        $this->mentionsByKey     = [];
    }

    /**
     * @param  list<int>  $mentionedUserIds
     * @return list<array<string, mixed>>
     */
    private function parse(int|string $key, string $text, array $mentionedUserIds, bool $isOld): array
    {
        $this->readsHandles = $isOld && $mentionedUserIds !== [];
        if ($this->readsHandles) {
            $this->mentionsByKey[$key] = $mentionedUserIds;
            foreach ($mentionedUserIds as $userId) {
                $this->userIds[$userId] = true;
            }
        }

        $nodes = [];
        $parts = preg_split('/```(.*?)```/s', str_replace("\0", '', $text), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $nodes[] = ['type' => 'pre', 'text' => trim($part, "\n")];
            } else {
                array_push($nodes, ...$this->lines(explode("\n", $part), 0));
            }
        }

        return $nodes;
    }

    /**
     * @param  list<string>  $lines
     * @return list<array<string, mixed>>
     */
    private function lines(array $lines, int $depth): array
    {
        $nodes     = [];
        $paragraph = [];
        $count     = count($lines);
        $flush     = function () use (&$paragraph, &$nodes, $depth) {
            while ($paragraph !== [] && trim(end($paragraph)) === '') {
                array_pop($paragraph);
            }
            while ($paragraph !== [] && trim($paragraph[0]) === '') {
                array_shift($paragraph);
            }
            if ($paragraph !== []) {
                $nodes[] = ['type' => 'paragraph', 'children' => $this->inline(implode("\n", $paragraph), $depth)];
            }
            $paragraph = [];
        };

        for ($index = 0; $index < $count; $index++) {
            $line = $lines[$index];

            if (str_starts_with($line, '>') && $depth < self::MAX_DEPTH) {
                $flush();
                $quoted = [];
                while ($index < $count && str_starts_with($lines[$index], '>')) {
                    $quoted[] = preg_replace('/^> ?/', '', $lines[$index]);
                    $index++;
                }
                $index--;
                $nodes[] = ['type' => 'quote', 'children' => $this->lines($quoted, $depth + 1)];
                continue;
            }

            if (preg_match(self::DIVIDER_LINE, $line)) {
                $flush();
                $nodes[] = ['type' => 'divider'];
                continue;
            }

            if (preg_match(self::HEADING_LINE, $line, $heading)) {
                $flush();
                $nodes[] = ['type' => 'header', 'children' => $this->inline($heading[1], $depth)];
                continue;
            }

            if (preg_match(self::LIST_LINE, $line)) {
                $flush();
                $entries = [];
                while ($index < $count && preg_match(self::LIST_LINE, $lines[$index], $match)) {
                    $entries[] = [
                        'level'   => intdiv(strlen(str_replace("\t", '    ', $match[1])), 4),
                        'ordered' => ($match[3] ?? '') !== '',
                        'start'   => ($match[3] ?? '') !== '' ? (int) $match[3] : 1,
                        'text'    => $match[4],
                    ];
                    $index++;
                }
                $index--;
                $at = 0;
                array_push($nodes, ...$this->lists($entries, $at, $entries[0]['level'], $depth));
                continue;
            }

            $paragraph[] = $line;
        }
        $flush();

        return $nodes;
    }

    /**
     * @param  list<array{level: int, ordered: bool, start: int, text: string}>  $entries
     * @return list<array<string, mixed>>
     */
    private function lists(array $entries, int &$at, int $level, int $depth): array
    {
        $lists   = [];
        $current = null;
        $count   = count($entries);
        while ($at < $count && $entries[$at]['level'] >= $level) {
            $entry = $entries[$at];
            if ($entry['level'] > $level && $current !== null && $depth < self::MAX_DEPTH) {
                $nested = $this->lists($entries, $at, $entry['level'], $depth + 1);
                $last   = array_key_last($current['items']);
                array_push($current['items'][$last], ...$nested);
                continue;
            }
            if ($current === null || $current['ordered'] !== $entry['ordered']) {
                if ($current !== null) {
                    $lists[] = $current;
                }
                $current = ['type' => 'list', 'ordered' => $entry['ordered'], 'start' => $entry['start'], 'items' => []];
            }
            $current['items'][] = $this->inline($entry['text'], $depth);
            $at++;
        }
        if ($current !== null) {
            $lists[] = $current;
        }

        return $lists;
    }

    /**
     * Code, tokens, links and emoji are taken out first, so nothing inside them is read as formatting; then *bold*,
     * _italic_ and ~strike~ open only after a non-word character and close only before one, as FormatSlackMessages does.
     *
     * @return list<array<string, mixed>>
     */
    private function inline(string $text, int $depth): array
    {
        $this->atoms = [];
        $pattern     = '/'.self::ATOM.($this->readsHandles ? self::OLD_HANDLE : '').'/u';
        $withAtoms   = preg_replace_callback($pattern, function (array $match) {
            $rest = '';
            $atom = match (true) {
                ($match[1] ?? '') !== '' => ['type' => 'code', 'text' => $match[1]],
                ($match[2] ?? '') !== '' => $this->person($match[2]),
                ($match[3] ?? '') !== '' => $this->conversation($match[3]),
                ($match[4] ?? '') !== '' => $this->link($match[5], $match[4]),
                ($match[6] ?? '') !== '' => (function () use ($match, &$rest) {
                    [$url, $rest] = $this->bareUrl($match[6]);

                    return $this->link($url, null);
                })(),
                ($match[7] ?? '') !== '' => $this->emoji($match[7], ($match[8] ?? '') ?: null),
                default                  => ['type' => 'handle', 'text' => $match[9] ?? ''],
            };
            $this->atoms[] = $atom;

            return "\0".(count($this->atoms) - 1)."\0".$rest;
        }, $text) ?? '';

        return $this->marked($withAtoms, $depth);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function bareUrl(string $found): array
    {
        $url = preg_replace(self::TRAILING, '', $found) ?? $found;
        while (str_ends_with($url, ')') && substr_count($url, ')') > substr_count($url, '(')) {
            $url = preg_replace(self::TRAILING, '', substr($url, 0, -1)) ?? '';
        }

        return [$url, substr($found, strlen($url))];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function marked(string $text, int $depth): array
    {
        $nodes  = [];
        $offset = 0;
        $next   = [];
        while ($depth <= self::MAX_DEPTH) {
            $earliest = null;
            foreach (self::MARKERS as $marker => $type) {
                if (!array_key_exists($marker, $next) || ($next[$marker] !== null && $next[$marker][0][1] < $offset)) {
                    $quoted        = preg_quote($marker, '/');
                    $next[$marker] = preg_match("/(?<![\\w$quoted])$quoted([^\\s$quoted](?:[^$quoted\\n]*[^\\s$quoted])?)$quoted(?![\\w$quoted])/u", $text, $match, PREG_OFFSET_CAPTURE, $offset) ? $match : null;
                }
                if ($next[$marker] !== null && ($earliest === null || $next[$marker][0][1] < $earliest[0][0][1])) {
                    $earliest = [$next[$marker], $type];
                }
            }
            if ($earliest === null) {
                break;
            }

            [$match, $type] = $earliest;
            array_push($nodes, ...$this->leaves(substr($text, $offset, $match[0][1] - $offset)));
            $nodes[] = ['type' => $type, 'children' => $this->marked($match[1][0], $depth + 1)];
            $offset  = $match[0][1] + strlen($match[0][0]);
        }

        return [...$nodes, ...$this->leaves(substr($text, $offset))];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function leaves(string $text): array
    {
        $nodes = [];
        foreach (preg_split('/\0(\d+)\0/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $piece) {
            if ($index % 2 === 1) {
                $nodes[] = $this->atoms[(int) $piece];
            } else {
                foreach (explode("\n", $piece) as $lineIndex => $line) {
                    if ($lineIndex > 0) {
                        $nodes[] = ['type' => 'br'];
                    }
                    if ($line !== '') {
                        $nodes[] = ['type' => 'text', 'text' => $line];
                    }
                }
            }
        }

        return $nodes;
    }

    /**
     * @return array<string, mixed>
     */
    private function person(string $target): array
    {
        if (!ctype_digit($target)) {
            return ['type' => 'broadcast', 'range' => $target];
        }
        if ((int) $target <= self::LARGEST_USER_ID) {
            $this->userIds[(int) $target] = true;
        }

        return ['type' => 'user', 'id' => null, 'user_id' => (int) $target, 'name' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private function conversation(string $ulid): array
    {
        $this->conversationUlids[$ulid] = true;

        return ['type' => 'channel', 'id' => $ulid, 'name' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private function link(string $url, ?string $label): array
    {
        if (!FormatSlackMessages::isSafeUrl($url)) {
            return ['type' => 'text', 'text' => $label ?? $url];
        }

        return ['type' => 'link', 'url' => $url, 'text' => $label ?? $url];
    }

    /**
     * @return array<string, mixed>
     */
    private function emoji(string $name, ?string $skinTone): array
    {
        $key                    = $skinTone ? $name.'::'.$skinTone : $name;
        $this->emojiNames[$key] = true;

        return ['type' => 'emoji', 'name' => $name, 'skin_tone' => $skinTone, 'unicode' => null, 'key' => $key];
    }

    /**
     * @param  array<int|string, list<array<string, mixed>>>  $parsed
     * @return array<int|string, list<array<string, mixed>>>
     */
    private function resolve(array $parsed, ?User $viewer): array
    {
        $users = $this->userIds === [] ? collect() : User::withTrashed()->whereIn('id', array_keys($this->userIds))
            ->get(['id', 'username', 'nickname', 'contact_name'])->keyBy('id');

        $conversations = $this->conversationUlids === [] ? collect() : StaffConversation::whereIn('ulid', array_keys($this->conversationUlids))
            ->get()->keyBy('ulid');

        $emoji = $this->emojiNames === [] ? [] : ResolveSlackEmoji::make()->many(array_keys($this->emojiNames));

        $fill = function (array $nodes, array $mentioned) use (&$fill, $users, $conversations, $emoji, $viewer): array {
            $filled = [];
            foreach ($nodes as $node) {
                $type = $node['type'] ?? null;
                if ($type === 'user') {
                    $user         = $users->get($node['user_id']);
                    $node['name'] = $user?->chatName();
                } elseif ($type === 'channel') {
                    $conversation = $conversations->get($node['id']);
                    $mayName      = $conversation && ($conversation->is_open || ($viewer && $conversation->canBeAccessedBy($viewer)));
                    $node['name'] = $mayName ? $conversation->name : null;
                    if ($conversation && !$mayName) {
                        $node['is_private'] = true;
                    }
                } elseif ($type === 'emoji') {
                    $found = $emoji[$node['key']] ?? null;
                    unset($node['key']);
                    if ($found === null) {
                        $node = ['type' => 'text', 'text' => ':'.$node['name'].':'.($node['skin_tone'] ? ':'.$node['skin_tone'].':' : '')];
                    } elseif (isset($found['unicode'])) {
                        $node['unicode'] = $found['unicode'];
                    } else {
                        $node['url'] = $found['url'] ?? null;
                    }
                } elseif ($type === 'handle') {
                    array_push($filled, ...$this->handleNodes($node['text'], $mentioned, $users));
                    continue;
                }
                foreach (['children', 'items'] as $key) {
                    if (isset($node[$key]) && is_array($node[$key])) {
                        $node[$key] = $key === 'items'
                            ? array_map(fn (array $item) => $fill($item, $mentioned), $node[$key])
                            : $fill($node[$key], $mentioned);
                    }
                }
                $filled[] = $node;
            }

            return $filled;
        };

        $filled = [];
        foreach ($parsed as $key => $nodes) {
            $filled[$key] = $fill($nodes, $this->mentionsByKey[$key] ?? []);
        }

        return $filled;
    }

    /**
     * @param  list<int>  $mentioned
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return list<array<string, mixed>>
     */
    private function handleNodes(string $handle, array $mentioned, $users): array
    {
        $name   = rtrim($handle, '.');
        $wanted = mb_strtolower($name);
        foreach ($mentioned as $userId) {
            $user = $users->get($userId);
            if ($user && in_array($wanted, array_filter([mb_strtolower((string) $user->nickname), mb_strtolower((string) $user->username)]), true)) {
                $trail = mb_substr($handle, mb_strlen($name));

                return [
                    ['type' => 'user', 'id' => null, 'user_id' => $user->id, 'name' => $user->chatName()],
                    ...($trail === '' ? [] : [['type' => 'text', 'text' => $trail]]),
                ];
            }
        }

        return [['type' => 'text', 'text' => '@'.$handle]];
    }
}
