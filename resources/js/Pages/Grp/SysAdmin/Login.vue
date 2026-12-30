<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import LoginPassword from '@/Components/Auth/LoginPassword.vue'
import Checkbox from '@/Components/Pure/Checkbox.vue'
import InputText from '@/Components/Pure/InputText.vue'
import ValidationErrors from '@/Components/ValidationErrors.vue'
import { ctrans } from '@/Composables/useTrans'
import { onMounted, onBeforeUnmount, ref } from 'vue'
import Button from '@/Components/Elements/Buttons/Button.vue'

import Layout from '@/Layouts/GrpAuth.vue'
import { releasePushDeviceAtLogin } from '@/Composables/useWebPushDevice'
import { Passkeys, UserCancelledError } from '@laravel/passkeys'
defineOptions({ layout: Layout })

defineProps<{
    connectingAssistant?: string | null
}>()

const isPhone = window.matchMedia('(pointer: coarse) and (max-width: 767px)').matches

const form = useForm({
    username: '',
    password: '',
    remember: isPhone,
})


const isLoading = ref(false)

const submit = () => {
    isLoading.value = true
    form.post(route('grp.login.show'), {
        onError: () => (
            isLoading.value = false
        ),
        onSuccess: () => {
            form.reset('password')
        }
    })
}

onMounted(() => releasePushDeviceAtLogin().catch(() => undefined))

const isPasskeySupported = Passkeys.isSupported()
const isPasskeyLoading = ref(false)
const passkeyError = ref<string | null>(null)

const loginWithPasskey = async () => {
    isPasskeyLoading.value = true
    passkeyError.value = null
    try {
        const { redirect } = await Passkeys.verify()
        window.location.href = redirect ?? '/dashboard'
    } catch (error) {
        isPasskeyLoading.value = false
        if (!(error instanceof UserCancelledError)) {
            passkeyError.value = ctrans('Could not sign in with passkey')
            console.error(error)
        }
    }
}

const _inputUsername = ref<{ $el: HTMLInputElement } | null>(null)

const hasFocused = ref(false)

const focusUsernameOnReturn = () => {
    if (document.visibilityState === 'visible' && !hasFocused.value) {
        _inputUsername.value?.$el.focus()
    }
}

onMounted(() => {
    if (!hasFocused.value && _inputUsername.value) {
        _inputUsername.value.$el.focus()
        hasFocused.value = true
    }

    document.addEventListener('visibilitychange', focusUsernameOnReturn)
})

onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', focusUsernameOnReturn)
})


</script> 

<template>

    <Head :title="ctrans('Login')" />
    <div v-if="connectingAssistant" class="mb-6 rounded-md border border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] px-4 py-3 text-sm">
        {{ ctrans('Log in to Aiku to connect :assistant. You will come straight back to finish.', { assistant: connectingAssistant }) }}
    </div>
    <form class="space-y-6" @submit.prevent="submit">
        <div>
            <label for="login" class="block text-sm font-medium text-gray-700">{{ ctrans('Username') }}</label>
            <div class="mt-1">
                <InputText v-model="form.username" ref="_inputUsername" id="username" name="username" fluid :autofocus="true"
                    autocomplete="username" required autocapitalize="none" autocorrect="off" spellcheck="false"
                    :placeholder="ctrans('Username')"
                    @keydown.enter="submit"
                    type="text"
                    class="max-md:min-h-[44px] max-md:!text-[16px]" />
            </div>
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-gray-700"> {{ ctrans('Password') }} </label>
            <div class="mt-1 flex flex-col rounded-md">
                <LoginPassword class="max-md:min-h-[44px] max-md:!text-[16px]" @keydown.enter="submit" :showProcessing="false" id="password" name="password" :form=form fieldName='password' placeholder="********" />
                <Link href="/resetpassword" class="w-fit text-xs max-md:text-[14px] max-md:py-3 mt-2 italic text-gray-600 hover:underline cursor-pointer">{{ ctrans("Forgot password?") }}</Link>
            </div>
        </div>

        <div class="flex items-center justify-between">
            <div class="flex items-center">
                <Checkbox name="remember-me" input-id="remember-me" v-model="form.remember" binary />
                <label for="remember-me" class="pl-2 block text-sm select-none max-md:text-[16px] max-md:leading-[44px]"> {{ ctrans('Remember me') }} </label>
            </div>
        </div>

        <div class="space-y-2">
            <Button full @click.prevent="submit" :loading="isLoading" :disabled="isLoading" :label="ctrans('Sign in')" type="indigo"/>
            <Button v-if="isPasskeySupported" full @click.prevent="loginWithPasskey" :loading="isPasskeyLoading" :disabled="isPasskeyLoading" :label="ctrans('Sign in with passkey')" type="white-w-outline"/>
            <p v-if="passkeyError" class="text-sm text-red-500">{{ passkeyError }}</p>
        </div>
    </form>

    <ValidationErrors />

</template>
