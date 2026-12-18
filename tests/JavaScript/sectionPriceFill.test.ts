import assert from "node:assert/strict"
import test from "node:test"
import { refillPrice } from "../../resources/js/Components/Goods/ProductDevelopment/Design/sectionPriceFill.ts"

const differentCosts = { cost: null, units_per_carton: 3000 }
const sameCosts = { cost: 0.75, units_per_carton: 3000 }

test("unticking until the SKUs share one cost fills the cost", () => {
	assert.deepEqual(refillPrice(differentCosts, differentCosts, sameCosts), sameCosts)
})

test("ticking an SKU with another cost again empties the filled cost", () => {
	assert.deepEqual(refillPrice(sameCosts, sameCosts, differentCosts), differentCosts)
})

test("a cost or carton size the buyer typed is kept whatever is ticked", () => {
	const typed = { cost: 0.9, units_per_carton: 2500 }
	assert.deepEqual(refillPrice(typed, sameCosts, differentCosts), typed)
	assert.deepEqual(refillPrice(typed, differentCosts, sameCosts), typed)
})
