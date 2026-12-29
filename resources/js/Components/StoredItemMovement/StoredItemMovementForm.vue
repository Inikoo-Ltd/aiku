<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 20 Mar 2023 23:18:59 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { themeInk } from "@/Composables/useNavigationTheme"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPlus } from "@fas"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import SelectQuery from "@/Components/SelectQuery.vue"
import { get } from 'lodash-es'
import { routeType } from "@/types/route"
import { useLayoutStore } from '@/Stores/layout'

library.add(faPlus)
const props = defineProps<{
    form: {}
    locationRoute: {
        index: routeType
    }
    palletRoute: {
        index: routeType
    }
    pallet: {}
}>()

const emits = defineEmits<{
    (e: 'onSave'): void
}>()


const layout = useLayoutStore()


const onSubmit = () => {
    const data = props.form.data()
    const finalData = data.type != 'location' ? { pallet_id: data.pallet_id, quantity: data.quantity, from_pallet_id: props.pallet.id } : { location_id: data.location_id, quantity: data.quantity, from_pallet_id: props.pallet.id }
    emits('onSave', finalData)
}

</script>


<template>
    <div>
        <label class="block text-sm font-medium text-gray-700">{{ ctrans("Type") }}</label>
        <div class="flex flex-auto justify-evenly border rounded-md w-full mt-1">
            <button class="border-none px-2 py-1 rounded-md w-full"
                :class="form.type == 'pallet' ? 'bg-color-theme text-white' : null">
                <input type="radio" class="hidden" id="pallet" value="pallet" v-model="form.type" />
                <label for="pallet"
                    class="cursor-pointer transition-colors duration-300 ease-in-out px-2 py-1 rounded-md flex justify-center"
                    :style="{color: themeInk(layout?.app?.theme[4])}"
                >
                    {{ ctrans("Pallet") }}
                </label>
            </button>

            <button class="border-none px-2 py-1 rounded-md w-full"
                :class="form.type == 'location' ? 'bg-color-theme text-white' : null">
                <input type="radio" class="hidden" id="location" value="location" v-model="form.type" />
                <label for="location" class="cursor-pointer transition-colors duration-300 ease-in-out px-2 py-1 rounded-md flex justify-center"
                    :style="{color: themeInk(layout?.app?.theme[4])}"
                >
                    {{ ctrans("Location") }}
                </label>
            </button>
        </div>
    </div>

    <div v-if="form.type == 'pallet'">
        <label class="block text-sm font-medium text-gray-700">{{ ctrans("Move to Pallet:") }}</label>
        <div class="mt-1">
            <SelectQuery :urlRoute="route(palletRoute.index.name, palletRoute.index.parameters)" :value="form"
                :placeholder="ctrans('Select Pallet')" :required="true" :trackBy="'reference'" :label="'reference'"
                :valueProp="'id'" :closeOnSelect="true" :clearOnSearch="false" :fieldName="'pallet_id'" />
        </div>
        <p v-if="get(form, ['errors', 'pallet_id'])" class="mt-2 text-sm text-red-600">{{ form.errors.pallet_id }}</p>
    </div>

    <div v-else-if="form.type == 'location'">
        <label class="block text-sm font-medium text-gray-700">{{ ctrans("Move to Location") }}</label>
        <div class="mt-1">
            <SelectQuery
                :urlRoute="route(locationRoute.index.name, { ...locationRoute.index.parameters, pallet: pallet.id })"
                :value="form" :placeholder="ctrans('Select Locations')" :required="true" :trackBy="'code'" :label="'code'"
                :valueProp="'id'" :closeOnSelect="true" :clearOnSearch="false" :fieldName="'location_id'" />
        </div>
        <p v-if="get(form, ['errors', 'location_id'])" class="mt-2 text-sm text-red-600">{{ form.errors.location_id }}
        </p>
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700">{{ ctrans("Quantity") }}</label>
        <div class="mt-1">
            <input v-model="form.quantity" id="quantity" name="quantity" :autofocus="true" type="number"
                autocomplete="quantity" :required="true" :min="1"
                class="appearance-none block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm placeholder-gray-400 focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm" />
        </div>
        <p v-if="get(form, ['errors', 'quantity'])" class="mt-2 text-sm text-red-600">{{ form.errors.quantity }}</p>
    </div>

    <div class="space-y-2">
        <Button full label="move" :loading="props.form.processing" @click="onSubmit"> </Button>
    </div>
</template>

<style lang="scss">
.bg-color-theme {
    background-color: v-bind('layout?.app?.theme[4] + "33"') !important;
}
</style>
