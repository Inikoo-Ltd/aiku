<!--
  - Author Louis Perez
  - Created on 22-12-2026-17h-40m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { inject, ref } from "vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import MentionSuggestions from "@/Components/Tickets/MentionSuggestions.vue"
import { useMentionPicker } from "@/Composables/useMentionPicker"
import { ctrans } from "@/Composables/useTrans"
import { productDevelopmentMentionables } from "@/Components/Goods/ProductDevelopment/productDevelopmentMentionables"

defineOptions({ inheritAttrs: false })

withDefaults(defineProps<{
    rows?: number
    autoResize?: boolean
    invalid?: boolean
}>(), { rows: 2, autoResize: true })

const note = defineModel<string>({ default: "" })

const mentionables = inject(productDevelopmentMentionables, null)
const field = ref<{ $el: HTMLTextAreaElement } | null>(null)

const { suggestions, activeIndex, close, detect, insert, onKeydown } = useMentionPicker({
    element: () => field.value?.$el ?? null,
    mentionable: () => mentionables?.value,
    update: (value) => note.value = value,
})
</script>

<template>
    <div class="relative">
        <Textarea
            ref="field"
            v-model="note"
            v-bind="$attrs"
            :rows="rows"
            :autoResize="autoResize"
            class="w-full text-sm"
            :invalid="invalid"
            :placeholder="ctrans('Comment (required to ask for changes), type @ to tag someone')"
            @input="detect"
            @click="detect"
            @keydown="onKeydown"
            @blur="close"
        />
        <MentionSuggestions v-if="suggestions.length" :people="suggestions" :activeIndex="activeIndex" @pick="insert" @hover="(index) => activeIndex = index" />
    </div>
</template>
