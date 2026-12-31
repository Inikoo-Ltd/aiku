/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 16 May 2024 13:33:22 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

export interface Timesheet {
    organisation_slug?: any;
    id: string,
    date?: string | null,
    start_at?: string | null,
    end_at?: string | null,
    start_time_local?: string | null,
    end_time_local?: string | null,
    working_duration?: number | null,
    breaks_duration?: number | null,
}
