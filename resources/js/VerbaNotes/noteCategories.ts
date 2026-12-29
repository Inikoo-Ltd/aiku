/*
 * Author Louis Perez
 * Created on 29-12-2026-14h-30m
 * Github: https://github.com/louis-perez
 * Copyright: 2026
 */

import { reactive, ref } from "vue"
import { CLOSED_NOTE_CATEGORIES } from "@/VerbaNotes/closedCategories"
import { api } from "@/VerbaNotes/notesStore"

const ask = () => api<{ data: NoteCategory[] }>("GET", "/categories")
const send = (categories: NoteCategory[]) => api<{ data: NoteCategory[] }>("PUT", "/categories", { categories })

/** The categories of a person's normal notes. The Hidden folder has none: aiku can read the names. */
export interface NoteCategory {
    id: string
    name: string
    items: string[]
}

export const NAME_LENGTH = 40
const MOST = 30
export const OTHER_NOTES = "other"

export const categories = reactive({ list: [] as NoteCategory[], isLoaded: false, hasProblem: false })

let confirmed: NoteCategory[] = []
let waiting: NoteCategory[] | null = null
let isSending = false
let isStale = false
let saves = 0
let asked = 0
let person = 0

function accept(list: NoteCategory[]) {
    confirmed = list
    categories.list = list
    categories.isLoaded = true
}

export function forgetCategories() {
    person++
    confirmed = []
    waiting = null
    isSending = false
    isStale = false
    Object.assign(categories, { list: [], isLoaded: false, hasProblem: false })
}

export async function refreshCategories() {
    if (isSending) {
        isStale = true
        return
    }
    const turn = ++asked
    const before = saves
    const who = person
    const { data } = await ask()
    if (turn === asked && before === saves && who === person) {
        accept(data)
    }
}

async function sendWaiting() {
    const who = person
    isSending = true
    while (waiting) {
        const list: NoteCategory[] = waiting
        waiting = null
        let saved: NoteCategory[] | null = null
        try {
            saved = (await send(list)).data
        } catch {
            isStale = true
        }
        if (who !== person) {
            return
        }
        confirmed = saved ?? confirmed
        categories.hasProblem = !saved && !waiting
    }
    isSending = false
    categories.list = confirmed
    if (isStale) {
        isStale = false
        await refreshCategories().catch(() => undefined)
    }
}

function save(next: NoteCategory[]) {
    if (!categories.isLoaded) {
        return
    }
    saves++
    waiting = next
    categories.list = next
    categories.hasProblem = false
    if (!isSending) {
        void sendWaiting()
    }
}

export const withinLimit = (name: string) => [...name].slice(0, NAME_LENGTH).join("")
const cleanName = (name: string) => withinLimit(name.trim()).trim()
const without = (noteId?: string | null) => categories.list.map((category) => ({ ...category, items: category.items.filter((item) => item !== noteId) }))
const newId = () => `c${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`

export const categoryOf = (noteId: string) => categories.list.find((category) => category.items.includes(noteId)) ?? null
export const canAddCategory = () => categories.isLoaded && categories.list.length < MOST

export function createCategory(name: string, noteId?: string | null) {
    if (cleanName(name) && canAddCategory()) {
        save([...without(noteId), { id: newId(), name: cleanName(name), items: noteId ? [noteId] : [] }])
    }
}

export function renameCategory(id: string, name: string) {
    const category = categories.list.find((candidate) => candidate.id === id)
    if (category && cleanName(name) && cleanName(name) !== category.name) {
        save(categories.list.map((candidate) => (candidate.id === id ? { ...candidate, name: cleanName(name) } : candidate)))
    }
}

export function moveCategory(id: string, step: 1 | -1) {
    const next = [...categories.list]
    const from = next.findIndex((category) => category.id === id)
    if (from < 0 || !next[from + step]) {
        return
    }
    ;[next[from], next[from + step]] = [next[from + step], next[from]]
    save(next)
}

export const deleteCategory = (id: string) => save(categories.list.filter((category) => category.id !== id))

export function moveNoteToCategory(noteId: string, id: string | null) {
    if ((categoryOf(noteId)?.id ?? null) === id || (id && !categories.list.some((category) => category.id === id))) {
        return
    }
    save(without(noteId).map((category) => (category.id === id ? { ...category, items: [...category.items, noteId] } : category)))
}

export interface NoteGroup<Row> {
    id: string
    category: NoteCategory | null
    rows: Row[]
}

export function groupedByCategory<Row extends { id: string }>(rows: Row[], hasCategories: boolean, isSearching: boolean): NoteGroup<Row>[] {
    if (!hasCategories || !categories.list.length) {
        return [{ id: OTHER_NOTES, category: null, rows }]
    }
    const placeOf = new Map(categories.list.flatMap((category) => category.items.map((item) => [item, category.id] as const)))
    const groups: NoteGroup<Row>[] = categories.list.map((category) => ({ id: category.id, category, rows: rows.filter((row) => placeOf.get(row.id) === category.id) }))
    groups.push({ id: OTHER_NOTES, category: null, rows: rows.filter((row) => !placeOf.has(row.id)) })
    return isSearching ? groups.filter((group) => group.rows.length) : groups
}

function readClosed(): string[] {
    try {
        const stored = JSON.parse(localStorage.getItem(CLOSED_NOTE_CATEGORIES) ?? "[]")
        return Array.isArray(stored) ? stored.filter((id) => typeof id === "string") : []
    } catch {
        return []
    }
}

const closed = ref(readClosed())

export const isClosed = (id: string) => closed.value.includes(id)

export const toggleClosed = (id: string) => keepClosed(isClosed(id) ? closed.value.filter((other) => other !== id) : [...closed.value, id])

export const forgetClosed = () => keepClosed([])

function keepClosed(ids: string[]) {
    closed.value = ids
    try {
        localStorage.setItem(CLOSED_NOTE_CATEGORIES, JSON.stringify(closed.value))
    } catch {
        return
    }
}
