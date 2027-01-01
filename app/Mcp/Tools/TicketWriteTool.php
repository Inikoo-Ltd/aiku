<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Sep 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\DevOps\GitHub\IsCommitOnGitHubMain;
use App\Actions\Helpers\Ticket\GetTicketBadgeData;
use App\Actions\Helpers\Ticket\StoreTicket;
use App\Actions\Helpers\Ticket\StoreTicketComment;
use App\Actions\Helpers\Ticket\StoreTicketUpload;
use App\Actions\Helpers\Ticket\UpdateTicket;
use App\Actions\Helpers\Ticket\UpdateTicketComment;
use App\Http\Resources\Helpers\TicketResource;
use App\Enums\Helpers\Ticket\TicketCommentTypeEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Enums\Helpers\Ticket\TicketKindEnum;
use App\Enums\Helpers\Ticket\TicketQaStatusEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Helpers\Ticket\TicketModuleEnum;
use App\Enums\Helpers\Ticket\TicketTypeEnum;
use App\Models\CRM\ShoppingAssistant\ShoppingAssistantConversation;
use App\Models\Helpers\Ticket;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Change a ticket or create a help ticket. With a reference: add a comment (posted as you, optionally with files: uploads from ticket-upload-link-tool, or small attachments as base64; internal=true keeps it visible to the help desk only, for technical notes: ids repaired, commands run, root cause), correct a comment you already posted by passing its comment_id with the rewritten comment instead of posting a follow-up, rewrite subject or description, change status (open, in_progress, waiting with optional waiting_hours, resolved, cancelled), priority, assignee (username; any engineer can take a ticket over by passing their own), kind, module or tags, or ask QA to check it (ask_qa with QA usernames, comma separated, or anyone, comment as the note). Without a reference: creates a new HELP ticket (or an INI engineer ticket with type=engineer, or a PRE premonition ticket with type=premonition for something found broken in aiku while serving customers, or a MER ticket with type=merlin and conversation = the ULID of a Merlin (AI shopping assistant) conversation, for a problem of that customer from that conversation that only engineers can fix: it is tied to the customer, shop and conversation) with subject, and optional description, kind, module, priority. Every change is recorded as the authenticated user, or as the user named in acting_as when a help desk supervisor passes it. Anyone can raise a HELP ticket, comment on tickets they raised and cancel them while they are open (status=cancelled with the reason as comment; a cancelled ticket is final); every other change is for engineers, lead engineers and QA.')]
class TicketWriteTool extends Tool
{
    public function shouldRegister(Request $request): bool
    {
        return $request->user() !== null;
    }

