<script setup lang='ts'>
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faInfoCircle } from '@fal'
import { library } from '@fortawesome/fontawesome-svg-core'
library.add(faInfoCircle)

const props = defineProps<{
    information: string
    multiline?: boolean
}>()
</script>

<template>
    <span v-tooltip="multiline ? { content: information, popperClass: 'whitespace-pre-line' } : information" class="opacity-60 hover:opacity-100 cursor-pointer">
        <FontAwesomeIcon icon='fal fa-info-circle' fixed-width aria-hidden='true' />
    </span>
</template>