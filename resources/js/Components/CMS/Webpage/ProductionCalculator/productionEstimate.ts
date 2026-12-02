export type ProductionLevel = "white_label" | "library" | "bespoke"

export type ProductionEstimateInput = {
    product_type: string
    designs: number
    pieces: number
    is_new: boolean
}

export type ProductionEstimate = ProductionEstimateInput & {
    level: ProductionLevel
    next_level: ProductionLevel | null
    pieces_to_next_level: number | null
    batch_minimum: number
    bespoke_pieces_minimum: number
    bespoke_minimum: number
    needs_bespoke_for_new: boolean
    has_development_fee: boolean
    currency_code: string
    shows_prices: boolean
    price_per_piece_low?: number
    price_per_piece_high?: number
    per_design_low?: number
    per_design_high?: number
    total_low?: number
    total_high?: number
    development_fee?: number
    development_fee_total?: number
    estimate_low?: number
    estimate_high?: number
}

export type ProductionEnquiryResult = {
    estimate: ProductionEstimate
}

// ponytail: workshop preview only; the storefront always asks CalculateIrisProductionEstimate
export const demoProductionEstimate = (input: ProductionEstimateInput): ProductionEstimate => {
    const batchMinimum = 350
    const bespokeMinimum = 1000
    const bespokePiecesMinimum = Math.max(batchMinimum, Math.ceil(bespokeMinimum / 1.1))
    const level: ProductionLevel = input.pieces < batchMinimum ? "white_label" : input.pieces < bespokePiecesMinimum ? "library" : "bespoke"
    const nextLevel: ProductionLevel | null = level === "white_label" ? "library" : level === "library" ? "bespoke" : null
    const developmentFeeTotal = input.is_new && level === "bespoke" ? 150 * input.designs : 0

    return {
        ...input,
        level,
        next_level: nextLevel,
        pieces_to_next_level: nextLevel === "library" ? batchMinimum - input.pieces : nextLevel === "bespoke" ? bespokePiecesMinimum - input.pieces : null,
        batch_minimum: batchMinimum,
        bespoke_pieces_minimum: bespokePiecesMinimum,
        bespoke_minimum: bespokeMinimum,
        needs_bespoke_for_new: input.is_new && level !== "bespoke",
        has_development_fee: developmentFeeTotal > 0,
        currency_code: "GBP",
        shows_prices: true,
        price_per_piece_low: 1,
        price_per_piece_high: 1.2,
        per_design_low: input.pieces,
        per_design_high: input.pieces * 1.2,
        total_low: input.pieces * input.designs,
        total_high: input.pieces * input.designs * 1.2,
        development_fee: 150,
        development_fee_total: developmentFeeTotal,
        estimate_low: input.pieces * input.designs + developmentFeeTotal,
        estimate_high: input.pieces * input.designs * 1.2 + developmentFeeTotal,
    }
}

export const demoProductionEnquiry = async (input: ProductionEstimateInput): Promise<ProductionEnquiryResult> => ({
    estimate: demoProductionEstimate(input),
})
