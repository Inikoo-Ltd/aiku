<script setup lang="ts">
import { ref } from "vue"
import { Collapse } from "vue-collapsed"
import { set } from "lodash-es"
import EmployeePosition from "@/Components/Forms/Fields/EmployeePosition.vue"
import { ctrans } from "@/Composables/useTrans"
import Fieldset from "primevue/fieldset"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faHelmetBattle, faStar, faGlobe, faUserHardHat, faUserSlash } from "@fas"
import { faClipboardCheck, faCircle, faStore, faPeopleArrows, faAd } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { routeType } from "@/types/route"
import { useFormatTime } from "@/Composables/useFormatTime"

library.add(faClipboardCheck, faHelmetBattle, faStar, faCircle, faGlobe, faUserHardHat, faStore, faPeopleArrows, faAd, faUserSlash)

const props = defineProps<{
    form: {
        [key: string]: {
            position_name: string  // Administrator
            organisations: {
                [key: string]: string[]  // aw: [uk, de, fr]
            }
            shops: string[]
            warehouses: string[]
            fulfilments: string[]
            group: string[]
        }
    }
    fieldName: string
    options?: any
    fieldData: {
        list_authorised: {
            [key: string]: {
                authorised_shops: number
                authorised_fulfilments: number
                authorised_warehouses: number
                authorised_productions: number
            }
        }
        current_organisation: {
            slug: string
            name: string
        }
        // Organisations where the user's only employee record is one they left: positions there give no access
        left_employments?: {
            [organisationSlug: string]: {
                left_at: string | null
                url: string
            }
        }
        updatePseudoJobPositionsRoute: routeType
        updateOrganisationPermissionsRoute: routeType
        itemised_bank_outgoing?: {
            organisation_ids: number[]
            available_in: number[]
            can_edit: boolean
            update_route: routeType
        }
        bank_balances_assistant?: {
            organisation_ids: number[]
            available_in: number[]
            can_edit: boolean
            update_route: routeType
        }
    }
    updateRoute: routeType
}>()



const groupPositionList = {
    engineering: {
        key: "engineering",
        department: ctrans("Engineering"),
        level: "group_admin",
        independent: true,
        icon: "fas fa-user-hard-hat",
        subDepartment: [
            {
                slug: "gp-hd-m", // Note, this is not slug is job position code
                label: ctrans("Lead engineer")
            },
            {
                slug: "gp-hd", // Note, this is not slug is job position code
                label: ctrans("Engineer")
            },
            {
                slug: "gp-qa", // Note, this is not slug is job position code
                label: ctrans("QA")
            }
        ]
    },
    group_admin: {
        department: ctrans("Group admin"),
        key: "group_admin",
        level: "group_admin",
        icon: "fas fa-helmet-battle",
        subDepartment: [
            {
                slug: "group-admin", // Note, this is not slug is job position code
                label: ctrans("Group Administrator")
                // number_employees: props.options.positions?.data?.find(position => position.slug == 'group_admin')?.number_employees || 0,
            }
        ]
    },
    system_admin: {
        key: "group_sysadmin",
        department: ctrans("Group sysadmin"),
        level: "group_sysadmin",
        icon: "fas fa-computer-classic",
        subDepartment: [
            {
                slug: "sys-admin", // Note, this is not slug is job position code
                label: ctrans("System Administrator")
                // number_employees: props.options.positions?.data?.find(position => position.slug == 'system_admin')?.number_employees || 0,
            }
        ]
    },
    group_webmaster: {
        key: "group_webmaster",
        department: ctrans("Group webmaster"),
        level: "group_sysadmin",
        icon: "fas fa-globe",
        subDepartment: [
            {
                slug: "gp-wm", // Note, this is not slug is job position code
                label: ctrans("Group webmaster")
            }
        ]
    },
    group_supply_chain: {
        key: "group_supply_chain",
        department: ctrans("Supply Chain"),
        icon: "fal fa-box-usd",
        level: "group_supply_chain",
        subDepartment: [
            {
                slug: "gp-sc", // Note, this is not slug is job position code
                grade: "manager",
                label: ctrans("Manager")
                // number_employees: props.options.positions?.data?.find(position => position.slug == 'gp-sc')?.number_employees || 0,
            },
            {
                slug: "gp-sc-w", // Note, this is not slug is job position code
                grade: "clerk-1",
                label: ctrans("Worker")
            }
        ]
        // value: null
    },
    group_agents: {
        key: "group_agents",
        department: ctrans("Agents"),
        icon: "fal fa-people-arrows",
        level: "group_supply_chain",
        subDepartment: [
            {
                slug: "gp-ag", // Note, this is not slug is job position code
                label: ctrans("Agents admin")
            }
        ]
    },
    group_goods: {
        key: "group_goods",
        department: ctrans("Goods"),
        icon: "fal fa-cloud-rainbow",
        level: "group_goods",
        subDepartment: [
            {
                slug: "gp-g", // Note, this is not slug is job position code
                grade: "manager",
                label: ctrans("Manager")
                // number_employees: props.options.positions?.data?.find(position => position.slug == 'gp-g')?.number_employees || 0,
            },
            {
                slug: "gp-g-v", // Note, this is not slug is job position code
                grade: "clerk-1",
                label: ctrans("Viewer")
            }
        ]
        // value: null
    },
    group_masters: {
        key: "group_masters",
        department: ctrans("Masters"),
        icon: "fab fa-octopus-deploy",
        level: "group_masters",
        subDepartment: [
            {
                slug: "gp-mas", // Note, this is not slug is job position code
                grade: "manager",
                label: ctrans("Manager")
                // number_employees: props.options.positions?.data?.find(position => position.slug == 'gp-g')?.number_employees || 0,
            },
            {
                slug: "gp-clk", // Note, this is not slug is job position code
                grade: "clerk-1",
                label: ctrans("Clerk")
            },
            {
                slug: "gp-md", // Note, this is not slug is job position code
                grade: "clerk-2",
                label: ctrans("Media")
            },
            {
                slug: "gp-vw", // Note, this is not slug is job position code
                grade: "clerk-3",
                label: ctrans("Viewer")
            },
        ]
        // value: null
    },
    group_compliance: {
        key: "group_compliance",
        department: ctrans("Compliance"),
        icon: "fal fa-clipboard-check",
        level: "group_compliance",
        subDepartment: [
            {
                slug: "gp-cpl-m", // Note, this is not slug is job position code
                grade: "manager",
                label: ctrans("Manager")
            },
            {
                slug: "gp-cpl-s", // Note, this is not slug is job position code
                grade: "clerk-1",
                label: ctrans("Supervisor")
            },
            {
                slug: "gp-cpl-w", // Note, this is not slug is job position code
                grade: "clerk-2",
                label: ctrans("Worker")
            }
        ]
    }
}

