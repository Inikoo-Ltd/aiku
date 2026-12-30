<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 20 Mar 2023 23:18:59 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3"
import { bucketQuery } from "@/Composables/bucketQuery"
import Table from "@/Components/Table/Table.vue"
import { routeType } from "@/types/route"
import { remove as loRemove } from "lodash-es"
import { ref, inject } from "vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Icon from "@/Components/Icon.vue"
import { faSeedling, faBroadcastTower, faPauseCircle, faSunset, faSkull, faCheckCircle, faLockAlt, faHammer, faPowerOff, faExclamationTriangle, faFolderDownload, faFolderTree } from "@fal"
import { faPlay, faTriangle, faEquals, faMinus } from "@fas"
import { faHatCowboy } from "@far"
import { library } from "@fortawesome/fontawesome-svg-core"
import Dialog from "@/Components/Utils/Dialog.vue"
import ConfirmPopup from "@/Components/Utils/ConfirmPopup.vue"
import { useConfirm } from "@/Composables/useConfirm"
import { notify } from "@kyvg/vue3-notification"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { RouteParams } from "@/types/route-params"
import { Collection } from "@/types/collection"
import { ctrans } from "@/Composables/useTrans"
import SelectQuery from "@/Components/SelectQuery.vue"
import Image from "@common/Components/Image.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { faOctopusDeploy } from "@fortawesome/free-brands-svg-icons"

library.add(faSeedling, faBroadcastTower, faPauseCircle, faSunset, faSkull, faCheckCircle, faLockAlt, faHammer, faExclamationTriangle, faPlay, faFolderDownload, faFolderTree, faTriangle, faEquals, faMinus, faOctopusDeploy)

const locale = inject("locale", aikuLocaleStructure)

defineProps<{
    data: {}
    tab?: string
    routes: {
        indexWebpage: routeType
        dataList: routeType
        submitAttach: routeType
        detach: routeType
    }
    website_domain?: string
}>()
const confirm = useConfirm()
const showOfflineModal = ref(false)
const selectedCollection = ref<any | null>(null)

function openOfflineModal(event: MouseEvent, item: any) {
    const target = event.currentTarget as HTMLElement

    isConfirmOpen.value = true

    confirm.require({
        target,
        message: ctrans("Are you sure you want to deactivate this collection? Its webpage will go offline."),
        icon: "fal fa-exclamation-triangle",
        acceptLabel: ctrans("Yes"),
        rejectLabel: ctrans("Cancel"),
        rejectProps: {
            label: "No",
            severity: "secondary",
            outlined: true
        },
        acceptProps: {
            label: ctrans("Yes"),
            severity: "danger"
        },
        accept: () => {
            selectedCollection.value = item
            showOfflineModal.value = true
            isConfirmOpen.value = false
        },
        reject: () => {
            isConfirmOpen.value = false
        },
        onHide: () => {
            isConfirmOpen.value = false
        }
    })
}


function openOnlineModal(event: MouseEvent, item: any) {
    const target = event.currentTarget as HTMLElement

    isConfirmOpen.value = true

    confirm.require({
        target,
        message: ctrans("Are you sure you want to put this collection back online? Its webpage will go online again."),
        icon: "fal fa-exclamation-triangle",
        acceptLabel: ctrans("Yes"),
        rejectLabel: ctrans("Cancel"),
        rejectProps: {
            label: "No",
            severity: "secondary",
            outlined: true
        },
        acceptProps: {
            label: ctrans("Yes"),
            severity: "success"
        },
        accept: () => {
            selectedCollection.value = item
            isConfirmOpen.value = false
            SetOnline()
        },
        reject: () => {
            isConfirmOpen.value = false
        },
        onHide: () => {
            isConfirmOpen.value = false
        }
    })
}


function collectionHref(collection: Collection) {
    const bucket = route().current()?.match(/\.collections\.(active|inactive|in_process)\.index$/)?.[1]

    return collectionRoute(collection) + bucketQuery(bucket)
}

