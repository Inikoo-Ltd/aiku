/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 09:03
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import test from "node:test"
import { createRenderer, defineComponent, nextTick, reactive, shallowRef } from "vue"
import { useChartCanvas, type ChartCanvasProps } from "../../resources/js/Composables/useChartCanvas.ts"

type FakeChart = { canvas: unknown, configuration: any, isDestroyed: boolean }

const { createApp } = createRenderer<any, any>({
	createElement: () => ({}),
	createText: () => ({}),
	createComment: () => ({}),
	setText: () => {},
	setElementText: () => {},
	insert: () => {},
	remove: () => {},
	parentNode: () => null,
	nextSibling: () => null,
	patchProp: () => {},
})

const settle = async () => {
	await nextTick()
	await new Promise((resolve) => setImmediate(resolve))
}

const lineData = () => ({ labels: ["Mon", "Tue"], datasets: [{ data: [1, 2] }] })

const mountChart = (initial: ChartCanvasProps = {}) => {
	const charts: FakeChart[] = []
	const pendingLoads: (() => void)[] = []
	const canvasElement = {} as HTMLCanvasElement
	const props = reactive({ type: "line", data: lineData(), options: { responsive: true }, ...initial }) as any

	class ChartJs {
		record: FakeChart
		constructor(canvas: unknown, configuration: unknown) {
			this.record = { canvas, configuration, isDestroyed: false }
			charts.push(this.record)
		}
		destroy() {
			this.record.isDestroyed = true
		}
	}

	const loadChart = () => new Promise<any>((resolve) => pendingLoads.push(() => resolve(ChartJs)))
	const app = createApp(defineComponent({
		setup() {
			useChartCanvas(shallowRef(canvasElement), props, loadChart)
			return () => null
		},
	}))
	app.mount({})

	const finishLoading = async () => {
		await nextTick()
		pendingLoads.splice(0).forEach((resolve) => resolve())
		await settle()
	}

	return { app, props, charts, canvasElement, finishLoading, alive: () => charts.filter((chart) => !chart.isDestroyed) }
}

test("draws one chart with the type, data, options and plugins of the page", async () => {
	const plugins = [{ id: "centre" }]
	const { charts, props, canvasElement, finishLoading } = mountChart({ type: "doughnut", plugins })
	assert.equal(charts.length, 0)

	await finishLoading()

	assert.equal(charts.length, 1)
	assert.equal(charts[0].canvas, canvasElement)
	assert.equal(charts[0].configuration.type, "doughnut")
	assert.equal(charts[0].configuration.data, props.data)
	assert.equal(charts[0].configuration.options, props.options)
	assert.deepEqual(charts[0].configuration.plugins, plugins)
})

const changes: Record<string, (props: any) => void> = {
	"new data": (props) => (props.data = lineData()),
	"a value inside the data": (props) => (props.data.datasets[0].data[1] = 9),
	"a new type": (props) => (props.type = "bar"),
	"new options": (props) => (props.options = { responsive: false }),
}

Object.entries(changes).forEach(([name, change]) => {
	test(`${name} replaces the chart and destroys the old one`, async () => {
		const { charts, props, finishLoading, alive } = mountChart()
		await finishLoading()

		change(props)
		await finishLoading()

		assert.equal(charts.length, 2)
		assert.equal(charts[0].isDestroyed, true)
		assert.equal(alive().length, 1)
	})
})

test("new plugins alone do not redraw the chart", async () => {
	const { charts, props, finishLoading } = mountChart()
	await finishLoading()

	props.plugins = [{ id: "late" }]
	await finishLoading()

	assert.equal(charts.length, 1)
})

test("changes that arrive while Chart.js loads give one chart with the latest data", async () => {
	const { charts, props, finishLoading } = mountChart()
	props.data = lineData()
	await nextTick()
	const latest = lineData()
	latest.datasets[0].data = [7, 8]
	props.data = latest
	props.type = "bar"

	await finishLoading()

	assert.equal(charts.length, 1)
	assert.equal(charts[0].configuration.type, "bar")
	assert.deepEqual(charts[0].configuration.data.datasets[0].data, [7, 8])
})

test("leaving the page destroys the chart", async () => {
	const { app, charts, finishLoading } = mountChart()
	await finishLoading()

	app.unmount()

	assert.equal(charts[0].isDestroyed, true)
})

test("leaving the page before Chart.js has loaded draws nothing", async () => {
	const { app, charts, finishLoading } = mountChart()
	app.unmount()

	await finishLoading()

	assert.equal(charts.length, 0)
})
