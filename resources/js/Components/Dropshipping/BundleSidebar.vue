<script setup lang="ts">
import { useBundle, bundleSalesChannelId } from '@/Composables/useBundle';
import { onBeforeUnmount, ref, watch, computed } from 'vue'
import { notify } from '@kyvg/vue3-notification'
import { ctrans } from '@/Composables/useTrans'
import axios from 'axios'
import { routeType } from '@/types/route'
import { debounce } from 'lodash-es'
import Button from '../Elements/Buttons/Button.vue';
import Skeleton from "@/Components/Pure/Skeleton.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Select from "@/Components/Pure/Select.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import InformationIcon from '../Utils/InformationIcon.vue';
import { faLayerGroup, faSparkles, faTrashAlt, faImages, faSpinner, faPlus, faMinus, faUpload } from '@fas'
import { library } from '@fortawesome/fontawesome-svg-core'
library.add(faLayerGroup, faSparkles, faTrashAlt, faImages, faSpinner, faPlus, faMinus, faUpload)
import { router } from '@inertiajs/vue3';
import { useGenerateAIImages } from '@/Composables/useGenerateAIImages';
import { useIrisLayoutStore } from "@/Stores/irisLayout"
import Image from '../../Common/Components/Image.vue';
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
import { useLocaleStore } from "@/Stores/locale"
import { useConfirm } from "@/Composables/useConfirm"
import ConfirmDialog from "@/Components/Utils/ConfirmDialog.vue"
import { formatIndicative } from "@/Composables/useDisplayCurrency"

const props = defineProps<{
    symbol: string
    code: string
}>()

const layout = useIrisLayoutStore()
const mediaGallery = ref<string[]>([])
const selectedMedia = ref<any[]>([])
const selectedMediaIds = ref<number[]>([])
const selectedMediaAIIds = ref<any[]>([])
const selectedMediaForAI = ref<any[]>([])
const aiPrompt = ref<string>('')

const isStoringBundle = ref<boolean>(false)
const showMediaModal = ref<boolean>(false)
const isLoadingMedia = ref<boolean>(false)
const showGenerateModalAI = ref<boolean>(false)
const customerChannelsId = bundleSalesChannelId

const customerChannelOptions = computed(() => {
    const data = layout?.user?.customerSalesChannels

    return data && typeof data === 'object' ? Object.values(data) : []
})

const resolveParams = (config: any) => {
    if (!config) return {}

    if (typeof config.getParameters === 'function') {
        return config.getParameters()
    }

    return config.parameters || {}
}

const { isGeneratingAI, aiGenerateImagesError, generateAIImages, showGenerateProgressModal, stopEchoListener } = useGenerateAIImages({
    customerId: () => layout.iris_variables?.customer_id ?? null,
    onImageGenerated: (media) => {
        selectedMedia.value.push({
            id: media.id,
            image_id: media.id,
            url: media.source?.original || media.thumbnail?.original,
            image: media.thumbnail || media.source,
            is_ai: true,
            is_main: false
        })
        showGenerateModalAI.value = false
        aiPrompt.value = ''
        selectedMediaForAI.value = []
    }
})

const handleGenerateAIImages = () => {
    const routeConfig = bundleRoutes.ai.generate_images
    generateAIImages({
        routeName: routeConfig.name,
        routeParams: { ...resolveParams(routeConfig), product: bundle.product_id.value },
        images: selectedMediaForAI.value.map(m => m.image_id),
        prompt: aiPrompt.value
    })
}

onBeforeUnmount(() => {
    stopEchoListener()
})

const productIds = computed(() => {
    return bundle.products.value.map(p => p.id)
})

const openExistingMedia = async () => {
    showMediaModal.value = true
    fetchMediaGallery()
}

const removeMedia = (media: any) => {
    selectedMedia.value =
        selectedMedia.value.filter(m => m.image_id !== media.image_id)
}

