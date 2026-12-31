<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import SetVisibleList from "@/Components/DepartmentAndFamily/SetVisibleList.vue"
import EditPreviewBluprintData from "@/Components/DepartmentAndFamily/EditPreviewBluprintData.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import ConfirmDialog from "@/Components/Utils/ConfirmDialog.vue"
import { notify } from "@kyvg/vue3-notification"
import { router, Head } from "@inertiajs/vue3"
import { useConfirm } from "@/Composables/useConfirm"
import Message from "primevue/message"
import SelectButton from "@/Components/Pure/SelectButton.vue"

import { faExclamationTriangle } from "@fortawesome/free-solid-svg-icons"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

import { capitalize } from "@/Composables/capitalize"
import type { routeType } from "@/types/route"
import { faInfoCircle } from "@fas"

const props = defineProps<{
    title: string,
    pageHead: object,
    productCategory: {
        data: Record<string, any>
    },
    families: {
        data: Record<string, any>
    },
    updateRoute: routeType,
    upload_image_route: routeType,
    web_block_types: {
        data: any[]
    }
}>()

const confirm = useConfirm("follow-master")

const options = [
    { name: "Follow Master", value: true },
    { name: "Stand-alone", value: false }
]

const onSaveAll = () => {
    router.patch(
        route(props.updateRoute.name, {
            ...props.updateRoute.parameters
        }),
        {
            follow_master: props.productCategory.data.follow_master
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                notify({
                    title: ctrans("Saved successfully"),
                    text: ctrans("Your follow master setting has been updated."),
                    type: "success"
                })
            },
            onError: (errors) => {
                console.error("Save failed:", errors)
                notify({
                    title: ctrans("Failed to save"),
                    text: ctrans("Please check your input and try again."),
                    type: "error"
                })
            }
        }
    )
}


const confirmFollowMaster = (item) => {
    confirm.require({
        message: item
            ? ctrans("By following the master, this data will be synced from the master source and cannot be edited manually.")
            : ctrans("By setting this as Stand-alone, you will need to manage and edit the blueprint yourself."),
        header: item
            ? ctrans("Follow Master Data?")
            : ctrans("Set as Stand-alone?"),
        icon: "fal fa-exclamation-triangle",
        group: "follow-master",
        rejectProps: {
            label: ctrans("Cancel"),
            severity: "secondary",
            outlined: true
        },
        acceptProps: {
            label: ctrans("Save"),
            severity: "primary"
        },
        accept: () => {
            onSaveAll()
        }
    })
}

</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="px-4 pb-8 m-5">


        <div class="grid grid-cols-1 lg:grid-cols-[30%_1fr] gap-6 mt-4">
            <div>
                <SelectButton
                    v-model="productCategory.data.follow_master"
                    @update:model-value="(item)=>confirmFollowMaster(item)"
                    :options="options"
                    optionLabel="name"
                    optionValue="value"
                    :allowEmpty="false"
                    class="mb-4"
                />

                <EditPreviewBluprintData :title="productCategory.data.type !== 'family' ? ctrans('Department') : ctrans('Family')"
                                         :data="productCategory.data" :update_route="updateRoute" :web_block_types="web_block_types"
                                         :upload_image_route="upload_image_route" :disabled="productCategory.data.follow_master" />
            </div>

            <SetVisibleList
                :title="productCategory.data.type != 'family' ? ctrans('Family List') : ctrans('Products List')"
                :list_data="families.data"
                :update-route="updateRoute"
                :disabled="productCategory.data.follow_master"
            />
        </div>
    </div>

    <ConfirmDialog group="follow-master">
        <template #icon>
            <FontAwesomeIcon :icon="faExclamationTriangle" class="text-yellow-500" fixed-width />
        </template>
    </ConfirmDialog>
</template>
