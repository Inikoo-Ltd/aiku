<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Sep 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Ticket;

use App\Actions\DevOps\GitHub\IsCommitOnGitHubMain;
use App\Enums\Helpers\Ticket\TicketCommentTypeEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\Process\Process;

class CloseTicketsAfterDeployment
{
    use AsAction;

    public function handle(?string $deployedCommit = null): int
    {
        $closed = 0;

        Ticket::where('status', TicketStatusEnum::PENDING_DEPLOY)->cursor()->each(function (Ticket $ticket) use (&$closed, $deployedCommit) {
            $fixCommit = data_get($ticket->data, 'deploy_commit');
            if ($fixCommit && $deployedCommit && !$this->isDeployed($fixCommit, $deployedCommit) && !$this->wasRewrittenAndDeployed($ticket, $fixCommit)) {
                return;
            }

            $ticket->update(['data' => Arr::except($ticket->data ?? [], ['deploy_commit'])]);

            $deployComment = $ticket->deployComment()->first();
            if ($deployComment) {
                $deployComment->update(['type' => TicketCommentTypeEnum::COMMENT, 'created_at' => now()]);
                $ticket->touch();

                $author = $deployComment->author;
                PostTicketSlackThreadReply::run($ticket, ($author?->contact_name ?? $author?->email ?? __('Deployment')).': '.Str::limit($deployComment->body, 2000));
                if ($author instanceof User) {
                    NotifyTicketUsers::make()->commented($ticket, $author, $deployComment->body);
                }
            }

            UpdateTicket::make()->action($ticket->refresh(), ['status' => TicketStatusEnum::RESOLVED->value]);
            $closed++;
        });

        return $closed;
    }

    private function isDeployed(string $fixCommit, string $deployedCommit): bool
    {
        $process = new Process(['git', 'merge-base', '--is-ancestor', $fixCommit, $deployedCommit], base_path());
        $process->run();

        return $process->isSuccessful();
    }

    /**
     * A commit this server does not know was either rewritten by a rebase or pushed after the deployment fetched the
     * code. Only GitHub can tell them apart, so without a clear answer the ticket waits for the next deployment.
     */
    private function wasRewrittenAndDeployed(Ticket $ticket, string $fixCommit): bool
    {
        if (empty(data_get($ticket->data, 'commits'))) {
            return false;
        }

        $process = new Process(['git', 'cat-file', '-e', $fixCommit.'^{commit}'], base_path());
        $process->run();

        return !$process->isSuccessful() && IsCommitOnGitHubMain::run($fixCommit) === false;
    }
}
