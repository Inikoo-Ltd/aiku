<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { ref, inject } from "vue"
import axios from "axios"
import Button from "@/Components/Elements/Buttons/Button.vue";


const props = defineProps<{ sessionUlid: string }>()
const emit = defineEmits<{
	(e: "submitted", payload: { name: string; email: string; phone: string }): void
}>()
const layout: any = inject("layout", {})
const baseUrl = layout?.appUrl ?? ""

const name = ref("")
const email = ref("")
const phone = ref("")
const loading = ref(false)
const error = ref<string | null>(null)

const submit = async () => {
	if (!props.sessionUlid || loading.value) return
	error.value = null
	loading.value = true
	try {
		await axios.post(`${baseUrl}/app/api/chats/sessions/${props.sessionUlid}/guest-profile`, {
			name: name.value,
			email: email.value,
			phone: phone.value,
		})
		const raw = localStorage.getItem("chat")
		let data: any = {}
		if (raw) {
			try {
				data = JSON.parse(raw)
			} catch {}
		}
		data.guest_profile_submitted = true
		data.contact_name = name.value
		data.saved_at = new Date().toISOString()
		localStorage.setItem("chat", JSON.stringify(data))
		emit("submitted", { name: name.value, email: email.value, phone: phone.value })
	} catch (e: any) {
		error.value = e?.response?.data?.message || ctrans("Failed to submit profile")
	} finally {
		loading.value = false
	}
}
</script>

<template>
	<div class="p-4 space-y-3">
		<div class="text-sm text-gray-700 font-medium">{{ ctrans("Please fill in your details to start the chat") }}</div>
		<div class="space-y-3">
			<div>
				<label class="text-xs font-medium text-gray-700">
					{{ ctrans("Name") }} <span class="text-red-500">*</span>
				</label>
				<input
					v-model="name"
					type="text"
					required
					class="w-full px-3 py-2 mt-1 border border-gray-300 rounded-md text-sm focus:ring-2 focus:ring-blue-200 focus:border-blue-500 outline-none" />
			</div>

			<div>
				<label class="text-xs font-medium text-gray-700">
					{{ ctrans("Email") }} <span class="text-red-500">*</span>
				</label>
				<input
					v-model="email"
					type="email"
					required
					class="w-full px-3 py-2 mt-1 border border-gray-300 rounded-md text-sm focus:ring-2 focus:ring-blue-200 focus:border-blue-500 outline-none" />
			</div>

			<div>
				<label class="text-xs font-medium text-gray-500">
					{{ ctrans("Phone") }} <span class="text-gray-400">({{ ctrans("optional") }})</span>
				</label>
				<input
					v-model="phone"
					type="tel"
					class="w-full px-3 py-2 mt-1 border border-gray-300 rounded-md text-sm focus:ring-2 focus:ring-blue-200 focus:border-blue-500 outline-none" />
			</div>
		</div>

		<div class="flex flex-col items-center justify-between gap-2">
			<div v-if="error" class="text-xs text-red-600">{{ error }}</div>
			<Button
				:loading="loading"
				@click="submit"
				:label="ctrans('Submit')"
				:full="true"
				>
			</Button
			>
		</div>
	</div>
</template>
