<script setup lang='ts'>
import { computed } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faTimes } from '@fal'
import Toggle from '@/Components/Pure/Toggle.vue'
import ColorPicker from '@/Components/Utils/ColorPicker.vue'
import { buildNavigationTheme } from '@/Composables/useNavigationTheme'
import { useOrganisationColours, type OrganisationOption } from '@/Composables/useOrganisationColours'
import { ctrans } from '@/Composables/useTrans'

const props = defineProps<{
    form: any
    fieldName: string
    options?: {
        organisations?: OrganisationOption[]
    }
    fieldData: {}
}>()

const organisations = computed(() => props.options?.organisations ?? [])

const { isEnabled, colourOf, setColour, onPickColour } = useOrganisationColours(() => props.form, props.fieldName, () => organisations.value)

const navigationTheme = (organisationId: number) => buildNavigationTheme(colourOf(organisationId))
</script>

<template>
    <div class="relative w-full">
        <label class="flex items-center gap-x-2 text-xs text-gray-500">
            <Toggle v-model="isEnabled" size="sm" />
            {{ ctrans('Give the left navigation a different colour for each organisation') }}
        </label>

        <div v-if="isEnabled" class="mt-2 grid max-w-xl gap-x-4 gap-y-1 sm:grid-cols-2">
            <div v-if="!organisations.length" class="text-xs text-gray-500">
                {{ ctrans('You have access to no organisation yet') }}
            </div>

            <div
                v-for="organisation in organisations"
                :key="organisation.id"
                class="flex h-7 min-w-0 items-center gap-x-2"
            >
                <ColorPicker
                    class="shrink-0"
                    :color="colourOf(organisation.id) ?? '#e5e7eb'"
                    @changeColor="(picked) => onPickColour(organisation.id, picked)"
                >
                    <template #button>
                        <div
                            class="flex h-6 w-14 cursor-pointer items-center justify-center rounded px-1 text-[10px] font-semibold ring-1 ring-gray-300 hover:ring-2 hover:ring-gray-500"
                            :style="{
                                backgroundColor: navigationTheme(organisation.id)?.[0] ?? 'var(--tone-fill, #f3f4f6)',
                                color: navigationTheme(organisation.id)?.[1] ?? 'var(--tone-ink-soft, #6b7280)',
                            }"
                        >
                            <span class="truncate">{{ organisation.code }}</span>
                        </div>
                    </template>
                </ColorPicker>

                <div class="min-w-0 flex-1 truncate text-xs text-gray-700" :title="organisation.label">
                    {{ organisation.label }}
                </div>

                <button
                    v-if="colourOf(organisation.id)"
                    type="button"
                    class="shrink-0 px-1 text-xs text-red-400 hover:text-red-600"
                    :aria-label="`${ctrans('Remove')}: ${organisation.label}`"
                    @click="() => setColour(organisation.id, null)"
                >
                    <FontAwesomeIcon :icon="faTimes" fixed-width aria-hidden="true" />
                </button>
            </div>
        </div>
    </div>
</template>
