/*
 * Author Louis Perez
 * Created on 22-12-2026-17h-35m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

const WAIT_MS = 15000
const HIGHLIGHT_MS = 2500
const HIGHLIGHT = ["rounded-md", "ring-2", "ring-[var(--app-accent)]", "ring-offset-4", "ring-offset-white"]

/**
 * Waits for an element to be on screen (its tab or thread may still be loading), scrolls to it and outlines it until
 * it has been in view for a moment. The element takes focus, not a field inside it, so no phone keyboard opens.
 */
export function revealElement(id: string) {
    const startedAt = Date.now()
    const reveal = () => {
        const element = document.getElementById(id)
        if (!element || element.offsetParent === null) {
            if (Date.now() - startedAt < WAIT_MS) {
                requestAnimationFrame(reveal)
            }
            return
        }
        element.scrollIntoView({ behavior: "smooth", block: "center" })
        element.focus({ preventScroll: true })
        element.classList.add(...HIGHLIGHT)
        new IntersectionObserver(([entry], observer) => {
            if (entry.isIntersecting) {
                observer.disconnect()
                setTimeout(() => element.classList.remove(...HIGHLIGHT), HIGHLIGHT_MS)
            }
        }).observe(element)
    }
    requestAnimationFrame(reveal)
}
