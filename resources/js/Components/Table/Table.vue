<!--suppress JSUnresolvedReference, JSIncompatibleTypesComparison -->
<script setup lang="ts">
import Pagination from '@/Components/Table/Pagination.vue'
import HeaderCell from '@/Components/Table/HeaderCell.vue'
import TableFilterSearch from '@/Components/Table/TableFilterSearch.vue'
import TableElements from '@/Components/Table/TableElements.vue'
import TablePeriodFilter from '@/Components/Table/TablePeriodFilter.vue'
import TableWrapper from '@/Components/Table/TableWrapper.vue'
import TableColumns from '@/Components/Table/TableColumns.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import EmptyState from '@/Components/Utils/EmptyState.vue'
import { Link, router, usePage } from "@inertiajs/vue3";
import { ctrans } from '@/Composables/useTrans'
import { useScrollArrows } from '@/Composables/useScrollArrows'
import ScrollFadeArrow from '@/Components/Utils/ScrollFadeArrow.vue'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import { computed, nextTick, onMounted, onUnmounted, ref, Transition, watch, reactive, inject } from 'vue'
import type { PropType } from 'vue'
import qs from 'qs'
import clone from 'lodash-es/clone'
import filter from 'lodash-es/filter'
import findKey from 'lodash-es/findKey'
import forEach from 'lodash-es/forEach'
import isEqual from 'lodash-es/isEqual'
import map from 'lodash-es/map'
import { set as setLodash, debounce, kebabCase } from 'lodash-es'
import CountUp from 'vue-countup-v3'
import { useFormatTime } from '@/Composables/useFormatTime'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faCheckSquare, faCheck, faSquare, faMinusSquare, faYinYang, faExclamationTriangle } from '@fal'
import { faCheckSquare as fasCheckSquare, faWatchCalculator} from '@fas'
import { library } from '@fortawesome/fontawesome-svg-core'
import TableBetweenFilter from '@/Components/Table/TableBetweenFilter.vue'
import TableOfferFilter from '@/Components/Table/TableOfferFilter.vue'
import TableFrequencyFilter from '@/Components/Table/TableFrequencyFilter.vue'
import TableRadioFilter from './TableRadioFilter.vue'
import TableSelectFilter from './TableSelectFilter.vue'
import TableDateInterval from './TableDateInterval.vue'
import TableRows from './TableRows.vue'
import KeyedMemoRows from './KeyedMemoRows'
import { faOctopusDeploy } from '@fortawesome/free-brands-svg-icons'
import { Message } from 'primevue'
import { useElementSize } from '@vueuse/core'
library.add(faCheckSquare, faCheck, faSquare, faMinusSquare, fasCheckSquare, faWatchCalculator, faYinYang, faOctopusDeploy, faExclamationTriangle)

const locale = inject('locale', aikuLocaleStructure)

const props = defineProps(
    {
        changeElements: {
            type: Object,
        },
        inertia: {
            type: Object,
            default: () => {
                return {};
            },
            required: false,
        },

        name: {
            type: String,
            default: 'default',
            required: false,
        },

        // To align the label each row to the top (middle by default)
        rowAlignTop: {
            type: Boolean,
        },


        rowspanColumns: {
            type: Array as () => string[],
            default: () => [],
        },

        striped: {
            type: Boolean,
            default: false,
            required: false,
        },

        preventOverlappingRequests: {
            type: Boolean,
            default: true,
            required: false,
        },

        // inputDebounceMs: {
        //     type: Number,
        //     default: 350,
        //     required: false,
        // },

        preserveScroll: {
            type: [Boolean, String],
            default: false,
            required: false,
        },

        // The main source of data
        resource: {
            type: Object,
            default: () => {
                return {};
            },
            required: false,
        },
        meta: {
            type: Object,
            default: () => {
                return {};
            },
            required: false,
        },

        data: {
            type: Object,
            default: () => {
                return {};
            },
            required: false,
        },

        disabledCheckbox: {
            type: Function,
            default: () => {
                return false;
            },
            required: false,
        },
        columnsType: {
            type: Object,
            default: () => {
                return {};
            },
            required: false,
        },
        modelOperations: {
            type: Array,
            default: () => {
                return [];
            },
            required: false,
        },
        emptyState: {
            type: Array,
            default: () => {
                return [];
            },
            required: false,
        },
        selectedRow: {
            type: Object
        },
        exportLinks: {
            type: Object
        },
        isCheckBox: {
            type: Boolean
        },
        isChecked: {
            type: Function,
            default: () => {
                return false;
            },
            required: false,
        },
        checkboxKey : {
            type: String,
            default: 'id'
        },
        useForm : {
            type: Boolean,
            default: false,
            required: false,
        },
        useExpandTable : {
            type: Boolean,
            default: false,
            required: false,
        },
        rowColorFunction: {
            type: Function,
            default: () => {
                return ''
            },
            required: false,
        },
        tableClass: {
            type: String,
            default: '',
            required: false,
        },
        withScrollArrows: {
            type: Boolean,
            default: false,
            required: false,
        },
        isParentLoading : {
            type: Boolean,
            default: false,
            required: false,
        },
        // Opt-in: only render the rows visible in the scroll viewport. Every rendered row stays fully
        // reactive, so per-row actions work normally. Good for big tables with per-row action buttons
        // that mutate row data (example: Picking Session, Delivery Note picking).
        virtualScroll: {
            type: Boolean,
            default: false,
            required: false,
        },
        // Opt-in: the column headers stick to the page while it scrolls, under the sticky top pagination when
        // useTopPagination is on. The table drops its own horizontal scroll box for it, so a table wider than
        // the page scrolls the page sideways.
        stickyHeader: {
            type: Boolean,
            default: false,
            required: false,
        },
        // Height of the scrollable viewport when virtualScroll is enabled.
        virtualScrollHeight: {
            type: String,
            default: 'calc(100vh - 320px)',
            required: false,
        },
        // Estimated row height in px, or a (item, index) => number function for variable-height rows.
        virtualItemHeight: {
            type: [Number, Function],
            default: 90,
            required: false,
        },
        virtualOverscan: {
            type: Number,
            default: 12,
            required: false,
        },
        // Opt-in row memoization for the virtualScroll path (applied via v-memo). Receives (item, index)
        // and must return every external reactive value the row's cells read (e.g. selected location,
        // screen type); a row only re-renders when one of the returned values changes. Without it,
        // every scroll tick re-renders all mounted rows.
        virtualRowMemo: {
            type: Function,
            default: null,
            required: false,
        },
        // Opt-in row memoization WITHOUT virtualization: every row still mounts, but each <tr> is
        // wrapped in v-memo so mutating one row's data re-renders only that row instead of all of
        // them. Receives (item, index) and must return every reactive value the row's cells read
        // (item fields + external deps like screenType/selected location). Use for big tables where
        // virtual scroll is undesirable (e.g. tablet). Does not support useExpandTable.
        rowMemo: {
            type: Function,
            default: null,
            required: false,
        },
        // Simpler alternative to rowMemo: set true and Table auto-builds the v-memo dependency array
        // from every own property of the row object (nested objects/arrays are JSON.stringify'd). A row
        // then only re-renders when its own data changes. Caveat: it can only see the row object, so
        // cells that read external reactive state (injected refs, a lookup keyed elsewhere) will not
        // refresh while memoized — use the rowMemo function for those.
        isUseVMemo: {
            type: Boolean,
            default: false,
            required: false,
        },

        useTopPagination: {
            type: Boolean,
            default: false,
            required: false,
        },
        elementsAsChips: {
            type: Boolean,
            default: false,
            required: false,
        },
        primaryChipGroups: {
            type: Array as () => string[] | null,
            default: null,
            required: false,
        },
        warning: {
            type: Object,
            default: () => {
                return {};
            },
            required: false
        },
        showWarningMessage: {
            type: Boolean,
            default: false,
            required: false,
        },
        reloadExcept: {
            type: Array as PropType<string[]>,
            required: false,
        }
    });

const isWarningVisible = ref(props.showWarningMessage)

watch(
    () => props.showWarningMessage,
    (showWarningMessage) => {
        if (showWarningMessage) {
            isWarningVisible.value = true
        }
    }
)

// Flatten a row into a stable list of primitives for v-memo. Nested objects/arrays are stringified
// so a change inside them is detected; the row re-renders only when one of these values changes.
function autoRowMemo(item: Record<string, any>) {
    const values: any[] = []
    for (const key in item) {
        const value = item[key]
        values.push(value !== null && typeof value === 'object' ? JSON.stringify(value) : value)
    }
    return values
}

// Signature of the current columns (count + key + label + visibility), appended to every row's
// v-memo array. Without it a row memoized before a column was added/renamed/toggled keeps its cached
// vnodes, so the new column's cell renders empty. When the columns change this value changes and all
// rows re-render.
const columnsMemoKey = computed(() =>
    JSON.stringify((queryBuilderProps.value.columns ?? []).map((column: any) => [column.key, column.label, column.hidden]))
)

const emits = defineEmits<{
    (e: 'onSelectRow', value: {[key: string]: boolean}): void
    (e: 'onCheked', value: {[key: string]: boolean}, checked : {[key: string]: boolean}): void
    (e: 'onChecked', value: {}): void
    (e: 'onUnchecked', value: {}): void
    (e: 'onCheckedAll', value: {}): void
}>()

