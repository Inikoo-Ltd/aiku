<!--
  - Author: Steven Wicca stewicalf@gmail.com
  - Created: Mon, 17 Nov 2025 16:57:42 Central Indonesia Time, Lembeng Beach, Bali, Indonesia
  - Copyright (c) 2025, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { inject, ref } from "vue";
import { faInfoCircle } from "@fal";
import { ctrans } from "@/Composables/useTrans"
import { useForm } from "@inertiajs/vue3";
import { library } from "@fortawesome/fontawesome-svg-core";
import Button from "@/Components/Elements/Buttons/Button.vue";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import { notify } from "@kyvg/vue3-notification";
import axios from "axios";
import { openTabForRequest } from "@/Composables/openTabForRequest";

library.add(faInfoCircle);

const goNext = inject("goNext");
const cancelCreateEbayModal = inject("cancelCreateEbayModal");
const ebayId = inject("ebayId");
const customerSalesChannelId = inject("customerSalesChannelId");

const isLoadingStep = ref(false)
const errors = ref({})

const {props} = defineProps({props: {}});
// Section: ebay
const onSubmitEbay = async () => {
    isLoadingStep.value = true;
    errors.value = {};

    try {
        await openTabForRequest(async () => {
            const response = await axios.post(
                route(props.type_ebay.connectRoute.name, props.type_ebay.connectRoute.parameters),
                { ebay_user_id: ebayId.value });
            return response.data;
        });
        isLoadingStep.value = false;
    } catch (err) {
        isLoadingStep.value = false;
        notify({
            title: ctrans("Something went wrong"),
            text: err.response?.data?.message,
            type: "error"
        });
    }
};

const form = useForm({});

const submitForm = async () => {
    isLoadingStep.value = true
    try {
        const {data} = await axios.get(route('retina.dropshipping.customer_sales_channels.ebay.auth_check', {
            ebayUser: ebayId.value
        }));
        if (data?.customer_sales_channel_id) {
            customerSalesChannelId.value = data.customer_sales_channel_id
        }
        goNext();
        isLoadingStep.value = false
    } catch (err) {
        isLoadingStep.value = false;
        errors.value = err.response?.data?.errors ?? { message: [err.response?.data?.message || ctrans("Something went wrong")] };
    }
}
</script>

<template>
    <div class="flex flex-col gap-2">
        <span class="text-lg font-semibold">{{ ctrans("Authentication Settings") }}</span>
        <span class="text-sm">{{ ctrans("This is where you need to auth your store to our system.") }}</span>
    </div>
    <form @submit.prevent="submitForm" class="flex flex-col gap-6">
        <div class="flex items-center gap-2 w-full md:w-80">
            <Button size="sm" :loading="isLoadingStep" @click="onSubmitEbay">{{ ctrans("Auth Store") }}</Button>
            <FontAwesomeIcon
                v-tooltip="ctrans('Requests a token from eBay so we can sync without you entering your account details each time')"
                icon="fal fa-info-circle" class="hidden md:block size-5 text-black" fixed-width/>
        </div>
        <p v-if="errors.message" class="text-sm text-red-600 mt-1">{{ errors.message?.[0] }}</p>

        <hr class="w-full border-t"/>

        <div class="flex md:justify-end gap-4">
            <Button type="secondary" size="sm" @click="cancelCreateEbayModal">{{ ctrans("Cancel") }}</Button>
            <Button size="sm" :loading="isLoadingStep" @click="submitForm">{{ ctrans("Next") }}</Button>
        </div>
    </form>
</template>
