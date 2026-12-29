<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Events\StaffNotesChanged;
use App\Models\Chat\StaffNote;
use App\Models\Chat\StaffNoteKey;
use App\Models\Chat\StaffPlainNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../Support/MobileApiHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    [$this->organisation, $this->user] = createShop();
    $this->me    = createMobileAppUser($this->organisation->group, ['language_id' => $this->user->language_id]);
    $this->other = createMobileAppUser($this->organisation->group, ['language_id' => $this->user->language_id]);
    collect([$this->me, $this->other])->each(fn ($user) => $user->forceFill(['password' => Hash::make('right-password')])->saveQuietly());
    Event::fake([StaffNotesChanged::class]);

    $this->random = fn (int $bytes) => base64_encode(random_bytes($bytes));
    $this->newKey = fn (array $with = []) => [
        'key_id'               => (string) Str::uuid(), 'format' => 1, 'iterations' => 600000, 'salt' => ($this->random)(16),
        'passphrase_nonce'     => ($this->random)(12), 'passphrase_wrapped_key' => ($this->random)(48),
        'recovery_nonce'       => ($this->random)(12), 'recovery_wrapped_key' => ($this->random)(48),
        'write_proof'          => $this->proof = ($this->random)(32), ...$with,
    ];
    $this->sealed = fn (array $with = []) => ['nonce' => ($this->random)(12), 'ciphertext' => ($this->random)(80), ...$with];
    $this->call   = fn (string $method, string $route, array $data = [], mixed $parameter = null) => $this->json($method, route('grp.chat.staff.notes.'.$route, $parameter), $data, ['X-Notes-Proof' => $this->proof ?? '']);
    $this->setUpNotes = function ($user): string {
        actingAs($user);
        ($this->call)('POST', 'key.open', ['password' => 'right-password'])->assertOk();
        $key = ($this->newKey)();
        $this->proofs[$user->id] = $key['write_proof'];
        ($this->call)('POST', 'key.store', $key)->assertOk()->assertJsonPath('key.key_id', $key['key_id']);

        return $key['key_id'];
    };
});

test('the locked notes key is given only after the aiku password, wrong guesses are limited, and it is made once', function () {
    actingAs($this->me);
    ($this->call)('GET', 'key.show')->assertOk()->assertJson(['exists' => false, 'is_open' => false, 'key' => null]);
    ($this->call)('POST', 'key.open', ['password' => 'wrong'])->assertUnprocessable();

    $keyId = ($this->setUpNotes)($this->me);
    ($this->call)('POST', 'key.store', ($this->newKey)())->assertStatus(409);
    expect(StaffNoteKey::where('user_id', $this->me->id)->sole()->key_id)->toBe($keyId);

    $this->me->forceFill(['password' => Hash::make('new-password')])->saveQuietly();
    actingAs($this->me->fresh());
    ($this->call)('GET', 'key.show')->assertOk()->assertJson(['exists' => true, 'is_open' => false, 'key' => null]);

    foreach (range(1, 5) as $ignored) {
        ($this->call)('POST', 'key.open', ['password' => 'wrong'])->assertUnprocessable();
    }
    ($this->call)('POST', 'key.open', ['password' => 'new-password'])->assertUnprocessable();
});

test('the first key needs no password, and everything after it still does', function () {
    actingAs($this->me);
    $key = ($this->newKey)();
    ($this->call)('POST', 'key.store', $key)->assertOk()->assertJson(['exists' => true, 'key_id' => $key['key_id'], 'is_open' => false]);
    ($this->call)('POST', 'key.store', ($this->newKey)())->assertStatus(409);
    ($this->call)('PATCH', 'key.passphrase', [...($this->newKey)(), 'key_id' => $key['key_id'], 'revision' => 1])->assertStatus(423);
    ($this->call)('POST', 'key.reset', [...($this->newKey)(), 'old_key_id' => $key['key_id'], 'old_revision' => 1, 'notes' => []])->assertStatus(423);
    ($this->call)('DELETE', 'key.delete', ['key_id' => $key['key_id'], 'delete_all_notes' => true])->assertStatus(423);
    expect(StaffNoteKey::where('user_id', $this->me->id)->sole()->key_id)->toBe($key['key_id']);
});

