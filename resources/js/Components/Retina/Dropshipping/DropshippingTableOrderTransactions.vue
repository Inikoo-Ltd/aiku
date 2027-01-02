<script setup lang="ts">
import { inject, computed } from 'vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import NumberWithButtonSave from '@/Components/NumberWithButtonSave.vue'
import Table from '@/Components/Table/Table.vue'
import Tag from '@/Components/Tag.vue'
import { routeType } from '@/types/route'
import { Table as TableTS } from '@/types/Table'
import { Link } from '@inertiajs/vue3'
import { ctrans } from '@/Composables/useTrans'
import { useBasketLines } from '@/Composables/useBasketLines'
import Image from "@common/Components/Image.vue"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBadgePercent } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import Discount from '@/Components/Utils/Label/Discount.vue'
library.add(faBadgePercent)

type ProductRow = {
  id: number
  asset_code: string
  asset_name: string
  quantity_ordered: number
  available_quantity?: number
  product_slug?: string
  updateRoute: routeType
  deleteRoute?: routeType
}

const props = defineProps<{
  data: ProductRow[] | TableTS<ProductRow>
  tab: string
  updateRoute: routeType
  state?: string
  readonly?: boolean
}>()

const showsShopStock = computed(() => props.state === 'creating')

const layout = inject("layout", {});
const locale = inject('locale', {})
// --- Utils ---
function formatQuantity(value: any): string | number {
  if (Number.isInteger(Number(value)) && String(value).match(/^\d+(\.0+)?$/)) {
    return parseInt(value)
  }
  return parseFloat(value)
}

function productRoute(product: ProductRow) {
  switch (route().current()) {
    case 'grp.org.shops.show.crm.customers.show.orders.show':
    case 'grp.org.shops.show.ordering.orders.show':
      if (product.product_slug) {
        return route(
          'grp.org.shops.show.catalogue.products.all_products.show',
          [
            route().params['organisation'],
            route().params['shop'],
            product.product_slug,
          ]
        )
      }
      return ''
    default:
      return ''
  }
}

const { changeQuantity, removeLine, errorOf, isSaving, isRemoving, quantityFieldKey } = useBasketLines<any>(['transactions', 'box_stats', 'total_to_pay', 'balance'])

</script>

<template>
  <div>
    <Table :resource="data" :name="tab">



      <template #cell(image)="{ item }">
          <Image :src="item.image?.thumbnail" class="h-[50px] aspect-square" />
      </template>

      <!-- Column: Code -->
      <template #cell(asset_code)="{ item }">
        <Link v-if="productRoute(item)" :href="productRoute(item)" class="primaryLink">
          {{ item.asset_code }}
        </Link>

        <div v-else>
          {{ item.asset_code }}
        </div>
      </template>

      <!-- Column: Name / Stock -->
      <template #cell(asset_name)="{ item }">
        <div>
          <div xclass="item.offers_data ? 'text-pink-600' : ''">{{ item.asset_name }}</div>
          <div v-if="showsShopStock && item.available_quantity !== undefined && item.available_quantity < 1">
            <Tag :label="ctrans('Out of stock')" no-hover-color :theme="7" size="xxs" />
          </div>
          <div v-else-if="showsShopStock" class="text-gray-500 italic text-xs">
            {{ ctrans("Stock: :quantity available", { quantity: locale.number(item.available_quantity || 0) }) }}
          </div>
          
            <Discount v-if="Object.keys(item.offers_data || {})?.length" :offers_data="item.offers_data" />
        </div>
      </template>

      <!-- Column: Quantity Ordered -->
      <template #cell(quantity_ordered)="{ item }">
        <div class="flex items-center justify-end gap-2" v-tooltip="props.state == 'dispatched' && (item.quantity_dispatched < item.quantity_ordered) ? ctrans(':_order items ordered; :_dispatched items shipped', {_order: formatQuantity(item.quantity_ordered), _dispatched: formatQuantity(item.quantity_dispatched)}) : ''">
          <div v-if="state === 'creating'" class="w-fit">
            <NumberWithButtonSave :key="quantityFieldKey(item)" :modelValue="item.quantity_ordered" :routeSubmit="item.updateRoute"
              :bindToTarget="{ min: 0 }" isWithRefreshModel keySubmit="quantity_ordered"
              :isLoading="isSaving(item)" :readonly="readonly"
              @update:modelValue="(value: number) => changeQuantity(item, value)" noUndoButton
              noSaveButton />
            <p v-if="errorOf(item)" role="alert" class="mt-1 w-0 min-w-full text-right whitespace-normal text-xs text-red-500">{{ errorOf(item) }}</p>
          </div>

          <!-- Read-only display -->
          <div v-else>
            <span v-if="props.state == 'dispatched' && (item.quantity_dispatched < item.quantity_ordered)">
              <span class="text-red-500">
                {{ formatQuantity(item.quantity_dispatched) }} <br>
              </span>
              <span class="line-through">
                {{ formatQuantity(item.quantity_ordered) }}
              </span>
            </span>
            <span v-else>
              {{ formatQuantity(item.quantity_ordered) }}
            </span>
          </div>
        </div>
      </template>

      <template #cell(net_amount)="{ item }">
        <div class="flex justify-end" v-tooltip="props.state == 'dispatched' && (item.quantity_dispatched < item.quantity_ordered) ? ctrans('Order has been modified, price has been adjusted') : ''">
          <div>
              <p class="" :class="item.gross_amount != item.net_amount ? 'text-green-500' : ''"> 
                  <span v-if="props.state == 'dispatched' && (item.quantity_dispatched < item.quantity_ordered)" class="no-underline text-red-500">
                    {{ locale.currencyFormat(item.currency_code, item.price * item.quantity_dispatched) }} 
                    <br>
                  </span>
                  <span v-if="item.gross_amount != item.net_amount" class="text-gray-500 line-through mr-1 opacity-70" :class="props.state == 'dispatched' && (item.quantity_dispatched < item.quantity_ordered) ? 'line-through' : ''">
                    {{ locale.currencyFormat(item.currency_code, item.gross_amount) }}
                  </span>
                  <span v-else :class="props.state == 'dispatched' && (item.quantity_dispatched < item.quantity_ordered) ? 'line-through' : ''">
                    {{ locale.currencyFormat(item.currency_code || '', item.net_amount) }}
                  </span>
              </p>
          </div>
        </div>
      </template>

      <!-- Column: Actions -->
      <template #cell(actions)="{ item }">
        <div class="flex gap-2 items-center">
          <!-- Delete / Unselect -->
          <Button v-if="!readonly && state === 'creating'" :tooltip="ctrans('Unselect this product')" icon="fal fa-times" type="negative" size="xs"
              :loading="isRemoving(item)" @click="removeLine(item)" />
        </div>
      </template>

    </Table>
  </div>
</template>
