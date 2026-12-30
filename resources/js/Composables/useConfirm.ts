/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 16:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import type { IconProp } from "@fortawesome/fontawesome-svg-core"
import { onBeforeUnmount, onMounted, ref, shallowRef, type Ref } from "vue"

interface ConfirmationButton { label?: string, severity?: string, [key: string]: unknown }

export interface ConfirmationOptions {
    group?: string
    target?: EventTarget | null
    header?: string
    message?: string
    icon?: IconProp
    acceptLabel?: string
    rejectLabel?: string
    acceptProps?: ConfirmationButton
    rejectProps?: ConfirmationButton
    accept?: () => void
    reject?: () => void
    onHide?: () => void
    data?: { type?: string, [key: string]: unknown }
    [key: string]: unknown
}

type ConfirmationKind = "dialog" | "popup"

const createHost = (kind: ConfirmationKind, group: () => string | undefined, options: Ref<ConfirmationOptions>, isVisible: Ref<boolean>) => ({
    kind,
    group,
    open: (requested: ConfirmationOptions): void => {
        options.value = requested
        isVisible.value = true
    },
    close: (): void => {
        isVisible.value = false
    },
})

type ConfirmationHost = ReturnType<typeof createHost>

const hosts: ConfirmationHost[] = []

const hostOf = (options: ConfirmationOptions): ConfirmationHost | undefined => {
    const sameGroup = hosts.filter((host) => host.group() === options.group)
    const kind: ConfirmationKind = options.target ? "popup" : "dialog"

    return sameGroup.findLast((host) => host.kind === kind) ?? sameGroup.at(-1)
}

const confirmation = {
    require: (options: ConfirmationOptions): void => {
        hostOf(options)?.open(options)
    },
    close: (): void => {
        hosts.forEach((host) => { host.close() })
    },
}

export const useConfirm = () => confirmation

export const createConfirmationHost = (kind: ConfirmationKind, group: () => string | undefined) => {
    const options = shallowRef<ConfirmationOptions>({})
    const isVisible = ref(false)

    const host = createHost(kind, group, options, isVisible)

    const answer = (runCallback: () => void) => (): void => {
        if (!isVisible.value) {
            return
        }
        isVisible.value = false
        runCallback()
    }

    return {
        options,
        isVisible,
        accept: answer(() => { options.value.accept?.() }),
        reject: answer(() => { options.value.reject?.() }),
        dismiss: answer(() => { options.value.onHide?.() }),
        register: () => {
            hosts.push(host)
        },
        unregister: () => {
            const index = hosts.indexOf(host)
            if (index !== -1) {
                hosts.splice(index, 1)
            }
        },
    }
}

export const useConfirmationHost = (kind: ConfirmationKind, group: () => string | undefined) => {
    const { register, unregister, ...host } = createConfirmationHost(kind, group)

    onMounted(register)
    onBeforeUnmount(unregister)

    return host
}
