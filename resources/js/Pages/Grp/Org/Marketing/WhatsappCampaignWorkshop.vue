<script setup lang="ts">
import { computed, ref } from "vue"
import { Head } from "@inertiajs/vue3"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faWhatsapp } from "@fortawesome/free-brands-svg-icons"
import { faUsers, faBolt } from "@fortawesome/free-solid-svg-icons"
import Message from "@/Components/Pure/Message.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import MailshotJourney from "@/Components/Navigation/MailshotJourney.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue"
import WhatsappTemplatePreview from "@/Components/Chat/WhatsappTemplatePreview.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import Modal from "@/Components/Utils/Modal.vue"
import { routeType } from "@/types/route"

type TemplateOption = {
    value: number
    label: string
    language: string
    header: { format?: string; text?: string | null } | null
    body: string | null
    footer: string | null
    buttons: { type?: string; text?: string }[]
    mergeTags: string[]
    mediaPreview?: string | null
}

const props = defineProps<{
    title: string
    pageHead: any
    journey: any
    campaign: { name: string; meta_message_template_id: number | null; recipients_count: number }
    updateRoute: routeType
    recipientsRoute: routeType
    clearRecipientsRoute: routeType
    createTemplateRoute: routeType | null
    subscribersCount: number
    templates: TemplateOption[]
    mergeTags: { value: string }[]
    businessName: string
    whatsappNumber?: string | null
    isConfigured: boolean
    isEditable: boolean
    isDeletable: boolean
    deleteRoute: routeType
}>()

const name = ref(props.campaign.name)
const templateId = ref<number | null>(props.campaign.meta_message_template_id)
const recipientsCount = ref(props.campaign.recipients_count)
const savedName = ref<string | null>(null)
const saveError = ref<string | null>(null)

const templateOf = (id: number | null): TemplateOption | null =>
    props.templates.find((template: TemplateOption) => template.value === id) ?? null

const selectedTemplate = computed(() => templateOf(templateId.value))

const pageHeadData = computed(() =>
    savedName.value ? { ...props.pageHead, title: savedName.value } : props.pageHead
)

const persist = async (payload: Record<string, unknown>): Promise<any> => {
    if (!props.isEditable) return null

    saveError.value = null

    try {
        const { data } = await axios.patch(route(props.updateRoute.name, props.updateRoute.parameters), payload)

        return data
    } catch (error: any) {
        saveError.value =
            error?.response?.data?.message ?? ctrans("Could not save the campaign, please try again.")
    }
}

const onNameBlur = async () => {
    const trimmed = name.value.trim()

    if (!trimmed || trimmed === props.campaign.name) return

    await persist({ name: trimmed })

    if (!saveError.value) savedName.value = trimmed
}

/* A template's merge tags decide who it can reach: recipients were picked against the old
   template's tags, and the send path drops any contact that cannot supply every tag of the
   new one. Compared as a set, because order only decides which {{n}} a tag lands in. */
const tagsDiffer = (a: string[] = [], b: string[] = []) => {
    const left = [...new Set(a)].sort()
    const right = [...new Set(b)].sort()

    return left.length !== right.length || left.some((tag, index) => tag !== right[index])
}

/* Recipients are picked against the stored template, so the picker opens on what the server
   actually holds: templateId moves as soon as the user chooses, which is a step ahead of the
   save and a step behind it again when the save fails. */
const savedTemplateId = ref<number | null>(props.campaign.meta_message_template_id)
const isSavingTemplate = ref(false)

const pendingTemplateId = ref<number | null>(null)
const isConfirmingReset = ref(false)
const isResettingRecipients = ref(false)
const noSubscriberFits = ref(false)

/* The multiselect keeps its own copy of the value, so a declined change has to be undone by
   remounting it rather than by leaving templateId alone. */
const selectKey = ref(0)

/* The audience a template starts with: the shop's WhatsApp subscribers, narrowed server side
   to the ones whose details can fill every merge tag of the template. */
const SUBSCRIBER_CHANNELS = { subscriber: true, contacted: false, customers: false }

/* The recipients are rows of their own now, so reselecting them is a second call rather than a
   field on the campaign. Template first: a failed reselect leaves a stale count next to the new
   template, which the picker corrects, where the reverse would drop an audience the user
   never agreed to lose.

   A campaign with nobody picked yet has its subscribers selected by the template save itself,
   so the count is read back from that response. */
