<script setup lang="ts">
import { offerEndAt, offerQuickIntervalEnd } from "@/Composables/useOffers"

import Button from '@/Components/Elements/Buttons/Button.vue'
import Modal from '@/Components/Utils/Modal.vue'
import { ref, computed, inject, watch, nextTick } from 'vue'
import RadioButton from '@/Components/Pure/RadioButton.vue'
import InputNumber from "@/Components/Pure/InputNumber.vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { reset } from 'laravel-vue-i18n'
import { ctrans } from '@/Composables/useTrans'
import { notify } from '@kyvg/vue3-notification'
import { router } from '@inertiajs/vue3'
import PureInput from '../Pure/PureInput.vue'
import PureMultiselectInfiniteScroll from '../Pure/PureMultiselectInfiniteScroll.vue'
import InformationIcon from '../Utils/InformationIcon.vue'
import axios from 'axios'

const props = defineProps<{
    shop_data: {
        id: number
        slug: string
        currency_code: string
        organisation?: string
        offercampaign?: string
    }
}>()

const isOpenModal = ref(false)

const openModal = () => {
    resetForm()
    startDate.value = today
    isOpenModal.value = true
}
const closeModal = () => {
    isOpenModal.value = false
    resetForm()
}

const isLoadingSubmit = ref(false)

const typeOffer = ref('quantity')
const offerQtyItems = ref<number | null>(1)
const offerAmount = ref<number | null>(0)
const discountPercentage = ref<number | null>(null)
const dateType = ref<'permanent' | 'interval'>('permanent')
const collectionId = ref<number | null>(null)
const collectionRoute = {
    name: 'grp.json.shop.catalogue.collections',
    parameters: { shop: props.shop_data.slug, scope: props.shop_data.slug }
}

const today = new Date(new Date().setHours(0, 0, 0, 0))

const offerLabel = ref('')
const startDate = ref<Date | null>(today)
const endTime = ref<Date | null>(null)
const endDate = ref<Date | null>(null)

const quickIntervalDays = ref<number | null>(null)

const quickIntervalPresets = [1,2,3,7]

let isApplyingPreset = false

const applyQuickInterval = (days: number) => {
    isApplyingPreset = true
    dateType.value = 'interval'

    const start = startDate.value ? new Date(startDate.value) : new Date(today)
    const end = offerQuickIntervalEnd(start, days)

    startDate.value = start
    endDate.value = end
    quickIntervalDays.value = days

    nextTick(() => {
        isApplyingPreset = false
    })
}

const submitShopOffer = () => {
    isLoadingSubmit.value = true

    const payload =  {
        name: offerLabel.value,
        type: typeOffer.value,
        trigger_data_item_quantity: offerQtyItems.value != null ? Math.floor(offerQtyItems.value) : null,
        trigger_data_item_amount: offerAmount.value,
        percentage_off: discountPercentage.value != null ? discountPercentage.value / 100 : null,
        collection_id: collectionId.value,
        duration: dateType.value,
        start_at: formatDate(startDate.value),
        end_at: dateType.value === 'interval' ? offerEndAt(formatDate(endDate.value), endTime.value) : null,
    }

    axios.post(
        route('grp.models.shop_offer.store', {
            shop: props.shop_data.id,
        }),
       payload,
    )
    .then((response) => {
        notify({
            title: ctrans("Success"),
            text: ctrans("Successfully submit the data"),
            type: "success"
        })
        resetForm()
        isOpenModal.value = false

        router.visit(route('grp.org.shops.show.discounts.campaigns.offer.show', {
            organisation: props.shop_data.organisation,
            shop: props.shop_data.slug,
            offerCampaign: props.shop_data.offercampaign,
            offer: response.data.slug
        }))
    })
    .catch((error) => {
        const errors = error.response?.data?.errors || {}
        const errMsg = Object.values(errors).join('. ') || ctrans("Failed to submit the data, please try again")
        notify({
            title: ctrans("Something went wrong"),
            text: errMsg,
            type: "error"
        })
    })
    .finally(() => {
        isLoadingSubmit.value = false
    })
}

