<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 05:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Enums\CRM\Livechat\ChatAiRunKindEnum;
use App\Models\Chat\ChatAiRun;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * The tokens a Claude routine run counted from its own transcripts (INI-621), one row per model for
 * the run itself and one per model for its workers. Null when a run did not count them.
 */
trait WithRunTokens
{
    private const array TOKEN_COUNTS = ['transcripts', 'input', 'cache_write_5m', 'cache_write_1h', 'cache_read', 'output'];

    /**
     * Never refused: a run that counted wrong must still finish, or its chats stay claimed.
     *
     * @return list<array<string, int|string>>|null
     */
    private function tokens(Request $request): ?array
    {
        $rows  = $request->get('tokens');
        $valid = Validator::make(['tokens' => $rows], [
            'tokens'         => ['required', 'array', 'list', 'max:20'],
            'tokens.*'       => ['array'],
            'tokens.*.by'    => ['required', 'in:main,workers'],
            'tokens.*.model' => ['required', 'string', 'max:80'],
            ...collect(self::TOKEN_COUNTS)->mapWithKeys(fn (string $count) => ["tokens.*.$count" => ['required', 'integer', 'min:0', 'max:100000000000']])->all(),
        ])->passes();

        return $valid ? array_map(fn (array $row) => [
            'by'    => $row['by'],
            'model' => $row['model'],
            ...collect(self::TOKEN_COUNTS)->mapWithKeys(fn (string $count) => [$count => (int) $row[$count]])->all(),
        ], $rows) : null;
    }

    private function tokensSchema(JsonSchema $schema, string $when): mixed
    {
        return $schema->array()->items($schema->object([
            'by' => $schema->string()->enum(['main', 'workers']),
            'model' => $schema->string(),
            ...collect(self::TOKEN_COUNTS)->mapWithKeys(fn (string $count) => [$count => $schema->integer()])->all(),
        ]))->description($when.': the rows the token counting script of your instructions printed, exactly as printed. Leave it out when the script failed: never estimate');
    }

    /**
     * The last call of a run aiku saved when it started the routine (ChatAiRunKindEnum::startedByAiku).
     */
    private function finishStartedRun(Request $request, ChatAiRunKindEnum $kind, string $result, string $channel): Response
    {
        $run    = ChatAiRun::where('group_id', $request->user()->group_id)->where('kind', $kind)->find($request->integer('finish_run'));
        $tokens = $this->tokens($request);

        if (!$run || !$run->finishWith($result, $channel, max(0, $request->integer('results')), $tokens)) {
            return Response::error('No open run with that id: it was finished already, or it is not a run of this routine. Nothing was recorded. Stop now.');
        }

        return Response::json(['done' => 'finish_run', 'tokens_saved' => $tokens !== null, 'next' => 'Stop now. This run is finished.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function finishRunSchema(JsonSchema $schema, string $results): array
    {
        return [
            'finish_run' => $schema->integer()->description('Only as the last call of a run, with the run id aiku gave when it started the run: records it with results and tokens; nothing else in the call is done'),
            'results'    => $schema->integer()->description("With finish_run: how many $results, 0 if none"),
            'tokens'     => $this->tokensSchema($schema, 'With finish_run'),
        ];
    }
}
