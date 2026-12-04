<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Models\Web\WebBlockType;
use App\Models\Web\Website;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Blocks the assistant adds, removes, moves, duplicates or shows to other visitors, worked out on a copy of the page
 * so the preview saves nothing. New blocks start from the type's own default layout, as the workshop adds them, and
 * only the types the workshop offers on that website can be added. Code blocks and blocks the system fills stay put.
 */
trait WithWebpageLayoutChanges
{
    use WithWebpageStyleChanges;
    use WithWebpageLinks;

    /**
     * @var array<int, ?WebBlockType>
     */
    private array $blockTypes = [];

    public const array LAYOUT_ACTIONS = ['add_block', 'remove', 'move', 'duplicate', 'show', 'style', 'set_link', 'set_image'];

    public const array SHOWN_TO = [
        'everyone'            => [true, true, true],
        'logged in customers' => [true, true, false],
        'logged out visitors' => [true, false, true],
        'hidden'              => [false, null, null],
    ];

    public const int MAX_BLOCKS = 100;

    /**
     * The block types the workshop offers on this website, without code blocks and blocks the system fills.
     *
     * @return Collection<string, WebBlockType>
     */
    public static function addableBlockTypes(Website $website): Collection
    {
        return WebBlockType::where('group_id', $website->group_id)
            ->where('fixed', false)
            ->where('scope', 'webpage')
            ->where('name', 'not like', '%see-also%')
            ->whereJsonContains('website_type', $website->shop->type)
            ->where(fn ($query) => $query->whereJsonContains('shop_availability', $website->shop->slug)->orWhere('shop_availability', '[]'))
            ->orderBy('code')
            ->get()
            ->reject(fn (WebBlockType $type) => self::typeIsLocked($type->code))
            ->keyBy('code');
    }

