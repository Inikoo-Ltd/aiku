<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 01 Jan 2027, Kuala Lumpur, Malaysia
 * Copyright (c) 2027, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Comms\Mailshot\CancelMailshotSchedule;
use App\Actions\Comms\Mailshot\GetMailshotRecipientsQueryBuilder;
use App\Actions\Comms\Mailshot\MailshotHasUnsubscribeLink;
use App\Actions\Comms\Mailshot\PrepareNewsletterRecipients;
use App\Actions\Comms\Mailshot\SetMailshotAsScheduled;
use App\Actions\Comms\Mailshot\SyncMailshotSecondWaveSubject;
use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Enums\Comms\Mailshot\MailshotTypeEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\Comms\Mailshot;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Throwable;

/**
 * Gated by can_use_mcp_mailshot_schedule on top of the marketing edit permission of each shop. An email sent cannot be
 * recalled, so a write needs the plan_version of a plan the person saw, and is refused if anything in it moved since.
 */
#[Description('Schedules newsletters and marketing emails that are already published in the email workshop, in one or several shops at once, moves them to another time and cancels their schedule. Actions: show lists the ready and scheduled emails of the given shops and the second waves still to go; schedule sets the time of the given emails, or moves the ones already scheduled; cancel takes emails off the schedule, they stay ready. schedule and cancel first return the plan and change nothing: for each shop the subject, preview text, estimated recipients, the time in words with its time zone and in UTC, other emails due around then, and the emails left out with the reason. Show all of it to the user, and only after they said yes in their own words call again with the same arguments, the plan_version of that plan and their words as request_text. send_at is the local time of each shop unless time_zone is given: when shops are in different time zones, tell the user. The result says which emails were scheduled and which were not. It never sends straight away, never publishes, and never changes an email. Every change is logged in AI changes. Undoing one there only takes the emails it scheduled off the schedule, until they start sending; to put back a time that was moved or cancelled, schedule again. Only for users enrolled to schedule emails through their assistant, in the shops where they can edit marketing.')]
class MailshotScheduleTool extends AikuMailshotContentTool
{
    use WithMcpChangeLog;

    public const int MAX_EMAILS = 30;

    public const int MIN_LEAD_MINUTES = 10;

    public const int NEARBY_HOURS = 24;

    /**
     * @var array<string, Shop|Response>
     */
    private array $shops = [];

    public function handle(Request $request): Response
    {
        $request->validate([
            'action'            => ['required', 'in:show,schedule,cancel'],
            'shops'             => ['required_if:action,show', 'array', 'min:1', 'max:'.self::MAX_EMAILS],
            'shops.*'           => ['string', 'max:255'],
            'emails'            => ['required_if:action,schedule,cancel', 'array', 'min:1', 'max:'.self::MAX_EMAILS],
            'emails.*.shop'     => ['required', 'string', 'max:255'],
            'emails.*.mailshot' => ['required', 'string', 'max:255'],
            'send_at'           => ['required_if:action,schedule', 'string', 'date_format:Y-m-d H:i'],
            'time_zone'         => ['sometimes', 'nullable', 'string', 'timezone:all'],
            'plan_version'      => ['required_with:request_text', 'string', 'max:64'],
            'request_text'      => ['required_with:plan_version', 'string', 'min:1', 'max:4000'],
        ]);

        $denied = $this->denied($request);
        if ($denied) {
            return $denied;
        }

        if ($request->get('action') === 'show') {
            return $this->show($request);
        }

        $rows        = collect($request->get('emails'))->map(fn (array $given) => $this->row($request, $given));
        $mailshotIds = $rows->pluck('mailshot.id')->filter();
        if ($mailshotIds->duplicates()->isNotEmpty()) {
            return Response::error('The same email is given twice. Nothing was changed.');
        }

        $planVersion = md5(json_encode([
            $request->get('action'),
            $rows->map(fn (array $row) => [$row['given'], $row['problem'], $row['send_at']?->timestamp, $row['fingerprint']])->all(),
        ]));

        if (!$request->has('request_text')) {
            return Response::json([
                'plan'         => $rows->whereNull('problem')->map(fn (array $row) => $this->planned($row))->values()->all(),
                'left_out'     => $this->leftOut($rows),
                'plan_version' => $planVersion,
                'changed'      => 0,
                'note'         => 'Nothing was changed. Show the user every email of the plan with its recipients, time, time zone, version B, second wave and the other emails due around then, and the ones left out. Call again with the same arguments, this plan_version and request_text only after they said yes in their own words.',
            ]);
        }

        if ($request->get('plan_version') !== $planVersion) {
            return Response::error('Something in this plan changed since the user saw it: an email, its audience or its schedule. Nothing was changed: call again without plan_version and request_text, and show the user the new plan.');
        }

        return $this->write($request, $rows);
    }

