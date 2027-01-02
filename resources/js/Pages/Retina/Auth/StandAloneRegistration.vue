<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import { router, useForm } from "@inertiajs/vue3"
import { ref, onMounted, nextTick, provide } from "vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import { ctrans } from "@/Composables/useTrans"
import IconField from "@/Components/Pure/IconField.vue"
import InputIcon from "@/Components/Pure/InputIcon.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faEnvelope } from "@far"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBuilding, faGlobe, faPhone, faUser, faInfoCircle } from "@fal"
import { faAsterisk, faExclamationTriangle } from "@fas"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import FieldStandaloneRegistration from "./Field/FieldStandaloneRegistration.vue"
import { getRefRedirect } from "@/Composables/Retina/useGetRedirectUrl"
import { pushGtmEventAndWaitForTags, buildRegistrationUserData } from "@/Composables/useGtm"
import Modal from "@/Components/Utils/Modal.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { get } from "lodash-es"

library.add(faEnvelope, faUser, faAsterisk, faExclamationTriangle, faInfoCircle, faPhone, faBuilding, faGlobe)

// Set default layout
const props = defineProps<{
  	requiresPhoneNumber: boolean,
	countriesAddressData: {},
	defaultCountryId?: number | null,
	polls: [],
	registerRoute: {
		name: string,
		parameters: string,
	},
	client: {
		email?: string
		contact_name?: string
	} | null
	whatsapp_newsletter_offered?: boolean
	registration_settings: {
		marketing_opt_in_label: string
		marketing_opt_in_default: boolean
		whatsapp_newsletter_label: string
		whatsapp_newsletter_default: boolean
		company_name_label: string,
        company_name_placeholder: string,
        tax_number_is_required: boolean
	}
}>()


const initialPollReplies = props.polls.map((poll) => ({
	...poll,
	answer: poll.type === "option" ? null : "",
}))


const form = useForm({
	contact_name: props.client?.contact_name || "",
	email: props.client?.email || "",
	phone: "",
	company_name: "",
	contact_website: "",
	password: "",
	password_confirmation: "",
	contact_address: {},
	poll_replies: initialPollReplies,
	is_opt_in: props.registration_settings.marketing_opt_in_default,
	is_whatsapp_newsletter_opt_in: !!props.whatsapp_newsletter_offered && (props.registration_settings.whatsapp_newsletter_default ?? false),
	interest: [],
    tax_number: '',
    dic: '',
    identity_document_number: '',

})

// Define reactive variables
const isLoading = ref(false)

const submit = () => {
    const fieldsOfSelectedCountry = get(props.countriesAddressData, [get(form, ['contact_address', 'country_id'], []), 'fields'], {});
	if (props.requiresPhoneNumber && !form.phone) {
		form.setError('phone', ctrans("Phone number is required"))
		return
	}
    let isAddressFieldFailedPass = false
    for (const [fieldName, fieldData] of Object.entries(fieldsOfSelectedCountry)) {
        if (fieldData.required && !get(form, ['contact_address', fieldName])) {
            form.setError(fieldName, ctrans(":name is required", { name: fieldName }));
            isAddressFieldFailedPass = true;
        } else {
            form.clearErrors(fieldName);
        }
    }
    if (isAddressFieldFailedPass) {
        return;
    }

	const { isDirty, errors, __rememberable, hasErrors, progress, wasSuccessful, ...xxx } = form
	if (form.password == form.password_confirmation) {
		if (isUserInputPassed(xxx)) return  // Check <script> and HTML tag in user input
		
		form
		.transform((data) => ({
			...data,
			...xxx,
			tiktok_code: route().queryParams?.tiktok_code
		}))
		.post(route(props.registerRoute.name, props.registerRoute.parameters), {
			preserveScroll: true,
			onStart: () => {
				isLoading.value = true
			},
			onError: () => {
				isLoading.value = false
			},
			onFinish: () => {

			},
			onSuccess: async () => {
				const gtmTagsFired = pushGtmEventAndWaitForTags('registrationSuccess', {
					user_data: buildRegistrationUserData(form, props.countriesAddressData),
				})

				const redirectUrl = await getRefRedirect({ registered: true })
				await gtmTagsFired

				router.cancelAll({ sync: false })
				window.location.href = redirectUrl
			}
		})
	} else {
		form.setError("password", ctrans("The passwords do not match"))
		form.setError("password_confirmation", ctrans("The passwords do not match"))
	}
}



