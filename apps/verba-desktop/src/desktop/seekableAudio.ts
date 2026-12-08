const MEASURE_WAIT_MS = 3000

export function makeSeekable(element: HTMLMediaElement): Promise<void> {
    return new Promise((resolve) => {
        const measure = () => {
            if (Number.isFinite(element.duration) && element.duration > 0) {
                resolve()
                return
            }
            const finish = () => {
                element.removeEventListener("durationchange", onDuration)
                clearTimeout(giveUp)
                element.currentTime = 0
                resolve()
            }
            const onDuration = () => {
                if (Number.isFinite(element.duration)) {
                    finish()
                }
            }
            const giveUp = setTimeout(finish, MEASURE_WAIT_MS)
            element.addEventListener("durationchange", onDuration)
            element.currentTime = Number.MAX_SAFE_INTEGER
        }
        if (element.readyState >= HTMLMediaElement.HAVE_METADATA) {
            measure()
        } else {
            element.addEventListener("loadedmetadata", measure, { once: true })
            element.addEventListener("error", () => resolve(), { once: true })
        }
    })
}
