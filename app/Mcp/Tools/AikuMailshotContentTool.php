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

    protected function denied(Request $request): ?Response
    {
        if ($request->user()?->can_use_mcp_mailshots) {
            return null;
        }

        return Response::error('Writing newsletters and marketing emails is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
    }

    protected function editableShop(Request $request): Shop|Response
    {
        $identifier = strtolower(trim((string) $request->string('shop')));
        $shops      = Shop::where('group_id', $request->user()->group_id)->orderBy('id')->get(['id', 'slug', 'code', 'name', 'organisation_id'])
            ->filter(fn (Shop $shop) => $this->canEditMarketing($request, $shop));

        $shop = $shops->first(fn (Shop $shop) => in_array($identifier, [strtolower($shop->slug), strtolower($shop->code)], true));
        if ($shop) {
            return $shop;
        }

        if ($shops->isEmpty()) {
            return Response::error('You cannot edit the marketing emails of any shop.');
        }

        return Response::error("'{$request->string('shop')}' is not a shop whose marketing emails you can edit. Use one of: ".$shops->map(fn (Shop $shop) => $shop->code.' ('.$shop->name.')')->implode(', ').'.');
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

    protected function findMailshot(Request $request, Shop $shop): Mailshot|Response
    {
        $identifier = trim((string) $request->string('mailshot'));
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

                    $moduleId         = is_string(Arr::get($module, 'uuid')) ? $module['uuid'] : "position-$rowIndex-$columnIndex-$moduleIndex";
                    $texts[$moduleId] = [
                        'type' => Str::after($module['type'], 'mailup-bee-newsletter-modules-'),
                        'path' => "page.rows.$rowIndex.columns.$columnIndex.modules.$moduleIndex.descriptor.$field",
                        'text' => $text,
                    ];
                }
            }
        }

        return $texts;
    }

    /**
     * Changes whenever the draft, subject or preview text changes, so a save applies only to what the person saw.
     */
    protected function draftVersion(Mailshot $mailshot): string
    {
        return md5(json_encode([$mailshot->subject, $mailshot->preview_text, $mailshot->email?->unpublishedSnapshot?->layout]));
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, layout: ?array, fields: array<string, ?string>}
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

        $layoutChanged = collect($rows)->contains(fn (array $row) => $row['status'] === 'change' && !in_array($row['module_id'], ['subject', 'preview_text'], true));

        return ['rows' => $rows, 'layout' => $layoutChanged ? $layout : null, 'fields' => $fields];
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
        ];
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