function formatDate(date: Date | null) {
    if (!date) return null

    const year = date.getFullYear()
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const day = String(date.getDate()).padStart(2, '0')

    return `${year}-${month}-${day}`
}

const resetForm = () => {
    offerLabel.value = ''
    typeOffer.value = 'quantity'
    dateType.value = 'permanent'
    startDate.value = today
    endDate.value = null
    endTime.value = null
    discountPercentage.value = null
    offerAmount.value = 0
    offerQtyItems.value = 1
    collectionId.value = null
}

const isFormInvalid = computed(() => {
    if (!offerLabel.value) return true
    if (!discountPercentage.value) return true
    if (typeOffer.value === 'quantity' && !offerQtyItems.value) {
        return true
    }

    if (typeOffer.value === 'amount' && !offerAmount.value) {
        return true
    }

    if (!startDate.value) return true

    if (dateType.value === 'interval' && !endDate.value) return true

    return false
})

watch(typeOffer, (val) => {
    offerQtyItems.value = 1
    if (val === 'quantity') {
        offerAmount.value = 0
    }
})


watch(dateType, (val) => {
    if (val === 'permanent') {
        endDate.value = null
        endTime.value = null
        quickIntervalDays.value = null
    }
})

watch([startDate, endDate], () => {
    if (!isApplyingPreset) {
        quickIntervalDays.value = null
    }
})

resetForm();
</script>

