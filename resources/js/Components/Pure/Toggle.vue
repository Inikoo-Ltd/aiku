<script setup lang="ts">
import { computed } from 'vue'
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes } from "@fal"
import { faCheck } from "@far"
import { library } from "@fortawesome/fontawesome-svg-core"
import LoadingIcon from '../Utils/LoadingIcon.vue'
library.add(faTimes, faCheck)

const props = withDefaults(defineProps<{
    modelValue?: unknown
    trueValue?: unknown
    falseValue?: unknown
    inputId?: string | null
    classes?: string
    loading?: boolean
    disabled?: boolean
    hideIcon?: boolean
    size?: 'sm' | 'md' | 'lg'
}>(), {
    trueValue: true,
    falseValue: false,
    size: 'lg'
})

const emit = defineEmits(['update:modelValue'])

const sizeClasses = {
    sm: {
        track: 'h-4 w-8',
        knob: 'translate-x-4',
        icon: 'text-[8px]'
    },
    md: {
        track: 'h-5 w-10',
        knob: 'translate-x-5',
        icon: 'text-xs'
    },
    lg: {
        track: 'h-6 w-12',
        knob: 'translate-x-6',
        icon: 'text-sm'
    }
}

const currentSize = computed(() => sizeClasses[props.size] ?? sizeClasses.lg)
const isOn = computed(() => props.trueValue === true ? Boolean(props.modelValue) : props.modelValue === props.trueValue)

const trackColour = computed(() => {
    if (props.loading) {
        return 'bg-slate-500 cursor-not-allowed'
    }

    return isOn.value ? 'bg-green-500' : 'bg-slate-300'
})

const onClick = () => {
    if (!props.loading) {
        emit('update:modelValue', isOn.value ? props.falseValue : props.trueValue)
    }
}
</script>


<template>
    <button
        :id="inputId ?? undefined"
        type="button"
        role="switch"
        :aria-checked="isOn"
        :aria-busy="loading || undefined"
        :disabled
        :class="[trackColour, currentSize.track, classes]"
        class="pr-1 relative inline-flex shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
        @click="onClick"
    >
        <span aria-hidden="true" :class="isOn ? [currentSize.knob, 'bg-white'] : ['translate-x-0', 'bg-gray-50 night:bg-gray-400']"
            class="flex items-center justify-center pointer-events-none h-full w-1/2 transform rounded-full shadow-lg ring-0 transition">
            <LoadingIcon v-if="loading" :class="currentSize.icon" />
            <template v-else-if="!hideIcon">
                <FontAwesomeIcon v-if="isOn" icon='far fa-check' :class="['text-green-600', currentSize.icon]" fixed-width aria-hidden='true' />
                <FontAwesomeIcon v-else icon='fal fa-times' :class="['text-red-500', currentSize.icon]" fixed-width aria-hidden='true' />
            </template>
        </span>
    </button>
</template>
