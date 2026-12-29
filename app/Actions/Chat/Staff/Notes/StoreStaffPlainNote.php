<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Dec 2026 05:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Notes;

use App\Events\StaffNotesChanged;
use App\Models\Chat\StaffNote;
use App\Models\Chat\StaffNoteKey;
use App\Models\Chat\StaffPlainNote;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Lists, saves and deletes a person's normal notes, which open without a passphrase (INI-788). The content travels as one
 * JSON string, so no middleware trims what was typed. A save that names hidden_base_version takes the note out of the Hidden
 * folder in the same transaction. A late first save of a note that is in the Hidden folder by now is refused, so what was
 * hidden never comes back readable.
 */
class StoreStaffPlainNote
{
    use WithStaffNoteRules;

    public const int MAX_TOTAL_ENCRYPTED = 12_000_000;

    public function index(Request $request): JsonResponse
    {
        return $this->answer(['data' => StaffPlainNote::where('user_id', $request->user()->id)->orderByDesc('updated_at')->orderByDesc('id')->get()->map->forOwner()->all()]);
    }

    public function show(Request $request, string $noteId): JsonResponse
    {
        return $this->answer(['data' => StaffPlainNote::where('user_id', $request->user()->id)->where('ulid', strtolower($noteId))->firstOrFail()->forOwner()]);
    }

    public function save(Request $request, string $noteId): JsonResponse
    {
        $data = $request->validate([
            'base_version'        => ['required', 'integer', 'min:0'],
            'content'             => ['required', 'string', self::readableNote()],
            'hidden_base_version' => ['sometimes', 'integer', 'min:1'],
        ]);
        /** @var User $user */
        $user       = $request->user();
        $noteId     = strtolower($noteId);
        $isUnhiding = Arr::has($data, 'hidden_base_version');

        $saved = DB::transaction(function () use ($request, $user, $noteId, $data, $isUnhiding) {
            ManageStaffNoteKey::lock($user);
            if ($isUnhiding) {
                $this->ensureProof($request, StaffNoteKey::where('user_id', $user->id)->first());
            }

            $note = StaffPlainNote::where('ulid', $noteId)->first();
            if (($note && $note->user_id !== $user->id) || ($note->version ?? 0) !== (int) $data['base_version']) {
                return null;
            }
            if ($isUnhiding && !StaffNote::where('user_id', $user->id)->where('ulid', $noteId)->where('version', $data['hidden_base_version'])->delete()) {
                return null;
            }
            if (!$note && !$isUnhiding && StaffNote::where('user_id', $user->id)->where('ulid', $noteId)->exists()) {
                return null;
            }
            abort_if(!$note && StaffPlainNote::where('user_id', $user->id)->count() >= ManageStaffNoteKey::MAX_NOTES, 422, __('You have reached the most notes you can keep.'));

            $note ??= new StaffPlainNote(['ulid' => $noteId, 'user_id' => $user->id]);
            $note->fill(['version' => ($data['hidden_base_version'] ?? $data['base_version']) + 1, 'content' => $data['content']])->save();
            abort_if((int) StaffPlainNote::where('user_id', $user->id)->sum(DB::raw('length(content)')) > self::MAX_TOTAL_ENCRYPTED, 422, __('Your notes are full. Delete some first.'));

            return $note;
        });

        if (!$saved) {
            return $this->changedElsewhere($user, $noteId);
        }
        StaffNotesChanged::dispatch($user->id, $noteId, $saved->version, isPlain: true);
        if ($isUnhiding) {
            StaffNotesChanged::dispatch($user->id, $noteId);
        }

        return $this->answer(['data' => $saved->forOwner()]);
    }

    public function destroy(Request $request, string $noteId): JsonResponse
    {
        $version = (int) $request->validate(['base_version' => ['required', 'integer', 'min:1']])['base_version'];
        $user    = $request->user();
        $noteId  = strtolower($noteId);

        if (!StaffPlainNote::where('user_id', $user->id)->where('ulid', $noteId)->where('version', $version)->delete()
            && StaffPlainNote::where('user_id', $user->id)->where('ulid', $noteId)->exists()) {
            return $this->changedElsewhere($user, $noteId);
        }
        StaffNotesChanged::dispatch($user->id, $noteId, isPlain: true);

        return $this->answer(['ok' => true]);
    }

    private function changedElsewhere(User $user, string $noteId): JsonResponse
    {
        return $this->answer([
            'code'    => 'changed',
            'message' => __('This note changed on another device.'),
            'data'    => StaffPlainNote::where('user_id', $user->id)->where('ulid', $noteId)->first()?->forOwner(),
        ], 409);
    }

    private static function readableNote(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $note = is_string($value) ? json_decode($value, true) : null;
            if (!is_array($note) || !is_string($note['title'] ?? null) || !is_string($note['text'] ?? null)) {
                $fail(__('This could not be read.'));
            } elseif (strlen($value) > StoreStaffNote::MAX_BYTES) {
                $fail(__('This note is too long.'));
            }
        };
    }
}
