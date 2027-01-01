<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Enums\Comms\Mailshot\MailshotTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\Comms\Mailshot;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * Mailshot tools are gated by can_use_mcp_mailshots on top of the marketing edit permission of the shop.
 * They change the subject, the preview text and the texts already in the Beefree draft of the email workshop.
 * What is sent is the compiled HTML of the live snapshot, which only the workshop produces, so a person publishes and sends.
 */
abstract class AikuMailshotContentTool extends Tool
{
    use WithMcpPermissions;
    use WithMailshotLayoutChanges;
    use WithMailshotStyleChanges;
    use WithMailshotLinks;
    use WithMailshotHtml;

    public const int MAX_EDITS = 50;

    public const int MAX_TEXT_LENGTH = 20000;

    public const array EDITABLE_STATES = [MailshotStateEnum::IN_PROCESS, MailshotStateEnum::READY];

    public const array TYPES = [MailshotTypeEnum::NEWSLETTER, MailshotTypeEnum::MARKETING];

    /**
     * The one text of each Beefree module type that may change. Every other module (html, which holds the unsubscribe
     * link, merge content, social icons, video, dividers) is left alone.
     */
    public const array TEXT_FIELDS = [
        'mailup-bee-newsletter-modules-heading'   => 'heading.text',
        'mailup-bee-newsletter-modules-paragraph' => 'paragraph.html',
        'mailup-bee-newsletter-modules-text'      => 'text.html',
        'mailup-bee-newsletter-modules-button'    => 'button.label',
        'mailup-bee-newsletter-modules-image'     => 'image.alt',
    ];

    public const string MODULE_PREFIX = 'mailup-bee-newsletter-modules-';

    public const int SUMMARY_LENGTH = 160;

    /**
     * The blocks of the Email Workshop palette, as the assistant names them.
     */
    public const array BLOCK_TYPES = [
        'heading'         => 'A title, h1 to h3',
        'text'            => 'Rich text',
        'paragraph'       => 'A paragraph of rich text',
        'list'            => 'A bulleted or numbered list',
        'image'           => 'A picture, optionally linked',
        'button'          => 'A linked button',
        'divider'         => 'A horizontal line',
        'spacer'          => 'Empty vertical space',
        'social'          => 'Social network icons with links',
        'video'           => 'A video thumbnail linking to the video',
        'icons'           => 'A row of small icons with captions',
        'table'           => 'A table of texts',
        'html'            => 'Custom HTML',
        'products'        => 'Product cards filled from the catalogue',
        'dynamic content' => 'A block filled when the email is sent',
        'unsubscribe'     => 'The unsubscribe link every marketing email must keep',
    ];

    /**
     * Blocks the assistant never touches. Custom HTML is free unless it mentions unsubscribe: older emails keep their
     * unsubscribe link in one (see isUnsubscribeHtml).
     */
    public const array LOCKED_BLOCKS = ['unsubscribe'];

    public static function isLockedBlock(array $module): bool
    {
        return Arr::get($module, 'locked') === true || in_array(self::blockType($module), self::LOCKED_BLOCKS, true) || self::isUnsubscribeHtml($module);
    }

    /**
     * A custom HTML block holding the unsubscribe link of an older email. Comments do not count: pasted newsletters often
     * carry a note about keeping the unsubscribe footer.
     */
    public static function isUnsubscribeHtml(array $module): bool
    {
        return self::blockType($module) === 'html'
            && Str::contains(preg_replace('/<!--.*?(-->|$)/s', '', (string) Arr::get($module, 'descriptor.html.html')), 'unsubscribe', true);
    }

