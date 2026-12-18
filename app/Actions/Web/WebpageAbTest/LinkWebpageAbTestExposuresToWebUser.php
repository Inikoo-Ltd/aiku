<?php

namespace App\Actions\Web\WebpageAbTest;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class LinkWebpageAbTestExposuresToWebUser
{
    use AsAction;

    /**
     * Carries the arms a browser saw while logged out onto the web user who registers or logs in
     * from it. Checked once a day per browser, so logged-in hits cost one cache read.
     */
    public function handle(string $visitorUuid, int $webUserId): int
    {
        if (!Cache::add('webpage_ab_test_linked_'.$visitorUuid.'_'.$webUserId, true, now()->addDay())) {
            return 0;
        }

        return DB::table('webpage_ab_test_exposures')
            ->where('visitor_uuid', $visitorUuid)
            ->whereNull('web_user_id')
            ->update(['web_user_id' => $webUserId, 'updated_at' => now()]);
    }
}
