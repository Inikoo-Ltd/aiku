/*
    * Author: Vika Aqordi
    * Created on: 2026-11-30 10:48
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

export type AgentWarehouseGoodsReceipt = {
	reference: string
	slug: string
	received_at: string
	supplier_code: string | null
	purchase_order_reference: string | null
	purchase_order_slug: string | null
	quantity: number
}
