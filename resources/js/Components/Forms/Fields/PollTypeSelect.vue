<script setup lang='ts'>
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faInfoCircle } from '@fal'
import { faFacebook, faLinkedin, faGoogle, faTwitter } from '@fortawesome/free-brands-svg-icons'
import { library } from '@fortawesome/fontawesome-svg-core'
import { ctrans } from '@/Composables/useTrans'
import InputText from '@/Components/Pure/InputText.vue'
import Select from '@/Components/Pure/Select.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'

library.add(faInfoCircle, faFacebook, faLinkedin, faGoogle, faTwitter)

defineProps<{
    form?: {
        [key: string]: {
            type: {}[]
            poll_options: []
        }
    }
    fieldName: string
    options: {
        id: number
        label: string
        value: string
        name: string
    }[]
    fieldData: {
        options: string
        type_options: []
    }
}>()


</script>

<template>
    <div class="max-w-2xl rounded-md">
        <div class="space-y-4 xpt-4">
            <div>

                <Select
                    v-model="form[fieldName].type"
                    :options="fieldData.options"
                    option-label="label"
                    option-value="value"
                    class="w-full"
                    :placeholder="ctrans('Select a title')"
                />
            </div>

            <div class="xborder-t xborder-gray-300 xpt-3 ">
                <!-- Section: normal option -->
                <div v-if="form[fieldName].type === 'option'" class="border-t border-gray-300 pt-3 grid gap-y-2">
                    <div v-for="(opt, optIdx) in form[fieldName].poll_options" class="flex gap-x-2 items-center">
                        <InputText
                            fluid
                            v-model="opt.label"
                            :placeholder="ctrans('Input label for this option')"
                        />

                        <div @click="form[fieldName].poll_options.splice(optIdx, 1)" class="group cursor-pointer text-red-400 hover:text-red-600">
                            <FontAwesomeIcon icon="fal fa-trash-alt" class="" fixed-width aria-hidden="true" />
                        </div>
                    </div>

                    <Button
                        :label="ctrans('Add Option')"
                        icon="fas fa-plus"
                        full
                        type="dashed"
                        @click="form[fieldName].poll_options.push({ label: `Option ${form[fieldName].poll_options.length + 1}` })"
                    />
                </div>
            </div>
        </div>
    </div>
</template>