    /**
     * @return array<int, array{type: string, name: string, description: ?string, texts: array<string, string>}>
     */
    public static function blockTypeCatalogue(Website $website): array
    {
        return self::addableBlockTypes($website)
            ->map(fn (WebBlockType $type) => [
                'type'        => $type->code,
                'name'        => $type->name,
                'description' => $type->description ? Str::limit(Str::squish(strip_tags($type->description)), 160) : null,
                'texts'       => collect(self::layoutTexts(self::defaultLayout($type)))
                    ->map(fn (string $text) => Str::limit(Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', $text)))), 60))
                    ->all(),
            ])->values()->all();
    }

    public static function defaultLayout(WebBlockType $type): array
    {
        return json_decode(json_encode(['data' => $type->data, 'blueprint' => $type->blueprint]), true);
    }

    /**
     * @param  array<int, array<string, mixed>>  $blocks
     * @return array<int, array<string, mixed>>
     */
    protected function applyLayoutChanges(array &$blocks, array $changes, Website $website): array
    {
        $types = self::addableBlockTypes($website);
        $rows  = [];

        foreach ($changes as $change) {
            $action = (string) ($change['action'] ?? '');
            try {
                $detail = match ($action) {
                    'add_block' => $this->addBlock($blocks, $change, $types),
                    'remove'    => $this->removeBlock($blocks, $change),
                    'move'      => $this->moveBlock($blocks, $change),
                    'duplicate' => $this->duplicateBlock($blocks, $change),
                    'show'      => $this->showBlock($blocks, $change),
                    'style'     => $this->styleBlock($blocks, $change, $this->blockTypeOf($blocks, $change)),
                    'set_link'  => $this->setBlockLink($blocks, $change, $website),
                    'set_image' => $this->setBlockPicture($blocks, $change),
                    default     => throw new DomainException('action must be one of '.implode(', ', self::LAYOUT_ACTIONS)),
                };
                if (count($blocks) > self::MAX_BLOCKS) {
                    throw new DomainException('a page holds at most '.self::MAX_BLOCKS.' blocks');
                }
                $rows[] = ['action' => $action, 'status' => 'change', 'detail' => $detail];
            } catch (DomainException $exception) {
                $rows[] = ['action' => $action, 'status' => 'error: '.$exception->getMessage()];
            }
        }

        return $rows;
    }

    private function addBlock(array &$blocks, array $change, Collection $types): string
    {
        $code = (string) ($change['type'] ?? '');
        $type = $types->get($code);
        if (!$type) {
            throw new DomainException("'$code' is not a block type that can be added here; use one of block_types");
        }

        $ref = $this->newRef($blocks, $change['ref'] ?? null);
        $layout = self::defaultLayout($type);
        $defaults = self::layoutTexts($layout);
        foreach ($change['texts'] ?? [] as $text) {
            $path  = (string) ($text['path'] ?? '');
            $value = (string) ($text['value'] ?? '');
            if (!array_key_exists($path, $defaults)) {
                throw new DomainException("$path is not a text of a $code block; use the paths block_types lists");
            }
            $this->assertSafeText($value, $defaults[$path]);
            data_set($layout, $path, $value);
        }

        $block = [
            'id'                => null,
            'ref'               => $ref,
            'web_block_id'      => null,
            'web_block_type_id' => $type->id,
            'type'              => $code,
            'show'              => true,
            'show_logged_in'    => true,
            'show_logged_out'   => true,
            'layout'            => $layout,
            'permissions'       => null,
            'fixed'             => false,
            'catalogue'         => false,
        ];
        $position = $this->insertAt($blocks, $block, $change['position'] ?? null);

        return "new $code ($ref) at position $position";
    }

    private function removeBlock(array &$blocks, array $change): string
    {
        $index = $this->unlockedBlock($blocks, $change, 'remove');
        $block = $blocks[$index];
        array_splice($blocks, $index, 1);

        return 'remove '.$this->describeBlock($block).' from position '.($index + 1);
    }

    private function moveBlock(array &$blocks, array $change): string
    {
        $index = $this->unlockedBlock($blocks, $change, 'move');
        if (!isset($change['position'])) {
            throw new DomainException('move needs the position to move the block to');
        }
        $block = $blocks[$index];
        array_splice($blocks, $index, 1);
        $position = $this->insertAt($blocks, $block, $change['position']);

        return 'move '.$this->describeBlock($block).' from position '.($index + 1)." to $position";
    }

    private function duplicateBlock(array &$blocks, array $change): string
    {
        $index    = $this->unlockedBlock($blocks, $change, 'duplicate');
        $source   = $this->describeBlock($blocks[$index]);
        $copy     = [...$blocks[$index], 'id' => null, 'ref' => $this->newRef($blocks, $change['ref'] ?? null), 'permissions' => null, 'fixed' => false, 'catalogue' => false];
        $position = $this->insertAt($blocks, $copy, $change['position'] ?? $index + 2);

        return "copy of $source (".$copy['ref'].") at position $position";
    }

    private function showBlock(array &$blocks, array $change): string
    {
        $index   = $this->unlockedBlock($blocks, $change, 'show');
        $shownTo = (string) ($change['shown_to'] ?? '');
        if (!array_key_exists($shownTo, self::SHOWN_TO)) {
            throw new DomainException('shown_to must be one of '.implode(', ', array_keys(self::SHOWN_TO)));
        }

        [$show, $loggedIn, $loggedOut] = self::SHOWN_TO[$shownTo];
        $block = &$blocks[$index];
        $before = self::shownTo($block['show'], $block['show_logged_in'], $block['show_logged_out']);
        $block['show']            = $show;
        $block['show_logged_in']  = $loggedIn ?? $block['show_logged_in'];
        $block['show_logged_out'] = $loggedOut ?? $block['show_logged_out'];

        return $this->describeBlock($block).": shown to $before → $shownTo";
    }

    private function blockTypeOf(array $blocks, array $change): ?WebBlockType
    {
        $typeId = $blocks[$this->unlockedBlock($blocks, $change, 'restyle')]['web_block_type_id'];

        return $this->blockTypes[$typeId] ??= WebBlockType::find($typeId);
    }

    private function unlockedBlock(array $blocks, array $change, string $action = 'edit'): int
    {
        $wanted = $change['block_id'] ?? $change['ref'] ?? null;
        if ($wanted === null || $wanted === '') {
            throw new DomainException('give the block_id of the block, or the ref of a block added earlier in this request');
        }

        foreach ($blocks as $index => $block) {
            if ((is_numeric($wanted) && $block['id'] === (int) $wanted) || ($block['ref'] ?? null) === (string) $wanted) {
                $refusal = self::workshopRefusal($block, $action);
                if ($refusal) {
                    throw new DomainException($refusal);
                }

                return $index;
            }
        }

        throw new DomainException("block $wanted is not on this page");
    }

    /**
     * Why the workshop would not let a person do this to the block, or null when it would: the block's permissions
     * (edit, delete, hidden) the server fills for the workshop, the blocks without visibility options, and the blocks
     * the family template keeps at the top (getBlueprintWorkshop.ts, WebpageSideEditor.vue, EnforceFamilyWebBlocksOrder).
     */
    public static function workshopRefusal(array $block, string $action): ?string
    {
        $type         = $block['type'];
        $permissions  = $block['permissions'] ?? null;
        $can          = fn (string $permission) => !is_array($permissions) || in_array($permission, $permissions, true);
        $fixed        = (bool) ($block['fixed'] ?? false);
        $catalogue    = (bool) ($block['catalogue'] ?? false);
        $noVisibility = in_array($type, [...self::BLOCKS_WITHOUT_VISIBILITY_OPTIONS, ...self::BLOCKS_NOT_EDITABLE_VISIBLE], true);

        return match (true) {
            self::typeIsLocked($type)                                   => "$type blocks hold code or are filled by the system and cannot be changed here",
            $catalogue && $action !== 'edit'                            => 'product, collection and catalogue pages keep the blocks, layout, styles, links and pictures the system and the website templates give them; only texts can change here',
            in_array($action, ['remove', 'move'], true) && $fixed       => "this $type block keeps its place in the family template and cannot be moved or removed",
            $action === 'remove' && !$can('delete')                     => "the workshop does not let this $type block be deleted",
            $action === 'show' && (!$can('hidden') || $noVisibility)    => "the workshop does not let who sees this $type block be changed",
            $action === 'duplicate' && (!$can('edit') || $noVisibility) => "the workshop does not let this $type block be duplicated",
            in_array($action, ['edit', 'restyle'], true) && !$can('edit') => "the workshop does not let this $type block be edited",
            default                                                     => null,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function allowedActions(array $block): array
    {
        return array_values(array_filter(['edit', 'restyle', 'remove', 'move', 'duplicate', 'show'], fn (string $action) => self::workshopRefusal($block, $action) === null));
    }

    private function insertAt(array &$blocks, array $block, mixed $position): int
    {
        $firstFree = count(array_filter($blocks, fn (array $other) => $other['fixed'] ?? false));
        $index     = $position === null ? count($blocks) : max($firstFree, min(count($blocks), (int) $position - 1));
        array_splice($blocks, $index, 0, [$block]);

        return $index + 1;
    }

    private function newRef(array $blocks, mixed $ref): string
    {
        $ref = $ref === null || $ref === '' ? 'new-'.(collect($blocks)->whereNotNull('ref')->count() + 1) : (string) $ref;
        if (collect($blocks)->contains(fn (array $block) => ($block['ref'] ?? null) === $ref)) {
            throw new DomainException("ref $ref is already used in this request");
        }

        return $ref;
    }

    private function describeBlock(array $block): string
    {
        $summary = self::blockSummary($block['type'], $block['layout']);

        return $block['type'].' '.($block['id'] ?? $block['ref']).($summary !== '' ? ' "'.Str::limit($summary, 40).'"' : '');
    }

    private function assertSafeText(string $value, string $before): void
    {
        if ($this->unsafe($value, $before)) {
            throw new DomainException('scripts, frames, embedded objects, inline event handlers, fixed positioning, new pictures and links other than web, email or phone are not allowed');
        }
        if (mb_strlen($value) > self::MAX_TEXT_LENGTH) {
            throw new DomainException('the new text is longer than '.self::MAX_TEXT_LENGTH.' characters');
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function layoutAfter(array $blocks): array
    {
        return collect($blocks)->values()->map(fn (array $block, int $index) => Arr::whereNotNull([
            'position' => $index + 1,
            'block_id' => $block['id'],
            'ref'      => $block['ref'] ?? null,
            'type'     => $block['type'],
            'shown_to' => self::shownTo($block['show'], $block['show_logged_in'], $block['show_logged_out']),
            'summary'  => self::blockSummary($block['type'], $block['layout']),
        ]))->all();
    }
}
