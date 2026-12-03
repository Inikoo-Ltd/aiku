<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Web\ModelHasWebBlocks\UpdateModelHasWebBlocks;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Saves the texts of a shop webpage that webpage-content-tool previewed, after the user saw every before and after and said yes in their own words. Pass the same website, page and edits, and their request as request_text. When any edit has an error nothing is changed. It is saved as a draft in the workshop: customers see it only once someone publishes the page, and the shop\'s web editors get a task to review and publish it. Refused on a page with unpublished changes by someone else. Every change is kept in the AI changes log with the request text and can be undone there. Only for users enrolled to edit webpages through their assistant, in the shops where they can edit the website.')]
class WebpageContentWriteTool extends AikuWebpageContentTool
{
    use WithMcpChangeLog;

    public function handle(Request $request): Response
    {
        $request->validate([
            ...$this->editRules(),
            'edits'        => ['required', 'array', 'min:1', 'max:'.self::MAX_EDITS],
            'request_text' => ['required', 'string', 'max:4000'],
        ]);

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

        $blocked = $this->draftOwnedBySomeoneElse($webpage, $request->user());
        if ($blocked) {
            return Response::error($blocked);
        }

        $resolved = $this->resolveEdits($webpage, $request->get('edits'));
        $errors   = collect($resolved['rows'])->filter(fn (array $row) => str_starts_with($row['status'], 'error'));
        if ($errors->isNotEmpty()) {
            return Response::error('Nothing was changed. '.$errors->map(fn (array $row) => 'block '.$row['block_id'].' '.$row['path'].': '.$row['status'])->implode('; '));
        }

        if ($resolved['layouts']) {
            if (!Auth::user()) {
                Auth::setUser($request->user());
            }

            $this->recordChange(
                $request,
                McpChangeTypeEnum::WEBPAGE_CONTENT,
                $website->domain.'/'.$webpage->url.': '.count(collect($resolved['rows'])->where('status', 'change')).' texts',
                ['webpage_id' => $webpage->id, 'model_has_web_block_ids' => array_keys($resolved['layouts'])],
                fn () => DB::transaction(function () use ($resolved) {
                    foreach ($resolved['layouts'] as $blockId => $layout) {
                        UpdateModelHasWebBlocks::make()->action($resolved['blocks'][$blockId], ['layout' => $layout]);
                    }
                })
            );
        }

        return Response::json([
            'website'       => $website->domain,
            'page'          => $webpage->canonical_url,
            'changed'       => collect($resolved['rows'])->where('status', 'change')->count(),
            'unchanged'     => collect($resolved['rows'])->where('status', 'unchanged')->count(),
            'published'     => false,
            'workshop_url'  => $this->workshopUrl($webpage),
            'change_log_id' => $this->mcpChange?->id,
            'note'          => 'Saved as a draft. Tell the user customers do not see it yet: someone publishes it from the workshop_url, and the shop\'s web editors got a task to review it. To undo, use ai-changes-tool with this change_log_id after the user confirmed.',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'website'      => $schema->string()->description('Website slug or domain, or its shop code, as in the preview')->required(),
            'page'         => $schema->string()->description('Url or path of the webpage, as in the preview')->required(),
            'edits'        => $schema->array()->items($schema->object([
                'block_id' => $schema->integer()->required(),
                'path'     => $schema->string()->required(),
                'value'    => $schema->string()->required(),
            ]))->description('The edits the user confirmed in the preview')->required(),
            'request_text' => $schema->string()->description('The user\'s request and confirmation, verbatim, kept in the change log')->required(),
        ];
    }
}