// const app = getCurrentInstance();
// const $inertia = app ? app.appContext.config.globalProperties.$inertia : props.inertia;
const updates = ref(0);

const queryBuilderProps = computed(() => {
    let data = usePage().props.queryBuilderProps
        ? usePage().props.queryBuilderProps[props.name] || {}
        : {};

    data._updates = updates.value;
    return data;
});


const queryBuilderData = ref({...queryBuilderProps.value});  // spread operator to avoid sort on mounted



const pageName = computed(() => {
    return queryBuilderProps.value.pageName;
});

const forcedVisibleSearchInputs = ref([]);

const tableFieldset = ref(null);

const hasOnlyData = computed(() => {
    if (queryBuilderProps.value.hasToggleableColumns) {
        return false;
    }

    if (queryBuilderProps.value.hasFilters) {
        return false;
    }

    if (queryBuilderProps.value.hasSearchInputs) {
        return false;
    }

    if (queryBuilderProps.value.elements) {
        return false;
    }

    return !queryBuilderProps.value.globalSearch;
});

// Data of list rows table
const compResourceData = computed(() => {
    if (Object.keys(props.resource || {}).length === 0) {
        return props.data;
    }

    if ('data' in props.resource) {
        return props.resource.data;
    }

    return props.resource;
})

// watch(compResourceData, (val, newval) => {
//     console.log('gfgfgf', val, newval)
// }, {
//     deep: true
// })

// requestAnimationFrame is frozen in hidden tabs, leaving CountUp stuck on its first frame
const mountedWhileHidden = document.hidden

// Meta Page (Previous/next link, current page, data per page)
const compResourceMeta = computed(() => {
    if (Object.keys(props.resource || {}).length === 0) {
        return props.meta;
    }

    if ('links' in props.resource && 'meta' in props.resource) {
        if (
            Object.keys(props.resource.links).length === 4 &&
            'next' in props.resource.links &&
            'prev' in props.resource.links
        ) {
            return {
                ...props.resource.meta,
                next_page_url: props.resource.links.next,
                prev_page_url: props.resource.links.prev,
            };
        }
    }

    if ('meta' in props.resource) {
        return props.resource.meta;
    }

    return props.resource;
});

const hasData = computed(() => {
    if (compResourceData.value.length > 0) {
        return true;
    }

    return compResourceMeta.value.total > 0;
});

const hasPeriodFilter = computed(() => Object.keys(queryBuilderProps.value.period_filter ?? {}).length > 0);



function resetQuery() {
    forcedVisibleSearchInputs.value = [];

    forEach(queryBuilderData.value.filters, (filter, key) => {
        queryBuilderData.value.filters[key].value = null;
    });

    forEach(queryBuilderData.value.searchInputs, (filter, key) => {
        queryBuilderData.value.searchInputs[key].value = null;
    });

    forEach(queryBuilderData.value.elements, (filter, key) => {
        queryBuilderData.value.elements[key].value = null;
    });


    queryBuilderData.value.sort = null;
    queryBuilderData.value.cursor = null;
    queryBuilderData.value.page = 1;
}



function changeSearchInputValue(key, value) {
    if (visitCancelToken.value && props.preventOverlappingRequests) {
        visitCancelToken.value.cancel();
    }

    const intKey = findDataKey('searchInputs', key);
    queryBuilderData.value.searchInputs[intKey].value = value;
    queryBuilderData.value.cursor = null;
    queryBuilderData.value.page = 1;
}

const changeGlobalSearchValue = debounce((value?: string) => {
    changeSearchInputValue('global', value);
}, 100)

const immediateSearch = (value: string) => {
    changeGlobalSearchValue.cancel()
    changeSearchInputValue('global', value)
    immediateVisit()
}

const cancelVisitIfInProgress = () => {
    if (visitCancelToken.value && isVisiting.value) {
        visitCancelToken.value.cancel()
    }
}

function changeFilterValue(key: string, value: string | null) {
    const intKey = findDataKey('filters', key)
    queryBuilderData.value.filters[intKey].value = value || null
    queryBuilderData.value.cursor = null
    queryBuilderData.value.page = 1
}


function onPerPageChange(value) {
    queryBuilderData.value.cursor = null
    queryBuilderData.value.perPage = value
    queryBuilderData.value.page = 1


}

function findDataKey(dataKey, key) {
    // return findKey(queryBuilderData.value[dataKey], (value) => {
    //     return value.key === key;
    // });
    return findKey(queryBuilderProps.value[dataKey], (value) => {
        return value.key === key;
    });
}



function getFilterForQuery() {
    let filtersWithValue = {};

    forEach(queryBuilderData.value.searchInputs, (searchInput) => {
        if (searchInput.value !== null) {
            filtersWithValue[searchInput.key] = searchInput.value;
        }
    });

    forEach(queryBuilderData.value.filters, (filters) => {
        if (filters.value !== null) {
            filtersWithValue[filters.key] = filters.value;
        }
    });

    return filtersWithValue;
}

function getColumnsForQuery() {
    const columns = queryBuilderData.value.columns;

    let visibleColumns = filter(columns, (column) => {
        return !column.hidden;
    });

    let visibleColumnKeys = map(visibleColumns, (column) => {
        return column.key;
    }).sort();

    if (isEqual(visibleColumnKeys, queryBuilderProps.value.defaultVisibleToggleableColumns)) {
        return {};
    }

    return visibleColumnKeys;
}

// Only in the URL once somebody has moved a column, so every other table's links stay as they were
function getColumnOrderForQuery() {
    const current = map(queryBuilderData.value.columns, 'key');

    return isEqual(current, queryBuilderProps.value.defaultColumnOrder ?? current) ? [] : current;
}

function changeColumnStatus(key: string, hidden: boolean) {
    const column = (queryBuilderData.value.columns ?? []).find((column: any) => column.key === key);

    if (!column) return;

    column.hidden = !hidden;
    immediateVisit();
}

function moveColumn(key: string, direction: -1 | 1) {
    const columns = queryBuilderData.value.columns ?? [];
    const index = columns.findIndex((column: any) => column.key === key);
    const target = index + direction;

    if (index < 0 || target < 0 || target >= columns.length) return;

    [columns[index], columns[target]] = [columns[target], columns[index]];
    immediateVisit();
}

// To generate query in url (?period[type]=year&period[date]=2024&sort=slug)
function dataForNewQueryString() {
    const filterForQuery = getFilterForQuery();
    const columnsForQuery = getColumnsForQuery();
    const queryData = {};

    if (Object.keys(filterForQuery).length > 0) {
        queryData.filter = filterForQuery;
    }

    if (Object.keys(columnsForQuery).length > 0) {
        queryData.columns = columnsForQuery;
    }

    const columnOrder = getColumnOrderForQuery();

    if (columnOrder.length > 0) {
        queryData.column_order = columnOrder;
    }

    const cursor = queryBuilderData.value.cursor
    const page = queryBuilderData.value.page
    const sort = queryBuilderData.value.sort
    const perPage = queryBuilderData.value.perPage;
    const elementFilter = queryBuilderData.value.elementFilter
    const additionalElementFilter = queryBuilderData.value.additionalElementFilter
    const period = queryBuilderData.value.periodFilter
    const radioFilter = queryBuilderData.value.radioFilter
    const dateInterval = queryBuilderData.value.dateInterval


    if (cursor) {
        queryData.cursor = cursor;
    }

    if (page > 1) {
        queryData.page = page;
    }

    if (perPage > 1) {
        queryData.perPage = perPage;
    }

    if (sort) {
        queryData.sort = sort;
    }
    if (elementFilter) {
        queryData.elements = elementFilter // elements[state] = working
    }
    if (additionalElementFilter) {
        queryData.additionalElements = additionalElementFilter
    }
    if (period) {
        queryData.period = period // period[type]=year&period[date]=2024
    }
    if (radioFilter) {
        queryData.radioFilter = radioFilter // radioFilter=selected
    }

    return queryData;
}

function generateNewQueryString() {
    // Get data from URL
    const queryStringData = qs.parse(location.search.substring(1))
    const prefix = props.name === 'default' ? '' : props.name + '_'

    const externalFilters = queryStringData[prefix + 'filter'] || {}
    const managedKeys = [
        ...map(queryBuilderProps.value.searchInputs, 'key'),
        ...map(queryBuilderProps.value.filters, 'key'),
    ]

    forEach(managedKeys, (k : any) => { delete externalFilters[k] })
    // To exclude 'filter', 'columns', 'cursor', and 'sort' that received from the URL
    forEach(['columns', 'column_order', 'cursor', 'sort'], (key) => {
        delete queryStringData[prefix + key];
    });

    // To exclude page number from pagination
    delete queryStringData[pageName.value];

    const newData = dataForNewQueryString()
    forEach(newData, (value, key) => {
        if (key === 'page') {
            queryStringData[pageName.value] = value;
        } else if (key === 'filter') {
            queryStringData[prefix + 'filter'] = {
                ...externalFilters,
                ...value,
            };
        } else {
            queryStringData[prefix + key] = value;
        }
    });

    if(!newData.filter && Object.keys(externalFilters).length) {
        queryStringData[prefix + 'filter'] = externalFilters
    }

    let query = qs.stringify(queryStringData, {

        encodeValuesOnly: true,
        skipNulls: true,
        strictNullHandling: true,
        arrayFormat: 'comma', // for elementGroups
    });

    if (!query || query === pageName.value + '=1') {
        query = '';
    }

    return query;
}

