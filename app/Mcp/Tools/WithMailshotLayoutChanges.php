<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Adds, removes, moves and duplicates rows and blocks of a mailshot's workshop draft. New blocks take their defaults from
 * emailWorkshopDefaults.json, the file the Email Workshop itself builds blocks from, so the draft opens there as if made by hand.
 * Nothing goes below the unsubscribe block and no locked block or row is touched.
 */
trait WithMailshotLayoutChanges
{
    public const array ROW_LAYOUTS = [
        '12'      => [12],
        '6-6'     => [6, 6],
        '4-4-4'   => [4, 4, 4],
        '3-3-3-3' => [3, 3, 3, 3],
        '4-8'     => [4, 8],
        '8-4'     => [8, 4],
    ];

    public const array ADDABLE_BLOCKS = ['heading', 'text', 'paragraph', 'list', 'button', 'image', 'divider', 'spacer', 'html'];

    public const array LAYOUT_ACTIONS = ['add_row', 'add_block', 'remove', 'move', 'duplicate', 'style', 'set_link', 'set_image', 'set_html', 'replace_body'];

    public const array HEADING_LEVELS = ['h1', 'h2', 'h3'];

    public const int MAX_ROWS = 60;

    public const int MAX_LIST_ITEMS = 50;

    public const string DEFAULTS_FILE = 'resources/js/Components/CMS/Website/Outboxes/EmailWorkshop/emailWorkshopDefaults.json';

    private static ?array $workshopDefaults = null;

    public static function workshopDefaults(): array
    {
        return self::$workshopDefaults ??= json_decode(file_get_contents(base_path(self::DEFAULTS_FILE)), true);
    }

    /**
     * @return array{layout: array, rows: array<int, array<string, mixed>>}
     */
    /**
     * @param  array{link_domains: array<int, string>, media_host: ?string, email_pictures: array<int, string>}  $context
     */
    protected function applyLayoutChanges(array $layout, array $changes, array $context): array
    {
        [$layout, $aliases] = $this->withUuids($layout);
        $rows               = [];
        $estimates          = [];
        $htmlHeight         = self::customHtmlHeight($layout, $estimates);

        foreach ($changes as $change) {
            $target        = (string) ($change['id'] ?? $change['ref'] ?? $change['column_id'] ?? $change['action']);
            $layoutBefore  = $layout;
            $aliasesBefore = $aliases;
            try {
                $description = $this->applyLayoutChange($layout, $change, $aliases, $context);
                $htmlHeight  = $this->checkedCustomHtmlHeight($htmlHeight, $layout, $estimates);
                $status      = 'change';
            } catch (DomainException $exception) {
                $layout      = $layoutBefore;
                $aliases     = $aliasesBefore;
                $description = $change['action'];
                $status      = 'error: '.$exception->getMessage();
            }

            $rows[] = ['module_id' => $target, 'type' => $change['action'], 'before' => null, 'after' => $description, 'status' => $status];
        }

        return ['layout' => $layout, 'rows' => $rows];
    }

    /**
     * Adding, duplicating or growing custom HTML may not take the email's custom HTML past MAX_HTML_HEIGHT; changes that
     * leave it as tall or shorter pass, so an email already over it can still be edited.
     *
     * @param  array<string, float>  $estimates
     */
    private function checkedCustomHtmlHeight(float $heightBefore, array $layoutAfter, array &$estimates): float
    {
        $heightAfter = self::customHtmlHeight($layoutAfter, $estimates);
        if ($heightAfter > self::MAX_HTML_HEIGHT && $heightAfter > $heightBefore) {
            throw new DomainException(self::tooTallMessage());
        }

        return $heightAfter;
    }

