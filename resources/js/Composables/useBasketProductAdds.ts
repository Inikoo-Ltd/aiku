import { onBeforeUnmount, ref } from "vue"
import { router } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { queueBasketVisit } from "@/Composables/queueBasketVisit"

export interface FailedProductAdd {
	message: string
	times: number
}

interface ProductAdd {
	method: "post" | "patch"
	url: string
	body: Record<string, any>
	only?: string[]
	preserveScroll?: boolean
	onAdded?: () => void
}

export const useBasketProductAdds = () => {
	const listLoadingProducts = ref<Record<string, string | null>>({})
	const listFailedProducts = ref<Record<string, FailedProductAdd>>({})

	let hasLeft = false

	const addProduct = (key: string, { method, url, body, only = [], preserveScroll = false, onAdded }: ProductAdd) => {
		const fail = (message: string) => {
			listLoadingProducts.value[key] = "error"
			listFailedProducts.value[key] = { message, times: (listFailedProducts.value[key]?.times ?? 0) + 1 }
		}

		let mustRefresh = false
		const failAndRefresh = (message: string) => {
			mustRefresh = true
			fail(message)
		}

		listLoadingProducts.value[key] = "loading"
		queueBasketVisit((finished) => hasLeft ? finished() : router[method](url, body, {
			only,
			preserveScroll,
			onStart: () => {
				if (listFailedProducts.value[key]) {
					listFailedProducts.value[key].message = ""
				}
			},
			onError: (errors) => fail(Object.values(errors)[0] || ctrans("Failed to add product to basket")),
			onNetworkError: () => {
				failAndRefresh(ctrans("Could not reach the server. Check your connection and try again."))

				return false
			},
			onHttpException: () => {
				failAndRefresh(ctrans("Failed to add product to basket"))

				return false
			},
			onCancel: () => failAndRefresh(ctrans("Could not reach the server. Check your connection and try again.")),
			onSuccess: () => {
				listLoadingProducts.value[key] = "success"
				onAdded?.()
			},
			onFinish: () => {
				const outcome = listLoadingProducts.value[key]
				setTimeout(() => {
					if (listLoadingProducts.value[key] === outcome) {
						listLoadingProducts.value[key] = null
					}
				}, 3000)

				if (!mustRefresh || hasLeft) {
					finished(outcome === "error")
					return
				}

				router.reload({ only, onNetworkError: () => false, onHttpException: () => false, onFinish: () => finished(true) })
			},
		}))
	}

	onBeforeUnmount(() => {
		hasLeft = true
	})

	return { listLoadingProducts, listFailedProducts, addProduct }
}
