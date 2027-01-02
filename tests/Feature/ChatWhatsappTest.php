<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 27 Nov 2025 13:05:00 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\ChatSession\AssignChatToAgent;
use App\Actions\Chat\ChatSession\CloseChatSession;
use App\Actions\Chat\ChatSession\GetAgentUnreadMessagesSummary;
use App\Actions\Chat\ChatSession\SendChatMessage;
use App\Actions\Chat\ChatSession\StoreChatAgent;
use App\Actions\Chat\ChatSession\StoreChatSession;
use App\Actions\Chat\MetaChatSession\AssignMetaChatToAgent;
use App\Actions\Chat\MetaChatSession\StoreMetaChatSession;
use App\Actions\Chat\MetaChatSession\UI\GetMetaChatSessions;
use App\Enums\CRM\Livechat\ChatAssignmentAssignedByEnum;
use App\Enums\CRM\Livechat\ChatAssignmentClaimedViaEnum;
use App\Enums\CRM\Livechat\ChatAssignmentStatusEnum;
use App\Enums\CRM\Livechat\ChatEventTypeEnum;
use App\Enums\CRM\Livechat\ChatMessageTypeEnum;
use App\Enums\CRM\Livechat\ChatPriorityEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\CRM\Livechat\WhatsappTemplateTagEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Models\Chat\ChatAgent;
use App\Models\Chat\MetaChannel;
use App\Models\Chat\MetaMessageTemplate;
use App\Models\Chat\MetaChatSession;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Models\CRM\Customer;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../Support/ChatHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    $web = Website::has('shop')->first();
    if (!$web) {
        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createShop();
        $web = createWebsite($this->shop);
    } else {
        $this->organisation = $web->organisation;
        $this->user         = createAdminGuest($this->organisation->group)->getUser();
        $this->shop         = $web->shop;
    }
    $web->refresh();
    $this->web       = $web;
    $this->warehouse = createWarehouse();

    $this->customer = createCustomer($this->shop);

    $this->action               = new StoreChatSession();
    $this->sendMessageAction    = new SendChatMessage();
    $this->assignmentChatAction = new AssignChatToAgent();
    $this->closeChatAction      = new CloseChatSession();

    \Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
});

test('new meta chat session response carries the assigned agent', function () {
    $channel = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);

    $metaChatSession = MetaChatSession::create([
        'ulid'            => (string)Str::ulid(),
        'meta_channel_id' => $channel->id,
        'shop_id'         => $this->shop->id,
        'phone_number'    => '+628555666777',
        'status'          => ChatSessionStatusEnum::ACTIVE,
        'language_id'     => 68,
        'priority'        => ChatPriorityEnum::NORMAL,
    ]);

    $agent = ChatAgent::where('user_id', $this->user->id)->first()
        ?? StoreChatAgent::make()->handle(['user_id' => $this->user->id]);

    AssignMetaChatToAgent::make()->handle($metaChatSession, $agent, 'Assigned to agent who started the chat');

    $payload = StoreMetaChatSession::make()->jsonResponse($metaChatSession->fresh());

    // Without this the agent panel treats the brand new chat as unassigned and
    // blocks the composer behind "Assign to me".
    expect($payload['assigned_agent'])->not->toBeNull()
        ->and($payload['assigned_agent']['id'])->toBe($agent->id)
        ->and($payload['assigned_agent']['user_id'])->toBe($this->user->id);
});

test('an agent replying to a waiting whatsapp chat picks it up, but cannot write in one another agent holds', function () {
    $shopSettings         = $this->shop->settings;
    $organisationSettings = $this->organisation->settings;

    $this->shop->update(['settings' => array_merge($shopSettings ?? [], [
        'whatsapp' => ['phone_number_id' => '111', 'waba_id' => '222'],
    ])]);
    $this->organisation->update(['settings' => array_merge($organisationSettings ?? [], [
        'meta' => ['access_key' => 'token'],
    ])]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.CLAIM']]])]);

    $channel   = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $otherUser = User::factory()->create(['group_id' => $this->organisation->group_id]);

    actingAs($this->user);
    makeChatWorker($this->user, $this->shop);

    $mine  = ChatAgent::where('user_id', $this->user->id)->first()
        ?? StoreChatAgent::make()->handle(['user_id' => $this->user->id]);
    $other = StoreChatAgent::make()->handle(['user_id' => $otherUser->id]);

    $makeWaitingSession = function (string $phone) use ($channel) {
        $session = MetaChatSession::create([
            'ulid'            => (string)Str::ulid(),
            'meta_channel_id' => $channel->id,
            'shop_id'         => $this->shop->id,
            'phone_number'    => $phone,
            'status'          => ChatSessionStatusEnum::WAITING,
            'language_id'     => 68,
            'priority'        => ChatPriorityEnum::NORMAL,
        ]);

        $session->messages()->create([
            'meta_channel_id' => $channel->id,
            'message_type'    => ChatMessageTypeEnum::TEXT->value,
            'sender_type'     => ChatSenderTypeEnum::GUEST->value,
            'message_text'    => 'Is my order on its way?',
            'created_at'      => now()->subMinutes(5),
        ]);

        return $session;
    };

    $waiting = $makeWaitingSession('+628777000111');

    $this->postJson(route('grp.org.chat.agents.whatsapp.messages.send', [$this->organisation->slug, $waiting->ulid]), [
        'message_text'    => 'Yes, it left this morning',
        'writing_seconds' => 48,
        'typing_seconds'  => 21,
    ])->assertSuccessful();

    expect($waiting->messages()->where('sender_type', ChatSenderTypeEnum::AGENT->value)->latest('id')->first()->metadata)->toMatchArray(['writing_seconds' => 48, 'typing_seconds' => 21])
        ->and($waiting->refresh()->status)->toBe(ChatSessionStatusEnum::ACTIVE)
        ->and($waiting->assignments()->where('status', ChatAssignmentStatusEnum::ACTIVE->value)->pluck('chat_agent_id')->all())->toBe([$mine->id]);

    $heldByOther = $makeWaitingSession('+628777000222');
    $heldByOther->assignments()->create([
        'meta_channel_id' => $channel->id,
        'chat_agent_id'   => $other->id,
        'status'          => ChatAssignmentStatusEnum::ACTIVE->value,
        'assigned_by'     => ChatAssignmentAssignedByEnum::AGENT->value,
        'assigned_at'     => now(),
    ]);

    $this->postJson(route('grp.org.chat.agents.whatsapp.messages.send', [$this->organisation->slug, $heldByOther->ulid]), [
        'message_text' => 'Let me check',
    ])->assertForbidden();

    expect($heldByOther->messages()->where('sender_type', ChatSenderTypeEnum::AGENT->value)->count())->toBe(0)
        ->and(fn () => $heldByOther->assignments()->create([
            'meta_channel_id' => $channel->id,
            'chat_agent_id'   => $mine->id,
            'status'          => ChatAssignmentStatusEnum::ACTIVE->value,
            'assigned_by'     => ChatAssignmentAssignedByEnum::AGENT->value,
            'assigned_at'     => now(),
        ]))->toThrow(UniqueConstraintViolationException::class);

    $this->shop->update(['settings' => $shopSettings]);
    $this->organisation->update(['settings' => $organisationSettings]);
});

test('a phone video is converted to an mp4 and sent to WhatsApp as a video, and one still over 16MB is refused', function () {
    $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], [
        'whatsapp' => ['phone_number_id' => '111', 'waba_id' => '222'],
    ])]);
    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], [
        'meta' => ['access_key' => 'token'],
    ])]);

    Http::fake([
        'graph.facebook.com/*/media'    => Http::response(['id' => 'media-video-1']),
        'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.VIDEO']]]),
    ]);

    $converted = tempnam(sys_get_temp_dir(), 'wa-test-').'.mp4';
    file_put_contents($converted, str_repeat('v', 2048));

    $normaliser = \App\Actions\Chat\Whatsapp\NormaliseWhatsappVideo::partialMock();
    $normaliser->shouldReceive('transcode')->once()->andReturn($converted);

    actingAs($this->user);
    makeChatWorker($this->user, $this->shop);
    ChatAgent::where('user_id', $this->user->id)->exists() || StoreChatAgent::make()->handle(['user_id' => $this->user->id]);

    $channel = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $session = MetaChatSession::create([
        'ulid'                   => (string)Str::ulid(),
        'meta_channel_id'        => $channel->id,
        'shop_id'                => $this->shop->id,
        'phone_number'           => '+447903000123',
        'status'                 => ChatSessionStatusEnum::WAITING,
        'language_id'            => 68,
        'priority'               => ChatPriorityEnum::NORMAL,
    ]);
    $session->messages()->create([
        'meta_channel_id' => $channel->id,
        'message_type'    => ChatMessageTypeEnum::TEXT->value,
        'sender_type'     => ChatSenderTypeEnum::GUEST->value,
        'message_text'    => 'Can I see a video of the bowls?',
    ]);

    $this->post(route('grp.org.chat.agents.whatsapp.messages.send', [$this->organisation->slug, $session->ulid]), [
        'message_text' => 'Here it is',
        'video'        => \Illuminate\Http\UploadedFile::fake()->create('IMG_1348.MOV', 11890, 'video/quicktime'),
    ], ['Accept' => 'application/json'])->assertSuccessful();

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/messages')
        && $request['type'] === 'video'
        && $request['video'] === ['id' => 'media-video-1', 'caption' => 'Here it is']);

    $sent = $session->messages()->where('sender_type', ChatSenderTypeEnum::AGENT->value)->latest('id')->first();

    expect($sent->message_type)->toBe(ChatMessageTypeEnum::FILE)
        ->and($sent->metadata['wa_type'])->toBe('video')
        ->and($sent->attachment->name)->toBe('IMG_1348.mp4')
        ->and(file_exists($converted))->toBeFalse();

    $tooBig = tempnam(sys_get_temp_dir(), 'wa-test-').'.mp4';
    file_put_contents($tooBig, '');
    $handle = fopen($tooBig, 'r+');
    ftruncate($handle, 17 * 1024 * 1024);
    fclose($handle);

    $normaliser->shouldReceive('transcode')->once()->andReturn($tooBig);

    $this->post(route('grp.org.chat.agents.whatsapp.messages.send', [$this->organisation->slug, $session->ulid]), [
        'video' => \Illuminate\Http\UploadedFile::fake()->create('long.mov', 40000, 'video/quicktime'),
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('message', __('This video is still over 16MB once compressed, which is the most WhatsApp takes. Send a shorter clip, or send it by email.'));

    expect(file_exists($tooBig))->toBeFalse();
});

test('my chats excludes a whatsapp thread now held by another agent', function () {
    $channel = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);

    $otherUser = User::factory()->create(['group_id' => $this->organisation->group_id]);

    $mine  = ChatAgent::where('user_id', $this->user->id)->first()
        ?? StoreChatAgent::make()->handle(['user_id' => $this->user->id]);
    $other = StoreChatAgent::make()->handle(['user_id' => $otherUser->id]);

    makeChatWorker($this->user, $this->shop);
    makeChatWorker($otherUser, $this->shop);

    $metaChatSession = MetaChatSession::create([
        'ulid'            => (string)Str::ulid(),
        'meta_channel_id' => $channel->id,
        'shop_id'         => $this->shop->id,
        'phone_number'    => '+628444555666',
        'status'          => ChatSessionStatusEnum::ACTIVE,
        'language_id'     => 68,
        'priority'        => ChatPriorityEnum::NORMAL,
    ]);

    // I handled it first, then it was handed over: my row goes stale, theirs is active.
    $metaChatSession->assignments()->create([
        'meta_channel_id' => $channel->id,
        'chat_agent_id'   => $mine->id,
        'status'          => ChatAssignmentStatusEnum::RESOLVED->value,
        'assigned_by'     => ChatAssignmentAssignedByEnum::AGENT->value,
        'assigned_at'     => now()->subDay(),
    ]);
    $metaChatSession->assignments()->create([
        'meta_channel_id' => $channel->id,
        'chat_agent_id'   => $other->id,
        'status'          => ChatAssignmentStatusEnum::ACTIVE->value,
        'assigned_by'     => ChatAssignmentAssignedByEnum::AGENT->value,
        'assigned_at'     => now(),
    ]);

    $filters = [
        'assigned_to_me' => $this->user->id,
        'statuses'       => [ChatSessionStatusEnum::ACTIVE->value],
        'shop_id'        => $this->shop->id,
    ];

    $mineUlids = collect(GetMetaChatSessions::make()->handle($filters)->items())->pluck('ulid');
    $teamUlids = collect(GetMetaChatSessions::make()->handle($filters + ['view_team' => true])->items())->pluck('ulid');

    expect($mineUlids)->not->toContain($metaChatSession->ulid)
        ->and($teamUlids)->toContain($metaChatSession->ulid);
});

test('the whatsapp list follows the position, like the website one, not the retired shop table', function () {
    setPermissionsTeamId($this->user->group_id);

    $channel = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);

    $clerk = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);
    $clerk->assignRole(RolesEnum::getRoleName(RolesEnum::CUSTOMER_SERVICE_CLERK->value, $this->shop));
    ChatAgent::create(['user_id' => $clerk->id, 'max_concurrent_chats' => 10]);

    $unclaimed = MetaChatSession::create([
        'ulid'            => (string) Str::ulid(),
        'meta_channel_id' => $channel->id,
        'shop_id'         => $this->shop->id,
        'phone_number'    => '+628444555777',
        'status'          => ChatSessionStatusEnum::ACTIVE,
        'language_id'     => 68,
        'priority'        => ChatPriorityEnum::NORMAL,
    ]);

    $waiting = collect(GetMetaChatSessions::make()->handle([
        'assigned_to_me' => $clerk->id,
        'statuses'       => [ChatSessionStatusEnum::WAITING->value],
        'shop_id'        => $this->shop->id,
    ])->items())->pluck('ulid');

    expect($waiting)->toContain($unclaimed->ulid);
});

test('a whatsapp number says which country it is from', function (?string $phone, ?string $countryCode) {
    expect(\App\Actions\Helpers\Country\GetCountryCodeFromPhone::run($phone))->toBe($countryCode);
})->with([
    ['+447926412326', 'GB'],
    ['+918979080122', 'IN'],
    ['+12125550100', 'US'],
    ['+421905123456', 'SK'],
    ['+18765550100', 'JM'],
    ['07926412326', null],
    [null, null],
]);

test('a template status webhook is verified by the WhatsApp Business Account it names', function () {
    $channel = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);

    $appSecret = 'test-meta-app-secret';
    $wabaId    = '102290129340398';

    $this->organisation->update([
        'settings' => array_merge($this->organisation->settings ?? [], [
            'meta' => ['app_secret' => $appSecret],
        ]),
    ]);

    $this->shop->update([
        'settings' => array_merge($this->shop->settings ?? [], [
            'whatsapp' => ['waba_id' => $wabaId],
        ]),
    ]);

    $template = MetaMessageTemplate::create([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'meta_channel_id' => $channel->id,
        'template_id'     => '1234567890'.$this->shop->id,
        'name'            => 'webhook_status_template',
        'status'          => 'PENDING',
    ]);

    /* The payload Meta sends for a template verdict: it names the account in entry.id and
       carries no metadata, because a template belongs to the account rather than to any one
       of the numbers under it. */
    $body = json_encode([
        'object' => 'whatsapp_business_account',
        'entry'  => [
            [
                'id'      => $wabaId,
                'changes' => [
                    [
                        'field' => 'message_template_status_update',
                        'value' => [
                            'event'                 => 'APPROVED',
                            'message_template_id'   => $template->template_id,
                            'message_template_name' => $template->name,
                            'reason'                => 'NONE',
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $response = $this->call(
        'POST',
        route('webhooks.whatsapp.handle'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE'              => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256'  => 'sha256='.hash_hmac('sha256', $body, $appSecret),
        ],
        $body
    );

    $response->assertOk();

    expect($template->refresh()->status)->toBe('APPROVED');
});

test('a template status webhook signed with the wrong secret is rejected', function () {
    $wabaId = '102290129340399';

    $this->organisation->update([
        'settings' => array_merge($this->organisation->settings ?? [], [
            'meta' => ['app_secret' => 'test-meta-app-secret'],
        ]),
    ]);

    $this->shop->update([
        'settings' => array_merge($this->shop->settings ?? [], [
            'whatsapp' => ['waba_id' => $wabaId],
        ]),
    ]);

    $body = json_encode([
        'object' => 'whatsapp_business_account',
        'entry'  => [
            [
                'id'      => $wabaId,
                'changes' => [
                    [
                        'field' => 'message_template_status_update',
                        'value' => ['event' => 'APPROVED', 'message_template_id' => '404'],
                    ],
                ],
            ],
        ],
    ]);

    $response = $this->call(
        'POST',
        route('webhooks.whatsapp.handle'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE'             => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'not-the-app-secret'),
        ],
        $body
    );

    $response->assertStatus(401);
});

test('a WhatsApp chat started from a Meta ad keeps the ad it came from', function () {
    Bus::fake();
    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['whatsapp' => ['phone_number_id' => '123']])]);

    $referral = [
        'source_url'    => 'https://fb.me/ad-lavender',
        'source_id'     => '120210000000000',
        'source_type'   => 'ad',
        'headline'      => 'Lavender Oil Gift Set',
        'body'          => 'Wholesale prices for your shop',
        'media_type'    => 'image',
        'image_url'     => 'https://scontent.xx.fbcdn.net/lavender.jpg',
    ];

    \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => '123'],
        'contacts' => [['profile' => ['name' => 'Zubz']]],
        'messages' => [[
            'id'       => 'wamid.ctwa-'.Str::random(8),
            'from'     => '447500000009',
            'type'     => 'text',
            'text'     => ['body' => 'Hello! Can I get more info on this?'],
            'referral' => $referral,
        ]],
    ]);

    $message = \App\Models\Chat\MetaChatMessage::where('meta_message_id', 'like', 'wamid.ctwa-%')->latest('id')->first();

    expect($message->metadata['wa_referral'])->toBe($referral);

    $message->metaChatSession->messages()->forceDelete();
    $message->metaChatSession->forceDelete();
});

