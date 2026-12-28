<script setup lang='ts'>
import { computed } from 'vue'
import { useChatThemes } from '@/Composables/useChatThemes'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { library } from '@fortawesome/fontawesome-svg-core'
import { faCheck } from '@fas'
import ChatThemeSwatch from '@/Components/Utils/ChatThemeSwatch.vue'

library.add(faCheck)

const props = defineProps<{
    form: any
    fieldName: string
    submit: () => void
    asRightBar?: boolean
}>()

const themeKeys = computed(() => Object.keys(useChatThemes).filter((key) => !props.asRightBar || !useChatThemes[key].rail))

const onClickTheme = (key: string) => {
    props.form[props.fieldName] = key
    props.submit()
}
</script>

<template>
    <div class="grid w-full max-w-md grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
        <button v-for="key in themeKeys" :key="key" type="button"
            class="relative rounded-md transition hover:shadow-md focus:outline-none"
            :class="form[fieldName] === key ? 'ring-2 ring-offset-2 ring-[color:var(--app-accent)]' : ''"
            @click="() => onClickTheme(key)">
            <ChatThemeSwatch :theme-key="key" :as-right-bar="asRightBar" />
            <span v-if="form[fieldName] === key"
                class="absolute -right-1.5 -top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-[color:var(--app-accent)] text-[10px] text-[color:var(--app-accent-text)] shadow">
                <FontAwesomeIcon icon="fas fa-check" fixed-width aria-hidden="true" />
            </span>
        </button>
    </div>
</template>
