<script setup lang='ts'>
import Image from "@common/Components/Image.vue"
import { layoutStructure } from '@/Composables/useLayoutStructure'
import { useLiveUsers } from '@/Stores/active-users'
import { Image as ImageTS } from '@/types/Image'
import { inject, ref, watch } from 'vue'
import Tag from '@/Components/Tag.vue'
import { useFormatTime } from '@/Composables/useFormatTime'
import { ctrans } from '@/Composables/useTrans'
import PermissionsPictogram from '@/Components/DataDisplay/PermissionsPictogram.vue'
import Toggle from '@/Components/Pure/Toggle.vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faCheck, faExclamationTriangle, faRobot, faSkull, faTimes, faUserHardHat } from '@fal'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import { notify } from '@kyvg/vue3-notification'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'

const props = defineProps<{
    tab: string
    twoFAStatus: {
        has_2fa: boolean
        passkeys?: number
        is_two_factor_required: boolean
    }
    data: {
        data: {
            id: number
            username: string
            avatar: ImageTS
            email?: string
            status: boolean
            parent_type: string
            contact_name: string
            authorizedOrganisations: {
                slug: string
                name: string
                type: string
                // code: string
                // type_label: string
                // type_icon: {
                //     tooltip: string
                //     icon: string | string[]
                // }
                // number_employees_state_working?: number
                // number_shops_state_open?: number
                // number_customers?: number
            }[]
            permissions: string[]
            permissions_pictogram: {}
            last_active_at?: Date
            last_login: {
                ip?: string
                geolocation: string[]
            }
            employee?: {
                slug: string
                worker_number: string
                contact_name: string
                job_title?: string
                state: string
                route: {
                    name: string
                    parameters: Record<string, string>
                }
            }
            mcp?: {
                enabled: boolean
                full_data_access: boolean
                number_queries: number
                last_used_at?: string
                tools_used: number
            }
            optionsEachOrganisations: {}
        }
    }
}>()

const layout = inject('layout', layoutStructure)
const activeUsers = useLiveUsers().liveUsers
const isLoadingUpdate = ref(false);
const isLoadingUpdateRequire2FA = ref(false);

const isResettingPasskeys = ref(false)
const isConfirmingPasskeyReset = ref(false)
const passkeyResetError = ref<string | null>(null)

const resetPasskeys = async () => {
    if (!isConfirmingPasskeyReset.value) {
        isConfirmingPasskeyReset.value = true
        return
    }
    isResettingPasskeys.value = true
    passkeyResetError.value = null
    try {
        await axios.patch(route('grp.models.user.update', { user: props.data.data.id }), { clear_passkeys: true })
        props.twoFAStatus.passkeys = 0
    } catch (error: any) {
        passkeyResetError.value = error?.response?.data?.message ?? ctrans('Could not reset the passkeys')
    } finally {
        isResettingPasskeys.value = false
        isConfirmingPasskeyReset.value = false
    }
}

const disable2FA = async () => {
    isLoadingUpdate.value = true;
    await axios.patch(route('grp.models.user.update', {user: props.data.data.id}), {
        disable_2fa: true
    })
        .then((response) => {
            props.twoFAStatus.has_2fa = false;
            notify({
                title: ctrans("Success"),
                text: ctrans("Successfully updated the user data"),
                type: "success",
            })
        })
        .catch((response) => {
            notify({
                title: ctrans("Failed"),
                text: ctrans("Failed to update the user data"),
                type: "error",
            })
        }).finally(() => {
            isLoadingUpdate.value = false
        });
}

const force2FA = async () => {
    await axios.patch(route('grp.models.user.update', {user: props.data.data.id}), {
        is_two_factor_required: props.twoFAStatus.is_two_factor_required
    })
        .then((response) => {
            notify({
                title: ctrans("Success"),
                text: ctrans("Successfully updated the user data"),
                type: "success",
            })
        })
        .catch((response) => {
            notify({
                title: ctrans("Failed"),
                text: ctrans("Failed to update the user data"),
                type: "error",
            })
        }).finally(() => {
            isLoadingUpdateRequire2FA.value = false;
        });
}

</script>