test('a WhatsApp chat from a phone shared by two accounts links to the one that buys', function () {
    Bus::fake();
    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['whatsapp' => ['phone_number_id' => '123']])]);

    StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['phone' => '+447500000077']));
    $buyer   = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['phone' => '+447500000077']));
    StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['phone' => '+447500000077']));
    $buyer->update(['last_invoiced_at' => now()->subDays(3)]);

    \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => '123'],
        'contacts' => [['profile' => ['name' => 'Jenny']]],
        'messages' => [[
            'id'   => 'wamid.shared-'.Str::random(8),
            'from' => '447500000077',
            'type' => 'text',
            'text' => ['body' => 'My diffuser stopped working'],
        ]],
    ]);

    $session = MetaChatSession::where('shop_id', $this->shop->id)->where('phone_number', '+447500000077')->latest('id')->first();

    expect($session->customer_id)->toBe($buyer->id);

    $session->messages()->forceDelete();
    $session->forceDelete();
});

test('a WhatsApp reaction from the customer opens the 24 hour window so the agent can answer', function () {
    Bus::fake();
    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastMetaChatReaction::class]);
    $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['whatsapp' => ['phone_number_id' => '123']])]);

    $session = noiseTestWhatsappSession($this->shop, '+447500000481', 'Hello');
    $session->messages()->update(['created_at' => now()->subDays(2)]);
    $session->update(['last_visitor_message_at' => now()->subDays(2)]);
    $template = $session->messages()->create([
        'meta_channel_id' => $session->meta_channel_id,
        'meta_message_id' => 'wamid.template-'.Str::random(8),
        'message_type'    => ChatMessageTypeEnum::TEXT,
        'sender_type'     => ChatSenderTypeEnum::AGENT,
        'message_text'    => 'Please message us back so we can continue the conversation',
    ]);

    expect($session->refresh()->can_send_non_template_message)->toBeFalse();

    \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => '123'],
        'messages' => [[
            'id'       => 'wamid.reaction-'.Str::random(8),
            'from'     => '447500000481',
            'type'     => 'reaction',
            'reaction' => ['message_id' => $template->meta_message_id, 'emoji' => '❤️'],
        ]],
    ]);

    expect($session->refresh()->can_send_non_template_message)->toBeTrue();
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\BroadcastMetaChatReaction::class, fn ($event) => $event->broadcastWith()['can_send_non_template_message'] === true);

    $template->reactions()->delete();
    $session->messages()->forceDelete();
    $session->forceDelete();
});

test('a WhatsApp send Meta could not deliver tells the agent why, live', function () {
    Event::fake([\App\Events\BroadcastMetaChatMessageStatus::class]);

    $session = noiseTestWhatsappSession($this->shop, '+447500000483', 'Hello');
    $message = $session->messages()->create([
        'meta_channel_id' => $session->meta_channel_id,
        'meta_message_id' => 'wamid.undeliverable-'.Str::random(8),
        'message_type'    => ChatMessageTypeEnum::TEXT,
        'sender_type'     => ChatSenderTypeEnum::AGENT,
        'message_text'    => 'We are now back!',
    ]);

    \App\Actions\Chat\Whatsapp\UpdateWhatsappMessageStatus::make()->handle(['statuses' => [[
        'id'        => $message->meta_message_id,
        'status'    => 'failed',
        'timestamp' => (string) now()->timestamp,
        'errors'    => [['code' => 131026, 'title' => 'Message undeliverable', 'message' => 'Message undeliverable']],
    ]]]);

    Event::assertDispatched(\App\Events\BroadcastMetaChatMessageStatus::class, fn ($event) => $event->broadcastWith()['status'] === 'failed'
        && $event->broadcastWith()['error']['code'] === 131026);

    $session->messages()->forceDelete();
    $session->forceDelete();
});

test('the WhatsApp reply window counts down from the customer message and our replies do not extend it', function () {
    $this->freezeSecond();

    $session = noiseTestWhatsappSession($this->shop, '+447500000482', 'The boxes arrived damaged');
    $customerSaidAt = now()->subDay()->addMinute();
    $session->messages()->update(['created_at' => $customerSaidAt]);
    $session->update(['last_visitor_message_at' => $customerSaidAt]);
    $session->messages()->create([
        'meta_channel_id' => $session->meta_channel_id,
        'meta_message_id' => 'wamid.reply-'.Str::random(8),
        'message_type'    => ChatMessageTypeEnum::TEXT,
        'sender_type'     => ChatSenderTypeEnum::AGENT,
        'message_text'    => 'Sorry to hear that',
    ]);

    $session->refresh();
    expect($session->can_send_non_template_message)->toBeTrue()
        ->and($session->whatsapp_window_seconds_left)->toBe(60)
        ->and(\App\Http\Resources\CRM\Livechat\MetaChatSessionListResource::make($session)->resolve()['whatsapp_window_closes_at'])
        ->toBe($customerSaidAt->copy()->addDay()->toIso8601String());

    $this->travel(61)->seconds();

    $session->refresh();
    expect($session->can_send_non_template_message)->toBeFalse()
        ->and($session->whatsapp_window_seconds_left)->toBe(0);

    $session->messages()->forceDelete();
    $session->forceDelete();
});

test('whatsapp calls ring for staff with the calls position but not for chat agents or shop admins', function () {
    setPermissionsTeamId($this->user->group_id);

    $caller = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);
    $caller->assignRole(RolesEnum::getRoleName(RolesEnum::CUSTOMER_SERVICE_CALLER->value, $this->shop));

    $agent = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);
    $agent->assignRole(RolesEnum::getRoleName(RolesEnum::CUSTOMER_SERVICE_CLERK->value, $this->shop));

    $shopAdmin = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);
    $shopAdmin->assignRole(RolesEnum::getRoleName(RolesEnum::SHOP_ADMIN->value, $this->shop));

    expect(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($caller)['customer_service_shops'])->toContain($this->shop->id)
        ->and(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($agent)['customer_service_shops'])->not->toContain($this->shop->id)
        ->and(\App\Actions\SysAdmin\User\UI\GetLoggedUser::run($shopAdmin)['customer_service_shops'])->not->toContain($this->shop->id);
});

test('an agent marks a WhatsApp conversation as unread again', function () {
    $agentUser = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);
    $chatAgent = ChatAgent::create(['user_id' => $agentUser->id, 'max_concurrent_chats' => 5, 'language_id' => 68, 'is_online' => true, 'is_available' => true, 'current_chat_count' => 0]);
    makeChatWorker($agentUser, $this->shop);

    $channel = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $session = MetaChatSession::create([
        'ulid'            => (string) Str::ulid(),
        'meta_channel_id' => $channel->id,
        'shop_id'         => $this->shop->id,
        'phone_number'    => '+4219'.random_int(10000000, 99999999),
        'status'          => ChatSessionStatusEnum::ACTIVE,
        'language_id'     => 68,
        'priority'        => ChatPriorityEnum::NORMAL,
    ]);
    $write = fn (ChatSenderTypeEnum $sender, int $minutesAgo) => $session->messages()->create([
        'meta_channel_id' => $channel->id,
        'message_type'    => ChatMessageTypeEnum::TEXT->value,
        'sender_type'     => $sender->value,
        'message_text'    => 'Message from '.$sender->value,
        'is_read'         => true,
        'read_at'         => now()->subMinutes(2),
        'created_at'      => now()->subMinutes($minutesAgo),
        'updated_at'      => now()->subMinutes($minutesAgo),
    ]);

    $answeredBefore = $write(ChatSenderTypeEnum::GUEST, 40);
    $ourReply       = $write(ChatSenderTypeEnum::AGENT, 30);
    $stillWaiting   = $write(ChatSenderTypeEnum::GUEST, 20);

    $before = GetAgentUnreadMessagesSummary::make()->handle($chatAgent);

    Http::fake();
    Event::fake([\App\Events\BroadcastMetaChatListEvent::class]);
    actingAs($agentUser);

    $this->patchJson(route('grp.org.chat.agents.whatsapp.sessions.unread', [$this->organisation->slug, $session->ulid]))
        ->assertOk()
        ->assertJsonPath('data.unread_count', 1);

    $after = GetAgentUnreadMessagesSummary::make()->handle($chatAgent);

    expect($after['by_channel']['whatsapp']['unassigned'])->toBe($before['by_channel']['whatsapp']['unassigned'] + 1)
        ->and($after['total_unread_count'])->toBe($before['total_unread_count'] + 1)
        ->and($stillWaiting->refresh()->is_read)->toBeFalse()
        ->and($stillWaiting->read_at)->toBeNull()
        ->and($answeredBefore->refresh()->is_read)->toBeTrue()
        ->and($ourReply->refresh()->is_read)->toBeTrue()
        ->and($ourReply->read_at)->not->toBeNull();

    Event::assertDispatched(\App\Events\BroadcastMetaChatListEvent::class, 1);
    Http::assertNothingSent();
});


test('an agent sets and clears a wait for the customer on a WhatsApp conversation', function () {
    $agentUser = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);
    ChatAgent::create(['user_id' => $agentUser->id, 'max_concurrent_chats' => 5, 'language_id' => 68, 'is_online' => true, 'is_available' => true, 'current_chat_count' => 0]);
    makeChatWorker($agentUser, $this->shop);

    $channel = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $session = MetaChatSession::create([
        'ulid'            => (string) Str::ulid(),
        'meta_channel_id' => $channel->id,
        'shop_id'         => $this->shop->id,
        'phone_number'    => '+4219'.random_int(10000000, 99999999),
        'status'          => ChatSessionStatusEnum::ACTIVE,
        'language_id'     => 68,
        'priority'        => ChatPriorityEnum::NORMAL,
    ]);

    \Illuminate\Support\Facades\Queue::fake();
    Http::fake();
    Event::fake([\App\Events\BroadcastMetaChatListEvent::class]);
    actingAs($agentUser);

    $route = route('grp.org.chat.agents.whatsapp.sessions.wait_for_customer', [$this->organisation->slug, $session->ulid]);

    $this->patchJson($route)->assertUnprocessable();

    $this->patchJson($route, ['hours' => 24])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('waiting_until', fn ($until) => $until !== null);

    $this->patchJson($route, ['hours' => null])
        ->assertOk()
        ->assertJsonPath('waiting_until', null);
});

test('a WhatsApp contact who shows only a username gets a conversation and the agent reply goes to their user id', function () {
    Bus::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class, \App\Events\BroadcastWhatsappCallEvent::class]);
    $shopSettings         = $this->shop->settings;
    $organisationSettings = $this->organisation->settings;
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $this->shop->update(['settings' => array_merge($shopSettings ?? [], ['whatsapp' => ['phone_number_id' => '123', 'waba_id' => '222']])]);
    $this->organisation->update(['settings' => array_merge($organisationSettings ?? [], ['meta' => ['access_key' => 'token']])]);

    $whatsappUserId = 'NP.'.random_int(1000000000, 9999999999);
    $inbound        = fn (array $message) => \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => '123'],
        'contacts' => [['profile' => ['name' => 'Nepal Beads', 'username' => 'nepalbeads'], 'user_id' => $whatsappUserId]],
        'messages' => [array_merge(['id' => 'wamid.bsuid-'.Str::random(8), 'type' => 'text', 'text' => ['body' => 'Do you sell beads?']], $message)],
    ]);

    $inbound(['from_user_id' => $whatsappUserId]);
    $inbound(['from_user_id' => $whatsappUserId, 'text' => ['body' => 'Wholesale please']]);

    $session = MetaChatSession::where('whatsapp_user_id', $whatsappUserId)->sole();

    expect($session->phone_number)->toBeNull()
        ->and($session->guest_identifier)->toBe('Nepal Beads')
        ->and($session->messages()->count())->toBe(2);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TO-USERNAME']], 'calls' => [['id' => 'wacid.TO-USERNAME']]])]);
    actingAs($this->user);
    makeChatWorker($this->user, $this->shop);

    $this->postJson(route('grp.org.chat.agents.whatsapp.messages.send', [$this->organisation->slug, $session->ulid]), [
        'message_text' => 'Yes, we do',
    ])->assertSuccessful();

    Http::assertSent(fn (\Illuminate\Http\Client\Request $request) => str_ends_with($request->url(), '/messages')
        && $request['recipient'] === $whatsappUserId
        && !isset($request['to']));

    $found = fn (string $search) => collect(GetMetaChatSessions::make()->handle(['search' => $search, 'shop_id' => $this->shop->id])->items())->pluck('ulid');

    expect($session->refresh()->metadata['whatsapp_username'])->toBe('nepalbeads')
        ->and($found('@NepalBeads'))->toContain($session->ulid)
        ->and($found($whatsappUserId))->toContain($session->ulid);

    $call = \App\Actions\Chat\Whatsapp\Calls\StartWhatsappCall::make()->handle($session, $this->user, 'v=0');

    expect($call['ok'])->toBeTrue()
        ->and((new \App\Events\BroadcastWhatsappCallEvent(\App\Models\Chat\MetaChatCall::findOrFail($call['data']['id'])))->broadcastWith()['caller'])->toBe('Nepal Beads');
    Http::assertSent(fn (\Illuminate\Http\Client\Request $request) => str_ends_with($request->url(), '/calls')
        && $request['recipient'] === $whatsappUserId
        && !isset($request['to']));

    $campaignAudience = \App\Actions\Comms\WhatsappCampaign\GetWhatsappRecipientsQuery::run($this->shop, ['contacted' => true], [])->get();

    expect($campaignAudience->pluck('meta_chat_session_id'))->not->toContain($session->id);

    $inbound(['from' => '9779800000001', 'from_user_id' => $whatsappUserId]);

    expect(MetaChatSession::where('whatsapp_user_id', $whatsappUserId)->sole()->phone_number)->toBe('+9779800000001');

    \App\Models\Chat\MetaChatCall::where('meta_chat_session_id', $session->id)->delete();
    $session->assignments()->delete();
    $session->messages()->forceDelete();
    $session->forceDelete();
    $this->shop->update(['settings' => $shopSettings]);
    $this->organisation->update(['settings' => $organisationSettings]);
});

test('the files of a WhatsApp conversation come back newest first and are closed to staff without chat rights', function () {
    $shopId = $this->shop->id;
    $phone  = fn () => '+628111'.random_int(100000, 999999);

    $session = noiseTestWhatsappSession($this->shop, $phone(), 'hello');
    $other   = noiseTestWhatsappSession($this->shop, $phone(), 'hello');

    $makeMessage = function (MetaChatSession $chatSession, ChatSenderTypeEnum $sender, string $when) {
        return \App\Models\Chat\MetaChatMessage::create([
            'meta_chat_session_id' => $chatSession->id,
            'meta_channel_id'      => $chatSession->meta_channel_id,
            'message_type'         => ChatMessageTypeEnum::FILE,
            'sender_type'          => $sender,
            'message_text'         => 'file',
            'created_at'           => $when,
        ]);
    };

    $older       = $makeMessage($session, ChatSenderTypeEnum::GUEST, now()->subHour());
    $olderMedia  = chatFileOnMessage($older, 'photo.png');
    $older->update(['media_id' => $olderMedia->id]);

    $newer       = $makeMessage($session, ChatSenderTypeEnum::AGENT, now()->subMinutes(10));
    $newerMedia  = chatFileOnMessage($newer, 'quote.pdf', false);
    $newer->update(['media_id' => $newerMedia->id]);

    $stranger      = $makeMessage($other, ChatSenderTypeEnum::GUEST, now());
    $strangerMedia = chatFileOnMessage($stranger, 'elsewhere.png');
    $stranger->update(['media_id' => $strangerMedia->id]);

    $user = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);
    actingAsUserWithOnlyPermissions($user, ["chat.$shopId.view"]);
    $this->actingAs($user, 'sanctum');

    $data = \Pest\Laravel\getJson(route('grp.api.chats.meta.sessions.files', $session->ulid))->assertOk()->json('data');

    expect(array_column($data, 'id'))->toBe([$newerMedia->id, $olderMedia->id])
        ->and($data[0])->toMatchArray(['from' => 'agent', 'is_image' => false, 'file_name' => 'quote.pdf', 'message_id' => $newer->id])
        ->and($data[1])->toMatchArray([
            'from'         => 'customer',
            'is_image'     => true,
            'download_url' => route('grp.api.chats.chat.attachment.download', ['ulid' => $olderMedia->ulid]),
        ])
        ->and($data[1]['thumbnail'])->not->toBeNull();

    actingAsUserWithOnlyPermissions($user, ["products.$shopId.view"]);
    $this->actingAs($user, 'sanctum');
    \Pest\Laravel\getJson(route('grp.api.chats.meta.sessions.files', $session->ulid))->assertForbidden();
    \Pest\Laravel\getJson(route('grp.api.chats.meta.sessions.tickets', $session->ulid))->assertForbidden();
});