test('a phone that has the notes key saves its words without the password, and can do nothing more with it', function () {
    actingAs($this->me);
    $key   = ($this->newKey)();
    $proof = $key['write_proof'];
    ($this->call)('POST', 'key.store', $key)->assertOk()->assertJsonPath('is_open', false);
    ($this->call)('GET', 'key.show')->assertOk()->assertJsonPath('is_open', false)->assertJsonPath('key.revision', 1);

    $words       = [...($this->newKey)(), 'key_id' => $key['key_id'], 'revision' => 1];
    $this->proof = $proof;
    ($this->call)('PATCH', 'key.passphrase', $words)->assertOk()->assertJsonPath('is_open', false)->assertJsonPath('key.revision', 2)->assertJsonPath('key.salt', $words['salt']);

    $reset       = [...($this->newKey)(), 'old_key_id' => $key['key_id'], 'old_revision' => 2, 'notes' => []];
    $this->proof = $proof;
    ($this->call)('POST', 'key.reset', $reset)->assertStatus(423);
    ($this->call)('DELETE', 'key.delete', ['key_id' => $key['key_id'], 'delete_all_notes' => true])->assertStatus(423);

    foreach (['', ($this->random)(32)] as $wrongProof) {
        $this->proof = $wrongProof;
        ($this->call)('GET', 'key.show')->assertOk()->assertJsonPath('key', null);
        ($this->call)('PATCH', 'key.passphrase', [...$words, 'revision' => 2])->assertStatus(423);
    }

    actingAs($this->other);
    $this->proof = $proof;
    ($this->call)('GET', 'key.show')->assertOk()->assertJson(['exists' => false, 'key' => null]);
});

test('a weak iteration count, an upper case id and a note over the limit are refused', function () {
    ($this->setUpNotes)($this->me);
    ($this->call)('PATCH', 'key.passphrase', [...($this->newKey)(), 'revision' => 1, 'iterations' => 1000])->assertUnprocessable()->assertJsonValidationErrors('iterations');
    ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => strtoupper((string) Str::uuid()), 'base_version' => 0]), (string) Str::ulid())->assertUnprocessable()->assertJsonValidationErrors('key_id');
    ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => (string) Str::uuid(), 'base_version' => 0, 'ciphertext' => ($this->random)(65537)]), (string) Str::ulid())->assertUnprocessable();
});

test('a note is saved, refused when it changed elsewhere, deleted for good, and never reachable by a colleague', function () {
    $keyId = ($this->setUpNotes)($this->me);
    $id    = strtolower((string) Str::ulid());
    $first = ($this->sealed)(['key_id' => $keyId, 'base_version' => 0]);

    ($this->call)('PUT', 'save', $first, $id)->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.ciphertext', $first['ciphertext']);
    ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $keyId, 'base_version' => 0]), $id)->assertStatus(409)->assertJsonPath('data.ciphertext', $first['ciphertext']);
    ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => (string) Str::uuid(), 'base_version' => 1]), $id)->assertStatus(409);
    ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $keyId, 'base_version' => 1]), $id)->assertOk()->assertJsonPath('data.version', 2);
    Event::assertDispatched(fn (StaffNotesChanged $event) => $event->userId === $this->me->id && $event->broadcastWith() === ['note_id' => $id, 'version' => 2, 'key_changed' => false, 'plain' => false]);

    $otherKeyId = ($this->setUpNotes)($this->other);
    ($this->call)('GET', 'index')->assertOk()->assertJsonCount(0, 'data');
    ($this->call)('GET', 'show', [], $id)->assertNotFound();
    ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $otherKeyId, 'base_version' => 2]), $id)->assertStatus(409)->assertJsonPath('data', null);
    ($this->call)('DELETE', 'delete', ['base_version' => 2], $id);
    expect(StaffNote::where('ulid', $id)->sole()->user_id)->toBe($this->me->id);

    actingAs($this->me);
    foreach (['', $this->proofs[$this->other->id]] as $wrongProof) {
        $this->proof = $wrongProof;
        ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $keyId, 'base_version' => 2]), $id)->assertForbidden();
        ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $keyId, 'base_version' => 0]), (string) Str::ulid())->assertForbidden();
        ($this->call)('DELETE', 'delete', ['base_version' => 2], $id)->assertForbidden();
    }
    $this->proof = $this->proofs[$this->me->id];
    ($this->call)('GET', 'show', [], strtoupper($id))->assertOk()->assertJsonPath('data.version', 2);
    ($this->call)('DELETE', 'delete', ['base_version' => 1], $id)->assertStatus(409);
    ($this->call)('DELETE', 'delete', ['base_version' => 2], $id)->assertOk();
    expect(StaffNote::where('ulid', $id)->exists())->toBeFalse();
});

