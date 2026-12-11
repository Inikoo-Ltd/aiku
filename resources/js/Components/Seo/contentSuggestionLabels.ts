/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

import { ctrans } from "@/Composables/useTrans"

/* Labels of the AI title and meta description suggestions: on a webpage and in the Content tab of an SEO site (INI-715) */

export const contentSuggestionFieldLabels = (): Record<string, string> => ({
    title: ctrans("Page title"),
    description: ctrans("Meta description"),
})

export const contentSuggestionReasonLabels = (): Record<string, string> => ({
    requested: ctrans("Asked for"),
    low_ctr: ctrans("Many Google impressions, few clicks"),
    missing_title: ctrans("Audit: no title"),
    missing_meta_description: ctrans("Audit: no meta description"),
    duplicate_title: ctrans("Audit: title used by other pages"),
    duplicate_meta_description: ctrans("Audit: meta description used by other pages"),
    title_too_long: ctrans("Audit: title too long"),
    title_too_short: ctrans("Audit: title too short"),
    meta_description_too_long: ctrans("Audit: meta description too long"),
    meta_description_too_short: ctrans("Audit: meta description too short"),
})
