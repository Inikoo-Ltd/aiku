<script setup lang="ts">
import { computed, watch } from 'vue'
import PaddingMarginProperty from '@/Components/Workshop/Properties/PaddingMarginProperty.vue'
import BackgroundProperty from '@/Components/Workshop/Properties/BackgroundProperty.vue'
import BorderProperty from '@/Components/Workshop/Properties/BorderProperty.vue'
import TextProperty from '@/Components/Workshop/Properties/TextProperty.vue'
import DimensionProperty from '@/Components/Workshop/Properties/DimensionProperty.vue'
import ButtonsProperty from '@/Components/CMS/Fields/ButtonProperties.vue'
import { ctrans } from '@/Composables/useTrans'
import PureInput from '@/Components/Pure/PureInput.vue'
import ColorPicker from '@/Components/Utils/ColorPicker.vue'
import Link from '@/Components/CMS/Fields/Link.vue'

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faText } from '@far'
import { library } from '@fortawesome/fontawesome-svg-core'
import { get, set } from 'lodash-es'
library.add(faText)

interface ModelButtonProperties {
    text: string
    link: string
    container: {
        properties: {
            dimension: {
                width: number
                height: number
            }
            background: {
                color: string
            }
            text: {
                color: string
            }
            border: {
                width: number
                style: string
                color: string
                radius: number
            }
            padding: {
                top: number
                right: number
                bottom: number
                left: number
            }
            margin: {
                top: number
                right: number
                bottom: number
                left: number
            }
        }
    }
}

const model = defineModel<ModelButtonProperties>()

</script>

<template>
    <div  class="py-1.5">
        <div  class="w-full my-2 py-1 font-semibold select-none text-sm border-b border-gray-300">{{ ctrans("Link") }}</div>
        <div class="">
            <Link :modelValue="get(model, 'link', '')" @update:modelValue=" (newVal: string) => set(model, 'link', newVal)" />
        </div>
    </div>

    <div v-if="model?.container?.properties.dimension" class=" pb-3">
       <div  class="w-full my-2  py-1 font-semibold select-none text-sm border-b border-gray-300">{{ ctrans('Dimension') }}</div>
        <DimensionProperty v-model="model.container.properties.dimension" />
    </div>

    <div v-if="model?.container?.properties?.background" class=" pb-3">
        <div  class="w-full my-2  py-1 font-semibold select-none text-sm border-b border-gray-300">{{ ctrans('Background') }}</div>
        <BackgroundProperty v-model="model.container.properties.background" />
    </div>

    <div v-if="model?.container?.properties?.text" class=" pb-3">
        <TextProperty v-model="model.container.properties.text" />
        <div class="px-3 flex gap-x-2 flex-nowrap">
            <PureInput
                :placeholder="ctrans('Enter a text')"
                :modelValue="get(model, 'text', '')"
                @update:modelValue="(text: string) => set(model, 'text', text)"
            />

        </div>
    </div>

    <div v-if="model?.container?.properties?.border" class="">
    <div  class="w-full my-2  py-1 font-semibold select-none text-sm border-b border-gray-300">{{ ctrans('Border') }}</div>
        <BorderProperty v-model="model.container.properties.border" />
    </div>

    <div v-if="model?.container?.properties?.padding" class="">
       <div  class="w-full my-2  py-1 font-semibold select-none text-sm border-b border-gray-300">{{ ctrans('Padding') }}</div>
        <PaddingMarginProperty v-model="model.container.properties.padding" />
    </div>

    <div v-if="model?.container?.properties?.margin" class="">
   <div  class="w-full my-2  py-1 font-semibold select-none text-sm border-b border-gray-300">{{ ctrans('Margin') }}</div>
        <PaddingMarginProperty v-model="model.container.properties.margin" />
    </div>

</template>

<style scoped></style>