test('a new passphrase keeps the key and the notes; a reset needs every note at its newest version; starting over deletes them', function () {
    $keyId = ($this->setUpNotes)($this->me);
    $ids   = [strtolower((string) Str::ulid()), strtolower((string) Str::ulid())];
    foreach ($ids as $id) {
        $this->proof = $this->proofs[$this->me->id];
        ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $keyId, 'base_version' => 0]), $id)->assertOk();
    }

    $passphrase = [...($this->newKey)(['key_id' => $keyId]), 'revision' => 1];
    ($this->call)('PATCH', 'key.passphrase', $passphrase)->assertOk()->assertJsonPath('key.revision', 2)->assertJsonPath('key.key_id', $keyId);
    ($this->call)('PATCH', 'key.passphrase', $passphrase)->assertStatus(409);

    $reset = fn (array $noteIds, int $version = 2) => [...($this->newKey)(), 'old_key_id' => $keyId, 'old_revision' => 2, 'notes' => array_map(fn (string $id) => ($this->sealed)(['id' => $id, 'version' => $version]), $noteIds)];
    ($this->call)('POST', 'key.reset', $reset([$ids[0]]))->assertStatus(409);
    ($this->call)('POST', 'key.reset', $reset($ids, 1))->assertStatus(409);
    expect(StaffNote::where('user_id', $this->me->id)->where('key_id', $keyId)->count())->toBe(2);

    $good = $reset($ids);
    ($this->call)('POST', 'key.reset', $good)->assertOk()->assertJsonPath('key.key_id', $good['key_id'])->assertJsonPath('key.revision', 3);
    expect(StaffNote::where('user_id', $this->me->id)->where('key_id', $good['key_id'])->where('version', 2)->count())->toBe(2);
    ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $keyId, 'base_version' => 2]), $ids[0])->assertStatus(409)->assertJsonPath('key_id', $good['key_id']);

    ($this->call)('DELETE', 'key.delete', ['key_id' => $good['key_id']])->assertUnprocessable();
    ($this->call)('DELETE', 'key.delete', ['key_id' => $good['key_id'], 'delete_all_notes' => true])->assertOk()->assertJsonPath('exists', false);
    expect(StaffNote::where('user_id', $this->me->id)->exists())->toBeFalse();
});

test('an app confirms the password for its own sign-in only', function () {
    config(['app.mobile_app_keys' => ['mobile-test-key']]);
    $signIn = fn (string $device) => $this->me->createToken('mobile|'.$device, ['mobile'])->plainTextToken;
    $ask    = function (string $token, string $method, string $route, array $data = []) {
        $this->app['auth']->forgetGuards();

        return $this->json($method, route('grp.api.mobile.verba.staff.notes.'.$route), $data, ['X-Aiku-App-Key' => 'mobile-test-key', 'Authorization' => 'Bearer '.$token]);
    };
    [$phone, $desktop] = [$signIn('phone'), $signIn('desktop')];

    $ask($phone, 'POST', 'key.open', ['password' => 'right-password'])->assertOk()->assertJsonPath('is_open', true);
    $ask($phone, 'POST', 'key.store', ($this->newKey)())->assertOk()->assertJsonPath('user_id', $this->me->id);
    $ask($phone, 'GET', 'key.show')->assertOk()->assertJsonPath('is_open', true);
    $ask($desktop, 'GET', 'key.show')->assertOk()->assertJson(['exists' => true, 'is_open' => false, 'key' => null]);
    $ask($signIn('phone'), 'GET', 'key.show')->assertOk()->assertJsonPath('is_open', false);
});

test('no read only database login reads the notes or their keys, and telemetry never keeps the write proof', function () {
    expect(config('mcp_sql_tiers.never'))->toContain('staff_notes', 'staff_note_keys', 'staff_plain_notes', 'staff_note_categories')
        ->and(config('mcp_sql_tiers.unrestricted_hidden_tables'))->toContain('staff_notes', 'staff_note_keys', 'staff_plain_notes', 'staff_note_categories')
        ->and(config('nightwatch.redact_headers'))->toContain('X-Notes-Proof', 'Authorization', 'Cookie');
});