<template>
    <!-- <pre>{{ props.data }}</pre> -->
    <div class="flex py-4 px-8 gap-x-8">
        <div class="">
            <div class="h-40 aspect-square rounded-full overflow-hidden shadow m-5">
                <Image :src="data?.data?.avatar" :alt="data?.data?.contact_name" />
            </div>
            <div class="text-center">
                <span
                    v-if="data?.data?.status"
                    class="inline-block border rounded-md border-green-500 text-green-600 px-2 py-1 text-sm">
                    <FontAwesomeIcon :icon="faCheck" fixed-width /> {{ ctrans('Active') }}
                </span>
                <span
                    v-else
                    class="inline-block border rounded-md border-red-500 text-red-600 px-2 py-1 text-sm">
                    <FontAwesomeIcon :icon="faTimes" fixed-width /> {{ ctrans('Inactive') }}
                </span>
            </div>
        </div>

        <dl class="w-full grid grid-cols-1 sm:grid-cols-2">
            <div class="border-t border-gray-100 px-4 py-6 sm:col-span-1 sm:px-0">
                <dt class="text-sm font-medium">{{ ctrans("Name") }}:</dt>
                <dd class="mt-1 text-sm sm:mt-2">{{ data?.data?.contact_name }}</dd>
            </div>

            <div class="px-4 py-6 sm:col-span-1 sm:px-0">
                <dt class="text-sm font-medium">{{ ctrans("Email") }}:</dt>
                <!-- <dd class="mt-1 text-sm sm:mt-2">{{ data?.data?.email || '-' }}</dd> -->
                <a
                    v-if="data?.data?.email"
					:href="`mailto:${data?.data?.email}`"
					class="mt-1 text-sm sm:mt-2 xtext-gray-500 white w-full truncate hover:underline"
					>{{ data?.data?.email }}</a
				>
                <div v-else>
                    -
                </div>
            </div>
            <!-- <div class="border-t border-gray-100 px-4 py-6 sm:col-span-1 sm:px-0">
                <dt class="text-sm font-medium">{{ ctrans("Status") }}:</dt>
                <dd class="mt-1 text-sm sm:mt-2">
                    <Tag :label="activeUsers[data?.data?.id] ? ctrans('Online') : ctrans('Offline')" :theme="activeUsers[data?.data?.id] ? 3 : undefined" />
                </dd>
            </div> -->

            <div class="border-t border-gray-100 px-4 py-6 sm:col-span-1 sm:px-0">
                <dt class="text-sm font-medium">{{ ctrans("Employee") }}:</dt>
                <dd class="mt-1 text-sm sm:mt-2">
                    <Link
                        v-if="data?.data?.employee"
                        :href="route(data.data.employee.route.name, data.data.employee.route.parameters)"
                        class="hover:underline">
                        <FontAwesomeIcon :icon="faUserHardHat" class="mr-1 text-gray-400" fixed-width aria-hidden="true" />{{ data.data.employee.worker_number }}
                        <span class="text-gray-500">{{ data.data.employee.job_title }}</span>
                    </Link>
                    <span v-else class="text-gray-400">-</span>
                </dd>
            </div>

            <div class="border-t border-gray-100 px-4 py-6 sm:col-span-1 sm:px-0">
                <dt class="text-sm font-medium">{{ ctrans("Last Active") }}:</dt>
                <dd class="mt-1 text-sm sm:mt-2">
                    {{ activeUsers[data?.data?.id]?.last_active ? useFormatTime(activeUsers[data?.data?.id].last_active) : '-' }}
                </dd>
            </div>

            <div class="border-t border-gray-100 px-4 py-6 sm:col-span-1 sm:px-0">
                <dt class="text-sm font-medium">
                    <FontAwesomeIcon :icon="faRobot" class="mr-1 text-gray-400" fixed-width aria-hidden="true" />{{ ctrans("AI assistant") }}:
                </dt>
                <dd class="mt-1 text-sm sm:mt-2">
                    <template v-if="!data?.data?.mcp?.enabled">
                        <span class="text-gray-400">{{ ctrans("Not allowed") }}</span>
                    </template>
                    <template v-else-if="!data?.data?.mcp?.number_queries">
                        <span class="text-gray-500">{{ ctrans("Allowed, never used") }}</span>
                    </template>
                    <template v-else>
                        <span class="text-green-600 font-medium">{{ ctrans("In use") }}</span> —
                        {{ data.data.mcp.number_queries }} {{ ctrans("queries") }},
                        {{ data.data.mcp.tools_used }} {{ ctrans("different questions types") }},
                        {{ ctrans("last used") }} {{ data.data.mcp.last_used_at ? useFormatTime(data.data.mcp.last_used_at) : '-' }}
                    </template>
                    <div v-if="data?.data?.mcp?.full_data_access" class="mt-1 text-orange-600">
                        <span class="mr-1" aria-hidden="true">🧠</span>{{ ctrans("Super intelligence: knows all Aiku data and can ask any question of it") }}
                    </div>
                </dd>
            </div>

            <div v-if="data?.data?.authorizedOrganisations?.length" class="border-t border-gray-100 px-4 py-6 sm:px-0">
                <dt class="text-sm font-medium">{{ ctrans("Authorized Organisations") }}:</dt>
                <dd class="mt-1 text-sm sm:mt-2 flex flex-wrap">
                    <div v-for="item of data?.data?.authorizedOrganisations" class="m-1">
                        <Tag :label="item.name" />
                    </div>
                </dd>
            </div>

            <!-- Section: Geolocation -->
            <div class="border-t border-gray-100 px-4 py-6 sm:px-0">
                <dt class="text-sm font-medium">{{ ctrans("Geolocation") }}:</dt>
                <dd class="mt-1 text-sm sm:mt-2 flex flex-wrap">
                    {{ data?.data?.last_login?.geolocation?.filter(geo => geo).join(', ') }}
                    <!-- <template v-for="item of data?.data?.last_login.geolocation">
                        <div v-if="item" class="m-1">
                            <Tag :label="item" />
                        </div>
                    </template> -->
                </dd>
            </div>

            <div v-if="data?.data?.permissions_pictogram" class="sm:col-span-2">
                <PermissionsPictogram
                    :data_pictogram="data?.data?.permissions_pictogram"
                />
            </div>

        </dl>

        <div v-if="twoFAStatus" class="w-48 py-6">
            <div class="mb-3 w-full">
                <dt class="text-sm font-medium">{{ ctrans('Has 2FA') }}: </dt>
                <dd class="pt-1 inline-grid w-full">
                    <div v-if="twoFAStatus?.has_2fa" class="w-full flex gap-y-2 gap-x-2 h-fit">
                        <span class="border rounded-md border-green-500 px-2 py-1 whitespace-nowrap">
                            <FontAwesomeIcon :icon="faCheck" class="text-green-500" fixed-width/> {{ ctrans('Enabled') }}
                        </span>
                        <span class="border rounded-md border-red-500 hover:border-red-300 active:border-red-700 text-red-500 hover:text-red-300 active:text-red-700 cursor-pointer px-2 py-1" @click="disable2FA()">
                            <LoadingIcon v-if="isLoadingUpdate"/>
                            <FontAwesomeIcon v-else :icon="faSkull" fixed-width/>
                        </span>
                    </div>
                    <div v-else class="w-full">
                        <span class="border rounded-md border-red-500 px-2 py-1">
                            <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width/> {{ ctrans('Disabled') }}
                        </span>
                    </div>
                </dd>
            </div>
            <div class="mb-3 mt-6 w-full">
                <dt class="text-sm font-medium">{{ ctrans('Passkeys') }}: </dt>
                <dd class="pt-1 flex items-center gap-x-2">
                    <span class="border rounded-md px-2 py-1 whitespace-nowrap" :class="twoFAStatus.passkeys ? 'border-green-500' : 'border-gray-300 text-gray-500'">{{ twoFAStatus.passkeys ?? 0 }}</span>
                    <Button v-if="twoFAStatus.passkeys" type="tertiary" size="xs" :label="isConfirmingPasskeyReset ? ctrans('Click again to reset') : ctrans('Reset passkeys')" :loading="isResettingPasskeys" :disabled="isResettingPasskeys" @click="resetPasskeys">
                        <template #icon>
                            <FontAwesomeIcon :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </dd>
                <p v-if="passkeyResetError" class="pt-1 text-xs text-red-500">{{ passkeyResetError }}</p>
            </div>
            <div class="mb-4 mt-8">
                <dt class="text-sm font-medium">{{ ctrans('Force 2FA') }}: </dt>
                <dd>
                    <Toggle :model-value="twoFAStatus.is_two_factor_required" @update:model-value="twoFAStatus.is_two_factor_required = !twoFAStatus.is_two_factor_required; force2FA()" :disabled="isLoadingUpdateRequire2FA">
                    </Toggle>
                    <LoadingIcon v-if="isLoadingUpdateRequire2FA" class="ml-1"/>
                </dd>
            </div>
        </div>
    </div>

    
    <!-- <pre>{{ data?.data?.permissions_pictogram }}</pre> -->
</template>
