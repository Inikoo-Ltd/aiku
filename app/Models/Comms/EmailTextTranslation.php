<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Comms;

use App\Models\Catalogue\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A shop email's subject or body in a language other than the shop's (INI-581), found by the sha1 of the shop's own
 * text exactly as stored. origin is machine or human; machine fills never replace an existing row.
 *
 * @property int $id
 * @property int $shop_id
 * @property string $locale
 * @property string $source_hash
 * @property string $source_text
 * @property string $text
 * @property string $origin
 */
class EmailTextTranslation extends Model
{
    public const string MACHINE = 'machine';

    public const string HUMAN = 'human';

    protected $guarded = [];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
