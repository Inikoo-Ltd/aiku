<?php

/*
 * Author Louis Perez
 * Created on 29-12-2026-14h-00m
 * Github: https://github.com/louis-perez
 * Copyright: 2026
 */

namespace App\Models\Chat;

use Illuminate\Database\Eloquent\Model;

/**
 * A person's own categories for their normal My notes, one row a person, in their order. The names are encrypted at rest
 * with the app key, like the notes. Never audited, indexed for search or shown to anybody else.
 *
 * @property int $id
 * @property int $user_id
 * @property list<array{id: string, name: string, items: list<string>}> $categories
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class StaffNoteCategories extends Model
{
    protected $table = 'staff_note_categories';

    protected $guarded = [];

    protected $hidden = ['categories'];

    protected function casts(): array
    {
        return ['categories' => 'encrypted:array'];
    }
}