test('a binned WhatsApp contact who writes again gets their old conversation back instead of a second one', function () {
    Bus::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    $shopSettings = $this->shop->settings;
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $this->shop->update(['settings' => array_merge($shopSettings ?? [], ['whatsapp' => ['phone_number_id' => '123']])]);

    $digits  = '4475000'.random_int(10000, 99999);
    $inbound = fn (string $text) => \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => '123'],
        'contacts' => [['profile' => ['name' => 'Binned Contact']]],
        'messages' => [['id' => 'wamid.binned-'.Str::random(8), 'from' => $digits, 'type' => 'text', 'text' => ['body' => $text]]],
    ]);

    $inbound('First question');
    $session = MetaChatSession::where('phone_number', '+'.$digits)->sole();
    $session->delete();

    $inbound('Hello again');

    $sessions = MetaChatSession::withTrashed()->where('phone_number', '+'.$digits)->get();

    expect($sessions)->toHaveCount(1)
        ->and($sessions->first()->id)->toBe($session->id)
        ->and($sessions->first()->trashed())->toBeFalse()
        ->and($session->messages()->count())->toBe(2)
        ->and($session->events()->where('event_type', ChatEventTypeEnum::RESTORE)->exists())->toBeTrue();

    $session->events()->delete();
    $session->messages()->forceDelete();
    $session->forceDelete();
    $this->shop->update(['settings' => $shopSettings]);
});

test('two conversations of one WhatsApp contact merge into the open one, and a different contact never does', function () {
    Bus::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    $shopSettings = $this->shop->settings;
    $this->shop->update(['settings' => array_merge($shopSettings ?? [], ['whatsapp' => ['phone_number_id' => '123']])]);

    $digits   = '4475001'.random_int(10000, 99999);
    $open     = noiseTestWhatsappSession($this->shop, '+'.$digits, 'I need help with my order');
    $older    = noiseTestWhatsappSession($this->shop, $digits, 'Earlier question');
    $stranger = noiseTestWhatsappSession($this->shop, '+4475002'.random_int(10000, 99999), 'Someone else');
    $older->delete();

    actingAs($this->user);
    makeChatWorker($this->user, $this->shop);
    $this->actingAs($this->user, 'sanctum');

    $duplicates = \Pest\Laravel\getJson(route('grp.api.chats.meta.sessions.duplicates', $open->ulid))->assertOk()->json();

    expect(array_column($duplicates, 'ulid'))->toBe([$older->ulid])
        ->and($duplicates[0])->toMatchArray(['messages_count' => 1, 'is_binned' => true]);

    \Pest\Laravel\postJson(route('grp.api.chats.meta.sessions.merge', $open->ulid), ['duplicate_ulid' => $stranger->ulid])->assertStatus(422);
    \Pest\Laravel\postJson(route('grp.api.chats.meta.sessions.merge', $open->ulid), ['duplicate_ulid' => $older->ulid])->assertOk();

    $older = MetaChatSession::withTrashed()->findOrFail($older->id);

    expect($open->messages()->count())->toBe(2)
        ->and($older->messages()->count())->toBe(0)
        ->and($older->trashed())->toBeTrue()
        ->and($older->metadata[\App\Actions\Chat\MetaChatSession\MergeMetaChatSessions::MERGED_INTO_KEY])->toBe($open->ulid)
        ->and($open->events()->where('payload->action_type', 'conversation_merged')->exists())->toBeTrue()
        ->and(\Pest\Laravel\getJson(route('grp.api.chats.meta.sessions.duplicates', $open->ulid))->json())->toBe([]);

    \Pest\Laravel\patchJson(route('grp.org.chat.agents.whatsapp.sessions.restore', [$this->organisation->slug, $older->ulid]))->assertStatus(422);

    $open->delete();

    \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => '123'],
        'contacts' => [['profile' => ['name' => 'Merged Contact']]],
        'messages' => [['id' => 'wamid.merged-'.Str::random(8), 'from' => $digits, 'type' => 'text', 'text' => ['body' => 'Still there?']]],
    ]);

    expect(MetaChatSession::find($open->id))->not->toBeNull()
        ->and(MetaChatSession::find($older->id))->toBeNull()
        ->and($open->messages()->count())->toBe(3);

    foreach ([$open, $older, $stranger] as $session) {
        $session->events()->delete();
        $session->messages()->forceDelete();
        $session->forceDelete();
    }
    $this->shop->update(['settings' => $shopSettings]);
});

test('an agent finds the account of a WhatsApp contact by hand and can unlink it again', function () {
    $session = noiseTestWhatsappSession($this->shop, '+4475003'.random_int(10000, 99999), 'Where is my parcel?');

    actingAs($this->user);
    makeChatWorker($this->user, $this->shop);
    $this->actingAs($this->user, 'sanctum');

    $candidates = \Pest\Laravel\getJson(route('grp.api.chats.meta.sessions.customer_candidates', [$session->ulid, 'q' => $this->customer->reference]))
        ->assertOk()->json();

    expect(array_column($candidates, 'id'))->toContain($this->customer->id);

    \Pest\Laravel\putJson(route('grp.api.chats.meta.sessions.customer.link', $session->ulid), ['customer_id' => $this->customer->id])
        ->assertOk()
        ->assertJsonPath('data.customer.id', $this->customer->id);

    expect($session->refresh()->customer_id)->toBe($this->customer->id);

    \Pest\Laravel\deleteJson(route('grp.api.chats.meta.sessions.customer.unlink', $session->ulid))->assertOk();

    expect($session->refresh()->customer_id)->toBeNull()
        ->and($session->suggestion_rejected_at)->not->toBeNull()
        ->and($session->events()->where('payload->action_type', 'customer_unlinked')->exists())->toBeTrue();

    $session->events()->delete();
    $session->messages()->forceDelete();
    $session->forceDelete();
});

test('the history beside a WhatsApp conversation lists the same person on email too, and only for staff with chat on the shop', function () {
    $shopId  = $this->shop->id;
    $email   = 'history-'.Str::lower(Str::random(8)).'@example.com';
    $this->customer->update(['email' => $email]);

    $whatsapp = noiseTestWhatsappSession($this->shop, '+4475004'.random_int(10000, 99999), 'Hi on WhatsApp');
    $whatsapp->update(['customer_id' => $this->customer->id]);

    $emailSession = noiseTestEmailSession($this->shop, $email, 'Order question', 'Hi by email');
    $emailSession->update(['metadata' => array_merge($emailSession->metadata, ['email' => Str::upper($email)])]);

    $user = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);
    actingAsUserWithOnlyPermissions($user, ["chat.$shopId.view"]);
    $this->actingAs($user, 'sanctum');

    $ulids = collect(\Pest\Laravel\getJson(route('grp.api.chats.meta.sessions.history', $whatsapp->ulid))->assertOk()->json('data.sessions'))->pluck('ulid');

    expect($ulids)->toContain($emailSession->ulid)
        ->and($ulids)->not->toContain($whatsapp->ulid);

    $secondEmail = noiseTestEmailSession($this->shop, $email, 'Another question', 'Hi again');
    $secondEmail->update(['metadata' => array_merge($secondEmail->metadata, ['email' => $email]), 'last_visitor_message_at' => now()->subDay()]);
    $paged = fn (int $page) => \Pest\Laravel\getJson(route('grp.api.chats.meta.sessions.history', [$whatsapp->ulid, 'limit' => 1, 'page' => $page]))->assertOk()->json('data');

    expect(array_merge(array_column($paged(1)['sessions'], 'ulid'), array_column($paged(2)['sessions'], 'ulid')))->toBe([$emailSession->ulid, $secondEmail->ulid])
        ->and($paged(1)['pagination']['has_more'])->toBeTrue()
        ->and($paged(2)['pagination']['has_more'])->toBeFalse();

    actingAsUserWithOnlyPermissions($user, ["products.$shopId.view"]);
    $this->actingAs($user, 'sanctum');
    \Pest\Laravel\getJson(route('grp.api.chats.meta.sessions.history', $whatsapp->ulid))->assertForbidden();

    $whatsapp->messages()->forceDelete();
    $whatsapp->forceDelete();
    foreach ([$emailSession, $secondEmail] as $chatSession) {
        $chatSession->messages()->forceDelete();
        $chatSession->forceDelete();
    }
});

test('a WhatsApp account only counts as subscribed when the organisation\'s own Meta app is among its subscribers', function () {
    $this->organisation->update([
        'settings' => array_merge($this->organisation->settings ?? [], [
            'meta' => ['app_id' => '1062209193190372', 'access_key' => 'test-token'],
        ]),
    ]);
    $this->shop->update([
        'settings' => array_merge($this->shop->settings ?? [], [
            'whatsapp' => ['waba_id' => '1680815520097856', 'phone_number_id' => '1332362659970687'],
        ]),
    ]);
    $shop = $this->shop->fresh();

    Http::fake(['graph.facebook.com/*' => Http::sequence()
        ->push(['data' => [['whatsapp_business_api_data' => ['id' => '999', 'name' => 'Old provider']]]])
        ->push(['data' => [
            ['whatsapp_business_api_data' => ['id' => '999', 'name' => 'Old provider']],
            ['whatsapp_business_api_data' => ['id' => '1062209193190372', 'name' => 'Aiku ES']],
        ]])
        ->push(['status' => 'CONNECTED', 'platform_type' => 'CLOUD_API'])]);

    $otherAppOnly = \App\Actions\Chat\Whatsapp\GetWhatsappSubscribedApps::make()->handle($shop);
    expect($otherAppOnly['data']['subscribed'])->toBeFalse()
        ->and($otherAppOnly['data']['apps'])->toBe([['id' => '999', 'name' => 'Old provider']]);

    expect(\App\Actions\Chat\Whatsapp\GetWhatsappSubscribedApps::make()->handle($shop)['data']['subscribed'])->toBeTrue();

    expect(\App\Actions\Chat\Whatsapp\GetWhatsappPhoneNumberStatus::make()->handle($shop)['data']['platform_type'])->toBe('CLOUD_API');
});

/**
 * Puts the test shop on a Coexistence number and hands back the settings it had, so the test can
 * put them back: every later test in the worker shares this shop.
 *
 * @return array<string, mixed>|null
 */
function useCoexistenceNumber(\App\Models\Catalogue\Shop $shop, string $phoneNumberId, string $mode = 'coexistence'): ?array
{
    $original = $shop->settings;

    $shop->update(['settings' => array_merge($shop->settings ?? [], [
        'whatsapp' => ['phone_number_id' => $phoneNumberId, 'waba_id' => 'waba-'.$phoneNumberId, 'mode' => $mode],
    ])]);

    return $original;
}

test('a reply typed on the WhatsApp Business app is filed as a staff reply without the customer message side effects', function () {
    \Illuminate\Support\Facades\Queue::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $phoneNumberId = 'coex-'.Str::random(8);
    $original      = useCoexistenceNumber($this->shop, $phoneNumberId);

    $session = StoreMetaChatSession::run(['shop_id' => $this->shop->id, 'phone_number' => '+447500000188']);
    $session->update(['status' => ChatSessionStatusEnum::CLOSED]);

    $echo = [
        'metadata'       => ['phone_number_id' => $phoneNumberId, 'display_phone_number' => '34678502048'],
        'message_echoes' => [[
            'from'      => '34678502048',
            'to'        => '447500000188',
            'id'        => 'wamid.echo-'.Str::random(8),
            'timestamp' => (string) now()->timestamp,
            'type'      => 'text',
            'text'      => ['body' => 'Your parcel left this morning'],
        ]],
    ];

    \App\Actions\Chat\Whatsapp\StoreWhatsappMessageEcho::make()->handle($echo);
    \App\Actions\Chat\Whatsapp\StoreWhatsappMessageEcho::make()->handle($echo);

    $messages = $session->messages()->get();

    expect($messages)->toHaveCount(1)
        ->and($messages->first()->sender_type)->toBe(ChatSenderTypeEnum::AGENT)
        ->and($messages->first()->message_text)->toBe('Your parcel left this morning')
        ->and($messages->first()->is_read)->toBeTrue()
        ->and($session->fresh()->status)->toBe(ChatSessionStatusEnum::CLOSED)
        ->and($session->fresh()->last_agent_message_at)->not->toBeNull();

    \App\Actions\Chat\ChatSession\SendOutOfHoursReply::assertNotPushed();
    \App\Actions\Chat\ChatSession\FlagUrgentChatRequest::assertNotPushed();
    \App\Actions\Chat\ChatSession\ClassifyChatSessionNoise::assertNotPushed();
    \App\Actions\Chat\ChatSession\SuggestChatSessionCustomer::assertNotPushed();

    $session->messages()->forceDelete();
    $session->forceDelete();
    $this->shop->update(['settings' => $original]);
});

test('a message echo for a Cloud API number is ignored', function () {
    \Illuminate\Support\Facades\Queue::fake();
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $phoneNumberId = 'cloud-'.Str::random(8);
    $original      = useCoexistenceNumber($this->shop, $phoneNumberId, 'cloud_api');
    $waMessageId   = 'wamid.echo-'.Str::random(8);

    \App\Actions\Chat\Whatsapp\StoreWhatsappMessageEcho::make()->handle([
        'metadata'       => ['phone_number_id' => $phoneNumberId],
        'message_echoes' => [['to' => '447500000189', 'id' => $waMessageId, 'type' => 'text', 'text' => ['body' => 'Hi']]],
    ]);

    expect(\App\Models\Chat\MetaChatMessage::where('meta_message_id', $waMessageId)->exists())->toBeFalse();

    $this->shop->update(['settings' => $original]);
});

test('the WhatsApp Business app history is filed as dated, read messages on a closed thread', function () {
    \Illuminate\Support\Facades\Queue::fake();
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $phoneNumberId = 'coex-'.Str::random(8);
    $original      = useCoexistenceNumber($this->shop, $phoneNumberId);
    $sentAt        = now()->subMonths(2)->startOfMinute();

    \App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::make()->handle([
        'metadata' => ['phone_number_id' => $phoneNumberId, 'display_phone_number' => '+34 678 50 20 48'],
        'history'  => [
            ['errors' => [['code' => 2593109, 'title' => 'History sync is turned off by the business from the WhatsApp Business App.']]],
            [
                'metadata' => ['phase' => 1, 'chunk_order' => 1, 'progress' => 100],
                'threads'  => [[
                    'id'       => '447500000190',
                    'messages' => [
                        ['from' => '447500000190', 'id' => 'wamid.hist-'.Str::random(8), 'timestamp' => (string) $sentAt->timestamp, 'type' => 'text', 'text' => ['body' => 'Do you ship to Leeds?'], 'history_context' => ['status' => 'read']],
                        ['from' => '34678502048', 'to' => '447500000190', 'id' => 'wamid.hist-'.Str::random(8), 'timestamp' => (string) $sentAt->copy()->addMinutes(5)->timestamp, 'type' => 'media_placeholder', 'history_context' => ['status' => 'read']],
                    ],
                ]],
            ],
        ],
    ]);

    $session  = MetaChatSession::where('shop_id', $this->shop->id)->where('phone_number', '+447500000190')->latest('id')->first();
    $messages = $session->messages()->orderBy('created_at')->get();

    expect($session->status)->toBe(ChatSessionStatusEnum::CLOSED)
        ->and($messages)->toHaveCount(2)
        ->and($messages[0]->sender_type)->toBe(ChatSenderTypeEnum::GUEST)
        ->and($messages[0]->created_at->timestamp)->toBe($sentAt->timestamp)
        ->and($messages[1]->sender_type)->toBe(ChatSenderTypeEnum::AGENT)
        ->and($messages[1]->message_text)->not->toBeEmpty()
        ->and($messages->every(fn ($message) => $message->is_read))->toBeTrue()
        ->and($session->last_visitor_message_at->timestamp)->toBe($sentAt->timestamp);

    \App\Actions\Chat\ChatSession\SendOutOfHoursReply::assertNotPushed();

    $session->messages()->forceDelete();
    $session->forceDelete();
    $this->shop->update(['settings' => $original]);
});

