<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { library } from '@fortawesome/fontawesome-svg-core'
import { computed, ref, provide, inject, onMounted, onUnmounted } from 'vue'
import { useTabChange } from '@/Composables/tab-change'

import {
  faArrowAltToTop, faArrowAltToBottom, faTh, faBrowser, faCube,
  faPalette, faCheeseburger, faDraftingCompass, faWindow,
  faPageBreak
} from '@fal'

import PageHeading from '@/Components/Headings/PageHeading.vue'
import Tabs from '@/Components/Navigation/Tabs.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'

import WorkshopTab from '@/Components/CMS/Website/Workshop/WorkshopTab.vue'

import { ctrans } from '@/Composables/useTrans'
import { notify } from '@kyvg/vue3-notification'
import { routeType } from '@/types/route'

library.add(faArrowAltToTop, faArrowAltToBottom, faTh, faBrowser, faCube, faPalette, faCheeseburger, faDraftingCompass, faWindow, faPageBreak)

const TAB_COMPONENT_MAP = {
  website_layout: WorkshopTab,
  department_description: WorkshopTab,
  sub_department: WorkshopTab,
  families: WorkshopTab,
  families_overview: WorkshopTab,
  families_description: WorkshopTab,
  products: WorkshopTab,
  product: WorkshopTab,
  history: WorkshopTab,
}

const props = defineProps<{
  title: string
  pageHead: Record<string, any>
  tabs: { current: string; navigation: Record<string, any> }
  currency: Record<string, any>
  category?: Record<string, any>
  product?: Record<string, any>
  website_layout?: Record<string, any>
  families?: Record<string, any>
  families_overview?: Record<string, any>
  products?: Record<string, any>
  settings: Record<string, any>
  department: Record<string, any>
  department_description?: Record<string, any>
  sub_department?: Record<string, any>
  families_description?: Record<string, any>
  collection: Record<string, any>
  publishRoute: Record<string, routeType>
  website_slug: string
  layout_theme: Array<any>
  history?: {}
}>()

const currentTab = ref(props.tabs.current)
const loadingPublish = ref(false)
const modalPublish = ref(false)
const progress = ref(0)
let socketChannel: any = null

const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const component = computed(() => TAB_COMPONENT_MAP[currentTab.value])

provide('reload', () => router.reload())

const setPayloadData = () => {
  const data = props[currentTab.value]?.layout

  if (currentTab.value === "department_description") {
    const payloadData: Record<string, any> = {}

    for (const key in data) {
      const item = data[key]

      payloadData[item.code] = {
        icon: item.data.icon,
        fieldValue: item.data.fieldValue
      }

      return payloadData
    }

  }
  
  return data
}

const onPublish = () => {
  const action = props.publishRoute[currentTab.value]
  const payload = setPayloadData()

  if (!action || !payload) return

  router[action.method](
    route(action.name, action.parameters),
    { layout: payload },
    {
      preserveScroll: true,
      onStart: () => {
        modalPublish.value = true
        loadingPublish.value = true
        progress.value = 0
      },
      onFinish: () => {
        loadingPublish.value = false
      },
      onSuccess: () => {
        notify({ type: 'success',  title: ctrans('Success'), text: ctrans('Website section published successfully') })
        initSocketListener()
      },
      onError: () => {
        notify({ type: 'error', title: ctrans('Error'), text: ctrans('Failed to publish website section') })
      }
    }
  )
}

const initSocketListener = () => {
  if (!window.Echo || !props.website_slug) return

  const socketEvent = `updateWebblocks.${props.website_slug}`
  socketChannel = window.Echo.private(socketEvent).listen('.progress', (eventData: any) => {
    if (typeof eventData.percent === 'number') {
      progress.value = eventData.percent
      loadingPublish.value = eventData.percent < 100
      if (eventData.percent >= 100) stopSocketListener()
    }
  })
}

const stopSocketListener = () => {
  progress.value = 0
  socketChannel = null
}

onMounted(() => initSocketListener())
onUnmounted(() => stopSocketListener())

</script>

<template>
  <Head :title="title" />
  <PageHeading :data="pageHead" ignoreIsolate>
    <template #button-publish="{ action }">
      <Button v-if="currentTab !== 'history'" :style="action.style" :label="action.label" :icon="action.icon" :iconRight="action.iconRight" :tooltip="action.tooltip" :disabled="action.disabled" @click="onPublish">
        <template #loading v-if="loadingPublish">
          <LoadingIcon /> {{ progress }}%
        </template>
      </Button>
      <div v-else></div>
    </template>
  </PageHeading>
  <Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />
  <KeepAlive>
    <component
      :is="component"
      :key="currentTab"
      :tab="currentTab"
      :data="props[currentTab]"
      :currency="props.currency" 
      :layout_theme
      @update:layout="(data) => {props[currentTab].layout = data} " 
    />
  </KeepAlive>
</template>
