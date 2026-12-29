/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 27 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { computed, inject } from "vue"
import type { ColorValue } from "@/Components/Utils/colorValue"
import { layoutStructure } from "@/Composables/useLayoutStructure"

export type OrganisationOption = {
    id: number
    slug: string
    code: string
    label: string
}

type OrganisationColour = {
    organisation_id: number
    colour: string
}

export const useOrganisationColours = (form: () => Record<string, any>, fieldName: string, organisations: () => OrganisationOption[]) => {
    const layout = inject("layout", layoutStructure)

    const themes = computed<OrganisationColour[]>(() => form()[fieldName]?.themes ?? [])

    /*
     * The colours reach the app in a first load only prop, so without this the left navigation would
     * keep the colours it was given at page load until the next full reload.
     */
    const applyToLayout = (enabled: boolean, chosen: OrganisationColour[]) => {
        const colours: { [key: string]: string } = {}

        if (enabled) {
            chosen.forEach(({ organisation_id, colour }) => {
                const slug = organisations().find((organisation) => organisation.id === organisation_id)?.slug

                if (slug) {
                    colours[slug] = colour
                }
            })
        }

        layout.app.organisation_colours = colours
    }

    const setValue = (enabled: boolean, chosen: OrganisationColour[]) => {
        form()[fieldName] = { enabled, themes: chosen }
        applyToLayout(enabled, chosen)
    }

    const isEnabled = computed({
        get: () => !!form()[fieldName]?.enabled,
        set: (enabled: boolean) => setValue(enabled, themes.value),
    })

    const colourOf = (organisationId: number) => themes.value.find((theme) => theme.organisation_id === organisationId)?.colour

    const setColour = (organisationId: number, colour: string | null) => {
        const others = themes.value.filter((theme) => theme.organisation_id !== organisationId)

        setValue(!!colour || isEnabled.value, colour ? [...others, { organisation_id: organisationId, colour }] : others)
    }

    const setAllColours = (colour: string | null) =>
        setValue(!!colour || isEnabled.value, colour ? organisations().map(({ id }) => ({ organisation_id: id, colour })) : [])

    const onPickColour = (organisationId: number, picked: ColorValue) => {
        const colour = picked.hex?.slice(0, 7).toLowerCase()

        if (colour && /^#[0-9a-f]{6}$/.test(colour)) {
            setColour(organisationId, colour)
        }
    }

    return { isEnabled, colourOf, setColour, setAllColours, onPickColour }
}
