<script setup lang='ts'>
import { ref } from 'vue'
import axios from 'axios'
import { ctrans } from '@/Composables/useTrans'
import InputText from '@/Components/Pure/InputText.vue'
import Checkbox from '@/Components/Pure/Checkbox.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { useFormatTime } from '@/Composables/useFormatTime'

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faKey, faCopy, faTrashAlt, faBookOpen, faEye, faPencil, faCheck } from '@fal'
import { library } from '@fortawesome/fontawesome-svg-core'
library.add(faKey, faCopy, faTrashAlt, faBookOpen, faEye, faPencil, faCheck)

interface ApiToken {
    id: number
    name: string
    last_used_at: string | null
    created_at: string
}

interface AiAbility {
    key: string
    title: string
    items: string[]
    note: string | null
    examples: string[]
    writes: boolean
}

const props = defineProps<{
    data: {
        tokens: ApiToken[]
        access: {
            connected: boolean
            docs_url: string
            abilities: AiAbility[]
        }
    }
}>()

const canChange = props.data.access.abilities.some(ability => ability.writes)

const tokens = ref<ApiToken[]>(props.data.tokens || [])
const newTokenName = ref('')
const newTokenSeoOnly = ref(false)
const newPlainTextToken = ref('')
const isCreating = ref(false)
const deletingId = ref<number | null>(null)
const errorMessage = ref('')

const refreshTokens = async () => {
    const { data } = await axios.get(route('grp.profile.api-tokens.index'))
    tokens.value = data.tokens
}

const onCreateToken = async () => {
    if (!newTokenName.value.trim()) {
        return
    }

    isCreating.value = true
    errorMessage.value = ''
    try {
        const { data } = await axios.post(route('grp.profile.api-tokens.store'), {
            name: newTokenName.value.trim(),
            seo_only: newTokenSeoOnly.value
        })
        newPlainTextToken.value = data.token
        newTokenName.value = ''
        newTokenSeoOnly.value = false
        await refreshTokens()
    } catch (error: any) {
        errorMessage.value = ctrans('Failed to create token.')
    } finally {
        isCreating.value = false
    }
}

const onDeleteToken = async (token: ApiToken) => {
    deletingId.value = token.id
    errorMessage.value = ''
    try {
        await axios.delete(route('grp.profile.api-tokens.delete', { tokenId: token.id }))
        await refreshTokens()
    } catch (error: any) {
        errorMessage.value = ctrans('Failed to revoke token.')
    } finally {
        deletingId.value = null
    }
}

const isCopied = ref(false)
const onCopyToken = () => {
    navigator.clipboard.writeText(newPlainTextToken.value)
    isCopied.value = true
    setTimeout(() => isCopied.value = false, 2000)
}

const mcpUrl = `${window.location.origin}/mcp/aiku`

const copiedSnippet = ref('')
const onCopySnippet = (key: string, text: string) => {
    navigator.clipboard.writeText(text)
    copiedSnippet.value = key
    setTimeout(() => copiedSnippet.value = '', 2000)
}
</script>

