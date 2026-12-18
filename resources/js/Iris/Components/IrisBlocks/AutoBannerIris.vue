<script setup lang="ts">
import { computed } from "vue"
import Image from "@/Common/Components/Image.vue"
import LinkIris from "@/Iris/Components/LinkIris.vue"
import { ctrans } from "@/Composables/useTrans"
import { faImage } from "@far"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

library.add(faImage)

type Line = {
    code: string
    name: string
    title?: string
    url: string
    web_images?: { main?: { gallery?: any } }
    reason?: string
    reason_label?: string | null
}

const props = defineProps<{
    fieldValue: {
        title?: string | null
        lines?: Line[]
    }
    screenType: "mobile" | "tablet" | "desktop"
    indexBlock?: number | string
}>()

const lines = computed(() => (props.fieldValue?.lines ?? []).slice(0, 5))
const hero = computed(() => lines.value[0] ?? null)
const others = computed(() => lines.value.slice(1))

const reasonClass: Record<string, string> = {
    trending: "bg-rose-600 text-white",
    seasonal: "bg-amber-500 text-white",
    top_seller: "bg-gray-900 text-white",
    new_arrival: "bg-emerald-600 text-white",
    webmaster: "bg-gray-900 text-white",
}
</script>

<template>
    <section v-if="hero" class="mx-auto w-full max-w-7xl px-3 py-3 md:px-6 md:py-5">
        <h2 v-if="fieldValue?.title" class="mb-3 text-lg font-semibold text-gray-900 md:text-2xl">{{ fieldValue.title }}</h2>

        <div class="grid gap-2 md:h-[26rem] md:grid-cols-4 md:grid-rows-2 md:gap-3 lg:h-[30rem]">
            <LinkIris :href="hero.url" class="group relative block overflow-hidden rounded-lg bg-gray-100 md:col-span-2 md:row-span-2">
                <div class="aspect-[4/3] w-full md:aspect-auto md:h-full">
                    <Image v-if="hero.web_images?.main?.gallery" :src="hero.web_images.main.gallery" :alt="hero.name" imageCover preload sizes="(max-width: 768px) 100vw, 50vw" class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.02]" />
                    <div v-else class="flex h-full w-full items-center justify-center"><FontAwesomeIcon :icon="faImage" class="text-4xl text-gray-300" /></div>
                </div>
                <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-4 pb-4 pt-12">
                    <span v-if="hero.reason_label" class="mb-2 inline-block rounded px-2 py-0.5 text-xs font-medium" :class="reasonClass[hero.reason ?? 'top_seller']">{{ hero.reason_label }}</span>
                    <div class="text-lg font-semibold leading-tight text-white md:text-2xl">{{ hero.name }}</div>
                    <div class="mt-1 text-sm text-white/90 underline-offset-2 group-hover:underline">{{ ctrans("Shop now") }}</div>
                </div>
            </LinkIris>

            <div class="grid grid-cols-2 gap-2 md:contents">
                <LinkIris v-for="line in others" :key="line.code" :href="line.url" class="group relative block overflow-hidden rounded-lg bg-gray-100">
                    <div class="aspect-square w-full md:aspect-auto md:h-full">
                        <Image v-if="line.web_images?.main?.gallery" :src="line.web_images.main.gallery" :alt="line.name" imageCover sizes="(max-width: 768px) 50vw, 25vw" class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.03]" />
                        <div v-else class="flex h-full w-full items-center justify-center"><FontAwesomeIcon :icon="faImage" class="text-2xl text-gray-300" /></div>
                    </div>
                    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-2.5 pb-2.5 pt-8">
                        <span v-if="line.reason_label" class="mb-1 inline-block rounded px-1.5 py-0.5 text-[10px] font-medium" :class="reasonClass[line.reason ?? 'top_seller']">{{ line.reason_label }}</span>
                        <div class="line-clamp-2 text-sm font-medium leading-tight text-white">{{ line.name }}</div>
                    </div>
                </LinkIris>
            </div>
        </div>
    </section>
</template>
