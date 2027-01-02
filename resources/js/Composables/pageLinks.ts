export interface PageLink {
    url: string | null
    label: string
    active: boolean
}

export interface PageLinks {
    total: number
    per_page: number
    from: number | null
    to: number | null
    links: PageLink[]
    prev_page_url: string | null
    next_page_url: string | null
}

export interface Paginated<Row> extends PageLinks {
    data: Row[]
}

const linkTo = (page: number): string => `#page=${page}`

export const pageOfLink = (url: string | null | undefined): number | null => {
    const page = Number(/[?&#]page=(\d+)/.exec(url ?? "")?.[1])

    return page > 0 ? page : null
}

export const pageLinksFor = (page: number, perPage: number, total: number): PageLinks => {
    const pages = Math.ceil(total / perPage)

    return {
        total,
        per_page: perPage,
        from: (page - 1) * perPage + 1,
        to: Math.min(page * perPage, total),
        links: Array.from({ length: pages }, (_, index) => ({ url: linkTo(index + 1), label: String(index + 1), active: index + 1 === page })),
        prev_page_url: page > 1 ? linkTo(page - 1) : null,
        next_page_url: page < pages ? linkTo(page + 1) : null,
    }
}
