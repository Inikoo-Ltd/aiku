<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A Verba or Slack message and the ticket or task it was raised as or added to (INI-464). Ids only, never the words.
 *
 * @property int $id
 * @property int|null $staff_message_id
 * @property int|null $slack_message_id
 * @property string $model_type
 * @property int $model_id
 * @property string $type
 * @property-read StaffMessage|null $staffMessage
 * @property-read SlackMessage|null $slackMessage
 * @property-read \App\Models\Helpers\Ticket|\App\Models\Tasks\StaffTask|null $model
 */
class StaffMessageLink extends Model
{
    public const string RAISED = 'raised';

    public const string ADDED = 'added';

    protected $guarded = [];

    public static function connect(SlackMessage|StaffMessage $message, Model $record, string $type, ?User $by): self
    {
        return self::firstOrCreate([
            self::messageColumn($message) => $message->id,
            'model_type'                  => $record->getMorphClass(),
            'model_id'                    => $record->getKey(),
        ], ['type' => $type, 'created_by_id' => $by?->id]);
    }

    public static function messageColumn(SlackMessage|StaffMessage $message): string
    {
        return $message instanceof SlackMessage ? 'slack_message_id' : 'staff_message_id';
    }

    public function model(): MorphTo
    {
        return $this->morphTo();
    }

    public function staffMessage(): BelongsTo
    {
        return $this->belongsTo(StaffMessage::class);
    }

    public function slackMessage(): BelongsTo
    {
        return $this->belongsTo(SlackMessage::class);
    }
}
