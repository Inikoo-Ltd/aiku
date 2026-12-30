<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 22 May 2023 10:35:34 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import InputText from '@/Components/Pure/InputText.vue'
import { ctrans } from '@/Composables/useTrans'
import { library } from '@fortawesome/fontawesome-svg-core'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import {
    faBoxUsd,
    faBuilding,
    faCalendarPlus,
    faCheck,
    faTimes,
    faCalendarTimes,
    faClock,
    faHourglassHalf,
    faIndustry,
    faPencil,
    faStopwatch,
    faEnvelope,
    faFileInvoiceDollar,
    faFileInvoice,
    faFileSignature,
    faHandshake,
    faPercent,
    faPlane,
    faShip,
    faShippingFast,
    faStickyNote,
    faWarehouse,
    faGlobe,
    faHashtag,
    faMapMarkedAlt,
    faMapMarkerAlt,
    faMoneyBillWaveAlt,
    faPersonDolly,
    faPhone,
    faTag,
    faTruckContainer,
    faUser
} from '@fal'
import AddressLocation from '@/Components/Elements/Info/AddressLocation.vue'
import CopyButton from '@/Components/Utils/CopyButton.vue'
import ZoomableImage from '@/Components/Utils/ZoomableImage.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { useFormatTime } from '@/Composables/useFormatTime'
import SupplierRelationshipContact from '@/Components/SupplyChain/SupplierRelationshipContact.vue'
import SupplierArchivedBadge from '@/Components/SupplyChain/SupplierArchivedBadge.vue'
import { useLocaleStore } from '@/Stores/locale'

library.add(
    faBoxUsd,
    faBuilding,
    faCalendarPlus,
    faCheck,
    faTimes,
    faCalendarTimes,
    faClock,
    faHourglassHalf,
    faIndustry,
    faPencil,
    faStopwatch,
    faEnvelope,
    faFileInvoiceDollar,
    faFileInvoice,
    faFileSignature,
    faHandshake,
    faPercent,
    faPlane,
    faShip,
    faShippingFast,
    faStickyNote,
    faWarehouse,
    faGlobe,
    faHashtag,
    faMapMarkedAlt,
    faMapMarkerAlt,
    faMoneyBillWaveAlt,
    faPersonDolly,
    faPhone,
    faTag,
    faTruckContainer,
    faUser
)

type RouteLink = {
    name: string
    parameters: Record<string, string | number>
}

type FactoryHoliday = {
    from: string
    to?: string | null
    note?: string | null
}

type SupplierTerms = {
    currency: { code: string; name: string } | null
    shipping_by: string | null
    shipping_by_icon: string | null
    incoterm: string | null
    preferred_port_of_import: string | null
    production_time_days: number | null
    deposit: string
    deposit_is_default: boolean
    payment_terms: string | null
    note: string | null
    supplier_agreement: { version: number; accepted_at: string; accepted_by: string } | null
    edit_routes: { terms: RouteLink; settings: RouteLink } | null
}

const props = defineProps<{
    data: {
        terms?: SupplierTerms
        leadTimes?: {
            delivery_time?: number | string | null
            production_waiting_time?: number | string | null
            pre_order_lead_time?: number | string | null
            pre_order_lead_time_unit?: 'days' | 'weeks' | null
            factory_holidays?: FactoryHoliday[]
            edit_routes?: {
                settings: RouteLink
                factory: RouteLink
                pre_orders: RouteLink
            } | null
        }
        relationshipContact?: InstanceType<typeof SupplierRelationshipContact>['$props']['data']
        contactCard: {
            created_at?: string
            is_archived?: boolean
            archived_at?: string | null
            company?: string
            nickname?: string | null
            update_route?: RouteLink | null
            contact?: string
            location?: string[]
            email?: string
            extra_emails?: string[]
            phone?: string
            website?: string
            currency?: {
                code?: string
                symbol?: string
                name?: string
            }
            address?: {
                formatted_address?: string
            }
            photo?: Record<string, any> | null
            photo_full?: { original_url: string; download_url: string } | null
            supplierInfo?: {
                delivery_type?: string
                delivery_time?: number
                production_waiting_time?: number
                incoterm?: string
                port_of_export?: string
                port_of_import?: string
                products_origin?: string
                payment_terms?: string
                minimum_order?: number
                next_purchase_order_reference?: string
                next_stock_delivery_reference?: string
            }
        }
    }
}>()

