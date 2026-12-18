<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Mcp\Tools\MyAccessTool;
use App\Mcp\Tools\OrderStatusTool;
use App\Mcp\Tools\ProductLookupTool;
use App\Mcp\Tools\StockLevelsTool;
use App\Mcp\Tools\TicketsTool;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Runs one of the fixed read-only MCP tools as a given person, outside an MCP request: the tools read the person from the
 * auth user resolver, which is put back afterwards with the permissions team, so nothing of one person is left in the
 * queue worker. Roles are read fresh. The list is fixed on purpose: no SQL, no Verba messages and nothing that writes.
 */
class RunVerbaLookup
{
    use AsObject;

    public const array TOOLS = [
        MyAccessTool::class,
        ProductLookupTool::class,
        StockLevelsTool::class,
        OrderStatusTool::class,
        TicketsTool::class,
    ];

    public const int RESULT_LENGTH = 20000;

    /**
     * The commerce tools hide from people with SQL access only to steer their own assistant, so that is not asked here;
     * the tickets tool checks who may use it nowhere else.
     *
     * @param  array<int, string>|null  $only  the look-ups a Verba agent was given; null for all of them
     *
     * @return array<string, Tool>
     */
    public static function toolsFor(User $user, ?array $only = null): array
    {
        return collect(self::TOOLS)
            ->reject(fn (string $tool) => $tool === TicketsTool::class && !Ticket::canUseAssistant($user))
            ->map(fn (string $tool) => app($tool))
            ->keyBy(fn (Tool $tool) => $tool->name())
            ->when($only !== null, fn ($tools) => $tools->only($only))
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function names(): array
    {
        return array_map(fn (string $tool) => app($tool)->name(), self::TOOLS);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function handle(User $user, string $name, array $arguments): string
    {
        return self::actingAs($user, function (User $user) use ($name, $arguments) {
            try {
                $tool = self::toolsFor($user)[$name] ?? null;

                return $tool
                    ? Str::limit($this->withoutPictures((string) $tool->handle(new Request($arguments))->content()), self::RESULT_LENGTH)
                    : 'This person cannot use that tool.';
            } catch (ValidationException $exception) {
                return 'Wrong arguments: '.implode(' ', $exception->validator->errors()->all());
            }
        });
    }

    /**
     * The person is read again, so borrowed permissions never apply.
     *
     * @template T
     *
     * @param  callable(User): T  $callback
     *
     * @return T
     */
    public static function actingAs(User $user, callable $callback): mixed
    {
        $auth             = app('auth');
        $previousResolver = $auth->userResolver();
        $previousTeam     = getPermissionsTeamId();
        $user             = User::findOrFail($user->id);

        $auth->resolveUsersUsing(fn () => $user);
        setPermissionsTeamId($user->group_id);

        try {
            return $callback($user);
        } finally {
            $auth->resolveUsersUsing($previousResolver);
            setPermissionsTeamId($previousTeam);
        }
    }

    /**
     * Ticket answers carry every avatar and icon in many sizes, which would fill the result before the comments.
     */
    private function withoutPictures(string $content): string
    {
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            return $content;
        }

        $clean = function (array $values) use (&$clean): array {
            $kept = [];
            foreach ($values as $key => $value) {
                if (is_string($key) && preg_match('/avatar|icon/', $key)) {
                    continue;
                }
                $kept[$key] = is_array($value) ? $clean($value) : $value;
            }

            return $kept;
        };

        return (string) json_encode($clean($decoded), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