test('the notes page is its own document with a strict content security policy', function () {
    $this->withoutVite();
    actingAs($this->me);

    $response = $this->get(route('grp.chat.staff.notes.open'))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('id="notes-data"', false);
    $policy   = (string) $response->headers->get('Content-Security-Policy');
    preg_match('/script-src ([^;]*)/', $policy, $scripts);

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($policy)->toContain("default-src 'none'")->not->toContain('unsafe-eval')
        ->and($scripts[1])->toContain("'self'")->not->toContain('unsafe-inline');
});

test('a normal note needs no passphrase, keeps every space that was typed, is encrypted at rest and is never reachable by a colleague', function () {
    $content = fn (string $text) => json_encode(['title' => '', 'text' => $text, 'later' => ['kept' => true]]);
    $id      = strtolower((string) Str::ulid());
    actingAs($this->me);

    ($this->call)('PUT', 'plain.save', ['base_version' => 0, 'content' => $content("milk\n- [ ] ")], $id)->assertOk()->assertJsonPath('data.version', 1);
    ($this->call)('GET', 'plain.index')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.content', $content("milk\n- [ ] "));
    expect(DB::table('staff_plain_notes')->where('ulid', $id)->value('content'))->not->toContain('milk');

    ($this->call)('PUT', 'plain.save', ['base_version' => 0, 'content' => $content('late')], $id)->assertStatus(409)->assertJsonPath('data.version', 1);
    ($this->call)('PUT', 'plain.save', ['base_version' => 1, 'content' => $content('newer')], $id)->assertOk()->assertJsonPath('data.version', 2);
    ($this->call)('PUT', 'plain.save', ['base_version' => 2, 'content' => $content(str_repeat('x', 65536))], $id)->assertUnprocessable();
    ($this->call)('PUT', 'plain.save', ['base_version' => 2, 'content' => 'not json'], $id)->assertUnprocessable();
    Event::assertDispatched(fn (StaffNotesChanged $event) => $event->broadcastWith() === ['note_id' => $id, 'version' => 2, 'key_changed' => false, 'plain' => true]);

    actingAs($this->other);
    ($this->call)('GET', 'plain.index')->assertOk()->assertJsonCount(0, 'data');
    ($this->call)('GET', 'plain.show', [], $id)->assertNotFound();
    ($this->call)('PUT', 'plain.save', ['base_version' => 2, 'content' => $content('mine now')], $id)->assertStatus(409)->assertJsonPath('data', null);
    ($this->call)('DELETE', 'plain.delete', ['base_version' => 2], $id);
    expect(StaffPlainNote::where('ulid', $id)->sole()->user_id)->toBe($this->me->id);

    actingAs($this->me);
    ($this->call)('DELETE', 'plain.delete', ['base_version' => 1], $id)->assertStatus(409);
    ($this->call)('DELETE', 'plain.delete', ['base_version' => 2], $id)->assertOk();
    expect(StaffPlainNote::where('ulid', $id)->exists())->toBeFalse();
});

test('hiding and unhiding move a note in one step, or change nothing', function () {
    $keyId   = ($this->setUpNotes)($this->me);
    $id      = strtolower((string) Str::ulid());
    $content = json_encode(['title' => 'Router', 'text' => 'login']);
    $places  = fn () => [StaffPlainNote::where('ulid', $id)->count(), StaffNote::where('ulid', $id)->count()];
    $hide    = fn (int $version) => ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $keyId, 'base_version' => 0, 'plain_base_version' => $version]), $id);
    $unhide  = fn (int $version) => ($this->call)('PUT', 'plain.save', ['base_version' => 0, 'content' => $content, 'hidden_base_version' => $version], $id);

    ($this->call)('PUT', 'plain.save', ['base_version' => 0, 'content' => $content], $id)->assertOk();
    $hide(2)->assertStatus(409);
    expect($places())->toBe([1, 0]);
    $hide(1)->assertOk()->assertJsonPath('data.version', 2);
    ($this->call)('PUT', 'plain.save', ['base_version' => 0, 'content' => $content], $id)->assertStatus(409)->assertJsonPath('data', null);
    expect($places())->toBe([0, 1]);
    Event::assertDispatched(fn (StaffNotesChanged $event) => $event->broadcastWith() === ['note_id' => $id, 'version' => null, 'key_changed' => false, 'plain' => true]);

    $unhide(1)->assertStatus(409);
    $proof       = $this->proof;
    $this->proof = '';
    $unhide(2)->assertForbidden();
    expect($places())->toBe([0, 1]);
    $this->proof = $proof;
    $unhide(2)->assertOk()->assertJsonPath('data.version', 3);
    ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $keyId, 'base_version' => 0]), $id)->assertStatus(409);
    expect($places())->toBe([1, 0]);

    ($this->call)('DELETE', 'key.delete', ['key_id' => $keyId, 'delete_all_notes' => true])->assertOk();
    expect($places())->toBe([1, 0]);
});

