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

#[Description('Newsletters and marketing emails of a shop that are not sent or scheduled yet. With the shop only it lists them. With mailshot (id or slug) it reads its subject, preview text, the layout of its workshop draft (rows, columns and blocks with a summary of each) and every editable text of its workshop draft by module_id (headings, paragraphs and button labels as HTML, picture descriptions). With subject, preview_text, edits ({module_id, value} with the whole new text, HTML kept as in the original) or layout_changes (add_row, add_block, remove, move, duplicate, style, set_link, set_image, set_html, replace_body, applied in order) it previews the change without saving anything: each text before and after, and errors. Show the user every before and after, then call mailshot-content-write-tool with the same arguments only after they said yes in their own words. In edits only the words change: every tag, link, picture and style must stay exactly as it is. Custom HTML goes in with add_block html, set_html or replace_body (the whole body as one HTML block). The unsubscribe part cannot be changed, and nothing is ever sent: a person publishes and sends from the workshop. Only for users enrolled to write newsletters through their assistant, in the shops where they can edit marketing.')]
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

        if (!$request->has('subject') && !$request->has('preview_text') && !$request->has('edits') && !$request->has('layout_changes')) {
            $layout = $mailshot->email->unpublishedSnapshot->layout ?? [];

            return Response::json([
                ...$email,
                'layout'      => self::layoutTree($layout),
                'block_types' => self::BLOCK_TYPES,
                'style_properties' => self::styleCatalogue(),
                'allowed_link_domains' => [...self::websiteDomains($mailshot->group_id), ...self::SOCIAL_DOMAINS],
                'texts'       => collect(self::moduleTexts($layout))
                    ->map(fn (array $text, string $moduleId) => ['module_id' => $moduleId, 'type' => $text['type'], 'text' => $text['text']])
                    ->values()->all(),
                'layout_note' => 'layout is the draft as the workshop shows it, rows top to bottom. Texts listed in texts change with edits. layout_changes add rows and blocks (heading, text, paragraph, list, button, image, divider, spacer, html), remove, move or duplicate rows and blocks, restyle a block, a row or the email (id email) with the properties in style_properties, change the link of a button or image (set_link) or the picture of an image (set_image), replace the HTML of an html block (set_html, its current HTML is in layout) or replace every unlocked row above the unsubscribe part with one html block (replace_body). Custom HTML is email-safe markup with inline styles only: tables and text tags, no <style>, scripts, forms, iframes or comments, nothing hidden or positioned, and never the word unsubscribe; it is saved as aiku\'s parser writes it back. Links only over https to allowed_link_domains and their subdomains; pictures only from aiku\'s media server or already in this email. Locked blocks and rows (the unsubscribe part, custom HTML holding it) cannot be touched and nothing goes below the unsubscribe part. Links inside texts and new uploads are done in the workshop.',
            ]);
        }

        $resolved = $this->resolveEdits($mailshot, $request);

        return Response::json([
            ...$email,
            'edits'        => $resolved['rows'],
            'layout_after' => $resolved['layout_after'],
            'saved'        => false,
            'next'  => 'Show the user each before and after, and for layout changes the layout_after rows (html blocks with the HTML as it will be saved) (new blocks get other ids once saved). Call mailshot-content-write-tool with the same shop, mailshot and changes and this draft_version only after they said yes in their own words. It is saved as a draft; nothing is sent.',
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
            'layout_changes' => $this->layoutChangesSchema($schema),
        ];
    }
}
