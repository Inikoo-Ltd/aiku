<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 05:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;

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
}