    protected function denied(Request $request): ?Response
    {
        if ($request->user()?->can_use_mcp_mailshots) {
            return null;
        }

        return Response::error('Writing newsletters and marketing emails is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
    }

    protected function editableShop(Request $request, ?string $given = null): Shop|Response
    {
        $given    ??= (string) $request->string('shop');
        $identifier = strtolower(trim($given));
        $shops      = Shop::where('group_id', $request->user()->group_id)->orderBy('id')->get(['id', 'slug', 'code', 'name', 'organisation_id'])
            ->filter(fn (Shop $shop) => $this->canEditMarketing($request, $shop));

        $shop = $shops->first(fn (Shop $shop) => in_array($identifier, [strtolower($shop->slug), strtolower($shop->code)], true));
        if ($shop) {
            return $shop;
        }

        if ($shops->isEmpty()) {
            return Response::error('You cannot edit the marketing emails of any shop.');
        }

        return Response::error("'$given' is not a shop whose marketing emails you can edit. Use one of: ".$shops->map(fn (Shop $shop) => $shop->code.' ('.$shop->name.')')->implode(', ').'.');
    }

    protected function canEditMarketing(Request $request, Shop $shop): bool
    {
        return $this->userCan($request, "marketing.$shop->id.edit") || $this->userCan($request, "supervisor-marketing.$shop->id");
    }

    protected function draftMailshots(Shop $shop): Builder
    {
        return Mailshot::where('shop_id', $shop->id)
            ->whereIn('type', self::TYPES)
            ->whereIn('state', self::EDITABLE_STATES)
            ->where('is_second_wave', false)
            ->latest('id');
    }

    protected function findMailshot(Request $request, Shop $shop, ?string $given = null): Mailshot|Response
    {
        $identifier = trim($given ?? (string) $request->string('mailshot'));
        $mailshot   = Mailshot::where('shop_id', $shop->id)->whereIn('type', self::TYPES)
            ->where(fn ($query) => ctype_digit($identifier) ? $query->where('id', (int) $identifier)->orWhere('slug', $identifier) : $query->where('slug', $identifier))
            ->first();

        if (!$mailshot) {
            return Response::error("'$identifier' is not a newsletter or marketing email of {$shop->code}. Call this tool with the shop only to list the ones that can be edited.");
        }

        return $mailshot;
    }

    /**
     * Why this mailshot cannot be edited, or null when it can.
     */
    protected function refusal(Mailshot $mailshot): ?string
    {
        return match (true) {
            !in_array($mailshot->state, self::EDITABLE_STATES, true) => 'This email is '.$mailshot->state->value.': only emails that are not sent, sending, stopped or scheduled can be edited. Nothing was changed.',
            $mailshot->is_second_wave                                 => 'This is the second wave of another email and copies it when that one is published: edit the original instead. Nothing was changed.',
            !$mailshot->email?->unpublishedSnapshot                   => 'This email has no draft yet: open it once in the workshop, then try again. Nothing was changed.',
            default                                                   => null,
        };
    }

    /**
     * Every editable text of a Beefree layout, in the order they appear. A module is named by its uuid, or by its position
     * when it has none (the workshop only saves uuids once a draft is edited there): draftVersion() keeps positions honest.
     *
     * @return array<string, array{type: string, path: string, text: string}>
     */
    public static function moduleTexts(array $layout): array
    {
        $texts = [];
        foreach (Arr::get($layout, 'page.rows', []) as $rowIndex => $row) {
            foreach (Arr::get($row, 'columns', []) as $columnIndex => $column) {
                foreach (Arr::get($column, 'modules', []) as $moduleIndex => $module) {
                    $field = self::TEXT_FIELDS[Arr::get($module, 'type')] ?? null;
                    $text  = $field ? Arr::get($module, 'descriptor.'.$field) : null;
                    if (!is_string($text) || Arr::get($module, 'locked') === true || Arr::get($row, 'locked') === true) {
                        continue;
                    }

                    $moduleId         = self::moduleId($module, $rowIndex, $columnIndex, $moduleIndex);
                    $texts[$moduleId] = [
                        'type' => Str::after($module['type'], self::MODULE_PREFIX),
                        'path' => "page.rows.$rowIndex.columns.$columnIndex.modules.$moduleIndex.descriptor.$field",
                        'text' => $text,
                    ];
                }
            }
        }

        return $texts;
    }

    /**
     * The HTML of every custom HTML block the assistant may change, by module_id.
     *
     * @return array<string, string>
     */
    public static function htmlBlocks(array $layout): array
    {
        $blocks = [];
        foreach (Arr::get($layout, 'page.rows', []) as $rowIndex => $row) {
            foreach (Arr::get($row, 'columns', []) as $columnIndex => $column) {
                foreach (Arr::get($column, 'modules', []) as $moduleIndex => $module) {
                    if (self::blockType($module) === 'html' && !self::isLockedBlock($module) && Arr::get($row, 'locked') !== true) {
                        $blocks[self::moduleId($module, $rowIndex, $columnIndex, $moduleIndex)] = (string) Arr::get($module, 'descriptor.html.html');
                    }
                }
            }
        }

        return $blocks;
    }

    public static function moduleId(array $module, int $rowIndex, int $columnIndex, int $moduleIndex): string
    {
        return is_string(Arr::get($module, 'uuid')) ? $module['uuid'] : "position-$rowIndex-$columnIndex-$moduleIndex";
    }

    /**
     * The draft as the workshop shows it: rows top to bottom, their columns left to right and the blocks in each,
     * every block with a short summary of what it shows.
     *
     * @return array<int, array{row_id: string, locked: bool, columns: array<int, array{column_id: string, width_percent: float, blocks: array<int, array<string, mixed>>}>}>
     */
    public static function layoutTree(array $layout): array
    {
        $texts = self::moduleTexts($layout);

        return collect(Arr::get($layout, 'page.rows', []))->map(function (array $row, int $rowIndex) use ($texts) {
            $rowLocked = Arr::get($row, 'locked') === true;

            return [
                'row_id'  => is_string(Arr::get($row, 'uuid')) ? $row['uuid'] : "row-$rowIndex",
                'locked'  => $rowLocked,
                'columns' => collect(Arr::get($row, 'columns', []))->map(fn (array $column, int $columnIndex) => [
                    'column_id'     => is_string(Arr::get($column, 'uuid')) ? $column['uuid'] : "row-$rowIndex-column-$columnIndex",
                    'width_percent' => self::columnWidthPercent($column),
                    'blocks'        => collect(Arr::get($column, 'modules', []))->map(function (array $module, int $moduleIndex) use ($rowIndex, $columnIndex, $rowLocked, $texts) {
                        $moduleId = self::moduleId($module, $rowIndex, $columnIndex, $moduleIndex);
                        $locked   = $rowLocked || self::isLockedBlock($module);

                        return [
                            'module_id'     => $moduleId,
                            'block'         => self::blockType($module),
                            'summary'       => Str::limit(self::blockSummary($module), self::SUMMARY_LENGTH),
                            'locked'        => $locked,
                            'text_editable' => isset($texts[$moduleId]),
                            ...(!$locked && self::blockType($module) === 'html' ? ['html' => (string) Arr::get($module, 'descriptor.html.html')] : []),
                        ];
                    })->values()->all(),
                ])->values()->all(),
            ];
        })->values()->all();
    }

    public static function columnWidthPercent(array $column): float
    {
        $gridColumns = (float) (Arr::get($column, 'grid-columns') ?? 12);
        $exactWidth  = Arr::get($column, 'aikuWidth');

        if (is_numeric($exactWidth) && abs((float) $exactWidth / 100 * 12 - $gridColumns) < 1) {
            return round((float) $exactWidth, 1);
        }

        return round($gridColumns / 12 * 100, 1);
    }

    public static function blockType(array $module): string
    {
        $type = Str::after((string) Arr::get($module, 'type'), self::MODULE_PREFIX);

        return match (true) {
            $type === 'html' && Arr::has($module, 'descriptor.aikuUnsubscribe')                          => 'unsubscribe',
            $type === 'html' && Arr::has($module, 'descriptor.aikuTable')                                => 'table',
            $type === 'merge-content' && preg_match('/^\s*\[unsubscribe\]\s*$/i', (string) Arr::get($module, 'descriptor.mergeContent.value')) => 'unsubscribe',
            $type === 'merge-content' && Arr::get($module, 'descriptor.aikuDynamicSource') === 'products' => 'products',
            $type === 'merge-content'                                                                    => 'dynamic content',
            default                                                                                      => $type,
        };
    }

    public static function blockSummary(array $module): string
    {
        $descriptor = Arr::get($module, 'descriptor', []);
        $plain      = fn (mixed $html) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)))));
        $joined     = fn (array $parts) => collect($parts)->map(fn ($part) => trim((string) $part))->filter()->implode(' · ');

        return match (self::blockType($module)) {
            'heading'         => $plain(Arr::get($descriptor, 'heading.text')),
            'paragraph'       => $plain(Arr::get($descriptor, 'paragraph.html')),
            'text'            => $plain(Arr::get($descriptor, 'text.html')),
            'list'            => $joined(array_map($plain, preg_split('/<\/li>/i', (string) Arr::get($descriptor, 'list.html')))),
            'button'          => $joined([$plain(Arr::get($descriptor, 'button.label')), Arr::get($descriptor, 'button.href')]),
            'image'           => $joined(['alt: '.$plain(Arr::get($descriptor, 'image.alt')), Arr::get($descriptor, 'image.src'), Arr::get($descriptor, 'image.href') ? 'links to '.Arr::get($descriptor, 'image.href') : null]),
            'spacer'          => (string) Arr::get($descriptor, 'spacer.style.height'),
            'social'          => $joined(Arr::pluck(Arr::get($descriptor, 'iconsList.icons', []), 'name')),
            'icons'           => $joined(array_map(fn ($icon) => Arr::get($icon, 'text') ?: Arr::get($icon, 'title'), Arr::get($descriptor, 'iconsList.icons', []))),
            'video'           => (string) Arr::get($descriptor, 'video.src'),
            'table'           => $joined(Arr::get($descriptor, 'aikuTable.header', [])),
            'unsubscribe'     => $joined([Arr::get($descriptor, 'aikuUnsubscribe.text'), Arr::get($descriptor, 'aikuUnsubscribe.linkLabel')]),
            'products', 'dynamic content' => (string) (Arr::get($descriptor, 'mergeContent.name') ?: Arr::get($descriptor, 'mergeContent.value')),
            'html'            => $plain(Arr::get($descriptor, 'html.html')),
            default           => '',
        };
    }

    /**
     * Changes whenever the draft, subject or preview text changes, so a save applies only to what the person saw.
     */
    protected function draftVersion(Mailshot $mailshot): string
    {
        return md5(json_encode([$mailshot->subject, $mailshot->preview_text, $mailshot->email?->unpublishedSnapshot?->layout]));
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, layout: ?array, fields: array<string, ?string>, layout_after: ?array}
     */
    protected function resolveEdits(Mailshot $mailshot, Request $request): array
    {
        $rows   = [];
        $fields = [];

        foreach (['subject', 'preview_text'] as $field) {
            if (!$request->has($field)) {
                continue;
            }
            $value  = trim((string) $request->get($field));
            $before = (string) $mailshot->{$field};
            $status = match (true) {
                $value === $before                                 => 'unchanged',
                $mailshot->state !== MailshotStateEnum::IN_PROCESS => 'error: this email is ready to send and its '.$field.' would go out as it is; change it on the mailshot page',
                $field === 'subject' && $value === ''              => 'error: the subject cannot be empty',
                $this->hasMarkup($value)                           => 'error: plain text only, no HTML',
                mb_strlen($value) > 255                            => 'error: longer than 255 characters',
                default                                            => 'change',
            };
            if ($status === 'change') {
                $fields[$field] = $value === '' ? null : $value;
            }
            $rows[] = ['module_id' => $field, 'type' => $field, 'before' => $before, 'after' => $value, 'status' => $status];
        }

        $layout = $mailshot->email->unpublishedSnapshot->layout ?? [];
        $texts  = self::moduleTexts($layout);
        $edited = [];

        foreach ($request->get('edits', []) as $edit) {
            $moduleId = (string) $edit['module_id'];
            $value    = (string) $edit['value'];
            $before   = $texts[$moduleId]['text'] ?? null;
            $isAlt    = ($texts[$moduleId]['type'] ?? null) === 'image';

            $status = match (true) {
                $before === null                          => 'error: '.$moduleId.' is not an editable text of this email; use the module_id values this tool lists',
                isset($edited[$moduleId])                 => 'error: this module is listed twice',
                $isAlt && $this->hasMarkup($value)        => 'error: a picture description is plain text only',
                $this->tags($value) !== $this->tags($before) => 'error: only the words can change: keep every tag, link, picture and style exactly as in the original, and add no new ones',
                mb_strlen($value) > self::MAX_TEXT_LENGTH => 'error: the new text is longer than '.self::MAX_TEXT_LENGTH.' characters',
                $before === $value                        => 'unchanged',
                default                                   => 'change',
            };

            if ($status === 'change') {
                data_set($layout, $texts[$moduleId]['path'], $value);
            }
            $edited[$moduleId] = true;

            $rows[] = ['module_id' => $moduleId, 'type' => $texts[$moduleId]['type'] ?? null, 'before' => $before, 'after' => $value, 'status' => $status];
        }

        $layoutChanges = $request->get('layout_changes', []);
        if ($layoutChanges) {
            $applied = $this->applyLayoutChanges($layout, $layoutChanges, $this->linkContext($mailshot->group_id, $mailshot->email->unpublishedSnapshot->layout ?? []));
            $layout  = $applied['layout'];
            $rows    = [...$rows, ...$applied['rows']];
        }

        $layoutChanged = collect($rows)->contains(fn (array $row) => $row['status'] === 'change' && !in_array($row['type'], ['subject', 'preview_text'], true));

        return [
            'rows'         => $rows,
            'layout'       => $layoutChanged ? $layout : null,
            'fields'       => $fields,
            'layout_after' => $layoutChanges ? self::layoutTree($layout) : null,
        ];
    }

    /**
     * Every tag as written, comments and unclosed ones included. Only the text between them may change, so no edit can add
     * or re-point a link, add a picture or tracking pixel, add a script or style, or hide what follows (the unsubscribe block).
     *
     * @return array<int, string>
     */
    protected function tags(string $html): array
    {
        preg_match_all('/<[^>]*>?/', $html, $matches);

        return $matches[0];
    }

    protected function hasMarkup(string $value): bool
    {
        return str_contains($value, '<') || str_contains($value, '>');
    }

    protected function editRules(): array
    {
        return [
            'shop'              => ['required', 'string'],
            'mailshot'          => ['sometimes', 'nullable', 'string', 'max:255'],
            'subject'           => ['sometimes', 'nullable', 'string', 'max:1000'],
            'preview_text'      => ['sometimes', 'nullable', 'string', 'max:1000'],
            'edits'             => ['sometimes', 'array', 'max:'.self::MAX_EDITS],
            'edits.*.module_id' => ['required', 'string', 'max:100'],
            'edits.*.value'     => ['present', 'nullable', 'string'],
            'layout_changes'             => ['sometimes', 'array', 'max:'.self::MAX_EDITS],
            'layout_changes.*.action'    => ['required', 'string', 'in:'.implode(',', self::LAYOUT_ACTIONS)],
            'layout_changes.*.id'        => ['sometimes', 'nullable', 'string', 'max:100'],
            'layout_changes.*.column_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'layout_changes.*.position'  => ['sometimes', 'nullable', 'integer', 'min:0'],
            'layout_changes.*.columns'   => ['sometimes', 'nullable', 'string', 'in:'.implode(',', array_keys(self::ROW_LAYOUTS))],
            'layout_changes.*.block'     => ['sometimes', 'nullable', 'string', 'max:50'],
            'layout_changes.*.text'      => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_TEXT_LENGTH],
            'layout_changes.*.level'     => ['sometimes', 'nullable', 'string', 'in:'.implode(',', self::HEADING_LEVELS)],
            'layout_changes.*.items'     => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_LIST_ITEMS],
            'layout_changes.*.items.*'   => ['string', 'max:500'],
            'layout_changes.*.ordered'   => ['sometimes', 'boolean'],
            'layout_changes.*.styles'            => ['sometimes', 'nullable', 'array', 'max:20'],
            'layout_changes.*.styles.*.property' => ['required', 'string', 'max:50'],
            'layout_changes.*.styles.*.value'    => ['required', 'string', 'max:50'],
            'layout_changes.*.href'      => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_URL_LENGTH],
            'layout_changes.*.src'       => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_URL_LENGTH],
            'layout_changes.*.alt'       => ['sometimes', 'nullable', 'string', 'max:500'],
            'layout_changes.*.html'      => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_HTML_LENGTH],
            'layout_changes.*.ref'       => ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^[A-Za-z][A-Za-z0-9_-]*$/'],
        ];
    }

    protected function layoutChangesSchema(JsonSchema $schema): mixed
    {
        return $schema->array()->items($schema->object([
            'action'    => $schema->string()->enum(self::LAYOUT_ACTIONS)->description('add_row, add_block, remove, move, duplicate, style, set_link, set_image, set_html or replace_body')->required(),
            'id'        => $schema->string()->description('remove, move, duplicate, style, set_link, set_image, set_html: a row_id or module_id as listed, or a ref given earlier in this list; style also takes email for the whole email'),
            'column_id' => $schema->string()->description('add_block, and move of a block: the column_id as listed, or <ref>-column-<n> of a row added earlier in this list'),
            'position'  => $schema->integer()->description('0 based place among the rows (add_row, move of a row) or among the blocks of the column; omitted: just above the unsubscribe part for rows, the end of the column for blocks'),
            'columns'   => $schema->string()->enum(array_keys(self::ROW_LAYOUTS))->description('add_row: column widths in twelfths, e.g. 6-6 for two halves'),
            'block'     => $schema->string()->enum(self::ADDABLE_BLOCKS)->description('add_block: the block to add'),
            'text'      => $schema->string()->description('add_block: heading and button label in plain text; text and paragraph as plain text (one paragraph per line) or HTML with only <p>, <br>, <strong>, <b>, <em>, <i>, <u>, <s>'),
            'level'     => $schema->string()->enum(self::HEADING_LEVELS)->description('add_block heading: h1, h2 or h3, default h1'),
            'items'     => $schema->array()->items($schema->string())->description('add_block list: the items, plain text'),
            'ordered'   => $schema->boolean()->description('add_block list: numbered instead of bullets'),
            'styles'    => $schema->array()->items($schema->object([
                'property' => $schema->string()->required(),
                'value'    => $schema->string()->required(),
            ]))->description('style: the properties to set, as listed in style_properties for that block, row or email; colours as #RRGGBB, sizes in px'),
            'href'      => $schema->string()->description('add_block button or image, set_link: https link to a website of this group\'s shops (allowed_link_domains) or a social network; empty on set_link of an image removes its link'),
            'src'       => $schema->string()->description('add_block image, set_image: a picture on aiku\'s media server or one already in this email'),
            'alt'       => $schema->string()->description('add_block image (required), set_image: plain text description of the picture'),
            'html'      => $schema->string()->description('add_block html, set_html (whole new HTML of that html block), replace_body: email-safe HTML of what goes inside <body>, up to '.self::MAX_HTML_LENGTH.' characters. Only '.implode(', ', self::HTML_TAGS).', with inline styles; no <style>, scripts, forms, iframes or comments; links as for href, pictures as for src; nothing hidden, positioned or oversized (at most '.self::MAX_LAYOUT_PIXELS.'px for widths and heights, '.self::MAX_SPACING_PIXELS.'px for spacing, borders and text; em and % font sizes only grow; all custom HTML of the email together at most about '.self::MAX_HTML_HEIGHT.'px tall); never the word unsubscribe'),
            'ref'       => $schema->string()->description('add_row, add_block, duplicate, replace_body: a name for the new row or block so later changes in this list can use it'),
        ]))->description('Up to 50 changes to the rows and blocks of the draft, applied in order');
    }

    protected function workshopUrl(Mailshot $mailshot): ?string
    {
        try {
            $section = $mailshot->type === MailshotTypeEnum::MARKETING ? 'mailshots' : 'newsletters';

            return route("grp.org.shops.show.marketing.$section.workshop", [$mailshot->organisation->slug, $mailshot->shop->slug, $mailshot->slug]);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function describe(Mailshot $mailshot): array
    {
        return [
            'mailshot_id'  => $mailshot->id,
            'slug'         => $mailshot->slug,
            'type'         => $mailshot->type->value,
            'state'        => $mailshot->state->value,
            'name'         => $mailshot->name,
            'subject'      => $mailshot->subject,
            'preview_text' => $mailshot->preview_text,
            'workshop_url' => $this->workshopUrl($mailshot),
            'draft_version' => $this->draftVersion($mailshot),
        ];
    }

    protected function readyNote(Mailshot $mailshot): ?string
    {
        return $mailshot->state === MailshotStateEnum::READY
            ? 'This email was already published and is ready to send with its earlier texts: until someone publishes it again from the workshop, the earlier texts are what is sent.'
            : null;
    }
}
