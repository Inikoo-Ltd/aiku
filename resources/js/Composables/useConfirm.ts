/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 16:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import { onBeforeUnmount, onMounted, ref, shallowRef } from "vue"

type ConfirmationButton = { label?: string, severity?: string, [key: string]: unknown }

export type ConfirmationOptions = {
    group?: string
    target?: EventTarget | null
    header?: string
    message?: string
    icon?: any
    acceptLabel?: string
    rejectLabel?: string
    acceptProps?: ConfirmationButton
    rejectProps?: ConfirmationButton
    accept?: () => void
    reject?: () => void
    onHide?: () => void
    [key: string]: any
}

type ConfirmationKind = "dialog" | "popup"

type ConfirmationHost = {
    kind: ConfirmationKind
    group: () => string | undefined
    open: (options: ConfirmationOptions) => void
    close: () => void
}

const hosts: ConfirmationHost[] = []

const hostOf = (options: ConfirmationOptions): ConfirmationHost | undefined => {
    const sameGroup = hosts.filter((host) => host.group() === options.group)
    const kind: ConfirmationKind = options.target ? "popup" : "dialog"

    return sameGroup.filter((host) => host.kind === kind).at(-1) ?? sameGroup.at(-1)
}

const confirmation = {
    require: (options: ConfirmationOptions): void => hostOf(options)?.open(options),
    close: (): void => hosts.forEach((host) => host.close()),
}

export const useConfirm = () => confirmation

export const createConfirmationHost = (kind: ConfirmationKind, group: () => string | undefined) => {
    const options = shallowRef<ConfirmationOptions>({})
    const isVisible = ref(false)

    const host: ConfirmationHost = {
        kind,
        group,
        open: (requested) => {
            options.value = requested
            isVisible.value = true
        },
        close: () => {
            isVisible.value = false
        },
    }

    const answer = (callback: "accept" | "reject" | "onHide") => (): void => {
        if (!isVisible.value) {
            return
        }
        isVisible.value = false
        options.value[callback]?.()
    }

    return {
        options,
        isVisible,
        accept: answer("accept"),
        reject: answer("reject"),
        dismiss: answer("onHide"),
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