// Autofocus first PureInput on mount
onMounted(async () => {
	await nextTick()
	document.getElementById("contact_name")?.focus()
})

const registrationWarning = ref({})
provide('registrationWarning', registrationWarning)

const is_agree_tnc = ref(false)
const is_error_tnc = ref(false)

// Section: Sanitize user's input, wether it contains <script> tag or HTML tag
const isModalRemoveScript = ref(false)
const isModalRemoveHtml = ref(false)
const isUserInputPassed = (dataToCheck: {}) => {
	// Check if any field contains <script> tag (for isModalRemoveScript)
	for (const key in dataToCheck) {
		const inputValue = dataToCheck[key]
		if (/<script>/i.test(inputValue)) {
			isModalRemoveScript.value = true
			form.errors[key] = ctrans("Script tags are not allowed.")
			return true // Stop further checks if a script tag is found
		}
	}

	// Check if any field contains HTML tags (for isModalRemoveHtml)
	for (const key in dataToCheck) {
		const inputValue = dataToCheck[key]
		if (/<[^>]+>/i.test(inputValue) && !/<script>/i.test(inputValue)) {
			isModalRemoveHtml.value = true
			form.errors[key] = ctrans("HTML tags are not allowed.")
			return true // Stop further checks if HTML tags are found
		}
	}
}
</script>