<template>
    <div class="p-6 max-w-3xl space-y-6">
        <div class="space-y-3">
            <h2 class="text-lg font-semibold">{{ ctrans('Connect Aiku to your AI assistant') }}</h2>
            <p class="text-sm text-gray-600">
                {{ ctrans('This lets your AI assistant answer questions using Aiku data, for example "What were the sales in my shop last month?". It can only see what you can see in Aiku.') }}
                {{ canChange ? ctrans('It can change only what is listed under What your assistant can do, and it shows you the change and waits for your yes first.') : ctrans('It can never change anything.') }}
            </p>
            <a :href="data.access.docs_url" target="_blank" class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-700 hover:underline">
                <FontAwesomeIcon icon="fal fa-book-open" fixed-width aria-hidden="true" />
                {{ ctrans('Full guide: connecting, what it can do and ideas to try') }}
            </a>
            <p class="text-sm text-gray-600">
                {{ ctrans('You only need the address below. Your assistant will ask you to sign in to Aiku and approve it — no key to copy. (Perplexity is the exception: it asks for a key, see Access keys at the bottom.)') }}
            </p>
            <div class="flex items-center gap-2">
                <span class="text-sm text-gray-500">{{ ctrans('Address') }}:</span>
                <code class="rounded bg-gray-100 px-1.5 py-0.5 text-xs select-all">{{ mcpUrl }}</code>
                <Button
                    :label="copiedSnippet === 'url' ? ctrans('Copied!') : ctrans('Copy')"
                    icon="fal fa-copy"
                    type="tertiary"
                    size="xs"
                    @click="onCopySnippet('url', mcpUrl)"
                />
            </div>

            <details class="rounded-md border border-gray-200">
                <summary class="cursor-pointer select-none px-4 py-2.5 text-sm font-medium hover:bg-gray-50">
                    Claude
                </summary>
                <ol class="list-decimal space-y-1.5 px-4 pb-4 pl-9 pt-1 text-sm text-gray-600">
                    <li>{{ ctrans('Open claude.ai and click your initials (bottom left), then') }} <span class="font-medium">{{ ctrans('Settings') }}</span></li>
                    <li>{{ ctrans('Click') }} <span class="font-medium">{{ ctrans('Connectors') }}</span>, {{ ctrans('then') }} <span class="font-medium">{{ ctrans('Add custom connector') }}</span></li>
                    <li>{{ ctrans('Name: type') }} <span class="font-medium">{{ ctrans("Aiku") }}</span>. {{ ctrans('URL: paste the address above') }}</li>
                    <li>{{ ctrans('Click Connect — a page from Aiku opens. Sign in with your normal Aiku username and password and click Approve') }}</li>
                    <li>{{ ctrans('Start a new chat and ask something, for example: "How many orders did my shop get this week?"') }}</li>
                    <li class="text-gray-500">{{ ctrans('If Aiku is already listed from an earlier attempt, remove it first and add it again') }}</li>
                </ol>
            </details>

            <details class="rounded-md border border-gray-200">
                <summary class="cursor-pointer select-none px-4 py-2.5 text-sm font-medium hover:bg-gray-50">
                    Perplexity
                </summary>
                <div class="space-y-2 px-4 pb-4 pt-1 text-sm text-gray-600">
                    <p class="text-xs text-amber-600">{{ ctrans('Only works on paid Perplexity plans.') }}</p>
                    <ol class="list-decimal space-y-1.5 pl-5">
                        <li>{{ ctrans('Open Perplexity and go to') }} <span class="font-medium">{{ ctrans('Settings') }}</span>, {{ ctrans('then') }} <span class="font-medium">{{ ctrans('Connectors') }}</span></li>
                        <li>{{ ctrans('Click') }} <span class="font-medium">{{ ctrans('+ Custom connector') }}</span> {{ ctrans('and choose') }} <span class="font-medium">{{ ctrans('Remote') }}</span></li>
                        <li>{{ ctrans('Name: type') }} <span class="font-medium">{{ ctrans("Aiku") }}</span>. {{ ctrans('Server URL: paste the address above') }}</li>
                        <li>{{ ctrans('For authentication choose') }} <span class="font-medium">{{ ctrans('API Key') }}</span> {{ ctrans('and paste your key') }}</li>
                        <li>{{ ctrans('Accept the confirmation messages and you are done') }}</li>
                    </ol>
                </div>
            </details>

            <details class="rounded-md border border-gray-200">
                <summary class="cursor-pointer select-none px-4 py-2.5 text-sm font-medium hover:bg-gray-50">
                    ChatGPT
                </summary>
                <div class="space-y-2 px-4 pb-4 pt-1 text-sm text-gray-600">
                    <p class="text-xs text-amber-600">{{ ctrans('Needs a paid ChatGPT plan. No key needed — you will sign in with your normal Aiku login instead.') }}</p>
                    <ol class="list-decimal space-y-1.5 pl-5">
                        <li>{{ ctrans('Open ChatGPT and click your name (bottom left), then') }} <span class="font-medium">{{ ctrans('Settings') }}</span></li>
                        <li>{{ ctrans('Go to') }} <span class="font-medium">{{ ctrans('Connectors') }}</span>. {{ ctrans('If you do not see a create option, open') }} <span class="font-medium">{{ ctrans('Advanced') }}</span> {{ ctrans('and switch on') }} <span class="font-medium">{{ ctrans('Developer mode') }}</span></li>
                        <li>{{ ctrans('Click') }} <span class="font-medium">{{ ctrans('Create') }}</span>, {{ ctrans('name it') }} <span class="font-medium">{{ ctrans("Aiku") }}</span> {{ ctrans('and paste the address above') }}</li>
                        <li>{{ ctrans('Choose OAuth as authentication if asked, then click through — a page from Aiku will open') }}</li>
                        <li>{{ ctrans('Sign in with your normal Aiku username and password and click Approve') }}</li>
                        <li>{{ ctrans('In a new chat, enable the Aiku connector and ask your question') }}</li>
                    </ol>
                </div>
            </details>

            <details class="rounded-md border border-gray-200">
                <summary class="cursor-pointer select-none px-4 py-2.5 text-sm font-medium hover:bg-gray-50">
                    Google Gemini
                </summary>
                <div class="space-y-2 px-4 pb-4 pt-1 text-sm text-gray-600">
                    <p class="text-xs text-amber-600">{{ ctrans('Only works with a personal Google account — not a work or school account. No key needed.') }}</p>
                    <ol class="list-decimal space-y-1.5 pl-5">
                        <li>{{ ctrans('Open gemini.google.com, click') }} <span class="font-medium">{{ ctrans('Settings & help') }}</span> ({{ ctrans('bottom left') }}), {{ ctrans('then') }} <span class="font-medium">{{ ctrans('Connected apps') }}</span></li>
                        <li>{{ ctrans('Under custom apps, click to add one and paste the address above') }}</li>
                        <li>{{ ctrans('Follow the steps on screen — when an Aiku page opens, sign in with your Aiku username and password and click Approve') }}</li>
                        <li>{{ ctrans('Ask Gemini something like "How many orders did my shop get this week?"') }}</li>
                    </ol>
                </div>
            </details>

            <p class="text-xs text-gray-500">
                {{ ctrans('If connecting fails, close the Aiku page and click Connect again in your assistant. Use your own Aiku login, never a colleague\'s.') }}
            </p>
        </div>

        <div class="space-y-3">
            <h2 class="text-lg font-semibold">{{ ctrans('What your assistant can do') }}</h2>
            <p class="text-sm text-gray-600">
                {{ ctrans('An administrator decides this on your user. Ask your manager if your work needs more.') }}
            </p>

            <details v-for="ability in data.access.abilities" :key="ability.key" class="rounded-md border border-gray-200" :open="ability.key === 'can_use_mcp'">
                <summary class="flex cursor-pointer select-none items-center gap-2 px-4 py-2.5 text-sm font-medium hover:bg-gray-50">
                    <FontAwesomeIcon :icon="ability.writes ? 'fal fa-pencil' : 'fal fa-eye'" fixed-width aria-hidden="true" class="text-gray-400" />
                    {{ ability.title }}
                    <span v-if="ability.writes" class="whitespace-nowrap rounded-full bg-amber-100 px-2 py-0.5 text-xs font-normal text-amber-700">{{ ctrans('Can change') }}</span>
                </summary>
                <div class="space-y-3 px-4 pb-4 pt-1 text-sm text-gray-600">
                    <ul class="list-disc space-y-1 pl-5">
                        <li v-for="item in ability.items" :key="item">{{ item }}</li>
                    </ul>
                    <p v-if="ability.note" class="text-xs text-gray-500">{{ ability.note }}</p>
                    <div>
                        <p class="mb-1.5 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans('Try asking') }}</p>
                        <div class="flex flex-col gap-1.5">
                            <button
                                v-for="example in ability.examples"
                                :key="example"
                                type="button"
                                class="group flex items-start justify-between gap-2 rounded-md bg-gray-50 px-3 py-2 text-left italic text-gray-700 hover:bg-gray-100"
                                v-tooltip="ctrans('Copy')"
                                @click="onCopySnippet(example, example)"
                            >
                                <span>“{{ example }}”</span>
                                <FontAwesomeIcon :icon="copiedSnippet === example ? 'fal fa-check' : 'fal fa-copy'" fixed-width aria-hidden="true" class="mt-0.5 text-gray-400 group-hover:text-gray-600" />
                            </button>
                        </div>
                    </div>
                </div>
            </details>
        </div>

            <details class="rounded-md border border-gray-200 mt-6">
                <summary class="cursor-pointer select-none px-4 py-2.5 text-sm font-medium hover:bg-gray-50">
                    {{ ctrans('Access keys') }}
                    <span class="font-normal text-gray-400">— {{ ctrans('only if your assistant asks for one, like Perplexity') }}</span>
                </summary>
                <div class="space-y-4 px-4 pb-4 pt-2">
        <p class="text-sm text-gray-500">
            {{ ctrans('A key works like a password: anyone who has it can read your Aiku data. Only create one if your assistant asks for a key instead of letting you sign in.') }}
        </p>

        <form class="flex gap-2" @submit.prevent="onCreateToken">
            <InputText
                v-model="newTokenName"
                maxlength="64"
                :placeholder="ctrans('Give your key a name, e.g. Perplexity')"
                size="small"
                class="flex-1"
            />
            <Button
                nativeType="submit"
                :label="ctrans('Create key')"
                icon="fal fa-key"
                :loading="isCreating"
                :disabled="!newTokenName.trim()"
            />
        </form>
        <label class="flex items-start gap-2 text-sm text-gray-600">
            <Checkbox v-model="newTokenSeoOnly" binary />
            <span>{{ ctrans('For Looker Studio: this key can only read the SEO data of your shops, nothing else') }}</span>
        </label>
        <p v-if="errorMessage" class="text-xs text-red-500">{{ errorMessage }}</p>

        <div v-if="newPlainTextToken" class="rounded-md border border-amber-300 bg-amber-50 p-4 space-y-2">
            <p class="text-sm font-medium text-amber-800">
                {{ ctrans('Copy your key now and keep it somewhere safe. For security, it will not be shown again.') }}
            </p>
            <div class="flex items-center gap-2">
                <code class="flex-1 break-all rounded bg-white px-2 py-1 text-xs border border-amber-200 select-all">{{ newPlainTextToken }}</code>
                <Button
                    :label="isCopied ? ctrans('Copied!') : ctrans('Copy')"
                    icon="fal fa-copy"
                    type="tertiary"
                    size="xs"
                    @click="onCopyToken"
                />
            </div>
        </div>

        <table v-if="tokens.length" class="w-full text-sm">
            <thead>
                <tr class="border-b text-left text-gray-500">
                    <th class="py-2 font-medium">{{ ctrans('Name') }}</th>
                    <th class="py-2 font-medium">{{ ctrans('Created') }}</th>
                    <th class="py-2 font-medium">{{ ctrans('Last used') }}</th>
                    <th class="py-2"></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="token in tokens" :key="token.id" class="border-b last:border-0">
                    <td class="py-2 font-medium">
                        <FontAwesomeIcon icon="fal fa-key" class="mr-1.5 text-gray-400" fixed-width />{{ token.name }}
                    </td>
                    <td class="py-2 text-gray-500">{{ useFormatTime(token.created_at) }}</td>
                    <td class="py-2 text-gray-500">{{ token.last_used_at ? useFormatTime(token.last_used_at) : ctrans('Never') }}</td>
                    <td class="py-2 text-right">
                        <Button
                            :label="ctrans('Revoke')"
                            icon="fal fa-trash-alt"
                            type="negative"
                            size="xs"
                            :loading="deletingId === token.id"
                            @click="onDeleteToken(token)"
                        />
                    </td>
                </tr>
            </tbody>
        </table>
        <div v-else class="text-sm text-gray-400 italic">
            {{ ctrans('No keys yet.') }}
        </div>
                </div>
            </details>
    </div>
</template>