const locale = useLocaleStore()

const contactCard = computed(() => props.data?.contactCard)

const title = computed(
    () => contactCard.value?.company || contactCard.value?.contact || ctrans('Supplier')
)

const currencyLabel = computed(() => {
    const currency = contactCard.value?.currency

    if (!currency?.code) {
        return null
    }

    return currency.symbol ? `${currency.code} ${currency.symbol}` : currency.code
})

const hasAddress = computed(() =>
    Boolean(contactCard.value?.location?.length || contactCard.value?.address?.formatted_address)
)

type DetailRow = {
    key: string
    label: string
    icon: string
    value: string | null | undefined
    field?: string
    placeholder?: string
    hint?: string
    alwaysShown?: boolean
    href: string | null
    external: boolean
    copyable: boolean
}

const canEditContact = computed(() => Boolean(contactCard.value?.update_route))

const editingField = ref<string | null>(null)
const isSavingField = ref(false)
const fieldDraft = ref('')
const fieldError = ref<string | null>(null)
const fieldInputElement = ref<InstanceType<typeof InputText>[] | InstanceType<typeof InputText> | null>(null)

const focusFieldInput = () => {
    const input = Array.isArray(fieldInputElement.value) ? fieldInputElement.value[0] : fieldInputElement.value
    ;(input?.$el as HTMLInputElement | undefined)?.focus()
}

const startEditingField = (row: DetailRow) => {
    if (!row.field) {
        return
    }

    fieldDraft.value = row.value ?? ''
    fieldError.value = null
    editingField.value = row.field
    nextTick(focusFieldInput)
}

const cancelEditingField = () => {
    editingField.value = null
    fieldError.value = null
}

const saveField = () => {
    const updateRoute = contactCard.value?.update_route
    const field = editingField.value
    if (!updateRoute || !field || isSavingField.value) {
        return
    }

    router.patch(
        route(updateRoute.name, updateRoute.parameters),
        { [field]: fieldDraft.value.trim() || null },
        {
            preserveScroll: true,
            onStart: () => {
                isSavingField.value = true
                fieldError.value = null
            },
            onFinish: () => (isSavingField.value = false),
            onSuccess: () => (editingField.value = null),
            onError: (errors) => (fieldError.value = errors[field] || ctrans('Could not save the change'))
        }
    )
}

const details = computed<DetailRow[]>(() =>
    ([
        {
            key: 'company',
            label: ctrans('Company'),
            icon: 'fal fa-building',
            value: contactCard.value?.company,
            field: 'company_name',
            href: null,
            external: false,
            copyable: true
        },
        {
            key: 'nickname',
            label: ctrans('Nickname'),
            icon: 'fal fa-tag',
            value: contactCard.value?.nickname,
            field: 'name',
            placeholder: contactCard.value?.company || contactCard.value?.contact || '',
            hint: ctrans('Leave it empty to use the company name.'),
            alwaysShown: true,
            href: null,
            external: false,
            copyable: true
        },
        {
            key: 'contact',
            label: ctrans('Contact name'),
            icon: 'fal fa-user',
            value: contactCard.value?.contact,
            field: 'contact_name',
            href: null,
            external: false,
            copyable: true
        },
        {
            key: 'email',
            label: ctrans('Email'),
            icon: 'fal fa-envelope',
            value: contactCard.value?.email,
            field: 'email',
            href: contactCard.value?.email ? `mailto:${contactCard.value.email}` : null,
            external: false,
            copyable: true
        },
        ...(contactCard.value?.extra_emails ?? []).map((email, index) => ({
            key: `extra_email_${index}`,
            label: ctrans('Other email'),
            icon: 'fal fa-envelope',
            value: email,
            href: `mailto:${email}`,
            external: false,
            copyable: true
        })),
        {
            key: 'phone',
            label: ctrans('Phone'),
            icon: 'fal fa-phone',
            value: contactCard.value?.phone,
            field: 'phone',
            href: contactCard.value?.phone ? `tel:${contactCard.value.phone}` : null,
            external: false,
            copyable: true
        },
        {
            key: 'website',
            label: ctrans('Website'),
            icon: 'fal fa-globe',
            value: contactCard.value?.website,
            field: 'contact_website',
            href: contactCard.value?.website ?? null,
            external: true,
            copyable: true
        },
        {
            key: 'created_at',
            label: ctrans('Created at'),
            icon: 'fal fa-calendar-plus',
            value: contactCard.value?.created_at
                ? useFormatTime(contactCard.value.created_at, { formatTime: 'aiku' })
                : null,
            href: null,
            external: false,
            copyable: false
        }
    ] as DetailRow[]).filter((row) => row.value || row.alwaysShown || (row.field && canEditContact.value))
)

