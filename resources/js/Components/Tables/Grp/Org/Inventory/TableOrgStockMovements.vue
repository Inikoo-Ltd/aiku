<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 24 Mar 2024 21:09:00 Malaysia Time, Mexico City, Mexico
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import Table from "@/Components/Table/Table.vue";
import { Stock } from "@/types/stock";
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { faArrowDown, faArrowUp, faBoxFull, faClipboardCheck, faDumpster, faHandsHelping, faHorizontalRule, faInboxIn, faIndustry, faInboxOut, faInfoCircle, faMapSigns, faPersonCarry, faQuestionCircle, faRampLoading, faShippingFast, faTilde, faTruckLoading } from "@fal";
import { FontAwesomeIcon, FontAwesomeLayers } from "@fortawesome/vue-fontawesome";
import { ctrans } from "@/Composables/useTrans";
import { library } from "@fortawesome/fontawesome-svg-core";
import Icon from "@/Components/Icon.vue";
import FractionDisplay from "@/Components/DataDisplay/FractionDisplay.vue";
import { faNoteSticky } from "@fortawesome/free-solid-svg-icons";
import { ref, inject } from 'vue';
import Dialog from "@/Components/Utils/Dialog.vue";
import { useBasicColor } from "@/Composables/useColors";
import { faTimes } from "@far";
import { useFormatTime } from "@/Composables/useFormatTime";
import { useLocaleStore } from "@/Stores/locale";
import { faExclamationTriangle } from "@fas";


const locale = inject("locale", aikuLocaleStructure)
const localeStore = useLocaleStore()

const countWarningTooltip = (countWarning: { current_stock: number, new_count: number, value_change: number, currency: string, largest_purchase: number, monthly_usage: number, confirmed_by_user_id: number | null }) => [
  countWarning.confirmed_by_user_id
    ? ctrans("Implausible count: the user saw the warning and confirmed")
    : ctrans("Implausible count saved without a warning"),
  ctrans("Current stock: :quantity", { quantity: countWarning.current_stock }),
  ctrans("New count: :quantity", { quantity: countWarning.new_count }),
  ctrans("Change in value: :amount", { amount: localeStore.currencyFormat(countWarning.currency, countWarning.value_change) }),
  ctrans("Largest purchase ever: :quantity", { quantity: countWarning.largest_purchase }),
  ctrans("Typical monthly usage: :quantity", { quantity: countWarning.monthly_usage }),
].join(" · ")
const screenType = inject('screenType', ref('desktop'))

library.add(faArrowDown, faArrowUp, 
  faTilde,
  faDumpster,
  faInfoCircle,
  faHandsHelping,
  faPersonCarry,
  faQuestionCircle
)

defineProps<{
  data: object
  tab?: string
}>();


function stockRoute(stock: Stock) {


  switch (route().current()) {
    case "grp.org.warehouses.show.inventory.org_stock_families.show":
      return route(
        "grp.org.warehouses.show.inventory.org_stock_families.show.org_stocks.show",
        [
          route().params["organisation"],
          route().params["warehouse"],
          route().params["orgStockFamily"],
          stock.slug
        ]);
    case "grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.index":
      return route(
        "grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.show",
        [
          route().params["organisation"],
          route().params["warehouse"],
          stock.slug
        ]);
    case "grp.overview.inventory.org-stocks.index":
      return route(
        "grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.show",
        [
          stock.organisation_slug,
          stock.warehouse_slug,
          stock.slug
        ]);
    case "grp.org.warehouses.show.inventory.org_stocks.index":
      return route(
        "grp.org.warehouses.show.inventory.org_stocks.show",
        [
          route().params["organisation"],
          route().params["warehouse"],
          stock.slug
        ]);
    default:
        return null
  }
}

const locationRoute = (orgStockMovement, extraData = {}) => {
  return route('grp.org.warehouses.show.infrastructure.locations.show', {
    organisation: orgStockMovement.organisation_slug,
    warehouse: orgStockMovement.warehouse_slug,
    location: orgStockMovement.location_slug,
    ...extraData
  })
}

