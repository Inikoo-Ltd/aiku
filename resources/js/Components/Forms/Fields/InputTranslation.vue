<script setup lang="ts">
import { ref, computed } from "vue"
import axios from "axios"
import { notify } from "@kyvg/vue3-notification"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faLanguage } from "@far"
import { faMale } from "@fas"
import { faOctopusDeploy } from "@fortawesome/free-brands-svg-icons"
import { ctrans } from "@/Composables/useTrans"
import TranslationRating from "@/Components/Forms/Fields/TranslationRating.vue"
import CatalogueTextHistory from "@/Components/Forms/Fields/CatalogueTextHistory.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Toggle from "@/Components/Pure/Toggle.vue"
import { faArrowToRight } from "@fal"
import { get } from "lodash-es"
interface Language {
  code: string
  [key: string]: any
}
defineOptions({ inheritAttrs: false })

const props = defineProps<{
  form: Record<string, any>
  fieldName: string
  fieldData: {
    main?: string
    reviewed?: boolean
    value?: string
    review_route?: { name: string; parameters: Record<string, unknown> }
    history_route?: { name: string; parameters: Record<string, unknown> }
    disable?: boolean
    show_follow_master?: boolean
    follow_master?: boolean
    textarea?: boolean
    language_from?: string
    language_to?: string
    languages: Record<string, Language>
  }
  updateRoute: {
    name: string
    parameters: []
  }
}>()

const emits = defineEmits()

const historyRoute = computed(() => {
  if (props.fieldData.history_route) return props.fieldData.history_route
  const review = props.fieldData.review_route
  return review ? { name: review.name.replace(".translation_review.store", ".text_versions"), parameters: review.parameters } : null
})

const onRestored = (text: string | null) => {
  props.form[props.fieldName] = text ?? ""
  props.form.defaults?.(props.fieldName, text ?? "")
  props.fieldData.reviewed = true
  emits("update:form", { ...props.form })
}

const loading = ref(false)


const languagesTo = ref<Language>(
  Object.values(props.fieldData.languages).find(
    (l: Language) => l.code === props.fieldData.language_to
  ) || Object.values(props.fieldData.languages)[0]
)

if (typeof props.form[props.fieldName] !== "string") {
  props.form[props.fieldName] = ""
  props.form.defaults?.(props.fieldName, "")
}


const isDisabled = computed(() =>
  // props.fieldData.disable || !props.fieldData.main || loading.value
  props.fieldData.disable || loading.value
)

const isTextarea = computed(() => !!props.fieldData.textarea)

const controlClass = computed(() => [
  get(props.form, ['errors', props.fieldName]) ? 'border-red-500' : '',
  isTextarea.value ? 'min-h-20 py-1.5 resize-y' : 'h-8',
])


const langLabel = computed(() => languagesTo.value.code)
const isLoadingFollowMaster = ref(false);

const generateTranslateAI = async () => {
  if (isDisabled.value) return

  loading.value = true
  try {
    const { data } = await axios.post(
      route("grp.models.translate", {
        languageFrom: props.fieldData.language_from || "en",
        languageTo: languagesTo.value.code || "en",
      }),
      { text: props.fieldData.main, catalogue: true },
      { timeout: 10000 } // 10 seconds
    )

    if (data) {
      props.form[props.fieldName] = data
      emits("update:form", { ...props.form })

      notify({
        title: ctrans("Translation Completed"),
        text: ctrans("Translation generated successfully."),
        type: "success",
      })
    }
  } catch (error: any) {
    const isTimeout = error.code === "ECONNABORTED"
    notify({
      title: ctrans("Translation Error"),
      text: isTimeout
        ? ctrans("Translation request timed out. Please try again.")
        : error.response?.data?.message || ctrans("Failed to generate translation."),
      type: "error",
    })
  } finally {
    loading.value = false
  }
}

const capitalizeFirstLetter = (text: string) => {
  if (text.length === 0) {
    return "";
  }
  return text.charAt(0).toUpperCase() + text.slice(1);
}

const changeValue = (async () => {
  props.fieldData.follow_master = !props.fieldData.follow_master;
  isLoadingFollowMaster.value = true;
  await axios.patch(route(props.updateRoute.name, props.updateRoute.parameters), {
      ["follow_master_"+props.fieldName]: props.fieldData.follow_master
  }).finally(() => {
    isLoadingFollowMaster.value = false;
    let textDisplay = props.fieldData.follow_master ? 
      ctrans(':_fieldname will follow master', {_fieldname: capitalizeFirstLetter(props.fieldName)}) 
      : ctrans(':_fieldname stops following master', {_fieldname: capitalizeFirstLetter(props.fieldName)});
    notify({
      title: ctrans('Success'),
      text: textDisplay,
      type: 'success'
    })
  });
})

</script>