const supplierInfo = computed(() => {
    const info = contactCard.value?.supplierInfo

    if (!info) {
        return []
    }

    return [
        {
            key: 'products_origin',
            label: ctrans('Products origin'),
            icon: 'fal fa-globe',
            value: info.products_origin
        },
        {
            key: 'minimum_order',
            label: ctrans('Minimum order value'),
            icon: 'fal fa-box-usd',
            value: info.minimum_order !== undefined && info.minimum_order !== null && contactCard.value?.currency?.code
                ? locale.currencyFormat(contactCard.value.currency.code, Number(info.minimum_order))
                : info.minimum_order
        },
        {
            key: 'next_purchase_order_reference',
            label: ctrans('Next order number'),
            icon: 'fal fa-hashtag',
            value: info.next_purchase_order_reference
        },
        {
            key: 'next_stock_delivery_reference',
            label: ctrans('Next delivery number'),
            icon: 'fal fa-hashtag',
            value: info.next_stock_delivery_reference
        }
    ].filter((row) => row.value)
})

const leadTimes = computed(() => props.data?.leadTimes)

const hasValue = (value: number | string | null | undefined) => value !== null && value !== undefined && value !== ''

const formatDays = (value: number | string | null | undefined) => (hasValue(value) ? ctrans(':days days', { days: value as number }) : null)

const leadTimeRows = computed(() => {
    const times = leadTimes.value

    if (!times) {
        return []
    }

    const preOrderLeadTime = hasValue(times.pre_order_lead_time)
        ? times.pre_order_lead_time_unit === 'weeks'
            ? ctrans(':weeks weeks', { weeks: times.pre_order_lead_time as number })
            : formatDays(times.pre_order_lead_time)
        : null

    return [
        {
            key: 'delivery_time',
            label: ctrans('Delivery time'),
            icon: 'fal fa-clock',
            value: formatDays(times.delivery_time),
            editRoute: times.edit_routes?.settings
        },
        {
            key: 'production_waiting_time',
            label: ctrans('Production time'),
            icon: 'fal fa-industry',
            value: formatDays(times.production_waiting_time),
            editRoute: times.edit_routes?.settings
        },
        {
            key: 'pre_order_lead_time',
            label: ctrans('Pre-order lead time'),
            icon: 'fal fa-hourglass-half',
            value: preOrderLeadTime,
            editRoute: times.edit_routes?.pre_orders
        }
    ]
})

const terms = computed(() => props.data?.terms)

