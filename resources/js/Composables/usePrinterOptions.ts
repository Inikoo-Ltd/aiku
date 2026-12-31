/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

import axios from "axios"
import { computed, ref } from "vue"
import { ctrans } from "@/Composables/useTrans"
import type { PrinterOption } from "@/types/PrintStation"

const requests = new Map<string, Promise<PrinterOption[]>>()

const fetchPrinters = (url: string): Promise<PrinterOption[]> => {
	if (!requests.has(url)) {
		requests.set(url, axios.get(url).then(({ data }) => data).finally(() => requests.delete(url)))
	}

	return requests.get(url) as Promise<PrinterOption[]>
}

export const usePrinterOptions = (url: () => string | null) => {
	const options = ref<PrinterOption[] | null>(null)
	const isLoading = ref(false)
	const loadError = ref<string | null>(null)

	const load = async () => {
		const from = url()
		if (!from || options.value || isLoading.value) {
			return
		}
		isLoading.value = true
		loadError.value = null
		try {
			options.value = await fetchPrinters(from)
		} catch {
			loadError.value = ctrans("The printers could not be loaded, open the list to try again")
		} finally {
			isLoading.value = false
		}
	}

	const replaceableOptions = (current: number | null) => {
		const known = (options.value ?? [])
			.filter((option) => !option.is_virtual || option.value === current)
			.map((option) => ({ value: option.value, label: `[${option.value}] ${option.name} (${option.computer})` }))

		return current !== null && !known.some((option) => option.value === current) ? [{ value: current, label: `[${current}]` }, ...known] : known
	}

	return { options: computed(() => options.value ?? []), isLoading, loadError, load, replaceableOptions }
}

export const firstErrorOf = (error: unknown, otherwise: string): string => {
	const errors = axios.isAxiosError(error) && error.response?.status === 422 ? error.response.data?.errors : null

	return errors ? String(Object.values(errors as Record<string, string[]>)[0]?.[0] ?? otherwise) : otherwise
}
