<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faUserShield } from "@fal"
import { faSpinnerThird } from "@fad"
import { library } from "@fortawesome/fontawesome-svg-core"
import { Popover, PopoverButton, PopoverPanel } from "@headlessui/vue"
import { router, usePage } from "@inertiajs/vue3"
import { computed, ref, watch } from "vue"
import axios from "axios"
import { debounce } from "lodash-es"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"

library.add(faUserShield, faSpinnerThird)

const props = defineProps<{
    inProfile?: boolean
    iconOnly?: boolean
}>()

interface Lender {
    id: number
    username: string
    contact_name: string | null
}

const loggedUser = computed(() => usePage().props?.auth?.user)
const borrowedFrom = computed<Lender | null>(() => loggedUser.value?.borrowed_permissions_from ?? null)

const isShown = computed(() => !!loggedUser.value?.can_borrow_permissions && (props.inProfile || !!borrowedFrom.value))

const search = ref("")
const lenders = ref<Lender[]>([])
const isLoading = ref(false)
const cachedLenders = new Map<string, Lender[]>()
const switchingTo = ref<number | "self" | null>(null)

const fetchLenders = async () => {
    const term = search.value
    const cached = cachedLenders.get(term)
    if (cached) {
        lenders.value = cached
    }
    isLoading.value = !cached
    try {
        const response = await axios.get(route("grp.profile.borrowable_users.index"), { params: { search: term } })
        cachedLenders.set(term, response.data)
        if (search.value === term) {
            lenders.value = response.data
        }
    } finally {
        isLoading.value = false
    }
}

const fetchLendersDebounced = debounce(fetchLenders, 300)

watch(search, (term) => cachedLenders.has(term) ? fetchLenders() : fetchLendersDebounced())

const borrowFrom = (lender: Lender) => {
    switchingTo.value = lender.id
    router.post(route("grp.models.user.borrow_permissions", { user: lender.id }), {}, { onError: () => (switchingTo.value = null) })
}
const stopBorrowing = () => {
    switchingTo.value = "self"
    router.delete(route("grp.profile.borrowed_permissions.delete"), { onError: () => (switchingTo.value = null) })
}
</script>

<template>
    <Popover v-if="isShown" v-slot="{ open }" class="relative" :class="!inProfile && 'h-full'">
        <PopoverButton v-if="inProfile" as="div" @click="!open && fetchLenders()">
            <Button v-tooltip="ctrans('Use the system with another user\'s permissions')" type="tertiary" icon="fal fa-user-shield" :label="iconOnly ? undefined : ctrans('Impersonate')" :aria-label="ctrans('Impersonate')" />
        </PopoverButton>
        <PopoverButton v-else as="template">
            <button
                type="button"
                @click="!open && fetchLenders()"
                class="inline-flex h-full items-center gap-x-1 bg-amber-500 px-3 text-black outline-none focus:outline-none focus:ring-0"
                v-tooltip="ctrans('Impersonate') + ': ' + ctrans('Use the system with another user\'s permissions')"
                :aria-label="ctrans('Impersonate') + ': ' + (borrowedFrom?.contact_name || borrowedFrom?.username)">
                <FontAwesomeIcon v-if="switchingTo" icon="fad fa-spinner-third" class="animate-spin text-xs" fixed-width aria-hidden="true" />
                <FontAwesomeIcon v-else icon="fal fa-user-shield" class="text-xs" fixed-width aria-hidden="true" />
                <span class="text-xs font-semibold leading-none">
                    {{ borrowedFrom?.contact_name || borrowedFrom?.username }}
                </span>
            </button>
        </PopoverButton>

        <transition name="headlessui">
            <PopoverPanel class="absolute right-0 w-80 border border-gray-300 bg-gray-800 text-xs text-white shadow-lg" :class="inProfile ? 'top-full z-20 mt-2 max-w-[75vw] rounded' : 'bottom-full z-10 rounded-t border-b-0'">
                <button v-if="borrowedFrom" type="button" @click="stopBorrowing" :disabled="!!switchingTo"
                    class="w-full bg-amber-500 px-2 py-1.5 font-semibold text-black hover:bg-amber-400 disabled:cursor-wait">
                    <FontAwesomeIcon v-if="switchingTo === 'self'" icon="fad fa-spinner-third" class="animate-spin mr-1" fixed-width aria-hidden="true" />
                    {{ ctrans("Back to my permissions") }}
                </button>

                <div class="p-2">
                    <input v-model="search" type="text" :placeholder="ctrans('Search user')"
                        class="w-full rounded border-gray-500 bg-gray-700 px-2 py-1 text-xs text-white placeholder-gray-400" />
                </div>

                <div class="max-h-64 overflow-y-auto pb-1">
                    <div v-if="isLoading" class="px-2 py-1.5 text-gray-400">{{ ctrans("Loading") }}…</div>
                    <div v-else-if="!lenders.length" class="px-2 py-1.5 text-gray-400">{{ ctrans("Nothing to show here") }}</div>
                    <button v-else v-for="lender in lenders" :key="lender.id" type="button" @click="borrowFrom(lender)" :disabled="!!switchingTo"
                        :class="[lender.id === borrowedFrom?.id ? 'text-amber-400' : 'hover:bg-white/20', switchingTo === lender.id ? 'bg-white/20' : '']"
                        class="grid w-full grid-cols-[1rem_7rem_1fr] items-center gap-x-1 px-2 py-1.5 text-left disabled:cursor-wait">
                        <FontAwesomeIcon v-if="switchingTo === lender.id" icon="fad fa-spinner-third" class="animate-spin text-amber-400" fixed-width aria-hidden="true" />
                        <span v-else />
                        <span class="truncate font-semibold">{{ lender.username }}</span>
                        <span class="truncate text-gray-400" :title="lender.contact_name ?? ''">{{ lender.contact_name }}</span>
                    </button>
                </div>
            </PopoverPanel>
        </transition>
    </Popover>
</template>
