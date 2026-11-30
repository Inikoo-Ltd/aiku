<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Whatsapp;

use App\Actions\Chat\Reports\IsWithinWorkingHours;
use App\Actions\CRM\ShoppingAssistant\AskShoppingAssistant;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantSettings;
use App\Actions\CRM\ShoppingAssistant\StartShoppingAssistantConversation;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantEntryPointEnum;
use App\Models\Chat\MetaChatMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The quality check before Merlin answers on WhatsApp (INI-611): past out-of-hours WhatsApp
 * questions from customers Merlin could answer are asked again now, with the WhatsApp tools, and
 * each answer is written beside what staff later sent and whether it would have been sent.
 * Nothing reaches a customer, every row Merlin writes is rolled back and no staff task is raised;
 * only questions the model was really asked count towards the limit. It does call the model
 * (about US$0.09 a question) and reads today's data, not the data of the day they wrote.
 */
class ReplayWhatsappMerlinAnswers
{
    use AsAction;

    public string $commandSignature = 'chat:whatsapp-merlin-replay {--limit=50} {--days=28} {--messages= : Comma list of meta_chat_messages ids to replay as well, such as a known hard case} {--out= : JSON lines file, default in the system temp folder}';

    public string $commandDescription = 'Ask Merlin past out-of-hours WhatsApp questions again and compare with what staff sent, sending nothing';

    private const int BURST_SECONDS = 300;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function handle(int $limit = 50, int $days = 28, array $messageIds = []): array
    {
        config(['services.shopping_assistant.side_effects' => false]);
        $rows = [];

        MetaChatMessage::whereIn('id', $messageIds)->with('metaChatSession.shop.website', 'metaChatSession.customer')->get()
            ->each(function (MetaChatMessage $message) use (&$rows) {
                $rows[] = $this->replay($message, true) ?? ['message_id' => $message->id, 'skipped' => 'not a question Merlin could be asked'];
            });

        MetaChatMessage::query()
            ->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])
            ->whereBetween('created_at', [now()->subDays($days), now()->subDay()])
            ->whereHas('metaChatSession', fn ($session) => $session->whereNotNull('customer_id')->where('is_spam', false))
            ->with('metaChatSession.shop.website', 'metaChatSession.customer')
            ->latest('id')
            ->chunk(200, function ($messages) use (&$rows, $limit) {
                foreach ($messages as $message) {
                    if (count($rows) >= $limit) {
                        return false;
                    }

                    $row = $this->replay($message);

                    if ($row && ($row['model_calls'] ?? 0) > 0) {
                        $rows[] = $row;
                    }
                }

                return true;
            });

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function replay(MetaChatMessage $message, bool $asked = false): ?array
    {
        try {
            return $this->ask($message, $asked);
        } catch (Throwable $exception) {
            return ['message_id' => $message->id, 'error' => $exception->getMessage(), 'would_send' => false];
        }
    }

    private function ask(MetaChatMessage $message, bool $asked): ?array
    {
        $session  = $message->metaChatSession;
        $shop     = $session->shop;
        $customer = $session->customer;
        $at       = $message->created_at;

        if (!$shop?->website
            || !$customer
            || data_get($message->metadata, 'auto_reply')
            || KeepWhatsappWindowOpen::tappedButton($message->metadata) !== null
            || (!$asked && IsWithinWorkingHours::make()->chatHours()->handle($shop, $at))
            || $session->messages()->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])->whereBetween('created_at', [$at->copy()->addSecond(), $at->copy()->addSeconds(self::BURST_SECONDS)])->exists()
            || !AnswerWhatsappWithMerlin::ownsThePhone($session, $customer)
            || GetShoppingAssistantSettings::run($shop->website, $customer) === null) {
            return null;
        }

        $answeredAt = $session->messages()->where('sender_type', ChatSenderTypeEnum::AGENT->value)->where('created_at', '<', $at)->max('created_at');
        $question   = $session->messages()
            ->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])
            ->where('created_at', '<=', $at)
            ->when($answeredAt, fn ($query) => $query->where('created_at', '>', $answeredAt))
            ->orderBy('id')
            ->pluck('message_text')->map(fn ($text) => trim((string) $text))->filter()->join("\n\n");

        if ($question === '' || ($answeredAt && $at->copy()->subDays(AnswerWhatsappWithMerlin::STAFF_CONVERSATION_DAYS)->lt($answeredAt))) {
            return null;
        }

        $staff = $session->messages()->where('sender_type', ChatSenderTypeEnum::AGENT->value)->where('created_at', '>', $at)->orderBy('id')->first(['message_text', 'created_at']);

        DB::beginTransaction();

        try {
            $conversation = StartShoppingAssistantConversation::run($customer, ShoppingAssistantEntryPointEnum::WHATSAPP);
            $result       = AskShoppingAssistant::make()->handle($conversation, $question);
            $answer       = [
                'merlin'      => $result['reply'],
                'kind'        => $result['message']->answer_kind?->value,
                'offer'       => $result['message']->hand_over_offer?->value,
                'flags'       => $result['message']->flags,
                'cost'        => (float) $result['message']->cost,
                'model_calls' => (int) $result['message']->model_calls,
                'would_send'  => AnswerWhatsappWithMerlin::isSendable($result['message'], $result['reply'], AnswerWhatsappWithMerlin::showedProducts($result['groups'])),
                'tools'       => collect($result['message']->tool_calls)->pluck('name')->unique()->values()->all(),
            ];
        } catch (Throwable $exception) {
            $answer = ['merlin' => null, 'error' => $exception->getMessage(), 'would_send' => false];
        } finally {
            DB::rollBack();
        }

        return [
            'message_id' => $message->id,
            'shop'       => $shop->code,
            'at'         => $at->copy()->setTimezone($shop->timezoneName())->toDateTimeString(),
            'question'   => $question,
            ...$answer,
            'staff'      => $staff?->message_text,
            'staff_at'   => $staff?->created_at?->copy()->setTimezone($shop->timezoneName())->toDateTimeString(),
        ];
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $ids  = array_filter(array_map('intval', explode(',', (string) $command->option('messages'))));
        $rows = $this->handle((int) $command->option('limit'), (int) $command->option('days'), $ids);
        $out  = $command->option('out') ?: sys_get_temp_dir().'/whatsapp-merlin-replay.jsonl';

        file_put_contents($out, collect($rows)->map(fn ($row) => json_encode($row, JSON_UNESCAPED_UNICODE))->join("\n"));
        chmod($out, 0600);

        $command->info(count($rows).' questions, '.collect($rows)->where('would_send', true)->count().' would be answered, US$'.round(collect($rows)->sum('cost'), 2).' spent. Written to '.$out);

        return 0;
    }
}
