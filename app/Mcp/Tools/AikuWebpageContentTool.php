<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Models\Dropshipping\ModelHasWebBlocks;
use App\Models\SysAdmin\User;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Webpage tools are gated by can_use_mcp_webpages on top of the website edit permission of the shop.
 * They only change texts that are already in a block, through UpdateModelHasWebBlocks, so the change
 * lands in the workshop draft: storefronts render published_layout, and a person publishes.
 */
abstract class AikuWebpageContentTool extends AikuWebsiteRedirectsTool
{
    public const int MAX_EDITS = 50;

    public const int MAX_TEXT_LENGTH = 20000;

    /**
     * Code and embeds, and the blocks whose content the system fills from products, families and collections.
     */
    public const string LOCKED_BLOCK_TYPES = '/^(script|iframe|department-|sub-department|collection|families|family-|see-also|appointment|register-dashboard|recommendation|luigi|product|related|new-in|blog-list)/';

    private const array TEXT_KEYS = ['text', 'value', 'title', 'subtitle', 'sub_title', 'description', 'label', 'alt', 'caption', 'heading', 'headline', 'content', 'button_text', 'placeholder'];

    private const array SKIPPED_SEGMENTS = ['container', 'properties', 'link', 'source', 'product', 'products', 'family', 'families', 'banner_responsive'];

