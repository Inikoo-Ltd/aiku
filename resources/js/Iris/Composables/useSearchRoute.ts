import { ctrans } from "@/Composables/useTrans"

export const searchRoute = (name: 'catalogue' | 'catalogue_page' | 'click' | 'featured_items'): string => {
    const irisRouteName = `iris.json.search.${name}`

    return route().has(irisRouteName as any) ? irisRouteName : `retina.json.search.${name}`
}

const searchQueryMaxLength = 100

export const searchTooLong = (query?: string | null): string => [...(query ?? "").trim()].length > searchQueryMaxLength
    ? ctrans("That text is too long to search. Type a product code or a few words.")
    : ""
