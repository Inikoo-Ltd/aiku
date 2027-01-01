<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 19 Nov 2024 11:11:46 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Models\Comms;

use App\Actions\Utils\Abbreviate;
use App\Enums\Comms\Mailshot\MailshotAbTestWinningMetricEnum;
use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Enums\Comms\Mailshot\MailshotTypeEnum;
use App\Models\Catalogue\Shop;
use Illuminate\Validation\ValidationException;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InShop;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use App\Models\Traits\HasSearch;
use App\Models\Web\Webpage;
use Throwable;

/**
 * App\Models\Comms\Mailshot
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int|null $shop_id
 * @property string $slug
 * @property string $subject
 * @property int|null $outbox_id
 * @property int|null $email_id
 * @property MailshotStateEnum $state
 * @property MailshotTypeEnum $type
 * @property \Illuminate\Support\Carbon $date
 * @property \Illuminate\Support\Carbon|null $ready_at
 * @property \Illuminate\Support\Carbon|null $scheduled_at
 * @property \Illuminate\Support\Carbon|null $recipients_stored_at
 * @property \Illuminate\Support\Carbon|null $start_sending_at
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 * @property \Illuminate\Support\Carbon|null $stopped_at
 * @property array<array-key, mixed> $recipients_recipe
 * @property int|null $publisher_id
 * @property array<array-key, mixed> $data
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $fetched_at
 * @property string|null $last_fetched_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $delete_comment
 * @property string|null $source_id
 * @property string|null $source_alt_id
 * @property string|null $source_alt2_id
 * @property bool $is_second_wave_enabled
 * @property bool $is_second_wave
 * @property int|null $parent_mailshot_id
 * @property int $send_delay_hours
 * @property \Illuminate\Support\Carbon|null $recipients_prepared_at
 * @property int|null $recipients_count
 * @property string|null $name
 * @property string|null $preview_text
 * @property int|null $ab_test_variant_of_id
 * @property int $ab_test_size_percentage
 * @property int|null $ab_test_winner_mailshot_id
 * @property \Illuminate\Support\Carbon|null $ab_test_winner_sent_at
 * @property int $ab_test_variant_delay_seconds
 * @property int $ab_test_tracking_hours
 * @property MailshotAbTestWinningMetricEnum $ab_test_winning_metric
 * @property bool $ab_test_auto_send_winner
 * @property string|null $sender_name
 * @property-read Mailshot|null $abTestVariant
 * @property-read Mailshot|null $abTestOriginal
 * @property-read Mailshot|null $abTestWinner
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Collection<int, \App\Models\Comms\EmailDeliveryChannel> $channels
 * @property-read Collection<int, \App\Models\Comms\DispatchedEmail> $dispatchedEmails
 * @property-read \App\Models\Comms\Email|null $email
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read \App\Models\SysAdmin\Organisation $organisation
 * @property-read \App\Models\Comms\Outbox|null $outbox
 * @property-read Model|\Eloquent $parent
 * @property-read Mailshot|null $parentMailshot
 * @property-read Collection<int, \App\Models\Comms\MailshotRecipient> $recipients
 * @property-read Mailshot|null $secondWave
 * @property-read Shop|null $shop
 * @property-read \App\Models\Comms\MailshotStats|null $stats
 * @property-read Collection<int, Webpage> $webpages
 * @method static \Database\Factories\Comms\MailshotFactory factory($count = null, $state = [])
 * @method static Builder<static>|Mailshot newModelQuery()
 * @method static Builder<static>|Mailshot newQuery()
 * @method static Builder<static>|Mailshot onlyTrashed()
 * @method static Builder<static>|Mailshot query()
 * @method static Builder<static>|Mailshot withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Mailshot withoutTrashed()
 * @mixin Eloquent
 */
class Mailshot extends Model implements Auditable
{
    use HasSearch;
    use SoftDeletes;
    use HasFactory;
    use InShop;
    use HasHistory;
    use HasSlug;

    protected $casts = [
        'recipients_recipe'      => 'array',
        'data'                   => 'array',
        'type'                   => MailshotTypeEnum::class,
        'state'                  => MailshotStateEnum::class,
        'date'                   => 'datetime',
        'ready_at'               => 'datetime',
        'scheduled_at'           => 'datetime',
        'recipients_prepared_at' => 'datetime',
        'recipients_stored_at'   => 'datetime',
        'start_sending_at'       => 'datetime',
        'sent_at'                => 'datetime',
        'cancelled_at'           => 'datetime',
        'stopped_at'             => 'datetime',
        'ab_test_winner_sent_at' => 'datetime',
        'ab_test_winning_metric' => MailshotAbTestWinningMetricEnum::class,
        'ab_test_auto_send_winner' => 'boolean',
    ];

    protected $attributes = [
        'data'              => '{}',
        'recipients_recipe' => '{}',
    ];


    protected $guarded = [];

    public function generateTags(): array
    {
        return [
            'marketing'
        ];
    }

