<!--
  - Author: Steven Wicca stewicalf@gmail.com
  - Created: Mon, 17 Nov 2025 14:54:41 Central Indonesia Time, Lembeng Beach, Bali, Indonesia
  - Copyright (c) 2025, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { inject, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import PureInput from "@/Components/Pure/PureInput.vue";
import Button from "@/Components/Elements/Buttons/Button.vue";
import { ctrans } from "@/Composables/useTrans"
import axios from "axios";

const goNext = inject("goNext");
const ebayId = inject("ebayId");
const customerSalesChannelId = inject("customerSalesChannelId");
const ebayName = inject("ebayName");
const cancelCreateEbayModal = inject("cancelCreateEbayModal");

const isLoadingStep = ref(false)
const errors = ref({})

const form = useForm({
    name: ""
});

const submitForm = async () => {
    isLoadingStep.value = true
    try {
        const {data} = await axios.post(route('retina.dropshipping.customer_sales_channels.ebay.store'), form.data());
        ebayId.value = data.id;
        customerSalesChannelId.value = data.customer_sales_channel_id;
        ebayName.value = data.name;
        goNext();
        isLoadingStep.value = false
    } catch (err) {
        isLoadingStep.value = false;
        errors.value = err.response?.data?.errors ?? { message: [err.response?.data?.message || ctrans("Something went wrong")] };
    }
}
</script>

<template>
    <form @submit.prevent="submitForm" class="flex flex-col gap-6">
        <div class="flex flex-col gap-2 w-full md:w-80">
            <label class="font-semibold">{{ ctrans("ebay Account Name") }}</label>
            <PureInput
                :is-error="errors.name"
                type="text"
                v-model="form.name"
                @update:model-value="errors.name = null"
            />
            <p v-if="errors.name" class="text-sm text-red-600 mt-1">{{ errors.name?.[0] }}</p>
        </div>
        <p v-if="errors.message" class="text-sm text-red-600 mt-1">{{ errors.message?.[0] }}</p>

        <hr class="w-full border-t"/>

        <div class="flex md:justify-end gap-4">
            <Button type="secondary" size="sm" @click="cancelCreateEbayModal">{{ ctrans("Cancel") }}</Button>
            <Button size="sm" :loading="isLoadingStep" @click="submitForm">{{ ctrans("Next") }}</Button>
        </div>
    </form>
</template>
