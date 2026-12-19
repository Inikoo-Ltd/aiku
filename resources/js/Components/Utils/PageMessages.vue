<script setup lang="ts">
import Message from "primevue/message"
import { usePageMessages } from "@/Composables/usePageMessages"

const { messages, dismiss } = usePageMessages()
</script>

<template>
    <div v-if="messages?.length" role="alert" class="space-y-2">
        <Message
            v-for="message in messages"
            :key="message.id"
            :severity="message.severity"
            closable
            @close="dismiss(message.id)">
            <span class="text-sm"><span v-if="message.title" class="font-medium">{{ message.title }}: </span>{{ message.text }}</span>
        </Message>
    </div>
</template>