test('note categories are kept per person, encrypted at rest, with each of their own notes in one category at most', function () {
    $newNote = function (): string {
        $id = strtolower((string) Str::ulid());
        ($this->call)('PUT', 'plain.save', ['base_version' => 0, 'content' => json_encode(['title' => 'a', 'text' => 'b'])], $id)->assertOk();

        return $id;
    };
    actingAs($this->other);
    $notMine = $newNote();
    actingAs($this->me);
    [$first, $second] = [$newNote(), $newNote()];
    $save = fn (array $categories) => ($this->call)('PUT', 'categories.save', ['categories' => $categories]);

    ($this->call)('GET', 'categories.show')->assertOk()->assertExactJson(['data' => []]);
    $kept = [['id' => 'c1', 'name' => 'Private plans', 'items' => [$first]], ['id' => 'c2', 'name' => 'Ideas', 'items' => [$second]]];
    $save([
        ['id' => 'c1', 'name' => 'Private plans', 'items' => [strtoupper($first), $notMine]],
        ['id' => 'c2', 'name' => 'Ideas', 'items' => [$first, $second, strtolower((string) Str::ulid())]],
    ])->assertOk()->assertExactJson(['data' => $kept]);
    ($this->call)('GET', 'categories.show')->assertOk()->assertExactJson(['data' => $kept])->assertHeader('Cache-Control', 'no-store, private');
    expect(DB::table('staff_note_categories')->where('user_id', $this->me->id)->value('categories'))->not->toContain('Private plans');
    Event::assertDispatched(fn (StaffNotesChanged $event) => $event->userId === $this->me->id && $event->broadcastWith() === ['note_id' => null, 'version' => null, 'key_changed' => false, 'plain' => true, 'categories' => true]);

    $save([['id' => 'not allowed!', 'name' => 'x']])->assertUnprocessable();
    $save([['id' => 'c1', 'name' => 'x'], ['id' => 'c1', 'name' => 'y']])->assertUnprocessable();
    $save([['id' => 'c1', 'name' => str_repeat('x', 41)]])->assertUnprocessable();
    $save(array_map(fn (int $number) => ['id' => 'c'.$number, 'name' => 'x'], range(1, 31)))->assertUnprocessable();

    actingAs($this->other);
    ($this->call)('GET', 'categories.show')->assertOk()->assertExactJson(['data' => []]);

    actingAs($this->me);
    ($this->call)('DELETE', 'plain.delete', ['base_version' => 1], $first)->assertOk();
    $save($kept)->assertOk()->assertJsonPath('data.0.items', [])->assertJsonPath('data.1.items', [$second]);
    $save([])->assertOk()->assertExactJson(['data' => []]);
});

test('a hidden note keeps its place, so it is back in its category when it is unhidden', function () {
    $keyId = ($this->setUpNotes)($this->me);
    $id    = strtolower((string) Str::ulid());
    $kept  = [['id' => 'c1', 'name' => 'Work', 'items' => [$id]]];
    ($this->call)('PUT', 'plain.save', ['base_version' => 0, 'content' => json_encode(['title' => 'a', 'text' => 'b'])], $id)->assertOk();
    ($this->call)('PUT', 'save', ($this->sealed)(['key_id' => $keyId, 'base_version' => 0, 'plain_base_version' => 1]), $id)->assertOk();

    ($this->call)('PUT', 'categories.save', ['categories' => $kept])->assertOk()->assertExactJson(['data' => $kept]);
});
