<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3"
import InputText from "@/Components/Pure/InputText.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faDesktop, faCheck, faClock } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useColorTheme } from "@/Composables/useStockList"
import { setColorStyleRoot } from "@/Composables/useApp"
import { useAppAccentVariables } from "@/Composables/useAppAccent"

library.add(faDesktop, faCheck, faClock)

defineOptions({ layout: (_h: unknown, page: unknown) => page })

const props = defineProps<{
    title: string
    state: "pending" | "approved" | "expired"
    device_name: string | null
    place: string | null
    user_name: string
    approve_url: string
}>()

setColorStyleRoot(useColorTheme[0])
useAppAccentVariables(() => useColorTheme[0])

const form = useForm({ code: "" })

const approve = () => form.post(props.approve_url, { preserveScroll: true })
</script>

<template>
    <Head :title="title" />
    <div class="flex min-h-screen items-center justify-center bg-gray-50 px-4">
        <div class="w-full max-w-sm rounded-2xl border border-gray-200 bg-white p-6 text-center shadow-sm">
            <template v-if="state === 'pending'">
                <span class="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-[var(--app-accent-soft)] text-xl text-[var(--app-accent)]">
                    <FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" />
                </span>
                <h1 class="mt-4 text-lg font-semibold text-gray-900">{{ ctrans("Sign in to Verba Desktop?") }}</h1>
                <p class="mt-2 text-sm text-gray-600">{{ ctrans(":device will be signed in as :name.", { device: device_name ?? ctrans("Verba Desktop"), name: user_name }) }}</p>
                <p v-if="place" class="mt-1 text-xs text-gray-400">{{ ctrans("Asked from :place", { place }) }}</p>

                <label class="mt-5 block text-left">
                    <span class="text-sm font-medium text-gray-700">{{ ctrans("Code shown in Verba Desktop") }} <span class="text-red-500">*</span></span>
                    <InputText v-model="form.code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="mt-1 w-full text-center tracking-[0.4em]" />
                </label>
                <p v-if="form.errors.code" class="mt-2 text-xs text-red-600">{{ form.errors.code }}</p>

                <Button type="primary" full class="mt-5" :label="ctrans('Sign in to Verba Desktop')" :loading="form.processing" :disabled="form.code.trim().length < 6" @click="approve">
                    <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                </Button>
                <p class="mt-3 text-xs text-gray-400">{{ ctrans("Only do this if you just asked for it in Verba Desktop.") }}</p>
            </template>

            <template v-else-if="state === 'approved'">
                <span class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-green-50 text-xl text-green-600">
                    <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                </span>
                <h1 class="mt-4 text-lg font-semibold text-gray-900">{{ ctrans("Verba Desktop is signing in") }}</h1>
                <p class="mt-2 text-sm text-gray-600">{{ ctrans("Go back to Verba Desktop. You can close this tab.") }}</p>
            </template>

            <template v-else>
                <span class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-amber-50 text-xl text-amber-600">
                    <FontAwesomeIcon icon="fal fa-clock" fixed-width aria-hidden="true" />
                </span>
                <h1 class="mt-4 text-lg font-semibold text-gray-900">{{ ctrans("This sign-in has expired") }}</h1>
                <p class="mt-2 text-sm text-gray-600">{{ ctrans("Start again from Verba Desktop.") }}</p>
            </template>
        </div>
    </div>
</template>