/**
 * Builds a wamid the way Meta encodes it: the phone number on the far side, then the message key.
 * The live copy of a message and its history copy differ only in that phone number.
 */
function fakeWamid(string $phone, string $key): string
{
    return 'wamid.'.base64_encode("\x1c\x18".chr(strlen($phone)).$phone."\x15\x02\x00\x11\x18".chr(strlen($key)).$key."\x00");
}

test('a WhatsApp message key is read from the wamid and is the same for the live and history copies', function () {
    $live    = 'wamid.HBgNNjI4MTk1MzkyNzUyMxUCABEYFENFRkJENDMxNzQyRjFGQjM2M0VCAA==';
    $history = 'wamid.HBgNNjI4MjI2NDc5OTc5MhUCABEYFENFRkJENDMxNzQyRjFGQjM2M0VCAA==';
    $echo    = 'wamid.HBgTSUQuMTE5OTIzNzU3NjExMDI4NRUUABEYIEE1MjQzMDIzNDAzQUY1MUUyODdEMEY2OEE2MDE1QzcyAA==';

    expect(\App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::waMessageKey($live))->toBe('CEFBD431742F1FB363EB')
        ->and(\App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::waMessageKey($history))->toBe('CEFBD431742F1FB363EB')
        ->and(\App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::waMessageKey($echo))->toBe('A5243023403AF51E287D0F68A6015C72')
        ->and(\App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::waMessageKey('wamid.hist-abc'))->toBeNull()
        ->and(\App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::waMessageKey(null))->toBeNull();
});

test('the WhatsApp Business app history skips messages already in the conversation and is imported once when Meta resends it', function () {
    \Illuminate\Support\Facades\Queue::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $phoneNumberId = 'coex-'.Str::random(8);
    $original      = useCoexistenceNumber($this->shop, $phoneNumberId);
    $customer      = '4475000001'.random_int(10, 99);
    $business      = '34678502048';
    $sentAt        = now()->subMinutes(30)->startOfMinute();

    $session = StoreMetaChatSession::run(['shop_id' => $this->shop->id, 'phone_number' => '+'.$customer]);

    $greetingKey = strtoupper(Str::random(20));
    \App\Actions\Chat\MetaChatSession\StoreMetaChatMessage::run($session, [
        'meta_message_id' => fakeWamid($customer, $greetingKey),
        'message_type'    => ChatMessageTypeEnum::TEXT,
        'sender_type'     => ChatSenderTypeEnum::SYSTEM,
        'message_text'    => 'Thank you for your message',
        'created_at'      => $sentAt,
    ]);

    $echoKey = strtoupper(Str::random(32));
    \App\Actions\Chat\Whatsapp\StoreWhatsappMessageEcho::make()->handle([
        'metadata'       => ['phone_number_id' => $phoneNumberId, 'display_phone_number' => $business],
        'message_echoes' => [['from' => $business, 'to' => $customer, 'id' => fakeWamid('ID.1199237576110285', $echoKey), 'timestamp' => (string) $sentAt->timestamp, 'type' => 'text', 'text' => ['body' => 'Hello']]],
    ]);

    \App\Actions\Chat\MetaChatSession\StoreMetaChatMessage::run($session, [
        'meta_message_id' => 'wamid.live-'.Str::random(8),
        'message_type'    => ChatMessageTypeEnum::TEXT,
        'sender_type'     => ChatSenderTypeEnum::AGENT,
        'message_text'    => 'hello this is a reply from aiku',
        'created_at'      => $sentAt->copy()->addMinutes(2),
    ]);

    $history = [
        'metadata' => ['phone_number_id' => $phoneNumberId, 'display_phone_number' => $business],
        'history'  => [[
            'threads' => [[
                'id'       => $customer,
                'messages' => [
                    ['from' => $business, 'to' => $customer, 'id' => fakeWamid($business, $greetingKey), 'timestamp' => (string) $sentAt->copy()->addSecond()->timestamp, 'type' => 'text', 'text' => ['body' => 'Thank you for your message']],
                    ['from' => $business, 'to' => $customer, 'id' => fakeWamid($business, $echoKey), 'timestamp' => (string) $sentAt->copy()->subSeconds(2)->timestamp, 'type' => 'text', 'text' => ['body' => 'Hello']],
                    ['from' => $business, 'to' => $customer, 'id' => 'wamid.hist-'.Str::random(8), 'timestamp' => (string) $sentAt->copy()->addMinutes(2)->addSeconds(2)->timestamp, 'type' => 'text', 'text' => ['body' => 'hello this is a reply from aiku']],
                    ['from' => $customer, 'id' => fakeWamid($customer, strtoupper(Str::random(32))), 'timestamp' => (string) $sentAt->copy()->addMinutes(5)->timestamp, 'type' => 'text', 'text' => ['body' => 'Hello']],
                ],
            ]],
        ]],
    ];

    \App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::make()->handle($history);
    \App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::make()->handle($history);

    $messages = $session->messages()->orderBy('created_at')->get();
    $imported = $messages->filter(fn ($message) => Arr::get($message->metadata, 'source') === 'whatsapp_business_app_history');

    expect($messages)->toHaveCount(4)
        ->and($imported)->toHaveCount(1)
        ->and($imported->first()->sender_type)->toBe(ChatSenderTypeEnum::GUEST)
        ->and($imported->first()->message_text)->toBe('Hello');

    $session->messages()->forceDelete();
    $session->forceDelete();
    $this->shop->update(['settings' => $original]);
});

test('WhatsApp history types that carry no text are imported with words, and an edit changes the message it edits', function () {
    \Illuminate\Support\Facades\Queue::fake();
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $phoneNumberId = 'coex-'.Str::random(8);
    $original      = useCoexistenceNumber($this->shop, $phoneNumberId);
    $customer      = '4475000002'.random_int(10, 99);
    $business      = '34678502048';
    $sentAt        = now()->subMonth()->startOfMinute();
    $editedId      = fakeWamid($business, strtoupper(Str::random(32)));
    $orphanEditOf  = fakeWamid($business, strtoupper(Str::random(32)));

    $message = fn (int $minutes, array $fields) => array_merge([
        'from'      => $customer,
        'id'        => fakeWamid($customer, strtoupper(Str::random(32))),
        'timestamp' => (string) $sentAt->copy()->addMinutes($minutes)->timestamp,
    ], $fields);

    $history = fn (array $messages) => [
        'metadata' => ['phone_number_id' => $phoneNumberId, 'display_phone_number' => $business],
        'history'  => [['threads' => [['id' => $customer, 'messages' => $messages]]]],
    ];

    \App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::make()->handle($history([
        $message(1, ['type' => 'errors', 'errors' => [['code' => 131051, 'title' => 'Message type unknown']]]),
        $message(2, ['from' => $business, 'to' => $customer, 'type' => 'interactive', 'interactive' => ['type' => 'product', 'product' => ['title' => 'TERPAL KOLAM']]]),
        $message(3, ['from' => $business, 'to' => $customer, 'id' => $editedId, 'type' => 'text', 'text' => ['body' => 'Halo, bisa buat janji?']]),
        $message(4, ['from' => $business, 'to' => $customer, 'type' => 'edit', 'edit' => ['original_message_id' => $editedId, 'message' => ['type' => 'text', 'text' => ['body' => 'Halo, bisa buat janji hari ini?']]]]),
        $message(5, ['from' => $business, 'to' => $customer, 'type' => 'edit', 'edit' => ['original_message_id' => $orphanEditOf, 'message' => ['type' => 'text', 'text' => ['body' => 'Edited later']]]]),
    ]));

    \App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::make()->handle($history([
        $message(0, ['from' => $business, 'to' => $customer, 'id' => $orphanEditOf, 'type' => 'text', 'text' => ['body' => 'Edited before']]),
    ]));

    $session  = MetaChatSession::where('shop_id', $this->shop->id)->where('phone_number', '+'.$customer)->latest('id')->first();
    $messages = $session->messages()->orderBy('created_at')->get();

    expect($messages->pluck('message_text')->all())->toBe([
        'Unsupported message',
        'TERPAL KOLAM',
        'Halo, bisa buat janji hari ini?',
        'Edited later',
    ])
        ->and($messages->every(fn ($message) => filled($message->message_text)))->toBeTrue();

    $session->messages()->forceDelete();
    $session->forceDelete();
    $this->shop->update(['settings' => $original]);
});

test('repairing WhatsApp history removes the copies of messages already in the conversation and fills the empty ones', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $phoneNumberId = 'coex-'.Str::random(8);
    $original      = useCoexistenceNumber($this->shop, $phoneNumberId);
    $customer      = '4475000003'.random_int(10, 99);
    $business      = '34678502048';
    $sentAt        = now()->subDay()->startOfMinute();
    $key           = strtoupper(Str::random(20));
    $history       = ['source' => 'whatsapp_business_app_history'];

    $session = StoreMetaChatSession::run(['shop_id' => $this->shop->id, 'phone_number' => '+'.$customer]);
    $store   = fn (array $fields) => \App\Actions\Chat\MetaChatSession\StoreMetaChatMessage::run($session, array_merge([
        'message_type' => ChatMessageTypeEnum::TEXT,
        'sender_type'  => ChatSenderTypeEnum::AGENT,
        'created_at'   => $sentAt,
    ], $fields));

    $live       = $store(['meta_message_id' => fakeWamid($customer, $key), 'message_text' => 'hello chat from aiku']);
    $copy       = $store(['meta_message_id' => fakeWamid($business, $key), 'message_text' => 'hello chat from aiku', 'metadata' => $history + ['wa_type' => 'text']]);
    $empty      = $store(['meta_message_id' => 'wamid.hist-'.Str::random(8), 'sender_type' => ChatSenderTypeEnum::GUEST, 'message_text' => null, 'created_at' => $sentAt->copy()->subHour(), 'metadata' => $history + ['wa_type' => 'errors', 'wa_payload' => [['code' => 131051]]]]);
    $genuine    = $store(['meta_message_id' => 'wamid.hist-'.Str::random(8), 'sender_type' => ChatSenderTypeEnum::GUEST, 'message_text' => 'hello chat from aiku', 'created_at' => $sentAt->copy()->subHours(2), 'metadata' => $history + ['wa_type' => 'text']]);

    $dryRun = \App\Actions\Chat\Whatsapp\RepairWhatsappChatHistory::make()->handle($this->shop, true);

    expect($dryRun['duplicates'])->toBe([$copy->id])
        ->and($dryRun['texts'])->toBe([$empty->id])
        ->and($copy->fresh()->trashed())->toBeFalse()
        ->and($empty->fresh()->message_text)->toBeNull();

    \App\Actions\Chat\Whatsapp\RepairWhatsappChatHistory::make()->handle($this->shop);

    expect($copy->fresh()->trashed())->toBeTrue()
        ->and($live->fresh()->trashed())->toBeFalse()
        ->and($genuine->fresh()->trashed())->toBeFalse()
        ->and($empty->fresh()->message_text)->toBe('Unsupported message');

    $session->messages()->withTrashed()->forceDelete();
    $session->forceDelete();
    $this->shop->update(['settings' => $original]);
});

test('the webhook routes echoes and history to their jobs and still skips fields Aiku does not use', function () {
    \Illuminate\Support\Facades\Queue::fake();

    \App\Actions\Chat\Whatsapp\HandleWhatsappWebhook::make()->handle(['entry' => [['changes' => [
        ['field' => 'smb_message_echoes', 'value' => ['message_echoes' => [['id' => 'x']]]],
        ['field' => 'history', 'value' => ['history' => []]],
        ['field' => 'smb_app_state_sync', 'value' => ['state_sync' => []]],
    ]]]]);

    \App\Actions\Chat\Whatsapp\StoreWhatsappMessageEcho::assertPushed(1);
    \App\Actions\Chat\Whatsapp\ImportWhatsappChatHistory::assertPushed(1);
    // Both jobs extend the inbound one, so these two are the only inbound jobs: smb_app_state_sync started none.
    \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::assertPushed(2);
});

test('WhatsApp calls stay on the phone for a Coexistence number', function () {
    Event::fake([\App\Events\BroadcastWhatsappCallEvent::class]);
    Http::fake();
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $phoneNumberId = 'coex-'.Str::random(8);
    $original      = useCoexistenceNumber($this->shop, $phoneNumberId);
    $waCallId      = 'wacid.'.Str::random(8);

    \App\Actions\Chat\Whatsapp\Calls\HandleWhatsappCallEvent::make()->handle([
        'metadata' => ['phone_number_id' => $phoneNumberId],
        'calls'    => [['id' => $waCallId, 'event' => 'connect', 'direction' => 'USER_INITIATED', 'from' => '447500000191']],
    ]);

    $session = StoreMetaChatSession::run(['shop_id' => $this->shop->id, 'phone_number' => '+447500000191']);
    $started = \App\Actions\Chat\Whatsapp\Calls\StartWhatsappCall::make()->handle($session->fresh(), $this->user, 'v=0');

    expect(\App\Models\Chat\MetaChatCall::where('wa_call_id', $waCallId)->exists())->toBeFalse()
        ->and($started['ok'])->toBeFalse()
        ->and($started['code'])->toBe(422);

    Http::assertNothingSent();

    $session->forceDelete();
    $this->shop->update(['settings' => $original]);
});

test('Embedded Signup connects a WhatsApp Business app number as Coexistence with its own token and never registers it', function () {
    $originalOrganisation = $this->organisation->settings;
    $originalShop         = $this->shop->settings;
    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], [
        'meta' => ['app_id' => '1062209193190372', 'app_secret' => 'secret', 'access_key' => 'org-token'],
    ])]);

    Http::fake([
        'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'business-token']),
        'graph.facebook.com/*/subscribed_apps'     => Http::response(['success' => true]),
        'graph.facebook.com/*/smb_app_data'        => Http::response(['messaging_product' => 'whatsapp', 'request_id' => 'req-1']),
        'graph.facebook.com/*'                     => Http::response(['display_phone_number' => '+34 678 50 20 48', 'is_on_biz_app' => true, 'status' => 'CONNECTED']),
    ]);

    $result = \App\Actions\Chat\Whatsapp\ConnectWhatsappEmbeddedSignup::make()->handle($this->shop->fresh(), [
        'code'            => 'signup-code',
        'waba_id'         => '7770001',
        'phone_number_id' => '7770002',
    ]);

    $whatsapp = $this->shop->fresh()->settings['whatsapp'];

    expect($result['ok'])->toBeTrue()
        ->and($whatsapp['mode'])->toBe('coexistence')
        ->and($whatsapp['phone_number_id'])->toBe('7770002')
        ->and($whatsapp['phone_number'])->toBe('+34678502048')
        ->and($whatsapp['access_token'])->toBe('business-token')
        ->and($whatsapp['coexistence_sync'])->toEqualCanonicalizing(['smb_app_state_sync' => 'req-1', 'history' => 'req-1']);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/7770001/subscribed_apps') && $request->hasHeader('Authorization', 'Bearer business-token'));
    Http::assertSent(fn ($request) => str_contains($request->url(), '/7770002/smb_app_data') && $request['sync_type'] === 'history');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/register'));

    $this->shop->update(['settings' => $originalShop]);
    $this->organisation->update(['settings' => $originalOrganisation]);
});

test('a reply typed on the WhatsApp Business app to a new contact starts a closed thread, not a waiting one', function () {
    \Illuminate\Support\Facades\Queue::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $phoneNumberId = 'coex-'.Str::random(8);
    $original      = useCoexistenceNumber($this->shop, $phoneNumberId);

    \App\Actions\Chat\Whatsapp\StoreWhatsappMessageEcho::make()->handle([
        'metadata'       => ['phone_number_id' => $phoneNumberId],
        'message_echoes' => [['to' => '447500000192', 'id' => 'wamid.echo-'.Str::random(8), 'type' => 'text', 'text' => ['body' => 'Hello from the shop']]],
    ]);

    $session = MetaChatSession::where('shop_id', $this->shop->id)->where('phone_number', '+447500000192')->latest('id')->first();

    expect($session->status)->toBe(ChatSessionStatusEnum::CLOSED)
        ->and($session->messages()->count())->toBe(1);

    $session->messages()->forceDelete();
    $session->forceDelete();
    $this->shop->update(['settings' => $original]);
});

test('typing a different Phone Number ID by hand drops the mode and token an Embedded Signup left', function () {
    $original = useCoexistenceNumber($this->shop, 'coex-'.Str::random(8));
    $this->shop->update(['settings' => array_merge($this->shop->settings, [
        'whatsapp' => array_merge($this->shop->settings['whatsapp'], ['access_token' => 'business-token']),
    ])]);

    $shop = \App\Actions\Catalogue\Shop\UpdateShop::make()->action($this->shop->fresh(), ['whatsapp_phone_number_id' => '8880001']);

    expect(Arr::get($shop->fresh()->settings, 'whatsapp.phone_number_id'))->toBe('8880001')
        ->and(Arr::get($shop->fresh()->settings, 'whatsapp.mode'))->toBeNull()
        ->and(Arr::get($shop->fresh()->settings, 'whatsapp.access_token'))->toBeNull();

    $this->shop->update(['settings' => $original]);
});

