<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Notes;

use App\Models\Chat\StaffNoteKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

trait WithStaffNoteRules
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function passphraseRules(): array
    {
        return [
            'iterations'             => ['required', 'integer', 'min:600000', 'max:10000000'],
            'salt'                   => ['required', 'string', self::base64Of(16, 32)],
            'passphrase_nonce'       => ['required', 'string', self::base64Of(12, 12)],
            'passphrase_wrapped_key' => ['required', 'string', self::base64Of(48, 48)],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function newKeyRules(): array
    {
        return [
            'key_id'               => ['required', 'uuid', 'lowercase'],
            'format'               => ['required', 'integer', 'in:1'],
            ...$this->passphraseRules(),
            'recovery_nonce'       => ['required', 'string', self::base64Of(12, 12)],
            'recovery_wrapped_key' => ['required', 'string', self::base64Of(48, 48)],
            'write_proof'          => ['required', 'string', self::base64Of(32, 32)],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function sealedRules(string $prefix = ''): array
    {
        return [
            $prefix.'nonce'      => ['required', 'string', self::base64Of(12, 12)],
            $prefix.'ciphertext' => ['required', 'string', self::base64Of(16, StoreStaffNote::MAX_BYTES)],
        ];
    }

    protected static function base64Of(int $fewest, int $most): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($fewest, $most): void {
            $bytes = is_string($value) ? base64_decode($value, true) : false;
            if ($bytes === false || strlen($bytes) < $fewest || strlen($bytes) > $most) {
                $fail(strlen((string) $bytes) > $most ? __('This note is too long.') : __('This could not be read.'));
            }
        };
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected static function columnsOf(array $data): array
    {
        return [...Arr::except($data, ['write_proof']), 'write_proof_hash' => self::proofHash($data['write_proof'])];
    }

    protected static function proofHash(string $proof): string
    {
        return hash('sha256', (string) base64_decode($proof, true));
    }

    /**
     * @return array<string, mixed>
     */
    protected static function keyForOwner(StaffNoteKey $key): array
    {
        return Arr::only($key->getAttributes(), ['key_id', 'revision', 'format', 'iterations', 'salt', 'passphrase_nonce', 'passphrase_wrapped_key', 'recovery_nonce', 'recovery_wrapped_key']);
    }

    protected function ensureProof(Request $request, ?StaffNoteKey $key): void
    {
        abort_unless(self::hasProof($request, $key), 403, __('Unlock your notes first.'));
    }

    protected static function hasProof(Request $request, ?StaffNoteKey $key): bool
    {
        return $key && hash_equals($key->write_proof_hash, self::proofHash((string) $request->header('X-Notes-Proof')));
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function answer(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store, private');
    }
}