    public function handle(Request $request): Response
    {
        $request->validate([
            'reference'   => ['sometimes', 'string'],
            'subject'     => ['required_without:reference', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'comment'     => ['sometimes', 'string'],
            'comment_id'  => ['sometimes', 'integer'],
            'internal'    => ['sometimes', 'boolean'],
            'to_customer' => ['sometimes', 'boolean'],
            'post_mortem' => ['sometimes', 'boolean'],
            'status'      => ['sometimes', 'in:open,in_progress,waiting,resolved,pending_deploy,cancelled'],
            'priority'    => ['sometimes', 'in:low,normal,high,urgent'],
            'assignee'    => ['sometimes', 'nullable', 'string'],
            'kind'        => ['sometimes', 'nullable', Rule::enum(TicketKindEnum::class)],
            'type'        => ['sometimes', 'nullable', 'in:help,engineer,premonition,merlin'],
            'conversation' => ['required_if:type,merlin', 'nullable', 'string', 'max:26'],
            'module'      => ['sometimes', 'nullable', 'string'],
            'tags'        => ['sometimes', 'array'],
            'tags.*'      => ['string', 'max:64'],
            'acting_as'   => ['sometimes', 'nullable', 'string'],
            'ask_qa'      => ['sometimes', 'string'],
            'waiting_hours' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:720'],
            'commit'        => ['sometimes', 'string', 'regex:/^[0-9a-f]{7,40}$/i'],
            'attachments'   => ['sometimes', 'array', 'max:5'],
            'attachments.*.name'   => ['required', 'string', 'max:255'],
            'attachments.*.base64' => ['required', 'string', 'max:14000000'],
            'uploads'       => ['sometimes', 'array', 'max:5'],
            'uploads.*'     => ['string'],
        ]);

        $user       = $request->user();
        $uploaderId = $user->id;

        $helpDeskFields   = ['acting_as', 'subject', 'description', 'priority', 'kind', 'module', 'assignee', 'tags', 'internal', 'to_customer', 'post_mortem', 'ask_qa', 'commit', 'type'];
        $isOnlyCancelling = $request->get('status') === TicketStatusEnum::CANCELLED->value && !$request->hasAny([...$helpDeskFields, 'comment_id']);

        $isStaffReporter = !Ticket::canUseAssistant($user);
        if ($isStaffReporter && $request->hasAny([...$helpDeskFields, 'status']) && $request->filled('reference') && !$isOnlyCancelling) {
            return Response::error('On a ticket you raised you can add comments and attachments, or cancel it while it is open (status cancelled, with the reason as comment). Other changes are for engineers and QA.');
        }
        if ($isStaffReporter && $request->filled('acting_as')) {
            return Response::error('Only a help desk supervisor can act as another user.');
        }

        if ($request->filled('acting_as')) {
            if (!Ticket::canBeAssignedBy($user)) {
                return Response::error('Only a help desk supervisor can act as another user.');
            }
            $actingUser = $user->group->users()->where('username', $request->string('acting_as')->toString())->first();
            if (!$actingUser) {
                return Response::error('No user with username '.$request->string('acting_as').'.');
            }
            auth()->setUser($actingUser);
            $user = $actingUser;
        }

        if (!$request->filled('reference')) {
            if (in_array($request->get('type'), [TicketTypeEnum::ENGINEER->value, TicketTypeEnum::PREMONITION->value, TicketTypeEnum::MERLIN->value], true) && !Ticket::canChooseType($user)) {
                return Response::error('Only the help desk and QA can raise engineer (INI), premonition (PRE) or Merlin (MER) tickets.');
            }

            $merlin = [];
            if ($request->get('type') === TicketTypeEnum::MERLIN->value) {
                $conversation = ShoppingAssistantConversation::with('customer.shop')->where('ulid', $request->string('conversation')->toString())->first();
                if (!$conversation?->customer || $conversation->customer->group_id !== $user->group_id) {
                    return Response::error('No Merlin conversation with that ULID. Nothing was created.');
                }
                $merlin = [
                    'organisation_id' => $conversation->customer->organisation_id,
                    'shop_id'         => $conversation->customer->shop_id,
                    'customer_id'     => $conversation->customer_id,
                    'source_type'     => 'ShoppingAssistantConversation',
                    'source_id'       => $conversation->id,
                    'module'          => $request->get('module') ?? ($conversation->customer->shop->type === ShopTypeEnum::DROPSHIPPING ? TicketModuleEnum::DROPSHIPPING->value : null),
                    'tags'            => array_values(array_unique([...(array) $request->get('tags', []), 'merlin'])),
                ];
            }

            $ticket = StoreTicket::make()->action($user->group, array_filter($merlin) + array_filter([
                'subject'       => $request->string('subject')->toString(),
                'description'   => $request->get('description'),
                'type'          => $request->get('type'),
                'kind'          => $request->get('kind', 'bug'),
                'module'        => $request->get('module'),
                'priority'      => $request->get('priority'),
                'tags'          => $request->get('tags'),
                'reporter_type' => 'User',
                'reporter_id'   => $user->id,
            ]));

            return Response::json(['created' => $ticket->reference, 'ticket' => TicketResource::make($ticket)->resolve()]);
        }

        $ticket = Ticket::where('group_id', $user->group_id)->visibleTo($user)->where('reference', strtoupper($request->string('reference')))->first();
        if (!$ticket) {
            return Response::error('Ticket not found or not visible to you.');
        }
        if ($isStaffReporter && !$ticket->isReportedBy($user)) {
            return Response::error('You can only comment on or cancel tickets you raised.');
        }
        if ($isStaffReporter && $ticket->isClosedToRepliesFrom($user)) {
            return Response::error($ticket->closedToRepliesMessage($user));
        }
        if (!Ticket::canBeManagedBy($user) && !$ticket->isReportedBy($user) && $request->hasAny(['subject', 'description'])) {
            return Response::error('Only the help desk or the reporter can change the subject or description. You can comment on it.');
        }
        $isCancellingAsReporter = $isOnlyCancelling && $ticket->canBeCancelledByReporter($user) && !$ticket->canBeUpdatedBy($user);
        if ($isCancellingAsReporter && $ticket->closes_source) {
            return Response::error('Cancelling this ticket sends the reason to the customer and ends their conversation. Cancel it on the ticket page, which shows that before you write it. Nothing was changed.');
        }
        if ($isCancellingAsReporter && $request->hasAny(['uploads', 'attachments']) && !$request->filled('comment')) {
            return Response::error('Pass the reason as comment when cancelling a ticket with files. Nothing was changed.');
        }
        $isTakingOver = $request->filled('assignee') && $request->get('assignee') === $user->username && $ticket->canBeTakenOverBy($user);
        if (($request->hasAny(['status', 'priority', 'kind', 'module']) || ($request->has('assignee') && !$isTakingOver)) && !$isCancellingAsReporter && !$ticket->canBeUpdatedBy($user)) {
            return Response::error('Only the engineer assigned to the ticket or a lead engineer can change its status, priority, kind, module or assignee. Any engineer can take a ticket over by passing their own username as assignee. You can comment on it.');
        }
        if ($request->has('tags') && !$ticket->canContributeBy($user)) {
            return Response::error('Only the people working on the ticket can change its tags. You can comment on it.');
        }
        if ($request->boolean('post_mortem') && !$ticket->canContributeBy($user)) {
            return Response::error('Only the assignee, collaborators and lead engineers can write incident post-mortems.');
        }
        if ($request->boolean('to_customer') && ($request->boolean('internal') || $request->get('status') === TicketStatusEnum::PENDING_DEPLOY->value || $ticket->source_type !== 'ShoppingAssistantConversation')) {
            return Response::error('to_customer is only for a public comment on a MER ticket, posted now: not with internal, and not held for a deployment.');
        }
        if ($request->boolean('internal') && !$ticket->canContributeBy($user)) {
            return Response::error('Only the assignee, collaborators and lead engineers can write internal notes.');
        }
        if ($request->filled('ask_qa') && !$ticket->canRequestQaBy($user)) {
            return Response::error('Only the assignee, collaborators and help desk supervisors can ask QA to check a ticket.');
        }
        if (!Ticket::canBeAssignedBy($user) && $request->has('assignee') && !$isTakingOver && !($ticket->assignee_id === $user->id && $request->filled('assignee'))) {
            return Response::error('Only a help desk supervisor hands out tickets to others. You can take a ticket yourself, or pass a ticket assigned to you on to a colleague.');
        }

        $changes = array_filter([
            'subject'     => $request->get('subject'),
            'description' => $request->get('description'),
            'status'   => $request->get('status'),
            'priority' => $request->get('priority'),
            'kind'     => $request->get('kind'),
            'module'   => $request->get('module'),
            'tags'     => $request->get('tags'),
            'waiting_hours' => $request->get('waiting_hours'),
        ], fn ($value) => $value !== null);

        if ($request->has('assignee')) {
            $username = $request->get('assignee');
            $assignee = $username ? $user->group->users()->where('username', $username)->first() : null;
            if ($username && !$assignee) {
                return Response::error("No user with username $username.");
            }
            $changes['assignee_id'] = $assignee?->id;
        }

        $isAskingQa = $request->filled('ask_qa');
        if ($isAskingQa) {
            $qaUsernames = $request->string('ask_qa')->toString() === 'anyone' ? [] : array_filter(array_map('trim', explode(',', $request->string('ask_qa')->toString())));
            $qaUsers     = GetTicketBadgeData::qaUsers($user->group_id)->whereIn('username', $qaUsernames);
            if ($unknown = array_diff($qaUsernames, $qaUsers->pluck('username')->all())) {
                return Response::error(implode(', ', $unknown).' not in QA. Pass QA usernames or anyone.');
            }
            $changes['qa_status']   = TicketQaStatusEnum::REQUESTED->value;
            $changes['qa_user_ids'] = $qaUsers->pluck('id')->values()->all();
            $changes['qa_note']    = $request->get('comment');
        }

        if ($request->hasAny(['uploads', 'attachments']) && ($request->filled('comment_id') || $request->filled('ask_qa'))) {
            return Response::error('Files cannot go with comment_id or ask_qa. Post them in a separate comment.');
        }

        $attachments = $this->decodeAttachments($request->get('attachments', []));
        if ($attachments === null) {
            return Response::error('An attachment is not valid base64.');
        }
        $uploadIds = $request->get('uploads', []);
        foreach ($uploadIds as $uploadId) {
            $upload = StoreTicketUpload::find($uploaderId, $uploadId);
            if (!$upload) {
                return Response::error("No file uploaded for $uploadId. Upload it to the link from ticket-upload-link-tool first, as the same user.");
            }
            $attachments[] = $upload;
        }
        if (count($attachments) > 5) {
            return Response::error('At most 5 files per comment.');
        }

        $isClosingAfterDeployment = $request->get('status') === 'pending_deploy';
        if ($isClosingAfterDeployment) {
            if (!$request->filled('commit')) {
                return Response::error('Pass commit: the hash of the fix as it is on origin/main (git log origin/main), so only a deployment that contains it closes the ticket.');
            }
            if (IsCommitOnGitHubMain::run($request->string('commit')->toString()) === false) {
                return Response::error('Commit '.$request->string('commit').' is not on origin/main. Push it first; if a rebase or pull rewrote it, pass the new hash from git log origin/main.');
            }
        }
        $replacedHeldComment      = false;
        if ($isClosingAfterDeployment && ($request->filled('comment') || $attachments)) {
            $replacedHeldComment = $ticket->deployComment()->exists();
            $changes['question'] = $request->string('comment')->toString();
            $changes['images']   = $attachments;
        }
        if ($isClosingAfterDeployment && $request->filled('commit')) {
            $changes['deploy_commit'] = $request->string('commit')->toString();
        }

        if ($isCancellingAsReporter && $request->filled('comment')) {
            $changes['status_comment'] = $request->string('comment')->toString();
            $changes['images']         = $attachments;
        }

        if ($changes) {
            $ticket = UpdateTicket::make()->action($ticket, $changes);
        }

        if ($request->filled('comment_id')) {
            if (!$request->filled('comment')) {
                return Response::error('Pass the rewritten text in comment when editing comment_id.');
            }
            $ticketComment = $ticket->comments()->find($request->integer('comment_id'));
            if (!$ticketComment) {
                return Response::error('No comment '.$request->integer('comment_id').' on '.$ticket->reference.'.');
            }
            if (!$ticketComment->isAuthoredBy($user)) {
                return Response::error('You can only edit a comment you wrote yourself.');
            }
            UpdateTicketComment::make()->action($ticketComment, ['body' => $request->string('comment')->toString()]);

            return Response::json(['updated' => $ticket->reference, 'changes' => array_keys($changes), 'edited' => $ticketComment->id, 'ticket' => TicketResource::make($ticket->fresh())->resolve()]);
        }

        if (($request->filled('comment') || $attachments) && !$isClosingAfterDeployment && !$isAskingQa && !$isCancellingAsReporter) {
            if (!$ticket->assignee_id && !$isStaffReporter) {
                return Response::error("$ticket->reference has no assignee. Assign it before commenting.");
            }
            StoreTicketComment::make()->action($ticket, $user, [
                'body'        => $request->string('comment')->toString(),
                'is_internal' => $request->boolean('internal'),
                'to_customer' => $request->boolean('to_customer'),
                'type'        => $request->boolean('post_mortem') ? TicketCommentTypeEnum::POST_MORTEM->value : TicketCommentTypeEnum::COMMENT->value,
                'images'      => $attachments,
            ]);
        }

        foreach ($uploadIds as $uploadId) {
            StoreTicketUpload::forget($uploaderId, $uploadId);
        }

        $result = ['updated' => $ticket->reference, 'changes' => array_keys($changes), 'commented' => $request->filled('comment'), 'attached' => count($attachments)];
        if ($isClosingAfterDeployment && isset($changes['question'])) {
            $result['held_until_deploy'] = $replacedHeldComment ? 'The comment held for the deployment was replaced by this one: pass everything in one comment.' : 'Comment held until the deployment; tickets-tool shows it as held_comment.';
        }

        return Response::json([...$result, 'ticket' => TicketResource::make($ticket->fresh())->resolve()]);
    }

    /**
     * @param  array<int, array{name: string, base64: string}>  $attachments
     * @return array<int, UploadedFile>|null
     */
    private function decodeAttachments(array $attachments): ?array
    {
        $files = [];
        foreach ($attachments as $attachment) {
            $content = base64_decode($attachment['base64'], true);
            if ($content === false) {
                return null;
            }
            $path = tempnam(sys_get_temp_dir(), 'ticket-attachment-');
            file_put_contents($path, $content);
            $files[] = new UploadedFile($path, $attachment['name'], mime_content_type($path) ?: null, null, true);
        }

        return $files;
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'reference'   => $schema->string()->description('Ticket to change, e.g. HELP-3074. Omit to create a new HELP ticket'),
            'subject'     => $schema->string()->description('Subject: for a new ticket, or to rewrite it on an existing one'),
            'description' => $schema->string()->description('Description: for a new ticket, or to rewrite it on an existing one'),
            'comment'     => $schema->string()->description('Comment to add to the ticket, posted as you. With comment_id, the text that replaces that comment'),
            'comment_id'  => $schema->integer()->description('Id of one of your own comments on this ticket: its text is replaced by comment, rather than a new comment being added. Use it to correct something you already posted instead of following it with a correction'),
            'internal'    => $schema->boolean()->description('true = internal comment, visible to the help desk only. Use it for technical notes (ids repaired, commands run, root cause) so the public thread stays readable for the reporter'),
            'to_customer' => $schema->boolean()->description('MER tickets only: true = this comment is a reply to the customer. It is translated into their language, added to their Merlin conversation and emailed to them (or customer services is asked to pass it on). Write it to the customer, in plain words, nothing technical'),
            'post_mortem' => $schema->boolean()->description('true = the comment is an incident post-mortem (what broke, who was affected, root cause, fix, how it is prevented), shown highlighted in red on the ticket. Combine with internal for a help-desk-only post-mortem'),
            'status'      => $schema->string()->description('open, in_progress, waiting, resolved, pending_deploy or cancelled. pending_deploy = close after the deployment that contains the fix (fix already pushed to origin/main; commit is required): the comment and its files are held and posted when the deployment closes the ticket; a second pending_deploy comment replaces the held one'),
            'priority'    => $schema->string()->description('low, normal, high or urgent'),
            'assignee'    => $schema->string()->description('Username to assign, empty string to unassign'),
            'type'        => $schema->string()->description('New tickets only: help (HELP-n, default), engineer (INI-n, engineering work such as upgrades, refactors and tech debt), premonition (PRE-n, aiku found to be wrong while serving customers: records that contradict what happened, stuck statuses, wrong data) or merlin (MER-n, a customer\'s problem from a Merlin conversation that only engineers can fix; pass conversation)'),
            'conversation' => $schema->string()->description('For type merlin: the ULID of the Merlin conversation (the last part of its /ai/shopping-assistant/conversations/ link)'),
            'kind'        => $schema->string()->description('escalation, bug, feature, task (engineer to engineer) or qa (engineer to QA)'),
            'module'      => $schema->string()->description('Aiku module slug, e.g. dispatching'),
            'tags'        => $schema->array()->description('Full tag list to set, e.g. ["not a bug"]')->items($schema->string()),
            'ask_qa'      => $schema->string()->description('Ask QA to check the ticket: one or more QA usernames, comma separated, or anyone for the whole QA team. Only once the ticket is in progress. comment becomes the note telling them what to check; it is posted and they are notified'),
            'acting_as'   => $schema->string()->description('Username to act as: the comment, assignment or status change is recorded as that user. Help desk supervisors only'),
            'commit'        => $schema->string()->description('Required with status pending_deploy: hash of the commit that fixes the ticket, as it is on origin/main (git log origin/main; a pull --rebase rewrites unpushed hashes). It is checked against GitHub, and only a deployment that includes it closes the ticket'),
            'waiting_hours' => $schema->integer()->description('With status waiting: hours before the ticket resurfaces (1-720). Defaults to the ticket kind\'s waiting period'),
            'uploads'       => $schema->array()->description('Up to 5 upload_ids from ticket-upload-link-tool, after uploading each file with curl. Preferred over attachments for screenshots and any file over a few KB')->items($schema->string()),
            'attachments'   => $schema->array()->description('Up to 5 files to attach to the comment (images, PDF, Word, Excel, CSV, video, archives; 10 MB each), each as {name, base64}')->items(
                $schema->object(['name' => $schema->string()->description('File name with extension, e.g. proof.png'), 'base64' => $schema->string()->description('Base64-encoded file content')])
            ),
        ];
    }
}