    /**
     * Rows, columns and blocks saved before the workshop kept uuids get one, so a change can name them after others moved.
     *
     * @return array{0: array, 1: array<string, string>}
     */
    protected function withUuids(array $layout): array
    {
        $aliases = [];
        foreach (Arr::get($layout, 'page.rows', []) as $rowIndex => $row) {
            $aliases["row-$rowIndex"] = $layout['page']['rows'][$rowIndex]['uuid'] = is_string(Arr::get($row, 'uuid')) ? $row['uuid'] : (string) Str::uuid();
            foreach (Arr::get($row, 'columns', []) as $columnIndex => $column) {
                $aliases["row-$rowIndex-column-$columnIndex"] = $layout['page']['rows'][$rowIndex]['columns'][$columnIndex]['uuid'] = is_string(Arr::get($column, 'uuid')) ? $column['uuid'] : (string) Str::uuid();
                foreach (Arr::get($column, 'modules', []) as $moduleIndex => $module) {
                    $aliases["position-$rowIndex-$columnIndex-$moduleIndex"] = $layout['page']['rows'][$rowIndex]['columns'][$columnIndex]['modules'][$moduleIndex]['uuid'] = is_string(Arr::get($module, 'uuid')) ? $module['uuid'] : (string) Str::uuid();
                }
            }
        }

        return [$layout, $aliases];
    }

    protected function applyLayoutChange(array &$layout, array $change, array &$aliases, array $context): string
    {
        return match ($change['action']) {
            'add_row'   => $this->addRow($layout, $change, $aliases),
            'add_block' => $this->addBlock($layout, $change, $aliases, $context),
            'remove'    => $this->removeItem($layout, $change, $aliases),
            'move'      => $this->moveItem($layout, $change, $aliases),
            'duplicate' => $this->duplicateItem($layout, $change, $aliases),
            'style'     => $this->styleItem($layout, $change, $aliases),
            'set_link'  => $this->setLink($layout, $change, $aliases, $context),
            'set_image' => $this->setPicture($layout, $change, $aliases, $context),
            'set_html'  => $this->setHtml($layout, $change, $aliases, $context),
            'replace_body' => $this->replaceBody($layout, $change, $aliases, $context),
            default     => throw new DomainException('unknown action, use one of '.implode(', ', self::LAYOUT_ACTIONS)),
        };
    }

    private function addRow(array &$layout, array $change, array &$aliases): string
    {
        $gridColumns = self::ROW_LAYOUTS[$change['columns'] ?? ''] ?? throw new DomainException('columns must be one of '.implode(', ', array_keys(self::ROW_LAYOUTS)));
        if (count(Arr::get($layout, 'page.rows', [])) >= self::MAX_ROWS) {
            throw new DomainException('an email holds at most '.self::MAX_ROWS.' rows');
        }
        $position = $this->rowPosition($layout, $change['position'] ?? null);
        $ref      = $this->newRef($layout, $change, $aliases);

        $defaults = self::workshopDefaults();
        $row      = [
            'type'      => count($gridColumns) === 1 ? 'one-column-empty' : 'custom',
            'uuid'      => (string) Str::uuid(),
            'empty'     => false,
            'locked'    => false,
            'synced'    => false,
            'content'   => [
                'style'         => [...$defaults['row']['content']['style'], 'width' => $this->messageWidth($layout)],
                'computedStyle' => $defaults['row']['content']['computedStyle'],
            ],
            'container' => $defaults['row']['container'],
            'columns'   => array_map(fn (int $columns) => [
                'uuid'         => (string) Str::uuid(),
                'style'        => $defaults['column']['style'],
                'modules'      => [],
                'grid-columns' => $columns,
            ], $gridColumns),
        ];

        if ($ref) {
            $aliases[$ref] = $row['uuid'];
            foreach ($row['columns'] as $columnIndex => $column) {
                $aliases["$ref-column-$columnIndex"] = $column['uuid'];
            }
        }
        array_splice($layout['page']['rows'], $position, 0, [$row]);

        return 'add a row of '.count($gridColumns).' columns ('.$change['columns'].') at position '.$position;
    }

