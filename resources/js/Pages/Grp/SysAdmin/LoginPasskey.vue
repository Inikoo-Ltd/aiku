<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 22 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import { inject, onMounted, ref } from "vue"
import { Passkeys, UserCancelledError } from "@laravel/passkeys"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faFingerprint, faSignOutAlt } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Layout from "@/Layouts/Grp2FA.vue"
import { ctrans } from "@/Composables/useTrans"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { useLogoutAuth } from "@/Composables/useAppMethod"

library.add(faFingerprint, faSignOutAlt)

defineOptions({ layout: Layout })

const layout = inject("layout", layoutStructure)
const isSupported = Passkeys.isSupported()
const isConfirming = ref(false)
const isLoadingLogout = ref(false)
const errorMessage = ref<string | null>(null)

const confirm = async () => {
    if (isConfirming.value) {
        return
    }
    isConfirming.value = true
    errorMessage.value = null
    try {
        const { redirect } = await Passkeys.verify({
            routes: {
                options: route("grp.passkey.confirm-options"),
                submit: route("grp.passkey.confirm"),
            },
        })
        window.location.href = redirect
    } catch (error) {
        isConfirming.value = false
        if (!(error instanceof UserCancelledError)) {
            errorMessage.value = ctrans("That passkey was not accepted. Please try again.")
        }
    }
}

const logout = () => {
    useLogoutAuth(layout.user, {
        onStart: () => (isLoadingLogout.value = true),
        onError: () => (isLoadingLogout.value = false),
    })
}

onMounted(() => {
    if (isSupported) {
        confirm()
    }
})
</script>

<template>
    <Head :title="ctrans('Confirm with your passkey')" />
    <div class="relative z-10 space-y-5">
        <div class="flex flex-col items-center gap-y-2 text-center">
            <FontAwesomeIcon icon="fal fa-fingerprint" class="text-4xl text-[var(--app-accent)]" aria-hidden="true" />
            <p class="text-sm font-medium text-gray-700">{{ ctrans("Confirm with your passkey") }}</p>
            <p class="text-sm text-gray-600">
                {{ ctrans("Your password was right. This account has a passkey, so we check it too: use your fingerprint, face or screen lock.") }}
            </p>
        </div>

        <p v-if="!isSupported" class="text-center text-sm text-gray-600">
            {{ ctrans("This browser does not support passkeys. Please use the browser or device where you added yours.") }}
        </p>
        <p v-if="errorMessage" class="text-center text-xs text-red-500">{{ errorMessage }}</p>

        <div class="flex space-x-2">
            <Button v-if="isSupported" full type="primary" :label="ctrans('Use passkey')" :loading="isConfirming" :disabled="isConfirming" @click="confirm">
                <template #icon>
                    <FontAwesomeIcon icon="fal fa-fingerprint" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <Button type="tertiary" class="shrink-0" :label="ctrans('Log out')" :disabled="isLoadingLogout" @click="logout">
                <template #icon>
                    <LoadingIcon v-if="isLoadingLogout" />
                    <FontAwesomeIcon v-else icon="fal fa-sign-out-alt" class="text-red-500" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </div>

        <p class="text-center text-xs text-gray-500">
            {{ ctrans("Passkey on another device? Choose your phone when the browser asks. If you no longer have it, ask an administrator to reset your passkey.") }}
        </p>
    </div>
</template>
