<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, ref, useId, watch } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faStar } from "@fal"
import { faStar as fasStar } from "@fas"
import { ctrans } from "@/Composables/useTrans"

const props = defineProps<{
    modelValue?: number | null
    readonly?: boolean
    disabled?: boolean
}>()
const emit = defineEmits(["update:modelValue"])

const stars = [1, 2, 3, 4, 5]
const groupName = useId()
const rating = ref(props.modelValue)
watch(() => props.modelValue, (value) => (rating.value = value))

const isFixed = computed(() => props.readonly || props.disabled)
const isFilled = (star: number): boolean => star <= (rating.value ?? 0)
const starsLabel = (star: number): string => (star === 1 ? ctrans("1 star") : ctrans(":count stars", { count: String(star) }))

const rate = (star: number | null) => {
    rating.value = star
    emit("update:modelValue", star)
}

const clearIfChosen = (star: number) => {
    if (rating.value === star) {
        rate(null)
    }
}
</script>

<template>
    <div
        class="app-rating"
        :class="{ 'app-rating-disabled': disabled }"
        :role="isFixed ? 'img' : 'radiogroup'"
        :aria-label="isFixed ? starsLabel(rating ?? 0) : undefined"
    >
        <template v-if="isFixed">
            <FontAwesomeIcon v-for="star in stars" :key="star" :icon="isFilled(star) ? fasStar : faStar" class="app-rating-icon" :class="{ 'app-rating-icon-filled': isFilled(star) }" aria-hidden="true" />
        </template>
        <template v-else>
            <label v-for="star in stars" :key="star" class="app-rating-star">
                <input
                    type="radio"
                    class="sr-only"
                    :name="groupName"
                    :value="star"
                    :checked="rating === star"
                    :aria-label="starsLabel(star)"
                    @click="clearIfChosen(star)"
                    @change="rate(star)"
                />
                <FontAwesomeIcon :icon="isFilled(star) ? fasStar : faStar" class="app-rating-icon" :class="{ 'app-rating-icon-filled': isFilled(star) }" aria-hidden="true" />
            </label>
        </template>
    </div>
</template>

<style>
.app-rating {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.app-rating-disabled {
    pointer-events: none;
    opacity: 0.6;
}

.app-rating-star {
    position: relative;
    display: inline-flex;
    cursor: pointer;
    border-radius: 50%;
}

.app-rating-star:focus-within:has(:focus-visible) {
    outline: 1px solid var(--app-accent, theme('colors.gray.500'));
    outline-offset: 2px;
}

.app-rating .app-rating-icon {
    width: var(--app-rating-size, 1rem);
    height: var(--app-rating-size, 1rem);
    color: theme('textColor.slate.500');
    transition: color 0.2s;
}

.app-rating .app-rating-icon-filled,
.app-rating-star:hover .app-rating-icon {
    color: theme('colors.amber.500');
}
</style>