Object.keys(props.form[props.fieldName].organisations).forEach(key => {
    if (Array.isArray(props.form[props.fieldName].organisations[key]) && props.form[props.fieldName].organisations[key].length === 0) {
        props.form[props.fieldName].organisations[key] = {}
    }
})

const isRadioChecked = (subDepartmentSlug: string) => {
    return props.form[props.fieldName]?.group?.includes(subDepartmentSlug)
}
const onClickButtonGroup = (department: string, subDepartmentSlug: string) => {

    const index = props.form[props.fieldName].group.indexOf(department)
    if (index !== -1) {
        props.form[props.fieldName].group.splice(index, 1)
    }

    // If click on the active subDepartment, then unselect it
    if (props.form?.[props.fieldName]?.group?.includes(subDepartmentSlug)) {
        // delete props.form[props.fieldName].group[subDepartmentSlug]
        const index = props.form[props.fieldName].group.indexOf(subDepartmentSlug)
        if (index !== -1) {
            props.form[props.fieldName].group.splice(index, 1)
        }
    } else {

        const selectedSubDepartment = groupPositionList?.[department]?.subDepartment?.find(sub => sub.slug == subDepartmentSlug)
        const existingSubDepartmentSlug = props.form[props.fieldName].group.find(slug =>
            groupPositionList?.[department]?.subDepartment?.some(sub => sub.slug == slug)
        )
        const existingSubDepartment = groupPositionList?.[department]?.subDepartment?.find(sub => sub.slug == existingSubDepartmentSlug)

        if (!selectedSubDepartment) return

        if (!existingSubDepartment || selectedSubDepartment.grade === existingSubDepartment?.grade) {
            props.form[props.fieldName].group.push(subDepartmentSlug)
        } else {
            props.form[props.fieldName].group = [subDepartmentSlug]
        }
    }


    if (props.form?.errors?.[props.fieldName]) {
        props.form.errors[props.fieldName] = ""
    }
}
const groupPermissionsError = ref<string | null>(null)

const submitGroupPermissions = () => {
    groupPermissionsError.value = null
    props.form
        .transform((data) => ({
            permissions: data[props.fieldName].group
        }))
        [props.fieldData.updatePseudoJobPositionsRoute.method](route(props.fieldData.updatePseudoJobPositionsRoute.name, props.fieldData.updatePseudoJobPositionsRoute.parameters), {
            preserveScroll: true,
            onError: (errors: Record<string, string>) => {
                groupPermissionsError.value = errors.error_in_models?.replace(/^\d{3}:\s*/, "") || ctrans("Failed to update the permissions")
            }
        })
}

