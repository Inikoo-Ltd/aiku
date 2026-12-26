<!--
  Author: Raul Perusquia <raul@inikoo.com>
  Created: Wed, 07 Jun 2023
-->

<script setup lang="ts">
import { ref, onMounted, provide, watch, inject, IframeHTMLAttributes } from "vue";
import axios from "axios";
// Utils
import { notify } from "@kyvg/vue3-notification";
import { ctrans } from "@/Composables/useTrans";
import { layoutStructure } from "@/Composables/useLayoutStructure";
import { setIframeView } from "@/Composables/Workshop";
import { useHighlightLinks } from "@/Composables/useHighlightLinks";
import { useWorkshopShortcuts, formatShortcutKey, WorkshopShortcut } from "@/Composables/useWorkshopShortcuts";

// Components
import ScreenView from "@/Components/ScreenView.vue";
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue";
import SideEditor from "@/Components/Workshop/SideEditor/SideEditor.vue";
import Blueprint from "@/Components/CMS/Webpage/Blog/Blueprint";

// FontAwesome
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import { library } from "@fortawesome/fontawesome-svg-core";
import {
  faBrowser, faDraftingCompass, faRectangleWide,
  faStars, faTimes, faBars, faExpandWide, faCompressWide,
  faHome, faSignIn, faHammer, faCheckCircle, faBroadcastTower, faSkull,
  faEye, faLink,
} from "@fal";

library.add(
  faBrowser, faDraftingCompass, faRectangleWide, faTimes, faStars,
  faBars, faHome, faSignIn, faHammer, faCheckCircle, faBroadcastTower,
  faSkull, faEye
);

// Types
import { Root as WebBlockTypes } from "@/types/webBlockTypes";
import { Root as WebpageType } from "@/types/webpageTypes";
import { PageHeadingTypes } from "@/types/PageHeading";

// Props
const props = defineProps<{
  title: string,
  pageHead: PageHeadingTypes,
  webpage: WebpageType,
  webBlockTypes: WebBlockTypes,
  url: string
}>();

const emits = defineEmits<{
  (e: "update:isSaving", value: boolean): void
}>();

// Provide / Inject
const layout = inject('layout', layoutStructure);
provide('isInWorkshop', true);

// State
const data = ref(props.webpage);
const iframeClass = ref("w-full h-full");
const isIframeLoading = ref(true);
const _iframe = ref<IframeHTMLAttributes | null>(null);
const currentView = ref('desktop');
const fullScreen = ref(false);
const isSavingBlock = ref(false);
const openedBlockSideEditor = ref<number | null>(null);
const openedChildSideEditor = ref<number | null>(null);
const isAddBlockLoading = ref<string | null>(null);
const isLoadingBlock = ref<string | null>(null);
const isLoadingDeleteBlock = ref<number | null>(null);
const cancelTokens = ref<Record<string, Function>>({});
const debounceTimers = ref<Record<number, ReturnType<typeof setTimeout>>>({});
const pendingBlocks: Record<number, any> = {};
const savingRequests: Record<number, Promise<boolean>> = {};
const filterBlock = ref('all');

// Provide global state
provide('currentView', currentView);
provide('openedBlockSideEditor', openedBlockSideEditor);
provide('openedChildSideEditor', openedChildSideEditor);
provide('isAddBlockLoading', isAddBlockLoading);
provide('isLoadingBlock', isLoadingBlock);
provide('isLoadingDeleteBlock', isLoadingDeleteBlock);
provide('filterBlock', filterBlock);

// Utils
const sendToIframe = (data: any) => {
  _iframe.value?.contentWindow.postMessage(data, '*');
};

