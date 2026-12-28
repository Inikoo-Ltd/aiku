<script setup lang="ts">
import { ref } from "vue"
import { useForm } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faUserShield, faTimes } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Toggle from "@/Components/Pure/Toggle.vue"
import Modal from "@/Components/Utils/Modal.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

library.add(faUserShield, faTimes)

interface Holder {
    id: number
    name: string
    active: boolean
}

const props = defineProps<{
    fieldData: {
        person: string
        gives_access: boolean
        holders: Holder[]
        can_edit: boolean
        is_self: boolean
        update_route: routeType
    }
}>()

const form = useForm({ gives_access: false })
const isAsking = ref(false)

const isLocked = () => !props.fieldData.can_edit || props.fieldData.is_self || form.processing

const save = (givesAccess: boolean) => {
    form.clearErrors()
    form.gives_access = givesAccess
    form.patch(route(props.fieldData.update_route.name, props.fieldData.update_route.parameters), {
        preserveScroll: true,
        onSuccess: () => {
            isAsking.value = false
        },
    })
}

const change = (givesAccess: boolean) => {
    if (isLocked()) {
        return
    }
    if (givesAccess) {
        form.clearErrors()
        isAsking.value = true
        return
    }
    save(false)
}
</script>

<template>
    <div class="w-full">
        <p class="max-w-3xl text-sm text-gray-600">
            {{ ctrans("An access administrator gives and takes away group positions and the ones for accounting, human resources and administration, the AI assistant switches, and changes how those people sign in.") }}
        </p>
        <p class="mt-1 max-w-3xl text-sm text-gray-600">
            {{ ctrans("No role gives this, not even group administrator. System administrators still suspend and reactivate everybody else.") }}
        </p>
        <p v-if="fieldData.is_self" class="mt-1 text-sm font-medium text-gray-700">
            {{ ctrans("Nobody changes their own access.") }}
        </p>
        <p v-else-if="!fieldData.can_edit" class="mt-1 text-sm font-medium text-gray-700">
            {{ ctrans("Only access administrators can change this.") }}
        </p>

        <div class="mt-4 overflow-x-auto rounded-md border border-gray-200">
            <table class="w-full text-sm">
                <thead class="whitespace-nowrap bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-3 py-2">{{ fieldData.person }}</th>
                        <th class="px-3 py-2">{{ ctrans("Who else has it") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="px-3 py-2">
                            <Toggle
                                :modelValue="fieldData.gives_access"
                                size="md"
                                :disabled="isLocked()"
                                :loading="form.processing"
                                :aria-label="ctrans('Gives access')"
                                @update:modelValue="(value: boolean) => change(value)"
                            />
                        </td>
                        <td class="px-3 py-2">
                            <span v-if="!fieldData.holders.length" class="text-gray-400">{{ ctrans("Nobody else") }}</span>
                            <span v-else class="flex flex-wrap gap-x-3 gap-y-1">
                                <span v-for="holder in fieldData.holders" :key="holder.id" class="whitespace-nowrap" :class="holder.active ? 'text-gray-700' : 'text-gray-400'">
                                    {{ holder.name }}<template v-if="!holder.active"> ({{ ctrans("suspended") }})</template>
                                </span>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-for="(error, key) in isAsking ? {} : form.errors" :key="key" class="mt-2 text-xs text-red-500" role="alert">{{ error }}</p>

        <Modal :isOpen="isAsking" width="w-full max-w-lg" @onClose="isAsking = false">
            <div class="text-left">
                <div class="flex items-center gap-2 text-sm font-semibold text-gray-600">
                    <FontAwesomeIcon icon="fal fa-user-shield" class="text-amber-500" fixed-width aria-hidden="true" />
                    {{ ctrans("Make :name an access administrator", { name: fieldData.person }) }}
                </div>
                <p class="mt-3 text-sm text-gray-700">
                    {{ ctrans(":name will be able to give anybody else any position, accounting and administration included, and to make other access administrators.", { name: fieldData.person }) }}
                </p>
                <p class="mt-2 text-sm text-gray-500">
                    <template v-if="fieldData.holders.length">{{ ctrans("Already given to: :names", { names: fieldData.holders.map((holder) => holder.name).join(", ") }) }}</template>
                    <template v-else>{{ ctrans("Nobody else has it.") }}</template>
                </p>
                <p v-for="(error, key) in form.errors" :key="key" class="mt-2 text-xs text-red-500" role="alert">{{ error }}</p>
                <div class="mt-5 flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" :disabled="form.processing" @click="isAsking = false">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Yes, give it to :name', { name: fieldData.person })" :loading="form.processing" @click="save(true)">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-user-shield" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </div>
        </Modal>
    </div>
</template>