const termRows = computed(() => {
    const value = terms.value

    if (!value) {
        return []
    }

    const preferredPortOfImport = value.preferred_port_of_import ? [{
        key: 'preferred_port_of_import',
        label: ctrans('Preferred port of import'),
        icon: 'fal fa-ship',
        value: value.preferred_port_of_import,
        muted: false,
        editRoute: value.edit_routes?.terms
    }] : []

    return [
        {
            key: 'currency',
            label: ctrans('Currency'),
            icon: 'fal fa-money-bill-wave-alt',
            value: value.currency ? `${value.currency.name} (${value.currency.code})` : null,
            muted: false,
            editRoute: value.edit_routes?.terms
        },
        {
            key: 'shipping_by',
            label: ctrans('Shipping by'),
            icon: value.shipping_by_icon ?? 'fal fa-truck-container',
            value: value.shipping_by,
            muted: false,
            editRoute: value.edit_routes?.terms
        },
        {
            key: 'incoterm',
            label: ctrans('Incoterm'),
            icon: 'fal fa-file-invoice-dollar',
            value: value.incoterm,
            muted: false,
            editRoute: value.edit_routes?.terms
        },
        ...preferredPortOfImport,
        {
            key: 'production_time',
            label: ctrans('Production time'),
            icon: 'fal fa-industry',
            value: formatDays(value.production_time_days),
            muted: false,
            editRoute: value.edit_routes?.settings
        },
        {
            key: 'deposit',
            label: ctrans('Deposit'),
            icon: 'fal fa-percent',
            value: value.deposit_is_default ? ctrans(':deposit (default)', { deposit: value.deposit }) : value.deposit,
            muted: value.deposit_is_default,
            editRoute: value.edit_routes?.terms
        },
        {
            key: 'payment_terms',
            label: ctrans('Payment terms'),
            icon: 'fal fa-file-invoice',
            value: value.payment_terms,
            muted: false,
            editRoute: value.edit_routes?.terms
        }
    ]
})

const formatHoliday = (holiday: FactoryHoliday) => {
    const from = useFormatTime(holiday.from)

    return holiday.to && holiday.to !== holiday.from ? `${from} – ${useFormatTime(holiday.to)}` : from
}
</script>