const isVisiting = ref(false);
const visitCancelToken = ref<{ cancel: Function } | null>(null);

const visit = (url?: string) => {
    // Visit new generate URL, run on watch queryBuilderData

    if (!url) {
        return;
    }

    router.get(
        url,
        {},
        {
            replace: true,
            preserveState: true,
            preserveScroll: true,
            ...(props.reloadExcept?.length ? { except: props.reloadExcept } : {}),
            onBefore() {
                isVisiting.value = true;
            },
            onCancelToken(cancelToken) {
                visitCancelToken.value = cancelToken;
            },
            onFinish() {
                isVisiting.value = false;
            },
            onSuccess() {
                if ('queryBuilderProps' in usePage().props) {
                    const newCursor = queryBuilderProps.value.cursor;
                    const newPage   = queryBuilderProps.value.page;

                    if (queryBuilderData.value.cursor !== newCursor || queryBuilderData.value.page !== newPage) {
                        skipNextDebouncedVisit = true;
                    }

                    queryBuilderData.value.cursor = newCursor;
                    queryBuilderData.value.page   = newPage;
                }

                if (props.preserveScroll === 'table-top') {
                    const offset = -8;
                    const top =
                        tableFieldset.value.getBoundingClientRect().top +
                        window.pageYOffset +
                        offset;
                    window.scrollTo({top});
                }

                updates.value++;
            },
        },
    );
}

const debouncedFilter = debounce(() => {
    try {
        visit(location.pathname + '?' + generateNewQueryString())
    } catch {
        console.error("Can't visit expected path")
    }
}, 600, {
    leading: false,
    trailing: true,
});

let isMounted = false;

// Set by immediateVisit() so the queryBuilderData watcher skips the debounced visit it would
// otherwise schedule for the same mutation, preventing a duplicate request.
let skipNextDebouncedVisit = false;

watch(queryBuilderData, async () => {
    const skipThisVisit = skipNextDebouncedVisit;
    skipNextDebouncedVisit = false;

    if (!isMounted) return;
    if (skipThisVisit) return;

    debouncedFilter();
},
    {deep: true},
);

// Visit right away instead of waiting for the debounce (e.g. header sort click).
const immediateVisit = () => {
    skipNextDebouncedVisit = true;
    debouncedFilter.cancel();
    visit(location.pathname + '?' + generateNewQueryString());
    nextTick(() => {
        skipNextDebouncedVisit = false;
    });
};

const visitAfterReset = debounce(immediateVisit, 100);

const resetSearch = () => {
    changeGlobalSearchValue.cancel();
    resetQuery();
    visitAfterReset();
};

// TableElements reports the selection it read from the URL right after mount. The server already
// rendered that selection, so the state is stored without letting the watcher fire off a visit for
// a query string identical to the current one.
const onElementFilterChanged = (key: 'elementFilter' | 'additionalElementFilter', data: object, isInitial = false, isImmediate = false) => {
    if (isInitial) {
        skipNextDebouncedVisit = true;
    }

    queryBuilderData.value[key] = data;

    if (isImmediate && !isInitial && isMounted) {
        immediateVisit();
    }
};

const chipSelection = (groupKey: string): string[] => {
    const selected = queryBuilderData.value.elementFilter?.[groupKey] ?? queryBuilderProps.value.elementGroups?.[groupKey]?.values ?? []
    return (Array.isArray(selected) ? selected : String(selected).split(',')).filter(Boolean)
}

const setChipSelection = (groupKey: string, selected: string[]) => {
    const elementFilter = Object.fromEntries(
        Object.keys(queryBuilderProps.value.elementGroups ?? {}).map((key) => {
            const keySelection = key === groupKey ? selected : chipSelection(key)
            return [key, keySelection.length ? keySelection : '']
        })
    )
    onElementFilterChanged('elementFilter', elementFilter, false, true)
}

const showMoreChipGroups = ref(false)
const isChipGroupShown = (groupKey: string): boolean => !props.primaryChipGroups
    || props.primaryChipGroups.includes(groupKey)
    || showMoreChipGroups.value
    || chipSelection(groupKey).length > 0
const hasMoreChipGroups = computed(() => !!props.primaryChipGroups
    && Object.keys(queryBuilderProps.value.elementGroups ?? {}).some((key) => !props.primaryChipGroups?.includes(key) && !chipSelection(key).length))

const toggleChip = (groupKey: string, element: string) => {
    const selected = chipSelection(groupKey)
    setChipSelection(groupKey, selected.includes(element) ? selected.filter((value) => value !== element) : [...selected, element])
}

const inertiaListener = () => {
    updates.value++;
};

onMounted(() => {
    isMounted = true;
    document.addEventListener('inertia:success', inertiaListener);
});

onUnmounted(() => {
    document.removeEventListener('inertia:success', inertiaListener);
});


function sortBy(column) {
    if (queryBuilderData.value.sort === `-${column}`) {
        queryBuilderData.value.sort = column;
    } else {
        queryBuilderData.value.sort = `-${column}`
    }

    queryBuilderData.value.cursor = null;
    queryBuilderData.value.page = 1;

    immediateVisit();
}

function show(key) {
    const intKey = findDataKey('columns', key);

    return !queryBuilderData?.value?.columns?.[intKey]?.hidden;
}

function isRowspanColumn(key) {
    return props.rowspanColumns.includes(key)
}

function showCell(key, rowIndex) {
    return !isRowspanColumn(key) || rowIndex === 0
}

function cellRowspan(key) {
    return isRowspanColumn(key) ? (props.resource?.data?.length || 1) : undefined
}

// Only the first row draws the rowspan cells, sized to the row count, so a memoized row has to
// redraw when it becomes the first row or the count changes; the other rows keep their memo.
function rowspanMemoKey(rowIndex) {
    return props.rowspanColumns.length && rowIndex === 0 ? (props.resource?.data?.length || 1) : 0
}

function header(key) {
    const intKey = findDataKey('columns', key);
    const columnData = clone(queryBuilderProps.value.columns[intKey]);

    if (columnData) {
        columnData.onSort = sortBy;
    }

    return columnData;
}

// const {name} = toRefs(props)

watch(() => props.name, () => {
    // To reset the 'sort' on change Tabs
    queryBuilderData.value.sort = null
    resetQuery()
})

const selectRow: {[key: string]: boolean} = reactive({...props.selectedRow})

// To preserve the object selectRow
if (props.isCheckBox) {
    for(const row in props?.resource?.data){
        if(props.resource.data[row][props.checkboxKey]) {
            selectRow[props.resource.data[row][props.checkboxKey]] = selectRow[props.resource.data[row][props.checkboxKey]] ? true : false
        }
    }
}

// On select select all
const onClickSelectAll = (state: boolean) => {
    for(const row in props.resource.data){
        selectRow[props.resource.data[row][props.checkboxKey]] = !state && !props.disabledCheckbox(props.resource.data[row])
        setLodash(props.resource.data, [row, 'is_checked'], false)
    }

     emits('onCheckedAll', {data : props.resource.data, allChecked : compIsAllChecked.value})
}

let lastToggledRowIndex: number | null = null

const toggleRowCheckbox = (item: Record<string, any>, checked: boolean, event: MouseEvent) => {
    const rows: Record<string, any>[] = props.resource?.data ?? []
    const index = rows.indexOf(item)
    const rowsToToggle = event.shiftKey && lastToggledRowIndex !== null && index !== -1
        ? rows.slice(Math.min(lastToggledRowIndex, index), Math.max(lastToggledRowIndex, index) + 1)
        : [item]

    for (const row of rowsToToggle) {
        if (props.disabledCheckbox(row)) {
            continue
        }
        setLodash(selectRow, [row.id], checked)
        setLodash(row, ['is_checked'], checked)
        emits(checked ? 'onChecked' : 'onUnchecked', row)
    }

    lastToggledRowIndex = index
}

const clearSelection = () => {
    for (const key in selectRow) {
        selectRow[key] = false
    }
    for (const row in props.resource.data) {
        setLodash(props.resource.data, [row, 'is_checked'], false)
    }
}

// Check props.isCheckbox to improve performance
const compIsAllChecked = props.isCheckBox
  ? computed(() => {
      return compResourceData.value.length > 0 &&
        compResourceData.value.filter((row: Record<string, any>) => !props.disabledCheckbox(row)).every((row: Record<string, any>) => {
          const key = props.checkboxKey ? row[props.checkboxKey] : row.id
          return !!selectRow[key]
        })
    })
  : false

watch(selectRow, () => {
    emits('onSelectRow', selectRow)
}, {deep: true})

defineExpose({
    data : props?.resource?.data,
    queryBuilderData : queryBuilderData,
    selectRow : selectRow,
    clearSelection : clearSelection,
    compResourceData : compResourceData.value
})

const isLoading = ref<string | boolean>(false)

const virtualHeightCache = new Map<number, number>()

watch(compResourceData, () => {
    virtualHeightCache.clear()
    if (props.virtualScroll) {
        nextTick(() => calculateVirtualWindow())
    }
})

