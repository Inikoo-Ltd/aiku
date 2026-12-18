import { routeType } from "@/types/route"
import { ctrans } from "@/Composables/useTrans"

export interface SectionPurchasing {
    can_order: boolean
    order_locked?: string | null
    can_price: boolean
    needs_quantity: boolean
    org_suppliers: { value: number, label: string }[]
    organisations_without_rights: string[]
    currency: string | null
    routes: Record<"supplier" | "supplier_options" | "order" | "prices", routeType>
}

export const noOrganisationReason = (purchasing: SectionPurchasing): string => purchasing.organisations_without_rights.length
    ? ctrans("This supplier is set up in :organisations, but you cannot edit purchasing there. Ask a purchasing manager to give you access or to order it.", { organisations: purchasing.organisations_without_rights.join(", ") })
    : ctrans("No organisation you buy for has this supplier set up yet.")