const selectedOrganisation = ref(null)

const organisationPositionCounts = ref({})

</script>

<template>
    <div class="flex flex-col gap-y-6">
        <div class="flex gap-x-2">
            <Fieldset :legend="ctrans('Group permissions')" class="w-full max-w-4xl">
                <div>
                    <template v-for="(jobGroup, departmentName, idxJobGroup) in groupPositionList" :key="departmentName + idxJobGroup">
                        <div class="grid grid-cols-3 gap-x-1.5 px-2 items-center even:bg-gray-100 transition-all duration-200 ease-in-out">
                            <!-- Section: Department label -->
                            <div class="flex items-center gap-x-1.5">
                                <FontAwesomeIcon v-if="jobGroup.icon" :icon="jobGroup.icon" class="text-gray-400" fixed-width aria-hidden="true" />
                                {{ jobGroup.department }}
                            </div>
                            <!-- Section: Radio (the clickable area) -->
                            <div class="h-full col-span-2 flex-col transition-all duration-200 ease-in-out">
                                <div class="flex items-center divide-x divide-slate-300">
                                    <!-- Button: Radio position -->
                                    <div class="pl-2 flex items-center gap-x-4">
                                        <template v-for="subDepartment, idxSubDepartment in jobGroup.subDepartment">
                                            <!-- If subDepartment is have atleast 1 Fulfilment, or have atleast 1 Shop, or have atleast 1 Warehouse, or have atleast 1 Production, or is a simple sub department (i.e buyer, administrator, etc) -->
                                            <button
                                                @click.prevent="onClickButtonGroup(departmentName, subDepartment.slug)"
                                                class="group h-full cursor-pointer flex items-center justify-start rounded-md py-3 px-3 font-medium disabled:text-gray-400 disabled:cursor-not-allowed disabled:ring-0 disabled:active:active:ring-offset-0"
                                                :class="(isRadioChecked('org-admin') && subDepartment.slug != 'org-admin') || (isRadioChecked('group-admin') && !jobGroup.independent && subDepartment.slug != 'group-admin') ? 'text-green-500' : ''"
                                                :disabled="!!(isRadioChecked('group-admin') && !jobGroup.independent && subDepartment.slug != 'group-admin')"
                                            >

                                                <div class="relative text-left">
                                                    <div class="absolute -left-1 -translate-x-full top-1/2 -translate-y-1/2">
                                                        <template
                                                            v-if="(isRadioChecked('org-admin') && subDepartment.slug != 'org-admin') || (isRadioChecked('group-admin') && !jobGroup.independent && subDepartment.slug != 'group-admin') || (isRadioChecked('shop-admin') && jobGroup.scope === 'shop' && subDepartment.slug !== 'shop-admin')">
                                                            <FontAwesomeIcon v-if="idxSubDepartment === 0" icon="fas fa-check-circle" class="" fixed-width aria-hidden="true" />
                                                            <FontAwesomeIcon v-else icon="fal fa-circle" class="" fixed-width aria-hidden="true" />
                                                        </template>
                                                        <template v-else-if="form[fieldName].group.includes(subDepartment.slug)">
                                                            <FontAwesomeIcon icon="fas fa-check-circle" class="text-green-500" fixed-width aria-hidden="true" />
                                                        </template>
                                                        <FontAwesomeIcon v-else icon="fal fa-circle" fixed-width aria-hidden="true" class="text-gray-400 hover:text-gray-700" />
                                                    </div>
                                                    <span :class="[
                                                        (isRadioChecked('org-admin') && subDepartment.slug != 'org-admin') || (isRadioChecked('group-admin') && !jobGroup.independent && subDepartment.slug != 'group-admin') || (isRadioChecked('shop-admin') && jobGroup.scope === 'shop' && subDepartment.slug !== 'shop-admin') ? 'text-gray-400' : 'text-gray-600 group-hover:text-gray-700'
                                                    ]">
                                                        {{ subDepartment.label }}
                                                    </span>
                                                </div>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </Fieldset>

            <div class="mt-4">
                <div @click="submitGroupPermissions" class="h-9 align-bottom text-center cursor-pointer" :disabled="form.processing || !form.isDirty">
                    <template v-if="form.isDirty">
                        <FontAwesomeIcon v-if="form.processing" icon="fad fa-spinner-third" class="text-2xl animate-spin" fixed-width aria-hidden="true" />
                        <FontAwesomeIcon v-else icon="fad fa-save" class="h-8" :style="{ '--fa-secondary-color': 'rgb(0, 255, 4)' }" fixed-width aria-hidden="true" />
                    </template>
                    <FontAwesomeIcon v-else icon="fal fa-save" class="h-8 text-gray-300" fixed-width aria-hidden="true" />
                </div>
                <div v-if="groupPermissionsError" class="mt-1 max-w-40 text-xs text-red-500">
                    {{ ctrans("Group permissions not saved") }}: {{ groupPermissionsError }}
                </div>
            </div>

        </div>

        <!-- Section: Organisations position -->
        <div class="grid max-w-4xl">
            <div class="flex justify-between px-2 border-b border-gray-300 py-2 mb-2">
                <div>
                    {{ ctrans("Organisations") }}
                </div>
                <div>
                    {{ ctrans("Access") }}
                </div>
            </div>

            <div v-for="(organisation) in props.fieldData.organisation_list.data"
                 class="border-l-[3px] pl-2 flex flex-col mb-1 gap-y-1"
                 :class="selectedOrganisation?.slug == organisation.slug ? 'border-[--app-accent]' : 'border-gray-300'"
            >
                <div
                    @click="selectedOrganisation?.slug == organisation.slug ? selectedOrganisation = null : selectedOrganisation = organisation"
                    class="rounded cursor-pointer py-1 px-2 flex justify-between items-center"
                    :class="organisation.slug === selectedOrganisation?.slug ? 'bg-[--app-accent-soft] text-[--app-accent]' : 'hover:bg-gray-200/70 '"
                >
                    <div class="flex items-center gap-x-1.5">
                        <FontAwesomeIcon v-if="organisation.type_icon" v-tooltip="organisation.type_icon.tooltip" :icon="organisation.type_icon.icon" class="opacity-60" fixed-width aria-hidden="true" />
                        {{ organisation.name }}
                        <FontAwesomeIcon v-if="fieldData.current_organisation?.slug === organisation.slug && !fieldData.left_employments?.[organisation.slug]" v-tooltip="ctrans('Employee in this company')" icon="fas fa-star" class="opacity-50 text-xxs" fixed-width
                                         aria-hidden="true" />
                        <span v-if="fieldData.left_employments?.[organisation.slug]"
                              class="inline-flex items-center gap-x-1 rounded bg-red-600 px-1.5 py-0.5 text-xs font-semibold text-white whitespace-nowrap">
                            <FontAwesomeIcon icon="fas fa-user-slash" fixed-width aria-hidden="true" />
                            {{ fieldData.left_employments[organisation.slug].left_at
                                ? ctrans("Left :date", { date: useFormatTime(fieldData.left_employments[organisation.slug].left_at, { formatTime: "dd MMM yyyy" }) })
                                : ctrans("Left") }}
                        </span>
                    </div>
                    <div v-if="fieldData.left_employments?.[organisation.slug]" class="pl-3 pr-2 text-gray-400">—</div>
                    <div v-else v-tooltip="ctrans('Number job positions')" class="pl-3 pr-2 tabular-nums">
                        <transition name="spin-to-right"><span :key="organisationPositionCounts[organisation.slug]">{{ organisationPositionCounts[organisation.slug] }}</span></transition>
                        /{{ organisation.number_job_positions }}
                    </div>
                </div>

                <Collapse as="section" :when="organisation.slug == selectedOrganisation?.slug">
                    <!-- {{ form[fieldName] }} -->
                    <div v-if="fieldData.left_employments?.[organisation.slug]"
                         class="mb-2 rounded-md border-2 border-red-600 bg-red-50 p-3 text-sm text-red-800">
                        <div class="flex items-center gap-x-2 font-semibold">
                            <FontAwesomeIcon icon="fas fa-user-slash" fixed-width aria-hidden="true" />
                            {{ ctrans("Left this company") }}
                        </div>
                        <div class="mt-1">
                            {{ ctrans("This person is no longer an employee here, so job positions in this company give no access and cannot be changed.") }}
                        </div>
                        <a :href="fieldData.left_employments[organisation.slug].url" class="mt-1 inline-block underline text-gray-700">
                            {{ ctrans("See the employee record") }}
                        </a>
                    </div>
                    <div v-else-if="options?.[organisation.slug]" class="rounded-md mb-2">
                        <EmployeePosition
                            :key="'employeePosition' + organisation.slug "
                            :form="form[fieldName]"
                            :fieldData
                            :fieldName="organisation.slug"
                            :options="options?.[organisation.slug]"
                            saveButton
                            :isGroupAdminSelected="isRadioChecked('group-admin')"
                            :organisationId="organisation.id"
                            @countPosition="(count: number) => set(organisationPositionCounts, organisation.slug, count)"
                        />
                    </div>
                    <div v-else class="text-center border border-gray-300 rounded-md mb-2">
                        No data positions
                    </div>
                </Collapse>
            </div>
        </div>





    </div>
</template>