function virtualRowHeight(index: number): number {
    if (typeof props.virtualItemHeight !== 'function') {
        return props.virtualItemHeight
    }

    if (!virtualHeightCache.has(index)) {
        virtualHeightCache.set(index, props.virtualItemHeight(compResourceData.value[index], index))
    }

    return virtualHeightCache.get(index)!
}

const virtualRowOffsets = computed(() => {
    const offsets = [0]
    let total = 0
    for (let i = 0; i < compResourceData.value.length; i++) {
        total += virtualRowHeight(i)
        offsets.push(total)
    }
    return offsets
})

const virtualContainerRef = ref<HTMLElement | null>(null)

const APP_TOP_BAR_HEIGHT = 33
const topPaginationRef = ref<InstanceType<typeof Pagination> | null>(null)
const { height: topPaginationHeight } = useElementSize(topPaginationRef, undefined, { box: 'border-box' })

const tableScrollStyle = computed(() => {
    if (props.virtualScroll) {
        return { overflowY: 'auto' as const, maxHeight: props.virtualScrollHeight }
    }

    if (props.stickyHeader) {
        return { overflow: 'visible' as const }
    }

    return undefined
})

const stickyHeaderStyle = computed(() => {
    if (!props.stickyHeader || props.virtualScroll) {
        return undefined
    }

    const underTopPagination = props.useTopPagination && topPaginationHeight.value
        ? Math.floor(topPaginationHeight.value) - 1
        : 0

    return { top: `${APP_TOP_BAR_HEIGHT + underTopPagination}px` }
})

const scrollArrowsContainer = computed(() => props.withScrollArrows ? virtualContainerRef.value : null)
const { canScrollLeft: canScrollTableLeft, canScrollRight: canScrollTableRight, scrollBy: scrollTable } = useScrollArrows(scrollArrowsContainer)
const virtualWindow = ref({
    start: 0,
    end: Math.min(compResourceData.value?.length ?? 0, props.virtualOverscan + 20),
})

// Greatest index whose estimated top offset is at or above y
function findRowIndexAtOffset(offsets: number[], y: number, total: number): number {
    let low = 0
    let high = total - 1
    let result = 0
    while (low <= high) {
        const mid = (low + high) >> 1
        if (offsets[mid] <= y) {
            result = mid
            low = mid + 1
        } else {
            high = mid - 1
        }
    }
    return result
}

// Recompute which rows to mount from the real scroll position against the estimated offsets.
// Estimated heights drift from the real rendered heights, so the bottom edge is pinned: once
// the container is physically scrolled to its end the window always includes the last row,
// otherwise the drift can push the computed range past the data and only spacers would render.
const calculateVirtualWindow = () => {
    const total = compResourceData.value?.length ?? 0
    const el = virtualContainerRef.value

    if (total === 0) {
        virtualWindow.value = { start: 0, end: 0 }
        return
    }

    if (!el) {
        virtualWindow.value = { start: 0, end: Math.min(total, props.virtualOverscan + 20) }
        return
    }

    const offsets = virtualRowOffsets.value
    const viewportTop = el.scrollTop
    const viewportBottom = viewportTop + el.clientHeight

    let start: number
    let end: number

    if (viewportBottom >= el.scrollHeight - 2) {
        end = total
        start = total
        let coveredHeight = 0
        while (start > 0 && coveredHeight < el.clientHeight) {
            start--
            coveredHeight += offsets[start + 1] - offsets[start]
        }
    } else {
        start = findRowIndexAtOffset(offsets, viewportTop, total)
        end = start + 1
        while (end < total && offsets[end] < viewportBottom) {
            end++
        }
    }

    virtualWindow.value = {
        start: Math.max(0, start - props.virtualOverscan),
        end: Math.min(total, end + props.virtualOverscan),
    }
}

const virtualList = computed(() => {
    const { start, end } = virtualWindow.value
    return compResourceData.value.slice(start, end).map((data: any, i: number) => ({ data, index: start + i }))
})

let virtualScrollRafId: number | null = null
const onVirtualScroll = () => {
    if (virtualScrollRafId !== null) {
        return
    }

    virtualScrollRafId = requestAnimationFrame(() => {
        calculateVirtualWindow()
        virtualScrollRafId = null
    })
}

let virtualResizeObserver: ResizeObserver | null = null
watch(virtualContainerRef, (el) => {
    if (!props.virtualScroll) {
        return
    }

    virtualResizeObserver?.disconnect()
    if (el && typeof ResizeObserver !== 'undefined') {
        virtualResizeObserver = new ResizeObserver(() => calculateVirtualWindow())
        virtualResizeObserver.observe(el)
    }
    if (el) {
        calculateVirtualWindow()
    }
})

onUnmounted(() => {
    virtualResizeObserver?.disconnect()
})

const virtualTopSpacerHeight = computed(() => {
    const startIndex = virtualList.value[0]?.index ?? 0
    return virtualRowOffsets.value[startIndex] ?? 0
})

const virtualBottomSpacerHeight = computed(() => {
    const lastItem = virtualList.value[virtualList.value.length - 1]
    const endIndex = lastItem ? lastItem.index + 1 : 0
    const total = virtualRowOffsets.value[virtualRowOffsets.value.length - 1] ?? 0
    return total - (virtualRowOffsets.value[endIndex] ?? total)
})

const virtualColSpan = computed(() => (queryBuilderProps.value.columns?.length ?? 0) + (props.isCheckBox ? 1 : 0))

const severityMap: Record<string, string> = {
  warning: "warn",
  success: "success",
  info: "info",
  error: "error"
}

const getSeverity = (type?: string) => {
  return type ? severityMap[type.toLowerCase()] || "info" : "info"
}
</script>

