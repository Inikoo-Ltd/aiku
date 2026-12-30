<script setup lang="ts">
import { useForm } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import PureTextarea from "@/Components/Pure/PureTextarea.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTrashAlt } from "@fal"
import { faExclamationTriangle } from "@fas"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

library.add(faTrashAlt, faExclamationTriangle)

const props = defineProps<{
    form: any
    fieldName: string
    fieldData: {
        reference: string | null
        orders: number
        invoices: number
        owes_money?: boolean
        route: routeType
    }
}>()

const deleteForm = useForm({
    reason: "",
    reference: "",
    confirmed: false,
    fraud_note: ""
})

const suspectedFraud = ref(false)
const keepsIdentity = computed(() => suspectedFraud.value || !!props.fieldData.owes_money)

const normalised = (text: string) => text.trim().replace(/\s+/g, " ").toLowerCase()
const referenceConfirmed = computed(() => props.fieldData.reference === null ? deleteForm.confirmed : normalised(deleteForm.reference) === normalised(props.fieldData.reference))

const submitDelete = () => {
    deleteForm.transform((data) => ({ ...data, reference: props.fieldData.reference, fraud_note: suspectedFraud.value ? data.fraud_note : null })).post(route(props.fieldData.route.name, props.fieldData.route.parameters))
}
</script>

<template>
    <div class="max-w-2xl space-y-4">
        <div v-if="fieldData.orders || fieldData.invoices" class="flex items-center gap-4 rounded-lg bg-red-600 p-6 text-white shadow-lg ring-4 ring-red-300 animate-pulse">
            <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="text-5xl" fixed-width aria-hidden="true" />
            <div>
                <p class="text-2xl font-bold uppercase">{{ ctrans("This customer has :orders orders and :invoices invoices", { orders: fieldData.orders, invoices: fieldData.invoices }) }}</p>
                <p class="mt-1 text-base">{{ ctrans("Only do this for a written erasure request from the customer. Orders and invoices are kept exactly as they are, including the name and address on them.") }}</p>
            </div>
        </div>
        <p v-if="fieldData.owes_money" class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
            {{ ctrans("This customer owes money. Their account will be closed but their details are kept so the debt can be claimed, and no deletion email is sent.") }}
        </p>
        <p v-if="keepsIdentity" class="text-sm text-gray-600">
            {{ ctrans("Login and marketing emails will be stopped and the customer deleted. Name, email, phone and addresses are kept as a record. Invoices, orders and payments are kept.") }}
        </p>
        <p v-else class="text-sm text-gray-600">
            {{ ctrans("The customer is emailed that their account was deleted, then names, email, phone, addresses, notes and login are erased and the customer deleted. Invoices, orders and payments are kept. This can not be undone.") }}
        </p>
        <label class="flex items-center gap-2 text-sm">
            <Checkbox v-model="suspectedFraud" binary inputId="suspected-fraud" />
            <span>{{ ctrans("Suspected fraud: keep their details as a record") }}</span>
        </label>
        <div v-if="suspectedFraud">
            <p class="text-sm mb-1">{{ ctrans("What happened") }} <span class="text-red-500">*</span></p>
            <PureTextarea v-model="deleteForm.fraud_note" :placeholder="ctrans('What happened (e.g. chargeback on order ...)')" :rows="2" />
            <p v-if="deleteForm.errors.fraud_note" class="text-xs text-red-500">{{ deleteForm.errors.fraud_note }}</p>
        </div>
        <p class="text-sm mb-1">{{ ctrans("Reason") }} <span class="text-red-500">*</span></p>
        <PureTextarea v-model="deleteForm.reason" :placeholder="ctrans('Reason (e.g. erasure request received on ...)')" :rows="3" />
        <p v-if="deleteForm.errors.reason" class="text-xs text-red-500">{{ deleteForm.errors.reason }}</p>
        <label v-if="fieldData.reference === null" class="flex items-center gap-2 text-sm">
            <Checkbox v-model="deleteForm.confirmed" binary inputId="erasure-confirmed" />
            <span>{{ ctrans("The customer asked to delete their account") }} <span class="text-red-500">*</span></span>
        </label>
        <p v-if="deleteForm.errors.confirmed" class="text-xs text-red-500">{{ deleteForm.errors.confirmed }}</p>
        <div v-if="fieldData.reference !== null">
            <p class="text-sm mb-1">{{ ctrans("Type the customer reference") }} <strong>{{ fieldData.reference }}</strong> {{ ctrans("to confirm") }} <span class="text-red-500">*</span></p>
            <PureInput v-model="deleteForm.reference" :placeholder="fieldData.reference" />
            <p v-if="deleteForm.errors.reference" class="text-xs text-red-500">{{ deleteForm.errors.reference }}</p>
            <p v-else-if="deleteForm.reference && !referenceConfirmed" class="text-xs text-red-500">{{ ctrans("This does not match :reference", { reference: fieldData.reference }) }}</p>
        </div>
        <Button type="delete" icon="fal fa-trash-alt" :label="ctrans('Delete customer')" :loading="deleteForm.processing"
            :disabled="!deleteForm.reason || !referenceConfirmed || (suspectedFraud && !deleteForm.fraud_note)"
            @click="submitDelete" />
    </div>
</template>
