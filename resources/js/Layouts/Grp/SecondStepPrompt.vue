<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 22 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import axios from "axios"
import { Link } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import { Passkeys, UserCancelledError, PasskeyExistsError } from "@laravel/passkeys"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faFingerprint, faClock, faCheck, faCheckCircle } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLayoutStore } from "@/Stores/layout"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faFingerprint, faClock, faCheck, faCheckCircle)

const layout = useLayoutStore()
const prompt = layout.second_step_prompt
const isRequired = prompt?.tier === "required"
const canUsePasskey = Passkeys.isSupported()

const visible = ref(false)
const isAdding = ref(false)
const isAdded = ref(false)
const errorMessage = ref<string | null>(null)

const requiredFrom = computed(() => {
    if (!prompt?.required_from) {
        return null
    }
    const [year, month, day] = prompt.required_from.split("-").map(Number)

    return new Date(year, month - 1, day).toLocaleDateString(dateLocale(), { day: "numeric", month: "long", year: "numeric" })
})

const record = (outcome: "shown" | "later") => {
    axios.post(route("grp.models.profile.second-step-prompt"), { outcome }).catch(() => {
        // ponytail: not recorded means the dialog shows once more on the next page load, nothing lost
    })
}

onMounted(() => {
    if (!prompt || (!canUsePasskey && !isRequired)) {
        return
    }
    visible.value = true
    record("shown")
})

const close = () => {
    visible.value = false
    layout.second_step_prompt = null
}

const later = () => {
    if (!isAdded.value) {
        record("later")
    }
    close()
}

const addPasskey = async () => {
    isAdding.value = true
    errorMessage.value = null
    try {
        await Passkeys.register({ name: ctrans("My device") })
        isAdded.value = true
    } catch (error) {
        if (error instanceof PasskeyExistsError) {
            isAdded.value = true
        } else if (!(error instanceof UserCancelledError)) {
            errorMessage.value = ctrans("Could not create passkey")
        }
    } finally {
        isAdding.value = false
    }
}
</script>

<template>
    <Dialog :visible="visible" modal :header="ctrans('Sign in with a passkey')" :style="{ width: '26rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false" @update:visible="later">
        <div v-if="isAdded" class="flex flex-col items-center gap-y-2 py-2 text-center">
            <FontAwesomeIcon icon="fal fa-check-circle" class="text-4xl text-green-600" aria-hidden="true" />
            <p class="text-sm font-semibold text-gray-800">{{ ctrans("Passkey added") }}</p>
            <p class="text-sm text-gray-600">{{ ctrans("Next time, choose Sign in with passkey on the login page. No password to type.") }}</p>
        </div>

        <div v-else class="flex flex-col items-center gap-y-3 py-2 text-center">
            <FontAwesomeIcon icon="fal fa-fingerprint" class="text-4xl text-[var(--app-accent)]" aria-hidden="true" />
            <p v-if="isRequired" class="text-sm text-gray-700">
                {{ ctrans("Your account can approve payments and see staff pay, so it deserves the strongest sign-in we have. A passkey is your fingerprint, face or screen lock.") }}
            </p>
            <p v-else class="text-sm text-gray-700">
                {{ ctrans("Sign in with your fingerprint, face or screen lock. It is quicker than a password and much harder to steal.") }}
            </p>
            <p v-if="(prompt?.peers_with_passkey ?? 0) >= 5" class="text-sm text-gray-600">
                {{ ctrans(":count admins and accountants here already use one.", { count: String(prompt?.peers_with_passkey) }) }}
            </p>
            <p v-if="requiredFrom" class="rounded-md bg-amber-50 px-3 py-1.5 text-sm font-semibold text-amber-700">
                {{ ctrans("Required from :date", { date: requiredFrom }) }}
            </p>
            <p v-if="!canUsePasskey" class="text-sm text-gray-600">
                {{ ctrans("This browser does not support passkeys. Set up a code app on your profile instead.") }}
            </p>
            <p v-if="errorMessage" class="text-xs text-red-500">{{ errorMessage }}</p>
            <Link :href="route('grp.profile.edit')" data-track="action:second-step-code-app" class="text-xs text-gray-500 underline hover:text-gray-700" @click="close">
                {{ ctrans("Use a code app instead") }}
            </Link>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button v-if="isAdded" type="primary" full :label="ctrans('Done')" @click="later">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <template v-else>
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Later')" data-track="action:second-step-later" @click="later">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-clock" class="text-gray-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button v-if="canUsePasskey" type="primary" full :label="ctrans('Add passkey')" :loading="isAdding" :disabled="isAdding" data-track="action:second-step-add" @click="addPasskey">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-fingerprint" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </template>
            </div>
        </template>
    </Dialog>
</template>