    protected function denied(Request $request): ?Response
    {
        if ($request->user()?->can_use_mcp_webpages) {
            return null;
        }

        return Response::error('Editing webpages is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
    }

    protected function editableWebpage(Request $request, Website $website): Webpage|Response
    {
        $page = (string) $request->string('page');
        foreach ($this->pathCandidates($website, $page) as $path) {
            $webpages = Webpage::where('website_id', $website->id)->where('url', $path)->get();
            if ($webpages->count() === 1) {
                return $webpages->first();
            }
            if ($webpages->count() > 1) {
                return Response::error("Several pages of {$website->domain} answer to '$page': ".$webpages->pluck('canonical_url')->implode(', ').'. Give the full url.');
            }
        }

        return Response::error("'$page' is not a page of {$website->domain}.");
    }

    protected function draftOwnedBySomeoneElse(Webpage $webpage, User $user): ?string
    {
        if (in_array($webpage->sub_type, [WebpageSubTypeEnum::FAMILY, WebpageSubTypeEnum::DEPARTMENT, WebpageSubTypeEnum::SUB_DEPARTMENT], true)) {
            return 'Family and department pages cannot be edited here: publishing the website\'s family or department description publishes the draft of every such page at once, so this change could go live unreviewed. Nothing was changed.';
        }

        if (!$webpage->canBeEditedBy($user)) {
            return 'This page is locked by someone else. Ask them to unlock it or grant you access first. Nothing was changed.';
        }

        if ($webpage->publish_scheduled_at) {
            return 'This page is scheduled to be published on '.$webpage->publish_scheduled_at->toDateTimeString().' (UTC), which would publish this change unreviewed. Ask whoever scheduled it to publish or cancel the schedule first. Nothing was changed.';
        }

        if (!$webpage->is_dirty) {
            return null;
        }

        $publisherId = $webpage->unpublishedSnapshot?->publisher_id;
        if ($publisherId === $user->id) {
            return null;
        }

        $name = $publisherId ? User::find($publisherId)?->contact_name : null;

        return 'This page has changes waiting to be published'.($name ? ' by '.$name : '').'. Ask them to publish or discard them in the workshop first, so their draft and this change are not mixed. Nothing was changed.';
    }

    /**
     * The visible texts of a block: strings under data.fieldValue whose key names a text (a heading, a paragraph,
     * a label, an image alt), never links, image sources, styling or data the system fills.
     *
     * @return array<string, string>
     */
    protected function texts(ModelHasWebBlocks $modelHasWebBlock, bool $longOnes = false): array
    {
        if ($this->isLocked($modelHasWebBlock)) {
            return [];
        }

        return collect(Arr::dot(Arr::get($this->layoutArray($modelHasWebBlock), 'data.fieldValue', []), 'data.fieldValue.'))
            ->filter(function ($value, string $path) use ($longOnes) {
                $segments = explode('.', $path);
                $key      = collect($segments)->reverse()->first(fn (string $segment) => !is_numeric($segment) && !in_array($segment, ['desktop', 'tablet', 'mobile'], true));

                return is_string($value)
                    && trim($value) !== ''
                    && (mb_strlen($value) > self::MAX_TEXT_LENGTH) === $longOnes
                    && in_array($key, self::TEXT_KEYS, true)
                    && !array_intersect($segments, self::SKIPPED_SEGMENTS);
            })
            ->all();
    }

    protected function layoutArray(ModelHasWebBlocks $modelHasWebBlock): array
    {
        return json_decode(json_encode($modelHasWebBlock->webBlock->layout), true) ?? [];
    }

    protected function isLocked(ModelHasWebBlocks $modelHasWebBlock): bool
    {
        return (bool) preg_match(self::LOCKED_BLOCK_TYPES, $modelHasWebBlock->webBlock->webBlockType->code);
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, layouts: array<int, array>, blocks: array<int, ModelHasWebBlocks>}
     */
    protected function resolveEdits(Webpage $webpage, array $edits): array
    {
        $blocks  = $webpage->modelHasWebBlocks()->with('webBlock.webBlockType')->get()->keyBy('id');
        $layouts = [];
        $rows    = [];

        foreach ($edits as $edit) {
            $blockId = (int) $edit['block_id'];
            $path    = (string) $edit['path'];
            $value   = (string) $edit['value'];
            $block   = $blocks->get($blockId);
            $before  = $block ? ($this->texts($block)[$path] ?? null) : null;

            $status = match (true) {
                !$block                         => 'error: block '.$blockId.' is not on this page',
                $this->isLocked($block)         => 'error: '.$block->webBlock->webBlockType->code.' blocks hold code or are filled by the system and cannot be changed here',
                $before === null                => 'error: '.$path.' is not a text of this block; use the paths webpage-content-tool lists',
                $this->unsafe($value, $before)  => 'error: scripts, frames, embedded objects, inline event handlers, fixed positioning, new pictures and links other than web, email or phone are not allowed',
                mb_strlen($value) > self::MAX_TEXT_LENGTH => 'error: the new text is longer than '.self::MAX_TEXT_LENGTH.' characters',
                $before === $value              => 'unchanged',
                default                         => 'change',
            };

            if ($status === 'change') {
                $layouts[$blockId] ??= $this->layoutArray($block);
                data_set($layouts[$blockId], $path, $value);
            }

            $rows[] = [
                'block_id'   => $blockId,
                'block_type' => $block?->webBlock->webBlockType->code,
                'path'       => $path,
                'before'     => $before,
                'after'      => $value,
                'status'     => $status,
            ];
        }

        return ['rows' => $rows, 'layouts' => $layouts, 'blocks' => array_intersect_key($blocks->all(), $layouts)];
    }

    protected function unsafe(string $value, string $before = ''): bool
    {
        $pattern = '/<\s*\/?\s*(script|iframe|object|embed|style|link|meta|form|svg|math|base)\b|[\s\/"\']on[a-z]+\s*=|javascript\s*:|vbscript\s*:|data\s*:\s*text\/html|position\s*:\s*(fixed|absolute|sticky)/i';
        $decoded = $this->decodeEntities($value);

        if (preg_match($pattern, $value) || preg_match($pattern, $decoded) || preg_match($pattern, preg_replace('/\s+/', '', $decoded))) {
            return true;
        }

        preg_match_all('/\ssrc\s*=\s*(["\']?)([^"\'\s>]+)\1/i', $decoded, $sources);
        $knownSources = $this->decodeEntities($before);
        foreach ($sources[2] as $source) {
            if (!str_contains($knownSources, $source)) {
                return true;
            }
        }

        preg_match_all('/\shref\s*=\s*(["\']?)([^"\'\s>]*)\1/i', $decoded, $links);
        foreach ($links[2] as $link) {
            if (!preg_match('#^(https?://|/|\#|mailto:|tel:|$)#i', $link)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Browsers decode numeric entities even without their semicolon (&#106avascript:), html_entity_decode does not.
     */
    private function decodeEntities(string $value): string
    {
        $value = preg_replace_callback('/&#(x[0-9a-f]+|[0-9]+);?/i', fn (array $match) => mb_chr(str_starts_with(strtolower($match[1]), 'x') ? hexdec(substr($match[1], 1)) : (int) $match[1]) ?: '', $value);

        return html_entity_decode(html_entity_decode($value, ENT_QUOTES | ENT_HTML5), ENT_QUOTES | ENT_HTML5);
    }

    protected function editRules(): array
    {
        return [
            'website'          => ['required', 'string'],
            'page'             => ['present', 'nullable', 'string', 'max:2048'],
            'edits'            => ['sometimes', 'array', 'min:1', 'max:'.self::MAX_EDITS],
            'edits.*.block_id' => ['required', 'integer'],
            'edits.*.path'     => ['required', 'string', 'max:500'],
            'edits.*.value'    => ['present', 'nullable', 'string'],
        ];
    }

    protected function workshopUrl(Webpage $webpage): ?string
    {
        try {
            return route('grp.org.shops.show.web.webpages.workshop', [$webpage->organisation->slug, $webpage->shop->slug, $webpage->website->slug, $webpage->slug]);
        } catch (\Throwable) {
            return null;
        }
    }
}
