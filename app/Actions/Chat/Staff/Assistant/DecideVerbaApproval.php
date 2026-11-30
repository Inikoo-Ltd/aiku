<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Actions\Chat\Staff\SendStaffBotMessage;
use App\Events\StaffMessageSent;
use App\Http\Middleware\LogMcpRequest;
use App\Mcp\Servers\VerbaRoutineServer;
use App\Models\Chat\VerbaApproval;
use App\Models\SysAdmin\McpRequest;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The person's own yes or no to one kept tool call (INI-460). A yes runs exactly what they were shown, once, with the
 * permissions they have at that moment and never with borrowed ones. It is claimed before it runs, so a double press or a
 * failure never runs it twice. The result goes to them alone, as it can be a preview and not a change.
 */
class DecideVerbaApproval
{
    use AsAction;

    public const int RESULT_LENGTH = 3000;

    public function handle(VerbaApproval $approval, bool $isApproved): string
    {
        $arguments = DB::transaction(function () use ($approval, $isApproved) {
            $locked = VerbaApproval::lockForUpdate()->find($approval->id);
            if (!$locked || !$locked->isPending()) {
                return null;
            }
            $arguments = $locked->arguments['call'] ?? [];
            $locked->update([
                'status'     => $isApproved ? VerbaApproval::STATUS_APPROVED : VerbaApproval::STATUS_DECLINED,
                'arguments'  => null,
                'decided_at' => now(),
            ]);

            return $arguments;
        });

        $approval->refresh();
        if ($arguments !== null) {
            if ($isApproved) {
                $result = $this->runTool($approval, $arguments);
                SendStaffBotMessage::run($approval->user, __('Result of :tool:', ['tool' => $approval->tool]), Str::limit($result, self::RESULT_LENGTH));
            }
            self::announce($approval);
        }

        return $approval->status;
    }

    public static function announce(VerbaApproval $approval): void
    {
        if ($approval->message) {
            StaffMessageSent::dispatch($approval->message->unsetRelation('approval'), 'staff-message-updated');
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function runTool(VerbaApproval $approval, array $arguments): string
    {
        return RunVerbaLookup::actingAs($approval->user, function (User $user) use ($approval, $arguments) {
            $tool = $user->status && $user->can_use_mcp ? VerbaRoutineServer::toolNamed($approval->tool) : null;
            if (!$tool) {
                return __('This is no longer allowed. Nothing was changed.');
            }

            $startedAt = microtime(true);
            try {
                $response = $tool->handle(new Request($arguments));
                $isError  = !$response instanceof Response || $response->isError();
                $text     = $response instanceof Response ? (string) $response->content() : __('It ran, but its result cannot be shown here. Check it in Aiku.');
            } catch (ValidationException $exception) {
                $isError = true;
                $text    = implode(' ', $exception->validator->errors()->all());
            } catch (Throwable $exception) {
                Log::warning('Approved Verba call '.$approval->id.' failed: '.class_basename($exception));
                $isError = true;
                $text    = __('It failed. Part of it may have been done, so check it in Aiku before trying again.');
            }

            McpRequest::create([
                'group_id'    => $user->group_id,
                'user_id'     => $user->id,
                'tool'        => $approval->tool,
                'arguments'   => LogMcpRequest::loggedArguments($approval->tool, $arguments),
                'is_error'    => $isError,
                'duration_ms' => (int) ((microtime(true) - $startedAt) * 1000),
            ]);

            return $text;
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('verbaApproval')->user_id === $request->user()->id
            && StartVerbaRoutine::isFor($request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['approve' => ['required', 'boolean']];
    }

    /**
     * @return array{status: string}
     */
    public function asController(VerbaApproval $verbaApproval, ActionRequest $request): array
    {
        return ['status' => $this->handle($verbaApproval, $request->boolean('approve'))];
    }
}
