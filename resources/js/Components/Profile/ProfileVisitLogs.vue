<script setup lang='ts'>
import DataTable from '@/Components/Pure/DataTable/DataTable.vue'
import Column from '@/Components/Pure/DataTable/Column.vue'


import AddressLocation from "@/Components/Elements/Info/AddressLocation.vue"
import UserAgent from "@/Components/Elements/Info/UserAgent.vue"
import { useFormatTime } from '@/Composables/useFormatTime'

const props = defineProps<{
    data: {}
}>()
</script>

<template>
    <div>
        <!-- Profile Visit Logs -->

        <DataTable
            ref="_dt"
            :value="data.data"
            dataKey="id"
            :paginator="true"
            :rows="15"
            scrollable
            removableSort
            :rowsPerPageOptions="[15, 25, 40]"
        >
            <Column field="username" header="Username" sortable class="overflow-hidden transition-all">
            </Column>


            <Column field="user_agent" header="User Agent" class="overflow-hidden transition-all">
                <template #body="{ data }">
                    <UserAgent :data="data.user_agent" />
                </template>
            </Column>

            <Column field="location" header="Location" sortable class="overflow-hidden transition-all">
                <template #body="{ data }">
                    <AddressLocation :data="data.location" />
                </template>
            </Column>

            <Column field="datetime" header="Date" sortable class="overflow-hidden transition-all">
                <template #body="{ data }">
                    {{ useFormatTime(data.datetime) }}
                </template>
            </Column>

        </DataTable>
    </div>
</template>