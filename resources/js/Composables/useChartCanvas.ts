/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 09:03
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import type { Chart, ChartConfiguration, ChartData, ChartOptions, ChartType, Plugin } from "chart.js"
import { onBeforeUnmount, onMounted, watch, type Ref } from "vue"

export type ChartCanvasProps = {
	type?: ChartType
	data?: ChartData<any, any, any>
	options?: ChartOptions<any>
	plugins?: Plugin<any>[]
}

type ChartConstructor = new (canvas: HTMLCanvasElement, configuration: ChartConfiguration<any, any, any>) => Pick<Chart, "destroy">

const loadChartJs = async (): Promise<ChartConstructor> => (await import("chart.js/auto")).default

export const useChartCanvas = (canvas: Ref<HTMLCanvasElement | null>, props: ChartCanvasProps, loadChart = loadChartJs) => {
	let chart: Pick<Chart, "destroy"> | null = null
	let latestDraw = 0

	const destroy = () => {
		chart?.destroy()
		chart = null
	}

	const draw = async () => {
		const currentDraw = ++latestDraw
		const ChartJs = await loadChart()

		if (currentDraw !== latestDraw || !canvas.value) {
			return
		}

		destroy()
		chart = new ChartJs(canvas.value, {
			type: props.type as ChartType,
			data: props.data as ChartData,
			options: props.options,
			plugins: props.plugins,
		})
	}

	onMounted(draw)
	watch(() => props.data, draw, { deep: true })
	watch([() => props.type, () => props.options], draw)
	onBeforeUnmount(() => {
		latestDraw++
		destroy()
	})
}
