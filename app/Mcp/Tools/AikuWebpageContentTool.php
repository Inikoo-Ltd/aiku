<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Web\Webpage\EnforceFamilyWebBlocksOrder;
use App\Actions\Web\Webpage\SyncWebpageWebBlocks;
use App\Actions\Web\Webpage\WithFillWorkshopWebBlocks;
use App\Enums\Web\WebBlockType\WebBlockTemplateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use App\Models\SysAdmin\User;
use App\Models\Web\WebBlockType;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Throwable;

/**
 * Webpage tools are gated by can_use_mcp_webpages on top of the website edit permission of the shop.
 * They only change texts that are already in a block, through UpdateModelHasWebBlocks, so the change
 * lands in the workshop draft: storefronts render published_layout, and a person publishes.
 */
abstract class AikuWebpageContentTool extends AikuWebsiteRedirectsTool
{
    use WithWebpageLayoutChanges;
    use WithFillWorkshopWebBlocks;

    public const array BLOCKS_WITHOUT_VISIBILITY_OPTIONS = ['login', 'register', 'register-dashboard', 'register-dashboard-2', 'forgot-password', 'blog-categories'];

    public const array BLOCKS_NOT_EDITABLE_VISIBLE = ['sub-departments-1', 'sub-departments-2'];

    public const int MAX_EDITS = 50;

    public const int MAX_TEXT_LENGTH = 20000;

    public const int SUMMARY_LENGTH = 160;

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

