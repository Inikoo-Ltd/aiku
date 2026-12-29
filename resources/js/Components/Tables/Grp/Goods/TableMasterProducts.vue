<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 20 Mar 2023 23:18:59 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { remove as loRemove, cloneDeep} from "lodash-es"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { onMounted, onUnmounted, ref, inject, shallowRef  } from "vue"
import { FontAwesomeLayers, FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { RouteParams } from "@/types/route-params"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import { faPlus } from "@far"
import { faWarning, faXmark } from "@fortawesome/free-solid-svg-icons"
import { faMinus } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import ProductUnitLabel from "@/Components/Utils/Label/ProductUnitLabel.vue"
import Image from "@common/Components/Image.vue"
import { faShapes, faStar, faTriangle, faEquals } from "@fas"
import { routeType } from "@/types/route"
import LabelSKU from "@/Components/Utils/Product/LabelSKU.vue"
import ChecklistBar from "@/Components/DataDisplay/ChecklistBar.vue"

const props = defineProps<{
    data: {}
    tab?: string
    editable_table?: boolean
    isCheckBox?: boolean
    variantSlugs?: Record<string, string>;
    routes: {
        dataList: routeType
        submitAttach: routeType
        detach: routeType
    },
}>()

const isLoadingDetach = ref<string[]>([])

const emits = defineEmits<{
    (e: "selectedRow", value: {}): void
}>()

function masterFamilyRoute(masterProduct: MasterProduct) {
    return route(
        "grp.masters.master_shops.show.master_families.show",
        {masterShop: (route().params as RouteParams).masterShop, masterFamily: masterProduct.master_family_slug})
}

function editInformationRoute(masterProduct: MasterProduct) {
    return route("grp.masters.master_shops.show.master_products.edit_information", {
        masterShop: masterProduct.master_shop_slug ?? (route().params as RouteParams).masterShop,
        masterProduct: masterProduct.slug,
    })
}

function masterProductRoute(masterProduct: MasterProduct) {
    let masterShop = masterProduct.master_shop_slug ?? (route().params as RouteParams).masterShop;

    if (route().current() == "grp.masters.master_departments.show.master_families.show.master_products.index") {
        return route(
            "grp.masters.master_departments.show.master_families.show.master_products.show",
            {
                masterDepartment: (route().params as RouteParams).masterDepartment,
                masterFamily: (route().params as RouteParams).masterFamily,
                masterProduct: masterProduct.slug
            }
        )
    } else if (route().current() == "grp.masters.master_shops.show.master_departments.show.master_products.index" || route().current() == "grp.masters.master_shops.show.master_departments.show.master_products.sales") {
        return route(
            "grp.masters.master_shops.show.master_departments.show.master_products.show",
            {
                masterShop: (route().params as RouteParams).masterShop,
                masterDepartment: (route().params as RouteParams).masterDepartment,
                masterProduct: masterProduct.slug
            }
        )
    } else if (route().current() == "grp.masters.master_shops.show.master_families.master_products.index" || route().current() == "grp.masters.master_shops.show.master_families.master_products.sales") {
        return route(
            "grp.masters.master_shops.show.master_families.master_products.show",
            {
                masterShop: (route().params as RouteParams).masterShop,
                masterFamily: (route().params as RouteParams).masterFamily,
                masterProduct: masterProduct.slug
            }
        )
    } else if (route().current() == "grp.masters.master_shops.show.master_products.mismatch_detected.index") {
        return route(
            "grp.masters.master_shops.show.master_products.mismatch_detected.show",
            {
                masterShop: (route().params as RouteParams).masterShop,
                masterProduct: masterProduct.slug
            }
        )
    } else {
        return route(
            "grp.masters.master_shops.show.master_products.show",
            {
                masterShop: masterShop,
                masterProduct: masterProduct.slug
            })
    }
}

function masterDepartmentRoute(masterProduct: MasterProduct) {
    return route(
        "grp.masters.master_shops.show.master_departments.show",
        {
            masterShop: (route().params as RouteParams).masterShop,
            masterDepartment: masterProduct.master_department_slug
        })
}

function masterSubDepartmentRoute(masterFamily: MasterFamily) {
    return route(
        "grp.masters.master_shops.show.master_sub_departments.show",
        {
            masterShop: (route().params as RouteParams).masterShop,
            masterSubDepartment: masterFamily.master_sub_department_slug
        }
    );
}

function masterShopRoute(masterProduct: MasterProduct) {
    return route("grp.masters.master_shops.show",
        {
            masterShop: masterProduct.master_shop_slug
        }
    )
}


function masterVarinatRoute(masterProduct: MasterProduct) {
    if(masterProduct.variant_slug)
    return route("grp.masters.master_shops.show.master_families.master_variants.show",
        {
            masterShop: (route().params as RouteParams).masterShop,
            masterFamily: masterProduct.master_family_slug,
            masterVariant: masterProduct.variant_slug
        }
    )

    return "#"
}

const editingValues = shallowRef<Record<number, { price: number; rrp: number, unit : string }>>({})
const editingBackup = ref<Record<number, any>>({})
const onEditOpen = ref<number[]>([])
const loadingSave = ref([])

function onEdit(data) {
    const item = cloneDeep(data)
    // backup original values
    editingBackup.value[item.id] = { ...item }

    // make a working copy
    editingValues.value[item.id] = {
        price: item.price,
        rrp: item.rrp,
        unit: item.unit
    }

    if (!onEditOpen.value.includes(item.id)) {
        onEditOpen.value.push(item.id)
    }
}


function getMargin(item: ProductItem) {
    const p = Number(item.product?.price)
    const cost = Number(item.product?.org_cost)

    if (isNaN(p) || p === 0) return 0.000
    if (isNaN(cost) || cost === 0) return 100.000

    return Number((((p - cost) / p) * 100).toFixed(1))
}


onMounted(() => {
    if (typeof window !== "undefined") {
        document.addEventListener("keydown", (e) => e.keyCode == 27 ? onEditProduct.value = false : "")
    }
})

onUnmounted(() => {
    document.removeEventListener("keydown", () => false)
})

const locale = inject("locale", aikuLocaleStructure)

function onSave(item) {
    const updated = editingValues.value[item.id]

    if (!updated) return

    router.patch(
        route("grp.models.master_asset.update", { masterAsset: item.id }),
        {
            price: updated.price,
            rrp: updated.rrp,
            unit: updated.unit
        },
        {
            preserveScroll: true,
            onStart: () => {
                loadingSave.value.push(item.id)
            },
            onSuccess: () => {
                // merge back into original item so the table updates immediately
                Object.assign(item, updated)

                // cleanup
                loRemove(onEditOpen.value, (id) => id === item.id)
                delete editingBackup.value[item.id]
                delete editingValues.value[item.id]
            },
            onError: (errors) => {
                console.error("Save failed", errors)
            },
            onFinish: () => {
                loRemove(loadingSave.value, (id) => id === item.id)
            }
        }
    )
}

function onCancel(item) {
    if (editingBackup.value[item.id]) {
        Object.assign(item, editingBackup.value[item.id])
    }
    loRemove(onEditOpen.value, (id) => id === item.id)
    delete editingBackup.value[item.id]
    delete editingValues.value[item.id]
}

function getClassColorIcon(varSlug: string) {
    if (!props.variantSlugs) return {};

    const color = props.variantSlugs[varSlug];
    return color ? { color: `${color} !important` } : {};
}

const getIntervalChangesIcon = (isPositive: boolean) => {
    if (isPositive) {
        return {
            icon: faTriangle
        }
    } else if (!isPositive) {
        return {
            icon: faTriangle,
            class: 'rotate-180'
        }
    }
}

const getIntervalStateColor = (isPositive: boolean) => {
    if (isPositive) {
        return 'text-green-500'
    } else if (!isPositive) {
        return 'text-red-500'
    }
}

</script>

<template>
    <Table :resource="data" :name="tab" class="mt-5 table-product" :isCheckBox="isCheckBox || editable_table"
        @onSelectRow="(item) => emits('selectedRow', item)" key="product-table">

        <template #cell(image_thumbnail)="{ item: collection }">
            <div class="flex justify-center">
                <Image :src="collection['image_thumbnail']" class="w-6 aspect-square rounded-full overflow-hidden shadow" />
            </div>
        </template>
        <template #cell(status)="{ item: masterProduct }">
            <span
                class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium"
                :class="masterProduct.status ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600'"
            >
                {{ masterProduct.status ? ctrans("Active") : ctrans("Discontinued") }}
            </span>
        </template>

        <template #cell(stock)="{ item: masterProduct }">
            <span v-if="masterProduct.stock === null || masterProduct.stock === undefined" class="text-gray-400">-</span>
            <span v-else class="tabular-nums" :class="masterProduct.stock > 0 ? 'text-gray-700' : 'font-medium text-red-600'">
                {{ locale.number(masterProduct.stock) }}
            </span>
        </template>

        <template #cell(checklist)="{ item: masterProduct }">
            <ChecklistBar v-if="masterProduct.checklist" :checklist="masterProduct.checklist" />
        </template>

        <template #cell(master_shop_code)="{ item: masterProduct }">
            <Link v-tooltip="masterProduct.master_shop_name" :href="(masterShopRoute(masterProduct) as string)" class="secondaryLink">
                {{ (masterProduct["master_shop_code"]).toUpperCase() }}
            </Link>
        </template>

        <template #cell(master_department_code)="{ item: masterProduct }">
            <Link v-if="masterProduct.master_department_slug" v-tooltip="masterProduct.master_department_name"
                  :href="(masterDepartmentRoute(masterProduct) as string)" class="secondaryLink">
                {{ masterProduct["master_department_code"] }}
            </Link>
        </template>


        <template #cell(master_sub_department_code)="{ item: masterProduct }">
            <Link v-if="masterProduct.master_sub_department_name" v-tooltip="masterProduct.master_sub_department_name"
                  :href="(masterSubDepartmentRoute(masterProduct) as string)" class="secondaryLink">
                {{ masterProduct["master_sub_department_name"] }}
            </Link>
        </template>

        <template #cell(master_family_code)="{ item: masterProduct }">
            <Link v-if="masterProduct.master_family_slug" v-tooltip="masterProduct.master_family_name"
                  :href="(masterFamilyRoute(masterProduct) as string)" class="secondaryLink">
                {{ masterProduct["master_family_code"] }}
            </Link>
        </template>

        <template #cell(code)="{ item: masterProduct }">
            <div class="inline-block">
                <Link v-if="masterProduct.code" v-tooltip="masterProduct.code"
                    :href="masterProductRoute(masterProduct) as string"
                    class="secondaryLink whitespace-nowrap w-max inline-block">
                    {{ masterProduct.code }}
                </Link>
                <FontAwesomeIcon v-if="masterProduct.mismatch_detected" :icon="faWarning" class="text-red-500 ml-2" v-tooltip="ctrans('Some products under this master differ from it in composition, picking, price or RRP. Open the master to see which.')" fixed-width/>
            </div>
        </template>

        <template #cell(code_product)="{ item: masterProduct }">
            <FontAwesomeIcon :icon="masterProduct.is_variant_leader ? faStar : faShapes" class="shrink-0 mx-2" :class="masterProduct.is_variant_leader
                ? 'text-yellow-500'
                : 'text-gray-500'" fixed-width />

            <Link v-if="masterProduct.code" v-tooltip="masterProduct.code"
                :href="masterProductRoute(masterProduct) as string" class="secondaryLink">
                {{ masterProduct.code }}
            </Link>
        </template>

        <template #cell(variant_slug)="{ item: masterProduct }">
            <Link v-if="masterProduct.variant_slug" :href="masterVarinatRoute(masterProduct) as string"
                class="inline-block" v-tooltip="masterProduct.is_variant_leader
                    ? ctrans('Leader product of ') + masterProduct.variant_code
                    : ctrans('Follower product of ') + masterProduct.variant_code">
                <span class="inline-flex items-center gap-1.5 px-2 py-1
               rounded-md text-medium font-medium
               border transition-colors duration-150" :class="masterProduct.is_variant_leader
                ? 'bg-yellow-50 border-yellow-200'
                : 'bg-gray-50 border-gray-200'">
                    <!-- ICON -->
                    <FontAwesomeIcon :icon="masterProduct.is_variant_leader ? faStar : faShapes" class="shrink-0"
                        :style="{ ...getClassColorIcon(masterProduct.variant_slug), fontSize: '0.7rem' }" fixed-width />

                    <!-- CODE -->
                    <span class="leading-none truncate" :style="{ ...getClassColorIcon(masterProduct.variant_slug) }">
                        {{ masterProduct.variant_code }}
                    </span>
                </span>
            </Link>
        </template>

        <template #cell(name)="{ item: masterProduct }">
            <div class="flex items-center">

                <div v-if="masterProduct.trade_units" class="text-xxs shrink-0">
                    <LabelSKU :product="masterProduct" :trade_units="masterProduct.trade_units" />
                </div>

                <div class="xtruncate">
                    {{ masterProduct.name }}
                </div>

            </div>
        </template>

         <template #cell(unit)="{ item: product }">
                <span >{{ product.unit }}</span>
        </template>

        <template #cell(price)="{ item: product }">
            <div>
                <InputNumber v-if="onEditOpen.includes(product.id)" v-model="editingValues[product.id].price"
                    mode="currency" :currency="product.currency_code" :step="0.25" showButtons
                    button-layout="horizontal" inputClass="w-full text-xs">
                    <template #incrementbuttonicon>
                        <FontAwesomeIcon :icon="faPlus" fixed-width />
                    </template>
                    <template #decrementbuttonicon>
                        <FontAwesomeIcon :icon="faMinus" fixed-width />
                    </template>
                </InputNumber>
                <span v-else>
                    {{ locale.currencyFormat(product.currency_code, product.price) }}
                </span>
            </div>
        </template>

        <template #cell(rrp)="{ item: product }">
            <div>
                <InputNumber v-if="onEditOpen.includes(product.id)" v-model="editingValues[product.id].rrp"
                    mode="currency" :currency="product.currency_code" :step="0.25" showButtons
                    button-layout="horizontal" inputClass="w-full text-xs">
                    <template #incrementbuttonicon>
                        <FontAwesomeIcon :icon="faPlus" fixed-width />
                    </template>
                    <template #decrementbuttonicon>
                        <FontAwesomeIcon :icon="faMinus" fixed-width />
                    </template>
                </InputNumber>

                <span v-else>
                    {{ locale.currencyFormat(product.currency_code, product.rrp) }}
                    <span v-if="product.rrp_per_unit">
                        {{ locale.currencyFormatRrp(product.currency_code, product.rrp_per_unit) }}
                    </span>
                </span>
            </div>

        </template>

        <template #cell(sold)="{ item }">
            <div class="inline" v-tooltip="ctrans('Number of outers sold')">{{ item.sold }}</div>
        </template>

        <template #cell(sales_grp_currency_external)="{ item: product }">
            <span class="tabular-nums">{{ locale.currencyFormat(product.currency_code, product.sales_grp_currency_external) }}</span>
        </template>

        <template #cell(sales_grp_currency_external_delta)="{ item }">
            <div v-if="item.sales_grp_currency_external_delta">
                <span>{{ item.sales_grp_currency_external_delta.formatted }}</span>
                <FontAwesomeIcon
                    :icon="getIntervalChangesIcon(item.sales_grp_currency_external_delta.is_positive)?.icon"
                    class="text-xxs md:text-sm"
                    :class="[
                        getIntervalChangesIcon(item.sales_grp_currency_external_delta.is_positive).class,
                        getIntervalStateColor(item.sales_grp_currency_external_delta.is_positive),
                    ]"
                    fixed-width
                    aria-hidden="true"
                />
            </div>
            <div v-else>
                <FontAwesomeIcon
                    :icon="faMinus"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
                <FontAwesomeIcon
                    :icon="faMinus"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
                <FontAwesomeIcon
                    :icon="faEquals"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
            </div>
        </template>

        <template #cell(invoices_delta)="{ item }">
            <div v-if="item.invoices_delta">
                <span>{{ item.invoices_delta.formatted }}</span>
                <FontAwesomeIcon
                    :icon="getIntervalChangesIcon(item.invoices_delta.is_positive)?.icon"
                    class="text-xxs md:text-sm"
                    :class="[
                        getIntervalChangesIcon(item.invoices_delta.is_positive).class,
                        getIntervalStateColor(item.invoices_delta.is_positive),
                    ]"
                    fixed-width
                    aria-hidden="true"
                />
            </div>
            <div v-else>
                <FontAwesomeIcon
                    :icon="faMinus"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
                <FontAwesomeIcon
                    :icon="faMinus"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
                <FontAwesomeIcon
                    :icon="faEquals"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
            </div>
        </template>

        <template #cell(actions)="{ item: item}">
            <Link
                v-if="tab === 'index'"
                :href="editInformationRoute(item)"
                @start="() => isLoadingDetach.push('edit' + item.id)"
                @finish="() => loRemove(isLoadingDetach, (xx) => xx == 'edit' + item.id)"
            >
                <Button type="tertiary" size="xs" :label="ctrans('Edit product')" icon="fal fa-pencil" :loading="isLoadingDetach.includes('edit' + item.id)" :disabled="isLoadingDetach.includes('edit' + item.id)" />
            </Link>
            <Link v-if="routes?.detach?.name" as="button" :href="route(routes.detach.name, routes.detach.parameters)"
                :method="routes?.detach?.method" :data="{
                    product: item.id
                }" preserve-scroll @start="() => isLoadingDetach.push('detach' + item.id)"
                @finish="() => loRemove(isLoadingDetach, (xx) => xx == 'detach' + item.id)">
            <Button icon="fal fa-times" type="negative" size="xs"
                :loading="isLoadingDetach.includes('detach' + item.id)" />
            </Link>
            <Link v-else-if="item?.delete_product?.name" as="button"
                :href="route(item.delete_product.name, item.delete_product.parameters)"
                :method="item?.delete_product?.method" :data="{
                    product: item.id
                }" preserve-scroll @start="() => isLoadingDetach.push('detach' + item.id)"
                @finish="() => loRemove(isLoadingDetach, (xx) => xx == 'detach' + item.id)">
            <Button icon="fal fa-times" type="negative" size="xs"
                :loading="isLoadingDetach.includes('detach' + item.id)" />
            </Link>

            <div v-if="editable_table">
                <button v-if="!onEditOpen.includes(item.id)" class="h-9 align-bottom text-center" @click="()=>onEdit(item)">
                    <FontAwesomeIcon icon="fal fa-pencil" class="h-5 text-gray-500 hover:text-gray-700"
                        fixed-width aria-hidden="true" v-tooltip="'edit'" />
                </button>

                <span v-else class="flex items-center space-x-3">
                    <Button type="negative" v-tooltip="'cancel'" :icon="faXmark" @click="()=>onCancel(item)" size="sm">
                    </Button>

                    <button class="h-9 align-bottom text-center" :disabled="loadingSave.includes(item.id)"
                        @click="()=>onSave(item)" v-tooltip="'save'">
                        <FontAwesomeIcon v-if="loadingSave.includes(item.id)" icon="fad fa-spinner-third"
                            class="text-2xl animate-spin" fixed-width aria-hidden="true" />

                        <FontAwesomeIcon v-else-if="editingValues[item.id]" icon="fad fa-save" class="h-8"
                            :style="{ '--fa-secondary-color': 'rgb(0, 255, 4)' }" fixed-width aria-hidden="true" />

                        <FontAwesomeIcon v-else icon="fal fa-save" class="h-8 text-gray-300" fixed-width aria-hidden="true" />
                    </button>
                </span>
            </div>
        </template>

    </Table>
</template>