<template>
    <Transition>
        <!--suppress JSValidateTypes -->
        <slot name='emptyState' :emptyState="queryBuilderProps.emptyState"
            v-if="queryBuilderProps.emptyState?.count === 0 && compResourceMeta.total === 0 && !queryBuilderProps.globalSearch?.value && !hasPeriodFilter">
            <EmptyState :data="queryBuilderProps.emptyState">
                <template #button-empty-state>
                    <slot name="button-empty-state" :action="queryBuilderProps.emptyState?.action">
                        <!-- <pre>{{ Object.values(queryBuilderProps.emptyState?.action).length }}</pre> -->
                        <div> <!-- div to replace in case v-if empty  -->
                            <Link v-if="Object.values(queryBuilderProps.emptyState?.action || {}).length" as="div"
                                :href="queryBuilderProps.emptyState?.action?.route?.name ? route(queryBuilderProps.emptyState?.action.route.name, queryBuilderProps.emptyState?.action.route.parameters) : '#'"
                                :method="queryBuilderProps.emptyState?.action?.route?.method" class="mt-4 block"
                                @start="() => isLoading = 'loadingEmptyState'" @finish="() => isLoading = false">
                            <Button :style="queryBuilderProps.emptyState?.action.style"
                                :icon="queryBuilderProps.emptyState?.action.icon"
                                :label="queryBuilderProps.emptyState?.action.tooltip"
                                :loading="isLoading === 'loadingEmptyState'" />
                            </Link>
                        </div>
                    </slot>
                </template>
            </EmptyState>

        </slot>

        <!--suppress HtmlUnknownAttribute -->
        <fieldset v-else ref="tableFieldset" :key="`table-${name}`" :dusk="`table-${name}`" class="min-w-0" :class="{ 'opacity-75': isVisiting || isParentLoading }">
            <Message
                v-if="warning && showWarningMessage && isWarningVisible"
                :severity="getSeverity(warning.type)"
                @close="isWarningVisible = false"
            >
                <div class="flex items-start gap-3">
                    <!-- Icon -->
                    <FontAwesomeIcon v-if="warning.icon" :icon="warning.icon" class="w-4 h-4 flex-shrink-0 my-auto" :class="[
                        getSeverity(warning.type) === 'warn' ? 'text-yellow-800' :
                            getSeverity(warning.type) === 'success' ? 'text-green-800' :
                                getSeverity(warning.type) === 'error' ? 'text-red-800' :
                                    'text-blue-500'
                    ]" fixed-width />

                    <!-- Content -->
                    <div class="flex flex-col">
                        <div class="text-md font-semibold">
                            {{ warning?.title }}
                        </div>
                        <div v-if="warning?.text" :class="[
                            getSeverity(warning.type) === 'warn' ? 'text-yellow-600/80' :
                                getSeverity(warning.type) === 'success' ? 'text-green-500' :
                                    getSeverity(warning.type) === 'error' ? 'text-red-500' :
                                        'text-blue-500'
                        ]" class="text-sm">
                            {{ warning?.text }}
                        </div>
                    </div>
                </div>
            </Message>
            <div class="py-2 sm:py-0 my-0">
                <!-- Wrapper -->

                <div v-if="elementsAsChips && Object.keys(queryBuilderProps?.elementGroups || {}).length" class="flex flex-wrap items-center gap-x-6 gap-y-2 border-b border-gray-200 px-4 py-2.5 text-sm">
                    <div v-for="group in queryBuilderProps.elementGroups" v-show="isChipGroupShown(group.key)" :key="group.key" class="flex flex-wrap items-center gap-1.5">
                        <span class="mr-1 whitespace-nowrap text-xs font-medium uppercase tracking-wide text-gray-400">{{ group.label }}</span>
                        <template v-for="(element, elementKey) in group.elements" :key="elementKey">
                            <button
                                v-if="element[1] === null || element[1] === undefined || Number(element[1]) > 0 || chipSelection(group.key).includes(String(elementKey))"
                                type="button"
                                class="flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 transition"
                                :class="chipSelection(group.key).includes(String(elementKey))
                                    ? 'border-gray-700 bg-gray-700 text-white shadow-sm'
                                    : 'border-gray-200 bg-gray-50 text-gray-600 hover:border-gray-300 hover:bg-white'"
                                @click="toggleChip(group.key, String(elementKey))">
                                <span>{{ element[0] }}</span>
                                <span v-if="element[1] !== null && element[1] !== undefined" class="rounded-full px-1.5 text-xs tabular-nums" :class="chipSelection(group.key).includes(String(elementKey)) ? 'bg-white/20' : 'bg-white text-gray-500'">{{ locale.number(Number(element[1])) }}</span>
                            </button>
                        </template>
                        <button v-if="chipSelection(group.key).length" type="button" class="ml-2 text-xs text-gray-400 hover:text-gray-600" @click="setChipSelection(group.key, [])">× {{ ctrans('Clear') }}</button>
                    </div>
                    <button v-if="hasMoreChipGroups" type="button" class="whitespace-nowrap text-xs text-gray-500 hover:text-gray-800 hover:underline" @click="showMoreChipGroups = !showMoreChipGroups">
                        {{ showMoreChipGroups ? ctrans('Fewer filters') : ctrans('More filters') }}
                    </button>
                </div>

                <!-- Filter: Checkbox element -->
                <div v-if="!elementsAsChips && Object.keys(queryBuilderProps?.elementGroups || [])?.length" class="w-full border-gray-300" :class="{
                    'border-b': !Object.keys(queryBuilderProps?.additionalElementGroups || [])?.length
                }">
                    <TableElements :elements="queryBuilderProps.elementGroups"
                        @checkboxChanged="(data, isInitial, isImmediate) => onElementFilterChanged('elementFilter', data, isInitial, isImmediate)"
                        :tableName="props.name"
                    />
                </div>

                <div v-if="Object.keys(queryBuilderProps?.additionalElementGroups || [])?.length" class="w-full border-b border-gray-300">
                    <TableElements :elements="queryBuilderProps.additionalElementGroups"
                        @checkboxChanged="(data, isInitial, isImmediate) => onElementFilterChanged('additionalElementFilter', data, isInitial, isImmediate)"
                        :tableName="props.name"
                        :isAdditional="true"
                    />
                </div>

                <div class="grid grid-flow-col justify-between items-center flex-nowrap px-3 sm:px-4 table-query-builder">

                    <!-- Left Section: Records, Model Operations, MO Bulk, Search -->
                    <div v-if="!useTopPagination" class="h-fit flex flex-wrap gap-y-0.5 gap-x-1 items-center my-0.5">
                        <!-- Result Number -->
                        <div class="bg-gray-100 h-fit flex items-center border border-gray-300 overflow-hidden rounded">
                            <div class="grid justify-end items-center text-base font-normal text-gray-700">
                                <div class="px-2 py-[1px] whitespace-nowrap flex gap-x-1.5 flex-nowrap">
                                    <span class="font-semibold tabular-nums">
                                        <template v-if="mountedWhileHidden">{{ locale.number(compResourceMeta?.total || 0) }}</template>
                                        <CountUp v-else :endVal="compResourceMeta?.total || 0" :duration="1.2"
                                            :scrollSpyOnce="true" :options="{
                                            formattingFn: (number) => locale.number(number)
                                        }" />
                                    </span>

                                    <span class="font-light">
                                        {{
                                        compResourceMeta.total > 1
                                        ? queryBuilderProps.labelRecord?.[1] || queryBuilderProps.labelRecord?.[0] ||
                                        ctrans('records')
                                        : queryBuilderProps.labelRecord?.[0] || ctrans('record')
                                        }}
                                        <slot name="afterRecordCount" />
                                    </span>
                                </div>
                            </div>

                            <!-- Button: Model Operations Bulk -->
                            <div v-if="queryBuilderProps.modelOperations?.bulk" class="flex">
                                <slot v-for="(linkButton, btnIndex) in queryBuilderProps.modelOperations?.bulk"
                                    :name="`button${linkButton.label}`" :linkButton="linkButton">
                                    <Link v-if="linkButton?.route?.name" as="div"
                                        :href="route(linkButton?.route?.name, linkButton?.route?.parameters)"
                                        :method="linkButton.route?.method || 'get'" v-tooltip="linkButton.tooltip"
                                        :data="selectRow"
                                        :class="[queryBuilderProps.modelOperations?.bulk.length > 1 ? 'first:rounded-l last:rounded-r' : '']">
                                    <Button
                                        :style="Object.values(selectRow).some(value => value) ? linkButton.style : 'disabled'"
                                        :icon="linkButton.icon" :label="linkButton.label" size="l"
                                        class="h-full border-none rounded-none"
                                        :class="{'rounded-l-md': btnIndex === 0, 'rounded-r-md ': btnIndex === queryBuilderProps.modelOperations?.bulk.length - 1}" />
                                    </Link>
                                </slot>
                            </div>
                        </div>

                        <!-- Button: Model Operations -->
                        <div v-if="queryBuilderProps.modelOperations?.createLink" class="flex">
                            <slot v-for="(linkButton, btnIndex) in queryBuilderProps.modelOperations?.createLink"
                                :name="`button-${kebabCase(linkButton.label)}`"
                                :linkButton="{...linkButton, btnIndex: btnIndex }">
                                <!-- {{ linkButton?.route?.name }} -->
                                <component v-if="linkButton?.route?.name" :is="linkButton.target ? 'a' : Link" as="div"
                                    :target="linkButton.target || undefined"
                                    :href="route(linkButton?.route?.name, linkButton?.route?.parameters)"
                                    :method="linkButton.route?.method || 'get'" v-tooltip="linkButton.tooltip"
                                    :class="[queryBuilderProps.modelOperations?.createLink.length > 1 ? 'first:rounded-l last:rounded-r' : '']">
                                    <Button :style="linkButton.style" :type="linkButton.type" :icon="linkButton.icon"
                                        :label="linkButton.label" size="xs" key="1" class="h-full" />
                                </component>
                            </slot>
                        </div>

                        <!-- Search Input Button -->
                        <div v-if="queryBuilderProps.globalSearch" class="flex flex-row">
                            <slot name="tableFilterSearch" :has-global-search="queryBuilderProps.globalSearch"
                                :label="queryBuilderProps.globalSearch ? queryBuilderProps.globalSearch.label : null"
                                :value="queryBuilderProps.globalSearch ? queryBuilderProps.globalSearch.value : null"
                                :on-change="changeGlobalSearchValue">
                                <TableFilterSearch v-if="queryBuilderProps.globalSearch" class=""
                                    @resetSearch="resetSearch" :label="queryBuilderProps.globalSearch.label"
                                    :value="queryBuilderProps.globalSearch.value" :on-change="changeGlobalSearchValue"
                                    :on-enter="immediateSearch" :on-start-typing="cancelVisitIfInProgress" :isVisiting />
                            </slot>
                        </div>
                    </div>
                    <div v-else />

                    <!-- Filter Group -->
                    <div class="grid grid-cols-1 nowrap md:flex md:flex-row justify-end items-center flex-nowrap gap-x-2 gap-y-1">


                        <slot name="add-on-button-in-before">
                        </slot>

                        <!-- Filter: select -->
                        <template v-if="queryBuilderData.filters?.length">
                            <TableSelectFilter v-for="selectFilter in queryBuilderData.filters" :key="selectFilter.key"
                                v-show="selectFilter.type === 'select'"
                                :label="selectFilter.label"
                                :options="selectFilter.options"
                                :value="selectFilter.value"
                                :flags="selectFilter.flags"
                                @change="(value) => changeFilterValue(selectFilter.key, value)" />
                        </template>

                        <slot name="tableExtraAction" />
                        
                        <!-- Filter: date between -->
                        <div v-if="queryBuilderProps?.betweenDates?.length" class="w-fit flex gap-x-2">
                            <TableBetweenFilter :optionsList="queryBuilderProps?.betweenDates"
                                :appliedValue="queryBuilderProps?.betweenDatesValue"
                                :tableName="props.name" />
                        </div>

                        <!-- Filter: offers -->
                        <div v-if="queryBuilderProps?.offerFilter" class="w-fit flex gap-x-2">
                            <TableOfferFilter :label="queryBuilderProps.offerFilter.label" />
                        </div>

                        <!-- Filter: frequency -->
                        <div v-if="queryBuilderProps?.withFrequency" class="w-fit flex gap-x-2">
                            <TableFrequencyFilter :tableName="props.name" />
                        </div>

                        <div v-if="queryBuilderProps.dateInterval" class="w-fit flex gap-x-2">
                            <TableDateInterval :dateInterval="queryBuilderProps.dateInterval" />
                        </div>

                        <!-- Filter: Period -->
                        <div v-if="queryBuilderProps?.period_filter?.length" class="w-fit flex gap-x-2">
                            <!-- <pre>{{ queryBuilderProps?.period_filter }}</pre> -->
                            <TablePeriodFilter :periodList="queryBuilderProps.period_filter"
                                @periodChanged="(data) => queryBuilderData.periodFilter = data"
                                :tableName="props.name" />
                        </div>


                        <!-- Filter: Radio element -->
                        <div v-if="queryBuilderProps.radioFilter?.radio" class="w-fit">
                            <TableRadioFilter :value="queryBuilderProps.radioFilter.radio?.value"
                                :options="queryBuilderProps.radioFilter?.radio?.options"
                                @onSelectRadio="(value: string) => setLodash(queryBuilderData, ['radioFilter'], value)"
                                :tableName="props.name" :isVisiting />
                        </div>

                        <div v-if="queryBuilderProps.columnChooser && queryBuilderProps.hasToggleableColumns" class="w-fit">
                            <TableColumns
                                :columns="queryBuilderData.columns"
                                :on-change="changeColumnStatus"
                                :on-move="moveColumn" />
                        </div>

                        <slot name="add-on-button">
                        </slot>


                    </div>
                </div>



            </div>

            <slot name="before-table" />

            <!-- <pre>{{ compResourceData }}</pre> -->

            <!-- Header note: small grey caveat above the table (currency, cut-offs, ...) -->
            <slot name="headerNote">
                <div v-if="queryBuilderProps.headerNote" class="pb-1 text-right text-xs text-gray-400">
                    {{ queryBuilderProps.headerNote }}
                </div>
            </slot>

            <!-- The Main Table -->
            <slot name="tableWrapper" :meta="compResourceMeta">
                <TableWrapper :result="compResourceMeta.total === 0" :class="{ 'mt-0': !hasOnlyData }">
                    <slot v-if="useTopPagination" name="pagination" :on-click="visit" :has-data="hasData" :meta="compResourceMeta" :per-page-options="queryBuilderProps.perPageOptions" :on-per-page-change="onPerPageChange">
                        <Pagination ref="topPaginationRef" :on-click="visit" :has-data="hasData" :meta="compResourceMeta"
                            :exportLinks="queryBuilderProps.exportLinks"
                            :per-page-options="queryBuilderProps.perPageOptions"
                            :on-per-page-change="onPerPageChange"
                            :custom-wrapper-class="'sticky top-[33px] z-[10] border-b !border-gray-300'"
                        >
                            <template #topRow="{ data }">
                                <div class="h-fit flex flex-wrap gap-y-0.5 gap-x-1 items-center mt-0.5 px-2" :class="data.paginated ? 'mb-2' : ''">
                                    <!-- Result Number -->
                                    <div class="bg-gray-100 h-fit flex items-center border border-gray-300 overflow-hidden rounded">
                                        <div class="grid justify-end items-center text-base font-normal text-gray-700">
                                            <div class="px-2 py-[1px] whitespace-nowrap flex gap-x-1.5 flex-nowrap">
                                                <span class="font-semibold tabular-nums">
                                                    <template v-if="mountedWhileHidden">{{ locale.number(compResourceMeta?.total || 0) }}</template>
                                                    <CountUp v-else :endVal="compResourceMeta?.total || 0" :duration="1.2"
                                                        :scrollSpyOnce="true" :options="{
                                                        formattingFn: (number) => locale.number(number)
                                                    }" />
                                                </span>

                                                <span class="font-light">
                                                    {{
                                                    compResourceMeta.total > 1
                                                    ? queryBuilderProps.labelRecord?.[1] || queryBuilderProps.labelRecord?.[0] ||
                                                    ctrans('records')
                                                    : queryBuilderProps.labelRecord?.[0] || ctrans('record')
                                                    }}
                                                    <slot name="afterRecordCount" />
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Button: Model Operations Bulk -->
                                        <div v-if="queryBuilderProps.modelOperations?.bulk" class="flex">
                                            <slot v-for="(linkButton, btnIndex) in queryBuilderProps.modelOperations?.bulk"
                                                :name="`button${linkButton.label}`" :linkButton="linkButton">
                                                <Link v-if="linkButton?.route?.name" as="div"
                                                    :href="route(linkButton?.route?.name, linkButton?.route?.parameters)"
                                                    :method="linkButton.route?.method || 'get'" v-tooltip="linkButton.tooltip"
                                                    :data="selectRow"
                                                    :class="[queryBuilderProps.modelOperations?.bulk.length > 1 ? 'first:rounded-l last:rounded-r' : '']">
                                                <Button
                                                    :style="Object.values(selectRow).some(value => value) ? linkButton.style : 'disabled'"
                                                    :icon="linkButton.icon" :label="linkButton.label" size="l"
                                                    class="h-full border-none rounded-none"
                                                    :class="{'rounded-l-md': btnIndex === 0, 'rounded-r-md ': btnIndex === queryBuilderProps.modelOperations?.bulk.length - 1}" />
                                                </Link>
                                            </slot>
                                        </div>
                                    </div>

                                    <!-- Button: Model Operations -->
                                    <div v-if="queryBuilderProps.modelOperations?.createLink" class="flex">
                                        <slot v-for="(linkButton, btnIndex) in queryBuilderProps.modelOperations?.createLink"
                                            :name="`button-${kebabCase(linkButton.label)}`"
                                            :linkButton="{...linkButton, btnIndex: btnIndex }">
                                            <!-- {{ linkButton?.route?.name }} -->
                                            <component v-if="linkButton?.route?.name" :is="linkButton.target ? 'a' : Link" as="div"
                                                :target="linkButton.target || undefined"
                                                :href="route(linkButton?.route?.name, linkButton?.route?.parameters)"
                                                :method="linkButton.route?.method || 'get'" v-tooltip="linkButton.tooltip"
                                                :class="[queryBuilderProps.modelOperations?.createLink.length > 1 ? 'first:rounded-l last:rounded-r' : '']">
                                                <Button :style="linkButton.style" :type="linkButton.type" :icon="linkButton.icon"
                                                    :label="linkButton.label" size="xs" key="1" class="h-full" />
                                            </component>
                                        </slot>
                                    </div>

                                    <!-- Search Input Button -->
                                    <div v-if="queryBuilderProps.globalSearch" class="flex flex-row">
                                        <slot name="tableFilterSearch" :has-global-search="queryBuilderProps.globalSearch"
                                            :label="queryBuilderProps.globalSearch ? queryBuilderProps.globalSearch.label : null"
                                            :value="queryBuilderProps.globalSearch ? queryBuilderProps.globalSearch.value : null"
                                            :on-change="changeGlobalSearchValue">
                                            <TableFilterSearch v-if="queryBuilderProps.globalSearch" class=""
                                                @resetSearch="resetSearch" :label="queryBuilderProps.globalSearch.label"
                                                :value="queryBuilderProps.globalSearch.value" :on-change="changeGlobalSearchValue"
                                                :on-enter="immediateSearch" :on-start-typing="cancelVisitIfInProgress" :isVisiting />
                                        </slot>
                                    </div>
                                </div>
                            </template>
                        </Pagination>
                    </slot>

                    <slot name="table">
                        <div class="relative isolate">
                        <div ref="virtualContainerRef"
                            class="overflow-x-auto"
                            @scroll="virtualScroll ? onVirtualScroll() : undefined"
                            :style="tableScrollStyle">
                        <table class="divide-y divide-gray-200 bg-white min-w-full" :class="tableClass">
                            <thead class="bg-gray-50" :class="{ 'sticky top-0 z-10': virtualScroll || stickyHeader }" :style="stickyHeaderStyle">
                                <tr
                                    class="border-t border-gray-200 divide-x divide-gray-200"
                                    :class="{
                                        'border-t': !useTopPagination
                                    }"
                                >
                                    <slot v-if="isCheckBox" :name="`header-checkbox`"
                                        :header="{ value : compIsAllChecked , onClick : onClickSelectAll }">
                                        <div @click="() => onClickSelectAll(compIsAllChecked)"
                                            class="cursor-pointer">
                                            <FontAwesomeIcon v-if="compIsAllChecked" icon='fas fa-check-square'
                                                class='text-green-500 my-2 text-lg mx-auto block' fixed-width aria-hidden='true' />
                                            <FontAwesomeIcon v-else icon='fal fa-square'
                                                class='text-gray-500 hover:text-gray-700 my-2 text-lg mx-auto block' fixed-width aria-hidden='true' />
                                        </div>
                                    </slot>


                                    <slot v-for="column in queryBuilderProps.columns" :name="`header(${column.key})`"
                                        :header="column">
                                        <HeaderCell :key="`table-${name}-header-${column.key}`"
                                            :cell="header(column.key)" :type="columnsType[column.key]" :column="column"
                                            :resource="compResourceData"
                                            :highlight="queryBuilderProps?.betweenDatesValue?.column === column.key"
                                        >
                                            <template #cellLabel>
                                                <slot :name="`table-header-${column.key}`">
                                                </slot>
                                            </template>
                                        </HeaderCell>
                                    </slot>
                                </tr>
                            </thead>

                            <tbody class="bg-white divide-y divide-gray-200">
                                <!-- Section: TopRows (e.g. totals shown above the records) -->
                                <slot name="topRows" :show="show" :columns="queryBuilderProps.columns" :isCheckBox="isCheckBox" />

                                <slot name="body" :show="show">
                                    <!-- Virtualized path (opt-in via virtualScroll): only rows in the scroll
                                         viewport are mounted. Rows stay fully reactive unless the consumer passes
                                         virtualRowMemo, which skips re-rendering rows whose listed deps are unchanged.
                                         Spacer rows stand in for the rows above/below the rendered window. -->
                                    <template v-if="virtualScroll">
                                        <tr v-if="virtualTopSpacerHeight > 0" aria-hidden="true" class="bg-gray-50/70">
                                            <td :colspan="virtualColSpan" :style="{ height: `${virtualTopSpacerHeight}px`, padding: 0, border: 'none' }">
                                                <div class="h-full animate-pulse" :style="{ background: 'repeating-linear-gradient(to bottom, rgb(249 250 251) 0px, rgb(249 250 251) 59px, rgb(229 231 235) 59px, rgb(229 231 235) 60px)' }" />
                                            </td>
                                        </tr>

                                        <!-- v-memo must live on the same element as v-for (the compiler crashes when it
                                             sits on a template v-for), so the virtual path renders plain rows and does
                                             not support useExpandTable. -->
                                        <tr v-for="{ data: item, index: key } in virtualList"
                                            :key="`table-${name}-row-${key}-${item[checkboxKey]}-${item.id}-${item.slug}`"
                                            v-memo="virtualRowMemo ? virtualRowMemo(item, key) : [{}]"
                                            class="" 
                                            :class="[
                                                {
                                                    'bg-gray-50': striped && key % 2,
                                                },
                                                selectRow[item[checkboxKey]] || item.is_checked || props.isChecked(item)
                                                    ? 'bg-green-100/70'
                                                    : striped
                                                        ? 'bg-gray-200 hover:bg-gray-300'
                                                        : rowColorFunction(item)
                                                            ? rowColorFunction(item)
                                                            : 'hover:bg-gray-50',
                                                
                                                ]"
                                        >

                                                <td v-if="isCheckBox" key="checkbox" class="">
                                                    <slot v-if="disabledCheckbox(item)" :name="`disable-checkbox`" :data="item">
                                                        <FontAwesomeIcon v-if="disabledCheckbox(item)"
                                                            icon="fal fa-minus-square"
                                                            class='text-gray-400 p-2 cursor-not-allowed text-lg mx-auto block'
                                                            fixed-width aria-hidden='true' />
                                                    </slot>

                                                    <template v-else>
                                                        <slot :name="`checkbox`" :checked="{props : props.isChecked(item), item :item.is_checked, row : selectRow[item[checkboxKey]]}" :data="item">
                                                            <FontAwesomeIcon
                                                                v-show="props.isChecked(item) || item.is_checked || selectRow[item[checkboxKey]]"
                                                                @click="(event: MouseEvent) => toggleRowCheckbox(item, false, event)"
                                                                icon='fas fa-check-square'
                                                                class='text-green-500 p-2 cursor-pointer text-lg mx-auto block'
                                                                fixed-width aria-hidden='true' />
                                                            <FontAwesomeIcon
                                                                v-show="!props.isChecked(item) && !item.is_checked && !selectRow[item[checkboxKey]]"
                                                                @click="(event: MouseEvent) => toggleRowCheckbox(item, true, event)"
                                                                icon='fal fa-square'
                                                                class='text-gray-500 hover:text-gray-700 p-2 cursor-pointer text-lg mx-auto block'
                                                                fixed-width aria-hidden='true' />
                                                        </slot>
                                                    </template>
                                                </td>

                                                <td v-for="(column, index) in queryBuilderProps.columns"
                                                    v-show="show(column.key)"
                                                    :key="`table-${name}-row-${key}-column-${column.key}`"
                                                    class="text-xs lg:text-[13px] py-1 lg:py-2 text-gray-600 whitespace-normal h-full" :class="[
                                                        column.type === 'avatar' || column.type === 'icon'
                                                            ? 'text-center min-w-fit px-1.5 lg:px-3'
                                                            : typeof item[column.key] == 'number' || column.type === 'number' || column.type === 'currency' || column.type === 'date' || column.type === 'date_hm' || column.type === 'date_hms' || column.align === 'right'
                                                                ? 'text-right pl-1.5 pr-2 lg:pl-3 lg:pr-7 tabular-nums'
                                                                : 'px-2 lg:px-3',
                                                        props.rowAlignTop ? 'align-top' : '',
                                                        queryBuilderProps?.betweenDatesValue?.column === column.key ? 'bg-amber-50/60' : '',
                                                        { 'first:border-l-4 first:border-gray-700 bg-gray-200/75': selectedRow?.[name]?.includes(item[checkboxKey]) },
                                                        column.className
                                                    ]">
                                                    <slot :name="`cell(${column.key})`"
                                                        :item="{ ...item, index: index, rowIndex : key, data : item }"
                                                        :proxyItem="item" :tabName="name" class=""
                                                    >
                                                        <TableRows :column :item />
                                                    </slot>
                                                </td>
                                        </tr>

                                        <tr v-if="virtualBottomSpacerHeight > 0" aria-hidden="true" class="bg-gray-50/70">
                                            <td :colspan="virtualColSpan" :style="{ height: `${virtualBottomSpacerHeight}px`, padding: 0, border: 'none' }">
                                                <div class="h-full animate-pulse" :style="{ background: 'repeating-linear-gradient(to bottom, rgb(249 250 251) 0px, rgb(249 250 251) 59px, rgb(229 231 235) 59px, rgb(229 231 235) 60px)' }" />
                                            </td>
                                        </tr>
                                    </template>

                                    <!-- Memoized non-virtual path (opt-in via rowMemo): all rows mount, but each
                                         <tr> is memoized by its key, so mutating, adding or removing one row
                                         re-renders only that row. useExpandTable is not supported here. -->
                                    <template v-else-if="rowMemo || isUseVMemo">
                                        <KeyedMemoRows :rows="props.resource.data"
                                            :rowKey="(item) => `table-${name}-row-${item.id}-${item.slug}`"
                                            :memo="(item, key) => [...(rowMemo ? rowMemo(item, key) : autoRowMemo(item)), columnsMemoKey, rowspanMemoKey(key), striped ? key % 2 : 0]"
                                            v-slot="{ item, index: key }">
                                        <tr class="" :class="[
                                                {
                                                    'bg-gray-50': striped && key % 2,
                                                },
                                                selectRow[item[checkboxKey]] || item.is_checked || props.isChecked(item)
                                                    ? 'bg-green-100/70'
                                                    : striped
                                                        ? 'bg-gray-200 hover:bg-gray-300'
                                                        : rowColorFunction(item)
                                                            ? rowColorFunction(item)
                                                            : 'hover:bg-gray-50'
                                            ]">
                                            <td v-if="isCheckBox" key="checkbox" class="">
                                                <slot v-if="disabledCheckbox(item)" :name="`disable-checkbox`" :data="item">
                                                    <FontAwesomeIcon v-if="disabledCheckbox(item)"
                                                        icon="fal fa-minus-square"
                                                        class='text-gray-400 p-2 cursor-not-allowed text-lg mx-auto block'
                                                        fixed-width aria-hidden='true' />
                                                </slot>

                                                <template v-else>
                                                    <slot :name="`checkbox`" :checked="{props : props.isChecked(item), item :item.is_checked, row : selectRow[item[checkboxKey]]}" :data="item">
                                                        <FontAwesomeIcon
                                                            v-show="props.isChecked(item) || item.is_checked || selectRow[item[checkboxKey]]"
                                                            @click="(event: MouseEvent) => toggleRowCheckbox(item, false, event)"
                                                            icon='fas fa-check-square'
                                                            class='text-green-500 p-2 cursor-pointer text-lg mx-auto block'
                                                            fixed-width aria-hidden='true' />
                                                        <FontAwesomeIcon
                                                            v-show="!props.isChecked(item) && !item.is_checked && !selectRow[item[checkboxKey]]"
                                                            @click="(event: MouseEvent) => toggleRowCheckbox(item, true, event)"
                                                            icon='fal fa-square'
                                                            class='text-gray-500 hover:text-gray-700 p-2 cursor-pointer text-lg mx-auto block'
                                                            fixed-width aria-hidden='true' />
                                                    </slot>
                                                </template>
                                            </td>

                                            <template v-for="(column, index) in queryBuilderProps.columns"
                                                :key="`table-${name}-row-${key}-column-${column.key}`">
                                            <td v-if="showCell(column.key, key)"
                                                v-show="show(column.key)"
                                                :rowspan="cellRowspan(column.key)"
                                                class="text-xs lg:text-[13px] py-1 lg:py-2 text-gray-600 whitespace-normal h-full" :class="[
                                                    column.type === 'avatar' || column.type === 'icon'
                                                        ? 'text-center min-w-fit px-1.5 lg:px-3'
                                                        : typeof item[column.key] == 'number' || column.type === 'number' || column.type === 'currency' || column.type === 'date' || column.type === 'date_hm' || column.type === 'date_hms' || column.align === 'right'
                                                            ? 'text-right pl-1.5 pr-2 lg:pl-3 lg:pr-7 tabular-nums'
                                                            : 'px-2 lg:px-4',
                                                    props.rowAlignTop || isRowspanColumn(column.key) ? 'align-top' : '',
                                                    queryBuilderProps?.betweenDatesValue?.column === column.key ? 'bg-amber-50/60' : '',
                                                    { 'first:border-l-4 first:border-gray-700 bg-gray-200/75': selectedRow?.[name]?.includes(item[checkboxKey]) },
                                                    column.className
                                                ]">
                                                <slot :name="`cell(${column.key})`"
                                                    :item="{ ...item, index: index, rowIndex : key, data : item }"
                                                    :proxyItem="item" :tabName="name" class="">
                                                    <TableRows :column :item />
                                                </slot>
                                            </td>
                                            </template>
                                        </tr>
                                        </KeyedMemoRows>
                                    </template>

                                    <template v-for="(item, key) in props.resource.data"
                                        v-else
                                        :key="`table-${name}-row-${key}-${item[checkboxKey]}-${item.id}-${item.slug}`"
                                    >
                                        <tr class="" :class="[
                                                {
                                                    'bg-gray-50': striped && key % 2,
                                                },
                                                selectRow[item[checkboxKey]] || item.is_checked || props.isChecked(item)
                                                    ? 'bg-green-100/70'
                                                    : striped
                                                        ? 'bg-gray-200 hover:bg-gray-300'
                                                        : rowColorFunction(item)
                                                            ? rowColorFunction(item)
                                                            : 'hover:bg-gray-50'
                                            ]">
                                            <!-- Column: Check box -->
                                            <td v-if="isCheckBox" key="checkbox" class="">


                                                <slot v-if="disabledCheckbox(item)" :name="`disable-checkbox`" :data="item">
                                                    <FontAwesomeIcon v-if="disabledCheckbox(item)"
                                                        icon="fal fa-minus-square"
                                                        class='text-gray-400 p-2 cursor-not-allowed text-lg mx-auto block'
                                                        fixed-width aria-hidden='true' />
                                                </slot>


                                                <template v-else>
                                                      <slot :name="`checkbox`" :checked="{props : props.isChecked(item), item :item.is_checked, row : selectRow[item[checkboxKey]]}" :data="item">
                                                    <FontAwesomeIcon
                                                        v-show="props.isChecked(item) || item.is_checked || selectRow[item[checkboxKey]]"
                                                        @click="(event: MouseEvent) => toggleRowCheckbox(item, false, event)"
                                                        icon='fas fa-check-square'
                                                        class='text-green-500 p-2 cursor-pointer text-lg mx-auto block'
                                                        fixed-width aria-hidden='true' />
                                                    <FontAwesomeIcon
                                                        v-show="!props.isChecked(item) && !item.is_checked && !selectRow[item[checkboxKey]]"
                                                        @click="(event: MouseEvent) => toggleRowCheckbox(item, true, event)"
                                                        icon='fal fa-square'
                                                        class='text-gray-500 hover:text-gray-700 p-2 cursor-pointer text-lg mx-auto block'
                                                        fixed-width aria-hidden='true' />
                                                      </slot>

                                                </template>
                                            </td>

                                            <!-- Rows: main data -->
                                            <template v-for="(column, index) in queryBuilderProps.columns"
                                                :key="`table-${name}-row-${key}-column-${column.key}`">
                                            <td v-if="showCell(column.key, key)"
                                                v-show="show(column.key)"
                                                :rowspan="cellRowspan(column.key)"
                                                class="text-xs lg:text-[13px] py-1 lg:py-2 text-gray-600 whitespace-normal h-full" :class="[
                                                    column.type === 'avatar' || column.type === 'icon'
                                                        ? 'text-center min-w-fit px-1.5 lg:px-3'  // if type = icon
                                                        : typeof item[column.key] == 'number' || column.type === 'number' || column.type === 'currency' || column.type === 'date' || column.type === 'date_hm' || column.type === 'date_hms' || column.align === 'right'
                                                            ? 'text-right pl-1.5 pr-2 lg:pl-3 lg:pr-7 tabular-nums'  // if the value is number
                                                            : 'px-2 lg:px-4',
                                                    props.rowAlignTop || isRowspanColumn(column.key) ? 'align-top' : '',
                                                    queryBuilderProps?.betweenDatesValue?.column === column.key ? 'bg-amber-50/60' : '',
                                                    { 'first:border-l-4 first:border-gray-700 bg-gray-200/75': selectedRow?.[name]?.includes(item[checkboxKey]) },
                                                    column.className
                                                ]">
                                                <slot :name="`cell(${column.key})`"
                                                    :item="{ ...item, index: index, rowIndex : key, data : item }"
                                                    :proxyItem="item" :tabName="name" class="">
                                                    <TableRows :column :item />
                                                </slot>
                                            </td>
                                            </template>
                                        </tr>

                                        <tr v-if="useExpandTable">
                                            <td :colspan="queryBuilderProps.columns?.length + (isCheckBox ? 1 : 0)"
                                                style="padding: 0;">
                                                <slot name="expandRow" :item="{ rowIndex: key }">

                                                </slot>
                                            </td>
                                        </tr>


                                    </template>
                                </slot>

                                <!-- Section: FooterRows -->
                                <slot name="footerRows" :show="show">
                                    <template v-for="(item, key) in queryBuilderProps.footerRows?.data"
                                        :key="`footerRows-rows-${key}`">
                                        <tr class="bg-gray-100"
                                            :class="key == 0 ? '!border-t-3 !border-gray-400/60' : ''">
                                            <!-- Column: Check box -->
                                            <td v-if="isCheckBox" key="checkbox" class="h-full flex justify-center">
                                                <!-- <div v-if="selectRow[item[checkboxKey]]" class="absolute inset-0 bg-lime-500/10 -z-10" />
                                                <FontAwesomeIcon v-if="selectRow[item[checkboxKey]] === true" @click="onSelectCheckbox(item)" icon='fal fa-check-square' class='p-2 cursor-pointer' fixed-width aria-hidden='true' />
                                                <FontAwesomeIcon v-else @click="onSelectCheckbox(item)" icon='fal fa-square' class='p-2 cursor-pointer' fixed-width aria-hidden='true' /> -->
                                            </td>

                                            <td v-for="(column, index) in queryBuilderProps.columns"
                                                v-show="show(column.key)"
                                                :key="`footerRows-rows-${key}-column-${column.key}`"
                                                class="text-xs lg:text-[13px] py-1 lg:py-2 text-gray-500 whitespace-normal h-full" :class="[
                                                    column.type === 'avatar' || column.type === 'icon'
                                                        ? 'text-center min-w-fit px-1.5 lg:px-3'  // if type = icon
                                                        : typeof item[column.key] == 'number' || column.type === 'number' || column.type === 'currency' || column.align === 'right'
                                                            ? 'text-right pl-1.5 pr-2 lg:pl-3 lg:pr-7 tabular-nums'  // if the value is number
                                                            : 'px-2 lg:px-4',
                                                    { 'first:border-l-4 first:border-gray-700 bg-gray-200/75': selectedRow?.[name]?.includes(item[checkboxKey]) },
                                                    column.className
                                                ]">
                                                <slot :name="`footerRows-cell(${column.key})`"
                                                    :item="{ ...item, index: index, rowIndex : key }"
                                                    :tabName="name" class="">
                                                    <TableRows :column :item />
                                                </slot>
                                            </td>
                                        </tr>

                                        <tr v-if="useExpandTable">
                                            <td :colspan="queryBuilderProps.columns?.length + (isCheckBox ? 1 : 0)"
                                                style="padding: 0;">
                                                <slot name="expandRow" :item="{ rowIndex: key }">

                                                </slot>
                                            </td>
                                        </tr>


                                    </template>
                                </slot>
                            </tbody>
                        </table>
                        </div>
                        <ScrollFadeArrow direction="left" :visible="canScrollTableLeft" iconClass="sticky top-24 bottom-24" @click="scrollTable(-1)" />
                        <ScrollFadeArrow direction="right" :visible="canScrollTableRight" iconClass="sticky top-24 bottom-24" @click="scrollTable(1)" />
                        </div>
                    </slot>

                    <!-- Footer note: small grey caveat under the table (currency, cut-offs, ...) -->
                    <slot name="footerNote">
                        <div v-if="queryBuilderProps.footerNote" class="px-4 pt-2 text-right text-xs text-gray-400">
                            {{ queryBuilderProps.footerNote }}
                            <Link v-if="queryBuilderProps.footerNoteAction"
                                :href="queryBuilderProps.footerNoteAction.href"
                                preserve-scroll
                                class="ml-1 underline hover:text-gray-600">
                                {{ queryBuilderProps.footerNoteAction.label }}
                            </Link>
                        </div>
                    </slot>

                    <!-- Pagination -->
                    <slot v-if="!useTopPagination"name="pagination" :on-click="visit" :has-data="hasData" :meta="compResourceMeta" :per-page-options="queryBuilderProps.perPageOptions" :on-per-page-change="onPerPageChange">
                        <Pagination :on-click="visit" :has-data="hasData" :meta="compResourceMeta"
                            :exportLinks="queryBuilderProps.exportLinks"
                            :per-page-options="queryBuilderProps.perPageOptions"
                            :on-per-page-change="onPerPageChange" />
                    </slot>
                </TableWrapper>
            </slot>
        </fieldset>
    </Transition>
</template>

<!--suppress HtmlUnknownAttribute -->
<style scope>
fieldset {
    margin-top: 0 !important;
}
</style>
