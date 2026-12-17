// PDR = Pallet Delivery/Return

import { Timeline } from "@/types/Timeline"
import { routeType } from "@/types/route"
import { AddressManagement } from "@/types/PureComponent/Address"
import { Icon, StateIcon } from '@/types/Utils/Icon'


export interface Pallet {
    id: number
    slug?: string
    reference: string
    customer_reference: string
    fulfilment_customer_name?: string
    fulfilment_customer_slug?: string
    fulfilment_customer_id: number
    notes: string
    state: string
    state_label: string
    state_icon: StateIcon
    status: string
    status_label: string
    status_icon: StateIcon
    location: string
    location_code: string
    location_slug: string
    location_id: number
    stored_items: any[]
    stored_items_quantity: number
    updateRoute: routeType
    deleteRoute: routeType
    deleteFromDeliveryRoute: routeType
    deleteFromReturnRoute: routeType
    notReceivedRoute: routeType
    undoNotReceivedRoute: routeType
    bookInRoute: routeType
    undoBookInRoute: routeType
    updateLocationRoute: routeType
    storeStoredItemRoute: routeType
    index: number
}

export interface PalletCustomer {
    slug: string
    reference: string
    name: string
    contact_name: string
    company_name?: string
    email?: string
    phone?: string
    created_at: Date
    updated_at: Date
    shop?: string
    shop_slug?: string
    number_current_customer_clients?: number
}

export interface PieCustomer {
    label: string
    count: number
    cases: {
        value: string
        count: number
        label: string
        icon: Icon
    }[]
}

export interface FulfilmentCustomerStats {
    label: string
    state: {
        [key: string]: {
            count: number
            icon: Icon
        }
    }
    description: string
    count: number
    cases: {
        value: string
        count: number
        label: string
        icon: Icon
    }[]
}

export interface PalletDelivery {
    id: number
    customer_name: string
    customer_reference: string | null
    number_pallets: number
    number_boxes: number
    number_oversizes: number
    number_services: number
    number_physical_goods: number
    reference: string
    state: string
    timeline: Timeline[]
    estimated_delivery_date: string
}


export interface PalletReturn {
    id: number
    delivery_address: {
        formatted_address?: string
    }
    reference: string
    state: string
    type: string
    picker_user?: {
        id: number
        contact_name: string | null
    } | null
    packer_user?: {
        id: number
        contact_name: string | null
    } | null
    timeline: {
        [key: string]: Timeline
    }
    number_pallets: number
    number_stored_items: number
    number_services: number
    number_physical_goods: number
    is_collection?: boolean  // if true then no delivery address
}


export interface FieldOrderSummary {
    label: string
    label_class?: string
    quantity: number
    styleField: Record<string, string>
    price_total_old?: number
    price_total: number | string  // 100 | 'free'
    is_tbc?: boolean
    price_total_class?: string
    information_icon?: string
    information?: string
    slot_name?: string  // 'shipping'
    information_icon_button? : string
    currency: {
        code: string
        symbol: string
    }
}


// Box Stats in Pallet Delivery
export interface BoxStats {
    delivery_state: Icon
    is_platform: boolean
    is_collection: boolean
    platform_customer: object
    fulfilment_customer: {
        address: AddressManagement
        customer: {
            slug: string
            reference: string
            name: string
            contact_name: string
            company_name: string
            location: string[]
            email: string
            phone: string
            created_at: string
        }
        fulfilment: {
            name: string
            slug: string
        }
        slug: string
        number_pallet_deliveries: number
        number_pallet_returns: number
        number_pallets: number
        number_pallets_state_received: number
        number_stored_items: number
        radioTabs: {
            dropshipping: boolean
            items_storage: boolean
            pallets_storage: boolean
        }
    }
    invoice:{
        reference: string,
        route: routeType
    }
    order_summary: FieldOrderSummary[][]
    platform?: {
        name: string
        code: string
    }
    parcels: {
        weight: number
        dimensions: number[]
        pallet_org_stock_id?: number | null
    }[]
    usual_parcel_dimensions?: number[]
    pallet_types?: { id: number; code: string; name: string }[]
    customer_shipping?: CustomerShipping
    leaflets?: PalletReturnLeaflets | null
    print_all_route?: routeType | null
}

export interface PalletReturnLeaflets {
    items: {
        id: number
        name: string
        type_label: string
        state: string
        printable: boolean
    }[]
}

export interface CustomerShipping {
    courier: string | null
    courier_label: string | null
    courier_options: {
        name: string
        code: string
    }[]
    shipping_label: {
        name: string
        download_route: routeType
    } | null
}


// Pallet Delivery and Return notes
export interface PDRNotes {
    label: string
    note: string
    editable?: boolean
    bgColor?: string
    textColor?: string
    color?: string
    lockMessage?: string
    warning?: string
    information?: string
    field: string  // customer_notes, public_notes, internal_notes
    pdf_preview?: {
        label: string
        route: routeType
    } | null
}


export interface UploadPallet {
    event: string
    channel: string
    required_fields: string[]
    template: {
        label: string
    }
    route: {
        upload: routeType
        history: routeType
        download: routeType
    }
}