const applyTemplate = async (value: number | null, resetRecipients = false) => {
    templateId.value = value
    isSavingTemplate.value = true

    const saved = await persist({ meta_message_template_id: value })

    isSavingTemplate.value = false

    if (saveError.value) return

    savedTemplateId.value = value

    const hadRecipients = recipientsCount.value > 0

    if (typeof saved?.recipients_count === "number") {
        recipientsCount.value = saved.recipients_count
    }

    /* Only a template save that tried to preselect can say nobody fits: a count of zero after
       the user cleared the picker by hand says nothing about the template. */
    noSubscriberFits.value = !resetRecipients && !hadRecipients && recipientsCount.value === 0

    if (!resetRecipients) return

    isResettingRecipients.value = true

    try {
        const { data } = await axios.post(
            route(props.clearRecipientsRoute.name, props.clearRecipientsRoute.parameters),
            { select_all: true, channels: SUBSCRIBER_CHANNELS, customer_filters: [] }
        )

        /* Read back rather than assume: only subscribers the new template can be filled in for
           are kept, and contacts a send has already claimed still count. */
        recipientsCount.value = data?.recipients_count ?? 0
        noSubscriberFits.value = recipientsCount.value === 0
    } catch (error: any) {
        saveError.value =
            error?.response?.data?.message ?? ctrans("Could not select the recipients, please try again.")
    } finally {
        isResettingRecipients.value = false
    }
}

const onTemplateChange = (value: number | null) => {
    if (value === templateId.value) return

    const needsConfirmation =
        templateId.value !== null &&
        recipientsCount.value > 0 &&
        tagsDiffer(selectedTemplate.value?.mergeTags, templateOf(value)?.mergeTags)

    if (!needsConfirmation) {
        applyTemplate(value)

        return
    }

    pendingTemplateId.value = value
    isConfirmingReset.value = true
}

const cancelTemplateChange = () => {
    isConfirmingReset.value = false
    pendingTemplateId.value = null
    selectKey.value++
}

const confirmTemplateChange = async () => {
    isConfirmingReset.value = false

    await applyTemplate(pendingTemplateId.value, true)

    pendingTemplateId.value = null
}
</script>

