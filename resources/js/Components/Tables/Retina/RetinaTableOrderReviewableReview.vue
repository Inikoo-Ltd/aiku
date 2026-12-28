<script setup lang="ts">
import Table from "@/Components/Table/Table.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { inject, ref } from "vue"

import Image from "@/Common/Components/Image.vue"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"

import Rating from "primevue/rating"
import Dialog from "@/Components/Utils/Dialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"

import { faStar as falStar } from "@fal"
import { faStar } from "@fas"
import FormReview from "@/Components/Retina/FormReview.vue"
import { notify } from "@kyvg/vue3-notification"
import axios from "axios"
import { router } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import { GridProducts } from "@/Components/Product"

library.add(faStar, falStar)

const props = defineProps<{
    data: {
        rating_labels?: any
        context?: string
    }
    tab?: string
    review_settings : any
}>()

const locale = inject("locale", retinaLayoutStructure)
const isOpenDialog = ref(false)
const selectedItem = ref<any>(null)
const loadingSave = ref(false)
const reviewErrors = ref<Record<string, string[] | string>>({})

const openDialog = (item: any) => {
    selectedItem.value = item
    isOpenDialog.value = true
    reviewErrors.value = {}
}

const saveReview = async () => {
    const review = selectedItem.value?.review || {}
    const isUpdate = false

    const routeName = isUpdate
        ? "retina.models.review.update"
        : "retina.models.review.store"

    const routeParams = isUpdate ? { review: review.review_id } : { order: review.order_id }

    const payload: Record<string, any> = {
        scope: review.scope,
        reviewable_id: review.reviewable_id,
        order_id: review.order_id,
        rating: review.rating,
        rating_a: review.rating_a,
        rating_b: review.rating_b,
        rating_c: review.rating_c,
        rating_d: review.rating_d,
        rating_e: review.rating_e,
        message: review.message,
        is_public: review.is_public,
        images: review.images || [],
    }

    const formData = new FormData()

    Object.entries(payload).forEach(([key, value]) => {
        if (key === "images" && Array.isArray(value)) {
            value.forEach((file: File) => formData.append("images[]", file))
            return
        }

        if (value === null || value === undefined) {
            return
        }

        formData.append(key, value as any)
    })

    try {
        loadingSave.value = true
        reviewErrors.value = {}

        await axios({
            method: isUpdate ? "patch" : "post",
            url: route(routeName, routeParams),
            data: formData,
            headers: { "Content-Type": "multipart/form-data" },
        })

        isOpenDialog.value = false
        router.reload()
        notify({
            title: ctrans("Success"),
            text: ctrans("Review submitted successfully"),
            type: "success",
        })
    } catch (error: any) {
        reviewErrors.value = error?.response?.data?.errors || {}

        notify({
            title: ctrans("Error"),
            text: error?.response?.data?.message || ctrans("Failed to submit review"),
            type: "error",
        })
    } finally {
        loadingSave.value = false
    }
}
</script>

<template>
   <PageHeading :data="data.pageHead"> </PageHeading>
   
    <Table :resource="data" :name="tab" :key="tab" class="mt-5 pt-5 hidden md:block">
        <template #cell(image)="{ item }">
            <div class="flex relative w-8 aspect-square overflow-hidden">
                <Image :src="item.image?.thumbnail" class="w-full h-full object-contain" />
            </div>
        </template>

        <template #cell(asset_name)="{ item }">
            <div class="flex items-center gap-2 text-sm">
                <span v-tooltip="ctrans('code')" class="px-2 py-1 rounded-md bg-gray-100 text-gray-700 font-medium">
                    {{ item.asset_code }}
                </span>
                <span v-tooltip="ctrans('name')">
                    {{ item.asset_name }}
                </span>
            </div>
        </template>

        <template #cell(family_name)="{ item }">
            <div class="flex items-center gap-2 text-sm">
                <span v-tooltip="ctrans('code')" class="px-2 py-1 rounded-md bg-gray-100 text-gray-700 font-medium">
                    {{ item.family_code }}
                </span>
                <span v-tooltip="ctrans('name')">
                    {{ item.family_name }}
                </span>
            </div>
        </template>

        <template #cell(price)="{ item }">
            <div class="text-right">
                <span v-if="item.price !== null">{{ locale.currencyFormat(item.currency_code || '', item.price)
                    }}</span>
            </div>
        </template>

        <template #cell(review_rating)="{ item }">
            <div class="flex justify-end cursor-pointer rating" @click="openDialog(item)">
                <Rating v-if="item.review.review_id" v-model="item.review_rating" :disabled="true" />
                <Button v-else
                    :label="tab === 'product_reviews' ? ctrans('Rate this product') : ctrans('Rate this family')" />
            </div>
        </template>
    </Table>

    <GridProducts :resource="data" :preserve-scroll="true" class="mt-5 md:hidden" :name="tab"
        :gridClass="'grid grid-cols-1'">
        <template #card="{ item }">
            <div class="rounded-xl border border-gray-200 bg-white p-3">
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <span class="inline-block rounded-md bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">
                            {{ tab === 'product_reviews' ? item.asset_code : item.family_code }}
                        </span>

                        <p class="mt-1 line-clamp-2 text-sm text-gray-700 px-1">
                            {{ tab === 'product_reviews' ? item.asset_name : item.family_name }}
                        </p>

                        <div v-if="item.quantity_ordered !== null" class="mt-1 text-sm font-medium px-1">
                          {{ ctrans("Quantity ordered") }}:  {{ item.quantity_ordered }}
                        </div>
                    </div>
                </div>

                <div class="mt-3  flex justify-end border-t border-gray-100 pt-3">
                    <div class="cursor-pointer rating" @click="openDialog(item)">
                        <Rating v-if="item.review.review_id" v-model="item.review_rating" :disabled="true" />
                        <Button v-else size="xs"
                            :label="tab === 'product_reviews' ? ctrans('Rate this product') : ctrans('Rate this family')" />
                    </div>
                </div>
            </div>
        </template>
    </GridProducts>

    <Dialog v-model:visible="isOpenDialog" modal :header="`${tab === 'product_reviews' ? ctrans('Rate this product') : ctrans('Rate this family')} (${tab === 'product_reviews' ? selectedItem?.asset_code : selectedItem?.family_code})`"
        :style="{ width: '60rem' }" :breakpoints="{
            '1200px': '70vw',
            '992px': '85vw',
            '576px': '95vw'
        }" :content-style="{ overflow: 'auto' }">
        <FormReview v-if="selectedItem" v-model="selectedItem.review" :review_settings :type="data.context || ''"
            :schema="data.rating_labels" :disabled="selectedItem?.review?.review_id ? true : false"
            :errors="reviewErrors" />
        <template #footer v-if="!selectedItem?.review?.review_id">
            <div class="flex justify-end gap-5">
                <Button :label="ctrans('Close')" type="secondary" @click="isOpenDialog = false" />
                <Button :label="ctrans('Save')" type="save" :loading="loadingSave" @click="saveReview" />
            </div>
        </template>
    </Dialog>
</template>

<style scoped>
:deep(.rating .p-rating-option-active .p-rating-icon) {
    color: #f59e0b !important;
}
</style>
