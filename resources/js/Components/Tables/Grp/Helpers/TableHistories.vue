<script setup lang="ts">
import Table from '@/Components/Table/Table.vue';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useLayoutStore } from "@/Stores/retinaLayout";
import { faPlus, faMinus } from "@fas";
import { library } from "@fortawesome/fontawesome-svg-core";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import { faArrowRight, faPlusCircle, faPenSquare, faTrashAlt, faUndo, faExchange, faRocketLaunch, faLink, faUnlink } from '@fal';
import { ctrans } from '@/Composables/useTrans';
import { useFormatTime } from '@/Composables/useFormatTime';
import Modal from '@/Components/Utils/Modal.vue';

library.add(faPlus, faMinus, faArrowRight);

const eventIcons: Record<string, any> = {
    created: faPlusCircle,
    deleted: faTrashAlt,
    restored: faUndo,
    migration: faExchange,
    published: faRocketLaunch,
    chat_linked: faLink,
    chat_unlinked: faUnlink,
};

const describeAgent = (userAgent?: string): string => {
    if (!userAgent) return '';
    const browser =
        userAgent.includes('Edg/') ? 'Edge' :
        userAgent.includes('Firefox/') ? 'Firefox' :
        userAgent.includes('Chrome/') ? 'Chrome' :
        userAgent.includes('Safari/') ? 'Safari' : '';
    const os =
        userAgent.includes('Mac OS X') ? 'macOS' :
        userAgent.includes('Windows') ? 'Windows' :
        userAgent.includes('Android') ? 'Android' :
        userAgent.includes('iPhone') || userAgent.includes('iPad') ? 'iOS' :
        userAgent.includes('Linux') ? 'Linux' : '';
    return [browser, os].filter(Boolean).join(' · ');
};

const detailHistory = ref<any>(null);
const isStaffApp = !String(route().current() ?? '').startsWith('retina.');

const props = defineProps<{
    data?: object,
    tab?: string,
    historyScopeToggle?: boolean
    /** Grp Order and Delivery Note pages only: below lg the table keeps a minimum width and scrolls sideways with arrows instead of squashing. Off by default so Retina history tabs keep their layout. */
    scrollOnMobile?: boolean
}>()

const layout = useLayoutStore()

const historyScope = ref<'self' | 'all'>(
    new URLSearchParams(window.location.search).get('history_scope') === 'all' ? 'all' : 'self'
)

const setHistoryScope = (scope: 'self' | 'all') => {
    if (historyScope.value === scope) {
        return
    }
    historyScope.value = scope
    router.reload({
        data: { history_scope: scope === 'all' ? 'all' : undefined },
        only: [props.tab ?? 'history'],
    })
}

const getKeys = (oldValues: any, newValues: any): string[] => {
  const keys = new Set([
    ...Object.keys(newValues || {}),
    ...Object.keys(oldValues || {}),
  ]);
  return Array.from(keys);
};

const getChangedKeys = (oldValues: any, newValues: any): string[] => {
  return getKeys(oldValues, newValues).filter(key => oldValues[key] !== newValues[key]);
};

const fieldLabels: Record<string, string> = {
  can_use_verba_ai: ctrans("Can ask Aiku in Verba without an AI assistant of their own"),
  can_use_mcp: ctrans("Can connect AI assistant"),
  can_use_mcp_sql: ctrans("Super intelligence"),
  can_use_mcp_discontinue: ctrans("Can discontinue SKOs"),
  can_use_mcp_goods: ctrans("Can edit trade units"),
  can_use_mcp_prices: ctrans("Can change master prices"),
  can_use_mcp_web: ctrans("Can change product families"),
  can_use_mcp_webpages: ctrans("Can edit webpages"),
  can_use_mcp_redirects: ctrans("Can change redirects"),
  can_use_mcp_offers: ctrans("Can change offers"),
  can_use_mcp_mailshots: ctrans("Can write newsletters and marketing emails"),
  can_use_mcp_mailshot_schedule: ctrans("Can schedule newsletters and marketing emails"),
  can_use_mcp_procurement: ctrans("Can add to the manufacturing hub shopping list"),
  can_use_mcp_place_orders: ctrans("Can place orders to the manufacturing hub, partners and suppliers"),
  can_use_mcp_costing: ctrans("Can save stock delivery costs"),
  can_use_mcp_locations: ctrans("Can put SKOs on locations"),
  can_use_mcp_production: ctrans("Can set up artefacts, raw materials and recipes"),
  can_use_mcp_customer_service: ctrans("Can serve customers"),
  can_use_mcp_settings: ctrans("Can change who gets Ask CRM and Ask warehouse questions"),
  can_use_mcp_verba_as_me: ctrans("Can message colleagues in Verba as them"),
};

