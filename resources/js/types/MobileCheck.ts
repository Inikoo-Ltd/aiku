export type MobileCheckView = "logged_out" | "logged_in"

export interface MobileCheck {
    subject: "webpage" | "header" | "menu" | "footer" | "banner" | "announcement"
    preview_url: string
    views: MobileCheckView[]
    can_skip: boolean
}

export interface PublishPopover {
    close: () => void
}

export type MobileCheckPayload =
    | { mobile_check: { confirmed: true, views: MobileCheckView[], checksum: string | null } }
    | { mobile_check_skip_reason: string }
