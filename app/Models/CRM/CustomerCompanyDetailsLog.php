<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\CRM;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Everything that happens to a company details request (HELP-4976): each email we send and each thing the customer does
 * with its link. Only ever added to, except an email_sent row that turns out to be email_failed.
 *
 * @property int $id
 * @property int $customer_id
 * @property int|null $dispatched_email_id
 * @property string $event
 * @property string|null $reason
 * @property array<array-key, mixed> $data
 */
class CustomerCompanyDetailsLog extends Model
{
    public const string EMAIL_SENT = 'email_sent';
    public const string EMAIL_FAILED = 'email_failed';
    public const string EMAIL_SKIPPED = 'email_skipped';
    public const string SAMPLE_SENT = 'sample_sent';
    public const string LINK_CHECKED = 'link_checked';
    public const string PAGE_OPENED = 'page_opened';
    public const string SENT_TO_ACCOUNT = 'sent_to_account';
    public const string LOG_IN_CLICKED = 'log_in_clicked';
    public const string SAVED = 'saved';
    public const string SENT_FOR_CHECK = 'sent_for_check';
    public const string SAVE_REFUSED = 'save_refused';
    public const string LINK_REJECTED = 'link_rejected';
    public const string ERROR = 'error';

    protected $guarded = [];

    protected $attributes = ['data' => '{}'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }
}
