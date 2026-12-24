import { onBeforeUnmount, ref, watch, type Ref } from "vue"

let startedInVerba = false
window.addEventListener("dragstart", () => (startedInVerba = true), true)
;["dragend", "pointerdown"].forEach((name) => window.addEventListener(name, () => (startedInVerba = false), true))

export function useDropZone(canDropFiles: Ref<boolean>, addFiles: (files: FileList) => void) {
    const isDragging = ref(false)
    const stopDragging = () => {
        isDragging.value = false
    }

    function onDragOver(event: DragEvent) {
        isDragging.value = !startedInVerba && canDropFiles.value && !!event.dataTransfer?.types.includes("Files")
    }

    function onDragLeave(event: DragEvent) {
        const next = event.relatedTarget as Node | null
        if (!next || !(event.currentTarget as HTMLElement).contains(next)) {
            stopDragging()
        }
    }

    function onDrop(event: DragEvent) {
        stopDragging()
        if (!startedInVerba && canDropFiles.value && event.dataTransfer?.files.length) {
            addFiles(event.dataTransfer.files)
        }
    }

    const WINDOW_EVENTS = ["blur", "dragend", "drop"] as const
    WINDOW_EVENTS.forEach((name) => window.addEventListener(name, stopDragging))
    onBeforeUnmount(() => WINDOW_EVENTS.forEach((name) => window.removeEventListener(name, stopDragging)))
    watch(canDropFiles, (can) => can || stopDragging())

    return { isDragging, onDragOver, onDragLeave, onDrop, stopDragging }
}
