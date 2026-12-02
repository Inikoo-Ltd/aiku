<script setup lang='ts'>
import { ctrans } from '@/Composables/useTrans'
import { computed, ref } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faPencil, faStickyNote, faTrash, faLock } from '@fas'
import { faTimes, faSyncAlt, faFilePdf, faSave } from '@fal'
import { faExclamationTriangle } from '@fad'
import { faPlus, faStickyNote as farStickyNote } from '@far'
import { library } from '@fortawesome/fontawesome-svg-core'
import Modal from '@/Components/Utils/Modal.vue'
import PureTextarea from '@/Components/Pure/PureTextarea.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import axios from 'axios'
import { router } from '@inertiajs/vue3'
import { routeType } from '@/types/route'
import { PDRNotes } from '@/types/Pallet'
// import { layoutStructure } from '@/Composables/useLayoutStructure'
import { useBasicColor } from '@/Composables/useColors'
import InformationIcon from '../Utils/InformationIcon.vue'
import LoadingIcon from '../Utils/LoadingIcon.vue'
library.add(faPencil, faStickyNote, farStickyNote, faSave, faTrash, faPlus, faLock, faTimes, faSyncAlt, faExclamationTriangle, faFilePdf)

// const layout = inject('layout', layoutStructure)

const props = defineProps<{
    noteData: PDRNotes
    updateRoute: routeType
    alternativeStyle?: boolean
    disableModal?: boolean
}>()

const emits = defineEmits<{
    (e: 'submitted', payload: { field: string, note: string }): void
    (e: 'click'): void
}>()

// Section: Modal Note
const noteModalValue = ref(props.noteData.note)
const isModalOpen = ref(false)
const isSubmitNoteLoading = ref(false)
const submitError = ref('')

const onSubmitNote = () => {
    isSubmitNoteLoading.value = true
    submitError.value = ''
    emits('submitted', { field: props.noteData.field, note: noteModalValue.value })
    router.patch(route(props.updateRoute.name, props.updateRoute.parameters), {
            [props.noteData.field]: noteModalValue.value
        },
        {
            headers: { "Content-Type": 'application/json' },
            onSuccess: () => {
                props.noteData.note = noteModalValue.value
                isModalOpen.value = false
            },
            onError: (errors) => {
                submitError.value = Object.values(errors)[0] || ctrans('Failed to update the note, try again.')
            },
            onFinish: () => {
                isSubmitNoteLoading.value = false
            }
        }
    )   
}

// const onFetchNotes = async () => {
//     isSubmitNoteLoading.value = true
//     try {
//         const response = await axios.patch(route(props.fetchRoute.name, props.fetchRoute.parameters), {
//             [props.noteData.field]: true
//         },
//         {
//                 headers: { "Content-Type": 'application/json' },
//         }
//         )

//         props.noteData.note = response.data?.[props.noteData.field] || ''
//     } catch  {
//         notify({
// 			title: "Failed",
// 			text: "Failed to fetch the note, try again.",
// 			type: "error",
// 		})
//     }

//     isSubmitNoteLoading.value = false
//     isModalOpen.value = false
// }

const fallbackColor = '#374151'  // Color
const fallbackAccentColor = '#9ca3af'

const isFilled = computed(() => !!props.noteData.note?.trim() || !!props.noteData.pdf_preview)
const canAddNote = computed(() => !isFilled.value && !!props.noteData.editable)

const accentColor = computed(() => useBasicColor(props.noteData.bgColor) || props.noteData.bgColor || fallbackAccentColor)
const strongAccentColor = computed(() => `color-mix(in srgb, ${accentColor.value} 85%, black)`)
const filledHeaderTextColor = '#111827'
const headerTextColor = computed(() => props.noteData.textColor || (isFilled.value ? filledHeaderTextColor : fallbackColor))

const boxStyle = computed(() => ({
    backgroundColor: isFilled.value ? `color-mix(in srgb, ${accentColor.value} 20%, white)` : '#ffffff',
    color: fallbackColor,
    border: isFilled.value ? `1px solid ${strongAccentColor.value}` : `1px dashed ${accentColor.value}`
}))

