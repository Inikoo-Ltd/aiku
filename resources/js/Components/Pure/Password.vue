<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { ref } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faEye, faEyeSlash } from "@fal"
import InputText from "@/Components/Pure/InputText.vue"
import { ctrans } from "@/Composables/useTrans"

defineOptions({ inheritAttrs: false })

const model = defineModel<string | null>()
const isShown = ref(false)
</script>

<template>
    <div class="relative">
        <InputText v-model="model" v-bind="$attrs" :type="isShown ? 'text' : 'password'" class="!px-10" fluid />
        <button
            type="button"
            class="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-md text-slate-400 hover:text-slate-600 focus-visible:outline focus-visible:outline-1 focus-visible:-outline-offset-2 focus-visible:outline-[var(--app-accent)]"
            :aria-label="isShown ? ctrans('Hide password') : ctrans('Show password')"
            @click="isShown = !isShown"
        >
            <FontAwesomeIcon :icon="isShown ? faEyeSlash : faEye" fixed-width aria-hidden="true" />
        </button>
    </div>
</template>
