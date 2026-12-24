<script setup lang="ts">
import { ref } from "vue"
import { useForm } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faUserLock, faTimes } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Toggle from "@/Components/Pure/Toggle.vue"
import Modal from "@/Components/Utils/Modal.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

library.add(faUserLock, faTimes)

interface Holder {
    id: number
    name: string
    active: boolean
}

interface OrganisationRow {
    id: number
    code: string
    name: string
    can_see: boolean
    holders: Holder[]
}

const props = defineProps<{
    fieldData: {
        person: string
        organisations: OrganisationRow[]
        can_edit: boolean
        is_self: boolean
        update_route: routeType
    }
}>()

const form = useForm({ organisation_id: null as number | null, can_see: false })
const asking = ref<OrganisationRow | null>(null)

const isLocked = (organisation: OrganisationRow) => !props.fieldData.can_edit || form.processing || (props.fieldData.is_self && !organisation.can_see)

const save = (organisation: OrganisationRow, canSee: boolean) => {
    form.clearErrors()
    form.organisation_id = organisation.id
    form.can_see = canSee
    form.patch(route(props.fieldData.update_route.name, props.fieldData.update_route.parameters), {
        preserveScroll: true,
        onSuccess: () => {
            asking.value = null
        },
    })
}

const change = (organisation: OrganisationRow, canSee: boolean) => {
    if (isLocked(organisation)) {
        return
    }
    if (canSee) {
        form.clearErrors()
        asking.value = organisation
        return
    }
    save(organisation, false)
}
</script>

<template>
    <div class="w-full">
        <p class="max-w-3xl text-sm text-gray-600">
            {{ ctrans("Bank payments out with who was paid (wages included), what the banks hold and the invoices received that are not stock, on screen and through their AI assistant.") }}
        </p>
        <p class="mt-1 max-w-3xl text-sm text-gray-600">
            {{ ctrans("No role gives this, not even administrator. Accounting access is needed too.") }}
        </p>
        <p v-if="!fieldData.can_edit" class="mt-1 text-sm font-medium text-gray-700">
            {{ ctrans("Only access administrators who are group administrators can change this.") }}
        </p>
        <p v-else-if="fieldData.is_self" class="mt-1 text-sm font-medium text-gray-700">
            {{ ctrans("Another group administrator has to give you this.") }}
        </p>

        <div class="mt-4 overflow-x-auto rounded-md border border-gray-200">
            <table class="w-full text-sm">
                <thead class="whitespace-nowrap bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-3 py-2">{{ ctrans("Organisation") }}</th>
                        <th class="px-3 py-2">{{ fieldData.person }}</th>
                        <th class="px-3 py-2">{{ ctrans("Who else has it") }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="organisation in fieldData.organisations" :key="organisation.id">
                        <td class="px-3 py-2">
                            <span class="whitespace-nowrap font-medium text-gray-700">{{ organisation.code }}</span>
                            <span class="ml-2 text-gray-500">{{ organisation.name }}</span>
                        </td>
                        <td class="px-3 py-2">
                            <Toggle
                                :modelValue="organisation.can_see"
                                size="md"
                                :disabled="isLocked(organisation)"
                                :loading="form.processing && form.organisation_id === organisation.id"
                                :aria-label="ctrans('Sensitive information of :organisation', { organisation: organisation.code })"
                                @update:modelValue="(value: boolean) => change(organisation, value)"
                            />
                        </td>
                        <td class="px-3 py-2">
                            <span v-if="!organisation.holders.length" class="text-gray-400">{{ ctrans("Nobody else") }}</span>
                            <span v-else class="flex flex-wrap gap-x-3 gap-y-1">
                                <span v-for="holder in organisation.holders" :key="holder.id" class="whitespace-nowrap" :class="holder.active ? 'text-gray-700' : 'text-gray-400'">
                                    {{ holder.name }}<template v-if="!holder.active"> ({{ ctrans("suspended") }})</template>
                                </span>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!fieldData.organisations.length">
                        <td colspan="3" class="px-3 py-6 text-center text-gray-400">{{ ctrans("No organisation to give it for") }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-for="(error, key) in asking ? {} : form.errors" :key="key" class="mt-2 text-xs text-red-500" role="alert">{{ error }}</p>

        <Modal :isOpen="!!asking" width="w-full max-w-lg" @onClose="asking = null">
            <div v-if="asking" class="text-left">
                <div class="flex items-center gap-2 text-sm font-semibold text-gray-600">
                    <FontAwesomeIcon icon="fal fa-user-lock" class="text-amber-500" fixed-width aria-hidden="true" />
                    {{ ctrans("Give sensitive information of :organisation", { organisation: asking.code }) }}
                </div>
                <p class="mt-3 text-sm text-gray-700">
                    {{ ctrans(":name will see who was paid what by :organisation, wages included, what its banks hold and every invoice it receives.", { name: fieldData.person, organisation: asking.name }) }}
                </p>
                <p class="mt-2 text-sm text-gray-500">
                    <template v-if="asking.holders.length">{{ ctrans("Already given to: :names", { names: asking.holders.map((holder) => holder.name).join(", ") }) }}</template>
                    <template v-else>{{ ctrans("Nobody else has it in this organisation.") }}</template>
                </p>
                <p v-for="(error, key) in form.errors" :key="key" class="mt-2 text-xs text-red-500" role="alert">{{ error }}</p>
                <div class="mt-5 flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" :disabled="form.processing" @click="asking = null">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Yes, give it to :name', { name: fieldData.person })" :loading="form.processing" @click="save(asking, true)">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-user-lock" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </div>
        </Modal>
    </div>
</template>