function collectionRoute(collection: Collection) {
    const currentRoute = route().current()


    if (currentRoute === "grp.org.shops.show.catalogue.collections.show" ||
        currentRoute === "grp.org.shops.show.catalogue.collections.index" ||
        currentRoute === "grp.org.shops.show.catalogue.dashboard" ||
        currentRoute === "grp.org.shops.show.catalogue.collections.active.index" ||
        currentRoute === "grp.org.shops.show.catalogue.collections.sales"
    ) {
        return route(
            "grp.org.shops.show.catalogue.collections.show",
            [
                (route().params as RouteParams).organisation,
                (route().params as RouteParams).shop,
                collection.slug
            ])
    } else if (currentRoute === "grp.overview.catalogue.collections.index") {
        return route(
            "grp.org.shops.show.catalogue.collections.show",
            [collection.organisation_slug, collection.shop_slug, collection.slug])
    } else if (currentRoute === "grp.org.shops.show.catalogue.departments.show.collection.index") {
        return route(
            "grp.org.shops.show.catalogue.departments.show.collection.show",
            [
                (route().params as RouteParams).organisation,
                (route().params as RouteParams).shop,
                (route().params as RouteParams).department,
                collection.slug])
    } else if (currentRoute === "grp.org.shops.show.catalogue.sub_departments.show.collection.index") {
        return route(
            "grp.org.shops.show.catalogue.sub_departments.show.collection.show",
            [
                (route().params as RouteParams).organisation,
                (route().params as RouteParams).shop,
                (route().params as RouteParams).subDepartment,
                collection.slug])
    } else if (currentRoute === "grp.org.shops.show.catalogue.departments.show.sub_departments.show.collection.index") {
        return route(
            "grp.org.shops.show.catalogue.departments.show.sub_departments.show.collection.show",
            [
                (route().params as RouteParams).organisation,
                (route().params as RouteParams).shop,
                (route().params as RouteParams).department,
                (route().params as RouteParams).subDepartment,
                collection.slug])
    } else {
        return route(
            "grp.org.shops.show.catalogue.collections.show",
            [
                collection.organisation_slug,
                collection.shop_slug,
                collection.slug
            ])
    }
}

function shopRoute(collection: Collection) {
    return route(
        "grp.org.shops.show.dashboard.show",
        [collection.organisation_slug, collection.shop_slug])

}

function organisationRoute(collection: Collection) {
    return route(
        "grp.org.overview.collections.index",
        [collection.organisation_slug])

}

function webpageRoute(collection: Collection) {
    return route(
        "grp.org.shops.show.web.webpages.show",
        [
            (route().params as RouteParams).organisation,
            (route().params as RouteParams).shop,
            collection.website_slug,
            collection.webpage_slug

        ]
    )

}

function parentRoute(slug: string) {

    return route(
        "grp.majordomo.redirect_collections_in_product_category",
        [
            slug
        ]
    )

}


function departmentRoute(collection: Collection) {
    if (route().current() === "grp.org.shops.index") {
        return route(
            "grp.org.shops.show.catalogue.departments.index",
            [(route().params as RouteParams).organisation, collection.shop_slug, collection.department_slug])
    }
}

const isLoadingDetach = ref<string[]>([])
const reroute = ref<{ url: string | null }>({ url: null })

function resetModalState() {
    selectedCollection.value = null
    reroute.value = { url: null }
    showOfflineModal.value = false
}

const SetOffline = () => {
    if (!selectedCollection.value) return

    const routeInfo = selectedCollection.value.route_disable_webpage
    if (!routeInfo) return

    const raw = reroute.value.url?.trim()
    const payload = raw && raw !== "" ? raw : "/"

    router.patch(
        route(routeInfo.name, routeInfo.parameters),
        {
            path: payload
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                resetModalState()
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Webpage rerouted successfully."),
                    type: "success"
                })
            },
            onError: (errors) => {
                console.error("Save failed:", errors)
                notify({
                    title: ctrans("Failed to save"),
                    text: ctrans("Please check your input and try again."),
                    type: "error"
                })
            }
        }
    )
}