<template>
	
    <Head :title="ctrans('Registration Form')" />
	<div class="pt-8">


		<div class="max-w-2xl mx-auto my-8">
			
			<div class="text-4xl font-semibold flex justify-center mb-8">
				{{ ctrans("Register") }}
			</div>

			<!-- Card container -->
			<div class="bg-white border border-gray-200 rounded-lg shadow-md overflow-hidden">
				<!-- Card header -->
				<div class="px-6 py-4 border-b border-gray-200">
					<h2 class="text-lg">
						{{ ctrans("Fill the form to complete your registration") }}
					</h2>
				</div>
				
				<form @submit.prevent="submit" class="space-y-12 px-14 pb-10">
					<div class="border-b border-gray-900/10 pb-12">
						<div class="mt-10 grid grid-cols-1 gap-x-6 gap-y-8 sm:grid-cols-6">
							<!-- Email -->
							<div class="sm:col-span-6">
								<label
									for="email"
									class="block text-sm font-medium text-gray-700"
                                >
									<FontAwesomeIcon icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
									{{ ctrans("Email") }}
									<FontAwesomeIcon v-tooltip="ctrans('Will be used as your username as well')" icon="fal fa-info-circle" class="text-gray-400 hover:text-gray-600" fixed-width aria-hidden="true" />
								</label>

								<div class="mt-2">
									<IconField class="w-full" :class="form.errors.email ? 'errorShake rounded-lg' : ''">
										<InputIcon>
											<FontAwesomeIcon :icon="faEnvelope" fixed-width />
										</InputIcon>

										<InputText
											v-model="form.email"
											@change="() => form.clearErrors('email')"
											type="email"
											id="email"
											name="email"
											class="w-full"
											xdisabled
											required />
									</IconField>

									<p v-if="form.errors.email" class="text-sm text-red-600 mt-1">
										{{ form.errors.email }}
									</p>
								</div>
							</div>

							<!-- Password -->
							<div class="sm:col-span-3">
								<label
									for="password"
									class="capitalize block text-sm font-medium text-gray-700"
								>
									<FontAwesomeIcon icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
									{{ ctrans("Password") }}
									</label>
								<div class="mt-2 password">
									<PureInput
										v-model="form.password"
										@update:modelValue="(e) => form.clearErrors('password')"
										:type="'password'"
										:class="form.errors.password ? 'errorShake' : ''"
										required />
									<p v-if="form.errors.password" class="text-sm text-red-600 mt-1">
										{{ form.errors.password }}
									</p>
								</div>
							</div>
							
							<!-- Retype Password -->
							<div class="sm:col-span-3">
								<label
									for="password-confirmation"
									class="capitalize block text-sm font-medium text-gray-700"
								>
									<FontAwesomeIcon icon="fas fa-asterisk" class="text-red-500 text-xxs" fixed-width aria-hidden="true" />
									{{ ctrans("Retype Password") }}
								</label>
								<div class="mt-2 password">
									<PureInput
										v-model="form.password_confirmation"
										:type="'password'"
										:class="form.errors.password_confirmation ? 'errorShake' : ''"
										required />
									<p
										v-if="form.errors.password_confirmation"
										class="text-sm text-red-600 mt-1">
										{{ form.errors.password_confirmation }}
									</p>
								</div>
							</div>

							<FieldStandaloneRegistration
								:countriesAddressData
								:defaultCountryId
								:polls
								:form
								:requiresPhoneNumber="props.requiresPhoneNumber"
								:registration_settings
							/>
							
							<!-- Opt in newsletter -->
							<div class="flex xitems-center gap-2 sm:col-span-6">
								<Checkbox v-model="form.is_opt_in" inputId="opt_in_newsletter" name="opt_in_newsletter" binary class="mt-0.5" />
								<label for="opt_in_newsletter">
									{{ registration_settings?.marketing_opt_in_label ?? ctrans("Opt in to our newsletter for updates and offers.") }}
								</label>
							</div>

							<!-- Opt in WhatsApp newsletter -->
							<div v-if="whatsapp_newsletter_offered" class="flex xitems-center gap-2 sm:col-span-6">
								<Checkbox v-model="form.is_whatsapp_newsletter_opt_in" inputId="opt_in_whatsapp_newsletter" name="opt_in_whatsapp_newsletter" binary class="mt-0.5" />
								<label for="opt_in_whatsapp_newsletter">
									{{ registration_settings?.whatsapp_newsletter_label ?? ctrans("Opt in to receive our newsletter and offers via WhatsApp.") }}
								</label>
							</div>

							<!-- Opt in newsletter -->
							<div class="flex xitems-center gap-2 sm:col-span-6" :class="is_error_tnc ? 'errorShake' : ''">
								<Checkbox v-model="is_agree_tnc" @update:model-value="() => is_error_tnc = false" inputId="is_agree_tnc" name="is_agree_tnc" binary class="mt-0.5" />
								<label for="is_agree_tnc">
									<a href="/terms-and-conditions" target="_blank" class="underline">
										{{ ctrans("I agree with the terms and conditions") }}
									</a>
								</label>
							</div>
						</div>
					</div>

					<!-- Submit Button -->
					<div>
						<!-- Warning: only tax_number -->
						<div
							v-if="registrationWarning.tax_number"
							class="mb-4 bg-amber-100 rounded text-amber-700 border border-amber-300 px-4 py-2"
							>
							<span class="font-bold">{{ ctrans('Warning') }}:</span>
							<ul class="list-disc list-inside">
								<!-- handle string or array error shapes -->
								<li v-if="Array.isArray(registrationWarning.tax_number)" v-for="(msg, i) in registrationWarning.tax_number" :key="i">
									{{ msg }}
								</li>
								<li v-else>
									{{ registrationWarning.tax_number }}
								</li>
							</ul>
						</div>

						<!-- Errors (everything except tax_number) -->
						<div
							v-if="Object.keys(form?.errors ?? {}).filter(k => k !== 'tax_number').length"
							class="mb-4 text-red-600"
						>
							<span class="font-bold">{{ ctrans('Errors') }}:</span>
							<ul class="list-disc list-inside">
								<template v-for="(error, key) in form.errors" :key="key">
									<template v-if="key !== 'tax_number'">
										<li v-if="Array.isArray(error)" v-for="(msg, i) in error" :key="i">{{ msg }}</li>
										<li v-else>{{ error }}</li>
									</template>
								</template>
							</ul>
						</div>

						<div class="relative flex justify-end">
							<button
								type="submit"
								:disabled="isLoading"
								class="w-full inline-flex justify-center items-center px-6 bg-black disabled:opacity-70 py-3 border border-transparent text-sm font-medium rounded-md shadow-sm text-white focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
								<span v-if="isLoading" class="loader mr-2">
									<LoadingIcon />
								</span>
								{{ ctrans("Register") }}
							</button>
							<div @click="() => !is_agree_tnc ? is_error_tnc = true : submit()" class="absolute inset-0 cursor-pointer">

							</div>
						</div>
					</div>
				</form>
			</div>
		</div>

		<!-- Modal: if user put <script> in the field -->
		<Modal :isOpen="isModalRemoveScript" @onClose="isModalRemoveScript = false" width="w-full max-w-lg">
			<div class="flex min-h-full items-end justify-center text-center sm:items-center px-2 py-3">
				<div class="relative transform overflow-hidden rounded-lg bg-white text-left transition-all w-full">
					<div>
						<div class="mx-auto flex size-16 items-center justify-center rounded-full bg-gray-100" >
							<FontAwesomeIcon icon='fas fa-exclamation-triangle' class="text-red-500 text-4xl" fixed fixed-width aria-hidden='true' />
						</div>
						
						<div class="mt-3 text-center sm:mt-3">
							<div as="h3" class="font-semibold text-2xl text-red-600">
								{{ ctrans('Don\'t do that to us') }}!
							</div>
							<div class="mt-2 text-sm opacity-75">
								{{ ctrans('Please remove the script before you submit') }}
							</div>
						</div>
					</div>

					<div class="mt-5 sm:mt-6">
						<Button
							@click="() => isModalRemoveScript = false"
							:label="ctrans('Okay')"
							full
						/>
					</div>
				</div>
			</div>
		</Modal>
		
		<!-- Modal: if user put HTML code in the field -->
		<Modal :isOpen="isModalRemoveHtml" width="w-full max-w-2xl" @close="isModalRemoveHtml = false">
			<div class="flex min-h-full items-end justify-center text-center sm:items-center px-2 py-3">
				<div class="relative transform overflow-hidden rounded-lg bg-white text-left transition-all w-full">
					<div>
						<div class="mx-auto flex size-16 items-center justify-center rounded-full bg-gray-100" >
							<FontAwesomeIcon icon='fas fa-exclamation-triangle' class="text-amber-500 text-4xl" fixed fixed-width aria-hidden='true' />
						</div>
						
						<div class="mt-3 text-center sm:mt-3">
							<div as="h3" class="font-semibold text-2xl text-amber-600">
								{{ ctrans('Remove the HTML code') }}!
							</div>
							<div class="mt-2 text-sm opacity-75">
								{{ ctrans('It looks like you have added HTML code. Please remove the HTML code before you submit.') }}
							</div>
						</div>
					</div>

					<div class="mt-5 sm:mt-6">
						<Button
							@click="() => isModalRemoveHtml = false"
							:label="ctrans('Okay')"
							full
						/>
					</div>
				</div>
			</div>
		</Modal>
	</div>
</template>

<style scoped lang="scss">
.password {
	.p-PureInputtext {
		width: 100% !important;
	}
}
</style>
