<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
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
 * Lists, saves and deletes a person's own encrypted notes (INI-788). A save names the version it was based on, 0 for a new
 * note; when the note has moved on it is refused with the current one, never overwritten. Saving and deleting need the proof
 * that the device holds the notes key, so a stolen sign-in alone cannot plant, overwrite or delete one. These are the notes of
 * the Hidden folder; a save that names plain_base_version hides a normal note in the same transaction.
 */
class StoreStaffNote
{
    use WithStaffNoteRules;

    public const int MAX_BYTES = 65536;

    /**
     * Resetting the key sends every note in one request, so together they must fit in one.
     */
    public const int MAX_TOTAL_BASE64 = 6_000_000;

    public function index(Request $request): JsonResponse
    {
        return $this->answer(['data' => StaffNote::where('user_id', $request->user()->id)->orderByDesc('updated_at')->orderByDesc('id')->get()->map->forOwner()->all()]);
    }

    public function show(Request $request, string $noteId): JsonResponse
    {
        return $this->answer(['data' => StaffNote::where('user_id', $request->user()->id)->where('ulid', strtolower($noteId))->firstOrFail()->forOwner()]);
    }

    public function save(Request $request, string $noteId): JsonResponse
    {
        $data = $request->validate([
            'key_id'       => ['required', 'uuid', 'lowercase'],
            'base_version' => ['required', 'integer', 'min:0'],
            ...$this->sealedRules(),
            'plain_base_version' => ['sometimes', 'integer', 'min:1'],
        ]);

        /** @var User $user */
        $user     = $request->user();
        $noteId   = strtolower($noteId);
        $isHiding = Arr::has($data, 'plain_base_version');
        $saved    = DB::transaction(function () use ($request, $user, $noteId, $data, $isHiding) {
            ManageStaffNoteKey::lock($user);
            $key = StaffNoteKey::where('user_id', $user->id)->first();
            if ($key?->key_id !== $data['key_id']) {
                return null;
            }
            $this->ensureProof($request, $key);
            $note = StaffNote::where('ulid', $noteId)->first();
            if (($note && $note->user_id !== $user->id) || ($note->version ?? 0) !== (int) $data['base_version']) {
                return null;
            }
            if ($isHiding && !StaffPlainNote::where('user_id', $user->id)->where('ulid', $noteId)->where('version', $data['plain_base_version'])->delete()) {
                return null;
            }
            if (!$note && !$isHiding && StaffPlainNote::where('user_id', $user->id)->where('ulid', $noteId)->exists()) {
                return null;
            }
            abort_if(!$note && StaffNote::where('user_id', $user->id)->count() >= ManageStaffNoteKey::MAX_NOTES, 422, __('You have reached the most notes you can keep.'));
            $others = (int) StaffNote::where('user_id', $user->id)->where('ulid', '!=', $noteId)->sum(DB::raw('length(ciphertext)'));
            abort_if($others + strlen($data['ciphertext']) > self::MAX_TOTAL_BASE64, 422, __('Your notes are full. Delete some first.'));
            $note ??= new StaffNote(['ulid' => $noteId, 'user_id' => $user->id]);
            $note->fill(['key_id' => $data['key_id'], 'version' => ($data['plain_base_version'] ?? $data['base_version']) + 1, 'nonce' => $data['nonce'], 'ciphertext' => $data['ciphertext']])->save();

            return $note;
        });
        if (!$saved) {
            return $this->changedElsewhere($user, $noteId);
        }
        StaffNotesChanged::dispatch($user->id, $noteId, $saved->version);
        if ($isHiding) {
            StaffNotesChanged::dispatch($user->id, $noteId, isPlain: true);
        }

        return $this->answer(['data' => $saved->forOwner()]);
    }

    public function destroy(Request $request, string $noteId): JsonResponse
    {
        $version = (int) $request->validate(['base_version' => ['required', 'integer', 'min:1']])['base_version'];
        $user    = $request->user();
        $noteId  = strtolower($noteId);
        $this->ensureProof($request, StaffNoteKey::where('user_id', $user->id)->first());

        if (!StaffNote::where('user_id', $user->id)->where('ulid', $noteId)->where('version', $version)->delete()
            && StaffNote::where('user_id', $user->id)->where('ulid', $noteId)->exists()) {
            return $this->changedElsewhere($user, $noteId);
        }
        StaffNotesChanged::dispatch($user->id, $noteId);

        return $this->answer(['ok' => true]);
    }

    private function changedElsewhere(User $user, string $noteId): JsonResponse
    {
        return $this->answer([
            'code'    => 'changed',
            'message' => __('This note changed on another device.'),
            'key_id'  => StaffNoteKey::where('user_id', $user->id)->value('key_id'),
            'data'    => StaffNote::where('user_id', $user->id)->where('ulid', $noteId)->first()?->forOwner(),
        ], 409);
    }
}
