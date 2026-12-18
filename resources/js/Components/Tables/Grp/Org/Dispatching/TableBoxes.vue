<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import type { Table as TableTS } from "@/types/Table"
import type { routeType } from "@/types/route"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import { ctrans } from "@/Composables/useTrans"

defineProps<{
    data: TableTS
    tab?: string
    canEdit?: boolean
}>()

interface BoxRow {
    name: string
    edit_route: routeType
    delete_route: routeType & { method: string }
}
</script>

<template>
    <Table :resource="data" :name="tab" class="mt-5">
        <template #cell(name)="{ item: box }: { item: BoxRow }">
            <Link v-if="canEdit" :href="route(box.edit_route.name, box.edit_route.parameters)" class="primaryLink">
                {{ box.name }}
            </Link>
            <span v-else>{{ box.name }}</span>
        </template>

        <template #cell(actions)="{ item: box }: { item: BoxRow }">
            <ModalConfirmationDelete
                v-if="canEdit"
                :routeDelete="box.delete_route"
                :title="ctrans('Delete the box :name?', { name: box.name })"
                :description="ctrans('It is taken off the preset sizes of the parcel windows. Parcels already sent keep their sizes.')"
            >
                <template #default="{ changeModel }">
                    <Button @click="() => changeModel()" type="negative" icon="fal fa-trash-alt" size="xs" :aria-label="ctrans('Delete')" />
                </template>
            </ModalConfirmationDelete>
        </template>
    </Table>
</template>