const fetchMediaGallery = async () => {
    try {
        isLoadingMedia.value = true

        const routeConfig = bundleRoutes.images.get
        const url = route(
            routeConfig.name,
            {
                ...resolveParams(routeConfig),
                product_ids: productIds.value
            }
        )
        const response = await axios.get(url)
        mediaGallery.value = response.data.data || []
        
    } catch (e) {
        console.error(e)

        notify({
            title: ctrans('Error'),
            text: ctrans('Failed to load media'),
            type: 'error'
        })
    } finally {
        isLoadingMedia.value = false
    }
}

const flatMediaGallery = computed(() => {

    const result: any[] = []

    mediaGallery.value.forEach(product => {

        if (!product.image) return

        Object.entries(product.image).forEach(([imageId, imageData]: any) => {

            result.push({
                product_id: product.id,
                image_id: Number(imageId),
                key: `${product.id}-${imageId}`,
                url: imageData.original,
                image: imageData
            })

        })

    })
    
    return result
})

// image action
const fileInput = ref<HTMLInputElement | null>(null)

const openFilePicker = () => {
    fileInput.value?.click()
}

const uploadError = ref<string | null>(null)
const uploadFilesLocal = async (files: FileList) => {
    uploadError.value = null
    if (!bundle.product_id.value) {
        uploadError.value = ctrans('Reload Pages')
        return
    }

    try {
        const formData = new FormData()

        Array.from(files).forEach(file => {
            formData.append('images[]', file)
        })

        const routeConfig = bundleRoutes.images.store
        
        const routeParams = {
            ...resolveParams(routeConfig),
            product: bundle.product_id.value
        }

        const res = await axios.post(
            route(
                routeConfig.name, routeParams
            ),
            formData,
            {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            }
        )
        res.data.images.forEach((media: any) => {
            selectedMedia.value.push({
                key: `upload-${media.id}`,
                id: media.id,
                image_id: media.id,
                url: media.source.original,
                image: media.source,
                is_ai: false,
                is_main: false
            })
        })
    } catch (e: any) {
        uploadError.value = e?.response?.data?.message || ctrans('Failed to upload image')
    }
}

const onDrop = (e: DragEvent) => {
    if (!e.dataTransfer?.files?.length) return
    uploadFilesLocal(e.dataTransfer.files)
}

const onFileChange = (e: Event) => {
    const target = e.target as HTMLInputElement
    if (!target.files) return
    uploadFilesLocal(target.files)
}

const setMainImage = (imageId: number) => {
    selectedMedia.value = selectedMedia.value.map(img => ({
        ...img,
        is_main: img.image_id === imageId
    }))
}

const toggleSelect = (img: any) => {

    const index = selectedMediaIds.value.indexOf(img.key)

    if (index !== -1) {

        selectedMediaIds.value.splice(index, 1)

        selectedMedia.value =
            selectedMedia.value.filter(m => m.key !== img.key)

    } else {

        selectedMediaIds.value.push(img.key)

        selectedMedia.value.push({
            key: img.key,
            image_id: img.image_id,
            product_id: img.product_id,
            url: img.url,
            image: img.image,
            is_main: false
        })

    }
}


const toggleSelectAI = (media: any) => {

    const index = selectedMediaAIIds.value.indexOf(media.key)

    if (index !== -1) {

        selectedMediaAIIds.value.splice(index, 1)

        selectedMediaForAI.value =
            selectedMediaForAI.value.filter(
                m => m.key !== media.key
            )

    } else {

        selectedMediaAIIds.value.push(media.key)

        selectedMediaForAI.value.push(media)

    }
}

const handleStoreBundle = async () => {
    try {
        await bundle.storeBundle()

        bundle.step.value = 2

        notify({
            title: ctrans('Success'),
            type: 'success'
        })
    } catch (e) {
        notify({
            title: ctrans('Error'),
            text: ctrans('Failed to create bundle'),
            type: 'error'
        })
    }
}

