<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\EInvoice;

use App\Models\SysAdmin\Organisation;
use App\Services\Gmail\GmailClient;
use App\Services\Gmail\GmailHistoryExpiredException;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Takes in the mail that arrived in an organisation's accounts payable mailbox. History says what was added since the
 * last read; the sweep over the last SWEEP_DAYS days catches whatever a failed job dropped. A message whose PDFs are
 * all filed and read is settled for longer than the sweep, so it is not opened again every run; one that is not
 * settled is handed over again after half an hour.
 */
class FetchAccountsPayableMailbox
{
    use AsAction;

    public const int SWEEP_DAYS = 7;

    public string $commandSignature = 'accounts-payable-mailbox:fetch {organisation? : organisation slug}';

    public function handle(Organisation $organisation): int
    {
        $client = GmailClient::forAccountsPayable($organisation);

        if (!$client) {
            return 0;
        }

        $historyId = Arr::get($organisation->settings, 'accounts_payable.gmail.history_id');

        try {
            $history      = $historyId ? $client->listHistory($historyId) : null;
            $messageIds   = $history['message_ids'] ?? [];
            $newHistoryId = $history['history_id'] ?? $client->profile()['historyId'];
        } catch (GmailHistoryExpiredException) {
            $messageIds   = [];
            $newHistoryId = $client->profile()['historyId'];
        }

        $messageIds = array_unique(array_merge($messageIds, $client->listInboxMessageIds($this->sweepQuery($organisation), 500)));

        $dispatched = 0;
        foreach ($messageIds as $messageId) {
            if (Cache::has(ProcessAccountsPayableEmail::settledKey($organisation, $messageId)) || !Cache::add("accounts-payable-gmail-dispatched:$organisation->id:$messageId", true, now()->addMinutes(30))) {
                continue;
            }

            ProcessAccountsPayableEmail::dispatch($organisation, $messageId);
            $dispatched++;
        }

        $organisation->refresh();
        $settings = $organisation->settings ?? [];
        if (Arr::has($settings, 'accounts_payable.gmail')) {
            data_set($settings, 'accounts_payable.gmail.history_id', $newHistoryId);
            data_set($settings, 'accounts_payable.gmail.last_fetched_at', now()->toIso8601String());
            $organisation->update(['settings' => $settings]);
        }

        return $dispatched;
    }

    /**
     * Archived mail counts too, since staff tidy the inbox in Gmail; never before the day the mailbox was first connected.
     * ponytail: one page of 500 over SWEEP_DAYS; a mailbox getting more PDF mail than that in a week needs paging.
     */
    private function sweepQuery(Organisation $organisation): string
    {
        $connectedAt = Carbon::parse(Arr::get($organisation->settings, 'accounts_payable.gmail.connected_at', now()));

        return 'has:attachment -in:sent -in:drafts -in:spam -in:trash -in:chats after:'.$connectedAt->max(now()->subDays(self::SWEEP_DAYS))->format('Y/m/d');
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $organisations = Organisation::whereNotNull('settings->accounts_payable->gmail->refresh_token')
            ->when($command->argument('organisation'), fn ($query, $slug) => $query->where('slug', $slug))
            ->get();

        $total = 0;
        foreach ($organisations as $organisation) {
            try {
                $total += $this->handle($organisation);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $command->info("Dispatched $total accounts payable email(s) across {$organisations->count()} organisation(s)");

        return 0;
    }
}
