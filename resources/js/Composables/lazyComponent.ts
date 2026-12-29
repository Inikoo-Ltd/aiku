import { defineAsyncComponent, type Component } from "vue"

export const lazyComponent = (loader: () => Promise<any>): Component =>
    defineAsyncComponent({
        loader,
        onError(_error, retry, fail, attempts) {
            if (attempts >= 3) {
                fail()

                return
            }

            setTimeout(retry, attempts * 1000)
        },
    })
