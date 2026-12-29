<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 27 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, inject } from "vue"
import { Popover, PopoverButton, PopoverPanel } from "@headlessui/vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faChevronDown, faChevronLeft, faChevronRight } from "@fal"
import { useChatThemes } from "@/Composables/useChatThemes"
import { useSidebarColour } from "@/Composables/useSidebarColour"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { buildNavigationTheme } from "@/Composables/useNavigationTheme"
import type { OrganisationOption } from "@/Composables/useOrganisationColours"
import { ctrans } from "@/Composables/useTrans"

export type AppearancePart = "left" | "verba" | "right_bar"

const props = defineProps<{
    labels: Record<AppearancePart, string>
    organisations: OrganisationOption[]
    colourOf: (organisationId: number) => string | undefined
}>()

defineEmits<{
    (e: "sameForAll", colour: string | null): void
}>()

const part = defineModel<AppearancePart>({ required: true })
const organisationId = defineModel<number | null>("organisationId", { required: true })

const layout = inject("layout", layoutStructure)
const { sidebar } = useSidebarColour()

const chosenColourOf = (id: number | null) => (id ? props.colourOf(id) : undefined)
const menuThemeOf = (id: number | null) => buildNavigationTheme(chosenColourOf(id)) ?? layout.app.theme
const leftMenu = computed(() => menuThemeOf(organisationId.value))
const scopes = computed(() => [{ id: null, code: ctrans("All"), label: ctrans("All organisations") }, ...props.organisations])
const scopeIndex = computed(() => Math.max(0, scopes.value.findIndex(({ id }) => id === organisationId.value)))
const scope = computed(() => scopes.value[scopeIndex.value])

const isSameForAll = computed(() => props.organisations.every(({ id }) => props.colourOf(id) === chosenColourOf(scope.value.id)))

const goTo = (id: number | null) => {
    organisationId.value = id
    part.value = "left"
}
const step = (by: 1 | -1) => goTo(scopes.value[(scopeIndex.value + by + scopes.value.length) % scopes.value.length].id)

const verba = computed(() => useChatThemes[sidebar.chat_theme] ?? useChatThemes.classic)
const rightBar = computed(() => useChatThemes[sidebar.right_bar_theme] ?? useChatThemes.dracula)

const partClass = (key: AppearancePart) => part.value === key
    ? "z-10 ring-2 ring-offset-1 ring-[color:var(--app-accent)]"
    : "hover:z-10 hover:ring-2 hover:ring-gray-400"
</script>

