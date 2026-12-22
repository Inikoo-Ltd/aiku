<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 04 Apr 2023 11:19:33 Malaysia Time, Sanur, Bali, Indonesia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { useLocaleStore } from '@/Stores/locale'
import { faCircle, faTrash } from '@fas'
import { faLink } from '@fal'
import { library } from '@fortawesome/fontawesome-svg-core'
import Image from "@common/Components/Image.vue"
import { ref } from 'vue'
import ImageProducts from "@/Components/Product/ImageProducts.vue"
import { Image as ImageTS } from "@/types/Image"
import { routeType } from "@/types/route"
import { ctrans } from "@/Composables/useTrans"
import ProductContentsIris from "@/Components/CMS/Webpage/Product1/ProductContentIris.vue"
import ButtonAddPortfolio from "@/Components/Iris/Products/ButtonAddPortfolio.vue"
import CopyButton from '@/Components/Utils/CopyButton.vue'
import InformationIcon from '@/Components/Utils/InformationIcon.vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import IndicativePrice from "@/Components/Utils/IndicativePrice.vue"
library.add(faLink, faCircle, faTrash)

const props = defineProps<{
    productHasPortfolio? : object
    data: {
        imagesUploadedRoutes: routeType
        stockImagesRoute: routeType
        deleteImageRoute: routeType
        attachImageRoute: routeType
        uploadImageRoute: routeType
        product: {
            data: {
                id: number,
                slug: string,
                image_id: number | null,
                code: string,
                name: string,
                price: string,
                currency_code: string,
                description: string | null,
                state: string,
                created_at: string,
                updated_at: string,
                images: ImageTS
                image_thumbnail: string | null
                description_extra: string | null
            }
        }
    }
}>()


const locale = useLocaleStore()
const openGallery = ref(false)
const selectedImage = ref(0)


const product = ref({
    images: props.data.product.data.images,
})



const routeAPI = window.location.origin + `/${props.data?.product?.data?.slug}/data-feed.csv`

</script>


<template>
    <div>
        <!-- Box: API URL -->

        <div class="flex flex-col md:grid md:grid-cols-4 gap-x-4 gap-y-4 p-4">
            <div class="md:p-5 space-y-5 md:col-span-2">
                <div class="h-auto w-full aspect-square rounded-lg shadow">
                    <ImageProducts v-if="data.product.data.images?.length" :images="data.product.data.images">
                        <template #image-thumbnail="{ image, index }">
                            <div class="aspect-square w-full overflow-hidden group relative">
                                <Image :src="image.thumbnail" :alt="image.alt || `Thumbnail ${index + 1}`"
                                    class="block w-full h-full object-cover rounded-md border" />
                            </div>
                        </template>
                    </ImageProducts>
                </div>
            </div>
            <!-- Product Detail -->
            <section aria-labelledby="summary-heading"
                class="col-span-2 xborder xborder-gray-200 rounded-lg px-4 py-6 sm:p-4 lg:mt-0 lg:p-5">
                <dl class="mt-2 space-y-6">
                    <div class="flex flex-col">
                        <dt class="text-sm text-gray-500">{{ ctrans("Name") }}</dt>
                        <dd class="font-bold text-xl">{{ data?.product?.data?.name ?? '-' }}</dd>
                    </div>
                    <div class="flex flex-col">
                        <dt class="text-sm text-gray-500">{{ ctrans("Price") }}</dt>
                        <dd class="text-sm font-medium"><IndicativePrice :currency="data?.product?.data?.currency_code" :amount="data?.product?.data?.price" /></dd>
                    </div>
                    <div class="flex flex-col">
                        <dt class="text-sm text-gray-500">{{ ctrans("Description") }}</dt>
                        <dd class="text-sm font-medium bg-gray-100 px-3 py-2 rounded shadow"
                            v-html="data?.product?.data?.description ?? '-'"></dd>
                        <dd v-if="data?.product?.data?.description_extra"
                            class="text-sm font-medium bg-gray-100 px-3 py-2 rounded shadow"
                            v-html="data?.product?.data?.description_extra ?? '-'"></dd>
                    </div>
                    <ProductContentsIris :product="props.data.product.data" :setting="{
                        product_specs: true, faqs: false
                    }" :styleData="{}" :full-width="true" />
                </dl>
            </section>
        </div>
    </div>
</template>
