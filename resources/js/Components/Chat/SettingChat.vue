<script setup lang="ts">
import { ref, onMounted, inject, watch } from "vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Dropdown from "@/Components/Pure/Select.vue"
import InputSwitch from "primevue/inputswitch"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { useWebPushDevice } from "@/Composables/useWebPushDevice"
import { playNotificationSoundFile, buildStorageUrl } from "@/Composables/useNotificationSound"
import { useChatLanguages } from "@/Composables/useLanguages"
import MultiSelect from "@/Components/Pure/MultiSelect.vue"
import { chatMyLanguages, chatOwnLanguage, saveChatTranslation } from "@/Composables/useChatTranslation"

defineProps<{
    contact?: any
}>()

const emit = defineEmits(["close"])

const layout: any = inject("layout", {})
const baseUrl = layout?.appUrl ?? ""
const soundUrl = buildStorageUrl("sound/notification.mp3", baseUrl)
const userId = layout?.user?.id
const agent = ref<any>(null)

const form = ref({
    max_concurrent_chats: 100,
    is_available: true,
    specialization: [] as string[],
    language_id: null as number | null,
})

const { languages, fetchLanguages } = useChatLanguages(baseUrl)

const setMyLanguages = (codes: string[]) => {
    chatMyLanguages.value = codes.filter((code) => code !== chatOwnLanguage.value)
    saveChatTranslation()
}

const specializations = ref<
    { value: string; label: string }[]
>([])

const specializationValue = ref<string | null>(null)

const fetchSpecializations = async () => {
    try {
        const response = await axios.get(
            `${baseUrl}/app/api/chats/agents/specializations`
        )
        specializations.value = response.data.data
    } catch (e) {
        console.error("Failed to fetch specializations", e)
    }
}

const fetchAgentSetting = async () => {
    try {
        const { data } = await axios.get(
            `${baseUrl}/app/api/chats/agents/${userId}`
        )
        const agentData = data.data
        agent.value = agentData

        form.value = {
            max_concurrent_chats: agentData.max_concurrent_chats,
            is_available: agentData.is_available,
            specialization: agentData.specialization ?? [],
            language_id: agentData.language?.id ?? null,
        }

        specializationValue.value = form.value.specialization[0] ?? null
    } catch (e) {
        console.error("Failed to fetch agent setting", e)
    }
}

const saveSettings = async () => {
    try {
        await axios.put(
            `${baseUrl}/app/api/chats/agents/${userId}/update`,
            {
                max_concurrent_chats: form.value.max_concurrent_chats,
                is_available: form.value.is_available,
                specialization: specializationValue.value ? [specializationValue.value] : [],
                language_id: form.value.language_id,
            }
        )
        if (layout?.user && form.value.language_id) {
            layout.user.chat_language_id = form.value.language_id
            chatOwnLanguage.value = languages.value.find((language) => language.id === form.value.language_id)?.code ?? chatOwnLanguage.value
        }
        await fetchAgentSetting()
    } catch (e) {
        console.error("Failed to fetch agent setting", e)
    }
}

const { permission: notificationPermission, failed: notificationFailed, busy: notificationBusy, enable: enableNotifications } = useWebPushDevice()

const enableBrowserNotification = async () => {
    await enableNotifications()
    if (notificationPermission.value === "granted") {
        playNotificationSoundFile(soundUrl)
    }
}

watch(specializationValue, (val) => {
    form.value.specialization = val ? [val] : []
})

watch(
    () => specializations.value,
    (opts) => {
        if (!opts.length) return

        form.value.specialization = [...form.value.specialization]
    },
    { immediate: true }
)

onMounted(async () => {
    await fetchSpecializations()
    await fetchLanguages()
    await fetchAgentSetting()
})
</script>

<template>
    <div class="flex flex-col gap-4 text-sm w-full min-w-0 overflow-x-hidden">
        <div class="border-b pb-3">
            <div class="font-semibold text-gray-800">
                {{ agent?.user?.name }}
            </div>
            <div class="text-xs text-gray-500">
                {{ ctrans("Agent Settings") }}
            </div>
        </div>

        <div class="flex flex-col gap-5">
            <div class="flex flex-col gap-1">
                <label class="text-xs text-gray-500">{{ ctrans("Max Concurrent Chats") }}</label>
                <InputNumber v-model="form.max_concurrent_chats" :min="1" :max="100" class="w-full" @blur="saveSettings" />
            </div>

            <div class="flex items-center justify-between">
                <span class="text-gray-700">{{ ctrans("Available for chats") }}</span>
                <InputSwitch v-model="form.is_available" @update:model-value="saveSettings" />
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-xs text-gray-500">{{ ctrans("Specialization") }}</label>
                <Dropdown v-model="specializationValue" :options="specializations" optionLabel="label" optionValue="value"
                    :placeholder="ctrans('Select specialization')" class="w-full" @change="saveSettings" />
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-xs text-gray-500">{{ ctrans("Default Language") }}</label>
                <Dropdown v-model="form.language_id" :options="languages" optionLabel="name" optionValue="id"
                    :placeholder="ctrans('Select language')" class="w-full" @change="saveSettings" />
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-xs text-gray-500">{{ ctrans("Languages I read") }}</label>
                <MultiSelect :model-value="[...new Set([chatOwnLanguage, ...chatMyLanguages].filter(Boolean))]" :options="languages"
                    option-label="name" option-value="code" :option-disabled="(option: any) => option.code === chatOwnLanguage"
                    filter display="chip" class="w-full" @update:model-value="setMyLanguages" />
                <span class="text-xs text-gray-400">{{ ctrans("Chats and emails in these languages are not translated. The others are shown in your language.") }}</span>
            </div>

            <div class="flex flex-col gap-2 pt-3 border-t">
                <div class="flex items-center justify-between">
                    <span class="text-gray-700">{{ ctrans("Browser Notifications") }}</span>
                    <Button :label="ctrans('Enable')" type="primary" :loading="notificationBusy" @click="enableBrowserNotification"
                        v-if="notificationPermission === 'default'" />
                    <span v-else-if="notificationPermission !== 'granted'" class="text-xs text-red-600">{{ notificationPermission === "denied" ? ctrans("Notifications are blocked in this browser. Allow them in the browser settings") : ctrans("This browser does not support notifications") }}</span>
                    <span v-else class="text-green-600 text-xs font-medium">{{ ctrans("Enabled") }}</span>
                </div>
                <div class="text-xs text-gray-400">
                    {{ ctrans("Allow browser notification and sound when new chat message arrives.") }}
                </div>
                <div v-if="notificationFailed" class="text-xs text-red-600">{{ ctrans("Could not change notifications on this device") }}</div>
            </div>

        </div>
    </div>
</template>

