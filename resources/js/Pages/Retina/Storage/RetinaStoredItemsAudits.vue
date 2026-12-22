

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 13 Jan 2025 15:25:44 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2025, Raul A Perusquia Flores
  -->

  <script setup lang="ts">
  import { Head, router } from '@inertiajs/vue3'
  import PageHeading from '@/Components/Headings/PageHeadingPublic.vue'
  import { capitalize } from "@/Composables/capitalize"
  import BoxNote from "@/Components/Pallet/BoxNote.vue"
  import BoxAuditStoredItems from '@/Components/Box/BoxAuditStoredItems.vue'

  import { PageHeadingTypes } from '@/types/PageHeading'
  import { library } from "@fortawesome/fontawesome-svg-core"
  import TableStoredItemsAudits from "@/Components/Tables/Grp/Org/Fulfilment/TableStoredItemsAudits.vue"

  import { PalletDelivery  } from '@/types/Pallet'
  import { routeType } from "@/types/route"

  import { faStickyNote, } from '@fal'
  library.add( faStickyNote, )

  const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    data: {}
  }>()
  </script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <TableStoredItemsAudits :data="data" />

</template>