<template>
  <div class="space-y-3">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
      <div v-if="fieldData.show_follow_master" class="px-3 py-1 flex col-span-2 items-end justify-items-center align-middle w-full">
        <span class="align-middle h-full w-full text-end mr-3 font-semibold">
          {{ ctrans('Follow Master') }}
        </span>
        <Toggle
          v-tooltip="ctrans('Turning this option on would make it so that this item will follow its master counterpart')"
          :modelValue="fieldData.follow_master"
          @update:modelValue="changeValue()"
          :loading="isLoadingFollowMaster"
        >
        </Toggle>
      </div>
        <div class="p-3 rounded-md border bg-white flex gap-3 items-start">
          <div class="h-6 w-6 flex items-center justify-center
           rounded-md bg-indigo-100 text-[#4B0082] night:text-indigo-800 shrink-0">
          <FontAwesomeIcon
            :icon="faOctopusDeploy"
            v-tooltip="ctrans(':_fieldName of the Master', {_fieldName: capitalizeFirstLetter(props.fieldName)})"
            class="h-3.5 w-3.5" fixed-width
          />
        </div>
        <div class="text-sm text-gray-700 whitespace-pre-wrap leading-6 flex-1 bg-gray-50 px-4 rounded-md border">
          {{ props.fieldData.main }}
        </div>
          <div class="h-6 w-6 flex items-center justify-center
           rounded-md bg-indigo-100 text-[#4B0082] night:text-indigo-800 shrink-0">
          <FontAwesomeIcon
            :icon="faArrowToRight"
            v-tooltip="ctrans(':_fieldName of the Master', {_fieldName: capitalizeFirstLetter(props.fieldName)})"
            class="h-3.5 w-3.5" fixed-width
          />
        </div>
      </div>

      <!-- TRANSLATION INPUT -->
      <div class="rounded-md border p-2 bg-white flex gap-2" :class="isTextarea ? 'items-start' : 'items-center'">
        <p class="w-fit text-[11px] font-medium text-gray-500 uppercase tracking-wide" :class="isTextarea ? 'mt-2' : ''"  v-tooltip="languagesTo?.name">
          {{ langLabel }}
        </p>

        <div class="relative flex-1">
          <textarea
            v-if="isTextarea"
            v-model="props.form[props.fieldName]"
            :class="controlClass"
            :disabled="isDisabled"
            rows="3"
            :placeholder="ctrans('Translation...')"
            class="w-full pr-16 text-sm bg-gray-50 border border-gray-200 rounded-md
                   focus:outline-none focus:bg-white focus:border-primary-500
                   disabled:opacity-60"
          />

          <input
            v-else
            v-model="props.form[props.fieldName]"
            :class="controlClass"
            :disabled="isDisabled"
            type="text"
            :placeholder="ctrans('Translation...')"
            class="w-full pr-16 text-sm bg-gray-50 border border-gray-200 rounded-md
                   focus:outline-none focus:bg-white focus:border-primary-500
                   disabled:opacity-60"
          />

          <button
            v-if="props.fieldData.reviewed"
            type="button"
            class="absolute right-8 h-6 w-6 flex items-center justify-center bg-white text-gray-600"
            :class="isTextarea ? 'top-2' : 'top-1/2 -translate-y-1/2'"
            v-tooltip="ctrans('Already reviewed by user')"
          >
            <FontAwesomeIcon :icon="faMale" class="h-3.5 w-3.5 button-primary" fixed-width />
          </button>

          <button
            type="button"
            :disabled="loading"
            @click="generateTranslateAI"
            class="absolute right-1 h-6 w-6 flex items-center justify-center rounded-md border bg-white text-gray-600 hover:bg-gray-100 disabled:opacity-50"
            :class="isTextarea ? 'top-2' : 'top-1/2 -translate-y-1/2'"
            v-tooltip="ctrans('get translation from AI')"
            v-if="fieldData.main"
          >
            <FontAwesomeIcon v-if="!loading" :icon="faLanguage" class="h-3.5 w-3.5" fixed-width />
            <LoadingIcon v-else />
          </button>
        </div>
      </div>

      <TranslationRating
        v-if="fieldData.review_route && !fieldData.reviewed && fieldData.value"
        :field="fieldName"
        :reviewRoute="fieldData.review_route"
      />

      <CatalogueTextHistory
        v-if="historyRoute"
        :field="fieldName"
        :routeName="historyRoute.name"
        :routeParameters="historyRoute.parameters"
        @restored="onRestored"
      />

    </div>
  </div>

  <p v-if="get(form, ['errors', `${fieldName}`])" class="mt-2 text-sm text-red-600" :id="`${fieldName}-error`">
    {{ form.errors[fieldName] }}
  </p>
</template>

<style scoped>
.button-primary {
  color: var(--theme-color-4) !important;
}
</style>
