/*
 * Author Louis Perez
 * Created on 22-12-2026-17h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

import { computed, nextTick, ref } from "vue"

export interface MentionablePerson {
    username: string
    name: string | null
    suggested?: boolean
    is_customer?: boolean
}

const MAX_SUGGESTIONS = 8

/** Picking a person while typing @ in a textarea: arrows move, Enter or Tab picks, Escape closes only the list. */
export function useMentionPicker(options: {
    element: () => HTMLTextAreaElement | null
    mentionable: () => MentionablePerson[] | undefined
    update: (value: string) => void
}) {
    const query = ref<string | null>(null)
    const activeIndex = ref(0)

    const suggestions = computed(() => {
        const people = options.mentionable()
        if (query.value === null || !people?.length) return []
        const typed = query.value.toLowerCase()
        const matches = (person: MentionablePerson) => person.username.toLowerCase().startsWith(typed) || (person.name ?? "").toLowerCase().split(" ").some((part) => part.startsWith(typed))
        const candidates = typed === "" ? people.filter((person) => person.suggested ?? true) : people.filter(matches)
        return [...candidates].sort((first, second) => Number(second.suggested ?? false) - Number(first.suggested ?? false)).slice(0, MAX_SUGGESTIONS)
    })

    const close = () => (query.value = null)

    const detect = () => {
        const element = options.element()
        if (!element) return
        const match = element.value.slice(0, element.selectionStart).match(/(?:^|[^\p{L}\p{N}._-])@([\p{L}\p{N}._-]*)$/u)
        query.value = match ? match[1] : null
        activeIndex.value = 0
    }

    const insert = (username: string) => {
        const element = options.element()
        if (!element || query.value === null) return
        const caret = element.selectionStart
        const start = caret - query.value.length
        options.update(element.value.slice(0, start) + username + " " + element.value.slice(caret))
        close()
        nextTick(() => {
            element.focus()
            element.selectionStart = element.selectionEnd = start + username.length + 1
        })
    }

    const onKeydown = (event: KeyboardEvent) => {
        const count = suggestions.value.length
        if (!count) return
        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            event.preventDefault()
            activeIndex.value = (activeIndex.value + (event.key === "ArrowDown" ? 1 : count - 1)) % count
        } else if (event.key === "Enter" || event.key === "Tab") {
            event.preventDefault()
            insert(suggestions.value[activeIndex.value].username)
        } else if (event.key === "Escape") {
            event.stopPropagation()
            close()
        }
    }

    return { suggestions, activeIndex, close, detect, insert, onKeydown }
}