test('an agent starts a chat on the main phone or the WhatsApp marketing phone of a customer', function () {
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $customer->update(['phone' => '+447500000301', 'marketing_whatsapp_phone' => '+447500000302']);

    $main = StoreMetaChatSession::run(['shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'phone_source' => StoreMetaChatSession::PHONE_SOURCE_MAIN]);
    $whatsapp = StoreMetaChatSession::run(['shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'phone_source' => StoreMetaChatSession::PHONE_SOURCE_MARKETING_WHATSAPP]);
    $default = StoreMetaChatSession::run(['shop_id' => $this->shop->id, 'customer_id' => $customer->id]);

    expect($main->phone_number)->toBe('+447500000301')
        ->and($whatsapp->phone_number)->toBe('+447500000302')
        ->and($whatsapp->customer_id)->toBe($customer->id)
        ->and($whatsapp->id)->not->toBe($main->id)
        ->and($default->id)->toBe($main->id);
});

test('an agent can start a chat with a customer who only has a WhatsApp marketing phone', function () {
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $customer->update(['phone' => null, 'marketing_whatsapp_phone' => '+447500000303']);

    $session = StoreMetaChatSession::run(['shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'phone_source' => StoreMetaChatSession::PHONE_SOURCE_MAIN]);

    expect($session->phone_number)->toBe('+447500000303')
        ->and($session->customer_id)->toBe($customer->id);
});

function whatsappStopTestInbound(\App\Models\Catalogue\Shop $shop, string $phoneNumberId, string $digits, string $text): void
{
    \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => $phoneNumberId],
        'contacts' => [['profile' => ['name' => 'Stop Contact']]],
        'messages' => [['id' => 'wamid.stop-'.Str::random(10), 'from' => $digits, 'type' => 'text', 'text' => ['body' => $text]]],
    ]);
}

function whatsappStopTestNumber(\App\Models\Catalogue\Shop $shop): ?array
{
    $original = $shop->settings;
    $shop->update(['settings' => array_merge($original ?? [], ['whatsapp' => ['phone_number_id' => 'stop-'.Str::random(8)]])]);

    return $original;
}

function whatsappStopTestSubscriber(\App\Models\Catalogue\Shop $shop, array $phones): Customer
{
    $customer = StoreCustomer::make()->action($shop, Customer::factory()->definition());
    $customer->update($phones);
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($customer->comms, ['is_subscribed_to_whatsapp_newsletter' => true]);

    return $customer->fresh();
}

test('replying STOP from the WhatsApp marketing phone unsubscribes the customer from WhatsApp marketing', function () {
    Bus::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $original = whatsappStopTestNumber($this->shop);

    $digits   = '4475003'.random_int(10000, 99999);
    $customer = whatsappStopTestSubscriber($this->shop, ['phone' => '+447500000401', 'marketing_whatsapp_phone' => '+'.$digits]);

    whatsappStopTestInbound($this->shop, $this->shop->settings['whatsapp']['phone_number_id'], $digits, ' stop ');

    $comms = $customer->comms->fresh();

    expect($comms->is_subscribed_to_whatsapp_newsletter)->toBeFalse()
        ->and($comms->whatsapp_newsletter_unsubscribed_at)->not->toBeNull()
        ->and($comms->whatsapp_newsletter_unsubscribed_origin_type)->toBe('MetaChatSession')
        ->and(\App\Models\Comms\WhatsappSubscriber::where('parent_type', 'Customer')->where('parent_id', $customer->id)->exists())->toBeFalse()
        ->and(MetaChatSession::where('phone_number', '+'.$digits)->sole()->messages()->count())->toBe(1);

    $this->shop->update(['settings' => $original]);
});

test('replying STOP from the main phone unsubscribes a customer without a WhatsApp marketing phone', function () {
    Bus::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $original = whatsappStopTestNumber($this->shop);

    $digits   = '4475004'.random_int(10000, 99999);
    $customer = whatsappStopTestSubscriber($this->shop, ['phone' => '+'.$digits, 'marketing_whatsapp_phone' => null]);

    whatsappStopTestInbound($this->shop, $this->shop->settings['whatsapp']['phone_number_id'], $digits, 'UNSUBSCRIBE');

    expect($customer->comms->fresh()->is_subscribed_to_whatsapp_newsletter)->toBeFalse();

    $this->shop->update(['settings' => $original]);
});

test('a message that only mentions stop does not unsubscribe, and the main phone of a customer with a WhatsApp marketing phone is ignored', function () {
    Bus::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $original = whatsappStopTestNumber($this->shop);

    $mainDigits = '4475005'.random_int(10000, 99999);
    $customer   = whatsappStopTestSubscriber($this->shop, ['phone' => '+'.$mainDigits, 'marketing_whatsapp_phone' => '+4475006'.random_int(10000, 99999)]);

    whatsappStopTestInbound($this->shop, $this->shop->settings['whatsapp']['phone_number_id'], $mainDigits, 'Please do not stop my order');
    expect($customer->comms->fresh()->is_subscribed_to_whatsapp_newsletter)->toBeTrue();

    MetaChatSession::where('phone_number', '+'.$mainDigits)->update(['customer_id' => null]);
    whatsappStopTestInbound($this->shop, $this->shop->settings['whatsapp']['phone_number_id'], $mainDigits, 'STOP');
    expect($customer->comms->fresh()->is_subscribed_to_whatsapp_newsletter)->toBeTrue();

    $this->shop->update(['settings' => $original]);
});

test('the STOP keywords are matched as the whole message only', function () {
    expect(\App\Actions\Comms\WhatsappSubscriber\UnsubscribeWhatsappNumberFromMarketing::isStopRequest('Stop!'))->toBeTrue()
        ->and(\App\Actions\Comms\WhatsappSubscriber\UnsubscribeWhatsappNumberFromMarketing::isStopRequest('stop promotions'))->toBeTrue()
        ->and(\App\Actions\Comms\WhatsappSubscriber\UnsubscribeWhatsappNumberFromMarketing::isStopRequest('stop it please'))->toBeFalse()
        ->and(\App\Actions\Comms\WhatsappSubscriber\UnsubscribeWhatsappNumberFromMarketing::isStopRequest(null))->toBeFalse();
});

test('a filtered WhatsApp campaign keeps customers with a WhatsApp marketing phone, an account phone or both, and drops those with neither', function () {
    $marketingOnly = whatsappStopTestSubscriber($this->shop, ['phone' => null, 'marketing_whatsapp_phone' => '+4475007'.random_int(10000, 99999)]);
    $accountOnly   = whatsappStopTestSubscriber($this->shop, ['phone' => '+4475008'.random_int(10000, 99999), 'marketing_whatsapp_phone' => null]);
    $bothPhones    = whatsappStopTestSubscriber($this->shop, ['phone' => '+4475009'.random_int(10000, 99999), 'marketing_whatsapp_phone' => '+4475010'.random_int(10000, 99999)]);
    $noPhone       = whatsappStopTestSubscriber($this->shop, ['phone' => null, 'marketing_whatsapp_phone' => null]);

    $filters = ['registered_never_ordered' => ['value' => true]];

    $filteredCustomerIds = \App\Actions\Comms\WhatsappCampaign\GetWhatsappCustomersQueryByRecipe::run($this->shop->id, $filters)
        ->pluck('customers.id');

    $audience = \App\Actions\Comms\WhatsappCampaign\GetWhatsappRecipientsQuery::run($this->shop, ['subscriber' => true], $filters)
        ->get()
        ->keyBy('customer_id');

    expect($filteredCustomerIds)->toContain($marketingOnly->id, $accountOnly->id, $bothPhones->id)
        ->and($filteredCustomerIds)->not->toContain($noPhone->id)
        ->and($audience->get($marketingOnly->id)?->phone_number)->toBe($marketingOnly->marketing_whatsapp_phone)
        ->and($audience->get($accountOnly->id)?->phone_number)->toBe($accountOnly->phone)
        ->and($audience->get($bothPhones->id)?->phone_number)->toBe($bothPhones->marketing_whatsapp_phone)
        ->and($audience->has($noPhone->id))->toBeFalse();
});

function whatsappOutboxTestSetup(
    \App\Models\Catalogue\Shop $shop,
    string $category = 'UTILITY',
    \App\Enums\Comms\Outbox\OutboxCodeEnum $code = \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_CONFIRMATION,
    string $body = 'Hi {{1}}, we have your order {{2}}.',
    array $tags = ['Customer Name', 'Order Number']
): array {
    $channel = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);

    $shop->update(['settings' => array_merge($shop->settings ?? [], [
        'whatsapp' => ['phone_number_id' => 'notify-'.Str::random(8), 'access_token' => 'notify-token'],
    ])]);

    \App\Actions\Comms\WhatsappOutbox\SeedShopWhatsappOutboxes::run($shop);

    $template = MetaMessageTemplate::create([
        'group_id'        => $shop->group_id,
        'organisation_id' => $shop->organisation_id,
        'shop_id'         => $shop->id,
        'meta_channel_id' => $channel->id,
        'template_id'     => 'notify-'.Str::random(10),
        'name'            => 'order_confirmation_'.Str::lower(Str::random(6)),
        'language'        => 'en_GB',
        'status'          => 'APPROVED',
        'category'        => $category,
        'data'            => [
            'components' => [['type' => 'BODY', 'text' => $body]],
            'merge_tags' => ['body' => $tags],
        ],
    ]);

    $whatsappOutbox = $shop->whatsappOutboxes()->where('code', $code->value)->firstOrFail();
    $whatsappOutbox->update([
        'state'                    => \App\Enums\Comms\Outbox\OutboxStateEnum::ACTIVE,
        'meta_message_template_id' => $template->id,
        'last_sent_at'             => null,
    ]);

    $customer = StoreCustomer::make()->action($shop, Customer::factory()->definition());
    $customer->update(['phone' => null, 'marketing_whatsapp_phone' => '+4475011'.random_int(10000, 99999)]);

    return [$whatsappOutbox->refresh(), $template, $customer->fresh()];
}

test('an order confirmation goes out on WhatsApp from its own WhatsApp outbox, whatever the email outbox state, only to customers who opted in', function () {
    [, , $shop] = createOwnShop('whatsapp-outboxes');
    [$whatsappOutbox, $template, $customer] = whatsappOutboxTestSetup($shop);
    [, $product] = createProduct($shop);
    $order = createOrder($customer, $product);

    $shop->outboxes()->where('code', \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_CONFIRMATION->value)
        ->update(['state' => \App\Enums\Comms\Outbox\OutboxStateEnum::SUSPENDED->value]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.NOTIFY']]])]);

    $notOptedIn = \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::run($customer, \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_CONFIRMATION, $order);

    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($customer->comms, ['is_subscribed_to_whatsapp_notifications' => true]);

    $message = \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::run($customer->fresh(), \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_CONFIRMATION, $order);

    expect($notOptedIn)->toBeNull()
        ->and($customer->comms->fresh()->whatsapp_notifications_subscribed_at)->not->toBeNull()
        ->and($message)->not->toBeNull()
        ->and($message->sender_type)->toBe(ChatSenderTypeEnum::SYSTEM_NOTIFICATION)
        ->and($message->whatsapp_outbox_id)->toBe($whatsappOutbox->id)
        ->and($message->message_text)->toContain($order->reference)
        ->and($whatsappOutbox->fresh()->last_sent_at)->not->toBeNull();

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/messages')
        && Arr::get($request->data(), 'template.name') === $template->name
        && Arr::get($request->data(), 'to') === ltrim($customer->marketing_whatsapp_phone, '+')
        && Arr::get($request->data(), 'template.components.0.parameters.1.text') === $order->reference);
});

test('a WhatsApp customer notification whose template variables are not mapped is kept as failed and never reaches Meta', function () {
    [, , $shop] = createOwnShop('whatsapp-outboxes');
    [$whatsappOutbox, $template, $customer] = whatsappOutboxTestSetup($shop, tags: []);
    [, $product] = createProduct($shop);
    $order = createOrder($customer, $product);
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($customer->comms, ['is_subscribed_to_whatsapp_notifications' => true]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.UNMAPPED']]])]);

    $message = \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::run($customer->fresh(), \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_CONFIRMATION, $order);

    expect($message)->not->toBeNull()
        ->and($message->state)->toBe(\App\Enums\CRM\Livechat\ChatMessageStateEnum::FAILED)
        ->and(Arr::get($message->metadata, 'wa_error.message'))->toBe($template->name.' has 2 variables but 0 are set up. Map every variable on the template page.')
        ->and($whatsappOutbox->fresh()->last_sent_at)->toBeNull();

    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/messages'));
});

test('a WhatsApp customer notification sends a dash for a variable Aiku cannot fill', function () {
    [, , $shop] = createOwnShop('whatsapp-outboxes');
    [, $template, $customer] = whatsappOutboxTestSetup($shop, body: 'Hi {{1}} from {{2}}.', tags: ['Customer Name', 'Customer Company']);
    $customer->update(['company_name' => null]);
    [, $product] = createProduct($shop);
    $order = createOrder($customer, $product);
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($customer->comms, ['is_subscribed_to_whatsapp_notifications' => true]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.DASH']]])]);

    $message = \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::run($customer->fresh(), \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_CONFIRMATION, $order);

    expect($message)->not->toBeNull()
        ->and($message->state)->toBe(\App\Enums\CRM\Livechat\ChatMessageStateEnum::SENT)
        ->and($message->message_text)->toEndWith(' from -.');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/messages')
        && Arr::get($request->data(), 'template.name') === $template->name
        && Arr::get($request->data(), 'template.components.0.parameters.1.text') === '-');
});

test('a WhatsApp customer notification is never sent from a local environment', function () {
    [, , $shop] = createOwnShop('whatsapp-outboxes');
    [$whatsappOutbox, , $customer] = whatsappOutboxTestSetup($shop);
    [, $product] = createProduct($shop);
    $order = createOrder($customer, $product);
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($customer->comms, ['is_subscribed_to_whatsapp_notifications' => true]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.LOCAL']]])]);

    $originalEnvironment = app()['env'];
    app()['env'] = 'local';

    try {
        $message = \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::run($customer->fresh(), \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_CONFIRMATION, $order);
    } finally {
        app()['env'] = $originalEnvironment;
    }

    expect($message)->toBeNull()
        ->and($whatsappOutbox->fresh()->last_sent_at)->toBeNull();

    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/messages'));
});

test('an agent chat message and a chat greeting are never sent to WhatsApp from a local environment', function () {
    [, , $shop] = createOwnShop('whatsapp-local-chat');
    [, $outboxTemplate, $customer] = whatsappOutboxTestSetup($shop, body: 'Hi {{1}}.', tags: ['Customer Name']);

    $freeTemplate = $outboxTemplate->replicate()->fill([
        'template_id' => 'free-'.Str::random(10),
        'name'        => 'free_template_'.Str::lower(Str::random(6)),
    ]);
    $freeTemplate->save();

    $agent   = ChatAgent::where('user_id', $this->user->id)->first() ?? StoreChatAgent::make()->handle(['user_id' => $this->user->id]);
    $session = StoreMetaChatSession::run(['shop_id' => $shop->id, 'customer_id' => $customer->id]);
    $session->update(['last_visitor_message_at' => now()]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.LOCAL']]])]);

    $originalEnvironment = app()['env'];
    app()['env'] = 'local';

    try {
        $chatResult = \App\Actions\Chat\MetaChatSession\SendMetaChatMessage::make()->handle($session, $agent, ['template_id' => $freeTemplate->id]);
        $greeted    = \App\Actions\Chat\MetaChatSession\SendMetaChatGreeting::run($session->fresh());
    } finally {
        app()['env'] = $originalEnvironment;
    }

    expect($chatResult['ok'])->toBeFalse()
        ->and($chatResult['message'])->toBe('WhatsApp messages are not sent from a local environment.')
        ->and($greeted)->toBeFalse()
        ->and(data_get($session->fresh()->metadata, 'greeted_at'))->toBeNull()
        ->and($session->messages()->where('sender_type', ChatSenderTypeEnum::AGENT)->exists())->toBeFalse();

    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/messages'));
});

test('an automatic WhatsApp message sent from an older copy of the chat keeps what other jobs wrote meanwhile (INI-640)', function () {
    [, , $shop] = createOwnShop('whatsapp-greeting-stale');
    [, , $customer] = whatsappOutboxTestSetup($shop, body: 'Hi {{1}}.', tags: ['Customer Name']);

    $session = StoreMetaChatSession::run(['shop_id' => $shop->id, 'customer_id' => $customer->id]);
    $session->update(['last_visitor_message_at' => now()]);
    $stale = $session->fresh();

    \App\Actions\Chat\ChatSession\SetChatSessionMetadata::run($session, [\App\Actions\Chat\ChatSession\SendOutOfHoursReply::SENT_KEY => now()->toISOString()]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.STALE']]])]);

    expect(\App\Actions\Chat\MetaChatSession\SendMetaChatGreeting::run($stale, 'Are you a customer?', 'asked_if_customer'))->toBeTrue()
        ->and(data_get($session->fresh()->metadata, \App\Actions\Chat\ChatSession\SendOutOfHoursReply::SENT_KEY))->not->toBeNull()
        ->and(data_get($session->fresh()->metadata, 'asked_if_customer'))->not->toBeNull();
});

test('a suspended WhatsApp outbox sends nothing, and one cannot be activated with a marketing template', function () {
    [, , $shop] = createOwnShop('whatsapp-outboxes');
    [$whatsappOutbox, , $customer] = whatsappOutboxTestSetup($shop, 'MARKETING');
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($customer->comms, ['is_subscribed_to_whatsapp_notifications' => true]);

    Http::fake();

    expect(\App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::run($customer->fresh(), \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_CONFIRMATION))->toBeNull();

    $whatsappOutbox->update(['state' => \App\Enums\Comms\Outbox\OutboxStateEnum::SUSPENDED]);

    expect(fn () => \App\Actions\Comms\WhatsappOutbox\UpdateWhatsappOutbox::make()->action($whatsappOutbox, ['state' => true]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    Http::assertNothingSent();
});

test('the WhatsApp tab lists the WhatsApp outboxes and each opens its own page', function () {
    [$organisation, , $shop] = createOwnShop('whatsapp-outboxes');
    [$whatsappOutbox] = whatsappOutboxTestSetup($shop);

    $this->withoutExceptionHandling();

    actingAs($this->user)
        ->get(route('grp.org.shops.show.dashboard.comms.customer_notification_outboxes.index', [$organisation->slug, $shop->slug]).'?tab=whatsapp')
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Comms/Outboxes')
            ->where('tabs.current', 'whatsapp')
            ->has('tabs.navigation.email')
            ->where('whatsapp.outboxes', fn ($outboxes) => collect($outboxes)->contains(fn ($row) => $row['slug'] === $whatsappOutbox->slug && $row['is_sending'] === true)));

    actingAs($this->user)
        ->get(route('grp.org.shops.show.dashboard.comms.whatsapp_outboxes.show', [$organisation->slug, $shop->slug, $whatsappOutbox->slug]))
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Comms/WhatsappOutbox')
            ->where('showcase.code', 'order_confirmation')
            ->where('showcase.is_sending', true)
            ->has('tabs.navigation.messages'));
});

test('a back in stock WhatsApp bulk run sends to opted in customers only, in stored chunks, and keeps the reminders until the email has them too', function () {
    [, , $shop] = createOwnShop('whatsapp-bulk-runs');
    $shop->update(['is_aiku' => true]);

    [$whatsappOutbox, , $optedIn] = whatsappOutboxTestSetup(
        $shop,
        code: \App\Enums\Comms\Outbox\OutboxCodeEnum::OOS_NOTIFICATION,
        body: 'Hi {{1}}, back in stock: {{2}}.',
        tags: ['Customer Name', 'Product Names']
    );
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($optedIn->comms, ['is_subscribed_to_whatsapp_notifications' => true]);

    $notOptedIn = StoreCustomer::make()->action($shop, Customer::factory()->definition());
    $notOptedIn->update(['marketing_whatsapp_phone' => '+4475012'.random_int(10000, 99999)]);

    $shop->outboxes()->where('code', \App\Enums\Comms\Outbox\OutboxCodeEnum::OOS_NOTIFICATION->value)
        ->update(['state' => \App\Enums\Comms\Outbox\OutboxStateEnum::ACTIVE->value, 'is_applicable' => true]);

    [, $product] = createProduct($shop);
    $product->update(['available_quantity' => 5, 'back_in_stock_since' => now()]);

    $reminders = collect([$optedIn, $notOptedIn])->map(fn (Customer $customer) => \App\Models\Comms\BackInStockReminder::create([
        'group_id'        => $shop->group_id,
        'organisation_id' => $shop->organisation_id,
        'shop_id'         => $shop->id,
        'customer_id'     => $customer->id,
        'product_id'      => $product->id,
        'created_at'      => now()->subDay(),
    ]));

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.BULK']]])]);

    $bulkRun = \App\Actions\Comms\WhatsappBulkRun\PrepareWhatsappBulkRun::make()->handle($whatsappOutbox->id)->refresh();

    $recipient = $bulkRun->recipients()->sole();

    expect($bulkRun->recipients_count)->toBe(1)
        ->and($bulkRun->deliveryChannels()->count())->toBe(1)
        ->and($recipient->recipient_id)->toBe($optedIn->id)
        ->and($recipient->metaChatMessage?->message_text)->toContain($product->name)
        ->and($bulkRun->state)->toBe(\App\Enums\Comms\WhatsappBulkRun\WhatsappBulkRunStateEnum::SENT)
        ->and($bulkRun->number_sent)->toBe(1)
        ->and(\App\Models\Comms\BackInStockReminder::whereIn('id', $reminders->pluck('id'))->whereNotNull('whatsapp_notified_at')->count())->toBe(2);

    \App\Actions\Comms\Outbox\BackInStockNotification\SettleBackInStockReminders::run(
        $shop,
        $reminders->pluck('id')->all(),
        \App\Actions\Comms\Outbox\BackInStockNotification\GetBackInStockCustomersQuery::EMAIL
    );

    expect(\App\Models\Comms\BackInStockReminder::whereIn('id', $reminders->pluck('id'))->exists())->toBeFalse()
        ->and(\App\Actions\Comms\WhatsappBulkRun\PrepareWhatsappBulkRun::make()->handle($whatsappOutbox->id))->toBeNull();
});

test('a b2b shop gets the order dispatched and a single Gold reward reminder WhatsApp outbox, no delivery confirmation one, and no email outbox for order dispatched', function () {
    [, , $shop] = createOwnShop('whatsapp-outbox-seeding');

    \App\Actions\Catalogue\Shop\Seeders\SeedShopOutboxes::run($shop);

    $codes = $shop->whatsappOutboxes()->pluck('code')->map(fn ($code) => $code->value)->all();

    expect($codes)->toContain(
        \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_DISPATCHED->value,
        \App\Enums\Comms\Outbox\OutboxCodeEnum::GOLD_REWARD_REMINDER_1->value,
    )
        ->and($codes)->not->toContain(
            \App\Enums\Comms\Outbox\OutboxCodeEnum::GOLD_REWARD_REMINDER_2->value,
            \App\Enums\Comms\Outbox\OutboxCodeEnum::GOLD_REWARD_REMINDER_3->value,
            \App\Enums\Comms\Outbox\OutboxCodeEnum::DELIVERY_CONFIRMATION->value,
        )
        ->and($shop->whatsappOutboxes()->where('code', \App\Enums\Comms\Outbox\OutboxCodeEnum::GOLD_REWARD_REMINDER_1->value)->value('name'))->toBe('Gold reward reminder')
        ->and($shop->whatsappOutboxes()->where('code', \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_DISPATCHED->value)->value('state'))->toBe(\App\Enums\Comms\Outbox\OutboxStateEnum::SUSPENDED)
        ->and($shop->outboxes()->where('code', \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_DISPATCHED->value)->exists())->toBeFalse();
});

test('dispatching an order sends the order dispatched WhatsApp and no delivery confirmation one', function () {
    [, , $shop] = createOwnShop('whatsapp-order-dispatched');
    [, , $customer] = whatsappOutboxTestSetup($shop, code: \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_DISPATCHED);
    [, $product] = createProduct($shop);
    $order = createOrder($customer, $product);

    \Illuminate\Support\Facades\Queue::fake();

    \App\Actions\Ordering\Order\UpdateState\DispatchOrder::make()->action($order->refresh(), null);

    \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::assertPushed(1);
    \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::assertPushed(fn ($action, array $arguments) => $arguments[1] === \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_DISPATCHED);
});

test('an order dispatched WhatsApp goes out from its own outbox with the order filled in', function () {
    [, , $shop] = createOwnShop('whatsapp-order-dispatched');
    [$whatsappOutbox, $template, $customer] = whatsappOutboxTestSetup(
        $shop,
        code: \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_DISPATCHED,
        body: 'Hi {{1}}, your order {{2}} is on its way.',
        tags: ['Customer Name', 'Order Number']
    );
    [, $product] = createProduct($shop);
    $order = createOrder($customer, $product);
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($customer->comms, ['is_subscribed_to_whatsapp_notifications' => true]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.DISPATCHED']]])]);

    $message = \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::run($customer->fresh(), \App\Enums\Comms\Outbox\OutboxCodeEnum::ORDER_DISPATCHED, $order);

    expect($message)->not->toBeNull()
        ->and($message->whatsapp_outbox_id)->toBe($whatsappOutbox->id)
        ->and($message->message_text)->toContain($order->reference);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/messages')
        && Arr::get($request->data(), 'template.name') === $template->name
        && Arr::get($request->data(), 'template.components.0.parameters.1.text') === $order->reference);
});

test('a Gold reward reminder WhatsApp bulk run sends once a day to opted in customers last invoiced days_after days ago, with the Gold deadline', function () {
    [, , $shop] = createOwnShop('whatsapp-gold-reward');
    $shop->update(['is_aiku' => true]);

    [$whatsappOutbox, , $customer] = whatsappOutboxTestSetup(
        $shop,
        code: \App\Enums\Comms\Outbox\OutboxCodeEnum::GOLD_REWARD_REMINDER_1,
        body: 'Hi {{1}}, your Gold status ends on {{2}}.',
        tags: ['Customer Name', 'Gold Reward Deadline']
    );
    $whatsappOutbox->update(['days_after' => 10]);

    $lastInvoicedAt = now()->subDays(10);
    $customer->update(['last_invoiced_at' => $lastInvoicedAt]);
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($customer->comms, [
        'is_subscribed_to_whatsapp_notifications' => true,
        'is_subscribed_to_gold_reward_reminder'   => true,
    ]);

    $invoicedOtherDay = StoreCustomer::make()->action($shop, Customer::factory()->definition());
    $invoicedOtherDay->update(['last_invoiced_at' => now()->subDays(11), 'marketing_whatsapp_phone' => '+4475013'.random_int(10000, 99999)]);
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($invoicedOtherDay->comms, [
        'is_subscribed_to_whatsapp_notifications' => true,
        'is_subscribed_to_gold_reward_reminder'   => true,
    ]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.GOLD']]])]);

    $bulkRun = \App\Actions\Comms\WhatsappBulkRun\PrepareWhatsappBulkRun::make()->handle($whatsappOutbox->id)->refresh();

    $recipient = $bulkRun->recipients()->sole();

    expect($recipient->recipient_id)->toBe($customer->id)
        ->and($recipient->metaChatMessage?->message_text)->toBe('Hi '.($customer->contact_name ?? $customer->name).', your Gold status ends on '.$lastInvoicedAt->copy()->addDays(30)->format('j M Y').'.')
        ->and(\App\Actions\Comms\WhatsappBulkRun\PrepareWhatsappBulkRun::make()->handle($whatsappOutbox->id))->toBeNull();
});

test('a Gold reward reminder WhatsApp outbox cannot be activated without the days after the last invoice', function () {
    [, , $shop] = createOwnShop('whatsapp-gold-reward');
    [$whatsappOutbox] = whatsappOutboxTestSetup($shop, code: \App\Enums\Comms\Outbox\OutboxCodeEnum::GOLD_REWARD_REMINDER_1);
    $whatsappOutbox->update(['state' => \App\Enums\Comms\Outbox\OutboxStateEnum::SUSPENDED, 'days_after' => null]);

    expect(fn () => \App\Actions\Comms\WhatsappOutbox\UpdateWhatsappOutbox::make()->action($whatsappOutbox, ['state' => true]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $updated = \App\Actions\Comms\WhatsappOutbox\UpdateWhatsappOutbox::make()->action($whatsappOutbox->refresh(), ['state' => true, 'days_after' => 20]);

    expect($updated->state)->toBe(\App\Enums\Comms\Outbox\OutboxStateEnum::ACTIVE)
        ->and($updated->days_after)->toBe(20);
});

test('an out of stock in order WhatsApp outbox cannot be activated without hours between runs', function () {
    [, , $shop] = createOwnShop('whatsapp-bulk-runs');
    [$whatsappOutbox] = whatsappOutboxTestSetup($shop, code: \App\Enums\Comms\Outbox\OutboxCodeEnum::OOS_IN_ORDER_NOTIFICATION);
    $whatsappOutbox->update(['state' => \App\Enums\Comms\Outbox\OutboxStateEnum::SUSPENDED, 'interval' => null]);

    expect(fn () => \App\Actions\Comms\WhatsappOutbox\UpdateWhatsappOutbox::make()->action($whatsappOutbox, ['state' => true]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $updated = \App\Actions\Comms\WhatsappOutbox\UpdateWhatsappOutbox::make()->action($whatsappOutbox->refresh(), ['state' => true, 'interval' => 6]);

    expect($updated->state)->toBe(\App\Enums\Comms\Outbox\OutboxStateEnum::ACTIVE)
        ->and($updated->interval)->toBe(6);
});

test('a template chosen for a WhatsApp outbox is not offered in a chat and cannot be sent from one', function () {
    [, , $shop] = createOwnShop('whatsapp-outbox-templates');
    [$whatsappOutbox, $outboxTemplate, $customer] = whatsappOutboxTestSetup($shop);

    $freeTemplate = $outboxTemplate->replicate()->fill([
        'template_id' => 'free-'.Str::random(10),
        'name'        => 'free_template_'.Str::lower(Str::random(6)),
    ]);
    $freeTemplate->save();

    $offered = \App\Actions\Chat\MetaChatSession\GetMetaMessageTemplates::make()->handle($shop->id)->pluck('id');

    expect($offered)->toContain($freeTemplate->id)
        ->and($offered)->not->toContain($outboxTemplate->id);

    $agent   = ChatAgent::where('user_id', $this->user->id)->first() ?? StoreChatAgent::make()->handle(['user_id' => $this->user->id]);
    $session = StoreMetaChatSession::run(['shop_id' => $shop->id, 'customer_id' => $customer->id]);

    Http::fake();

    $result = \App\Actions\Chat\MetaChatSession\SendMetaChatMessage::make()->handle($session, $agent, ['template_id' => $outboxTemplate->id]);

    expect($result['ok'])->toBeFalse()
        ->and($result['code'])->toBe(422);
    Http::assertNothingSent();

    $whatsappOutbox->update(['meta_message_template_id' => null]);

    expect(\App\Actions\Chat\MetaChatSession\GetMetaMessageTemplates::make()->handle($shop->id)->pluck('id'))->toContain($outboxTemplate->id);
});

function offlineMessageFromLoggedInCustomer(\App\Models\Catalogue\Shop $shop, Customer $customer, bool $notifyOnWhatsapp): \App\Models\Chat\ChatSession
{
    $settings = $shop->settings ?? [];
    data_set($settings, 'chat.whatsapp_offline_replies', $notifyOnWhatsapp);
    data_set($settings, 'chat.email_offline_replies', false);
    $shop->update(['settings' => $settings]);
    createWebsite($shop);

    $webUser = \App\Actions\CRM\WebUser\StoreWebUser::make()->action($customer->refresh(), \App\Models\CRM\WebUser::factory()->definition());
    \Illuminate\Support\Facades\Auth::guard('retina')->login($webUser);

    return \App\Actions\Chat\ChatSession\StoreOfflineMessage::make()->handle($shop->refresh(), [
        'web_user_id' => $webUser->id,
        'message'     => 'Is the lavender oil back in stock?',
        'language_id' => 68,
        'sender_type' => ChatSenderTypeEnum::USER->value,
    ]);
}

function agentReplies(\App\Models\Chat\ChatSession $session, ChatAgent $agent, string $text): void
{
    SendChatMessage::make()->handle($session->refresh(), [
        'message_text' => $text,
        'message_type' => ChatMessageTypeEnum::TEXT->value,
        'sender_type'  => ChatSenderTypeEnum::AGENT->value,
        'sender_id'    => $agent->id,
    ]);
}

test('the first staff answer to an offline message sends the chat notification WhatsApp, later answers do not', function () {
    [, , $shop] = createOwnShop('whatsapp-offline-replies');
    [, , $customer] = whatsappOutboxTestSetup($shop, code: \App\Enums\Comms\Outbox\OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER, body: 'Hi {{1}}, we answered you: {{2}}', tags: ['Customer Name', 'Chat Url']);
    $agent = ChatAgent::where('user_id', $this->user->id)->first() ?? StoreChatAgent::make()->handle(['user_id' => $this->user->id]);

    \Illuminate\Support\Facades\Queue::fake();

    $session = offlineMessageFromLoggedInCustomer($shop, $customer, notifyOnWhatsapp: true);

    expect(Arr::get($session->refresh()->metadata, \App\Actions\Chat\ChatSession\NotifyOfflineMessageReplyOnWhatsapp::PENDING_KEY))->not->toBeNull();

    agentReplies($session, $agent, 'Yes, it is back.');
    agentReplies($session, $agent, 'Anything else?');

    \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::assertPushed(1);
    \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::assertPushedWith(
        fn (Customer $notified, \App\Enums\Comms\Outbox\OutboxCodeEnum $code, $order, array $context) => $notified->id === $customer->id
            && $code === \App\Enums\Comms\Outbox\OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER
            && str_ends_with((string) $context['chat_url'], '/?chat_session='.$session->ulid)
    );

    expect(Arr::get($session->refresh()->metadata, \App\Actions\Chat\ChatSession\NotifyOfflineMessageReplyOnWhatsapp::PENDING_KEY))->toBeNull();
});

test('an offline message answered in a shop without the WhatsApp setting sends no WhatsApp', function () {
    [, , $shop] = createOwnShop('whatsapp-offline-replies-off');
    [, , $customer] = whatsappOutboxTestSetup($shop, code: \App\Enums\Comms\Outbox\OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER, body: 'Hi {{1}}, we answered you: {{2}}', tags: ['Customer Name', 'Chat Url']);
    $agent = ChatAgent::where('user_id', $this->user->id)->first() ?? StoreChatAgent::make()->handle(['user_id' => $this->user->id]);

    \Illuminate\Support\Facades\Queue::fake();

    $session = offlineMessageFromLoggedInCustomer($shop, $customer, notifyOnWhatsapp: false);

    agentReplies($session, $agent, 'Yes, it is back.');

    \App\Actions\Comms\WhatsappOutbox\SendCustomerNotificationWhatsapp::assertNotPushed();
});

test('the Product Names With Links tag lists each product followed by its page', function () {
    [, , $shop] = createOwnShop('whatsapp-outboxes');
    [, , $customer] = whatsappOutboxTestSetup($shop);
    [, $product] = createProduct($shop);
    $session = StoreMetaChatSession::run(['shop_id' => $shop->id, 'customer_id' => $customer->id, 'phone_number' => $customer->marketing_whatsapp_phone]);

    $resolved = \App\Actions\Chat\Whatsapp\Templates\ResolveWhatsappTemplateTags::run($session, ['Product Names With Links'], null, null, ['product_ids' => [$product->id]]);

    $url = $product->webpage?->getCanonicalUrl();

    expect($resolved['missing'])->toBe([])
        ->and($resolved['values'][0])->toBe($url ? $product->name.' ('.$url.')' : $product->name);
});

test('a review reminder WhatsApp goes to an opted in customer for an order dispatched days_after days ago, with its review link', function () {
    [, , $shop] = createOwnShop('whatsapp-review-reminder');
    $shop->update(['is_aiku' => true]);
    createWebsite($shop);

    [$whatsappOutbox, , $customer] = whatsappOutboxTestSetup(
        $shop,
        code: \App\Enums\Comms\Outbox\OutboxCodeEnum::REVIEW_REMINDER,
        body: 'Hi {{1}}, how was your order {{2}}? Leave your feedback here: {{3}} Thank you.',
        tags: ['Customer First Name', 'Order Number', 'Order Review Url']
    );
    $whatsappOutbox->update(['state' => \App\Enums\Comms\Outbox\OutboxStateEnum::SUSPENDED, 'days_after' => null]);

    expect(fn () => \App\Actions\Comms\WhatsappOutbox\UpdateWhatsappOutbox::make()->action($whatsappOutbox, ['state' => true]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $whatsappOutbox = \App\Actions\Comms\WhatsappOutbox\UpdateWhatsappOutbox::make()->action($whatsappOutbox->refresh(), ['state' => true, 'days_after' => 5]);

    [, $product] = createProduct($shop);
    $order = createOrder($customer, $product);
    $order->update(['state' => \App\Enums\Ordering\Order\OrderStateEnum::DISPATCHED, 'dispatched_at' => now()->subDays(5)]);
    \App\Actions\CRM\CustomerComms\UpdateCustomerComms::run($customer->comms, [
        'is_subscribed_to_whatsapp_notifications' => true,
        'is_subscribed_to_review_reminder'        => true,
    ]);

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.REVIEW']]])]);

    $bulkRun = \App\Actions\Comms\WhatsappBulkRun\PrepareWhatsappBulkRun::make()->handle($whatsappOutbox->id)->refresh();

    $recipient = $bulkRun->recipients()->sole();

    expect($recipient->recipient_id)->toBe($customer->id)
        ->and($recipient->metaChatMessage?->message_text)->toContain($order->fresh()->reviewUrl())
        ->and(\App\Actions\Comms\WhatsappBulkRun\PrepareWhatsappBulkRun::make()->handle($whatsappOutbox->id))->toBeNull();
});

test('the Tracking Parcels tag numbers every parcel and adds a link only where the carrier stored one', function () {
    $list = \App\Actions\Chat\Whatsapp\Templates\ResolveWhatsappTemplateTags::parcelList([
        ['tracking' => '15501234567101', 'url' => 'https://track.dpd.co.uk/parcels/15501234567101'],
        ['tracking' => '15501234567102', 'url' => null],
    ]);

    expect($list)->toBe('Parcel 1 of 2: 15501234567101 https://track.dpd.co.uk/parcels/15501234567101, Parcel 2 of 2: 15501234567102')
        ->and(\App\Actions\Chat\Whatsapp\Templates\ResolveWhatsappTemplateTags::parcelList([]))->toBeNull();

    $many = \App\Actions\Chat\Whatsapp\Templates\ResolveWhatsappTemplateTags::parcelList(array_map(
        fn (int $number) => ['tracking' => str_pad((string) $number, 25, '0', STR_PAD_LEFT), 'url' => 'https://track.example.com/parcels/'.str_pad((string) $number, 25, '0', STR_PAD_LEFT)],
        range(1, 30)
    ));

    expect(mb_strlen($many))->toBeLessThanOrEqual(\App\Actions\Chat\Whatsapp\Templates\ResolveWhatsappTemplateTags::TRACKING_PARCELS_MAX_LENGTH + 30)
        ->and($many)->toMatch('/and \d+ more parcels$/');
});

test('a whatsapp conversation taken with assign to me can be given back by its holder, not by a colleague', function () {
    $channel   = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $otherUser = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);

    actingAs($this->user);
    makeChatWorker($this->user, $this->shop);
    $mine = ChatAgent::where('user_id', $this->user->id)->first()
        ?? StoreChatAgent::make()->handle(['user_id' => $this->user->id]);

    $session = MetaChatSession::create([
        'ulid'            => (string)Str::ulid(),
        'meta_channel_id' => $channel->id,
        'shop_id'         => $this->shop->id,
        'phone_number'    => '+628777000333',
        'status'          => ChatSessionStatusEnum::ACTIVE,
        'language_id'     => 68,
        'priority'        => ChatPriorityEnum::NORMAL,
    ]);

    $this->postJson(route('grp.org.chat.agents.whatsapp.assign.self', [$this->organisation->slug, $session->ulid]))->assertSuccessful();
    $held = fn () => $session->assignments()->where('status', ChatAssignmentStatusEnum::ACTIVE->value)->first();
    expect($held()?->chat_agent_id)->toBe($mine->id)
        ->and($held()?->claimed_via)->toBe(ChatAssignmentClaimedViaEnum::ASSIGN_BUTTON);

    actingAs($otherUser);
    makeChatWorker($otherUser, $this->shop);
    $this->patchJson(route('grp.org.chat.agents.whatsapp.sessions.release', [$this->organisation->slug, $session->ulid]))->assertForbidden();
    expect($held()?->chat_agent_id)->toBe($mine->id);

    actingAs($this->user);
    $this->patchJson(route('grp.org.chat.agents.whatsapp.sessions.release', [$this->organisation->slug, $session->ulid]))->assertSuccessful();
    expect($held())->toBeNull()
        ->and($session->events()->where('event_type', ChatEventTypeEnum::RELEASED->value)->exists())->toBeTrue();

    $session->events()->delete();
    $session->assignments()->forceDelete();
    $session->forceDelete();
});

test('a whatsapp template draft saved with a header image shows that image again when reopened', function () {
    actingAs($this->user);
    $shopParameters = [$this->organisation->slug, $this->shop->slug];
    $name           = 'draft_banner_'.strtolower(Str::random(6));

    $this->post(route('grp.org.shops.show.chat.whatsapp_templates.draft.store', $shopParameters), [
        'name'          => $name,
        'language'      => 'en_GB',
        'category'      => 'MARKETING',
        'header_format' => 'IMAGE',
        'header_media'  => UploadedFile::fake()->image('banner.png', 400, 200),
        'body'          => 'Hello',
    ])->assertRedirect();

    $draft = MetaMessageTemplate::where('shop_id', $this->shop->id)->where('name', $name)->firstOrFail();

    expect($draft->header_media_id)->not->toBeNull();

    $this->get(route('grp.org.shops.show.chat.whatsapp_templates.draft.edit', [...$shopParameters, $draft->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Chat/CreateWhatsappTemplate')
            ->where('draft.header_format', 'IMAGE')
            ->where('draft.header_media.name', 'banner.png')
            ->where('draft.header_media.url.original', fn ($url) => filled($url)));

    $draft->headerMedia?->delete();
    $draft->forceDelete();
});

test('a whatsapp template whose message starts or ends with a variable is refused before reaching Meta', function (string $body, string $error) {
    Http::fake();
    actingAs($this->user);
    $shopParameters = [$this->organisation->slug, $this->shop->slug];
    $name           = 'edge_variable_'.strtolower(Str::random(6));

    $this->post(route('grp.org.shops.show.chat.whatsapp_templates.store', $shopParameters), [
        'name'          => $name,
        'language'      => 'en_GB',
        'category'      => 'MARKETING',
        'header_format' => 'NONE',
        'body'          => $body,
    ])->assertSessionHasErrors(['body' => $error]);

    Http::assertNothingSent();
    expect(MetaMessageTemplate::where('shop_id', $this->shop->id)->where('name', $name)->exists())->toBeFalse();
})->with([
    'starts with a variable' => ['  [Customer First Name], your order is ready', 'The message cannot start with a variable. Put some text before it.'],
    'ends with a variable'   => ['Your order is ready, [Customer First Name]', 'The message cannot end with a variable. Put some text after it, even a full stop.'],
]);

test('a whatsapp template draft whose message starts with a variable is not submitted to Meta', function () {
    Http::fake();
    actingAs($this->user);
    $shopParameters = [$this->organisation->slug, $this->shop->slug];
    $name           = 'edge_draft_'.strtolower(Str::random(6));

    $this->post(route('grp.org.shops.show.chat.whatsapp_templates.draft.store', $shopParameters), [
        'name'          => $name,
        'language'      => 'en_GB',
        'category'      => 'MARKETING',
        'header_format' => 'NONE',
        'body'          => '[Customer First Name], your order is ready.',
    ])->assertRedirect();

    $draft = MetaMessageTemplate::where('shop_id', $this->shop->id)->where('name', $name)->firstOrFail();

    $this->post(route('grp.org.shops.show.chat.whatsapp_templates.draft.submit', [...$shopParameters, $draft->id]))
        ->assertSessionHas('notification.description', 'The message cannot start with a variable. Put some text before it.');

    Http::assertNothingSent();
    expect($draft->refresh()->status)->toBe('DRAFT');

    $draft->forceDelete();
});

test('each automatic notification offers customer and shop variables plus only the ones it can fill', function () {
    $tagsFor = fn (OutboxCodeEnum $code) => array_map(fn (WhatsappTemplateTagEnum $tag) => $tag->value, WhatsappTemplateTagEnum::forOutbox($code));

    foreach (\App\Actions\Comms\WhatsappOutbox\SeedShopWhatsappOutboxes::codes() as $code) {
        expect($tagsFor($code))->toContain('Customer First Name', 'Shop Name')
            ->not->toContain('Agent Name');
    }

    expect($tagsFor(OutboxCodeEnum::ORDER_DISPATCHED))->toContain('Tracking Number', 'Order Number')
        ->not->toContain('Chat Url', 'Credit Amount')
        ->and($tagsFor(OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER))->toContain('Chat Url')
        ->not->toContain('Order Number', 'Tracking Number')
        ->and($tagsFor(OutboxCodeEnum::OOS_NOTIFICATION))->toContain('Product Names')
        ->not->toContain('Order Number')
        ->and($tagsFor(OutboxCodeEnum::CREDIT_BALANCE_NOTIFICATION_FOR_CUSTOMER))->toContain('Credit Amount', 'Credit Reason')
        ->and($tagsFor(OutboxCodeEnum::ORDER_CONFIRMATION))->not->toContain('Invoice Number', 'Delivery Address', 'Tracking Number')
        ->and($tagsFor(OutboxCodeEnum::ORDER_DISPATCHED))->not->toContain('Invoice Number', 'Delivery Address')
        ->and($tagsFor(OutboxCodeEnum::REVIEW_REMINDER))->not->toContain('Order Dispatch Date');
});

test('every variable the WhatsApp outboxes guide uses in its example templates is offered for that notification', function (OutboxCodeEnum $code, array $guideVariables) {
    $tags = array_map(fn (WhatsappTemplateTagEnum $tag) => $tag->value, WhatsappTemplateTagEnum::forOutbox($code));

    expect($tags)->toContain(...$guideVariables);
})->with([
    'order confirmation'     => [OutboxCodeEnum::ORDER_CONFIRMATION, ['Customer Name', 'Order Number', 'Order Date', 'Order Time', 'Order Total', 'Order Items Count', 'Order Url']],
    'order payment reminder' => [OutboxCodeEnum::ORDER_PAYMENT_REMINDER, ['Customer First Name', 'Order Number', 'Order Amount Due', 'Order Payment Deadline', 'Shop Bank Details']],
    'order dispatched'       => [OutboxCodeEnum::ORDER_DISPATCHED, ['Customer First Name', 'Order Number', 'Shop Name', 'Order Dispatch Date', 'Tracking Carrier', 'Tracking Parcels', 'Tracking Page Url']],
    'out of stock in order'  => [OutboxCodeEnum::OOS_IN_ORDER_NOTIFICATION, ['Customer First Name', 'Order Number', 'Product Names']],
    'back in stock'          => [OutboxCodeEnum::OOS_NOTIFICATION, ['Customer First Name', 'Shop Name', 'Product Names With Links']],
    'pre-order update'       => [OutboxCodeEnum::PRE_ORDER_UPDATE, ['Customer First Name', 'Order Number', 'Pre-order Update', 'Shop Name']],
    'credit balance'         => [OutboxCodeEnum::CREDIT_BALANCE_NOTIFICATION_FOR_CUSTOMER, ['Customer First Name', 'Shop Name', 'Credit Amount', 'Credit Reason']],
    'chat notification'      => [OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER, ['Customer First Name', 'Shop Name', 'Chat Url']],
    'review reminder'        => [OutboxCodeEnum::REVIEW_REMINDER, ['Customer First Name', 'Order Number', 'Shop Name', 'Order Review Url']],
    'gold reward reminder'   => [OutboxCodeEnum::GOLD_REWARD_REMINDER_1, ['Customer First Name', 'Shop Name', 'Customer Last Invoice Date', 'Gold Reward Deadline']],
]);

test('the variables of a notification template can only be mapped to what that notification fills', function () {
    actingAs($this->user);
    $shopParameters = [$this->organisation->slug, $this->shop->slug];

    $template = MetaMessageTemplate::create([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'meta_channel_id' => MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp'])->id,
        'template_id'     => 'chat_notice_'.strtolower(Str::random(8)),
        'name'            => 'chat_notice_'.strtolower(Str::random(6)),
        'language'        => 'en_GB',
        'category'        => 'UTILITY',
        'status'          => 'APPROVED',
        'data'            => [
            'outbox_code' => OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER->value,
            'components'  => [['type' => 'BODY', 'text' => 'Hi {{1}}, read the reply here: {{2}} thanks.']],
        ],
    ]);

    $this->get(route('grp.org.shops.show.chat.whatsapp_templates.edit', [...$shopParameters, $template->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mergeTags', fn ($tags) => collect($tags)->pluck('value')->contains('[Chat Url]')
                && !collect($tags)->pluck('value')->contains('[Order Number]')));

    $this->patch(route('grp.org.shops.show.chat.whatsapp_templates.variables', [...$shopParameters, $template->id]), [
        'merge_tags' => ['Customer First Name', 'Order Number'],
    ])->assertSessionHasErrors('merge_tags.1');

    $this->patch(route('grp.org.shops.show.chat.whatsapp_templates.variables', [...$shopParameters, $template->id]), [
        'merge_tags' => ['Customer First Name', 'Chat Url'],
    ])->assertSessionHasNoErrors();

    expect(Arr::get($template->refresh()->data, 'merge_tags.body'))->toBe(['Customer First Name', 'Chat Url']);

    $template->forceDelete();
});

test('a whatsapp template for an automatic notification is refused when it uses a variable that notification cannot fill', function () {
    Http::fake();
    actingAs($this->user);
    $shopParameters = [$this->organisation->slug, $this->shop->slug];
    $name           = 'notification_tags_'.strtolower(Str::random(6));

    $this->post(route('grp.org.shops.show.chat.whatsapp_templates.store', $shopParameters), [
        'name'          => $name,
        'language'      => 'en_GB',
        'category'      => 'UTILITY',
        'outbox_code'   => OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER->value,
        'header_format' => 'NONE',
        'body'          => 'Hi [Customer First Name], your order [Order Number] has a new reply: [Chat Url] thanks.',
    ])->assertSessionHasErrors(['body' => '[Order Number] cannot be filled in by the Chat notification to customer notification.']);

    Http::assertNothingSent();
});

test('a whatsapp template draft keeps its automatic notification and the builder lists what each notification can fill', function () {
    Http::fake();
    actingAs($this->user);
    $shopParameters = [$this->organisation->slug, $this->shop->slug];
    $name           = 'notification_draft_'.strtolower(Str::random(6));

    $this->post(route('grp.org.shops.show.chat.whatsapp_templates.draft.store', $shopParameters), [
        'name'          => $name,
        'language'      => 'en_GB',
        'category'      => 'UTILITY',
        'outbox_code'   => OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER->value,
        'header_format' => 'NONE',
        'body'          => 'Hi there, your order [Order Number] has a reply.',
    ])->assertRedirect();

    $draft = MetaMessageTemplate::where('shop_id', $this->shop->id)->where('name', $name)->firstOrFail();

    expect(Arr::get($draft->data, 'outbox_code'))->toBe(OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER->value);

    $this->get(route('grp.org.shops.show.chat.whatsapp_templates.draft.edit', [...$shopParameters, $draft->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('draft.outbox_code', OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER->value)
            ->where('notificationOutboxes', fn ($outboxes) => in_array(
                '[Chat Url]',
                collect($outboxes)->firstWhere('value', OutboxCodeEnum::CHAT_NOTIFICATION_TO_CUSTOMER->value)['tags'],
                true
            )));

    $this->post(route('grp.org.shops.show.chat.whatsapp_templates.draft.submit', [...$shopParameters, $draft->id]))
        ->assertSessionHas('notification.description', '[Order Number] cannot be filled in by the Chat notification to customer notification.');

    Http::assertNothingSent();
    expect($draft->refresh()->status)->toBe('DRAFT');

    $draft->forceDelete();
});

function whatsappTemplateAccountSetup(?string $shopToken): array
{
    [, $user, $shop] = createOwnShop('whatsapp-template-account');
    $channel         = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $wabaId          = 'waba'.random_int(100000, 999999);

    $shop->update(['settings' => array_merge($shop->settings ?? [], [
        'whatsapp' => array_filter(['waba_id' => $wabaId, 'phone_number_id' => 'phone-'.$wabaId, 'access_token' => $shopToken]),
    ])]);

    $template = fn (?string $templateId, string $status = 'APPROVED') => MetaMessageTemplate::create([
        'group_id'        => $shop->group_id,
        'organisation_id' => $shop->organisation_id,
        'shop_id'         => $shop->id,
        'meta_channel_id' => $channel->id,
        'template_id'     => $templateId,
        'name'            => 'account_'.Str::lower(Str::random(8)),
        'language'        => 'en_GB',
        'status'          => $status,
        'category'        => 'MARKETING',
    ]);

    return [$shop->fresh(), $user, $wabaId, $template];
}

test('synchronizing WhatsApp templates reads the account with the shop own token and retires what the account no longer holds', function () {
    [$shop, , $wabaId, $template] = whatsappTemplateAccountSetup('business-token');

    $fromOldAccount = $template('old-'.Str::random(10));
    $draft          = $template(null, 'DRAFT');
    $retiredEarlier = $template('back-'.Str::random(10));
    $retiredEarlier->update(['deleted_at' => now(), 'delete_comment' => 'Not on the WhatsApp account of this shop']);
    $newOnMeta = 'new-'.Str::random(10);

    Http::fake([
        'graph.facebook.com/*/'.$wabaId.'/message_templates*' => Http::response(['data' => [
            ['id' => $newOnMeta, 'name' => 'welcome_again', 'language' => 'en_GB', 'status' => 'PENDING', 'category' => 'MARKETING'],
            ['id' => $retiredEarlier->template_id, 'name' => $retiredEarlier->name, 'language' => 'en_GB', 'status' => 'APPROVED', 'category' => 'MARKETING'],
        ]]),
    ]);

    $result = \App\Actions\Chat\Whatsapp\Templates\SyncWhatsappMessageTemplates::make()->handle($shop);

    expect($result)->toBe(['ok' => true, 'fetched' => 2, 'retired' => 1])
        ->and(MetaMessageTemplate::where('template_id', $newOnMeta)->value('shop_id'))->toBe($shop->id)
        ->and(MetaMessageTemplate::find($draft->id))->not->toBeNull()
        ->and(MetaMessageTemplate::find($retiredEarlier->id))->not->toBeNull()
        ->and(MetaMessageTemplate::find($retiredEarlier->id)?->delete_comment)->toBeNull()
        ->and(MetaMessageTemplate::find($fromOldAccount->id))->toBeNull()
        ->and(MetaMessageTemplate::withTrashed()->find($fromOldAccount->id)->delete_comment)->toBe('Not on the WhatsApp account of this shop');

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer business-token'));
    Http::assertNotSent(fn ($request) => !$request->hasHeader('Authorization', 'Bearer business-token'));

    MetaMessageTemplate::withTrashed()->whereIn('id', [$fromOldAccount->id, $draft->id, $retiredEarlier->id])->orWhere('template_id', $newOnMeta)->forceDelete();
});

test('a WhatsApp template list Meta refuses or cuts short retires nothing and tells staff why', function () {
    [$shop, $user, $wabaId, $template] = whatsappTemplateAccountSetup('business-token');

    $kept       = $template('kept-'.Str::random(10));
    $secondPage = 'https://graph.facebook.com/v25.0/'.$wabaId.'/message_templates?after=second-page';
    $refused    = true;

    Http::fake(function ($request) use (&$refused, $secondPage) {
        if ($refused) {
            return Http::response(['error' => ['message' => 'Unsupported get request. Object does not exist or missing permissions.']], 400);
        }

        return str_contains($request->url(), 'after=second-page')
            ? Http::response(['error' => ['message' => 'Please retry later.']], 500)
            : Http::response(['data' => [['id' => 'first-page-'.Str::random(6), 'name' => 'first_page', 'status' => 'APPROVED']], 'paging' => ['next' => $secondPage]]);
    });

    actingAs($user);
    $this->post(route('grp.org.shops.show.chat.whatsapp_templates.sync', [$shop->organisation->slug, $shop->slug]))
        ->assertSessionHas('notification.status', 'error')
        ->assertSessionHas('notification.description', 'Unsupported get request. Object does not exist or missing permissions.');

    expect(MetaMessageTemplate::find($kept->id))->not->toBeNull();

    $refused = false;
    $result  = \App\Actions\Chat\Whatsapp\Templates\SyncWhatsappMessageTemplates::make()->handle($shop);

    expect($result)->toBe(['ok' => false, 'message' => 'Please retry later.'])
        ->and(MetaMessageTemplate::find($kept->id))->not->toBeNull()
        ->and(MetaMessageTemplate::where('shop_id', $shop->id)->where('name', 'first_page')->exists())->toBeFalse();

    $kept->forceDelete();
});

test('a WhatsApp shop with no token of its own reads its templates with the organisation token, and one with its own refreshes with it', function () {
    [$shop, , $wabaId, $template] = whatsappTemplateAccountSetup(null);

    $organisation         = $shop->organisation;
    $originalOrganisation = $organisation->settings;
    $organisation->update(['settings' => array_merge($originalOrganisation ?? [], [
        'meta' => array_merge(Arr::get($originalOrganisation, 'meta') ?? [], ['access_key' => 'org-token']),
    ])]);

    $onMeta = $template('held-'.Str::random(10), 'PENDING');

    Http::fake([
        'graph.facebook.com/*/'.$wabaId.'/message_templates*' => Http::response(['data' => [
            ['id' => $onMeta->template_id, 'name' => $onMeta->name, 'language' => 'en_GB', 'status' => 'PENDING', 'category' => 'MARKETING'],
        ]]),
        'graph.facebook.com/*/'.$onMeta->template_id.'*' => Http::response(['id' => $onMeta->template_id, 'name' => $onMeta->name, 'status' => 'APPROVED']),
    ]);

    expect(\App\Actions\Chat\Whatsapp\Templates\SyncWhatsappMessageTemplates::make()->handle($shop))
        ->toBe(['ok' => true, 'fetched' => 1, 'retired' => 0]);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/message_templates') && $request->hasHeader('Authorization', 'Bearer org-token'));

    $shop->update(['settings' => array_merge($shop->settings, [
        'whatsapp' => array_merge($shop->settings['whatsapp'], ['access_token' => 'business-token']),
    ])]);

    $refreshed = \App\Actions\Chat\Whatsapp\Templates\RefreshWhatsappMessageTemplate::make()->handle($shop->fresh(), $onMeta->fresh());

    expect($refreshed)->toMatchArray(['ok' => true, 'status' => 'APPROVED', 'changed' => true]);

    Http::assertSent(fn ($request) => str_ends_with(strtok($request->url(), '?'), '/'.$onMeta->template_id) && $request->hasHeader('Authorization', 'Bearer business-token'));

    $onMeta->forceDelete();
    $organisation->update(['settings' => $originalOrganisation]);
});

test('deleting a WhatsApp template the shop account no longer holds removes it from aiku, and any other refusal keeps it', function () {
    [$shop, , , $template] = whatsappTemplateAccountSetup('business-token');

    $fromOldAccount = $template('gone-'.Str::random(10));
    $stillOnMeta    = $template('held-'.Str::random(10));
    $listFails      = false;

    Http::fake(function ($request) use (&$listFails, $stillOnMeta) {
        if ($request->method() === 'DELETE') {
            return Http::response(['error' => ['message' => 'Meta refused this delete.']], 400);
        }

        return $listFails
            ? Http::response(['error' => ['message' => 'Please retry later.']], 500)
            : Http::response(['data' => [['id' => $stillOnMeta->template_id, 'name' => $stillOnMeta->name]]]);
    });

    $delete = \App\Actions\Chat\Whatsapp\Templates\DeleteWhatsappMessageTemplate::make();

    expect($delete->handle($shop, $stillOnMeta))->toBe(['ok' => false, 'message' => 'Meta refused this delete.'])
        ->and(MetaMessageTemplate::find($stillOnMeta->id))->not->toBeNull();

    $listFails = true;

    expect($delete->handle($shop, $fromOldAccount))->toBe(['ok' => false, 'message' => 'Meta refused this delete.'])
        ->and(MetaMessageTemplate::find($fromOldAccount->id))->not->toBeNull();

    $listFails = false;

    expect($delete->handle($shop, $fromOldAccount))->toBe(['ok' => true])
        ->and(MetaMessageTemplate::find($fromOldAccount->id))->toBeNull()
        ->and(MetaMessageTemplate::find($stillOnMeta->id))->not->toBeNull();

    MetaMessageTemplate::withTrashed()->whereIn('id', [$fromOldAccount->id, $stillOnMeta->id])->forceDelete();
});

test('a WhatsApp file above the media limit is skipped with its reason and a smaller one is stored', function () {
    \Illuminate\Support\Facades\Queue::fake();
    \Illuminate\Support\Facades\Storage::fake('public');
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    Http::fake(['https://media.example.com/*' => Http::response(str_repeat('a', 2048))]);
    $shopSettings = $this->shop->settings;
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $this->shop->update(['settings' => array_merge($shopSettings ?? [], ['whatsapp' => ['phone_number_id' => '124', 'access_token' => 'test-token']])]);

    $digits = '4475011'.random_int(10000, 99999);
    \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => '124'],
        'contacts' => [['profile' => ['name' => 'Large File Contact']]],
        'messages' => [['id' => 'wamid.large-'.Str::random(8), 'from' => $digits, 'type' => 'document', 'document' => ['id' => 'media-1', 'url' => 'https://media.example.com/1', 'mime_type' => 'text/plain', 'filename' => 'catalogue.txt']]],
    ]);
    $message = MetaChatSession::where('phone_number', '+'.$digits)->sole()->messages()->sole();

    \App\Actions\Chat\Whatsapp\DownloadWhatsappMedia::make()->jobFailed(new \RuntimeException('Connection timed out'), $message);
    expect($message->fresh()->metadata['wa_media_failure'])->toBe(['reason' => 'failed']);

    config(['media-library.max_file_size' => 1024]);
    expect(\App\Actions\Chat\Whatsapp\DownloadWhatsappMedia::run($message, $this->shop))->toBeNull()
        ->and($message->fresh()->media_id)->toBeNull()
        ->and($message->fresh()->metadata['wa_media_failure'])->toBe(['reason' => 'too_large', 'size' => 2048, 'limit' => 1024])
        ->and($message->fresh()->metadata['wa_payload']['filename'])->toBe('catalogue.txt');
    Event::assertDispatched(\App\Events\BroadcastRealtimeMetaChat::class, fn ($event) => isset($event->message->metadata['wa_media_failure']));

    \App\Actions\Chat\Whatsapp\DownloadWhatsappMedia::make()->jobFailed(new \RuntimeException('Broadcast failed'), $message);
    expect($message->fresh()->metadata['wa_media_failure']['reason'])->toBe('too_large');

    $message->metaChatSession->delete();
    expect(\App\Actions\Chat\Whatsapp\DownloadWhatsappMedia::run($message->fresh(), $this->shop))->toBeNull();
    MetaChatSession::withTrashed()->find($message->meta_chat_session_id)->restore();

    config(['media-library.max_file_size' => 4096]);
    expect(\App\Actions\Chat\Whatsapp\DownloadWhatsappMedia::run($message, $this->shop))->not->toBeNull()
        ->and($message->fresh()->media_id)->not->toBeNull();

    $this->shop->update(['settings' => $shopSettings]);
});

test('a new WhatsApp chat takes its shop language and keeps the language the customer writes in', function () {
    \Illuminate\Support\Facades\Queue::fake();
    Event::fake([\App\Events\BroadcastRealtimeMetaChat::class, \App\Events\BroadcastMetaChatListEvent::class]);
    $shopSettings = $this->shop->settings;
    MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
    $this->shop->update(['settings' => array_merge($shopSettings ?? [], ['whatsapp' => ['phone_number_id' => '123']])]);
    $portuguese = \App\Models\Helpers\Language::where('code', 'pt')->first();

    $digits  = '4475000'.random_int(10000, 99999);
    $inbound = fn (string $text) => \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => '123'],
        'contacts' => [['profile' => ['name' => 'Language Contact']]],
        'messages' => [['id' => 'wamid.lang-'.Str::random(8), 'from' => $digits, 'type' => 'text', 'text' => ['body' => $text]]],
    ]);

    $inbound('AWP33944');
    $session = MetaChatSession::where('phone_number', '+'.$digits)->sole();

    expect($session->language_id)->toBe($this->shop->language_id);
    \App\Actions\Chat\Whatsapp\RecordWhatsappCustomerLanguage::assertNotPushed();

    \App\Actions\Chat\Whatsapp\StoreIncomingWhatsappMessage::make()->handle([
        'metadata' => ['phone_number_id' => '123'],
        'contacts' => [['profile' => ['name' => 'Language Contact']]],
        'messages' => [['id' => 'wamid.lang-'.Str::random(8), 'from' => $digits, 'type' => 'button', 'button' => ['text' => 'Talk to someone please', 'payload' => 'talk']]],
    ]);
    \App\Actions\Chat\Whatsapp\RecordWhatsappCustomerLanguage::assertNotPushed();

    $inbound('Olá, a encomenda já chegou ontem');
    \App\Actions\Chat\Whatsapp\RecordWhatsappCustomerLanguage::assertPushed(1);

    \App\Actions\Helpers\Translations\DetectLanguageWithJev::shouldRun()->once()->andReturn($portuguese);
    $message = $session->messages()->latest('id')->first();
    \App\Actions\Chat\Whatsapp\RecordWhatsappCustomerLanguage::run($message->id);

    expect($session->refresh()->user_language_id)->toBe($portuguese->id)
        ->and($session->active_user_language_id)->toBe($portuguese->id)
        ->and($message->refresh()->original_language_id)->toBe($portuguese->id);

    $english = \App\Models\Helpers\Language::where('code', 'en')->first();
    \App\Actions\Helpers\Translations\DetectLanguageWithJev::shouldRun()->andReturn($english);
    $inbound('Sorry, can you answer me in English please');
    \App\Actions\Chat\Whatsapp\RecordWhatsappCustomerLanguage::run($session->messages()->latest('id')->value('id'));

    expect($session->refresh()->active_user_language_id)->toBe($english->id);

    $session->events()->delete();
    $session->messages()->forceDelete();
    $session->forceDelete();
    $this->shop->update(['settings' => $shopSettings]);
});
