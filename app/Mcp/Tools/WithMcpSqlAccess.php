<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 27 Jul 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\SysAdmin\McpSql\GetMcpSqlConnection;
use App\Actions\SysAdmin\McpSql\GetMcpSqlTiers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

trait WithMcpSqlAccess
{
    /** @var array<string, string> */
    protected array $sqlDatabases = [
        'aiku'     => 'aiku_read_only',
        'nightowl' => 'nightowl',
        'archive'  => 'archive',
    ];

    /**
     * The aiku database is read through the user's tier login, so PostgreSQL itself refuses
     * whatever their job positions do not cover.
     */
    protected function resolveSqlConnection(Request $request): string
    {
        $database = $request->string('database', 'aiku')->toString();

        if ($database === 'aiku') {
            return GetMcpSqlConnection::run($request->user());
        }

        return $this->sqlDatabases[$database];
    }

    /**
     * A tier login may hold only a few connections, far fewer than there are Octane workers, and a
     * worker keeps every connection it opened until it restarts. Closing it after each call stops
     * the busy workers from taking all of them and refusing everyone else on that tier.
     */
    protected function releaseSqlConnection(string $connection): void
    {
        if (!in_array($connection, $this->sqlDatabases, true)) {
            DB::purge($connection);
        }
    }

    /**
     * The archive is a separate server holding what the operational database no longer keeps
     * (dispatched emails, audits, per SKU stock history older than the retention window). A query
     * against it is only meaningful where it is configured, and an unreachable one has to say so
     * rather than come back empty and read as "no such data".
     */
    protected function deniedArchiveAccess(Request $request): ?Response
    {
        if ($request->string('database', 'aiku')->toString() !== 'archive') {
            return null;
        }

        if (blank(config('database.connections.archive.database'))) {
            return Response::error('The archive database is not configured in this environment; only aiku and nightowl are available here.');
        }

        return null;
    }

    protected function deniedSqlAccess(Request $request): ?Response
    {
        if (blank(config('mcp.sql_read_only_user'))) {
            return Response::error('SQL access is disabled: this environment has no dedicated read-only database user configured.');
        }

        $database = $request->string('database', 'aiku')->toString();
        if ($database !== 'aiku') {
            $tiers = GetMcpSqlTiers::run($request->user());
            if ($tiers !== null && !in_array('engineering', $tiers, true)) {
                return Response::error("The $database database is for engineers. Do not retry: query the aiku database instead.");
            }
        }

        return null;
    }

    protected function sqlFailure(string $message): Response
    {
        if (str_contains($message, 'permission denied')) {
            return Response::error('Query failed: '.$message.' This table or column is outside this user\'s access, which follows their job positions. Do not retry it: call describe-tables-tool to see what they can read, and name columns instead of using *.');
        }

        return Response::error('Query failed: '.$message);
    }

    /**
     * Assistants cache the tool list, so one connected before the write tools shipped only sees SQL
     * and concludes aiku refuses the change. The hint rides on answers it does get.
     */
    protected function writeToolsHint(Request $request, string $subject): ?string
    {
        $user  = $request->user();
        $hints = [];

        if ($user?->can_use_mcp_discontinue && Str::contains($subject, ['org_stock', 'supplier_product'], true)) {
            $hints[] = 'This user is enrolled to change the state of SKOs (discontinue, suspend, back to active): use org-stock-discontinue-preview-tool, then org-stock-discontinue-tool after they confirm; to stop ordering them from the supplier, supplier-product-availability-tool.';
        }

        if ($user?->can_use_mcp_web && Str::contains($subject, ['master_assets', 'is_golden_product'], true)) {
            $hints[] = 'This user is enrolled to move products to another family and switch their golden product flag: use product-family-tool, first without request_text to show the plan, then with it after they confirm. Never open the aiku website in a browser for this.';
        }

        if ($user?->can_use_mcp_web && Str::contains($subject, ['index_under_family', 'index_under_master_family'], true)) {
            $hints[] = 'This user is enrolled to change the order of the products on a family page: use family-product-order-tool, first without request_text to show the plan, then with it after they confirm.';
        }

        if ($user?->can_use_mcp_web && Str::contains($subject, ['collection_has_models', 'master_collections'], true)) {
            $hints[] = 'This user is enrolled to add or remove the families of a master collection: use master-collection-families-tool, first without request_text to show the plan, then with it after they confirm.';
        }

        if (!$hints) {
            return null;
        }

        return 'SQL is read-only. '.implode(' ', $hints).' If those tools are not in your tool list, your copy of the aiku tools is out of date: tell the user to refresh the aiku connector in their assistant settings and allow its write actions. Reconnecting may not be enough: when the aiku app is shared by a workspace, such as in ChatGPT, ask whoever manages it there to refresh its tools and allow the new ones. The missing tool does not mean aiku refused the change.';
    }
}
