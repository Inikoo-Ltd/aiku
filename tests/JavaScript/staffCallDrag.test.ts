import assert from "node:assert/strict"
import test from "node:test"
import { clampPanelOffset, isDragHandleTarget } from "../../resources/js/Components/Messaging/Call/staffCallDrag.ts"

const viewport = { width: 1280, height: 800 }
const restingPanel = { left: 884, top: 488, width: 384, height: 300 }

test("a drag inside the screen keeps the wanted offset", () => {
    assert.deepEqual(clampPanelOffset({ x: -400, y: -200 }, { x: 0, y: 0 }, restingPanel, viewport), { x: -400, y: -200 })
})

test("a drag past the left and top edges stops at the margin", () => {
    assert.deepEqual(clampPanelOffset({ x: -5000, y: -5000 }, { x: 0, y: 0 }, restingPanel, viewport), { x: -880, y: -484 })
})

test("a drag past the right and bottom edges stops at the margin", () => {
    assert.deepEqual(clampPanelOffset({ x: 500, y: 500 }, { x: 0, y: 0 }, restingPanel, viewport), { x: 8, y: 8 })
})

test("the panel's current offset is taken out of its measured position", () => {
    const movedPanel = { ...restingPanel, left: restingPanel.left - 300, top: restingPanel.top - 100 }
    assert.deepEqual(clampPanelOffset({ x: -5000, y: 0 }, { x: -300, y: -100 }, movedPanel, viewport), { x: -880, y: 0 })
})

test("a smaller window pulls a dragged panel back on screen", () => {
    const movedPanel = { ...restingPanel, left: restingPanel.left - 880, top: restingPanel.top - 484 }
    const shrunkViewport = { width: 1280, height: 400 }
    assert.deepEqual(clampPanelOffset({ x: -880, y: -484 }, { x: -880, y: -484 }, movedPanel, shrunkViewport), { x: -880, y: -484 })
    const lowPanel = { left: 4, top: 300, width: 384, height: 300 }
    assert.deepEqual(clampPanelOffset({ x: -880, y: 0 }, { x: -880, y: 0 }, lowPanel, shrunkViewport), { x: -880, y: -204 })
})

test("a panel bigger than the screen sticks to the top left margin", () => {
    const tallPanel = { left: 884, top: 0, width: 384, height: 1000 }
    assert.deepEqual(clampPanelOffset({ x: 0, y: 200 }, { x: 0, y: 0 }, tallPanel, viewport), { x: 0, y: 4 })
})

test("buttons and links in the header do not start a drag", () => {
    const element = (isControl: boolean) => ({ closest: () => (isControl ? {} : null) }) as unknown as EventTarget
    assert.equal(isDragHandleTarget(element(true)), false)
    assert.equal(isDragHandleTarget(element(false)), true)
    assert.equal(isDragHandleTarget(null), true)
})