const formatKey = (key: string): string => {
  if (fieldLabels[key]) {
    return fieldLabels[key];
  }

  return key
    .split('.')
    .map(segment => segment
      .replace(/_/g, ' ')
      .replace(/\b\w/g, char => char.toUpperCase()))
    .join(' › ');
};

const stripAuroraMarkup = (value: string) => {
  const el = document.createElement('div')
  el.innerHTML = value
  return (el.textContent || '').replace(/\s+/g, ' ').trim()
}

const formatValue = (value: any, key?: string) => {
  if (typeof value === 'string' && /<[a-z/][^>]*>/i.test(value)) {
    value = stripAuroraMarkup(value)
  }

  if (typeof value === 'boolean') {
    return value ? ctrans('Active') : ctrans('Inactive');
  }

  if (Array.isArray(value)) {
    return value.map(item => item && typeof item === 'object'
      ? Object.entries(item).map(([itemKey, itemValue]) => `${formatKey(itemKey)}: ${itemValue ?? ''}`).join(' ')
      : item).join(', ');
  }

  if (value === null || value === undefined || value === '') {
    return value;
  }

  const numericValue = typeof value === 'number'
    ? value
    : (typeof value === 'string' && /^-?\d+(?:\.\d+)?$/.test(value.trim()) ? Number(value) : null);

  if (numericValue !== null && Number.isFinite(numericValue)) {
    const fieldKey = (key || '').toLowerCase();
    const isAmountLikeField = fieldKey.includes('amount')
      || fieldKey.includes('exchange')
      || fieldKey.includes('commission')
      || fieldKey.includes('margin');

    if (isAmountLikeField) {
      return numericValue.toFixed(2);
    }

    if (!Number.isInteger(numericValue) && String(value).includes('.')) {
      return Number(numericValue.toFixed(6)).toString();
    }
  }

  return value;
};

const hasValue = (value: any): boolean => {
  return value !== null && value !== undefined && value !== '' && !(Array.isArray(value) && value.length === 0);
};

const expandedRows = ref<String[]>([]);

const clickExpand = (id: string) => {
    if (id) {
        if (expandedRows.value.includes(id)) {
            expandedRows.value = expandedRows.value.filter((item) => item != id);
        } else {
            expandedRows.value.push(id);
        }
    }
}

const getTradeUnitHistory = (oldData, newData) => {
    const modified = [];
    const added = [];
    const removed = [];

    const keys = new Set([
        ...Object.keys(oldData ?? {}),
        ...Object.keys(newData ?? {}),
    ]);

    for (const key of keys) {
        const oldValue = oldData?.[key];
        const newValue = newData?.[key];

        if (oldValue === undefined) {
            added.push({ key, old: newValue });
        } else if (newValue === undefined) {
            removed.push({ key, new: oldValue });
        } else if (JSON.stringify(oldValue) !== JSON.stringify(newValue)) {
            modified.push({
                key,
                old: oldValue,
                new: newValue,
            });
        }
    }

    return { modified, added, removed };
}

</script>

