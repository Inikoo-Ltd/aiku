<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Servers;

use App\Actions\Chat\Staff\Assistant\RequestVerbaApproval;
use App\Actions\Chat\Staff\Assistant\StartVerbaRoutine;
use App\Mcp\Tools\VerbaManageTool;
use App\Mcp\Tools\VerbaSendTool;
use App\Models\SysAdmin\User;
use Generator;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Methods\CallTool;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\ToolInvoker;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;

/**
 * On the address of the routine only the tools of VerbaRoutineServer::isAllowed run. Any other call, previews included,
 * is kept for the person's own yes in Verba: whether a call changes something is not read from its arguments. The one
 * exception is PREVIEWING: those tools change nothing without confirm and then need the token their preview gave, which
 * the routine must see. Before such a change is kept, aiku makes the preview again itself, so the person reads names and
 * texts instead of ids, never what the routine says it is, and the kept call gets the token of that preview, which
 * lives as long as the approval. A new tool goes there only when both are true of it.
 */
class CallToolWithApproval extends CallTool
{
    private const array PREVIEWING = [VerbaSendTool::class, VerbaManageTool::class];

    public function handle(JsonRpcRequest $request, ServerContext $context): Generator|JsonRpcResponse
    {
        /** @var Tool|null $tool */
        $tool = $context->tools()->first(fn (Tool $tool): bool => $tool->name() === ($request->params['name'] ?? null));

        $arguments = (array) ($request->params['arguments'] ?? []);
        if ($tool && (new Request($arguments))->anyFilled(VerbaRoutineServer::REFUSED_ARGUMENTS[$tool::class] ?? [])) {
            return $this->answer($request, $tool, Response::error('A file cannot be sent from here: the person could not see it before saying yes. Nothing was sent. Do not retry with the file.'));
        }
        $previews  = $tool && in_array($tool::class, self::PREVIEWING, true);
        $isPreview = $previews && !(new Request($arguments))->boolean('confirm');

        if (!$tool || $isPreview || VerbaRoutineServer::isAllowed($tool::class)) {
            return parent::handle($request, $context);
        }

        /** @var User $user */
        $user = auth()->user();
        if (!StartVerbaRoutine::isFor($user)) {
            return $this->answer($request, $tool, Response::error('Changes are not possible here for this user. Nothing was changed. Do not retry.'));
        }

        $preview = null;
        if ($previews) {
            $response = $this->invoker()->called(fn () => $tool->handle(new Request(Arr::except($arguments, ['confirm', 'confirm_token', 'request_text']))), $request);
            $previewed = $response->isError() ? [] : (json_decode((string) $response->content(), true) ?? []);
            $preview   = $previewed['preview'] ?? null;
            if (!is_array($preview)) {
                return $this->answer($request, $tool, $response);
            }
            $arguments['confirm_token'] = $previewed['confirm_token'] ?? null;
        }

        $answer = RequestVerbaApproval::run($user, $tool, $arguments, $preview);

        return $this->answer($request, $tool, Response::text($answer));
    }

    private function answer(JsonRpcRequest $request, Tool $tool, Response $response): JsonRpcResponse
    {
        return $this->invoker()->answer($request, $tool, $response);
    }

    private function invoker(): ToolInvoker
    {
        return new class () extends ToolInvoker {
            public function answer(JsonRpcRequest $request, Tool $tool, Response $response): JsonRpcResponse
            {
                return $this->toJsonRpcResponse($request, $response, $this->serializable($tool));
            }

            public function called(callable $handler, JsonRpcRequest $request): mixed
            {
                return $this->callHandler($handler, $request);
            }
        };
    }
}
