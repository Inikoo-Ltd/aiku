export type FileRejection =
    | { reason: "type" | "size", name: string }
    | { reason: "limit" }

export interface FileSelectionRules {
    accept?: string | null
    maxFileSize?: number | null
    fileLimit?: number | null
}

const extensionOf = (name: string): string => `.${name.split(".").pop() ?? ""}`.toLowerCase()

const typeGroupOf = (type: string): string => type.slice(0, Math.max(0, type.indexOf("/")))

export const isAcceptedFile = (file: File, accept?: string | null): boolean => {
    const accepted = (accept ?? "").split(",").map((type) => type.trim().toLowerCase()).filter(Boolean)
    if (accepted.length === 0) {
        return true
    }

    return accepted.some((type) => type.endsWith("/*")
        ? typeGroupOf(file.type) === typeGroupOf(type)
        : file.type === type || extensionOf(file.name) === type)
}

const isSameFile = (one: File, other: File): boolean =>
    one.name === other.name && one.type === other.type && one.size === other.size

const rejectionOf = (file: File, rules: FileSelectionRules): FileRejection | null => {
    if (!isAcceptedFile(file, rules.accept)) {
        return { reason: "type", name: file.name }
    }
    if (rules.maxFileSize && file.size > rules.maxFileSize) {
        return { reason: "size", name: file.name }
    }

    return null
}

export const addFiles = (current: File[], incoming: File[], rules: FileSelectionRules): { files: File[], rejections: FileRejection[] } => {
    const files = [...current]
    const rejections: FileRejection[] = []
    let isOverLimit = false

    for (const file of incoming) {
        if (files.some((selected) => isSameFile(selected, file))) {
            continue
        }
        const rejection = rejectionOf(file, rules)
        if (rejection) {
            rejections.push(rejection)
        } else if (rules.fileLimit && files.length >= rules.fileLimit) {
            isOverLimit = true
        } else {
            files.push(file)
        }
    }

    return { files, rejections: isOverLimit ? [...rejections, { reason: "limit" }] : rejections }
}
