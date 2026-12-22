<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 20 Mar 2023 23:18:59 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import {Link} from '@inertiajs/vue3';
import Table from '@/Components/Table/Table.vue';

defineProps<{
    data: object,
    tab?:string,
}>()


function postRoomRoute(postRoom: {}) {
      switch (route().current()) {
          case 'grp.overview.comms-marketing.post-rooms.index':
            return route(
                    'grp.overview.comms-marketing.post-rooms.show',
                    [postRoom.slug])
          default:
              return null
      }
  }

</script>

<template>
    <Table :resource="data" :name="tab">
      <template #cell(name)="{ item: postRoom }">
          <Link :href="postRoomRoute(postRoom)" class="primaryLink">
              {{ postRoom["name"] }}
          </Link>
      </template>
    </Table>
</template>

