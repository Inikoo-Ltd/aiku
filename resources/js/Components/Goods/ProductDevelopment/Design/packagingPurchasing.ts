import { routeType } from "@/types/route"

export interface SectionPurchasing {
    can_order: boolean
    can_price: boolean
    needs_quantity: boolean
    org_suppliers: { value: number, label: string }[]
    currency: string | null
    routes: Record<"supplier" | "supplier_options" | "order" | "prices", routeType>
}