<template>
    <div class="space-y-6 px-4 py-6 md:px-6 lg:px-8">
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-900/5">
                <div class="flex items-center gap-4 border-b border-gray-900/5 bg-gray-50/80 px-6 py-5">
                    <div
                        class="flex h-14 w-14 flex-none items-center justify-center overflow-hidden rounded-full bg-gray-50 text-gray-500 ring-1 ring-gray-300"
                        :class="contactCard?.is_archived ? 'opacity-60 grayscale' : ''">
                        <ZoomableImage
                            v-if="contactCard?.photo"
                            :src="contactCard.photo"
                            :full="contactCard.photo_full"
                            :alt="title"
                            class="h-full w-full rounded-full border-0" />
                        <FontAwesomeIcon v-else icon="fal fa-person-dolly" class="text-xl" fixed-width aria-hidden="true" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="truncate text-base font-semibold" :class="contactCard?.is_archived ? 'text-gray-500' : 'text-gray-900'">{{ title }}</h2>
                            <SupplierArchivedBadge v-if="contactCard?.is_archived" :archivedAt="contactCard.archived_at" />
                            <span
                                v-if="currencyLabel"
                                v-tooltip="contactCard?.currency?.name"
                                class="inline-flex flex-none items-center rounded-md bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 ring-1 ring-inset ring-gray-500/10">
                                {{ currencyLabel }}
                            </span>
                        </div>
                        <p v-if="contactCard?.location?.length" class="mt-0.5 truncate text-sm text-gray-500">
                            <AddressLocation :data="contactCard.location" />
                        </p>
                    </div>
                </div>

                <dl v-if="details.length" class="divide-y divide-gray-900/5">
                    <div v-for="row in details" :key="row.key" class="flex items-center gap-x-4 px-6 py-3.5">
                        <dt v-tooltip="row.label" class="flex-none">
                            <span class="sr-only">{{ row.label }}</span>
                            <FontAwesomeIcon :icon="row.icon" class="text-gray-400" fixed-width aria-hidden="true" />
                        </dt>
                        <dd v-if="row.field && editingField === row.field" class="min-w-0 flex-1 text-sm">
                            <div class="flex items-center gap-x-2">
                                <InputText
                                    ref="fieldInputElement"
                                    v-model="fieldDraft"
                                    size="small"
                                    class="min-w-0 flex-1"
                                    :placeholder="row.placeholder ?? row.label"
                                    :disabled="isSavingField"
                                    @keydown.enter.prevent="saveField"
                                    @keydown.esc.prevent="cancelEditingField" />
                                <Button
                                    type="primary"
                                    size="xs"
                                    :icon="faCheck"
                                    :loading="isSavingField"
                                    v-tooltip="ctrans('Save')"
                                    @click="saveField" />
                                <Button
                                    type="tertiary"
                                    size="xs"
                                    :icon="faTimes"
                                    :disabled="isSavingField"
                                    v-tooltip="ctrans('Cancel')"
                                    @click="cancelEditingField" />
                            </div>
                            <p v-if="row.hint" class="mt-1 text-xs text-gray-400">{{ row.hint }}</p>
                            <p v-if="fieldError" class="mt-1 text-xs text-red-500">{{ fieldError }}</p>
                        </dd>
                        <template v-else>
                            <dd class="min-w-0 flex-1 text-sm">
                                <a
                                    v-if="row.href && row.value"
                                    :href="row.href"
                                    :target="row.external ? '_blank' : undefined"
                                    :rel="row.external ? 'noopener noreferrer' : undefined"
                                    class="break-all text-gray-700 hover:text-gray-900 hover:underline">
                                    {{ row.value }}
                                </a>
                                <span v-else-if="row.value" class="break-all text-gray-700">{{ row.value }}</span>
                                <span v-else class="text-gray-400">-</span>
                            </dd>
                            <CopyButton
                                v-if="row.copyable && row.value"
                                :text="row.value"
                                class="flex-none text-gray-400" />
                            <button
                                v-if="row.field && canEditContact"
                                type="button"
                                v-tooltip="ctrans('Edit') + ' ' + row.label"
                                :disabled="Boolean(editingField)"
                                class="flex-none rounded text-gray-400 hover:text-[var(--app-accent)] focus:outline-none focus:ring-2 focus:ring-[var(--app-accent)] disabled:opacity-40"
                                @click="startEditingField(row)">
                                <FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" />
                                <span class="sr-only">{{ ctrans('Edit') }} {{ row.label }}</span>
                            </button>
                        </template>
                    </div>
                </dl>
                <p v-else class="px-6 py-8 text-center text-sm text-gray-400">
                    {{ ctrans('No contact details recorded') }}
                </p>

                <SupplierRelationshipContact
                    v-if="data.relationshipContact"
                    :data="data.relationshipContact"
                    class="border-t border-gray-900/5" />

                <template v-if="supplierInfo.length">
                    <div class="border-t border-gray-900/5 bg-gray-50/80 px-6 py-3">
                        <h3 class="text-xs font-medium uppercase tracking-wide text-gray-400">
                            {{ ctrans('Supplying') }}
                        </h3>
                    </div>
                    <dl class="divide-y divide-gray-900/5">
                        <div v-for="row in supplierInfo" :key="row.key" class="flex items-center gap-x-4 px-6 py-3.5">
                            <dt v-tooltip="row.label" class="flex-none">
                                <span class="sr-only">{{ row.label }}</span>
                                <FontAwesomeIcon :icon="row.icon" class="text-gray-400" fixed-width aria-hidden="true" />
                            </dt>
                            <dd class="min-w-0 flex-1 text-sm text-gray-700">
                                <span class="text-gray-400">{{ row.label }}:</span> {{ row.value }}
                            </dd>
                        </div>
                    </dl>
                </template>
            </div>

            <div class="space-y-6">
                <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-900/5">
                    <div class="flex items-center gap-3 border-b border-gray-900/5 bg-gray-50/80 px-6 py-5">
                        <FontAwesomeIcon
                            icon="fal fa-map-marked-alt"
                            class="text-gray-400"
                            fixed-width
                            aria-hidden="true" />
                        <h2 class="text-base font-semibold text-gray-900">{{ ctrans('Address') }}</h2>
                    </div>

                    <div v-if="hasAddress" class="space-y-4 px-6 py-5 text-sm text-gray-700">
                        <div v-if="contactCard?.location?.length" class="flex items-center gap-x-3">
                            <FontAwesomeIcon
                                icon="fal fa-map-marker-alt"
                                class="text-gray-400"
                                fixed-width
                                aria-hidden="true" />
                            <AddressLocation :data="contactCard.location" />
                        </div>
                        <div
                            v-if="contactCard?.address?.formatted_address"
                            class="rounded-lg bg-gray-50 px-4 py-3 leading-relaxed ring-1 ring-inset ring-gray-900/5"
                            v-html="contactCard.address.formatted_address" />
                    </div>
                    <p v-else class="px-6 py-8 text-center text-sm text-gray-400">
                        {{ ctrans('No address recorded') }}
                    </p>
                </div>

                <div v-if="leadTimes" class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-900/5">
                    <div class="flex items-center gap-3 border-b border-gray-900/5 bg-gray-50/80 px-6 py-4">
                        <FontAwesomeIcon icon="fal fa-stopwatch" class="text-gray-400" fixed-width aria-hidden="true" />
                        <h2 class="flex-1 text-base font-semibold text-gray-900">{{ ctrans('Lead times') }}</h2>
                        <Link v-if="leadTimes.edit_routes" :href="route(leadTimes.edit_routes.settings.name, leadTimes.edit_routes.settings.parameters)">
                            <Button type="tertiary" size="xs" :label="ctrans('Edit')" icon="fal fa-pencil" />
                        </Link>
                    </div>

                    <dl class="divide-y divide-gray-900/5">
                        <div v-for="row in leadTimeRows" :key="row.key" class="group flex items-center gap-x-4 px-6 py-3">
                            <dt class="flex flex-1 items-center gap-x-4 text-sm text-gray-500">
                                <FontAwesomeIcon :icon="row.icon" class="text-gray-400" fixed-width aria-hidden="true" />
                                {{ row.label }}
                            </dt>
                            <dd class="text-sm font-medium" :class="row.value ? 'text-gray-900' : 'italic text-gray-400 font-normal'">
                                {{ row.value ?? ctrans('Not set') }}
                            </dd>
                            <Link
                                v-if="row.editRoute"
                                v-tooltip="ctrans('Edit')"
                                :href="route(row.editRoute.name, row.editRoute.parameters)"
                                class="flex-none text-gray-300 transition-colors hover:text-[var(--app-accent)] focus:text-[var(--app-accent)] group-hover:text-gray-400">
                                <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                                <span class="sr-only">{{ ctrans('Edit') }} {{ row.label }}</span>
                            </Link>
                        </div>

                        <div class="group flex items-start gap-x-4 px-6 py-3">
                            <dt class="flex flex-1 items-center gap-x-4 text-sm text-gray-500">
                                <FontAwesomeIcon icon="fal fa-calendar-times" class="text-gray-400" fixed-width aria-hidden="true" />
                                {{ ctrans('Upcoming factory holidays') }}
                            </dt>
                            <dd class="text-right text-sm">
                                <template v-if="leadTimes.factory_holidays?.length">
                                    <div v-for="(holiday, index) in leadTimes.factory_holidays" :key="index" class="font-medium text-gray-900">
                                        {{ formatHoliday(holiday) }}
                                        <span v-if="holiday.note" class="font-normal text-gray-500">· {{ holiday.note }}</span>
                                    </div>
                                </template>
                                <span v-else class="italic text-gray-400">{{ ctrans('None') }}</span>
                            </dd>
                            <Link
                                v-if="leadTimes.edit_routes"
                                v-tooltip="ctrans('Edit')"
                                :href="route(leadTimes.edit_routes.factory.name, leadTimes.edit_routes.factory.parameters)"
                                class="flex-none text-gray-300 transition-colors hover:text-[var(--app-accent)] focus:text-[var(--app-accent)] group-hover:text-gray-400">
                                <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                                <span class="sr-only">{{ ctrans('Edit') }} {{ ctrans('Factory holidays') }}</span>
                            </Link>
                        </div>
                    </dl>
                </div>
                <div v-if="terms" class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-900/5">
                    <div class="flex items-center gap-3 border-b border-gray-900/5 bg-gray-50/80 px-6 py-4">
                        <FontAwesomeIcon icon="fal fa-handshake" class="text-gray-400" fixed-width aria-hidden="true" />
                        <h2 class="flex-1 text-base font-semibold text-gray-900">{{ ctrans('Terms & Agreement') }}</h2>
                        <Link v-if="terms.edit_routes" :href="route(terms.edit_routes.terms.name, terms.edit_routes.terms.parameters)">
                            <Button type="tertiary" size="xs" :label="ctrans('Edit')" icon="fal fa-pencil" />
                        </Link>
                    </div>

                    <dl class="divide-y divide-gray-900/5">
                        <div v-for="row in termRows" :key="row.key" class="group flex items-center gap-x-4 px-6 py-3">
                            <dt class="flex flex-1 items-center gap-x-4 text-sm text-gray-500">
                                <FontAwesomeIcon :icon="row.icon" class="text-gray-400" fixed-width aria-hidden="true" />
                                {{ row.label }}
                            </dt>
                            <dd class="whitespace-pre-line text-right text-sm" :class="row.value ? (row.muted ? 'text-gray-500' : 'font-medium text-gray-900') : 'italic text-gray-400'">
                                {{ row.value ?? ctrans('Not set') }}
                            </dd>
                            <Link
                                v-if="row.editRoute"
                                v-tooltip="ctrans('Edit')"
                                :href="route(row.editRoute.name, row.editRoute.parameters)"
                                class="flex-none text-gray-300 transition-colors hover:text-[var(--app-accent)] focus:text-[var(--app-accent)] group-hover:text-gray-400">
                                <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                                <span class="sr-only">{{ ctrans('Edit') }} {{ row.label }}</span>
                            </Link>
                        </div>

                        <div class="group flex items-start gap-x-4 px-6 py-3">
                            <dt class="flex flex-none items-center gap-x-4 text-sm text-gray-500">
                                <FontAwesomeIcon icon="fal fa-sticky-note" class="text-gray-400" fixed-width aria-hidden="true" />
                                {{ ctrans('Anything else agreed') }}
                            </dt>
                            <dd class="min-w-0 flex-1 whitespace-pre-line text-right text-sm" :class="terms.note ? 'text-gray-900' : 'italic text-gray-400'">
                                {{ terms.note ?? ctrans('Nothing else') }}
                            </dd>
                            <Link
                                v-if="terms.edit_routes"
                                v-tooltip="ctrans('Edit')"
                                :href="route(terms.edit_routes.terms.name, terms.edit_routes.terms.parameters)"
                                class="flex-none text-gray-300 transition-colors hover:text-[var(--app-accent)] focus:text-[var(--app-accent)] group-hover:text-gray-400">
                                <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                                <span class="sr-only">{{ ctrans('Edit') }} {{ ctrans('Anything else agreed') }}</span>
                            </Link>
                        </div>

                        <div class="flex items-center gap-x-4 px-6 py-3">
                            <dt class="flex flex-1 items-center gap-x-4 text-sm text-gray-500">
                                <FontAwesomeIcon icon="fal fa-file-signature" class="text-gray-400" fixed-width aria-hidden="true" />
                                {{ ctrans('Supplier Agreement') }}
                            </dt>
                            <dd v-if="terms.supplier_agreement" class="text-right text-sm font-medium text-gray-900">
                                {{ ctrans('v:version signed on :date', { version: terms.supplier_agreement.version, date: useFormatTime(terms.supplier_agreement.accepted_at) }) }}
                                <div class="text-xs font-normal text-gray-500">{{ terms.supplier_agreement.accepted_by }}</div>
                            </dd>
                            <dd v-else class="text-sm italic text-gray-400">{{ ctrans('Not signed yet') }}</dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </div>
</template>