const submitError = ref<string | null>(null)
const submitBundle = async () => {

    const payload = {
        description: bundle.description.value,
        images: selectedMedia.value.map(img => ({
            id: img.image_id,
            is_main: img.is_main
        }))
    }

    const routeConfig = bundleRoutes.update

    const routeParams = {
        ...resolveParams(routeConfig),
        bundle: bundle.bundle_id.value
    }

    router.patch(
        route(
            routeConfig.name,
            routeParams
        ),
        payload,
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isStoringBundle.value = true
                submitError.value = null
            },
            onSuccess: () => {
                notify({
                    title: ctrans('Success'),
                    text: ctrans('Success submit bundle'),
                    type: 'success'
                })

                const selectedChannel = customerChannelOptions.value.find(
                    c => c.customer_sales_channel_id === customerChannelsId.value
                )
                if (selectedChannel) {
                    localStorage.setItem('layout_dropshipping', JSON.stringify({
                        currentPlatform: selectedChannel.customer_sales_channel_slug
                    }))
                }

                bundle.step.value = 1
                selectedMedia.value = []
                uploadError.value = null
                selectedMediaIds.value = []
                selectedMediaForAI.value = []
                customerChannelsId.value = null
                bundle.close()
                bundle.resetBundle()
                localStorage.removeItem('iris_bundle_products')
            },
            onError: errors => {
                submitError.value =
                    errors.description ||
                    errors.images ||
                    Object.values(errors)[0] ||
                    ctrans("Failed to submit the data, please try again")

                notify({
                    title: ctrans("Something went wrong"),
                    text: submitError.value,
                    type: "error"
                })
            },
            onFinish: () => {
                isStoringBundle.value = false
            },
        }
    )
}

const confirm = useConfirm()

const handleClose = () => {
    confirm.require({
        message: 'close this modal will discard this bundle. You’ll need to start again.',
        header: ctrans('Discard bundle?'),
        acceptLabel: ctrans('Discard'),
        rejectLabel: ctrans('Stay'),        
        accept: () => {
            handleDelete()
        },
    })
    
}

const resetBundleState = () => {
    bundle.resetBundle()
    bundle.products.value = []
    selectedMedia.value = []
    uploadError.value = null
    selectedMediaIds.value = []
    selectedMediaForAI.value = []
    customerChannelsId.value = null
    bundle.step.value = 1
    bundle.close()
}

const handleDelete = () => {
    const routeConfig = bundleRoutes.delete
    const routeParams = {
        ...resolveParams(routeConfig),
        bundle: bundle.bundle_id.value
    }

    if (!customerChannelsId.value || !bundle.bundle_id.value) {
        resetBundleState()
        return
    }

    router.delete(route(routeConfig.name, routeParams), {
        preserveScroll: true,

        onSuccess: () => {
            resetBundleState()
            notify({
                title: ctrans('Success'),
                type: 'success'
            })
        },

        onError: () => {
            notify({
                title: ctrans('Error'),
                text: ctrans('Failed to delete bundle'),
                type: 'error'
            })
        }
    })
}

const handleBack = () => {
    bundle.step.value = 1
    fetchGetBundle()
}

const fetchGetBundle = async () => {
    if (!bundle.bundle_id.value) return

    try {
        await bundle.loadBundle({
            routeConfig: bundleRoutes.images.edit,
            bundleId: bundle.bundle_id.value,
            bundleParamOverride: {
                ...resolveParams(bundleRoutes.images.edit),
                bundle: [bundle.bundle_id.value]
            }
        })
    } catch (e) {
        console.error('[AddBundles] fetchGetBundle failed', e)
        notify({
            title: ctrans('Error'),
            text: ctrans('Failed to load bundle'),
            type: 'error'
        })
    }
}

const bundle = useBundle({
    calculate: {
        name: 'iris.models.dropshipping.bundles.products.calculate',
        getParameters: () => ({
            customerSalesChannel: customerChannelsId.value
        })
    },
    ai: {
        generate_title: {
            name: 'iris.models.dropshipping.bundles.title.generate',
        },
        generate_description: {
            name: 'iris.models.dropshipping.bundles.description.generate',
        },
        generate_images: {
            name: 'iris.models.dropshipping.bundles.products.images.generate',
            getParameters: () => ({
                customerSalesChannel: customerChannelsId.value
            })
        }
    },
    store: {
        name: 'iris.models.dropshipping.bundles.store_or_update',
        getParameters: () => ({
            customerSalesChannel: customerChannelsId.value
        })
    },
    update: {
        name: 'iris.models.dropshipping.bundles.update',
        getParameters: () => ({
            customerSalesChannel: customerChannelsId.value
        })
    },
    delete: {
        name: 'iris.models.dropshipping.bundles.delete',
        getParameters: () => ({
            customerSalesChannel: customerChannelsId.value
        })
    },
    images: {
        get: {
            name: 'iris.catalogue.products.images.index',
        },
        store: {
            name: 'iris.models.dropshipping.bundles.products.images.store',
            getParameters: () => ({
                customerSalesChannel: customerChannelsId.value
            })
        },
        edit: {
            name: 'iris.catalogue.bundles.show',
            getParameters: () => ({
                customerSalesChannel: customerChannelsId.value
            })
        }
    },
})