<template>
    <div class="flex min-h-36 w-full gap-1.5 rounded-lg border border-gray-300 bg-gray-50 p-1.5">
        <button type="button" class="relative flex w-1/5 flex-col gap-2 rounded p-2.5 transition focus:outline-none focus-visible:ring-2" :class="partClass('left')"
            :style="{ backgroundColor: leftMenu[0] }" :aria-label="labels.left" :aria-pressed="part === 'left'" @click="part = 'left'">
            <span v-for="width in ['60%', '85%', '70%', '80%', '55%']" :key="width" class="h-1 rounded opacity-80" :style="{ width, backgroundColor: leftMenu[1] }" />
        </button>

        <div class="flex min-w-0 flex-1 flex-col gap-2 rounded bg-white p-2">
            <div class="flex items-center justify-between gap-2">
                <span class="h-3 w-10 shrink-0 rounded" :style="{ backgroundColor: layout.app.theme[4] }" />
                <div v-if="organisations.length > 1" class="flex items-center gap-1 text-xs text-gray-600" role="group" :aria-label="ctrans('Colour per organisation')">
                    <button type="button" class="flex h-6 w-6 items-center justify-center rounded transition hover:bg-gray-100 focus:outline-none focus-visible:ring-2" :aria-label="ctrans('Previous')" @click="step(-1)">
                        <FontAwesomeIcon :icon="faChevronLeft" class="rtl:rotate-180" fixed-width aria-hidden="true" />
                    </button>
                    <Popover class="relative">
                        <PopoverButton class="flex w-20 items-center justify-center gap-1 rounded bg-gray-100 px-2 py-1 font-semibold transition hover:bg-gray-200 focus:outline-none focus-visible:ring-2" :title="scope.label">
                            <span class="truncate" aria-live="polite">{{ scope.code }}</span>
                            <FontAwesomeIcon :icon="faChevronDown" class="text-[9px]" aria-hidden="true" />
                        </PopoverButton>
                        <PopoverPanel v-slot="{ close }" class="absolute end-0 top-full z-30 mt-1 w-64 rounded-md border border-gray-200 bg-white p-1 shadow-lg">
                            <ul class="max-h-56 overflow-y-auto">
                                <li v-for="option in scopes" :key="option.id ?? 'all'">
                                    <button type="button" class="flex w-full items-center gap-2 rounded px-2 py-1 text-start transition hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset"
                                        :aria-current="option.id === scope.id" @click="goTo(option.id), close()">
                                        <span class="h-4 w-4 shrink-0 rounded-sm" :style="{ backgroundColor: menuThemeOf(option.id)[0] }" />
                                        <span class="min-w-0 flex-1 truncate" :class="{ 'font-semibold': option.id === scope.id }">{{ option.label }}</span>
                                        <FontAwesomeIcon v-if="option.id === scope.id" :icon="faCheck" fixed-width aria-hidden="true" />
                                    </button>
                                </li>
                            </ul>
                            <button type="button" class="mt-1 flex w-full items-center gap-2 rounded border border-gray-300 px-2 py-1.5 text-start font-medium transition enabled:hover:bg-gray-100 disabled:opacity-50 focus:outline-none focus-visible:ring-2"
                                :disabled="isSameForAll" @click="$emit('sameForAll', chosenColourOf(scope.id) ?? null)">
                                <span class="h-4 w-4 shrink-0 rounded-sm" :style="{ backgroundColor: leftMenu[0] }" />
                                {{ ctrans("Same colour for all organisations") }}
                            </button>
                        </PopoverPanel>
                    </Popover>
                    <button type="button" class="flex h-6 w-6 items-center justify-center rounded transition hover:bg-gray-100 focus:outline-none focus-visible:ring-2" :aria-label="ctrans('Next')" @click="step(1)">
                        <FontAwesomeIcon :icon="faChevronRight" class="rtl:rotate-180" fixed-width aria-hidden="true" />
                    </button>
                </div>
            </div>
            <button type="button" class="relative flex min-h-24 flex-1 rounded border border-gray-200 text-start transition focus:outline-none focus-visible:ring-2" :class="partClass('verba')"
                :aria-label="labels.verba" :aria-pressed="part === 'verba'" @click="part = 'verba'">
                <span class="flex w-1/3 flex-col gap-1.5 rounded-s p-2" :style="{ backgroundColor: verba.bg }">
                    <span class="truncate text-[10px] font-semibold leading-none" :style="{ color: verba.text }">{{ labels.verba }}</span>
                    <span class="h-1 w-4/5 rounded" :style="{ backgroundColor: verba.muted }" />
                    <span class="h-1 w-3/5 rounded" :style="{ backgroundColor: verba.accent }" />
                    <span class="h-1 w-2/3 rounded" :style="{ backgroundColor: verba.muted }" />
                </span>
                <span class="flex flex-1 flex-col justify-center gap-2 p-2">
                    <span class="h-2 w-1/2 rounded-full bg-gray-200" />
                    <span class="h-2 w-2/3 self-end rounded-full bg-gray-300" />
                    <span class="h-2 w-2/5 rounded-full bg-gray-200" />
                </span>
            </button>
        </div>

        <button type="button" class="relative flex w-8 flex-col items-center gap-2 rounded border border-gray-200 py-2.5 transition focus:outline-none focus-visible:ring-2" :class="partClass('right_bar')"
            :style="{ backgroundColor: rightBar.bg }" :aria-label="labels.right_bar" :aria-pressed="part === 'right_bar'" @click="part = 'right_bar'">
            <span class="h-3 w-3 rounded-full" :style="{ backgroundColor: rightBar.text }" />
            <span class="h-2 w-3.5 rounded" :style="{ backgroundColor: rightBar.green }" />
            <span class="h-2 w-3.5 rounded" :style="{ backgroundColor: rightBar.accent }" />
            <span class="h-2 w-3.5 rounded" :style="{ backgroundColor: rightBar.cyan }" />
            <span class="h-2 w-3.5 rounded" :style="{ backgroundColor: rightBar.muted }" />
        </button>
    </div>
</template>