    protected array $auditInclude = [
        'subject',
        'schedule_at',
        'is_second_wave_enabled',
        'ab_test_size_percentage',
        'ab_test_winner_mailshot_id',
        'ab_test_variant_delay_seconds',
        'ab_test_tracking_hours',
        'ab_test_winning_metric',
        'ab_test_auto_send_winner',
        'sender_name',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function () {
                return Abbreviate::run(string: $this->type->value, maximumLength: 4).
                    ' '.$this->shop->code.
                    ' '.$this->date->format('Y-m-d');
            })
            ->doNotGenerateSlugsOnUpdate()
            ->saveSlugsTo('slug')
            ->slugsShouldBeNoLongerThan(128);
    }

    public function parent(): MorphTo
    {
        return $this->morphTo();
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(MailshotRecipient::class);
    }

    public function outbox(): BelongsTo
    {
        return $this->belongsTo(Outbox::class);
    }

    public function stats(): HasOne
    {
        return $this->hasOne(MailshotStats::class);
    }

    public function dispatchedEmails(): BelongsToMany
    {
        return $this->belongsToMany(DispatchedEmail::class, 'mailshot_has_dispatched_emails');
    }

    public function email(): MorphOne
    {
        return $this->morphOne(Email::class, 'parent')->oldestOfMany();
    }

    public function requiresUnsubscribeLink(): bool
    {
        return $this->type->requiresUnsubscribeLink();
    }

    public function hasDefaultSubject(): bool
    {
        $labels = $this->type === MailshotTypeEnum::NEWSLETTER
            ? ['Newsletter', __('Newsletter')]
            : ['Mailshot', __('Mailshot')];

        foreach ($labels as $label) {
            if (trim($this->subject) === $label.' '.$this->created_at->format('j M Y')) {
                return true;
            }
        }

        return false;
    }

    public function assertSubjectIsNotDefault(): void
    {
        if ($this->hasDefaultSubject()) {
            throw ValidationException::withMessages([
                'subject' => __('The subject is still the default one. Write a real subject before sending.'),
            ]);
        }
    }

    public function sender(): string
    {
        if (app()->environment('production')) {
            /** @var Shop $parent */
            $parent = $this->shop;
            //todo we need to set up sender and very SES etc
            //   $sender = $parent->senderEmail->email_address;
            $sender = $parent?->email;
        } else {
            $sender = config('app.email_address_in_non_production_env');
        }

        return $sender;
    }

    public function senderName(): string
    {
        return $this->sender_name ?: ($this->shop?->name ?? '');
    }

    public function channels(): MorphMany
    {
        return $this->morphMany(EmailDeliveryChannel::class, 'model');
    }

    public function secondWave(): HasOne
    {
        return $this->hasOne(Mailshot::class, 'parent_mailshot_id');
    }

    public function parentMailshot(): BelongsTo
    {
        return $this->belongsTo(Mailshot::class, 'parent_mailshot_id');
    }

    public function abTestVariant(): HasOne
    {
        return $this->hasOne(Mailshot::class, 'ab_test_variant_of_id');
    }

    public function abTestOriginal(): BelongsTo
    {
        return $this->belongsTo(Mailshot::class, 'ab_test_variant_of_id');
    }

    public function abTestWinner(): BelongsTo
    {
        return $this->belongsTo(Mailshot::class, 'ab_test_winner_mailshot_id');
    }

    public function isAbTestVariant(): bool
    {
        return $this->ab_test_variant_of_id !== null;
    }

    public function assertAbTestVariantIsSendable(): void
    {
        $variant = $this->abTestVariant;
        if (!$variant) {
            return;
        }

        if ($variant->state !== MailshotStateEnum::READY) {
            throw ValidationException::withMessages([
                'ab_test' => __('Version B is not published yet. Publish it in the workshop before sending.'),
            ]);
        }

        $variant->assertSubjectIsNotDefault();
    }

    /**
     * The row is locked and read again, so an email cancelled or moved to another time a moment before is not sent.
     * When the queue does not take it, it goes back on the schedule and the next run tries again.
     */
    public function startSendingIfStillDue(callable $dispatch): bool
    {
        $started = DB::transaction(function () {
            $mailshot = self::whereKey($this->id)->lockForUpdate()->first();

            if (!$mailshot || $mailshot->state !== MailshotStateEnum::SCHEDULED || $mailshot->start_sending_at || !$mailshot->scheduled_at || $mailshot->scheduled_at->isFuture()) {
                return false;
            }

            return $mailshot->update([
                'state'            => MailshotStateEnum::SENDING,
                'start_sending_at' => now(),
            ]);
        });

        if (!$started) {
            return false;
        }

        try {
            $dispatch();
        } catch (Throwable $exception) {
            self::findOrFail($this->id)->update([
                'state'            => MailshotStateEnum::SCHEDULED,
                'start_sending_at' => null,
            ]);

            throw $exception;
        }

        return true;
    }

    public function hasEmailDesign(): bool
    {
        $email = $this->email;
        if ($email?->liveSnapshot?->compiled_layout) {
            return true;
        }

        $draft = $email?->unpublishedSnapshot;

        return $draft && !$draft->updated_at->eq($draft->created_at);
    }

    public function abTestVariantSendsAt(): ?Carbon
    {
        return $this->start_sending_at?->copy()->addSeconds($this->ab_test_variant_delay_seconds);
    }

    public function abTestTrackingEndsAt(): ?Carbon
    {
        $variant = $this->abTestVariant;
        if (!$variant || !$this->sent_at || !$variant->sent_at || $this->ab_test_winner_sent_at) {
            return null;
        }

        return $this->sent_at->max($variant->sent_at)->copy()->addHours($this->ab_test_tracking_hours);
    }

    public function toSearchableArray(): array
    {
        return [
            'id'         => (string)$this->id,
            'group_id'   => $this->group_id,
            'shop_id'    => $this->shop_id,
            'subject'    => (string)$this->subject,
            'type'       => $this->type->value,
            'state'      => $this->state->value,
            'created_at' => $this->created_at?->timestamp ?? 0,
        ];
    }


    public function webpages(): MorphMany
    {
        return $this->morphMany(Webpage::class, 'model');
    }
}