const bundleRoutes = bundle.bundleRoutes
const isNavigationLocked = computed(() => bundle.open.value && bundle.step.value === 2)

const notifyNavigationLocked = () => {
    notify({
        title: ctrans('Finish bundle first'),
        text: ctrans('You cannot leave this page before completing or discarding the bundle.'),
        type: 'warn'
    })
}

const handleBeforeUnload = (event: BeforeUnloadEvent) => {
    if (!isNavigationLocked.value) return

    event.preventDefault()
    event.returnValue = ''
}

let removeNavigationGuard: null | (() => void) = null

const attachNavigationGuard = () => {
    if (removeNavigationGuard) return

    removeNavigationGuard = router.on('before', (event) => {
        if (!isNavigationLocked.value) return
        if (event.detail.visit.method?.toLowerCase() !== 'get') return

        notifyNavigationLocked()
        return false
    })

    window.addEventListener('beforeunload', handleBeforeUnload)
}

const detachNavigationGuard = () => {
    removeNavigationGuard?.()
    removeNavigationGuard = null
    window.removeEventListener('beforeunload', handleBeforeUnload)
}

watch(customerChannelsId, (val) => {
    if (val) {
        bundle.calculateBundle()
    }
})
watch(
    selectedMedia,
    (val) => {
        if (!val.length) return

        let found = false

        val.forEach((img, i) => {
            if (img.is_main && !found) {
                found = true
            } else {
                img.is_main = false
            }
        })

        if (!found) {
            val[0].is_main = true
        }
    },
    { deep: true }
)

watch(isNavigationLocked, (isLocked) => {
    if (isLocked) {
        attachNavigationGuard()
        return
    }

    detachNavigationGuard()
}, { immediate: true })

onBeforeUnmount(() => {
    detachNavigationGuard()
})
</script>