const getRouteCollection = (url_master: any) => {
    if(url_master && url_master.name){
        return String(route(url_master.name, url_master.parameters));
    }
    return '#'
}


const SetOnline = () => {
    if (!selectedCollection.value) return

    const routeInfo = selectedCollection.value.route_enable_webpage
    if (!routeInfo) return

    router.patch(
        route(routeInfo.name, routeInfo.parameters),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                resetModalState()
                notify({
                    title: ctrans("Success"),
                    text: ctrans("The webpage is online again."),
                    type: "success"
                })
            },
            onError: (errors) => {
                console.error("Save failed:", errors)
                notify({
                    title: ctrans("Failed"),
                    text: "failed to set online",
                    type: "error"
                })
            }
        }
    )
}



const isConfirmOpen = ref(false)

function handleUrlChange(e: string | null) {
    const raw = e?.trim() ?? ""
    reroute.value.url = raw ? raw : "/" // always updates url, never overwrites reroute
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
    <Table :resource="data" :name="tab" class="mt-5">
        <template #cell(image_thumbnail)="{ item: collection }">
            <div class="flex justify-center">
                <Image :src="collection['image_thumbnail']" class="w-6 aspect-square rounded-full overflow-hidden shadow" />
            </div>
        </template>
        <template #cell(organisation_code)="{ item: collection }">
            <Link :href="organisationRoute(collection) as string" class="secondaryLink">
                {{ collection["organisation_code"] }}
            </Link>
        </template>
        <template #cell(shop_code)="{ item: collection }">
            <Link :href="shopRoute(collection) as string" class="secondaryLink">
                {{ collection["shop_code"] }}
            </Link>
        </template>

        <template #cell(state_icon)="{ item: collection }">
            <Icon :data="collection.state_icon" />
        </template>
        <template #cell(code)="{ item: collection }">
            <div class="flex items-center gap-2">
                <Link
                    v-if="collection.master_collection_id"
                    :href="getRouteCollection(collection.url_master)"
                    v-tooltip="ctrans('Go to Master collections')"
                    class="-mr-1.5"
                    :class="'opacity-70 hover:opacity-100'">
                    <FontAwesomeIcon :icon="faOctopusDeploy" color="#4B0082" fixed-width />
                </Link>

                <Link :href="collectionHref(collection) as string" class="primaryLink">
                    {{ collection["code"] }}
                </Link>

                <FontAwesomeIcon
                    v-if="collection.not_follow_master_items"
                    v-tooltip="ctrans('Does not follow master items (families and products)')"
                    :icon="faHatCowboy"
                    class="text-red-500"
                    fixed-width
                />

                <template v-if="collection.state === 'active'">
                    <FontAwesomeIcon
                        v-if="collection.products_status === 'discontinuing'"
                        :icon="faExclamationTriangle"
                        class="text-orange-500"
                        v-tooltip="ctrans('Products are being discontinued')" fixed-width
                    />
                    <FontAwesomeIcon
                        v-else-if="collection.products_status === 'discontinued'"
                        :icon="faExclamationTriangle"
                        class="text-red-600"
                        v-tooltip="ctrans('Products are discontinued')" fixed-width
                    />
                </template>
            </div>
        </template>


        <template #cell(department_code)="{ item: collection }">
            <Link :href="departmentRoute(collection) as string" class="secondaryLink">
                {{ collection["department_code"] }}
            </Link>
        </template>

        <template #cell(sales_grp_currency_external)="{ item: collection }">
            <span class="tabular-nums">{{ locale.currencyFormat(collection.grp_currency_code ?? collection.currency_code, collection.sales_grp_currency_external) }}</span>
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

        <template #cell(parents)="{ item: collection }">

            <template v-for="(parent, index) in collection.parents_data" :key="index">
                <FontAwesomeIcon v-if="parent.type === 'department'" :icon="faFolderTree" class="mr-1" v-tooltip="ctrans('Department')" fixed-width />
                <FontAwesomeIcon v-else-if="parent.type === 'sub_department'" :icon="faFolderDownload" class="mr-1" v-tooltip="ctrans('Sub Department')" fixed-width />
                <Link :href="parentRoute(parent.slug) as string" class="secondaryLink">
                    {{ parent.code && parent.code.length > 6 ? parent.code.substring(0, 6) + "..." : parent.code }}
                </Link>&nbsp;
            </template>


        </template>

        <template #cell(webpage)="{ item: collection }">

            <template v-if="collection.webpage_slug">
                <Icon :data="collection.webpage_state_icon" :Tooltip="collection.webpage_state_label" />

                <Link as="button" :href="webpageRoute(collection) as string" class="secondaryLink ml-2">

                    <div class="flex  w-fit items-center gap-2 ">
                        <span class="cursor-pointer">
                        {{ collection.webpage_url && collection.webpage_url.length > 16 ? collection.webpage_url.substring(0, 16) + "..." : collection.webpage_url }}
                    </span>
                    </div>
                </Link>
            </template>


        </template>

        <template #cell(name)="{ item }">
            <Link :href="collectionRoute(item) as string" class="primaryLink">
                {{ item["name"] }}
            </Link>
        </template>

        <template #cell(actions)="{ item }">
            <div class="flex gap-x-2 gap-y-2">
                <ConfirmPopup>
                    <template #icon>
                        <FontAwesomeIcon :icon="faExclamationTriangle" class="text-yellow-500" fixed-width />
                    </template>
                </ConfirmPopup>
                <div v-if="item.webpage_state == 'live'">
                    <Button :icon="faPowerOff" size="xs" :key="item.webpage_state"
                            @click="(e) => openOfflineModal(e, item)" :type="'negative'"
                            v-tooltip="isConfirmOpen ? '' : 'Set collection as inactive'" />
                </div>
                <div v-if="item.webpage_state == 'closed'">
                    <Button :icon="faPowerOff" size="xs" :key="item.webpage_state"
                            @click="(e) => openOnlineModal(e, item)" :type="'positive'"
                            v-tooltip="isConfirmOpen ? '' : 'Set collection as active'" />
                </div>
                <Link v-if="routes?.detach?.name" as="button" :href="route(routes.detach.name, routes.detach.parameters)"
                      :method="routes.detach.method" :data="{
                    collection: item.id
                }" preserve-scroll @start="() => isLoadingDetach.push('detach' + item.id)"
                      @finish="() => loRemove(isLoadingDetach, (xx) => xx == 'detach' + item.id)">
                    <Button icon="fal fa-times" type="negative" size="xs" v-tooltip="ctrans('Delete collection')"
                            :loading="isLoadingDetach.includes('detach' + item.id)" />
                </Link>
            </div>
        </template>
    </Table>

    <Dialog v-model:visible="showOfflineModal" modal header="Setup Webpage Rerouting" :style="{ width: '500px' }"
            @hide="resetModalState" :contentStyle="{ overflowY: 'visible'}">
        <div class="text-gray-700 text-sm mb-4">
            {{ ctrans("You're about to reroute this webpage.") }}<br />
            {{ ctrans("Please confirm where it should redirect to.") }}
        </div>


        <SelectQuery
            :urlRoute="route(routes?.indexWebpage?.name, routes?.indexWebpage?.parameters)"
            :value="reroute"
            :placeholder="ctrans('Select url')"
            :required="true"
            :trackBy="'href'"
            :label="'href'"
            :valueProp="'url'"
            :closeOnSelect="true"
            :clearOnSearch="false"
            :fieldName="'url'"
            :onChange="handleUrlChange"
        />

        <div class="flex justify-end mt-4 mb-2 gap-2">
            <Button type="secondary" :label="ctrans('Cancel')" @click="resetModalState" />
            <Button type="save" :label="ctrans('Save')" @click="SetOffline" />
        </div>
    </Dialog>

</template>