const saveBlock = async (block): Promise<boolean> => {
  clearTimeout(debounceTimers.value[block.id]);
  delete debounceTimers.value[block.id];
  delete pendingBlocks[block.id];
  if (cancelTokens.value[block.id]) cancelTokens.value[block.id]();

  const url = route(props.webpage.update_model_has_web_blocks_route.name, { modelHasWebBlocks: block.id });
  const source = axios.CancelToken.source();
  cancelTokens.value[block.id] = source.cancel;
  isLoadingBlock.value = block.id;
  isSavingBlock.value = true;

  const request = axios.patch(
    url,
    {
      layout: block.web_block.layout,
      show_logged_in: block.visibility.in,
      show_logged_out: block.visibility.out,
      show: block.show,
    },
    {
      cancelToken: source.token,
      headers: { "X-Requested-With": "XMLHttpRequest" },
    }
  ).then(() => {
    sendToIframe({ key: "reload", value: {} });
    return true;
  }).catch((error) => {
    if (axios.isCancel(error)) return savingRequests[block.id] ?? true;
    notify({
      title: ctrans("Failed to save"),
      text: error?.response?.data?.message || error.message,
      type: "error",
    });
    return false;
  }).finally(() => {
    if (cancelTokens.value[block.id] !== source.cancel) return;
    isLoadingBlock.value = null;
    isSavingBlock.value = false;
    delete cancelTokens.value[block.id];
    delete savingRequests[block.id];
  });

  savingRequests[block.id] = request;
  return request;
};

const debounceSaveWorkshop = (block) => {
  clearTimeout(debounceTimers.value[block.id]);
  pendingBlocks[block.id] = block;
  debounceTimers.value[block.id] = setTimeout(() => saveBlock(block), 1500);
};

const saveNow = async (): Promise<boolean> => {
  Object.values(pendingBlocks).forEach(block => saveBlock(block));
  const results = await Promise.all(Object.values(savingRequests));
  return results.every(Boolean);
};

const onSaveWithShortcut = async () => {
  if (await saveNow()) {
    notify({
      title: ctrans("Saved"),
      text: ctrans("Your changes are saved. Publish when you are ready to put them live."),
      type: "success",
    });
  }
};

defineExpose({ saveNow });

watch(isSavingBlock, (isSaving) => emits("update:isSaving", isSaving));

const onSaveWorkshop = (block, sendValue = true) => {
  if (sendValue) {
    sendToIframe({
      key: 'setWebpage',
      value: JSON.parse(JSON.stringify(data.value))
    });
  }
  debounceSaveWorkshop(block);
};

const syncBlockFromIframe = (block) => {
  const index = data.value.layout.web_blocks.findIndex(webBlock => webBlock.id === block.id);
  if (index === -1) return block;
  data.value.layout.web_blocks[index] = block;
  return data.value.layout.web_blocks[index];
};

const onSaveWorkshopFromId = (blockId, from?) => {
  if (!blockId) return;
  const block = data.value.layout.web_blocks.find(b => b.id === blockId);
  sendToIframe({
    key: 'setWebpage',
    value: JSON.parse(JSON.stringify(data.value))
  });
  if (block) debounceSaveWorkshop(block);
};

provide('onSaveWorkshop', onSaveWorkshop);
provide('onSaveWorkshopFromId', onSaveWorkshopFromId);


const iframeSrc = route("grp.websites.webpage.preview", [
  route().params["website"],
  route().params["webpage"],
  {
    organisation: route().params["organisation"],
    shop: route().params["shop"],
    fulfilment: route().params["fulfilment"]
  }
]);

const previewSrc = route("grp.websites.preview", [
  route().params["website"],
  route().params["webpage"],
  {
    organisation: route().params["organisation"],
    shop: route().params["shop"],
    fulfilment: route().params["fulfilment"]
  }
]);

const openFullScreenPreview = () => {
  const url = new URL(previewSrc, window.location.origin);
  url.searchParams.set('isInWorkshop', 'true');
  url.searchParams.set('mode', 'iris');
  window.open(url.toString(), '_blank');
};

const { isHighlightingLinks, toggleHighlightLinks, applyToIframe: applyHighlightLinksToIframe, highlightLinksShortcut } = useHighlightLinks(_iframe);
const saveShortcut: WorkshopShortcut = {
  id: "save", group: "Editor", label: "Save", combos: [["Mod", "S"]],
  allowWhileTyping: true,
  run: onSaveWithShortcut,
};