<template>
    <Transition name="slide">
        <div v-if="bundle.open.value" class="bg-white flex flex-col min-h-0 h-full rounded-md overflow-auto">
            <template v-if="bundle.step.value === 1">
                <!-- HEADER -->
                <div class="p-4 border-b flex justify-between items-center">
                    <div class="flex items-center gap-2">
                        <div class="font-semibold text-lg">
                            {{ ctrans("Create Your Bundle") }}
                        </div>

                        <!-- BETA BADGE -->
                        <span class="text-[10px] px-2 py-[2px] rounded-full 
                                    bg-red-500 text-white font-semibold tracking-wide">
                            {{ctrans('BETA VERSION')}}
                        </span>
                    </div>

                    <button @click="bundle.close()">✕</button>
                </div>

                <!-- BODY -->
                <div class="flex-1 overflow-auto min-h-0 p-4">

                    <div class="text-xs text-gray-400 mb-3">
                        STEP {{ bundle.step.value }}/2
                    </div>
                    <div class="mb-4">
                        <label class="block mb-2 text-sm font-semibold">
                            {{ ctrans("Sales Channel") }} <span class="text-red-500">*</span>
                        </label>

                        <Select v-model="customerChannelsId" :options="customerChannelOptions"
                            optionValue="customer_sales_channel_id" optionLabel="customer_sales_channel_name"
                            :placeholder="ctrans('Choose Customer Sales Channel')" checkmark class="w-full">
                            <template #loadingicon>
                                <LoadingIcon />
                            </template>
                        </Select>
                    </div>
                    <div class="mb-4">
                        <label class="text-sm font-semibold block mb-1">
                            {{ ctrans("Bundle Title") }} <span class="text-red-500">*</span>
                        </label>

                        <div class="relative">

                            <InputText v-model="bundle.title.value" type="text" class="w-full pr-10 text-base p-2"
                                :placeholder="ctrans('Bundle Title')" required />
                            <div v-if="bundle.aiTitleError" class="text-xs text-red-500 mt-1">
                                {{ bundle.aiTitleError }}
                            </div>
                            <!-- AI ICON BUTTON -->
                            <Button icon="fal fa-sparkles" type="button" @click="bundle.generateAITitle" :tooltip="ctrans('Generate AI')"  :loading="bundle.isGeneratingAI.value"
                                :disabled="isGeneratingAI || !bundle.products.value.length" class="absolute right-2 top-1/2 -translate-y-1/2 
                        h-7 w-7 flex items-center justify-center 
                        rounded-md border bg-white hover:bg-gray-100 
                        transition shadow-sm" />

                        </div>
                    </div>

                    <div v-for="item in bundle.products.value" :key="item.id" class="flex gap-3 py-3 border-b border-t">
                        <Image :src="item.image ?? item.web_images?.main?.gallery"
                            class="w-14 h-14 object-contain bg-gray-50 rounded" />
                        <div class="flex-1">
                            <div class="text-sm font-semibold">{{ item.name }}</div>
                            <div class="flex gap-2">
                                <InformationIcon :information="ctrans('Individual purchased price')" />
                                <div class="font-semibold text-sm line-through">{{ item.price_per_unit }} {{
                                    props.symbol }}</div>
                                <div class="font-semibold text-green-600">{{ item.price }} {{ props.symbol }}</div>
                            </div>
                        </div>

                        <div class="flex justify-center items-center gap-2">
                            <button @click="bundle.decreaseQty(item.id)"><FontAwesomeIcon icon='fas fa-minus' class="text-xs" fixed-width aria-hidden='true' /></button>
                            <div>{{ item.quantity }}</div>
                            <button @click="bundle.increaseQty(item.id) "><FontAwesomeIcon icon='fas fa-plus' class="text-xs" fixed-width aria-hidden='true' /></button>
                            <button @click="bundle.removeProduct(item.id)" v-tooltip="ctrans('Delete product')"><FontAwesomeIcon icon='fas fa-trash-alt' class="text-sm text-red-500" fixed-width aria-hidden='true' />
                            </button>
                        </div>
                    </div>
                    <div v-if="!bundle.products.value.length" class="text-center text-gray-400 text-sm py-10">
                        {{ ctrans("No products added yet") }}
                    </div>
                    <Button @click="bundle.close()" type="tertiary" icon="fas fa-plus" :label="ctrans('Add more')" full class="mt-4 sm:hidden" />

                </div>

                <!-- FOOTER -->
                <div class="border-t p-4 pb-14 sm:pb-4 space-y-2">
                    <small v-if="!customerChannelsId" class="text-red-500">{{ ctrans("Choose a sales channel to calculate the bundle") }}</small>
                    <template v-if="bundle.isSummaryLoading.value">
                        <div class="space-y-2 py-1">
                            <div v-for="idx in 4" :key="idx" class="flex items-center justify-between">
                                <Skeleton width="8rem" height="0.85rem" />
                                <Skeleton width="5rem" height="0.85rem" />
                            </div>
                        </div>
                    </template>

                    <template v-else>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-400">{{ ctrans("Cost Price (Individual Purchase)") }}</span>
                            <span class="font-medium">
                                {{ formatIndicative(useLocaleStore(), layout, layout.iris.currency?.code ?? 'usd', bundle.summary.value.total_price ?? 0) }}
                            </span>
                        </div>

                         <div class="flex justify-between text-sm">
                            <div class="flex gap-2">
                                <span>{{ ctrans("Bundle Price") }}</span>
                            </div>
                            <span>
                                {{ formatIndicative(useLocaleStore(), layout, layout.iris.currency?.code ?? 'usd', bundle.summary.value.total_bundle_price ?? 0) }}
                            </span>
                        </div>

                        <div class="flex justify-between text-sm">
                            <span>RRP</span>
                            <span>
                                {{ formatIndicative(useLocaleStore(), layout, layout.iris.currency?.code ?? 'usd', bundle.summary.value.total_rrp ?? 0) }}
                            </span>
                        </div>

                        <div class="flex justify-between text-xs">
                            <span>{{ ctrans("Profit") }}</span>
                            <span>
                                {{ formatIndicative(useLocaleStore(), layout, layout.iris.currency?.code ?? 'usd', bundle.summary.value.profit ?? 0) }}
                                ({{
                                bundle.summary.value.profit_percentage }}%)</span>
                        </div>
                    </template>

                    <Button @click="handleStoreBundle" :loading="bundle.isStoringBundle.value" :label="ctrans('Next')"
                        iconRight="fas fa-arrow-right"
                        :disabled="!bundle.products.value.length || !bundle.title.value.length || !customerChannelsId"
                        class="w-full text-white rounded" />

                </div>
            </template>
            <!-- UI Step 2 -->
            <template v-if="bundle.step.value === 2">
                <div class="w-full p-3 pb-14 sm:pb-3 h-full overflow-auto">
                    <!-- HEADER -->
                    <div class="mb-5 flex justify-between items-start">

                        <div class="flex flex-col gap-2">

                            <button
                                @click="handleBack"
                                class="flex items-center gap-2 text-gray-600 hover:text-black"
                            >
                                <FontAwesomeIcon icon="fas fa-arrow-left" fixed-width />
                                <span class="text-sm">{{ ctrans("Back") }}</span>
                            </button>

                            <div class="text-xl font-semibold flex items-center gap-2">
                                {{ ctrans("Create Your Bundle") }}
                                <FontAwesomeIcon
                                    v-tooltip="ctrans('Bundle generator')"
                                    icon="fas fa-layer-group"
                                    class="text-gray-500"
                                    fixed-width
                                />
                            </div>

                            <div class="text-sm text-gray-400">
                                STEP 2 / 2
                            </div>

                        </div>

                        <button
                            @click="handleClose"
                            class="text-gray-500 hover:text-red-500"
                        >
                            <FontAwesomeIcon icon="fal fa-times" fixed-width />
                        </button>

                    </div>

                    <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                        {{ ctrans('You cannot leave this page while creating a bundle. Complete it or discard it first.') }}
                    </div>

                    <!-- DESCRIPTION -->
                    <div class="mb-5">
                        <label class="text-sm font-semibold">
                            {{ ctrans('Description') }} <span class="text-red-500">*</span>
                        </label>

                        <Textarea v-model="bundle.description.value" rows="6" autoResize class="w-full mt-1"
                            :placeholder="ctrans('Enter a description')" />
                        <div v-if="bundle.aiDescError" class="text-xs text-red-500 mt-1">
                            {{ bundle.aiDescError }}
                        </div>
                        <div class="flex justify-between items-center mt-2">

                            <div class="text-xs text-gray-400">
                                {{ ctrans(":count characters", { count: bundle.description.value.length }) }}
                            </div>

                            <Button icon="fal fa-sparkles"
                            :label="ctrans('Generate with AI')" @click="bundle.generateAIDescription" :loading="bundle.isGeneratingAI.value" type="primary"
                                :disabled="!productIds.length" />
                        </div>
                    </div>

                    <!-- MEDIA -->
                    <div class="mb-5">
                         <label class="text-sm font-semibold">
                            {{ ctrans('Media') }}
                        </label>

                        <div class="border-2 border-dashed border-gray-300 rounded-xl h-[140px]
                                flex flex-col items-center justify-center
                                text-gray-400 cursor-pointer hover:bg-gray-50 transition" @dragover.prevent
                            @drop.prevent="onDrop" @click="openFilePicker">

                            <FontAwesomeIcon icon='fas fa-upload'
                                class='!border-2 !rounded-full !p-2 !text-xl !text-muted-color' fixed-width
                                aria-hidden='true' />

                            <div class="text-sm font-medium">
                                {{ ctrans("Upload Media") }}
                            </div>

                            <div class="text-xs">
                                {{ ctrans("Drag & drop images or click") }}
                            </div>

                        </div>

                        <input ref="fileInput" type="file" multiple accept="image/*" class="hidden"
                            @change="onFileChange" />
                        <div v-if="uploadError" class="text-xs text-red-500 mt-2">
                            {{ uploadError }}
                        </div>

                        <!-- ACTION -->
                        <div class="flex gap-2 mt-3">
                            <Button @click="openExistingMedia" type="secondary">
                                <FontAwesomeIcon :icon="faImages" class="mr-2" fixed-width />
                                {{ ctrans("Select existing media") }}
                            </Button>

                            <Button @click="showGenerateModalAI = true" type="primary" icon="fal fa-arrow-left"
                                :disabled="!selectedMedia.length">
                                <FontAwesomeIcon :icon="faSparkles" class="mr-2" fixed-width />
                                {{ ctrans("Generate Image AI") }}
                            </Button>
                        </div>
                    </div>

                    <!-- PREVIEW -->
                    <div class="mb-2">
                        <label class="text-sm font-semibold">
                            {{ ctrans('Bundle media') }}
                        </label>

                        <div class="bg-gray-100 rounded-xl p-3 mt-1 grid grid-cols-3 gap-3 min-h-[110px]">
                            <div v-for="img in selectedMedia" class="relative group">
                                <Image :key="img.id" :src="img.image" class="h-24 w-full rounded-lg" imageCover />

                                <input type="radio" name="main_image" :checked="img.is_main"
                                    @change="setMainImage(img.image_id)" class="absolute top-2 left-2 z-20" />
                                <div v-if="img.is_main"
                                    class="absolute bottom-1 left-1 text-[10px] bg-black/70 text-white px-1 rounded">
                                    MAIN IMAGE
                                </div>
                                <button
                                    class="absolute top-1 right-1 bg-black/70 text-white text-xs px-1 rounded opacity-0 group-hover:opacity-100"
                                    @click="removeMedia(img)">
                                    ✕
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- SUBMIT -->
                    <div v-if="submitError" class="text-md text-red-500 mb-2 italic">
                        {{ submitError }}
                    </div>
                    <Button @click="submitBundle" :disabled="!bundle.description.value.length || isStoringBundle || !selectedMedia.length" class="flex justify-center items-center w-full" icon="fas fa-layer-group" :label="ctrans('Create Bundle')" type="primary" :loading="isStoringBundle" />
                </div>
                <!-- Modal Existing media -->
                <Dialog v-model:visible="showMediaModal" modal header="Select Images" :style="{ width: '600px' }">
                    <div v-if="isLoadingMedia" class="py-10 text-center">
                        <LoadingIcon />
                    </div>
                    <div v-else class="grid grid-cols-4 gap-3">
                        <template v-if="flatMediaGallery.length">
                            <div v-for="img in flatMediaGallery" :key="img.key"
                                class="relative aspect-square rounded-xl overflow-hidden border cursor-pointer group"
                                @click="toggleSelect(img)">

                                <div class="absolute inset-0 z-0">
                                    <Image :src="img.image" class="w-full h-full" imageCover />
                                </div>

                                <div v-if="selectedMediaIds.includes(img.key)"
                                    class="absolute inset-0 bg-black/40 z-10" />

                                <Checkbox :modelValue="selectedMediaIds.includes(img.key)" binary
                                    class="absolute top-2 left-2 z-20 !shadow pointer-events-none" />

                                <div class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition z-5" />

                            </div>
                        </template>
                        <template v-else>
                            <div class="col-span-4 text-center text-gray-400 py-6">
                                {{ ctrans("No images yet") }}
                            </div>
                        </template>
                    </div>

                    <template #footer>
                        <Button @click="showMediaModal = false" type="primary">
                            {{ ctrans("Done") }}
                        </Button>
                    </template>

                </Dialog>

                <Dialog v-model:visible="showGenerateModalAI" header="Generate AI Image" modal
                    :style="{ width: '600px' }">

                    <div class="mb-4">
                        <div class="text-sm font-semibold mb-2">
                            {{ ctrans("Select images of products you want to include in generated image") }}
                        </div>

                        <div class="grid grid-cols-4 gap-3">

                            <div v-for="media in selectedMedia" :key="media.key"
                                class="relative aspect-square rounded-xl overflow-hidden border cursor-pointer group"
                                @click="toggleSelectAI(media)">


                                <!-- IMAGE -->
                                <div class="absolute inset-0 z-0">
                                    <Image :src="media.image" class="w-full h-full" imageCover />
                                </div>

                                <!-- DARK OVERLAY -->
                                <div v-if="selectedMediaAIIds.includes(media.key)"
                                    class="absolute inset-0 bg-black/40 z-10" />

                                <!-- CHECKBOX (visual only) -->
                                <Checkbox :modelValue="selectedMediaAIIds.includes(media.key)" binary
                                    class="absolute top-2 left-2 z-20 !shadow pointer-events-none" />

                                <!-- HOVER -->
                                <div class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition" />

                            </div>

                        </div>
                    </div>

                    <div class="mb-4">
                        <div class="text-sm font-semibold mb-1">
                            {{ ctrans("Describe your image") }}
                        </div>

                        <Textarea v-model="aiPrompt" rows="3" class="w-full" :placeholder="ctrans('Enter a description')" />
                    </div>

                    <div v-if="aiGenerateImagesError" class="text-xs text-red-500 mt-1">
                        {{ aiGenerateImagesError }}
                    </div>

                    <template #footer>
                        <Button :label="ctrans('Generate')" @click="handleGenerateAIImages" :loading="isGeneratingAI"
                            :disabled="!selectedMediaForAI.length || !aiPrompt" />
                    </template>

                </Dialog>
                 <Dialog
                    v-model:visible="showGenerateProgressModal"
                    :header="ctrans('Generating AI Image')"
                    modal
                    :closable="false"
                    :closeOnEscape="false"
                    :dismissableMask="false"
                    :style="{ width: '420px' }"
                >
                    <div class="py-6 flex flex-col items-center text-center">
                        <LoadingIcon class="mb-4" />
                        <div class="text-sm font-semibold text-gray-800">
                            {{ ctrans('Generating your image...') }}
                        </div>
                        <div class="text-xs text-gray-500 mt-2">
                            {{ ctrans('Please wait while we process your prompt and listen for the result.') }}
                        </div>
                    </div>
                </Dialog>
                <ConfirmDialog>
                    <template #container="{ message, acceptCallback, rejectCallback }">
                        <div class="p-5 w-[360px]">

                            <!-- ICON -->
                            <div class="flex justify-center mb-3">
                               <FontAwesomeIcon
                                    :icon="message.data?.type === 'danger'
                                        ? 'fas fa-exclamation-triangle'
                                        : 'fas fa-question-circle'"
                                    class="text-3xl text-red-500" fixed-width
                                />
                            </div>

                            <!-- TITLE -->
                            <div class="text-center font-semibold text-lg mb-2">
                                {{ message.header }}
                            </div>

                            <!-- MESSAGE -->
                            <div class="text-center text-sm text-gray-500 mb-5 leading-relaxed">
                                {{ message.message }}
                            </div>

                            <!-- ACTIONS -->
                            <div class="flex justify-center gap-3">

                                <!-- CANCEL -->
                                <button
                                    @click="rejectCallback"
                                    class="px-4 py-2 text-sm border rounded-md hover:bg-gray-100"
                                >
                                    {{ message.rejectLabel || 'Cancel' }}
                                </button>

                                <!-- ACCEPT -->
                                <button
                                    @click="acceptCallback"
                                    :class="[
                                        'px-4 py-2 text-sm text-white rounded-md bg-red-500 hover:bg-red-600'
                                    ]"
                                >
                                    {{ message.acceptLabel || 'Yes' }}
                                </button>

                            </div>

                        </div>
                    </template>
                </ConfirmDialog>
            </template>
        </div>
    </Transition>
</template>

<style>
.slide-enter-from {
    transform: translateX(100%)
}

.slide-enter-to {
    transform: translateX(0)
}

.slide-leave-from {
    transform: translateX(0)
}

.slide-leave-to {
    transform: translateX(100%)
}

.slide-enter-active,
.slide-leave-active {
    transition: all .25s ease;
}
</style>
