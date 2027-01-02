<script setup lang="ts">
import CheckoutComSandboxTestCard from "@/Components/Retina/CheckoutComSandboxTestCard.vue"
import CheckoutComFormError from "@/Components/Retina/CheckoutComFormError.vue"
import { getCurrentInstance, onMounted, onUnmounted, ref, inject, watch } from "vue"
import { isCardPaymentInFlight } from "@/Composables/useCheckoutComFlow"
import { loadCheckoutWebComponents } from '@checkout.com/checkout-web-components';
import { useCopyText } from "@/Composables/useCopyText"
import { router, usePage } from "@inertiajs/vue3"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCopy } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import { CheckoutTranslations } from "@/Composables/Unique/CheckoutFlowTranslation"
import CopyButton from "@/Components/Utils/CopyButton.vue"
library.add(faCopy)

const props = defineProps<{
    data: {
        public_key: string
        environment: 'sandbox' | 'production'
        locale: string
        data: {
            id: string
            payment_session_token: string
            payment_method: string
            payment_method_type: string
            payment_method_details: {
                card: {
                    brand: string
                    last4: string
                    exp_month: number
                    exp_year: number
                }
            }
        }
        pending_payment_id?: string | null
        paypal_payment_pending?: boolean
        order_payment_api_point: string
    }
    needToPay: number
    currency_code: string
}>()

const locale = inject('locale', {})
const layout = inject('layout', retinaLayoutStructure)

const currencyCode = props.currency_code || layout.iris?.currency?.code

const isLoading = ref(true)
const hasFormFailed = ref(false)
const isLoadingAfterSuccess = ref(false)
const MAX_RETRIES = 24;
const retryCount = ref(0);
const errorMessage = ref("")


const hitWebhookAfterSuccess = async (paymentResponseId: string) => {
  let status = 'pending'
  let responseData: { order_id?: number, msg?: string } = {}

  try {
    isLoadingAfterSuccess.value = true
    const response = await axios.post(
      route('retina.webhooks.checkout_com.order_payment_completed', {
        orderPaymentApiPoint: props.data.order_payment_api_point,
      }),
      {
        'cko-payment-id': paymentResponseId,
      }
    );

    responseData = response.data
    status = response.data.status
  } catch (error) {
    console.error("Checkout webhook failed:", error);
  } finally {
    isLoadingAfterSuccess.value = false
  }

  if (status === 'success') {
    retryCount.value = 0
    router.post(route('retina.redirect_success_paid_order', {
      order: responseData.order_id,
    }));
  } else if (status === 'error') {
    retryCount.value = 0
    errorMessage.value = responseData.msg || ctrans('Failed to communicate with the payment service.')
    setTimeout(() => window.location.reload(), 4000)
  } else if (retryCount.value < MAX_RETRIES) {
    retryCount.value++;
    setTimeout(() => hitWebhookAfterSuccess(paymentResponseId), 5000);
  } else {
    retryCount.value = 0
  }
};

const paymentResponseId = ref<string | null>(null)
watch(paymentResponseId, (id) => {
    isCardPaymentInFlight.value = !!id
})

const SESSION_RELOAD_AFTER_MS = 55 * 60 * 1000
const pageOpenedAt = Date.now()
let staleSessionCheck: ReturnType<typeof setInterval> | undefined
const reloadIfSessionStale = () => {
    if (document.visibilityState === "visible" && !paymentResponseId.value && Date.now() - pageOpenedAt > SESSION_RELOAD_AFTER_MS) {
        window.location.reload()
    }
}

const formOrderPaymentApiPoint = props.data.order_payment_api_point
const MOUNT_RELOAD_AT_KEY = "checkout-card-form-reloaded-on-mount-at"
const MOUNT_RELOAD_ONCE_PER_MS = 60 * 1000
const checkFormPrice = async (isMountCheck: boolean) => {
    if (document.visibilityState !== "visible" || paymentResponseId.value) {
        return
    }

    try {
        const response = await axios.get(route("retina.webhooks.checkout_com.order_payment_current", {
            orderPaymentApiPoint: formOrderPaymentApiPoint,
        }))
        if (response.data.current !== false || paymentResponseId.value) {
            return
        }
        if (isMountCheck) {
            if (Date.now() - Number(sessionStorage.getItem(MOUNT_RELOAD_AT_KEY)) < MOUNT_RELOAD_ONCE_PER_MS) {
                return
            }
            sessionStorage.setItem(MOUNT_RELOAD_AT_KEY, String(Date.now()))
        }
        window.location.reload()
    } catch (error) {
        console.error("Card form price check failed:", error)
    }
}
const reloadIfPriceChanged = () => checkFormPrice(false)
const reloadIfRestoredFromHistory = (event: PageTransitionEvent) => {
    if (event.persisted) {
        reloadIfPriceChanged()
    }
}
watch(() => props.data.order_payment_api_point, reloadIfPriceChanged)

