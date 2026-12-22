<script setup lang="ts">
import { faUpload } from '@fas'
import { library } from '@fortawesome/fontawesome-svg-core'
library.add(faUpload)

const props = defineProps<{
    data: any
    fieldName: string
    fieldData: any
    bannerType: string
}>()

</script>

<template>
    <div class="block w-full border p-2">
        <input />
    </div>
</template>