<template>
    <div>
        <Button :label="ctrans('Create Shop Offer')" @click="openModal" icon="fas fa-badge-percent" />

        <Modal :isOpen="isOpenModal" width="w-full max-w-2xl" @close="closeModal">
            <div class="p-1 space-y-3">
                <h2 class="text-2xl font-bold mb-4 text-center">
                    {{ ctrans('Create Shop Offer') }}
                </h2>

                <!-- offer name -->
                <div class="space-y-2">
                    <label for="amount" class="font-medium mb-2 flex items-center gap-x-1">
                        <FontAwesomeIcon icon="fas fa-asterisk"
                            class="font-light text-xs text-red-400 align-middle" fixed-width />

                        {{ ctrans('Offer name') }}:
                    </label>

                    <PureInput v-model="offerLabel" :placeholder="ctrans('Enter offer name')" />
                </div>

                <div class="space-y-2">
                    <div class="font-medium mb-2 flex items-center gap-x-1">
                        <FontAwesomeIcon icon="fas fa-asterisk" class="font-light text-xs text-red-400 align-middle" fixed-width />
                        {{ ctrans('Select offer type') }}:
                    </div>

                    <div class="flex items-stretch gap-x-8">
                        <div class="space-y-2 flex-1">
                            <div class="flex items-center gap-2">
                                <RadioButton v-model="typeOffer" inputId="type-quantity" name="quantity"
                                    value="quantity" size="small" />
                                <label for="type-quantity" class="cursor-pointer">
                                    {{ ctrans('All Orders') }}
                                </label>
                            </div>
                        </div>
                        
                        <div class="space-y-2 flex-1">
                            <div class="flex items-center gap-2">
                                <RadioButton v-model="typeOffer" inputId="type-amount" name="amount" value="amount"
                                    size="small" />
                                <label for="type-amount" class="cursor-pointer">{{ ctrans('By minimum amount')
                                    }}</label>
                            </div>
                            <InputNumber v-if="typeOffer === 'amount'" v-model="offerAmount" fluid
                                inputId="offer_amount" mode="currency" inputClass="w-full"
                                :placeholder="ctrans('Enter minimum amount')"
                                :currency="props.shop_data.currency_code" locale="en-US" class="w-full" />
                        </div>
                    </div>
                </div>
                
                <div class="space-y-2">
                    <label class="font-medium mb-2 flex items-center gap-x-1">
                        {{ ctrans('Only products in collection') }}
                        <InformationIcon :information="ctrans('Leave empty to discount every product in the order')" />:
                    </label>
                    <PureMultiselectInfiniteScroll v-model="collectionId" :fetchRoute="collectionRoute" valueProp="id" labelProp="name" />
                </div>

                <!-- Section: Discount -->
                <div class="space-y-2">
                    <div class="font-medium flex items-center gap-x-1">
                        <FontAwesomeIcon icon="fas fa-asterisk" class="font-light text-xs text-red-400 align-middle" fixed-width />
                        {{ ctrans('Discount') }}:
                    </div>

                    <InputNumber v-model="discountPercentage" inputId="offer_discount"
                        :placeholder="ctrans('Enter percentage')" suffix="%" :min="0" :max="100" class="w-full" />
                </div>

                 <!-- Section: Offer Duration -->
                <div class="space-y-3">
                    <div class="font-medium flex items-center gap-x-1">
                        <FontAwesomeIcon icon="fas fa-asterisk" class="font-light text-xs text-red-400 align-middle" fixed-width />
                        {{ ctrans('Offer Duration') }}:
                    </div>

                    <div class="flex flex-wrap items-center gap-x-4">
                        <label for="permanent" class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer transition-colors" 
                        :class="dateType === 'permanent' ? 'border-green-500 bg-green-50 text-green-700 font-semibold' : 'border-gray-200 hover:border-gray-300'">
                            <RadioButton v-model="dateType" inputId="permanent" value="permanent" />
                            <span>{{ ctrans('Permanent') }}</span>
                        </label>

                        <label for="interval" class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer transition-colors" 
                        :class="dateType === 'interval' ? 'border-green-500 bg-green-50 text-green-700 font-semibold' : 'border-gray-200 hover:border-gray-300'">
                            <RadioButton v-model="dateType" inputId="interval" value="interval" />
                            <span>{{ ctrans('Interval') }}</span>
                        </label>

                        <button v-if="dateType === 'interval'" v-for="days in quickIntervalPresets" :key="days" type="button" @click="applyQuickInterval(days)" class="px-3.5 py-2.5 rounded-lg border text-sm cursor-pointer transition-colors" 
                        :class="quickIntervalDays === days ?'border-green-500 bg-green-50 text-green-700 font-semibold' : 'border-gray-200 hover:border-gray-300'">
                        {{ ctrans(':count day', { count: String(days) }) }}

                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Start Date -->
                        <div class="space-y-2">
                            <label class="font-medium block">
                                <FontAwesomeIcon icon="fas fa-asterisk"
                                    class="font-light text-xs text-red-400 align-middle" fixed-width />
                                {{ ctrans('Start Date') }}
                                <InformationIcon
                                    :information="ctrans('If start date is empty, will start immediately')" />:
                            </label>

                            <DatePicker v-model="startDate" :minDate="today" showIcon dateFormat="yy-mm-dd" class="w-full"
                                :placeholder="ctrans('Select start date')" />
                        </div>

                        <!-- End Date (Only for Interval) -->
                        <div v-if="dateType === 'interval'" class="space-y-2">
                            <label class="font-medium block">
                                {{ ctrans('End Date') }}
                                <InformationIcon
                                    :information="ctrans('If end date is empty, will treat as permanent')" />:
                            </label>

                            <DatePicker v-model="endDate" showIcon dateFormat="yy-mm-dd" class="w-full"
                                :minDate="startDate || undefined" :placeholder="ctrans('Select end date')" />
                            <DatePicker v-model="endTime" timeOnly hourFormat="24" :stepMinute="15" showClear class="w-full mt-2" :placeholder="ctrans('End of day')" />
                        </div>
                    </div>

                </div>
                
                <div class="mt-8 flex justify-end gap-x-4">
                    <Button @click="closeModal" type="cancel" />
                    <Button full icon="fad fa-save" @click="submitShopOffer" :label="isLoadingSubmit ? ctrans('Loading') : ctrans('Save')" :loading="isLoadingSubmit" :disabled="isFormInvalid || isLoadingSubmit" />
                </div>

            </div>
        </Modal>
    </div>
</template>
