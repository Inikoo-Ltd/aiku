<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { Head } from '@inertiajs/vue3'
import PageHeading from '@/Components/Headings/PageHeading.vue'
import Tabs from "@/Components/Navigation/Tabs.vue"

import { useTabChange } from "@/Composables/tab-change"
import { capitalize } from "@/Composables/capitalize"
import { computed, defineAsyncComponent, ref } from 'vue'
import type { Component } from 'vue'

import { PageHeadingTypes } from '@/types/PageHeading'
import { Tabs as TSTabs } from '@/types/Tabs'

const props = defineProps<{
    data: {}

    
}>()


</script>


<template>
    <div class="px-4 py-6">
        {{ ctrans("Group Showcase") }}
    </div>
</template>