    protected function denied(Request $request): ?Response
    {
        if ($request->user()?->can_use_mcp_mailshot_schedule) {
            return null;
        }

        return Response::error('Scheduling newsletters and marketing emails is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
    }

    private function show(Request $request): Response
    {
        return Response::json([
            'shops' => collect($request->get('shops'))->unique()->map(function (string $identifier) use ($request) {
                $shop = $this->shop($request, $identifier);
                if ($shop instanceof Response) {
                    return ['shop' => $identifier, 'error' => (string) $shop->content()];
                }

                return [
                    'shop'         => $shop->code,
                    'time_zone'    => $shop->timezoneName(),
                    'emails'       => Mailshot::where('shop_id', $shop->id)
                        ->whereIn('type', self::TYPES)
                        ->whereIn('state', [MailshotStateEnum::READY, MailshotStateEnum::SCHEDULED])
                        ->where('is_second_wave', false)
                        ->whereNull(['ab_test_variant_of_id', 'source_id', 'source_alt_id', 'source_alt2_id'])
                        ->latest('id')
                        ->limit(self::MAX_EMAILS)
                        ->get()
                        ->map(fn (Mailshot $mailshot) => [
                            ...$this->summary($mailshot),
                            'scheduled_for' => $mailshot->state === MailshotStateEnum::SCHEDULED ? $this->inWords($mailshot->scheduled_at, $shop->timezoneName()) : null,
                        ])->all(),
                    'second_waves' => $this->secondWaves($shop)
                        ->map(fn (array $wave) => [...$this->summary($wave['mailshot']), 'about' => $this->inWords($wave['at'], $shop->timezoneName())])
                        ->values()->all(),
                ];
            })->values()->all(),
            'note'  => 'The latest '.self::MAX_EMAILS.' ready or scheduled emails of each shop. Second waves have no time of their own: they go some hours after the first email was sent, to the people who did not open it.',
        ]);
    }

    /**
     * @param array{shop: string, mailshot: string} $given
     *
     * @return array{given: array, shop: ?Shop, mailshot: ?Mailshot, problem: ?string, send_at: ?Carbon, time_zone: ?string, fingerprint: ?array}
     */
    private function row(Request $request, array $given): array
    {
        $row  = ['given' => Arr::only($given, ['shop', 'mailshot']), 'shop' => null, 'mailshot' => null, 'problem' => null, 'send_at' => null, 'time_zone' => null, 'fingerprint' => null];
        $shop = $this->shop($request, $given['shop']);
        if ($shop instanceof Response) {
            return [...$row, 'problem' => (string) $shop->content()];
        }

        $mailshot = $this->findMailshot($request, $shop, $given['mailshot']);
        if ($mailshot instanceof Response) {
            return [...$row, 'shop' => $shop, 'problem' => "'{$given['mailshot']}' is not a newsletter or marketing email of this shop"];
        }

        $row = [...$row, 'shop' => $shop, 'mailshot' => $mailshot, 'time_zone' => $request->get('time_zone') ?: $shop->timezoneName(), 'fingerprint' => $this->fingerprint($mailshot)];
        if ($request->get('action') === 'cancel') {
            return [...$row, 'problem' => $mailshot->state === MailshotStateEnum::SCHEDULED && !$mailshot->start_sending_at ? null : 'it is not scheduled, it is '.$mailshot->state->value];
        }

        $sendAt = Carbon::createFromFormat('!Y-m-d H:i', $request->get('send_at'), $row['time_zone']);

        return [
            ...$row,
            'send_at' => $sendAt->copy()->utc(),
            'problem' => match (true) {
                $sendAt->format('Y-m-d H:i') !== $request->get('send_at') => 'the clocks change that night and this time does not exist in '.$row['time_zone'],
                $sendAt->isPast()                                          => $this->inWords($sendAt, $row['time_zone']).' has passed',
                $sendAt->lt(now()->addMinutes(self::MIN_LEAD_MINUTES))      => 'the time must be at least '.self::MIN_LEAD_MINUTES.' minutes from now; to send straight away a person does it in Aiku',
                default                                                    => $this->problem($mailshot, $sendAt),
            },
        ];
    }

    /**
     * Why this email cannot be scheduled, or null when it can.
     */
    private function problem(Mailshot $mailshot, Carbon $sendAt): ?string
    {
        return match (true) {
            $mailshot->is_second_wave                                                        => 'it is the second wave of another email and goes by itself some hours after it',
            $mailshot->isAbTestVariant()                                                     => 'it is version B of an A/B test and goes with version A: schedule version A',
            $mailshot->state === MailshotStateEnum::IN_PROCESS                               => 'it is not published yet: publish it in the workshop first',
            !in_array($mailshot->state, [MailshotStateEnum::READY, MailshotStateEnum::SCHEDULED], true) => 'it is '.$mailshot->state->value,
            $mailshot->start_sending_at || $mailshot->sent_at || $mailshot->stopped_at || $mailshot->cancelled_at => 'it was already started, stopped or cancelled, so the scheduler would skip it',
            $mailshot->source_id || $mailshot->source_alt_id || $mailshot->source_alt2_id    => 'it was imported from the old system, and the scheduler never sends those',
            $mailshot->state === MailshotStateEnum::SCHEDULED && $mailshot->scheduled_at?->eq($sendAt) => 'it is already scheduled for that time',
            default                                                                          => $this->contentProblem($mailshot)
                ?? $this->companionProblem($mailshot->abTestVariant, 'version B of its A/B test')
                ?? $this->companionProblem($this->ownSecondWave($mailshot), 'its second wave')
                ?? $this->sendableProblem($mailshot)
                ?? ($this->estimatedRecipients($mailshot) === 0 ? 'nobody would get it: no customer matches its recipients' : null),
        };
    }

    private function contentProblem(Mailshot $mailshot): ?string
    {
        $email = $mailshot->email;

        return match (true) {
            !$email?->liveSnapshot?->compiled_layout => 'it is not published yet: publish it in the workshop first',
            $email->unpublishedSnapshot && $email->unpublishedSnapshot->layout !== $email->liveSnapshot->layout => 'it has changes in the workshop that are not published: publish them first, or the older version would be sent',
            $mailshot->requiresUnsubscribeLink() && !MailshotHasUnsubscribeLink::run($mailshot) => 'it has no unsubscribe link: add it in the workshop and publish again',
            default => null,
        };
    }

    private function companionProblem(?Mailshot $companion, string $name): ?string
    {
        $problem = $companion ? $this->contentProblem($companion) : null;

        return $problem ? $name.': '.$problem : null;
    }

    private function ownSecondWave(Mailshot $mailshot): ?Mailshot
    {
        return $mailshot->is_second_wave_enabled ? $mailshot->secondWave : null;
    }

    private function secondWaveSubject(Mailshot $mailshot, Mailshot $secondWave): ?string
    {
        return SyncMailshotSecondWaveSubject::make()->isSubjectEditedByUser($secondWave) ? $secondWave->subject : SyncMailshotSecondWaveSubject::subjectFor($mailshot);
    }

    private function liveHtml(Mailshot $mailshot): string
    {
        return (string) $mailshot->email?->liveSnapshot?->compiled_layout;
    }

    private function sendableProblem(Mailshot $mailshot): ?string
    {
        try {
            $mailshot->assertSubjectIsNotDefault();
            $mailshot->assertAbTestVariantIsSendable();
        } catch (ValidationException $exception) {
            return implode(' ', Arr::flatten($exception->errors()));
        }

        return null;
    }

    private function estimatedRecipients(Mailshot $mailshot): int
    {
        $customers = GetMailshotRecipientsQueryBuilder::make()->handle($mailshot)?->count('customers.id') ?? 0;
        $suppliers = $mailshot->type === MailshotTypeEnum::NEWSLETTER && !$mailshot->abTestVariant && $mailshot->shop->sendsNewsletterToSuppliers()
            ? PrepareNewsletterRecipients::make()->supplierAudienceQuery($mailshot)->count()
            : 0;

        return $customers + $suppliers;
    }

    /**
     * Everything that decides what goes out, to whom and when.
     *
     * @return array<string, mixed>
     */
    private function fingerprint(Mailshot $mailshot): array
    {
        $variant    = $mailshot->abTestVariant;
        $secondWave = $this->ownSecondWave($mailshot);

        return [
            'state'        => $mailshot->state->value,
            'scheduled_at' => $mailshot->scheduled_at?->timestamp,
            'subject'      => $mailshot->subject,
            'preview_text' => $mailshot->preview_text,
            'html'         => md5($this->liveHtml($mailshot)),
            'recipients'   => md5(json_encode($mailshot->recipients_recipe)),
            'second_wave'  => $secondWave ? [$secondWave->send_delay_hours, $this->secondWaveSubject($mailshot, $secondWave), $secondWave->preview_text, md5($this->liveHtml($secondWave))] : null,
            'version_b'    => $variant ? [$variant->subject, $variant->preview_text, md5($this->liveHtml($variant))] : null,
        ];
    }

    private function write(Request $request, Collection $rows): Response
    {
        $action  = $request->get('action');
        $pending = $rows->whereNull('problem');
        $done    = [];
        $failed  = [];

        if ($pending->isNotEmpty()) {
            if (!Auth::user()) {
                Auth::setUser($request->user());
            }

            $this->recordChange(
                $request,
                McpChangeTypeEnum::MAILSHOT_SCHEDULE,
                ($action === 'cancel' ? 'Schedule cancelled' : 'Scheduled').' in '.$pending->pluck('shop.code')->unique()->implode(', ').': '.$pending->first()['mailshot']->subject,
                [
                    'mailshot_ids' => $pending->pluck('mailshot.id')->values()->all(),
                    'shop_ids'     => $pending->pluck('shop.id')->unique()->values()->all(),
                ],
                function () use ($pending, $action, &$done, &$failed) {
                    foreach ($pending as $row) {
                        try {
                            $mailshot = DB::transaction(fn () => $this->writeRow($row, $action));
                            $done[]   = [
                                'shop' => $row['shop']->code,
                                ...$this->summary($mailshot),
                                ...($action === 'schedule' ? $this->time($mailshot->scheduled_at, $row['time_zone']) : []),
                            ];
                        } catch (ValidationException $exception) {
                            $failed[] = [...$this->named($row), 'reason' => implode(' ', Arr::flatten($exception->errors()))];
                        } catch (Throwable $exception) {
                            report($exception);
                            $failed[] = [...$this->named($row), 'reason' => 'it could not be saved; look at it in Aiku before trying again'];
                        }
                    }
                }
            );
        }

        return Response::json([
            $action === 'cancel' ? 'cancelled' : 'scheduled' => $done,
            'not_changed'   => [...$failed, ...$this->leftOut($rows)],
            'changed'       => count($done),
            'change_log_id' => $this->mcpChange?->id,
            'note'          => 'Tell the user, shop by shop, what was done with its exact time, and every email not changed with its reason. To take them off the schedule again, use cancel, or ai-changes-tool with this change_log_id, before they start sending.',
        ]);
    }

    /**
     * @throws ValidationException
     */
    private function writeRow(array $row, string $action): Mailshot
    {
        $mailshot = Mailshot::whereKey($row['mailshot']->id)->lockForUpdate()->firstOrFail();
        if ($this->fingerprint($mailshot) !== $row['fingerprint']) {
            throw ValidationException::withMessages(['mailshot' => 'it changed just now; make a new plan']);
        }

        if ($action === 'cancel') {
            return CancelMailshotSchedule::make()->handle($mailshot);
        }

        SetMailshotAsScheduled::make()->action($mailshot, ['scheduled_at' => $row['send_at']]);
        $mailshot->refresh();
        if ($mailshot->scheduled_at?->timestamp !== $row['send_at']->timestamp) {
            throw ValidationException::withMessages(['scheduled_at' => 'the time was not saved as asked, so it was not scheduled']);
        }

        return $mailshot;
    }

    private function planned(array $row): array
    {
        /** @var Mailshot $mailshot */
        $mailshot = $row['mailshot'];
        $current  = $mailshot->state === MailshotStateEnum::SCHEDULED ? $this->inWords($mailshot->scheduled_at, $row['time_zone']) : null;
        $planned  = ['shop' => $row['shop']->code, ...$this->summary($mailshot), 'preview_text' => $mailshot->preview_text, 'currently_scheduled_for' => $current];

        if (!$row['send_at']) {
            return $planned;
        }

        $variant    = $mailshot->abTestVariant;
        $secondWave = $this->ownSecondWave($mailshot);

        return [
            ...$planned,
            ...$this->time($row['send_at'], $row['time_zone']),
            'estimated_recipients'  => $this->estimatedRecipients($mailshot),
            'ab_test_version_b'     => $variant ? ['subject' => $variant->subject, 'preview_text' => $variant->preview_text] : null,
            'its_second_wave'       => $secondWave ? [
                'subject'                     => $this->secondWaveSubject($mailshot, $secondWave),
                'preview_text'                => $secondWave->preview_text,
                'about'                       => $this->inWords($row['send_at']->copy()->addHours((int) $secondWave->send_delay_hours), $row['time_zone']),
                'same_texts_as_first_email'   => $this->liveHtml($secondWave) === $this->liveHtml($mailshot),
            ] : null,
            'other_emails_due_within_'.self::NEARBY_HOURS.'_hours' => $this->dueAround($row['shop'], $mailshot, $row['send_at'], $row['time_zone']),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function dueAround(Shop $shop, Mailshot $mailshot, Carbon $sendAt, string $timeZone): array
    {
        $from = $sendAt->copy()->subHours(self::NEARBY_HOURS);
        $to   = $sendAt->copy()->addHours(self::NEARBY_HOURS);

        $scheduled = Mailshot::where('shop_id', $shop->id)
            ->whereIn('type', self::TYPES)
            ->where('state', MailshotStateEnum::SCHEDULED)
            ->where('id', '!=', $mailshot->id)
            ->whereBetween('scheduled_at', [$from, $to])
            ->get()
            ->map(fn (Mailshot $other) => ['mailshot' => $other, 'at' => $other->scheduled_at, 'second_wave' => false]);

        $secondWaves = $this->secondWaves($shop)
            ->filter(fn (array $wave) => $wave['mailshot']->parent_mailshot_id !== $mailshot->id && $wave['at']->between($from, $to))
            ->map(fn (array $wave) => [...$wave, 'second_wave' => true]);

        return $scheduled->concat($secondWaves)
            ->sortBy(fn (array $other) => $other['at']->timestamp)
            ->map(fn (array $other) => [
                'type'        => $other['mailshot']->type->value,
                'subject'     => $other['mailshot']->subject,
                'second_wave' => $other['second_wave'],
                'due'         => $this->inWords($other['at'], $timeZone),
            ])->values()->all();
    }

    /**
     * Second waves still to go, with when: their own delay after the first email was sent, as RunMailshotSecondWave counts it.
     *
     * @return Collection<int, array{mailshot: Mailshot, at: Carbon}>
     */
    private function secondWaves(Shop $shop): Collection
    {
        return Mailshot::where('shop_id', $shop->id)
            ->whereIn('type', self::TYPES)
            ->where('state', MailshotStateEnum::READY)
            ->where('is_second_wave', true)
            ->where('send_delay_hours', '>', 0)
            ->whereNull(['start_sending_at', 'sent_at', 'stopped_at', 'cancelled_at', 'source_id', 'source_alt_id', 'source_alt2_id'])
            ->whereHas('parentMailshot', fn ($query) => $query->where('is_second_wave_enabled', true)
                ->whereIn('state', [MailshotStateEnum::SCHEDULED, MailshotStateEnum::SENDING, MailshotStateEnum::SENT]))
            ->with('parentMailshot')
            ->get()
            ->map(function (Mailshot $wave) {
                $parent = $wave->parentMailshot;
                $first  = $parent->sent_at ?? $parent->start_sending_at ?? $parent->scheduled_at;

                return $first ? ['mailshot' => $wave, 'at' => $first->copy()->addHours((int) $wave->send_delay_hours)] : null;
            })
            ->filter()
            ->values();
    }

    /**
     * @return array<int, array{shop: string, mailshot: string, subject: ?string, reason: string}>
     */
    private function leftOut(Collection $rows): array
    {
        return $rows->whereNotNull('problem')->map(fn (array $row) => [...$this->named($row), 'reason' => $row['problem']])->values()->all();
    }

    private function named(array $row): array
    {
        return ['shop' => $row['shop']?->code ?? $row['given']['shop'], 'mailshot' => $row['given']['mailshot'], 'subject' => $row['mailshot']?->subject];
    }

    private function summary(Mailshot $mailshot): array
    {
        return [
            'mailshot_id' => $mailshot->id,
            'slug'        => $mailshot->slug,
            'type'        => $mailshot->type->value,
            'state'       => $mailshot->state->value,
            'subject'     => $mailshot->subject,
        ];
    }

    private function time(Carbon $at, string $timeZone): array
    {
        return ['send_at' => $this->inWords($at, $timeZone), 'send_at_utc' => $at->copy()->utc()->format('Y-m-d H:i').' UTC'];
    }

    private function inWords(?Carbon $at, string $timeZone): ?string
    {
        return $at ? $at->copy()->setTimezone($timeZone)->format('l j F Y, H:i').' ('.$timeZone.')' : null;
    }

    private function shop(Request $request, string $identifier): Shop|Response
    {
        if (!isset($this->shops[$identifier])) {
            $shop                     = $this->editableShop($request, $identifier);
            $this->shops[$identifier] = $shop instanceof Shop ? Shop::with(['timezone', 'organisation.timezone'])->find($shop->id) : $shop;
        }

        return $this->shops[$identifier];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action'       => $schema->string()->enum(['show', 'schedule', 'cancel'])->description('show, schedule (also moves a scheduled email to another time) or cancel')->required(),
            'shops'        => $schema->array()->items($schema->string())->description('show: shop codes or slugs, up to '.self::MAX_EMAILS),
            'emails'       => $schema->array()->items($schema->object([
                'shop'     => $schema->string()->description('Shop code or slug')->required(),
                'mailshot' => $schema->string()->description('Mailshot id or slug, as show lists it')->required(),
            ]))->description('schedule and cancel: the emails, up to '.self::MAX_EMAILS.', usually one per shop'),
            'send_at'      => $schema->string()->description('schedule: date and time as YYYY-MM-DD HH:MM, 24 hours, in the local time of each shop unless time_zone is given; at least '.self::MIN_LEAD_MINUTES.' minutes from now'),
            'time_zone'    => $schema->string()->description('schedule: one time zone for every shop, e.g. Europe/London, only when the user asked for the same moment everywhere or named a time zone'),
            'plan_version' => $schema->string()->description('plan_version of the plan the user said yes to'),
            'request_text' => $schema->string()->description('The user\'s request and confirmation, verbatim, kept in the change log; only after they saw the plan and said yes'),
        ];
    }
}