const headerStyle = computed(() => ({
    backgroundColor: `color-mix(in srgb, ${accentColor.value} ${isFilled.value ? 60 : 25}%, white)`,
    color: props.noteData.color || headerTextColor.value
}))

const isPdfPreviewOpen = ref(false)

const closeModal = () => {
    isModalOpen.value = false
    noteModalValue.value = props.noteData.note
}

const openModal = () => {
    submitError.value = '';
    isModalOpen.value = true;
    emits('click');
}
</script>

<template>
    <div v-if="!alternativeStyle" class="relative w-full xpt-4 rounded overflow-hidden" :style="boxStyle">
        <!-- Section: Header -->
        <div class="xabsolute top-0 left-0 w-full flex gap-x-1 lg:pr-0 justify-between lg:justify-normal">
            <div class="w-full flex items-center justify-between text-xs truncate gap-x-2 text-center py-0.5 pl-3 pr-3" :style="headerStyle">
                <div
                    :style="{ color: headerTextColor }"
                    class="flex flex-wrap items-center gap-x-1"
                >
                    <FontAwesomeIcon
                        :icon="isFilled ? 'fas fa-sticky-note' : 'far fa-sticky-note'"
                        :style="isFilled ? undefined : { color: strongAccentColor }"
                        fixed-width
                        aria-hidden="true"
                    />
                    {{ noteData.label }}
                    <InformationIcon v-if="noteData.information" :information="noteData.information" />
                    <span v-if="noteData.warning" v-tooltip="noteData.warning">
                        <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="text-yellow-500" fixed-width aria-hidden="true" />
                    </span>
                    
                    <!-- Button: fetch notes from Order -->
                    <!-- <span 
                        v-if="props.fetchRoute?.name"
                        v-tooltip="ctrans('Duplicate note from Order (only :field)', { field: noteData.label })"
                        @click="() => onFetchNotes()"
                        class="ml-2 cursor-pointer text-xxs text-gray-500 hover:text-gray-700 underline">
                        {{ ctrans('Click to sync from order') }}
                        <span>
                            <LoadingIcon v-if="isSubmitNoteLoading" />
                            <FontAwesomeIcon v-else icon="fal fa-sync-alt" class="" fixed-width aria-hidden="true" />
                        </span>
                    </span> -->


                    <!-- <Button
                        
                        
                        :label=""
                        :loading="isSubmitNoteLoading"
                        icon="fal fa-sync-alt"
                        size="xxs"
                        key="1"
                        class="ml-2"
                        type="tertiary"
                    /> -->
                </div>

                <!-- Section: Actions -->
                <template v-if="noteData.editable">
                    <!-- Icon: pencil (edit) -->
                    <div v-if="noteData.note?.trim()" @click="openModal()" v-tooltip="ctrans('Edit note')" class="group px-0.5 cursor-pointer w-fit h-5 flex items-center">
                        <FontAwesomeIcon icon='fas fa-pencil' size="xs" class='group-hover:text-gray-100'
                            fixed-width aria-hidden='true'
                            :style="{
                                color: headerTextColor
                            }"
                        />
                    </div>

                    <!-- Icon: Plus (add note) -->
                    <div v-else @click="openModal()" class="h-5 aspect-square flex items-center justify-center cursor-pointer">
                        <FontAwesomeIcon v-tooltip="ctrans('Add note')" icon='far fa-plus' class='' fixed-width aria-hidden='true'
                        :style="{
                            color: headerTextColor
                        }"
                    />
                    </div>
                </template>

                <!-- Icon: Lock -->
                <div v-else v-tooltip="noteData.lockMessage || ctrans('This note is not editable')" class="h-5 flex items-center cursor-not-allowed">
                    <FontAwesomeIcon icon='fas fa-lock' class="text-black/50" fixed-width aria-hidden='true' />
                </div>
            </div>
        </div>

        <!-- Section: Note -->
        <div
            @click="canAddNote ? openModal() : false"
            @dblclick="noteData.editable && !canAddNote ? openModal() : false"
            v-tooltip="noteData.editable && !canAddNote ? ctrans('Double click to edit') : false"
            class="group/note h-full max-h-32 mx-auto items-center px-4 pt-2 pb-2 text-xxs break-words"
            :class="noteData.editable ? 'cursor-pointer' : ''"
        >
            <div v-if="noteData.pdf_preview" class="mb-2">
                <Button
                    :label="ctrans('View PDF')"
                    icon="fal fa-file-pdf"
                    size="xxs"
                    type="tertiary"
                    @click="() => isPdfPreviewOpen = true"
                />
            </div>

            <template v-if="noteData.note?.trim()">{{ noteData.note }}</template>
            <span v-else-if="canAddNote" class="inline-flex items-center gap-x-1 select-none text-xs font-medium text-gray-700 group-hover/note:underline">
                <FontAwesomeIcon icon="far fa-plus" :style="{ color: strongAccentColor }" fixed-width aria-hidden="true" />
                {{ ctrans('Add note') }}
            </span>
            <span v-else class="italic select-none text-gray-500">
                {{ ctrans('No note added') }}
            </span>
        </div>
    </div>
    <button
        v-else
        @click="openModal()"
        class="inline-flex items-center gap-2 px-3 py-1.5 text-sm font-medium rounded-md border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors"
    >
        <slot name="buttonClick">
            <FontAwesomeIcon icon="fal fa-sticky-note" class="text-amber-500 text-xs" fixed-width />
            {{ ctrans("Add Note") }}
        </slot>
    </button>

    <Modal v-if="noteData.pdf_preview" :isOpen="isPdfPreviewOpen" @onClose="() => isPdfPreviewOpen = false" width="w-full max-w-5xl">
        <div class="flex flex-col gap-y-2">
            <div class="flex items-center justify-between gap-x-4">
                <div class="text-lg font-semibold truncate">{{ noteData.pdf_preview.label }}</div>
                <a :href="route(noteData.pdf_preview.route.name, noteData.pdf_preview.route.parameters)" target="_blank" rel="noopener" class="text-sm text-gray-500 hover:text-gray-700 underline whitespace-nowrap">
                    {{ ctrans('Open in new tab') }}
                </a>
            </div>
            <iframe
                :src="route(noteData.pdf_preview.route.name, noteData.pdf_preview.route.parameters)"
                :title="noteData.pdf_preview.label"
                class="w-full h-[75vh] rounded border border-gray-200"
            />
        </div>
    </Modal>

    <Modal v-if="!disableModal" :isOpen="isModalOpen" @onClose="closeModal" width="w-[600px]">
		<div class="min-h-64 max-h-96 px-2 overflow-auto flex flex-col justify-between">
            <div>
                <div class="text-xl font-semibold mb-2">
                    {{ noteData.label }} {{ ctrans("note") }}
                </div>
                <div class="relative isolate">
                    <div v-if="noteModalValue" @click="() => noteModalValue = ''" class="z-10 absolute top-1 right-1 text-red-400 hover:text-red-600 text-xxs cursor-pointer">
                        {{ ctrans("Clear") }}
                    </div>
                    <PureTextarea v-model="noteModalValue" counter :rows="6" @keydown.ctrl.enter="() => onSubmitNote()" maxLength="5000" />
                </div>
            </div>

            <div class="mt-7">
                <p v-if="submitError" class="mb-2 text-xs text-red-600">{{ submitError }}</p>
                <div class="flex w-full gap-2">
                    <Button :label="ctrans('Cancel')" type="tertiary" class="shrink-0" @click="closeModal">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button :label="ctrans('Save (Ctrl + enter)')" type="primary" full @click="() => onSubmitNote()" :loading="isSubmitNoteLoading" :disabled="noteModalValue == noteData.note">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-save" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </div>
		</div>
	</Modal>
</template>