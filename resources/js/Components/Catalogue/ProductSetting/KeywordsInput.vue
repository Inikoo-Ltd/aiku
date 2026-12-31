<script setup lang="ts">
import { computed, ref } from "vue"
import InputText from "@/Components/Pure/InputText.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faPlus, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"

const props = withDefaults(defineProps<{
    max?: number
    disabled?: boolean
    invalid?: boolean
    inputId?: string
}>(), {
    max: 3,
})

const keywords = defineModel<string[]>({ required: true })

const draft = ref("")

const isFull = computed(() => keywords.value.length >= props.max)

const add = () => {
    const typed = draft.value.split(",").map((keyword) => keyword.trim()).filter(Boolean)
    const known = new Set(keywords.value.map((keyword) => keyword.toLowerCase()))
    const fresh = typed.filter((keyword) => !known.has(keyword.toLowerCase()) && known.add(keyword.toLowerCase()))

    keywords.value = [...keywords.value, ...fresh].slice(0, props.max)
    draft.value = ""
}

const remove = (keyword: string) => {
    keywords.value = keywords.value.filter((existing) => existing !== keyword)
}
</script>

<template>
    <div class="space-y-2">
        <div class="flex gap-2">
            <InputText
                :id="inputId"
                v-model="draft"
                class="flex-1"
                :placeholder="ctrans('e.g. electric aroma diffuser, essential oil nebuliser')"
                :disabled="disabled || isFull"
                :invalid="invalid"
                @keydown.enter.prevent="add" />
            <Button type="tertiary" :label="ctrans('Add')" :disabled="disabled || isFull || !draft.trim()" @click="add">
                <template #icon>
                    <FontAwesomeIcon :icon="faPlus" class="text-green-600" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </div>

        <div v-if="keywords.length" class="flex flex-wrap gap-2">
            <span v-for="keyword in keywords" :key="keyword" class="inline-flex items-center gap-2 rounded-full border border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] px-3 py-1 text-xs font-medium text-[var(--app-accent-strong)]">
                {{ keyword }}
                <button v-if="!disabled" type="button" class="hover:opacity-70" :aria-label="ctrans('Remove :keyword', { keyword })" @click="remove(keyword)">
                    <FontAwesomeIcon :icon="faTimes" fixed-width aria-hidden="true" />
                </button>
            </span>
        </div>

        <p class="text-xs" :class="isFull ? 'font-medium text-green-700' : 'text-gray-500'">
            {{ ctrans(":count of :max added", { count: String(keywords.length), max: String(max) }) }}<template v-if="isFull"> · {{ ctrans("maximum reached") }}</template>
        </p>
    </div>
</template>