onUnmounted(() => {
    clearInterval(staleSessionCheck)
    document.removeEventListener("visibilitychange", reloadIfSessionStale)
    document.removeEventListener("visibilitychange", reloadIfPriceChanged)
    window.removeEventListener("pageshow", reloadIfRestoredFromHistory)
})

const paymentCard = getCurrentInstance()

onMounted(async () => {
    staleSessionCheck = setInterval(reloadIfSessionStale, 60 * 1000)
    document.addEventListener("visibilitychange", reloadIfSessionStale)
    document.addEventListener("visibilitychange", reloadIfPriceChanged)
    window.addEventListener("pageshow", reloadIfRestoredFromHistory)

    const pendingPaymentId = props.data.pending_payment_id || usePage().props?.flash?.pending_cko_payment_id
    if (pendingPaymentId) {
        paymentResponseId.value = pendingPaymentId
        isLoading.value = false
        hitWebhookAfterSuccess(pendingPaymentId)
        return
    }

    checkFormPrice(true)

    try {
        const checkout = await loadCheckoutWebComponents({
            paymentSession: props.data?.data,
            publicKey: props.data.public_key,
            environment: props.data.environment,
            locale: layout?.iris?.website_i18n?.current_language?.code,
            onReady: () => {
            },

            onPaymentCompleted: (_component, paymentResponse) => {
                paymentResponseId.value = paymentResponse.id
                hitWebhookAfterSuccess(paymentResponse.id)
            },

            onChange: (component) => {
            },
            onError: (component, error) => {
                console.error("onError error:", error)
                console.error("onError component:", component)
            },
            appearance: {
                colorAction: 'rgb(15, 22, 38)',
            },
            translations: CheckoutTranslations
        })

        if (paymentCard?.isUnmounted) {
            return
        }

        const flowComponent = checkout.create('flow');
        flowComponent.mount('#flow-container');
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

const isRecentlyCopied = ref(false)
const onClickCopy = (textToCopy: string) => {
    isRecentlyCopied.value = true
    useCopyText(textToCopy)
    setTimeout(() => {
        isRecentlyCopied.value = false
    }, 3000)
}
</script>

<template>
    <div class="relative w-full max-w-xl isolate mx-auto my-4 md:my-8 xoverflow-hidden">
        <div class="mb-2 pl-2">
            {{ ctrans("Need to pay") }}: <span class="font-bold">{{ locale.currencyFormat(currencyCode, Number(props.needToPay).toFixed(2)) }}</span>
            <Transition name="spin-to-right">
                <FontAwesomeIcon v-if="isRecentlyCopied" icon="fal fa-check" class="ml-1 text-green-500" fixed-width
                    aria-hidden="true" />
                <FontAwesomeIcon v-else @click="() => onClickCopy(props.needToPay.toFixed(2))" icon="fal fa-copy"
                    class="ml-1 text-gray-400 hover:text-gray-600 cursor-pointer" fixed-width aria-hidden="true" />
            </Transition>
        </div>

        <!-- Section: Flow Container -->
        <div class="relative min-h-[200px]">
            <template v-if="!paymentResponseId">
                <div v-if="props.data.paypal_payment_pending" class="mb-3 px-3 py-2 text-sm text-amber-800 bg-amber-50 border border-amber-300 rounded">
                    {{ ctrans("Your PayPal payment for this order is still waiting for PayPal to confirm it, which can take up to a week. If you pay again now, you will pay twice and we will refund one of the payments.") }}
                </div>
                <CheckoutComSandboxTestCard :environment="props.data?.environment" />
                <CheckoutComFormError v-if="hasFormFailed" />
                <div xv-show="!isLoading" id="flow-container" class="xabsolute w-full xborder-b border-gray-300" />
                <div v-show="isLoading" class="pointer-events-none absolute top-0 h-full w-full z-10">
                    <div class="w-full min-h-[200px] h-full xmd:h-[511px] skeleton" xclass="isLoading ? 'skeleton' : ''">
                    </div>
                </div>
            </template>

            <div v-else class="h-64 px-4 text-center flex flex-col items-center justify-center gap-y-2 bg-gray-100 border border-gray-300 rounded">
                <FontAwesomeIcon icon="fal fa-check-circle" class="text-3xl ml-1 text-green-500" fixed-width aria-hidden="true" />
                <div>{{ ctrans("Payment done. Waiting for confirmation...") }}</div>
                <div class="text-sm text-gray-500">{{ ctrans("Your order will be submitted automatically once the payment is confirmed.") }}</div>
                <LoadingIcon v-if="retryCount > 0" class="text-xl text-gray-500" />
                <div v-if="errorMessage" class="text-sm text-red-600">{{ errorMessage }}</div>
            </div>

            <div v-show="isLoadingAfterSuccess && retryCount === 0" class="bg-black/70 text-white text-5xl flex justify-center items-center absolute top-0 h-full w-full z-10">
                <LoadingIcon />
            </div>
        </div>
    </div>
</template>