    private function addBlock(array &$layout, array $change, array &$aliases, array $context): string
    {
        $block = (string) ($change['block'] ?? '');
        if (!in_array($block, self::ADDABLE_BLOCKS, true)) {
            throw new DomainException('block must be one of '.implode(', ', self::ADDABLE_BLOCKS).'; other blocks are added by a person in the workshop');
        }
        [$rowIndex, $columnIndex] = $this->openColumn($layout, $change['column_id'] ?? null, $aliases);
        $modules  = &$layout['page']['rows'][$rowIndex]['columns'][$columnIndex]['modules'];
        $position = $this->blockPosition($modules, $change['position'] ?? null);
        $ref      = $this->newRef($layout, $change, $aliases);

        $module = ['type' => self::MODULE_PREFIX.$block, 'uuid' => (string) Str::uuid(), 'locked' => false, 'descriptor' => $this->blockDescriptor($block, $change, $context)];
        if ($ref) {
            $aliases[$ref] = $module['uuid'];
        }
        array_splice($modules, $position, 0, [$module]);

        return Str::squish('add '.$block.' '.$this->quoted($module).' to row '.($rowIndex + 1).' column '.($columnIndex + 1).' at position '.$position);
    }

    private function blockDescriptor(string $block, array $change, array $context): array
    {
        $descriptor = self::workshopDefaults()['modules'][$block];
        $text       = trim((string) ($change['text'] ?? ''));

        switch ($block) {
            case 'heading':
                if ($text === '' || $this->hasMarkup($text) || mb_strlen($text) > 500) {
                    throw new DomainException('a heading needs text: plain text, up to 500 characters');
                }
                $level = $change['level'] ?? 'h1';
                if (!in_array($level, self::HEADING_LEVELS, true)) {
                    throw new DomainException('level must be h1, h2 or h3');
                }
                $descriptor['heading']['text']  = e($text, false);
                $descriptor['heading']['title'] = $level;
                break;
            case 'text':
            case 'paragraph':
                $descriptor[$block]['html'] = $this->richText($text);
                break;
            case 'list':
                $items = array_values(array_filter(array_map(fn ($item) => trim((string) $item), (array) ($change['items'] ?? [])), fn (string $item) => $item !== ''));
                if (!$items || count($items) > self::MAX_LIST_ITEMS) {
                    throw new DomainException('a list needs items: 1 to '.self::MAX_LIST_ITEMS.' plain texts');
                }
                if (collect($items)->contains(fn (string $item) => $this->hasMarkup($item) || mb_strlen($item) > 500)) {
                    throw new DomainException('list items are plain text, up to 500 characters each');
                }
                $tag                       = ($change['ordered'] ?? false) ? 'ol' : 'ul';
                $descriptor['list']['tag']                           = $tag;
                $descriptor['list']['computedStyle']['listStyleType'] = $tag === 'ol' ? 'decimal' : 'disc';
                $descriptor['list']['html'] = "<$tag>".collect($items)->map(fn (string $item) => '<li>'.e($item, false).'</li>')->implode('')."</$tag>";
                break;
            case 'button':
                if ($text === '' || $this->hasMarkup($text) || mb_strlen($text) > 100) {
                    throw new DomainException('a button needs its label in text: plain text, up to 100 characters');
                }
                $descriptor['button']['label'] = '<p>'.e($text, false).'</p>';
                $descriptor['button']['href']  = $this->checkedLink((string) ($change['href'] ?? ''), $context);
                break;
            case 'image':
                $descriptor['image']['src'] = $this->checkedPicture((string) ($change['src'] ?? ''), $context);
                $descriptor['image']['alt'] = $this->plainAlt((string) ($change['alt'] ?? ''));
                if ($descriptor['image']['alt'] === '') {
                    throw new DomainException('a picture needs alt, a short description for readers who cannot see it');
                }
                $href                        = trim((string) ($change['href'] ?? ''));
                $descriptor['image']['href'] = $href === '' ? '' : $this->checkedLink($href, $context);
                break;
            case 'html':
                $descriptor['html']['html'] = $this->checkedHtml((string) ($change['html'] ?? ''), $context);
                break;
        }

        return $descriptor;
    }

