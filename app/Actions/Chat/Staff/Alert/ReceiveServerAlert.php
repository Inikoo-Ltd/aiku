<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Alert;

use App\Models\SysAdmin\Group;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Server scripts (devops/disk-alert.sh) post here with a plain curl and the shared token, so a server problem lands in
 * every group's Alerts feed. state=resolved closes the open alert with the same key. When aiku itself is down this cannot
 * answer: the scripts keep their own channel outside aiku for that (INI-624).
 */
class ReceiveServerAlert
{
    use AsAction;

    /**
     * Server keys live apart from aiku's own (monitor:*), so a server script can never resolve or add to those.
     */
    public const string KEY_PREFIX = 'server:';

    /**
     * @return array<int, int>
     */
    public function handle(string $key, string $state, string $title, string $body = ''): array
    {
        $key      = self::KEY_PREFIX.$key;
        $alertIds = [];
        $failed   = null;
        foreach (Group::pluck('id') as $groupId) {
            try {
                $alert = $state === 'resolved'
                    ? ResolveStaffAlert::byKey($groupId, $key, RaiseStaffAlert::text($title, $body))
                    : RaiseStaffAlert::run($groupId, $title, $body, $key);
            } catch (Throwable $e) {
                $failed = $e;

                continue;
            }
            if ($alert) {
                $alertIds[] = $alert->id;
            }
        }
        if ($failed) {
            throw $failed;
        }

        return $alertIds;
    }

    public function authorize(ActionRequest $request): bool
    {
        $token = (string) config('services.server_alerts.token');

        return $token !== '' && hash_equals($token, (string) $request->bearerToken());
    }

    public function rules(): array
    {
        return [
            'key'   => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'in:firing,resolved'],
            'title' => ['required', 'string', 'max:255'],
            'body'  => ['nullable', 'string', 'max:4000'],
        ];
    }

    public function asController(ActionRequest $request): array
    {
        $data = $request->validated();

        return ['alerts' => $this->handle($data['key'], $data['state'], $data['title'], (string) ($data['body'] ?? ''))];
    }
}
