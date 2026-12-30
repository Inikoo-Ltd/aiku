export interface InsertFile {
    id: number
    media_id: number
    name: string
    mime_type: string | null
    uploaded_at: string | null
    can_be_picked: boolean
    is_default: boolean
    download_route: { name: string, parameters: Record<string, number> }
}

export interface InsertLeaflet {
    id: number
    label: string
    files: InsertFile[]
}
