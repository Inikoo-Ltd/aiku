<?php

/*
 * Author Louis Perez
 * Created on 29-12-2026-14h-00m
 * Github: https://github.com/louis-perez
 * Copyright: 2026
 */

namespace App\Actions\Chat\Staff\Notes;

use App\Events\StaffNotesChanged;
use App\Models\Chat\StaffNote;
use App\Models\Chat\StaffNoteCategories;
use App\Models\Chat\StaffPlainNote;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lists and saves a person's categories for their normal notes. The whole list is saved each time, like the chat
 * categories, and the last save wins. A note that moves to the Hidden folder keeps its place here, so it is back in its
 * category when it is unhidden.
 */
class SaveStaffNoteCategories
{
    use WithStaffNoteRules;

    public const int MAX_CATEGORIES = 30;

    public const int NAME_LENGTH = 40;

    public function show(Request $request): JsonResponse
    {
        return $this->answer(['data' => StaffNoteCategories::where('user_id', $request->user()->id)->first()->categories ?? []]);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            'categories'           => ['present', 'array', 'list', 'max:'.self::MAX_CATEGORIES],
            'categories.*'         => ['array'],
            'categories.*.id'      => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,24}$/', 'distinct:strict'],
            'categories.*.name'    => ['required', 'string', 'max:'.self::NAME_LENGTH],
            'categories.*.items'   => ['sometimes', 'array', 'max:'.(ManageStaffNoteKey::MAX_NOTES * 2)],
            'categories.*.items.*' => ['string', 'ulid'],
        ]);
        /** @var User $user */
        $user       = $request->user();
        $categories = $this->clean($user, $data['categories']);

        StaffNoteCategories::updateOrCreate(['user_id' => $user->id], ['categories' => $categories]);
        StaffNotesChanged::dispatch($user->id, isPlain: true, isCategories: true);

        return $this->answer(['data' => $categories]);
    }

    /**
     * Every note in one category at most (the first one keeps it), and only the person's own notes that still exist.
     *
     * @param  list<array{id: string, name: string, items?: list<string>}>  $categories
     * @return list<array{id: string, name: string, items: list<string>}>
     */
    private function clean(User $user, array $categories): array
    {
        $free = StaffPlainNote::where('user_id', $user->id)->pluck('ulid')->merge(StaffNote::where('user_id', $user->id)->pluck('ulid'))->flip()->all();

        return array_map(function (array $category) use (&$free): array {
            $items = [];
            foreach ($category['items'] ?? [] as $item) {
                $noteId = strtolower($item);
                if (isset($free[$noteId])) {
                    unset($free[$noteId]);
                    $items[] = $noteId;
                }
            }

            return ['id' => $category['id'], 'name' => $category['name'], 'items' => $items];
        }, $categories);
    }
}
