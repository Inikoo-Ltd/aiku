<script setup lang="ts">
const props = defineProps<{}>()


import { useIrisLayoutStore } from "@/Stores/irisLayout"
import { provide, ref} from 'vue'
import { initialiseIrisApp } from '@/Composables/initialiseIris'

import { usePage } from "@inertiajs/vue3";
import { useLightOnly } from "@/Composables/useAppearance"


initialiseIrisApp()
const layout = useIrisLayoutStore()
provide('layout', layout)

useLightOnly()


const isOpenMenuMobile = ref(false)
provide("isOpenMenuMobile", isOpenMenuMobile);
</script>

<template>
    <div class="relative">
        <slot></slot>
    </div>
</template>
