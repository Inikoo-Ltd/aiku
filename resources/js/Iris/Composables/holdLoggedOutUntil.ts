import { computed } from "vue"

export const holdLoggedOutUntil = <T extends Record<string, any>>(layout: T, isReady: () => boolean): T => {
	const isLoggedIn = computed(() => (isReady() ? layout.iris?.is_logged_in : false))
	const heldIris = new WeakMap<object, object>()

	return new Proxy(layout, {
		get(target, key) {
			const value = Reflect.get(target, key)
			if (key !== "iris" || !value) {
				return value
			}
			if (!heldIris.has(value)) {
				heldIris.set(value, new Proxy(value, {
					get: (iris, irisKey) => (irisKey === "is_logged_in" ? isLoggedIn.value : Reflect.get(iris, irisKey)),
				}))
			}

			return heldIris.get(value)
		},
	})
}