<template>
    <div v-if="historyScopeToggle" class="flex items-center gap-1 px-4 pt-4">
        <button
            type="button"
            class="rounded-full border px-2.5 py-0.5 text-xs"
            :class="historyScope === 'self' ? 'border-gray-700 bg-gray-700 text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
            @click="setHistoryScope('self')"
        >
            {{ ctrans('This family only') }}
        </button>
        <button
            type="button"
            class="rounded-full border px-2.5 py-0.5 text-xs"
            :class="historyScope === 'all' ? 'border-gray-700 bg-gray-700 text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
            @click="setHistoryScope('all')"
        >
            {{ ctrans('Family and everything under it') }}
        </button>
    </div>

    <Table v-if="data" :resource="data" class="mt-5" :name="tab" :tableClass="scrollOnMobile ? 'max-md:min-w-[max(100%,40rem)]' : ''" :withScrollArrows="scrollOnMobile">
        <template #cell(record)="{ item: history }">
            <span class="block max-w-[14rem] break-words text-xs text-gray-600">{{ history.record }}</span>
        </template>

        <template #cell(datetime)="{ item: history }">
            <span class="whitespace-nowrap">
                <FontAwesomeIcon
                    :icon="eventIcons[history.event] ?? faPenSquare"
                    v-tooltip="history.event?.replace(/_/g, ' ')"
                    class="text-gray-400 mr-2"
                    fixed-width
                    aria-hidden="true"
                />
                <span v-tooltip="useFormatTime(history.datetime, { formatTime: 'hms' })">{{ useFormatTime(history.datetime, { formatTime: 'short-datetime' }) }}</span>
            </span>
        </template>

        <template #cell(user_name)="{ item: history }">
            <button type="button" @click="detailHistory = history" v-tooltip="ctrans('Details')" class="whitespace-nowrap cursor-pointer hover:underline">
                {{ history.user_name }}
            </button>
        </template>

        <template #cell(values)="{ item: history }">
            <!-- Only display the values column if the event is not "migration" -->
             <div class="flex">
                <div
                    v-if="history.event !== 'migration'"
                    class="min-w-0 space-y-2 overflow-y-auto grid flex-auto transition-all ease-in-out duration-700"
                    :class="history.id && expandedRows.includes(history.id) ? 'max-h-[999px]' : 'max-h-[100px]'"
                    style="scrollbar-width:none"
                >
                    <div
                        v-if="history.event == 'update_trade_units'"
                        :key="history.id"
                        class="grid space-x-2 text-sm"
                    >
                        <div
                            v-for="(audit, key) in getTradeUnitHistory(history.old_values, history.new_values)"
                            :class="[
                                !audit.length ? 'hidden': 'mb-1'
                            ]"
                            class="!mx-0"
                        >
                            <span class="font-semibold">
                                {{ key.charAt(0).toUpperCase() + key.slice(1) }}:
                            </span>
                            <div
                                class="flex flex-col gap-2 border rounded-md px-2 py-1 w-[75%] mb-1"
                                :class="{
                                    'bg-blue-100 border-blue-400': key == 'modified',
                                    'bg-red-100 border-red-400': key == 'removed',
                                    'bg-green-100 border-green-400': key == 'added',
                                }"
                            >
                                <div
                                    v-for="(item, key2) in audit"
                                    :key="key2"
                                    class="flex items-center space-x-2 text-xs"
                                >
                                    <span class="font-semibold">
                                        <span>
                                            {{ key == 'modified' ? '~' : (key == 'added'  ? '+' : '-') }}
                                        </span>
                                        {{ item.key }}:
                                    </span>
                                    <span>
                                        <span v-if="item.old">
                                            {{ item.old }}
                                        </span>
                                        <span v-if="item.old && item.new" class="px-1">
                                            <FontAwesomeIcon :icon="faArrowRight" fixed-width aria-hidden="true" size="xs" />
                                        </span>
                                        <span v-if="item.new">
                                            {{ item.new }}
                                        </span>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div
                        v-else-if="history.event == 'shipper_lock_override'"
                        class="text-sm space-y-1"
                    >
                        <div class="flex items-center space-x-2">
                            <span class="font-bold text-gray-700">{{ ctrans("Shipper") }}:</span>
                            <span class="text-gray-600">{{ history.old_values?.shipper }}</span>
                            <FontAwesomeIcon :icon="faArrowRight" fixed-width aria-hidden="true" size="xs" />
                            <span class="text-gray-800 font-semibold">{{ history.new_values?.shipper }}</span>
                        </div>
                        <div class="text-xs text-gray-500 italic">
                            {{ history.old_values?.locked_by == 'customer'
                                ? ctrans("Overrode the shipper chosen by the customer")
                                : ctrans("Overrode the lock set by the shipping rules for :scope", { scope: history.old_values?.locked_scope ?? '' }) }}
                        </div>
                    </div>
                    <div
                        v-else
                        class="grid grid-cols-[minmax(9rem,max-content)_minmax(0,1fr)] gap-x-6 gap-y-0.5 items-baseline w-full"
                        :class="getChangedKeys(history.old_values, history.new_values).length > 1 ? 'text-xs' : 'text-sm'"
                    >
                        <span class="pb-1 mb-0.5 border-b border-gray-200 text-[11px] font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Key") }}</span>
                        <span class="pb-1 mb-0.5 border-b border-gray-200 text-[11px] font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Changed") }}</span>
                        <template
                            v-for="key in getChangedKeys(history.old_values, history.new_values)"
                            :key="key"
                        >
                            <span class="text-xs text-gray-500 text-left whitespace-nowrap">{{ formatKey(key) }}</span>
                            <span class="text-gray-700 break-words">
                                <template v-if="hasValue(history.old_values[key])">
                                    <span
                                        class="text-gray-400"
                                        :class="{ 'line-through decoration-gray-300': hasValue(history.new_values[key]) }"
                                    >{{ formatValue(history.old_values[key], key) }}</span>
                                    <FontAwesomeIcon v-if="hasValue(history.new_values[key])" :icon="faArrowRight" fixed-width aria-hidden="true" size="xs" class="text-gray-300 mx-1.5" />
                                </template>
                                <span v-if="hasValue(history.new_values[key])">{{ formatValue(history.new_values[key], key) }}</span>
                                <span v-else class="text-gray-400 italic">{{ ctrans("cleared") }}</span>
                            </span>
                        </template>
                    </div>
                    <div v-if="history.comments" class="text-xs text-gray-500 italic">
                        {{ history.comments }}
                    </div>
                </div>
                <div
                    v-if="
                        history.event == 'update_trade_units' ?
                        (getChangedKeys(history.old_values, history.new_values).length ?? 0) > 2
                        : (getChangedKeys(history.old_values, history.new_values).length ?? 0) > 4
                    "
                    @click="clickExpand(history.id)"
                    class="flex flex-none w-[50px] my-auto cursor-pointer justify-center"
                >
                    <span
                        class="flex size-[30px] shrink-0 items-center justify-center rounded-full hover:opacity-85"
                        :style="{
                            background: layout?.app?.theme[0],
                            color: layout?.app?.theme[1],
                        }"
                    >
                        <FontAwesomeIcon
                            :icon="history.id && expandedRows.includes(history.id) ? faMinus : faPlus"
                            class="transition-all ease-out duration-700" fixed-width
                        />
                    </span>
                </div>
             </div>
        </template>
    </Table>

    <Modal :isOpen="!!detailHistory" @onClose="detailHistory = null" width="w-full max-w-md">
        <div v-if="detailHistory" class="text-sm">
            <div class="text-base mb-4">{{ ctrans("Change details") }}</div>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                <dt class="text-gray-400 text-right">{{ ctrans("User") }}</dt>
                <dd>{{ detailHistory.user_name }}</dd>
                <dt class="text-gray-400 text-right">{{ ctrans("Date") }}</dt>
                <dd>{{ useFormatTime(detailHistory.datetime, { formatTime: 'hms' }) }}</dd>
                <dt class="text-gray-400 text-right">{{ ctrans("Action") }}</dt>
                <dd>{{ detailHistory.event?.replace(/_/g, ' ') }}</dd>
                <template v-if="detailHistory.comments">
                    <dt class="text-gray-400 text-right">{{ ctrans("Reason") }}</dt>
                    <dd>{{ detailHistory.comments }}</dd>
                </template>
                <template v-if="isStaffApp && detailHistory.ip_address">
                    <dt class="text-gray-400 text-right">{{ ctrans("IP address") }}</dt>
                    <dd>{{ detailHistory.ip_address }}</dd>
                </template>
                <template v-if="isStaffApp && detailHistory.user_agent">
                    <dt class="text-gray-400 text-right">{{ ctrans("Browser") }}</dt>
                    <dd>{{ describeAgent(detailHistory.user_agent) }}</dd>
                    <dt class="text-gray-400 text-right">{{ ctrans("User agent") }}</dt>
                    <dd class="break-words text-gray-500 text-xs">{{ detailHistory.user_agent }}</dd>
                </template>
                <template v-if="isStaffApp && detailHistory.url">
                    <dt class="text-gray-400 text-right">{{ ctrans("URL") }}</dt>
                    <dd class="break-all text-gray-500 text-xs">{{ detailHistory.url }}</dd>
                </template>
            </dl>
        </div>
    </Modal>
</template>
