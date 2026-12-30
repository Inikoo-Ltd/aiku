<script setup lang="ts">
import { inject, onMounted } from "vue"
import WebPreview from "@/Layouts/WebPreview.vue"
import { getIrisAnnouncementComponent } from "@/Iris/Composables/getIrisComponents"
import { irisStyleVariables } from "@/Composables/Workshop"
import { setColorStyleRoot } from "@/Composables/useApp"
import "@/../css/Iris/editor.css"

defineOptions({ layout: WebPreview })

const props = defineProps<{
    announcement: {
        ulid: string
        template_code: string | null
        fields: Record<string, unknown> | null
        container_properties: Record<string, unknown> | null
        settings: Record<string, unknown> | null
    }
    layout: { color?: string[] } | null
    draft_checksums: Record<string, string>
}>()

const layout = inject<{ app: { theme: string[] } }>("layout", { app: { theme: [] } })

onMounted(() => {
    if (props.layout?.color) {
        layout.app.theme = props.layout.color
        setColorStyleRoot(props.layout.color)
        irisStyleVariables(props.layout.color)
    }
})
</script>

<template>
    <div class="editor-class" data-mobile-check-ready :data-draft-checksums="JSON.stringify(draft_checksums)" @click.capture.prevent>
        <div v-if="announcement.template_code" :data-mobile-check-block="announcement.template_code">
            <component :is="getIrisAnnouncementComponent(announcement.template_code)" :announcementData="announcement" />
        </div>
    </div>
</template>
