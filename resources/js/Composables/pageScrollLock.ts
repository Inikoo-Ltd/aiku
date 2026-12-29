/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 13:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

let lockCount = 0
let previousOverflow = ""
let previousPaddingRight = ""

export const lockPageScroll = (): void => {
    if (lockCount === 0) {
        const { style } = document.body
        const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth
        previousOverflow = style.overflow
        previousPaddingRight = style.paddingRight
        style.overflow = "hidden"
        if (scrollbarWidth > 0) {
            style.paddingRight = `${scrollbarWidth}px`
        }
    }
    lockCount++
}

export const unlockPageScroll = (): void => {
    if (lockCount === 0) {
        return
    }
    lockCount--
    if (lockCount === 0) {
        document.body.style.overflow = previousOverflow
        document.body.style.paddingRight = previousPaddingRight
    }
}