function parentRoute(orgStockMovement) {
    return route("grp.majordomo.redirect_org_stock_movement_parent", [orgStockMovement.id])
}

const isNoteModalOpen = ref(false);
const selectedMovement = ref<{}|null>(null)

function noteBgColor(movement) {
  let colorBg = '#ffe975';
  let colorText = 'var(--tone-ink-body, rgb(55, 65, 81))';

  if (movement?.type == 'audit') {
    colorBg = '#9bcefa'
  }

  return {
    'background-color': colorBg,
    'color': colorText
  }
}

function noteColor(movement) {
  let borderColor = '#ffd700';

  if (movement?.type == 'audit') {
    borderColor = '#67a5db'
  }

  return borderColor
}

</script>

<template>

  <Table :resource="data" :name="tab" class="mt-5">
    <template #cell(user)="{ item: orgStockMovement }">
      <span :class="orgStockMovement.user?.contact_name ? '' : ''" v-tooltip="orgStockMovement.user?.contact_name">
        {{ orgStockMovement.user ? `${orgStockMovement.user?.username}` : 'System' }}
      </span>
    </template>

    <template #cell(type)="{ item: orgStockMovement }">
      <span v-if="orgStockMovement.parent_reference">
        <Link
          v-tooltip="orgStockMovement.type_label"
          class="primaryLink !px-2 !py-1 !border !rounded-md !border-yellow-300 font-semibold"
          :href="parentRoute(orgStockMovement)"
        >
          <FontAwesomeLayers
            class="mr-1"
          >
            <FontAwesomeIcon
              :icon="orgStockMovement.parent_type == 'DeliveryNote' ? faTruckLoading : (
                  orgStockMovement.parent_type == 'ReturnDeliveryNote' ? faRampLoading :
                  orgStockMovement.parent_type == 'JobOrder' ? faIndustry :
                  faShippingFast
              )" fixed-width
            />
            <FontAwesomeIcon
              v-if="orgStockMovement.type == 'cancel-return-picked' || orgStockMovement.type == 'cancel-picked' || orgStockMovement.type == 'cancel-purchase'"
              :icon="faHorizontalRule"
              class="rotate-[45deg] text-red-500 text-md" fixed-width
            />
          </FontAwesomeLayers>
          {{ orgStockMovement.parent_reference }}
        </Link>
      </span>
      <span v-else-if="orgStockMovement.is_migration_point" v-tooltip="ctrans('Anchor point. From where data is migrated from Aurora')">
        {{ ctrans('Migration Point') }}
        <FontAwesomeIcon
          :icon="faMapSigns"
          class="text-blue-500 ml-1" fixed-width
        />
      </span>
      <span v-else>
        {{ orgStockMovement.type_label }}
      </span>
    </template>

    <template #cell(reason)="{ item: orgStockMovement }">
      <div class="flex justify-between">
        <span class="flex items-center gap-1">
          {{ orgStockMovement.reason_label }}
          <FontAwesomeIcon
            v-if="orgStockMovement.count_warning"
            v-tooltip="countWarningTooltip(orgStockMovement.count_warning)"
            :icon="faExclamationTriangle"
            class="text-amber-500"
            fixed-width
          />
        </span>
        <FontAwesomeIcon
          v-if="orgStockMovement.note"
          v-tooltip="ctrans('View Note')"
          :icon="faNoteSticky"
          class="my-auto hover:text-yellow-300 transition cursor-pointer text-lg"
          :style="{
            color: noteColor(orgStockMovement)
          }"
          @click="() => {
            selectedMovement = orgStockMovement
            isNoteModalOpen = true
          }" fixed-width
        />
      </div>
    </template>

    <template #cell(location_code)="{ item: orgStockMovement }">
      <div class="flex flex-wrap gap-2 justify-between">
        <Link class="primaryLink" :href="locationRoute(orgStockMovement)">
          {{ orgStockMovement.location_code }}
        </Link>
        <Link class="my-auto" :href="locationRoute(orgStockMovement, {tab: 'stock_movements'})">
          <span v-if="orgStockMovement.type == 'disassociate' || orgStockMovement.type == 'associate'">
          </span>
          <span v-else-if="orgStockMovement.flow == 'audit'" class="my-auto ml-auto px-2 py-[0.125rem] border rounded-md border-blue-300 text-blue-500 bg-blue-100" v-tooltip="ctrans('Audited quantity under this location')">
            <FontAwesomeIcon
              :icon="faBoxFull" fixed-width
            />
            <FractionDisplay v-if="orgStockMovement.audited_quantity_fractional" :fractionData="orgStockMovement.audited_quantity_fractional" class="ml-1"/>
            <span v-else>
              {{ orgStockMovement.audited_quantity ?? 0 }}
            </span>
          </span>
          <span v-else class="my-auto ml-auto px-2 py-[0.125rem] border rounded-md border-gray-400" v-tooltip="ctrans('Running quantity under this location')">
            <FontAwesomeIcon
              :icon="faBoxFull" fixed-width
            />
            <FractionDisplay v-if="orgStockMovement.running_quantity_fractional" :fractionData="orgStockMovement.running_quantity_fractional" class="ml-1"/>
            <span v-else>
              {{ orgStockMovement.running_quantity || '-' }}
            </span>
          </span>
        </Link>
      </div>
    </template>

    <template #cell(class)="{item}">
      <Icon
        :data="item.class_icon"
      />
    </template>

    <template #cell(flow)="{ item: orgStockMovement }">
      <FontAwesomeIcon v-if="orgStockMovement.flow == 'in'" v-tooltip="ctrans('Stock Coming In')" :icon="faInboxIn" class="text-green-500" fixed-width/>
      <FontAwesomeIcon v-else-if="orgStockMovement.flow == 'out'" v-tooltip="ctrans('Stock Coming Out')" :icon="faInboxOut" class="text-red-500" fixed-width/>
      <FontAwesomeIcon v-else-if="orgStockMovement.flow == 'audit'" v-tooltip="ctrans('Stock Audited')" :icon="faClipboardCheck" class="text-gray-500" fixed-width/>
    </template>

    <template #cell(running_value)="{ item: orgStockMovement }">
      <span class="tabular-nums">{{ orgStockMovement.running_value != null ? locale.currencyFormat(orgStockMovement.currency_code, orgStockMovement.running_value) : '-' }}</span>
    </template>

    <template #cell(quantity)="{ item: orgStockMovement }">
      <span v-if="Number(orgStockMovement.quantity) != 0" :class="orgStockMovement.is_negative ? 'text-red-500' : 'text-green-600'" class="tabular-nums justify-self-end inline-flex items-center gap-0.5">
        <FractionDisplay v-if="orgStockMovement.quantity_fractional" :fractionData="orgStockMovement.quantity_fractional" :showPlus="Number(orgStockMovement.quantity) > 0"/>
        <span v-else>
          {{ orgStockMovement.quantity ?? 0 }}
        </span>
        <FontAwesomeIcon :icon="orgStockMovement.is_negative ? faArrowDown : faArrowUp" class="text-[10px] opacity-70" fixed-width aria-hidden="true" />
      </span>
      <span v-else>
      </span>
    </template>

    <template #cell(running_quantity_location)="{ item: orgStockMovement }">
      <span v-if="orgStockMovement.type == 'disassociate' || orgStockMovement.type == 'associate'">
      </span>
      <span v-else-if="orgStockMovement.flow == 'audit'" class="my-auto ml-auto px-2 py-[0.125rem] border rounded-md border-blue-300 text-blue-500 bg-blue-100" v-tooltip="ctrans('Audited quantity under this location')">
        <FontAwesomeIcon
          :icon="faBoxFull" fixed-width
        />
        <FractionDisplay v-if="orgStockMovement.audited_quantity_fractional" :fractionData="orgStockMovement.audited_quantity_fractional" class="ml-1"/>
        <span v-else>
          {{ orgStockMovement.audited_quantity ?? 0 }}
        </span>
      </span>
      <span v-else class="my-auto ml-auto px-2 py-[0.125rem] border rounded-md border-gray-400" v-tooltip="ctrans('Running quantity under this location')">
        <FontAwesomeIcon
          :icon="faBoxFull" fixed-width
        />
        <FractionDisplay v-if="orgStockMovement.running_quantity_fractional" :fractionData="orgStockMovement.running_quantity_fractional" class="ml-1"/>
        <span v-else>
          {{ orgStockMovement.running_quantity || '-' }}
        </span>
      </span>
    </template>

    <template #cell(running_quantity_org_stock)="{ item: orgStockMovement }">
      <span
        :class="[
            orgStockMovement.flow == 'audit'
            ? 'text-blue-500'
            : ''
        ]">
        <FractionDisplay v-if="orgStockMovement.running_quantity_org_stock_fractional" :fractionData="orgStockMovement.running_quantity_org_stock_fractional"/>
        <span v-else>
          {{ orgStockMovement.running_quantity_org_stock || '-' }}
        </span>
      </span>
    </template>
  </Table>

  <Dialog
    v-model:visible="isNoteModalOpen"
    modal
    :style="{
      width: '30vw',
      overflow:'hidden',
      'border-width': '1px',
      'border-style': 'solid',
      'border-color': noteColor(selectedMovement)
    }"
    :dismissableMask="screenType === 'desktop'"
    :closeOnEscape="true"
    :breakpoints="{
      '1360px': '60vw',
      '1200px': '75vw',
      '992px': '80vw',
      '768px': '90vw',
      '576px': '95vw'
    }"
  >
    <template #container>
      <div
        class="py-2 px-1"
        :style="noteBgColor(selectedMovement)"
      >
        <div class="top-0 left-0 w-full flex gap-x-1 lg:pr-0 justify-between h-full">
          <div class="flex flex-row w-full text-md font-semibold truncate gap-x-2 text-center py-0.5 pl-3 pr-3" style="">
            <FontAwesomeIcon
              :icon="faNoteSticky"
              class="my-auto" fixed-width
            />
            <span
              class="align-middle"
              style="color: var(--tone-ink-body, rgb(55, 65, 81));"
            >
              {{ ctrans('Movement Note') }}
              <span class="my-auto ml-2 px-2 py-[0.125rem] border rounded-md border-blue-300 text-blue-500 bg-blue-100 text-xs">
                {{ selectedMovement.location_code }}
                <FontAwesomeIcon
                  :icon="faBoxFull" fixed-width
                />
                <FractionDisplay v-if="selectedMovement.running_quantity_fractional" :fractionData="selectedMovement.running_quantity_fractional" class="ml-1"/>
                <span v-else>
                  {{ selectedMovement.running_quantity || '-' }}
                </span>
              </span>
            </span>

          </div>
          <div class="mr-2 text-lg my-auto">
            <FontAwesomeIcon
              :icon="faTimes"
              class="cursor-pointer"
              @click="() => isNoteModalOpen = false" fixed-width
            />
          </div>
        </div>
      </div>
      <div class="w-full grid grid-cols-3">
        <div class="grid text-xs py-1 px-3 border border-grey-700">
          <div class="font-semibold">
            {{ ctrans('Type') }}:
          </div>
          <span class="my-auto">
            {{ selectedMovement.type_label }}
          </span>
        </div>
        <div class="grid text-xs py-1 px-3 border border-grey-700">
          <span class="font-semibold">
            {{ ctrans('Reason') }}:
          </span>
          <span class="my-auto">
            {{ selectedMovement.reason_label }}
          </span>
        </div>
        <div class="grid text-xs py-1 px-3 border border-grey-700">
          <span class="font-semibold">
            {{ ctrans('User') }}:
          </span>
          <span class="my-auto">
            {{ selectedMovement.user?.contact_name ?? ctrans('System') }}
          </span>
        </div>
      </div>
      <p class="h-full w-full max-h-32 mx-auto px-4 py-3 text-sm break-words">
        {{ selectedMovement?.note }}
      </p>
      <div class="w-full text-right px-3 text-xs pt-3 pb-2">
        {{ useFormatTime(selectedMovement.date, { formatTime: 'hms' }) }}
      </div>
    </template>
  </Dialog>
</template>
