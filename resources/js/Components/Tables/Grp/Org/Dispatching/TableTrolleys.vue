<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 19 Mar 2023 16:45:18 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import Table from '@/Components/Table/Table.vue'
import { ctrans } from '@/Composables/useTrans'
import Icon from '@/Components/Icon.vue'
import { notify } from '@kyvg/vue3-notification';
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ref } from 'vue';

defineProps<{
    data: {}
    tab?: string
}>()

const isLoadingDelete = ref(null);


function trolleyRoute(trolley: {}) {
    switch (route().current()) {
        case 'grp.org.warehouses.show.dispatching.trolleys.index':
            return route(
                'grp.org.warehouses.show.dispatching.trolleys.show',
                [route().params['organisation'], route().params['warehouse'], trolley.slug])
        default:
            return route(
                'grp.org.warehouses.show.dispatching.trolleys.index',
                [trolley.organisation_slug, trolley.slug])
    }
}

const deliveryNoteRoute = (trolley: {}) => {
    switch (route().current()) {
        case 'grp.org.warehouses.show.dispatching.trolleys.show':
        case 'grp.org.warehouses.show.dispatching.trolleys.index':
            return route(
                'grp.org.warehouses.show.dispatching.delivery_notes.show',
                {
                    organisation: route().params['organisation'],
                    warehouse: route().params['warehouse'],
                    deliveryNote: trolley.current_delivery_note.slug
                })
        default:
            return '#'
    }
}

const pickingSessionRoute = (trolley: {}) => {
    switch (route().current()) {
        case 'grp.org.warehouses.show.dispatching.trolleys.show':
        case 'grp.org.warehouses.show.dispatching.trolleys.index':
            return route(
                'grp.org.warehouses.show.dispatching.picking_sessions.show',
                {
                    organisation: route().params['organisation'],
                    warehouse: route().params['warehouse'],
                    pickingSession: trolley.current_picking_session.slug
                })
        default:
            return '#'
    }
}

const deleteTrolley = (trolley: any) => {
	router.delete(route('grp.models.trolleys.delete', {
					trolley: trolley.id
	}), {
		onStart: () => {
			isLoadingDelete.value = trolley.id;
		},
		onSuccess: () => {
			notify({
				title: ctrans("Success"),
				text: ctrans("Trolley has been successfully deleted"),
				type: "success",
			})
		}, 
		onError: (err) => {
			const errMsg = err.trolley;
			notify({
				title: ctrans("Failed"),
				text: errMsg ??  ctrans("Failed to delete Trolley"),
				type: "error",
			})
		}, 
		onFinish: () => {
			isLoadingDelete.value = null;
		}
	})
}
</script>

<template>
    <Table :resource="data" :name="tab" class="mt-5">
        <!-- Column: Name -->
        <template #cell(name)="{ item: trolley }">
            <Link :href="trolleyRoute(trolley)" class="primaryLink">
                {{ trolley['name'] }}
            </Link>
        </template>

        <!-- Column: Current Delivery Note -->
        <template #cell(current_delivery_note)="{ item: trolley }">
            <Link v-if="trolley['current_delivery_note']" :href="deliveryNoteRoute(trolley)" class="primaryLink w-fit">
                {{ trolley['current_delivery_note']['reference'] }}
                <Icon :data="trolley['current_delivery_note']['state_icon']" />
                <span v-tooltip="ctrans('Number of the total items')" class="tabular-nums">
                    ({{ trolley['current_delivery_note']['number_items'] }}
                        {{ trolley['current_delivery_note']['number_items'] > 1 ? ctrans('items') : ctrans('item') }})
                </span>
            </Link>
            <Link v-else-if="trolley['current_picking_session']" :href="pickingSessionRoute(trolley)" class="primaryLink w-fit">
                {{ ctrans('Picking session') }} {{ trolley['current_picking_session']['reference'] }}
            </Link>
            <span v-else class="italic text-xs opacity-60">
                {{ ctrans('No current delivery note') }}
            </span>
        </template>

		<template #cell(actions)="{item: trolley}">
			<Button
				v-if="!trolley.current_delivery_note?.id && !trolley.current_picking_session?.id"
				v-tooltip="ctrans('Delete trolley')"
				@click="deleteTrolley(trolley)"
				:type="'negative'"
				icon="fal fa-skull"
				:size="'xs'"
				:loading="isLoadingDelete == trolley.id"
			/>
		</template>
    </Table>
</template>
