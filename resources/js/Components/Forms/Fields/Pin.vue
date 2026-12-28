<script setup lang="ts">
import Button from "@/Components/Elements/Buttons/Button.vue"
import { computed, ref } from "vue"
import { faSyncAlt, faHistory } from "@fortawesome/free-solid-svg-icons"
import { library } from "@fortawesome/fontawesome-svg-core"
import { routeType } from "@/types/route"
import axios from "axios"
import { get } from "lodash-es"
import { ctrans } from "@/Composables/useTrans"

library.add(faSyncAlt)
defineOptions({ inheritAttrs: false })

const props = defineProps<{
    form: any;
    fieldName: string;
    fieldData: {
        required: boolean;
        route_generate: routeType
    };
}>()

// Some generated pin emojis are more than one Unicode codepoint (a skin tone modifier or
// variation selector attached to a base emoji), so Array.from(string) would split them into
// an extra, empty-looking box. Segment by grapheme cluster instead so each tap/emoji is one box.
const pinCharacters = computed(() => {
    const value = props.form[props.fieldName]
    if (!value) return []

    if (typeof Intl !== "undefined" && "Segmenter" in Intl) {
        return Array.from(new Intl.Segmenter(undefined, { granularity: "grapheme" }).segment(value), (s) => s.segment)
    }

    return Array.from(value)
})

const emits = defineEmits()
const originalPin = props.form[props.fieldName]

const historyPin = () => {
    const data = { ...props.form, [props.fieldName]: originalPin }
    emits("update:form", data)
}

const isLoadingGenerate = ref(false)
const generateNewPin = async () => {
    isLoadingGenerate.value = true
    await axios
        .get(route(props.fieldData.route_generate.name, props.fieldData.route_generate.parameters))
        .then((response: any) => {
            props.form[props.fieldName] = response.data.pin
        })
    isLoadingGenerate.value = false

}

</script>

<template>
    <div class="mb-4 flex space-x-2">
        <Button @click="historyPin" type="tertiary" :icon="faHistory" size="xs" v-tooltip="ctrans('Undo')" />
        <Button @click="generateNewPin" :label="ctrans('generate')" :icon="faSyncAlt" size="xs" :loading="isLoadingGenerate" />
    </div>

    <div class="flex  gap-1 flex-wrap rounded-lg" :class="get(form, ['errors', `${fieldName}`]) ? 'errorShake' : ''">
        <template v-if="form[fieldName]">
            <div v-for="(value, index) in pinCharacters" :key="index"
                 class="relative w-10 h-10 flex items-center justify-center text-lg font-medium border border-gray-300 rounded-lg bg-white shadow-sm hover:bg-blue-50 transition duration-150">
                <span>{{ value }}</span>
            </div>
        </template>

        <template v-else>
            {{ ctrans('No Pin yet') }}
        </template>
    </div>

    <p v-if="get(form, ['errors', `${fieldName}`])" class="mt-2 text-sm text-red-600" :id="`${fieldName}-error`">
        {{ form.errors[fieldName] }}
    </p>


</template>
