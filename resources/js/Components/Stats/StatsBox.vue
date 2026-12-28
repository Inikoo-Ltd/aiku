<script setup lang="ts">
import { routeType } from '@/types/route'
import { Link, router } from '@inertiajs/vue3'
import LoadingIcon from '../Utils/LoadingIcon.vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { inject, ref } from 'vue'
import { ctrans } from '@/Composables/useTrans'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import Icon from '../Icon.vue'
import BackgroundBox from '../BackgroundBox.vue'
import CountUp from 'vue-countup-v3'
import Modal from '../Utils/Modal.vue'
import PureInputNumber from '../Pure/PureInputNumber.vue'
import Button from '../Elements/Buttons/Button.vue'

import { faCubes, faSeedling, faRulerCombined, faWindowFrame, faPencil, faLessThanEqual } from "@fal"
import { faFireAlt } from "@fad"
import { faCheckCircle, faTimesCircle } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import { StatsBoxTS } from '@/types/Components/StatsBox'

library.add(faCheckCircle, faTimesCircle, faCubes, faSeedling, faRulerCombined, faFireAlt, faWindowFrame, faPencil, faLessThanEqual)

const props = defineProps<{
    stat: StatsBoxTS
}>()

const isBoxLoading = ref(false)
const isLoadingMeta = ref<null | number>(null)
const locale = inject('locale', aikuLocaleStructure)

const isLoadingMetaRight = ref(false)

const isEditableOpen = ref(false)
const isEditableSaving = ref(false)
const editableValue = ref<number | string | null>(props.stat.editable?.value ?? null)

const openEditable = () => {
    if (props.stat.editable?.readonly) {
        return
    }

    editableValue.value = props.stat.editable?.value ?? null
    isEditableOpen.value = true
}

const saveEditable = () => {
    if (!props.stat.editable) {
        return
    }

    isEditableSaving.value = true
    router.patch(
        route(props.stat.editable.route.name, props.stat.editable.route.parameters),
        { [props.stat.editable.field]: Number(editableValue.value) },
        {
            preserveScroll: true,
            onSuccess: () => isEditableOpen.value = false,
            onFinish: () => isEditableSaving.value = false,
        }
    )
}
</script>

