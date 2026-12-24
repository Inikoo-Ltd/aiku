<!--
  -  Author: stewicca <stewicalf@gmail.com>
  -  Created: Thu, 13 Aug 2026, Bali, Indonesia
  -  Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { inject, ref } from "vue"
import { debounce } from "lodash-es"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { RouteParams } from "@/types/route-params"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faDotCircle } from "@fal"
import { faDotCircle as fasDotCircle, faCheckCircle } from "@fas"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import CountWarningDialog from "@/Components/Warehouse/Inventory/CountWarningDialog.vue"
import { ctrans } from "@/Composables/useTrans"
import { acceptAnyDecimalSeparator } from "@/Composables/useAnyDecimalSeparator"
import { useFormatTime } from "@/Composables/useFormatTime"
import {
    useLowStockAuditBroadcast,
    LowStockAuditedEvent,
} from "@/Composables/useLowStockAuditBroadcast"

library.add(faDotCircle, fasDotCircle, faCheckCircle)

const props = defineProps<{
    data: object
    tab?: string
    auditRoute?: routeType
}>()

const locale = inject("locale", aikuLocaleStructure)
const routeParams = route().params as RouteParams

interface LowStockAuditLocation {
    id: number
    code: string
    quantity: number
    audited_at: string | null
    is_low_stock_checked: boolean
}

interface LowStockAudit {
    id: number
    slug: string
    code: string
    name: string
    family_code: string | null
    family_slug: string | null
    stock: number
    locations: LowStockAuditLocation[]
}

function orgStockRoute(lowStockAudit: LowStockAudit) {
    return route("grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show", [
        routeParams.organisation,
        routeParams.warehouse,
        lowStockAudit.slug,
    ])
}

function familyRoute(slug: string) {
    return route("grp.org.warehouses.show.inventory.org_stock_families.show", [
        routeParams.organisation,
        routeParams.warehouse,
        slug,
    ])
}

const loadingLocations = ref<number[]>([])
const newQuantities = ref<Record<number, number | null>>({})
const auditErrors = ref<Record<number, string | null>>({})
const countWarning = ref<{ message: string; confirm: () => void } | null>(null)

// Auditing with no quantity keeps the stock as it is, auditing with one recounts it. Both
// stamp audited_at and is_low_stock_checked, so the row leaves the list either way.
function auditLocation(location: LowStockAuditLocation, quantity: number | null = null, isCountWarningConfirmed = false) {
    if (loadingLocations.value.includes(location.id)) {
        return
    }

    router[props.auditRoute?.method || "patch"](
        route(props.auditRoute?.name, { locationOrgStock: location.id }),
        quantity === null ? {} : { quantity, confirm_count_warning: isCountWarningConfirmed },
        {
            preserveScroll: true,
            onStart: () => {
                loadingLocations.value.push(location.id)
                auditErrors.value[location.id] = null
            },
            onSuccess: () => {
                countWarning.value = null
                newQuantities.value[location.id] = null
                releaseTypingLock(location)
            },
            onError: (errors) => {
                if (errors.count_warning) {
                    countWarning.value = {
                        message: errors.count_warning,
                        confirm: () => auditLocation(location, quantity, true),
                    }
                    return
                }
                countWarning.value = null
                auditErrors.value[location.id] = Object.values(errors)[0] ?? ctrans("Failed to audit the stock location")
            },
            onFinish: () => {
                loadingLocations.value = loadingLocations.value.filter((id) => id !== location.id)
            },
        }
    )
}

function reloadLowStockAudits() {
    router.reload({ only: ["lowStockAudits"] })
}

const debouncedReload = debounce(reloadLowStockAudits, 600)

const findLocation = (locationOrgStockId: number): LowStockAuditLocation | undefined =>
    ((props.data as any)?.data ?? [])
        .flatMap((row: LowStockAudit) => row.locations ?? [])
        .find((row: LowStockAuditLocation) => row.id === locationOrgStockId)

const { isLocked, isOrgStockLocked, announceLock } =
    useLowStockAuditBroadcast({
        onAudited: (event: LowStockAuditedEvent) => {
            const location = findLocation(event.location_org_stock_id)

            // Patch what is on screen straight away, then let the reload drop finished rows
            if (location) {
                location.quantity = event.quantity ?? location.quantity
                location.audited_at = event.audited_at ?? location.audited_at
                location.is_low_stock_checked =
                    event.is_low_stock_checked ?? location.is_low_stock_checked
            }

            debouncedReload()
        },
    })

const findOrgStockId = (locationOrgStockId: number): number | undefined =>
    ((props.data as any)?.data ?? []).find((row: LowStockAudit) =>
        (row.locations ?? []).some(
            (location: LowStockAuditLocation) => location.id === locationOrgStockId
        )
    )?.id

// Locked by another tab, by the audit modal being open on this SKO, or by this tab's own request
const isLocationBusy = (location: LowStockAuditLocation) => {
    const orgStockId = findOrgStockId(location.id)

    return (
        isLocked(location.id) ||
        (orgStockId !== undefined && isOrgStockLocked(orgStockId)) ||
        loadingLocations.value.includes(location.id)
    )
}

// Typing a quantity is the intent to count, so the detail view is held shut from the first
// keystroke rather than from the save. It is let go once the field is emptied or goes quiet.
const typingLocks = ref<number[]>([])

