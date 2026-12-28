<script setup lang="ts">
import { ref, inject } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faDollarSign, faImage, faUnlink, faGlobe } from '@fortawesome/free-solid-svg-icons'
import { library } from '@fortawesome/fontawesome-svg-core'
import { ctrans } from '@/Composables/useTrans'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import { router } from '@inertiajs/vue3'
import ProductCategoryCard from '@/Components/ProductCategoryCard.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { notify } from '@kyvg/vue3-notification'
import Modal from '@/Components/Utils/Modal.vue'
import CollectionSelector from '@/Components/DepartmentAndFamily/CollectionSelector.vue'
import { routeType } from '@/types/route'
import SalesAnalyticsCompact from '@/Components/Product/SalesAnalyticsCompact.vue'

library.add(faDollarSign, faImage, faUnlink, faGlobe)

const locale = inject('locale', aikuLocaleStructure)
const props = defineProps<{
  data: {
    id: number
    slug: string
    name?: string
    image?: string
    description?: string
    stats: Array<{
      label: string
      icon: string
      value: number
      meta: {
        value: number
        label: string
      }
    }>
    parent_departments: any[]
    parent_subdepartments: any[]
    routes: {
      attach_parent: { name: string; parameters: any }
      departments_route: { name: string; parameters: any }
      sub_departments_route: { name: string; parameters: any }
      detach_parent : routeType
    }
  }
  salesData?: object
}>()

const isModalOpenDepartment = ref(false)
const isModalOpenSubDepartment = ref(false)
const loading = ref(false)
const unassignLoadingIds = ref<number[]>([])

const UnassignCollectionFormWebpage = async (id: number) => {
  unassignLoadingIds.value.push(id)
  const url = route(props.data.routes.detach_parent.name,{
    ...props.data.routes.detach_parent.parameters,
    masterProductCategory: id,
  })

  router.delete(url, {
    onError: (error) => {
      notify({
        title: ctrans("Something went wrong."),
        text: error?.products || ctrans("Failed to remove collection."),
        type: "error",
      })
    },
    onSuccess: () => {
      notify({
        title: ctrans("Success!"),
        text: ctrans("Parent has been removed."),
        type: "success",
      })
    },
    onFinish: () => {
      unassignLoadingIds.value = unassignLoadingIds.value.filter(item => item !== id)
    },
  })
}

const attachToparent = async (key : string , data: { id: number }[]) => {
  loading.value = true
  const ids = data.map(item => item.id)

  router.post(
    route(props.data.routes.attach_parent.name, props.data.routes.attach_parent.parameters),
    { [key]: ids },
    {
      preserveScroll: true,
      onSuccess: () => {
        notify({
          title: ctrans('Success!'),
          text: ctrans('edit Webpages  successfully.'),
          type: 'success',
        })
        isModalOpenDepartment.value = false
        isModalOpenSubDepartment.value = false
      },
      onError: (errors) => {
        notify({
          title: ctrans('Error'),
          text: errors?.ids || ctrans('Failed edit webpages.'),
          type: 'error',
        })
      },
      onFinish: () => {
        loading.value = false
      },
    }
  )
}
</script>