    /**
     * Plain text becomes one paragraph per line; HTML may only use paragraphs, line breaks and bold, italic, underline
     * or strikethrough without attributes, so a new block can carry no link, picture or style.
     */
    private function richText(string $text): string
    {
        if ($text === '' || mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            throw new DomainException('a text block needs text, up to '.self::MAX_TEXT_LENGTH.' characters');
        }

        if (!$this->hasMarkup($text)) {
            return collect(preg_split('/\R+/', $text))->map(fn (string $line) => '<p>'.e(trim($line), false).'</p>')->implode('');
        }

        foreach ($this->tags($text) as $tag) {
            if (!preg_match('/^<\/?(p|br|strong|b|em|i|u|s)\s*\/?>$/i', $tag)) {
                throw new DomainException('a new text may only use <p>, <br>, <strong>, <b>, <em>, <i>, <u> and <s> without attributes; links, pictures and styles are not allowed (write < as &lt;)');
            }
        }

        return str_starts_with(strtolower($text), '<p') ? $text : "<p>$text</p>";
    }

    private function setHtml(array &$layout, array $change, array $aliases, array $context): string
    {
        $found  = $this->locate($layout, $change['id'] ?? null, $aliases);
        $module = $this->assertBlockFree($layout, $found);
        if (self::blockType($module) !== 'html') {
            throw new DomainException('set_html needs a custom HTML block');
        }

        $html   = $this->checkedHtml((string) ($change['html'] ?? ''), $context);
        $module = &$layout['page']['rows'][$found['row']]['columns'][$found['column']]['modules'][$found['module']];
        $before = $this->quoted($module);
        Arr::set($module, 'descriptor.html.html', $html);

        return Str::squish('html '.$before.' → '.$this->quoted($module).' ('.mb_strlen($html).' characters)');
    }

    /**
     * Every row above the unsubscribe part gives way to one row holding one HTML block; locked rows stay.
     */
    private function replaceBody(array &$layout, array $change, array &$aliases, array $context): string
    {
        $descriptor = $this->blockDescriptor('html', $change, $context);
        $ref        = $this->newRef($layout, $change, $aliases);

        $removed = 0;
        for ($rowIndex = $this->footerIndex($layout) - 1; $rowIndex >= 0; $rowIndex--) {
            if (!$this->rowIsLocked($layout['page']['rows'][$rowIndex])) {
                array_splice($layout['page']['rows'], $rowIndex, 1);
                $removed++;
            }
        }

        $position = $this->footerIndex($layout);
        $this->addRow($layout, ['columns' => '12', 'position' => $position], $aliases);
        $module = ['type' => self::MODULE_PREFIX.'html', 'uuid' => (string) Str::uuid(), 'locked' => false, 'descriptor' => $descriptor];
        if ($ref) {
            $aliases[$ref] = $module['uuid'];
        }
        $layout['page']['rows'][$position]['columns'][0]['modules'][] = $module;

        return Str::squish('replace the body: remove '.$removed.' rows'.($position ? ', keep '.$position.' locked rows' : '').', add one HTML block '.$this->quoted($module).' ('.mb_strlen($descriptor['html']['html']).' characters)');
    }

    private function removeItem(array &$layout, array $change, array $aliases): string
    {
        $found = $this->locate($layout, $change['id'] ?? null, $aliases);

        if ($found['kind'] === 'row') {
            $this->assertRowFree($layout, $found['row']);
            array_splice($layout['page']['rows'], $found['row'], 1);

            return 'remove row '.($found['row'] + 1);
        }

        $module = $this->assertBlockFree($layout, $found);
        array_splice($layout['page']['rows'][$found['row']]['columns'][$found['column']]['modules'], $found['module'], 1);

        return trim('remove '.self::blockType($module).' '.$this->quoted($module));
    }