const setTypingLock = async (location: LowStockAuditLocation, isLocking: boolean) => {
    const orgStockId = findOrgStockId(location.id)

    if (orgStockId === undefined) {
        return
    }

    if (isLocking === typingLocks.value.includes(location.id)) {
        return
    }

   if (isLocking && (isLocked(location.id) || isOrgStockLocked(orgStockId))) {
        return
    }

    const granted = await announceLock({
        org_stock_id: orgStockId,
        location_org_stock_id: location.id,
        is_locked: isLocking,
        source: "list",
    })

    if (isLocking && !granted) {
        newQuantities.value[location.id] = null
        auditErrors.value[location.id] = ctrans("Location :location is already being counted", { location: location.code })

        return
    }

    typingLocks.value = isLocking
        ? [...typingLocks.value, location.id]
        : typingLocks.value.filter((id) => id !== location.id)
}

const releaseTypingLock = (location: LowStockAuditLocation) => setTypingLock(location, false)

const hasQuantity = (quantity: unknown) =>
    quantity !== null && quantity !== undefined && quantity !== ""

const onQuantityTyping = (location: LowStockAuditLocation, value: unknown) => {
    setTypingLock(location, hasQuantity(value))
}

const onQuantityBlur = (location: LowStockAuditLocation) => {
    setTypingLock(location, hasQuantity(newQuantities.value[location.id]))
}

function submitNewQuantity(location: LowStockAuditLocation) {
    const quantity = newQuantities.value[location.id]

    if (quantity === null || quantity === undefined) {
        return
    }

    auditLocation(location, Number(quantity))
}
</script>

<template>
  <div>
    <Table :resource="data" :name="tab ?? 'low_stock_audits'">
        <template #cell(code)="{ item: lowStockAudit }">
            <Link :href="orgStockRoute(lowStockAudit) as string" class="primaryLink">
                {{ lowStockAudit.code }}
            </Link>
        </template>

        <template #cell(family_code)="{ item: lowStockAudit }">
            <Link
                v-if="lowStockAudit.family_slug"
                :href="familyRoute(lowStockAudit.family_slug) as string"
                class="primaryLink"
            >
                {{ lowStockAudit.family_code }}
            </Link>
            <span v-else class="text-gray-400">-</span>
        </template>

        <template #cell(stock)="{ item: lowStockAudit }">
            <span class="tabular-nums">{{ locale.number(Number(lowStockAudit.stock)) }}</span>
        </template>

        <template #cell(locations)="{ item: lowStockAudit }">
            <div v-if="lowStockAudit.locations?.length" class="flex flex-col gap-y-1 min-w-80">
                <div
                    v-for="location in lowStockAudit.locations"
                    :key="location.id"
                    class="flex items-center gap-x-2"
                >
                    <div
                        class="w-28 truncate"
                        :class="location.is_low_stock_checked ? 'text-gray-400' : 'font-semibold text-amber-600'"
                        :title="location.code"
                    >
                        {{ location.code }}
                    </div>

                    <div class="w-16 text-right tabular-nums text-gray-500">
                        {{ locale.number(Number(location.quantity)) }}
                    </div>

                    <div
                        v-if="location.is_low_stock_checked"
                        v-tooltip="ctrans('Counted')"
                        class="w-16 text-green-600"
                    >
                        <FontAwesomeIcon icon="fas fa-check-circle" fixed-width aria-hidden="true" />
                    </div>
                    <div
                        v-else
                        v-tooltip="ctrans('This location must be counted too, even if it is empty: confirm its quantity to take the SKO off the list')"
                        class="w-16 whitespace-nowrap text-xs font-medium text-amber-600"
                    >
                        {{ ctrans("To count") }}
                    </div>

                    <div
                        v-if="isLocationBusy(location)"
                        v-tooltip="
                            loadingLocations.includes(location.id)
                                ? ctrans('Setting as audited')
                                : ctrans('Being audited somewhere else')
                        "
                        class="text-gray-400"
                    >
                        <LoadingIcon />
                    </div>

                    <div
                        v-else
                        v-tooltip="
                            location.audited_at
                                ? ctrans('Last audit :date, mark as audited again with the same stock', {
                                      date: useFormatTime(new Date(location.audited_at)),
                                  })
                                : ctrans('Mark as audited with the same stock')
                        "
                        @click="() => auditLocation(location)"
                        class="cursor-pointer text-gray-400 hover:text-green-500"
                    >
                        <FontAwesomeIcon
                            :icon="location.audited_at ? 'fas fa-dot-circle' : 'fal fa-dot-circle'"
                            fixed-width
                            aria-hidden="true"
                        />
                    </div>

                    <div class="w-28">
                        <InputNumber
                            v-model="newQuantities[location.id]"
                            v-tooltip="ctrans('Set a new stock quantity for this location')"
                            :placeholder="ctrans('New qty')"
                            :min="0"
                            :step="1"
                            :maxFractionDigits="3"
                            :disabled="isLocationBusy(location)"
                            @keypress.capture="acceptAnyDecimalSeparator"
                            @input="(event: { value: any }) => onQuantityTyping(location, event?.value)"
                            @blur="() => onQuantityBlur(location)"
                            @keyup.enter="() => submitNewQuantity(location)"
                            size="small"
                            fluid
                            inputClass="!py-0"
                        />
                    </div>

                    <Button
                        v-if="newQuantities[location.id] !== null && newQuantities[location.id] !== undefined"
                        v-tooltip="ctrans('Save the new quantity and mark as audited')"
                        :type="'save'"
                        :loading="loadingLocations.includes(location.id)"
                        :disabled="isLocationBusy(location)"
                        @click="() => submitNewQuantity(location)"
                        size="xs"
                    />
                    <span v-if="auditErrors[location.id]" class="text-xs text-red-500">{{ auditErrors[location.id] }}</span>
                </div>
            </div>
            <span v-else class="text-gray-400">-</span>
        </template>
    </Table>

    <CountWarningDialog
        :message="countWarning?.message ?? null"
        :is-saving="loadingLocations.length > 0"
        @confirm="countWarning?.confirm()"
        @cancel="countWarning = null"
    />
  </div>
</template>