<template>
  <div class="p-4 space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,3fr)_minmax(0,4fr)_minmax(0,3fr)] items-start gap-4 max-w-6xl">
      <!-- Info Card -->
      <div>
        <ProductCategoryCard subtle :data="data" />
      </div>

      <!-- Department List -->
      <div class="space-y-6">
        <!-- Department Card -->
        <div class="bg-white border border-gray-200 rounded-xl shadow p-4 space-y-4">
          <div>
            <div class="flex items-center justify-between">
              <h2 class="text-sm font-semibold text-gray-800">{{ ctrans("Department") }}</h2>
              <Button type="create" size="xs" v-if="data?.can_edit"  @click="isModalOpenDepartment = true" :label="ctrans('Department')" />
            </div>
            <hr class="mt-2 border-gray-200" />
          </div>

          <div v-if="data.parent_departments?.length" class="space-y-1 max-h-64 overflow-auto">
            <div v-for="dept in data.parent_departments" :key="dept.id" 
              class="flex items-center gap-3 bg-gray-50 border border-gray-200 rounded-md p-3 hover:shadow-sm transition">
              <div class="flex-1 min-w-0">
                <h3 class="text-sm font-medium text-gray-800 truncate">{{ dept.code || dept.name }}</h3>
                <p class="text-xs text-gray-500 line-clamp-2">{{ dept.name || 'No name' }}</p>
              </div>
              <Button type="negative" size="xs" :icon="faUnlink" v-tooltip="ctrans('Unassign')" v-if="data?.can_edit" 
                :loading="unassignLoadingIds.includes(dept.id)" @click="UnassignCollectionFormWebpage(dept.id)"
                class="shrink-0" />
            </div>
          </div>
          <div v-else class="text-xs text-gray-400 italic text-center py-2">
            {{ ctrans("No departments assigned.") }}
          </div>
        </div>

        <!-- Sub Department Card -->
        <div class="bg-white border border-gray-200 rounded-xl shadow p-4 space-y-4">
          <div>
            <div class="flex items-center justify-between">
              <h2 class="text-sm font-semibold text-gray-800">{{ ctrans("Sub Department") }}</h2>
              <Button type="create" size="xs" @click="isModalOpenSubDepartment = true"  v-if="data?.can_edit"  :label="ctrans('Sub-Department')" />
            </div>
            <hr class="mt-2 border-gray-200" />
          </div>

          <div v-if="data.parent_subdepartments?.length" class="space-y-1 max-h-64 overflow-auto">
            <div v-for="dept in data.parent_subdepartments" :key="dept.id"
              class="flex items-center gap-3 bg-gray-50 border border-gray-200 rounded-md p-3 hover:shadow-sm transition">
              <div class="flex-1 min-w-0">
                <h3 class="text-sm font-medium text-gray-800 truncate">{{ dept.code || dept.name }}</h3>
                <p class="text-xs text-gray-500 line-clamp-2">{{ dept.name || 'No Name' }}</p>
              </div>
              <Button type="negative" size="xs" :icon="faUnlink" v-tooltip="ctrans('Unassign')"
                :loading="unassignLoadingIds.includes(dept.id)" v-if="data?.can_edit"  @click="UnassignCollectionFormWebpage(dept.id)"
                class="shrink-0" />
            </div>
          </div>
          <div v-else class="text-xs text-gray-400 italic text-center py-2">
            {{ ctrans("No sub departments assigned.") }}
          </div>
        </div>
      </div>

      <!-- Sales Analytics - right sidebar -->
      <div v-if="salesData">
        <SalesAnalyticsCompact :salesData="salesData" />
      </div>
    </div>
  </div>

  <!-- Modals -->
  <Modal :isOpen="isModalOpenDepartment" @onClose="isModalOpenDepartment = false" width="w-full max-w-6xl">
    <CollectionSelector :headLabel="`${ctrans('Add Department to collection')}`" :routeFetch="{
      name: data.routes.departments_route.name,
      parameters: data.routes.departments_route.parameters
    }" :isLoadingSubmit="loading" @submit="(ids)=>attachToparent('departments',ids)" />
  </Modal>

  <Modal :isOpen="isModalOpenSubDepartment" @onClose="isModalOpenSubDepartment = false" width="w-full max-w-6xl">
    <CollectionSelector :headLabel="`${ctrans('Add Sub-Department to collection')}`" :routeFetch="{
      name: data.routes.sub_departments_route.name,
      parameters: data.routes.sub_departments_route.parameters
    }" :isLoadingSubmit="loading" @submit="(ids)=>attachToparent('sub_departments',ids)" />
  </Modal>
</template>