    private function moveItem(array &$layout, array $change, array $aliases): string
    {
        $found = $this->locate($layout, $change['id'] ?? null, $aliases);

        if ($found['kind'] === 'row') {
            $this->assertRowFree($layout, $found['row']);
            [$row] = array_splice($layout['page']['rows'], $found['row'], 1);
            try {
                $position = $this->rowPosition($layout, $change['position'] ?? null, true);
            } catch (DomainException $exception) {
                array_splice($layout['page']['rows'], $found['row'], 0, [$row]);
                throw $exception;
            }
            array_splice($layout['page']['rows'], $position, 0, [$row]);

            return 'move row '.($found['row'] + 1).' to position '.$position;
        }

        $module = $this->assertBlockFree($layout, $found);
        array_splice($layout['page']['rows'][$found['row']]['columns'][$found['column']]['modules'], $found['module'], 1);
        try {
            [$rowIndex, $columnIndex] = $this->openColumn($layout, $change['column_id'] ?? null, $aliases);
            $modules                  = &$layout['page']['rows'][$rowIndex]['columns'][$columnIndex]['modules'];
            $position                 = $this->blockPosition($modules, $change['position'] ?? null);
        } catch (DomainException $exception) {
            array_splice($layout['page']['rows'][$found['row']]['columns'][$found['column']]['modules'], $found['module'], 0, [$module]);
            throw $exception;
        }
        array_splice($modules, $position, 0, [$module]);

        return Str::squish('move '.self::blockType($module).' '.$this->quoted($module).' to row '.($rowIndex + 1).' column '.($columnIndex + 1).' at position '.$position);
    }

    private function duplicateItem(array &$layout, array $change, array &$aliases): string
    {
        $found = $this->locate($layout, $change['id'] ?? null, $aliases);
        $ref   = $this->newRef($layout, $change, $aliases);

        if ($found['kind'] === 'row') {
            $this->assertRowFree($layout, $found['row']);
            if (count($layout['page']['rows']) >= self::MAX_ROWS) {
                throw new DomainException('an email holds at most '.self::MAX_ROWS.' rows');
            }
            $copy = $this->withNewUuids($layout['page']['rows'][$found['row']]);
            if ($ref) {
                $aliases[$ref] = $copy['uuid'];
                foreach ($copy['columns'] as $columnIndex => $column) {
                    $aliases["$ref-column-$columnIndex"] = $column['uuid'];
                }
            }
            array_splice($layout['page']['rows'], $found['row'] + 1, 0, [$copy]);

            return 'duplicate row '.($found['row'] + 1).' below it';
        }

        $module = $this->assertBlockFree($layout, $found);
        $copy   = $this->withNewUuids($module);
        if ($ref) {
            $aliases[$ref] = $copy['uuid'];
        }
        array_splice($layout['page']['rows'][$found['row']]['columns'][$found['column']]['modules'], $found['module'] + 1, 0, [$copy]);

        return trim('duplicate '.self::blockType($module).' '.$this->quoted($module).' below it');
    }