<template>
    <component :is="stat.route?.name ? Link : 'div'"
        :href="stat.route?.name ? route(stat.route.name, stat.route.parameters) : ''" :style="{
            color: stat.color,
            backgroundColor: stat.backgroundColor,
        }" class="block isolate relative overflow-hidden rounded-lg  border px-4 py-5 shadow-sm sm:p-6 sm:pb-3" :class="[
            stat.is_negative ? 'bg-red-100 hover:bg-red-200 border-red-200 hover:border-red-300 text-red-500' : 'bg-white hover:bg-gray-50 border-gray-200',
            stat.route?.name ? 'cursor-pointer' : ''
        ]" @start="() => isBoxLoading = true" @finish="() => isBoxLoading = false">
        <slot v-if="stat.color" name="background">
            <BackgroundBox v-if="!stat.is_negative" class="-z-10 opacity-80 absolute top-0 right-0" />
            <FontAwesomeIcon v-else icon="fad fa-fire-alt"
                class="text-red-500 -z-10 opacity-40 absolute -bottom-2 -right-5 text-7xl" fixed-width aria-hidden="true" />
        </slot>

        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0 truncate text-sm font-medium" :class="stat.is_negative ? 'text-red-500' : 'text-gray-400'"
                xstyle="{ color: stat.is_negative ? stat.color : null }">
                {{ stat.label }}
            </div>

            <!-- Meta right -->
            <component
                v-if="stat.metaRight"
                :is="stat.metaRight?.route?.name ? Link : 'div'"
                :href="stat.metaRight?.route?.name ? route(stat.metaRight?.route.name, stat.metaRight?.route.parameters) : ''"
                class="text-base rounded group/mr shrink-0 px-2 flex gap-x-0.5 items-center font-normal"
                :class="[stat.metaRight?.route?.name ? 'cursor-pointer' : 'cursor-default', stat.metaRight.customClass]"
                @click.prevent="false"
                :style="{
                    background: `color-mix(in srgb, var(--tone-canvas, white) 90%, ${stat.color})`,
                    border: `1px solid ${stat.color}`,
                    color: `color-mix(in srgb, black 20%, ${stat.color})`
                }"
                v-tooltip="stat.metaRight?.tooltip || stat.metaRight?.icon?.tooltip"
                @start="isLoadingMetaRight = true"
                @finish="isLoadingMetaRight = false"
            >
                <LoadingIcon v-if="isLoadingMetaRight" />
                <FontAwesomeIcon v-else-if="typeof stat.metaRight?.icon === 'string'" :icon='stat.metaRight?.icon' fixed-width aria-hidden='true' />
                <Icon v-else :data="stat.metaRight?.icon" class="opacity-100" />
                <div class="group-hover/sub:text-gray-700">
                    {{ locale.number(stat.metaRight?.count ?? 0) }}
                </div>
            </component>
        </div>

        <dd class="mt-1 text-3xl font-semibold tracking-tight flex gap-x-2 items-center tabular-nums">
            <LoadingIcon v-if="isBoxLoading" class='text-xl' />
            <FontAwesomeIcon v-else-if="typeof stat.icon === 'string'" :icon='stat.icon' class='text-xl' fixed-width
                aria-hidden='true' />
            <Icon v-else-if="stat.icon" :data="stat.icon" class="text-xl" />

            <CountUp :endVal='stat?.value' :duration='1.5' :scrollSpyOnce='true' :options='{
                    formattingFn: (value: number) => stat.currency_code ? locale.currencyFormat(stat.currency_code, value) : locale.number(value)
                }' />
        </dd>

        <div v-if="stat.subtitle" class="mt-1 text-sm font-medium text-gray-600 truncate">{{ stat.subtitle }}</div>


        <!-- Editable -->
        <div
            v-if="stat.editable"
            class="text-base rounded absolute top-6 right-5 px-2 flex gap-x-1.5 items-center font-normal"
            :class="stat.editable.readonly ? 'cursor-default' : 'cursor-pointer hover:brightness-95'"
            :style="{
                background: `color-mix(in srgb, var(--tone-canvas, white) 90%, ${stat.color})`,
                border: `1px solid ${stat.color}`,
                color: `color-mix(in srgb, black 20%, ${stat.color})`
            }"
            v-tooltip="stat.editable.tooltip"
            @click.prevent.stop="openEditable()"
        >
            <FontAwesomeIcon v-if="stat.editable.icon" :icon="stat.editable.icon" class="text-sm" fixed-width aria-hidden="true" />
            <div>{{ stat.editable.icon ? '' : stat.editable.label + ': ' }}{{ locale.number(Number(stat.editable.value)) }}</div>
            <FontAwesomeIcon v-if="!stat.editable.readonly" icon="fal fa-pencil" class="text-xs" fixed-width aria-hidden="true" />
        </div>

        <Modal v-if="stat.editable" :isOpen="isEditableOpen" @onClose="isEditableOpen = false" width="w-full max-w-md">
            <div class="text-lg font-semibold text-gray-700">
                {{ stat.editable.title ?? stat.editable.label }}
            </div>
            <div v-if="stat.editable.tooltip" class="mt-1 text-sm text-gray-500">
                {{ stat.editable.tooltip }}
            </div>
            <PureInputNumber
                v-model="editableValue"
                class="mt-4"
                :minValue="0"
                autofocus
                @onEnter="saveEditable()"
            />
            <div class="mt-4 flex justify-end gap-x-2">
                <Button type="tertiary" :label="ctrans('Cancel')" @click="isEditableOpen = false" />
                <Button type="save" :label="ctrans('Save')" :loading="isEditableSaving" @click="saveEditable()" />
            </div>
        </Modal>

        <!-- Meta -->
        <div v-if="stat.metas?.length"
            class="-ml-2 py-2 text-sm text-gray-500 flex gap-x-3 gap-y-0.5 items-center flex-wrap">
            <component v-for="(meta, idxMeta) in stat.metas" :is="meta.route?.name ? Link : 'div'"
                :href="meta.route?.name ? route(meta.route.name, meta.route.parameters) : ''"
                @start="() => isLoadingMeta = idxMeta" @finish="() => isLoadingMeta = null"
                class="group/sub px-2 flex gap-x-1 items-center font-normal"
                :class="meta.route?.name ? 'hover:underline' : ''"
                v-tooltip="meta.tooltip || meta.icon?.tooltip">

                 <template v-if="!meta?.hide">
                    <LoadingIcon v-if="isLoadingMeta == idxMeta" class="md:opacity-50 group-hover/sub:opacity-100" />
                    <img v-else-if="meta.logo_icon" :src="`/assets/channel_logo/${meta.logo_icon}.svg`"
                        class="flex items-center min-w-6 w-min max-w-10 min-h-4 h-auto max-h-7" />
                    <Icon v-else-if="meta.icon" :data="meta.icon" class=""
                        :class="meta.route?.name ? 'md:opacity-50 group-hover/sub:opacity-100' : 'md:opacity-50'" />

                    <div class="group-hover/sub:text-gray-700">
                        {{ locale.number(meta.count) }}
                    </div>
                </template>
            </component>
        </div>
        <div v-else-if="!stat.subtitle" class="mt-3">

        </div>
    </component>
</template>