const { listenTo: listenForShortcuts } = useWorkshopShortcuts([saveShortcut, highlightLinksShortcut], () => false);

const onIframeLoad = () => {
  isIframeLoading.value = false;
  applyHighlightLinksToIframe();
  listenForShortcuts(_iframe.value?.contentWindow);
};

// Events
onMounted(() => {
  listenForShortcuts(window);
  window.addEventListener("message", (event) => {
    if (event.origin !== window.location.origin) return;
    const { key, value } = event.data;
    if (key === 'autosave') onSaveWorkshop(syncBlockFromIframe(value), false);
  });
});

watch(currentView, (newVal) => {
  iframeClass.value = setIframeView(newVal);
});

</script>

<template>
  <div class="flex h-[calc(100vh-5rem)] bg-gray-100">
    <!-- Sidebar -->
    <aside v-if="!fullScreen" class="hidden lg:flex lg:flex-col w-[380px] bg-white border-r p-4 shadow-sm space-y-4">
      <h2 class="text-lg font-bold text-gray-700 border-b pb-2">{{ ctrans('Blog Settings') }}</h2>
      <div v-if="data?.layout?.web_blocks.length" class="h-[calc(100vh-4rem)] bg-gray-100 overflow-auto">
        <SideEditor v-model="data.layout.web_blocks[0].web_block.layout.data.fieldValue" :panelOpen="openedChildSideEditor"
          :blueprint="Blueprint.blueprint"
          :uploadImageRoute="{ ...webpage.images_upload_route, parameters: { modelHasWebBlocks: webpage.layout.web_blocks[0].id } }"
          @update:modelValue="() => onSaveWorkshop(data.layout.web_blocks[0])" />

      </div>

    </aside>

    <!-- Main Content -->
    <main class="flex-1 flex flex-col">
      <div class="flex items-center justify-between bg-white border-b px-4 py-2 shadow-sm">
        <div class="flex items-center gap-3 text-gray-600">
          <ScreenView v-model="currentView" @screenView="(e) => (currentView = e)" />
          <FontAwesomeIcon :icon="faEye" fixed-width class="cursor-pointer hover:text-[var(--app-accent)]"
            v-tooltip="ctrans('Open preview in new tab')" @click="openFullScreenPreview" />
          <FontAwesomeIcon :icon="!fullScreen ? faExpandWide : faCompressWide" fixed-width
            class="cursor-pointer hover:text-[var(--app-accent)]" v-tooltip="ctrans('Full screen')" @click="fullScreen = !fullScreen" />
          <FontAwesomeIcon :icon="faLink" fixed-width
            :class="['cursor-pointer', isHighlightingLinks ? 'text-[var(--app-accent)]' : 'hover:text-[var(--app-accent)]']"
            v-tooltip="`${isHighlightingLinks ? ctrans('Hide link highlights') : ctrans('Highlight links')} (${formatShortcutKey('L')})`"
            @click="toggleHighlightLinks" />
        </div>
      </div>

      <div class="relative border-2 h-full w-full bg-white overflow-auto">
        <div v-if="isIframeLoading" class="absolute inset-0 flex items-center justify-center bg-white">
          <LoadingIcon class="w-24 h-24 text-6xl" />
        </div>
        <iframe ref="_iframe" :src="iframeSrc" :title="props.title"
          :class="[iframeClass, isIframeLoading ? 'hidden' : '']" @load="onIframeLoad" allowfullscreen />
      </div>
    </main>
  </div>
</template>

<style lang="scss" scoped>
:deep(.component-iseditable) {
  @apply border border-transparent border-dashed cursor-pointer;
}

:deep(.loading-overlay) {
  position: absolute;
  inset: 0;
  @apply flex items-center justify-center bg-white bg-opacity-80 z-[999];
}

:deep(.spinner) {
  border: 4px solid rgba(255, 255, 255, 0.3);
  border-top: 4px solid #3498db;
  border-radius: 50%;
  width: 40px;
  height: 40px;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  0% {
    transform: rotate(0deg);
  }

  100% {
    transform: rotate(360deg);
  }
}
</style>