        if ($webpage->isLocked() && $webpage->locked_by_user_id !== $user->id && $webpage->lockGrantFor($user) === null) {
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
    public static function layoutTexts(array $layout, bool $longOnes = false): array
    {
        return collect(Arr::dot(Arr::get($layout, 'data.fieldValue', []), 'data.fieldValue.'))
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

    public static function blockSummary(string $type, array $layout): string
    {
        if (self::typeIsLocked($type)) {
            return '';
        }

        return Str::limit(Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', implode(' ', self::layoutTexts($layout)))))), self::SUMMARY_LENGTH);
    }

    public static function shownTo(bool $show, bool $loggedIn, bool $loggedOut): string
    {
        return match (true) {
            !$show || (!$loggedIn && !$loggedOut) => 'hidden',
            $loggedIn && $loggedOut               => 'everyone',
            $loggedIn                             => 'logged in customers',
            default                               => 'logged out visitors',
        };
    }

    public static function typeIsLocked(string $type): bool
    {
        return (bool) preg_match(self::LOCKED_BLOCK_TYPES, $type);
    }

    /**
     * The page as the read gives it: every block in the order customers see them, with what the workshop lets a
     * person do to it.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function pageBlocks(Webpage $webpage): array
    {
        $blocks = $this->blocksWithWorkshopRules($webpage);
        $types  = WebBlockType::whereIn('id', array_column($blocks, 'web_block_type_id'))->get()->keyBy('id');

        return collect($blocks)->values()->map(function (array $block, int $index) use ($types) {
            $allowed = self::allowedActions($block);
            $edit    = in_array('edit', $allowed, true);
            $restyle = in_array('restyle', $allowed, true);
            $type    = $types->get($block['web_block_type_id']);

            return [
                'block_id'         => $block['id'],
                'position'         => $index + 1,
                'type'             => $block['type'],
                'name'             => $type?->name,
                'shown_to'         => self::shownTo($block['show'], $block['show_logged_in'], $block['show_logged_out']),
                'editable'         => $edit,
                'allowed'          => $allowed,
                'summary'          => self::blockSummary($block['type'], $block['layout']),
                'texts'            => $edit ? self::layoutTexts($block['layout']) : [],
                'too_long_to_edit' => $edit ? array_keys(self::layoutTexts($block['layout'], longOnes: true)) : [],
                'styles'           => $restyle ? self::currentStyles($block['layout'], $type ? self::defaultLayout($type) : null) : [],
                'links'            => $restyle ? self::layoutLinks($block['layout']) : [],
                'pictures'         => $restyle ? self::layoutPictures($block['layout']) : [],
            ];
        })->all();
    }

    /**
     * The blocks of the page (SyncWebpageWebBlocks::state) with the rules the workshop applies to each: the
     * permissions the server fills for it (WithFillWorkshopWebBlocks, as WebpageWorkshopResource does; a block the
     * workshop does not show, or that cannot be filled, gets none) and whether the family template keeps it at the
     * top of the page.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function blocksWithWorkshopRules(Webpage $webpage): array
    {
        $snapshotBlocks = Arr::get((array) ($webpage->unpublishedSnapshot?->layout ?? []), 'web_blocks', []);
        $filled         = collect();
        foreach ($snapshotBlocks as $key => $snapshotBlock) {
            try {
                $filled = $filled->merge($this->fillWebBlock($webpage, [], $key, $snapshotBlock, false));
            } catch (Throwable) {
                continue;
            }
        }
        $filled     = $filled->keyBy('id');
        $inSnapshot = collect($snapshotBlocks)->pluck('id')->filter()->flip();

        $catalogue = $webpage->type === WebpageTypeEnum::CATALOGUE;
        $blocks    = array_map(fn (array $block) => [
            ...$block,
            'ref'         => null,
            'catalogue'   => $catalogue,
            'permissions' => match (true) {
                $filled->has($block['id'])     => Arr::get($filled->get($block['id']), 'web_block.layout.data.permissions'),
                $inSnapshot->has($block['id']) => [],
                default                        => null,
            },
            'fixed'       => false,
        ], SyncWebpageWebBlocks::state($webpage));

        foreach (self::familyFixedIndexes($blocks) as $index) {
            $blocks[$index]['fixed'] = true;
        }

        return $blocks;
    }

    /**
     * The blocks EnforceFamilyWebBlocksOrder keeps first: the family-2/3 block, the first product list and the
     * extra description that goes with it.
     *
     * @return array<int, int>
     */
    public static function familyFixedIndexes(array $blocks): array
    {
        $types  = array_column($blocks, 'type');
        $family = collect($types)->search(fn (string $type) => array_key_exists($type, EnforceFamilyWebBlocksOrder::LOCKED_FAMILY_CODES));
        if ($family === false) {
            return [];
        }

        $products = collect($types)->search(fn (string $type) => in_array($type, WebBlockTemplateEnum::LIST_PRODUCTS->templateCodes(), true));
        $extra    = array_search(EnforceFamilyWebBlocksOrder::LOCKED_FAMILY_CODES[$types[$family]], $types, true);

        return array_values(array_filter([$family, $products, $extra], fn ($index) => $index !== false));
    }

    /**
     * Text edits first, then layout changes, on a copy of the page: blocks is the page as it would be saved.
     *
     * @return array{rows: array<int, array<string, mixed>>, layout_rows: array<int, array<string, mixed>>, blocks: array<int, array<string, mixed>>, changed: bool}
     */
    protected function resolvePage(Webpage $webpage, Website $website, array $edits, array $layoutChanges = []): array
    {
        $original = $this->blocksWithWorkshopRules($webpage);
        $blocks   = $original;
        $indexes  = array_flip(array_column($blocks, 'id'));
        $rows     = [];

        foreach ($edits as $edit) {
            $blockId = (int) $edit['block_id'];
            $path    = (string) $edit['path'];
            $value   = (string) $edit['value'];
            $index   = $indexes[$blockId] ?? null;
            $block   = $index === null ? null : $blocks[$index];
            $locked  = $block ? self::workshopRefusal($block, 'edit') : null;
            $before  = $block && $locked === null ? (self::layoutTexts($block['layout'])[$path] ?? null) : null;

            $status = match (true) {
                !$block                         => 'error: block '.$blockId.' is not on this page',
                $locked !== null                => 'error: '.$locked,
                $before === null                => 'error: '.$path.' is not a text of this block; use the paths webpage-content-tool lists',
                $this->unsafe($value, $before)  => 'error: scripts, frames, embedded objects, inline event handlers, fixed positioning, new pictures and links other than web, email or phone are not allowed',
                mb_strlen($value) > self::MAX_TEXT_LENGTH => 'error: the new text is longer than '.self::MAX_TEXT_LENGTH.' characters',
                $before === $value              => 'unchanged',
                default                         => 'change',
            };

            if ($status === 'change') {
                data_set($blocks[$index]['layout'], $path, $value);
            }

            $rows[] = [
                'block_id'   => $blockId,
                'block_type' => $block['type'] ?? null,
                'path'       => $path,
                'before'     => $before,
                'after'      => $value,
                'status'     => $status,
            ];
        }

        $layoutRows = match (true) {
            !$layoutChanges                           => [],
            $webpage->type === WebpageTypeEnum::CATALOGUE => array_map(fn (array $change) => [
                'action' => (string) ($change['action'] ?? ''),
                'status' => 'error: product, collection and catalogue pages keep the blocks, layout, styles, links and pictures the system and the website templates give them; only texts can change here',
            ], $layoutChanges),
            default                                   => $this->applyLayoutChanges($blocks, $layoutChanges, $website),
        };

        return ['rows' => $rows, 'layout_rows' => $layoutRows, 'blocks' => $blocks, 'changed' => $blocks != $original];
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
            'layout_changes'              => ['sometimes', 'array', 'min:1', 'max:'.self::MAX_EDITS],
            'layout_changes.*.action'     => ['required', 'string', 'in:'.implode(',', self::LAYOUT_ACTIONS)],
            'layout_changes.*.block_id'   => ['sometimes', 'nullable', 'integer'],
            'layout_changes.*.ref'        => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_-]*$/'],
            'layout_changes.*.type'       => ['sometimes', 'nullable', 'string', 'max:100'],
            'layout_changes.*.position'   => ['sometimes', 'nullable', 'integer', 'min:1'],
            'layout_changes.*.shown_to'   => ['sometimes', 'nullable', 'string', 'in:'.implode(',', array_keys(self::SHOWN_TO))],
            'layout_changes.*.styles'     => ['sometimes', 'array', 'max:20'],
            'layout_changes.*.screen'     => ['sometimes', 'nullable', 'string', 'in:all,'.implode(',', self::SCREENS)],
            'layout_changes.*.path'       => ['sometimes', 'nullable', 'string', 'max:500'],
            'layout_changes.*.href'       => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_URL_LENGTH],
            'layout_changes.*.target'     => ['sometimes', 'nullable', 'string', 'in:'.implode(',', self::LINK_TARGETS)],
            'layout_changes.*.src'        => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_URL_LENGTH],
            'layout_changes.*.alt'        => ['sometimes', 'nullable', 'string', 'max:500'],
            'layout_changes.*.texts'      => ['sometimes', 'array', 'max:'.self::MAX_EDITS],
            'layout_changes.*.texts.*.path'  => ['required', 'string', 'max:500'],
            'layout_changes.*.texts.*.value' => ['present', 'nullable', 'string'],
        ];
    }

    protected function layoutChangesSchema(JsonSchema $schema): mixed
    {
        return $schema->array()->items($schema->object([
            'action'   => $schema->string()->enum(self::LAYOUT_ACTIONS)->description('add_block (type, position, ref, texts), remove (block_id or ref), move (block_id or ref, position), duplicate (block_id or ref, position, ref), show (block_id or ref, shown_to), style (block_id or ref, styles, screen), set_link (block_id or ref, path, href, target), set_image (block_id or ref, path, src, alt)')->required(),
            'block_id' => $schema->integer()->description('block_id as listed'),
            'ref'      => $schema->string()->description('With add_block or duplicate: a name for the new block, so later changes in the same request can point at it; otherwise the ref of a block added earlier in this request'),
            'type'     => $schema->string()->description('add_block: a type from block_types'),
            'position' => $schema->integer()->description('1 is the top of the page; add_block puts it at the bottom without one, duplicate right below the original'),
            'shown_to' => $schema->string()->enum(array_keys(self::SHOWN_TO))->description('show: who sees the block'),
            'styles'   => $schema->object()->description('style: properties from style_properties with their new value, e.g. {"background_color": "#F5E6D3", "padding_top": 40}; only those listed under the block\'s styles'),
            'screen'   => $schema->string()->enum(['all', ...self::SCREENS])->description('style: all (default) changes it on every screen; desktop, tablet or mobile only on that one'),
            'path'     => $schema->string()->description('set_link: a path listed under the block\'s links; set_image: a path listed under its pictures'),
            'href'     => $schema->string()->description('set_link: a page of this website by its path (/about-us), or https to a website of this group or a social network'),
            'target'   => $schema->string()->enum(self::LINK_TARGETS)->description('set_link: _self opens in the same tab, _blank in a new one'),
            'src'      => $schema->string()->description('set_image: the original of a picture already on this page, as listed under pictures'),
            'alt'      => $schema->string()->description('set_image: the picture description, plain text'),
            'texts'    => $schema->array()->items($schema->object([
                'path'  => $schema->string()->description('A path block_types lists for that type')->required(),
                'value' => $schema->string()->description('The whole text, HTML as in the default')->required(),
            ]))->description('add_block: the texts of the new block; the others keep the type\'s default'),
        ]))->description('Applied in order, after the edits. Positions count the page as it is after the changes before it');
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
