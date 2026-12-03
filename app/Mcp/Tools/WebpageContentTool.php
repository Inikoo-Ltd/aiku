<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Models\Dropshipping\ModelHasWebBlocks;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Reads the blocks of a shop webpage (website slug, domain or shop code, and page as a url or path; empty page for the home page) with every text in each block: block_id, block type, and the texts by path (headings, paragraphs as HTML, links, button labels). Texts are those in the workshop, the same customers see unless has_unpublished_changes is true. With edits ({block_id, path, value} with the whole new text of that path, HTML kept as in the original) it previews the change without saving anything: each text before and after, and errors. Show the user every before and after, then call webpage-content-write-tool with the same edits only after they said yes in their own words. Only texts are editable: never links, image files, styling, code blocks or the blocks the system fills from products, families and collections. Texts over 20000 characters are listed under too_long_to_edit and cannot be changed here. Only for users enrolled to edit webpages through their assistant, in the shops where they can edit the website.')]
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

        if (!$request->has('edits')) {
            return Response::json([
                ...$page,
                'blocks' => $webpage->modelHasWebBlocks()->with('webBlock.webBlockType')->orderBy('position')->get()
                    ->map(fn (ModelHasWebBlocks $block) => [
                        'block_id' => $block->id,
                        'type'     => $block->webBlock->webBlockType->code,
                        'visible'  => (bool) $block->show,
                        'editable' => !$this->isLocked($block),
                        'texts'    => $this->texts($block),
                        'too_long_to_edit' => array_keys($this->texts($block, longOnes: true)),
                    ])->values()->all(),
            ]);
        }

        $resolved = $this->resolveEdits($webpage, $request->get('edits'));

        return Response::json([
            ...$page,
            'edits'  => $resolved['rows'],
            'saved'  => false,
            'next'   => $page['blocked_reason'] ?? 'Show the user each before and after. Call webpage-content-write-tool with the same website, page and edits only after they said yes in their own words. It is saved as a draft; customers see it once someone publishes the page.',
        ]);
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
            ]))->description('Omit to read the page. Up to 50 texts to preview, nothing is saved'),
        ];
    }
}
