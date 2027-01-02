<script setup lang="ts">
import CheckoutComSandboxTestCard from "@/Components/Retina/CheckoutComSandboxTestCard.vue"
import CheckoutComFormError from "@/Components/Retina/CheckoutComFormError.vue"
import { Head, usePage, router } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import { capitalize } from "@/Composables/capitalize"
import { CheckoutComFlow } from "@/types/CheckoutComFlow"
import { FlashNotification as FlashNotificationType } from "@/types/FlashNotification"
import { getCurrentInstance, onMounted, ref } from "vue"
import { PageProps as InertiaPageProps } from "@inertiajs/core"
import FlashNotification from "@/Components/UI/FlashNotification.vue"
import { ctrans } from "@/Composables/useTrans"
import { loadCheckoutWebComponents } from "@checkout.com/checkout-web-components"
import axios from "axios"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { CheckoutTranslations } from "@/Composables/Unique/CheckoutFlowTranslation"
import { PageHeadingTypes } from "@/types/PageHeading"

const props = defineProps<{
    title: string,
    pageHead: PageHeadingTypes
    checkout_com_data: CheckoutComFlow
    top_up_payment_api_point_ulid: string
}>()

interface PagePropsWithFlash extends InertiaPageProps {
    flash: {
        notification?: FlashNotificationType
        pending_cko_payment_id?: string
    }
}

const isLoading = ref(true)
const hasFormFailed = ref(false)
const page = usePage<PagePropsWithFlash>()



const MAX_RETRIES = 12
const retryCount = ref(0)
const paymentDone = ref(false)
const fromPendingRedirect = ref(false)
const paymentNotice = ref<{ title: string, text: string, isError: boolean } | null>(null)


const hitWebhookAfterSuccess = async (paymentResponseId: string) => {
    try {
        const response = await axios.post(
            route("retina.webhooks.checkout_com.top_up_payment_completed", {
                topUpPaymentApiPoint: props.top_up_payment_api_point_ulid
            }),
            {
                "cko-payment-id": paymentResponseId
            }
        )


        const { status, msg } = response.data

        if (status === "success") {
            retryCount.value = 0
            if (response.data.credit_transaction_id) {
                router.post(route("retina.redirect_success_paid_top_up", {
                    creditTransaction: response.data.credit_transaction_id,
                }))
            } else {
                window.location.href = route("retina.top_up.dashboard")
            }

        } else if (status === "error") {
            console.warn("Payment error:", msg)
            paymentNotice.value = {
                title: ctrans("Something went wrong"),
                text: response.data.msg ? response.data.msg : ctrans("Failed to communicate with the payment service."),
                isError: true
            }

            if (fromPendingRedirect.value) {
                setTimeout(() => window.location.reload(), 2500)
            }

        } else {

            if (retryCount.value < MAX_RETRIES) {
                retryCount.value++
                console.info(`Retrying... attempt ${retryCount.value} of ${MAX_RETRIES}`)
                setTimeout(() => hitWebhookAfterSuccess(paymentResponseId), 5000)
            } else {
                retryCount.value = 0
                paymentNotice.value = {
                    title: ctrans("Payment still processing"),
                    text: ctrans("Your balance will be topped up automatically once the payment is confirmed."),
                    isError: false
                }
            }
        }
    } catch (error) {
        console.error("Checkout webhook failed:", error)
        retryCount.value = 0
        paymentNotice.value = {
            title: ctrans("Something went wrong"),
            text: error?.data?.message || error?.message || ctrans("Failed to communicate with the payment service."),
            isError: true
        }
    }
}

const topUpCheckout = getCurrentInstance()

onMounted(async () => {
    const pendingPaymentId = page.props?.flash?.pending_cko_payment_id
    if (pendingPaymentId) {
        fromPendingRedirect.value = true
        paymentDone.value = true
        isLoading.value = false
        hitWebhookAfterSuccess(pendingPaymentId)
        return
    }

    try {
        const checkout = await loadCheckoutWebComponents({
            paymentSession: props.checkout_com_data?.data,
            publicKey: props.checkout_com_data.public_key,
            environment: props.checkout_com_data.environment,
            locale: props.checkout_com_data.locale,
            onReady: () => {
            },

            onPaymentCompleted: (_component, paymentResponse) => {
                paymentDone.value = true
                hitWebhookAfterSuccess(paymentResponse.id)
            },

            onChange: (component) => {
            },
            onError: (component, error) => {
                console.error("onError", error, "Component", component.type)
            },
            appearance: {
                colorAction: "rgb(15, 22, 38)"
            },
            translations: CheckoutTranslations
        })

        if (topUpCheckout?.isUnmounted) {
            return
        }

        const flowComponent = checkout.create("flow")
        flowComponent.mount("#flow-container")
        setTimeout(() => {
            isLoading.value = false
        }, 2000)
    } catch (error) {
        console.error("Checkout.com card form failed to load:", error)
        globalThis.reportError?.(error)
        isLoading.value = false
        hasFormFailed.value = true
    }
})


</script>


<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <FlashNotification :notification="page.props.flash.notification" />
    <div class="flex justify-center">
        <div class="mt-6 relative w-full max-w-xl min-h-[200px]">
            <template v-if="!paymentDone">
                <CheckoutComSandboxTestCard :environment="props.checkout_com_data?.environment" />
                <CheckoutComFormError v-if="hasFormFailed" />
                <div id="flow-container" class="w-full border-b border-gray-300" />
                <div v-show="isLoading" class="pointer-events-none absolute top-0 h-full w-full z-10">
                    <div class="w-full min-h-[200px] h-full xmd:h-[511px] skeleton">
                    </div>
                </div>
            </template>

            <div v-else class="h-64 px-4 text-center flex flex-col items-center justify-center gap-y-2 bg-gray-100 border border-gray-300 rounded">
                <LoadingIcon v-if="!paymentNotice" class="text-3xl text-gray-500" />
                <div>{{ ctrans("Payment done. Waiting for confirmation...") }}</div>
                <div v-if="paymentNotice" role="alert" class="text-sm" :class="paymentNotice.isError ? 'text-red-600' : 'text-amber-700'">
                    <div class="font-medium">{{ paymentNotice.title }}</div>
                    <div>{{ paymentNotice.text }}</div>
                </div>
            </div>

            <Transition name="fade">
                <div v-if="retryCount > 0"
                    class="mt-4 px-4 py-2 rounded-lg bg-yellow-50 border border-yellow-300 text-yellow-800 text-sm font-medium flex items-center gap-2 animate-pulse">
                    <LoadingIcon />
                    {{ ctrans("Retrying payment... Attempt :retryCount of :max_retries", { retryCount: retryCount, max_retries: MAX_RETRIES }) }}
                </div>
            </Transition>

        </div>
    </div>


</template>


<style scoped>
.fade-enter-active, .fade-leave-active {
    transition: opacity 0.3s ease;
}

.fade-enter-from, .fade-leave-to {
    opacity: 0;
}
</style>