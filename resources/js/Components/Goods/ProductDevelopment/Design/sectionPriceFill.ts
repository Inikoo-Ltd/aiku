export interface PriceFill {
    cost: number | null
    units_per_carton: number | null
}

export const refillPrice = (current: PriceFill, prefilled: PriceFill, shared: PriceFill): PriceFill => ({
    cost: current.cost === prefilled.cost ? shared.cost : current.cost,
    units_per_carton: current.units_per_carton === prefilled.units_per_carton ? shared.units_per_carton : current.units_per_carton,
})
