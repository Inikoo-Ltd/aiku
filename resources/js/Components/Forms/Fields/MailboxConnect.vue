<script setup lang="ts">
import { computed, ref, onMounted } from "vue"
import { router } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faEnvelope, faCheckCircle, faExclamationTriangle, faSyncAlt } from "@fal"
import Dialog from "@/Components/Utils/Dialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { useFormatTime } from "@/Composables/useFormatTime"

defineOptions({ inheritAttrs: false })

const props = defineProps<{
    fieldData: {
        value: {
            can_connect?: boolean
            connected: boolean
            email: string | null
            connected_at: string | null
            revoked_at?: string | null
            connect_url: string
            disconnect_route: { name: string; parameters: any }
            sync_route?: { name: string; parameters: any }
            inbox_url?: string
            connected_query?: string
            texts?: {
                connected?: string
                not_connected?: string
                not_connected_title?: string
                success?: string
                success_title?: string
                confirm_disconnect?: string
                connect?: string
                reconnect?: string
                revoked?: string
                sync?: string
            }
        }
    }
}>()

const isDisconnecting = ref(false)
const isSyncing = ref(false)
const showSuccessDialog = ref(false)

const canConnect = computed(() => props.fieldData.value.can_connect !== false)

const connectedQuery = props.fieldData.value.connected_query ?? "mailbox_connected"

onMounted(() => {
    if (new URLSearchParams(window.location.search).get(connectedQuery) === "1") {
        showSuccessDialog.value = true
    }
})

const closeSuccessDialog = () => {
    showSuccessDialog.value = false
    const url = new URL(window.location.href)
    url.searchParams.delete(connectedQuery)
    history.replaceState(null, "", url.toString())
}

const disconnect = () => {
    if (!confirm(props.fieldData.value.texts?.confirm_disconnect ?? ctrans("Disconnect this mailbox? Emails will stop arriving in the CRM."))) {
        return
    }
    router.post(route(props.fieldData.value.disconnect_route.name, props.fieldData.value.disconnect_route.parameters), {}, {
        onStart: () => (isDisconnecting.value = true),
        onFinish: () => (isDisconnecting.value = false),
    })
}

const sync = () => {
    if (!props.fieldData.value.sync_route) {
        return
    }
    router.post(route(props.fieldData.value.sync_route.name, props.fieldData.value.sync_route.parameters), {}, {
        preserveScroll: true,
        onStart: () => (isSyncing.value = true),
        onFinish: () => (isSyncing.value = false),
    })
}
</script>

<template>
    <Dialog v-model:visible="showSuccessDialog" :header="fieldData.value.texts?.success_title ?? ctrans('Mailbox connected')" modal :style="{ width: '32rem' }">
        <div class="space-y-4">
            <p v-if="fieldData.value.texts?.success" class="text-sm text-gray-700">{{ fieldData.value.texts.success }}</p>
            <p v-else class="text-sm text-gray-700">
                {{ ctrans("Emails sent to") }} <span class="font-medium">{{ fieldData.value.email }}</span> {{ ctrans("now arrive as conversations in the chat inbox, next to website chat and WhatsApp. Reply from there and the answer is sent by email from this address.") }}
            </p>
            <div class="flex justify-end gap-3">
                <Button :label="ctrans('Close')" type="tertiary" size="sm" @click="closeSuccessDialog" />
                <a v-if="fieldData.value.inbox_url" :href="fieldData.value.inbox_url">
                    <Button :label="ctrans('Open chat inbox')" type="primary" size="sm" />
                </a>
            </div>
        </div>
    </Dialog>

    <div class="w-full max-w-2xl rounded-md border border-gray-200 bg-white p-4">
        <template v-if="fieldData.value.connected">
            <div class="flex items-start gap-3">
                <FontAwesomeIcon v-if="fieldData.value.revoked_at" :icon="faExclamationTriangle" class="mt-0.5 text-amber-500" fixed-width />
                <FontAwesomeIcon v-else :icon="faCheckCircle" class="mt-0.5 text-green-500" fixed-width />
                <div class="min-w-0 flex-1">
                    <div class="text-sm font-medium text-gray-700 truncate">{{ fieldData.value.email }}</div>
                    <div v-if="fieldData.value.revoked_at" class="text-xs text-amber-700">
                        {{ ctrans("Google stopped this connection") }} · {{ useFormatTime(fieldData.value.revoked_at) }}.
                        {{ fieldData.value.texts?.revoked ?? ctrans("No mail is fetched until it is reconnected.") }}
                        <a v-if="canConnect" :href="fieldData.value.connect_url" class="mt-2 block">
                            <Button :label="fieldData.value.texts?.reconnect ?? ctrans('Reconnect Google mailbox')" :icon="faEnvelope" type="primary" size="xs" />
                        </a>
                    </div>
                    <div v-else class="text-xs text-gray-500">
                        {{ ctrans("Connected") }}<template v-if="fieldData.value.connected_at"> · {{ useFormatTime(fieldData.value.connected_at) }}</template>
                    </div>
                    <p class="mt-2 text-xs text-gray-500">
                        {{ fieldData.value.texts?.connected ?? ctrans("Customer emails arriving in this mailbox appear as conversations in the CRM inbox. Replies written there are sent from this address.") }}
                    </p>
                </div>
                <div class="flex shrink-0 gap-2">
                    <Button v-if="fieldData.value.sync_route && !fieldData.value.revoked_at" :label="fieldData.value.texts?.sync ?? ctrans('Sync now')" type="tertiary" size="xs" :loading="isSyncing" @click="sync">
                        <template #icon>
                            <FontAwesomeIcon :icon="faSyncAlt" class="text-gray-500" fixed-width />
                        </template>
                    </Button>
                    <Button v-if="canConnect" :label="ctrans('Disconnect')" type="negative" size="xs" :loading="isDisconnecting" @click="disconnect" />
                </div>
            </div>
        </template>

        <template v-else>
            <div class="flex items-start gap-3">
                <FontAwesomeIcon :icon="faEnvelope" class="mt-0.5 text-gray-400" fixed-width />
                <div class="min-w-0 flex-1">
                    <div class="text-sm font-medium text-gray-700">{{ fieldData.value.texts?.not_connected_title ?? ctrans("No mailbox connected") }}</div>
                    <p class="mt-1 text-xs text-gray-500">
                        {{ fieldData.value.texts?.not_connected ?? ctrans("Sign in with the address customers write to, for example info@ or care@ of this shop, not with your own account. The account you pick is the inbox that gets connected.") }}
                    </p>
                    <a v-if="canConnect" :href="fieldData.value.connect_url" class="mt-3 inline-block">
                        <Button :label="fieldData.value.texts?.connect ?? ctrans('Connect Google mailbox')" :icon="faEnvelope" type="primary" size="xs" />
                    </a>
                </div>
            </div>
        </template>

        <p v-if="!canConnect" class="mt-3 text-xs font-medium text-gray-700">
            {{ ctrans("Only an administrator of the organisation or shop can connect or disconnect this inbox.") }}
        </p>
    </div>
</template>
