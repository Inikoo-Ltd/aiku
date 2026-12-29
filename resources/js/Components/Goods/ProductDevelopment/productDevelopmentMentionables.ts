/*
 * Author Louis Perez
 * Created on 22-12-2026-17h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

import type { ComputedRef, InjectionKey } from "vue"
import type { MentionablePerson } from "@/Composables/useMentionPicker"

/** The people who can be tagged on the open development, given by its page to the review notes inside its tabs. */
export const productDevelopmentMentionables: InjectionKey<ComputedRef<MentionablePerson[]>> = Symbol("productDevelopmentMentionables")