    /**
     * @return array{kind: string, row: int, column?: int, module?: int}
     */
    private function locate(array $layout, mixed $id, array $aliases): array
    {
        $id = $aliases[(string) $id] ?? (string) $id;
        foreach (Arr::get($layout, 'page.rows', []) as $rowIndex => $row) {
            if (($row['uuid'] ?? null) === $id) {
                return ['kind' => 'row', 'row' => $rowIndex];
            }
            foreach ($row['columns'] ?? [] as $columnIndex => $column) {
                if (($column['uuid'] ?? null) === $id) {
                    return ['kind' => 'column', 'row' => $rowIndex, 'column' => $columnIndex];
                }
                foreach ($column['modules'] ?? [] as $moduleIndex => $module) {
                    if (($module['uuid'] ?? null) === $id) {
                        return ['kind' => 'block', 'row' => $rowIndex, 'column' => $columnIndex, 'module' => $moduleIndex];
                    }
                }
            }
        }

        throw new DomainException(($id === '' ? 'id is required' : $id.' is not a row or block of this email').'; use the row_id and module_id values this tool lists');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function openColumn(array $layout, mixed $columnId, array $aliases): array
    {
        $found = $this->locate($layout, $columnId, $aliases);
        if ($found['kind'] !== 'column') {
            throw new DomainException('column_id must be a column_id this tool lists, or ref-column-N of a row added in this change');
        }
        if ($this->rowIsLocked($layout['page']['rows'][$found['row']])) {
            throw new DomainException('that row holds the unsubscribe part or another locked block; nothing can be added to it');
        }

        return [$found['row'], $found['column']];
    }

    private function assertRowFree(array $layout, int $rowIndex): void
    {
        if ($this->rowIsLocked($layout['page']['rows'][$rowIndex])) {
            throw new DomainException('that row holds the unsubscribe part or another locked block and cannot be removed, moved or duplicated');
        }
    }

    private function assertBlockFree(array $layout, array $found): array
    {
        if ($found['kind'] !== 'block') {
            throw new DomainException('id must be a row_id or a module_id, not a column');
        }
        $row    = $layout['page']['rows'][$found['row']];
        $module = $row['columns'][$found['column']]['modules'][$found['module']];
        if (Arr::get($row, 'locked') === true || $this->blockIsLocked($module)) {
            throw new DomainException('that block is locked (the unsubscribe part, custom HTML holding it, or a locked row) and cannot be changed by the assistant');
        }

        return $module;
    }

    private function rowIsLocked(array $row): bool
    {
        return Arr::get($row, 'locked') === true
            || collect($row['columns'] ?? [])->contains(fn (array $column) => collect($column['modules'] ?? [])->contains(fn (array $module) => $this->blockIsLocked($module)));
    }

    private function blockIsLocked(array $module): bool
    {
        return self::isLockedBlock($module);
    }

    /**
     * Rows go above the unsubscribe part, which stays the last thing a reader sees.
     */
    private function rowPosition(array $layout, mixed $position, bool $moving = false): int
    {
        $footer = $this->footerIndex($layout);
        if ($position === null) {
            return $footer;
        }
        if (!is_int($position) || $position < 0 || $position > $footer) {
            throw new DomainException('position must be between 0 and '.$footer.($moving ? ' (counted without the row being moved)' : '').': nothing can go below the unsubscribe part');
        }

        return $position;
    }

    private function blockPosition(array $modules, mixed $position): int
    {
        if ($position === null) {
            return count($modules);
        }
        if (!is_int($position) || $position < 0 || $position > count($modules)) {
            throw new DomainException('position must be between 0 and '.count($modules).' in that column');
        }

        return $position;
    }

    private function footerIndex(array $layout): int
    {
        foreach (Arr::get($layout, 'page.rows', []) as $rowIndex => $row) {
            foreach ($row['columns'] ?? [] as $column) {
                foreach ($column['modules'] ?? [] as $module) {
                    if (self::blockType($module) === 'unsubscribe' || self::isUnsubscribeHtml($module)) {
                        return $rowIndex;
                    }
                }
            }
        }

        return count(Arr::get($layout, 'page.rows', []));
    }

    private function newRef(array $layout, array $change, array $aliases): ?string
    {
        $ref = $change['ref'] ?? null;
        if ($ref === null) {
            return null;
        }
        if (isset($aliases[$ref]) || Str::contains(json_encode($layout), '"'.$ref.'"')) {
            throw new DomainException('ref '.$ref.' is already used; pick another name');
        }

        return $ref;
    }

    private function withNewUuids(array $value): array
    {
        foreach ($value as $key => $item) {
            if ($key === 'uuid') {
                $value[$key] = (string) Str::uuid();
            } elseif (is_array($item)) {
                $value[$key] = $this->withNewUuids($item);
            }
        }

        return $value;
    }

    private function messageWidth(array $layout): string
    {
        $width = (int) Arr::get($layout, 'page.body.content.computedStyle.messageWidth', '650px');

        return ($width > 0 ? $width : 650).'px';
    }

    private function quoted(array $module): string
    {
        $summary = Str::limit(self::blockSummary($module), 60);

        return $summary === '' ? '' : '"'.$summary.'"';
    }
}
