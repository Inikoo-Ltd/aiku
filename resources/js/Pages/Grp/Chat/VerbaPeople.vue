<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { ref } from "vue"
import axios from "axios"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faAddressBook, faCommentLines } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faAddressBook, faCommentLines)

type PersonRow = {
    key: string
    user_id: number | null
    name: string
    is_current: boolean
    last_dm: { at: string; url: string } | null
}

defineProps<{
    title: string
    pageHead: PageHeadingTypes
    people: object
}>()

const busyKey = ref<string | null>(null)
const errorKey = ref<string | null>(null)
const message = async (person: PersonRow) => {
    if (busyKey.value || !person.user_id) return
    busyKey.value = person.key
    errorKey.value = null
    try {
        const { data } = await axios.post(route("grp.chat.staff.conversations.store"), { user_ids: [person.user_id] })
        router.visit(route("grp.chat.staff.show", data.data.ulid))
    } catch {
        errorKey.value = person.key
    } finally {
        busyKey.value = null
    }
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <div class="verba-people-heading bg-[var(--vx-sidebar,#3f0e40)] text-[var(--vx-sidebar-strong,#ffffff)]">
        <PageHeading :data="pageHead" />
    </div>

    <div class="px-4 pb-8">
        <Table :resource="people" name="people">
            <template #cell(name)="{ item }">
                <span class="whitespace-nowrap" :class="item.is_current ? 'text-gray-800' : 'text-gray-500'">
                    {{ item.name }}
                    <span v-if="!item.is_current" class="ml-1 text-xs text-gray-400">{{ ctrans("Ex-staff") }}</span>
                </span>
            </template>
            <template #cell(last_dm)="{ item }">
                <Link v-if="item.last_dm" :href="item.last_dm.url" class="whitespace-nowrap text-gray-700 underline decoration-gray-300 hover:text-gray-900">
                    {{ useFormatTime(item.last_dm.at, { formatTime: "short-datetime" }) }}
                </Link>
            </template>
            <template #cell(actions)="{ item }">
                <div class="flex h-7 items-center justify-end gap-2">
                    <template v-if="item.is_current && item.user_id">
                    <span v-if="errorKey === item.key" class="text-xs text-red-600" role="alert">{{ ctrans("That did not work. Try again.") }}</span>
                    <Button type="tertiary" size="xs" :label="ctrans('Message')" :disabled="busyKey !== null" @click="message(item)">
                        <template #icon>
                            <LoadingIcon v-if="busyKey === item.key" />
                            <FontAwesomeIcon v-else icon="fal fa-comment-lines" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    </template>
                </div>
            </template>
        </Table>
    </div>
</template>

<style scoped>
.verba-people-heading :deep(*) {
    color: inherit;
}
</style>
