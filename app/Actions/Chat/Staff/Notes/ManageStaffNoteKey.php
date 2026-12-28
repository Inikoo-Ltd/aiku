<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Notes;

use App\Actions\Api\Group\Auth\RevokeMobileTokens;
use App\Events\StaffNotesChanged;
use App\Models\Chat\StaffNote;
use App\Models\Chat\StaffNoteKey;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The key row of My notes (INI-788). It is made once and then changes in three ways only: a new passphrase locks the same
 * key again, a reset brings a new key with every note encrypted again, and starting over deletes the notes.
 */
class ManageStaffNoteKey
{
    use WithStaffNoteRules;

    public const int MAX_NOTES = 1000;

    public function show(Request $request): JsonResponse
    {
        $key    = $this->keyOf($request->user());
        $isOpen = StaffNotesAccess::isOpen($request);

        return $this->answer([
            'user_id' => $request->user()->id,
            'exists'  => $key !== null,
            'key_id'  => $key?->key_id,
            'is_open' => $isOpen,
            'key'     => $key && ($isOpen || self::hasProof($request, $key)) ? self::keyForOwner($key) : null,
        ]);
    }

    public function open(Request $request): JsonResponse
    {
        StaffNotesAccess::open($request, $request->validate(['password' => ['required', 'string', 'max:255']])['password']);

        return $this->show($request);
    }

    /**
     * The first key needs no password: there is nothing hidden to protect yet, and a phone then sets the folder up with its own lock only.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->newKeyRules());

        $isMade = DB::transaction(function () use ($request, $data) {
            $this->lock($request->user());
            if ($this->keyOf($request->user()) || StaffNote::where('user_id', $request->user()->id)->exists()) {
                return false;
            }
            StaffNoteKey::create([...self::columnsOf($data), 'user_id' => $request->user()->id]);

            return true;
        });
        if (!$isMade) {
            return $this->changedElsewhere();
        }
        StaffNotesChanged::dispatch($request->user()->id, isKeyChanged: true);

        return $this->show($request);
    }

    /**
     * The write proof is made from the notes key itself, so a phone that opened the folder with Face ID or a fingerprint is not asked for the aiku password too.
     */
    public function updatePassphrase(Request $request): JsonResponse
    {
        if (!self::hasProof($request, $this->keyOf($request->user()))) {
            StaffNotesAccess::ensureOpen($request);
        }
        $data = $request->validate([
            'key_id'   => ['required', 'uuid', 'lowercase'],
            'revision' => ['required', 'integer'],
            ...$this->passphraseRules(),
        ]);

        $changed = StaffNoteKey::where('user_id', $request->user()->id)->where('key_id', $data['key_id'])->where('revision', $data['revision'])
            ->update([...Arr::except($data, ['key_id', 'revision']), 'revision' => $data['revision'] + 1]);
        if (!$changed) {
            return $this->changedElsewhere();
        }
        StaffNotesChanged::dispatch($request->user()->id, isKeyChanged: true);

        return $this->show($request);
    }

    public function reset(Request $request): JsonResponse
    {
        StaffNotesAccess::ensureOpen($request);
        $data = $request->validate([
            'old_key_id'       => ['required', 'uuid', 'lowercase', 'different:key_id'],
            'old_revision'     => ['required', 'integer'],
            ...$this->newKeyRules(),
            'notes'            => ['present', 'array', 'max:'.self::MAX_NOTES],
            'notes.*.id'       => ['required', 'ulid', 'lowercase', 'distinct'],
            'notes.*.version'  => ['required', 'integer', 'min:1'],
            ...$this->sealedRules('notes.*.'),
            'sign_out_devices' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user    = $request->user();
        $isReset = DB::transaction(function () use ($user, $data) {
            $this->lock($user);
            $key   = $this->keyOf($user);
            $notes = StaffNote::where('user_id', $user->id)->get()->keyBy('ulid');
            $sent  = collect($data['notes'])->keyBy('id');
            if (!$key || $key->key_id !== $data['old_key_id'] || $key->revision !== (int) $data['old_revision'] || $notes->count() !== $sent->count()
                || $notes->contains(fn (StaffNote $note) => (int) Arr::get($sent, $note->ulid.'.version') !== $note->version + 1)) {
                return false;
            }
            $notes->each(fn (StaffNote $note) => $note->update([
                'key_id'     => $data['key_id'],
                'version'    => $note->version + 1,
                'nonce'      => $sent[$note->ulid]['nonce'],
                'ciphertext' => $sent[$note->ulid]['ciphertext'],
            ]));
            $key->update([...Arr::except(self::columnsOf($data), ['old_key_id', 'old_revision', 'notes', 'sign_out_devices']), 'revision' => $key->revision + 1]);

            return true;
        });
        if (!$isReset) {
            return $this->changedElsewhere();
        }

        if (Arr::get($data, 'sign_out_devices')) {
            $token = $user->currentAccessToken();
            RevokeMobileTokens::run($user, $token instanceof PersonalAccessToken ? $token->id : null);
        }
        StaffNotesChanged::dispatch($user->id, isKeyChanged: true);

        return $this->show($request);
    }

    public function destroy(Request $request): JsonResponse
    {
        StaffNotesAccess::ensureOpen($request);
        $data = $request->validate(['key_id' => ['required', 'uuid', 'lowercase'], 'delete_all_notes' => ['accepted']]);

        $isDeleted = DB::transaction(function () use ($request, $data) {
            $this->lock($request->user());
            if (!StaffNoteKey::where('user_id', $request->user()->id)->where('key_id', $data['key_id'])->delete()) {
                return false;
            }
            StaffNote::where('user_id', $request->user()->id)->delete();

            return true;
        });
        if (!$isDeleted) {
            return $this->changedElsewhere();
        }
        StaffNotesChanged::dispatch($request->user()->id, isKeyChanged: true);

        return $this->show($request);
    }

    /**
     * Every write of this person's notes waits for the same row, so a note saved during a reset is never left under the old key.
     */
    public static function lock(User $user): void
    {
        User::whereKey($user->id)->lockForUpdate()->value('id');
    }

    private function keyOf(User $user): ?StaffNoteKey
    {
        return StaffNoteKey::where('user_id', $user->id)->first();
    }

    private function changedElsewhere(): JsonResponse
    {
        return $this->answer(['code' => 'changed', 'message' => __('Your notes changed on another device. Load them again.')], 409);
    }
}
