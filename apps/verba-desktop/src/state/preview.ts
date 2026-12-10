import { reactive } from "vue"

export type PreviewKind = "image" | "pdf" | "docx" | "sheet" | "video"

export type PreviewItem = {
    url: string
    name: string
    size?: number | null
    kind: PreviewKind
}

type PreviewableFile = { url: string, name: string, size?: number | null, is_image?: boolean, is_video?: boolean, mime?: string | null }

const KINDS_BY_EXTENSION: Record<string, PreviewKind> = {
    pdf: "pdf",
    docx: "docx",
    xlsx: "sheet",
    xlsm: "sheet",
    xls: "sheet",
    ods: "sheet",
    csv: "sheet",
    png: "image",
    jpg: "image",
    jpeg: "image",
    gif: "image",
    webp: "image",
    bmp: "image",
    svg: "image",
}

export const preview = reactive({
    items: [] as PreviewItem[],
    index: -1,
})

export function extensionOf(name: string) {
    const dot = name.lastIndexOf(".")
    return dot > 0 ? name.slice(dot + 1).toLowerCase() : ""
}

export function previewKindOf(file: PreviewableFile): PreviewKind | null {
    if (file.is_video) {
        return null
    }
    if (file.is_image || file.mime?.startsWith("image/")) {
        return "image"
    }
    if (file.mime === "application/pdf") {
        return "pdf"
    }
    return KINDS_BY_EXTENSION[extensionOf(file.name)] ?? null
}

export function previewItemsOf(files: PreviewableFile[]): PreviewItem[] {
    return files.flatMap((file) => {
        const kind = previewKindOf(file)
        return kind ? [{ url: file.url, name: file.name, size: file.size, kind }] : []
    })
}

export function openPreview(items: PreviewItem[], url: string) {
    const index = items.findIndex((item) => item.url === url)
    if (index === -1) {
        return
    }
    preview.items = items
    preview.index = index
}

export function closePreview() {
    preview.index = -1
    preview.items = []
}

export function stepPreview(step: number) {
    if (preview.items.length < 2) {
        return
    }
    preview.index = (preview.index + step + preview.items.length) % preview.items.length
}
