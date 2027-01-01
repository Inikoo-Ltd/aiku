<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Comms\Mailshot\UpdateMailshot;
use App\Actions\Comms\Mailshot\UpdateWorkshopMailShot;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Saves the subject, preview text, texts and layout changes (rows and blocks added, removed, moved, duplicated or restyled, custom HTML blocks added or replaced, or the whole body replaced by one HTML block) of a newsletter or marketing email that mailshot-content-tool previewed, after the user saw every before and after and said yes in their own words. Pass the same shop, mailshot and changes, the draft_version of the preview, and their request as request_text. When any change has an error nothing is changed. The changes are saved as a draft in the email workshop and nothing is sent: a person publishes and sends it from the workshop. Refused on emails that are sending, sent, stopped or scheduled. Every change is kept in the AI changes log with the request text and can be undone there. Only for users enrolled to write newsletters through their assistant, in the shops where they can edit marketing.')]
class MailshotContentWriteTool extends AikuMailshotContentTool
{
    use WithMcpChangeLog;

    public function handle(Request $request): Response
    {
        $request->validate([
            ...$this->editRules(),
            'mailshot'      => ['required', 'string', 'max:255'],
            'draft_version' => ['required', 'string', 'max:64'],
            'request_text'  => ['required', 'string', 'max:4000'],
        ]);

        $denied = $this->denied($request);
        if ($denied) {
            return $denied;
        }

        $shop = $this->editableShop($request);
        if ($shop instanceof Response) {
            return $shop;
        }

        $mailshot = $this->findMailshot($request, $shop);
        if ($mailshot instanceof Response) {
            return $mailshot;
        }

        $refusal = $this->refusal($mailshot);
        if ($refusal) {
            return Response::error($refusal);
        }

        if ($request->get('draft_version') !== $this->draftVersion($mailshot)) {
            return Response::error('This email changed since the preview, maybe someone is editing it in the workshop. Nothing was changed: preview it again with mailshot-content-tool and show the user the new before and after.');
        }

        $resolved = $this->resolveEdits($mailshot, $request);
        $errors   = collect($resolved['rows'])->filter(fn (array $row) => str_starts_with($row['status'], 'error'));
        if ($errors->isNotEmpty()) {
            return Response::error('Nothing was changed. '.$errors->map(fn (array $row) => $row['module_id'].': '.$row['status'])->implode('; '));
        }

        $changed = collect($resolved['rows'])->where('status', 'change')->count();
        if ($changed) {
            if (!Auth::user()) {
                Auth::setUser($request->user());
            }

            $this->recordChange(
                $request,
                McpChangeTypeEnum::MAILSHOT_CONTENT,
                $shop->code.' '.$mailshot->type->value.' '.$mailshot->subject.': '.$changed.' changes',
                ['mailshot_id' => $mailshot->id],
                fn () => DB::transaction(function () use ($mailshot, $resolved) {
                    if ($resolved['fields']) {
                        UpdateMailshot::make()->action($mailshot, $resolved['fields']);
                    }
                    if ($resolved['layout']) {
                        UpdateWorkshopMailShot::run($mailshot, ['layout' => $resolved['layout']]);
                    }
                })
            );
        }

        return Response::json([
            ...$this->describe($mailshot->refresh()),
            'changed'       => $changed,
            'unchanged'     => collect($resolved['rows'])->where('status', 'unchanged')->count(),
            'sent'          => false,
            'change_log_id' => $this->mcpChange?->id,
            'note'          => trim('Saved as a draft. Nothing was sent: tell the user to open the workshop_url, check it and publish it there. Once published, a person sends or schedules it in Aiku, or mailshot-schedule-tool schedules it if this user has it. '.$this->readyNote($mailshot).' Anyone with the workshop already open should reload it first, or their next save overwrites this. To undo, use ai-changes-tool with this change_log_id after the user confirmed.'),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'shop'         => $schema->string()->description('Shop code or slug, as in the preview')->required(),
            'mailshot'     => $schema->string()->description('Mailshot id or slug, as in the preview')->required(),
            'subject'      => $schema->string()->description('New subject the user confirmed'),
            'preview_text' => $schema->string()->description('New preview text the user confirmed'),
            'edits'        => $schema->array()->items($schema->object([
                'module_id' => $schema->string()->required(),
                'value'     => $schema->string()->required(),
            ]))->description('The edits the user confirmed in the preview'),
            'layout_changes' => $this->layoutChangesSchema($schema),
            'draft_version' => $schema->string()->description('draft_version as returned by the preview')->required(),
            'request_text' => $schema->string()->description('The user\'s request and confirmation, verbatim, kept in the change log')->required(),
        ];
    }
}
