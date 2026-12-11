/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { ref } from "vue"
import axios from "axios"

export interface StaffHandle {
    id: number
    name: string
    handle: string
    avatar: any
    is_bot?: boolean
}

const people = ref<StaffHandle[]>([])
let loading: Promise<void> | null = null

/** Every colleague's @handle, read once per page, so a Verba box can show who is outside the chat (INI-723). */
export const useStaffHandles = () => {
    loading ??= axios.get(route("grp.chat.staff.coworkers.index"), { params: { people: 1 } })
        .then(({ data }) => {
            people.value = (data?.data ?? []).filter((person: StaffHandle) => person.handle && !person.is_bot)
        })
        .catch(() => {
            loading = null
        })

    return people
}
