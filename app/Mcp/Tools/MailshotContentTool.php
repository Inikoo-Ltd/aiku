<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Models\Comms\Mailshot;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Newsletters and marketing emails of a shop that are not sent or scheduled yet. With the shop only it lists them. With mailshot (id or slug) it reads its subject, preview text and every editable text of its workshop draft by module_id (headings, paragraphs and button labels as HTML, picture descriptions). With subject, preview_text or edits ({module_id, value} with the whole new text, HTML kept as in the original) it previews the change without saving anything: each text before and after, and errors. Show the user every before and after, then call mailshot-content-write-tool with the same arguments only after they said yes in their own words. Only the words change: every tag, link, picture and style must stay exactly as it is, and the unsubscribe part cannot be changed, and nothing is ever sent: a person publishes and sends from the workshop. Only for users enrolled to write newsletters through their assistant, in the shops where they can edit marketing.')]
#[IsReadOnly]
class MailshotContentTool extends AikuMailshotContentTool
{
    public function handle(Request $request): Response
    {
        $request->validate($this->editRules());

        $denied = $this->denied($request);
        if ($denied) {
            return $denied;
        }

        $shop = $this->editableShop($request);
        if ($shop instanceof Response) {
            return $shop;
        }

        if (!$request->get('mailshot')) {
            return Response::json([
                'shop'      => $shop->code,
                'mailshots' => $this->draftMailshots($shop)->limit(30)->get()->map(fn (Mailshot $mailshot) => [
                    ...$this->describe($mailshot),
                    'updated_at' => $mailshot->updated_at?->toIso8601String(),
                ])->all(),
            ]);
        }

        $mailshot = $this->findMailshot($request, $shop);
        if ($mailshot instanceof Response) {
            return $mailshot;
        }

        $email = [
            ...$this->describe($mailshot),
            'blocked_reason' => $this->refusal($mailshot),
            'note'           => $this->readyNote($mailshot),
        ];

        if ($email['blocked_reason']) {
            return Response::json($email);
        }

        if (!$request->has('subject') && !$request->has('preview_text') && !$request->has('edits')) {
            return Response::json([
                ...$email,
                'texts' => collect(self::moduleTexts($mailshot->email->unpublishedSnapshot->layout ?? []))
                    ->map(fn (array $text, string $moduleId) => ['module_id' => $moduleId, 'type' => $text['type'], 'text' => $text['text']])
                    ->values()->all(),
            ]);
        }

        return Response::json([
            ...$email,
            'edits' => $this->resolveEdits($mailshot, $request)['rows'],
            'saved' => false,
            'next'  => 'Show the user each before and after. Call mailshot-content-write-tool with the same shop, mailshot and changes and this draft_version only after they said yes in their own words. It is saved as a draft; nothing is sent.',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'shop'         => $schema->string()->description('Shop code or slug')->required(),
            'mailshot'     => $schema->string()->description('Mailshot id or slug; omit to list the ones that can be edited'),
            'subject'      => $schema->string()->description('New subject to preview, plain text'),
            'preview_text' => $schema->string()->description('New preview text to preview, plain text'),
            'edits'        => $schema->array()->items($schema->object([
                'module_id' => $schema->string()->description('module_id as listed')->required(),
                'value'     => $schema->string()->description('The whole new text of that module, HTML as in the original')->required(),
            ]))->description('Up to 50 texts to preview, nothing is saved'),
        ];
    }
}
