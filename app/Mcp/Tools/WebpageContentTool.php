<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Reads the blocks of a shop webpage (website slug, domain or shop code, and page as a url or path; empty page for the home page) with its blocks in the order customers see them: block_id, position, type, who sees it (shown_to), a summary and every text by path (headings, paragraphs as HTML, links, button labels). Texts are those in the workshop, the same customers see unless has_unpublished_changes is true. With edits ({block_id, path, value} with the whole new text of that path, HTML kept as in the original) or layout_changes (add_block, remove, move, duplicate, show, style, set_link, set_image, applied in order) it previews the change without saving anything: each text before and after, the page after the layout changes, and errors. Show the user every before and after, then call webpage-content-write-tool with the same edits only after they said yes in their own words. Styles only from style_properties (background and text colour, padding, margin, border); links only to pages of this website, websites of this group or social networks; pictures only ones already on the page; never free CSS, code blocks or the blocks the system fills from products, families and collections; new blocks only of the types in block_types. Texts over 20000 characters are listed under too_long_to_edit and cannot be changed here. Only for users enrolled to edit webpages through their assistant, in the shops where they can edit the website.')]
#[IsReadOnly]
class WebpageContentTool extends AikuWebpageContentTool
{
    public function handle(Request $request): Response
    {
        $request->validate($this->editRules());

        $denied = $this->denied($request);
        if ($denied) {
            return $denied;
        }

        $website = $this->editableWebsite($request);
        if ($website instanceof Response) {
            return $website;
        }

        $webpage = $this->editableWebpage($request, $website);
        if ($webpage instanceof Response) {
            return $webpage;
        }

        $page = [
            'website'          => $website->domain,
            'page'             => $webpage->canonical_url,
            'title'            => $webpage->title,
            'state'            => $webpage->state->value,
            'has_unpublished_changes' => (bool) $webpage->is_dirty,
            'blocked_reason'   => $this->draftOwnedBySomeoneElse($webpage, $request->user()),
            'workshop_url'     => $this->workshopUrl($webpage),
        ];

        if (!$request->has('edits') && !$request->has('layout_changes')) {
            return Response::json([
                ...$page,
                'layout_note' => 'blocks are listed in the order customers see them; shown_to says who sees each one, and editable false marks code blocks and blocks the system fills, which cannot be changed here. layout_changes add a block of a type in block_types (with its texts by the paths listed there), remove, move or duplicate a block, or change who sees it (show with shown_to), or restyle it (style with styles from style_properties, only those listed under the block styles, which shows their desktop values), or point a link listed under the block links somewhere else (set_link: a page of this website by its path, or https to a website of this group or a social network) or show another picture already on this page (set_image with an original listed under pictures).',
                'blocks'      => $this->pageBlocks($webpage),
                'block_types' => self::blockTypeCatalogue($website),
                'style_properties' => self::webpageStyleCatalogue(),
            ]);
        }

        $resolved = $this->resolvePage($webpage, $website, $request->get('edits', []), $request->get('layout_changes', []));

        return Response::json(array_filter([
            ...$page,
            'edits'          => $resolved['rows'] ?: null,
            'layout_changes' => $resolved['layout_rows'] ?: null,
            'layout_after'   => $resolved['layout_rows'] ? $this->layoutAfter($resolved['blocks']) : null,
            'saved'          => false,
            'next'           => $page['blocked_reason'] ?? 'Show the user each before and after, and the page after the layout changes. Call webpage-content-write-tool with the same website, page, edits and layout_changes only after they said yes in their own words. It is saved as a draft; customers see it once someone publishes the page.',
        ], fn ($value) => $value !== null));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'website' => $schema->string()->description('Website slug or domain, or its shop code')->required(),
            'page'    => $schema->string()->description('Url or path of the webpage; empty for the home page')->required(),
            'edits'   => $schema->array()->items($schema->object([
                'block_id' => $schema->integer()->description('block_id as listed')->required(),
                'path'     => $schema->string()->description('Path of the text as listed, e.g. data.fieldValue.value')->required(),
                'value'    => $schema->string()->description('The whole new text of that path, HTML as in the original')->required(),
            ]))->description('Omit, with layout_changes, to read the page. Up to 50 texts to preview, nothing is saved'),
            'layout_changes' => $this->layoutChangesSchema($schema),
        ];
    }
}