<template>
    <Head :title="title" />

    <PageHeading :data="pageHeadData">
        <template #afterTitle2>
            <MailshotJourney :steps="journey" :disabledTooltip="ctrans('Choose a template first')" class="ml-4" />
        </template>
        <template #other>
            <ModalConfirmationDelete
                v-if="isDeletable"
                :routeDelete="deleteRoute"
                :title="ctrans('Are you sure you want to delete this campaign?')"
                :description="ctrans('This campaign and its draft audience will be removed.')"
                :noLabel="ctrans('Delete campaign')">
                <template #default="{ changeModel }">
                    <Button
                        icon="fal fa-trash-alt"
                        type="negative"
                        :tooltip="ctrans('Delete campaign')"
                        @click="changeModel" />
                </template>
            </ModalConfirmationDelete>
        </template>
    </PageHeading>

    <div class="w-full max-w-5xl mx-auto px-4 sm:px-6 py-8 space-y-6">
        <Message v-if="!isEditable" severity="info" :closable="false">
            {{ ctrans("This campaign is no longer editable, cancel its schedule to change it.") }}
        </Message>

        <Message v-if="!isConfigured" severity="warn" :closable="false">
            {{ ctrans("WhatsApp is not configured for this shop yet, so this campaign cannot be sent.") }}
        </Message>

        <Message v-if="saveError" severity="error" :closable="false">{{ saveError }}</Message>

        <section class="rounded-xl border border-gray-200 overflow-hidden">
            <header class="bg-gray-50 border-b border-gray-200 px-4 py-3 text-sm font-medium text-gray-700">
                {{ ctrans("Campaign details") }}
            </header>

            <div class="p-4 max-w-md">
                <label class="block text-sm font-medium text-gray-700">{{ ctrans("Campaign name") }}</label>
                <p class="text-sm text-gray-500 mb-2">{{ ctrans("The name is only used internally") }}</p>
                <PureInput v-model="name" :disabled="!isEditable" @blur="onNameBlur" />
            </div>
        </section>

        <!-- no overflow-hidden here: it would clip the template dropdown, so the header
             rounds its own top corners instead -->
        <section class="rounded-xl border border-gray-200">
            <header class="bg-gray-50 border-b border-gray-200 px-4 py-3 text-sm font-medium text-gray-700 rounded-t-xl">
                {{ ctrans("Channel and Content") }}
            </header>

            <div class="p-4 flex flex-col lg:flex-row gap-6">
                <div class="flex-1 space-y-4 max-w-md relative z-10">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            {{ ctrans("WhatsApp number") }}
                        </label>
                        <!-- ponytail: a shop has exactly one WhatsApp number in settings, so this
                             shows it rather than offering a picker over a list that does not exist -->
                        <div class="flex items-center gap-2 rounded-md border border-gray-300 bg-gray-50 px-3 py-2 text-sm text-gray-600">
                            <FontAwesomeIcon :icon="faWhatsapp" class="text-green-500" fixed-width />
                            {{ whatsappNumber ?? ctrans("No WhatsApp number configured") }}
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            {{ ctrans("WhatsApp template") }}
                        </label>
                        <PureMultiselect
                            :key="selectKey"
                            :modelValue="templateId"
                            @update:modelValue="onTemplateChange"
                            :disabled="!isEditable"
                            :required="true"
                            :options="templates"
                            label="label"
                            valueProp="value"
                            searchable
                            :classes="{ dropdown: 'multiselect-dropdown !z-[1000]' }"
                            :placeholder="ctrans('Select a template')" />
                        <Message v-if="!templates.length" severity="warn" :closable="false" class="mt-2">
                            {{ ctrans("This shop has no approved Marketing template yet, so this campaign cannot choose recipients or be sent. Create a template in the Marketing category and wait for Meta to approve it, then come back and select it here.") }}
                        </Message>

                        <ButtonWithLink
                            v-if="createTemplateRoute"
                            :routeTarget="createTemplateRoute"
                            :label="ctrans('Create Template')"
                            type="tertiary"
                            size="xs"
                            icon="fal fa-plus"
                            class="inline-block mt-2" />
                    </div>
                </div>

                <div class="w-full lg:w-[330px] shrink-0">
                    <WhatsappTemplatePreview
                        :body="selectedTemplate?.body"
                        :header="selectedTemplate?.header"
                        :footer="selectedTemplate?.footer"
                        :buttons="selectedTemplate?.buttons ?? []"
                        :businessName="businessName"
                        :mergeTags="selectedTemplate?.mergeTags ?? []"
                        :mediaPreview="selectedTemplate?.mediaPreview"
                        :placeholder="ctrans('Select a template to preview it here…')" />
                </div>
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 overflow-hidden">
            <header class="bg-gray-50 border-b border-gray-200 px-4 py-3 text-sm font-medium text-gray-700">
                {{ ctrans("Recipient") }}
            </header>

            <div class="p-4 max-w-md">
                <div class="rounded-lg border border-gray-200 p-4 flex items-center justify-between gap-4">
                    <div>
                        <div class="text-sm font-medium text-gray-700">
                            {{ ctrans(":count contacts selected", { count: recipientsCount }) }}
                        </div>
                        <p class="text-sm text-gray-500 mt-1">
                            {{ ctrans("Choose which contacts receive this campaign.") }}
                        </p>
                    </div>
                    <ButtonWithLink
                        v-if="isEditable"
                        :routeTarget="savedTemplateId ? recipientsRoute : undefined"
                        :label="ctrans('Edit')"
                        type="tertiary"
                        size="xs"
                        icon="fal fa-pencil"
                        :disabled="!savedTemplateId"
                        :loading="isResettingRecipients || isSavingTemplate"
                        :tooltip="savedTemplateId ? undefined : ctrans('Choose a template first')"
                        class="shrink-0" />
                </div>

                <p v-if="isEditable && !savedTemplateId" class="mt-2 text-sm text-gray-500">
                    {{ ctrans("This shop has :count WhatsApp subscribers. Choose a template first: the subscribers whose details can fill in the template are then selected automatically, and you can adjust the selection with Edit.", { count: subscribersCount }) }}
                </p>
                <p v-else-if="isEditable && noSubscriberFits && recipientsCount === 0 && subscribersCount > 0" class="mt-2 text-sm text-amber-600">
                    {{ ctrans("None of the :count subscribers can be sent this template, because they are missing the information its merge tags need. Choose a template with fewer merge tags, or pick other contacts with Edit.", { count: subscribersCount }) }}
                </p>

                <div class="mt-3 flex items-center gap-2 text-sm text-gray-500">
                    <FontAwesomeIcon :icon="faUsers" class="text-gray-400" fixed-width />
                    {{ ctrans("Number of recipients") }}: {{ recipientsCount }}
                </div>
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 overflow-hidden opacity-60">
            <header class="bg-gray-50 border-b border-gray-200 px-4 py-3 text-sm font-medium text-gray-700 flex items-center gap-2">
                <FontAwesomeIcon :icon="faBolt" class="text-gray-400 text-xs" fixed-width />
                {{ ctrans("Automation") }}
                <span class="text-xs font-normal text-gray-400">({{ ctrans("coming soon") }})</span>
            </header>
        </section>

        <Modal :isOpen="isConfirmingReset" width="w-full max-w-lg" @onClose="cancelTemplateChange">
            <h3 class="text-base font-medium text-gray-800">
                {{ ctrans("This template needs different information") }}
            </h3>
            <p class="mt-2 text-sm text-gray-500">
                {{ ctrans("Your :count selected contacts were chosen for the current template's merge tags. This template needs different ones, so the selection will be replaced by the subscribers who can be sent the new template. You can adjust it afterwards with Edit.", { count: recipientsCount }) }}
            </p>
            <div class="mt-6 flex justify-end gap-2">
                <Button :label="ctrans('Cancel')" type="tertiary" @click="cancelTemplateChange" />
                <Button
                    :label="ctrans('Change template and reselect recipients')"
                    type="primary"
                    :loading="isResettingRecipients"
                    @click="confirmTemplateChange" />
            </div>
        </Modal>
    </div>
</template>
