/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 18 Feb 2025 02:01:02 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

import "./bootstrap";
import "../css/app.css";
import "../css/verba-phone.css";
import "../css/grp-dark.css";
import { createApp, h } from "vue";
import { createInertiaApp, http, router, usePage } from "@inertiajs/vue3";
import axios from "axios";
import { i18nVue } from "laravel-vue-i18n";
import { loadDateLocale } from "@/Composables/loadDateLocale";
import Notifications from "@kyvg/vue3-notification";
import { createPinia } from "pinia";
import * as Sentry from "@sentry/vue";
import FloatingVue, { vTooltip } from "floating-vue";
import "floating-vue/dist/style.css";
import Layout from "@/Layouts/Grp.vue";
import PrimeVue from "primevue/config";
import Aura from "@primevue/themes/aura";
import { definePreset } from "@primevue/themes";
import ConfirmationService from "primevue/confirmationservice";
import { ZiggyVue, route as ziggyRoute } from "ziggy-js";
import { setAgentOrganisations, withAgentRoutes } from "@/Composables/useAgentRoutes";
import { cacheCurrentRoute } from "@/Composables/cacheCurrentRoute";
import { followSavedAppearance, nightStylesheetsOnTheirWay, useAppearanceSync } from "@/Composables/useAppearance";
import { reloadOnNewBuild } from "@/Composables/reloadOnNewBuild";
import { noteUserInput, unattendedHeaders } from "@/Composables/unattendedTab";
import { cancelPageLoadsOnLeave } from "@/Composables/cancelPageLoadsOnLeave";
import { reloadOnEdgeChallenge } from "@/Composables/reloadOnEdgeChallenge";
import { ctrans } from "@/Composables/useTrans";
import { skipUnchangedTooltips } from "@/Composables/skipUnchangedTooltips";
import { useFlagEmojiFont } from "@/Composables/flagEmojiFont";
import flagFontUrl from "country-flag-emoji-polyfill/dist/TwemojiCountryFlags.woff2?url";
import { sentryDenyUrls, sentryIgnoreErrors } from "@/Composables/sentryNoise";
import { trackVisitStarts } from "@/Composables/visitTiming";
import { prefetchInboxListOnVisit } from "@/Composables/inboxListPrefetch";
import { startFreezeRecording } from "@/Composables/useInboxTimings";
import { lazyPlainTextTooltips, startSharedTooltip } from "@/Composables/sharedTooltip";
import { formatAppTitle } from "@/Composables/useAppTitle";

Object.hasOwn ??= (target, key) => Object.prototype.hasOwnProperty.call(target, key);
skipUnchangedTooltips(vTooltip);
lazyPlainTextTooltips(vTooltip);

// The page load itself is judged by the server, and what a tab asks for on opening is the tab, so a
// tab that reloads itself after a deploy stays in the background (unattendedTab.ts). The first input
// after a load tells the server the person is there, once: the load may not have counted.
let isPersonAnnounced = false;
const onUserInput = () => {
  noteUserInput();
  if (!isPersonAnnounced && usePage().props?.auth?.user) {
    isPersonAnnounced = true;
    axios.post(route("grp.chat.staff.here")).catch(() => {});
  }
};
["pointermove", "pointerdown", "keydown", "wheel", "touchstart"].forEach((type) =>
  window.addEventListener(type, onUserInput, { capture: true, passive: true })
);
// Inertia visits go through Inertia's own http client, not axios, so both get the header.
const markBackgroundRequest = (config) => {
  Object.assign(config.headers, unattendedHeaders());
  return config;
};
axios.interceptors.request.use(markBackgroundRequest);
http.onRequest(markBackgroundRequest);

const MyPreset = definePreset(Aura, {
  semantic: {
    primary: {
      50 : "{gray.50}",
      100: "{gray.100}",
      200: "{gray.200}",
      300: "{gray.300}",
      400: "{gray.400}",
      500: "{gray.500}",
      600: "{gray.600}",
      700: "{gray.700}",
      800: "{gray.800}",
      900: "{gray.900}",
      950: "{gray.950}"
    },
    colorScheme: {
      dark: {
        surface  : { 0: "#ffffff", 50: "#f1f2f4", 100: "#e9ebee", 200: "#c9cdd4", 300: "#b3b8c1", 400: "#969ca7", 500: "#767c87", 600: "#535861", 700: "#3b3f47", 800: "#26292f", 900: "#1b1d21", 950: "#1b1d21" },
        formField: { color: "{surface.100}", borderColor: "{surface.700}", hoverBorderColor: "{surface.600}" },
        text     : { color: "{surface.100}", hoverColor: "{surface.100}" }
      }
    }
  },
  components: {
    dialog: {
      header: { padding: "1rem 1.25rem 0.5rem", gap: "0.5rem" },
      title : { fontSize: "0.875rem", fontWeight: "600" },
      css   : `
        .p-dialog .p-dialog-title { color: var(--tone-ink-body, #374151); }
        .p-dialog .p-dialog-header .p-dialog-close-button.p-button { width: 1.75rem; height: 1.75rem; min-width: 0; padding: 0; border: 0; background: transparent; color: var(--tone-ink-faint, #9ca3af); box-shadow: none; outline: none; }
        .p-dialog .p-dialog-header .p-dialog-close-button.p-button:hover,
        .p-dialog .p-dialog-header .p-dialog-close-button.p-button:focus-visible { background: var(--tone-fill, #f3f4f6); color: var(--tone-ink-body, #374151); box-shadow: none; outline: none; }
      `
    }
  }
});

router.on("before", (event) => {
  event.detail.visit.headers["X-Current-Url"] = window.location.href;
});
reloadOnNewBuild(router);
cancelPageLoadsOnLeave(router);
reloadOnEdgeChallenge(router);
trackVisitStarts(router);
prefetchInboxListOnVisit(router);

useFlagEmojiFont(flagFontUrl);

useAppearanceSync();
const savedAppearance = (page) => page.props.auth?.user?.settings?.appearance;
router.on("beforeUpdate", ({ detail: { page } }) => savedAppearance(page) && followSavedAppearance(savedAppearance(page), page.component));
router.on("success", ({ detail: { page } }) => followSavedAppearance(savedAppearance(page), page.component));

createInertiaApp(
  {
    title  : formatAppTitle,
    resolve: async name => {
      const pages = import.meta.glob("./Pages/Grp/**/*.vue");
      if (!pages) console.error(
        `File './Pages/Grp/${name}.vue' is not exist`);
      const [page] = await Promise.all([pages[`./Pages/Grp/${name}.vue`](), nightStylesheetsOnTheirWay()]);
      page.default.layout = page.default?.layout || Layout;
      return page;
    },
    setup({ el, App, props, plugin }) {
      const app = createApp({ render: () => h(App, props) });

      setAgentOrganisations(props.initialPage.props.layout?.agents?.data);
      router.on("navigate", (event) => setAgentOrganisations(event.detail.page.props.layout?.agents?.data));
      let pageName = props.initialPage.component;
      router.on("navigate", (event) => { pageName = event.detail.page.component; });
      startFreezeRecording(() => pageName);
      startSharedTooltip();
      window.route = withAgentRoutes(window.route);
      cacheCurrentRoute(window.route());
      cacheCurrentRoute(ziggyRoute(undefined, undefined, undefined, Ziggy));

      if (import.meta.env.VITE_SENTRY_GRP_DSN) {
        Sentry.init({
                      app,
                      dsn                     : import.meta.env.VITE_SENTRY_GRP_DSN,
                      environment             : import.meta.env.VITE_APP_ENV,
                      release                 : import.meta.env.VITE_RELEASE,
                      debug                   : false,
                      tracesSampleRate        : 1.0,
                      traceLifecycle          : "static",
                      profileSessionSampleRate: 0.3,
                      profileLifecycle        : "trace",
                      attachStacktrace        : false,
                      enhanceFetchErrorMessages: false,
                      dataCollection          : { cookies: false, httpHeaders: { request: { allow: ["user-agent", "referer"] }, response: false } },
                      beforeSend              : withoutHttpErrorStack,
                      ignoreErrors            : sentryIgnoreErrors,
                      denyUrls                : sentryDenyUrls,
                      integrations            : [
                        Sentry.httpClientIntegration(),
                        Sentry.browserTracingIntegration({
                                                           enableInp               : true,
                                                           enableLongAnimationFrame: false,
                                                           instrumentNavigation    : false,
                                                           instrumentBfcacheRestore: false,
                                                           beforeStartSpan         : nameSpanAfterRoute
                                                         }),
                        Sentry.browserProfilingIntegration()

                      ]
                    });

        Sentry.getClient().on("beforeEnvelope", withTranslatableProfileNames);

        const urlWithoutHash = (url) => new URL(url, window.location.href).href.split("#")[0];
        let tracedUrl = urlWithoutHash(props.initialPage.url);
        router.on("navigate", () => {
          if (urlWithoutHash(window.location.href) === tracedUrl) {
            return;
          }
          tracedUrl = urlWithoutHash(window.location.href);
          Sentry.startBrowserTracingNavigationSpan(Sentry.getClient(), {
            name      : window.location.pathname,
            op        : "navigation",
            attributes: { "sentry.segment.name.source": "url" }
          });
        });
      }

      app.use(plugin);
      app.config.globalProperties.ctrans = ctrans;  // global function for <template> -- Custom translation
      
      app.use(createPinia()).
        use(ZiggyVue, Ziggy).
        use({ install: (vueApp) => { vueApp.config.globalProperties.route = withAgentRoutes(vueApp.config.globalProperties.route); } }).
        use(Notifications).
        use(FloatingVue).
        use(ConfirmationService).
        use(PrimeVue, {
          theme: {
            preset : MyPreset,
            options: {
              darkModeSelector: ".dark"
            }
          }
        }).
        use(i18nVue, {
          resolve: async (lang) => {
            loadDateLocale(lang);
            const languages = import.meta.glob(
              "../../lang/*.json");
            return await languages[`../../lang/${lang}.json`]();
          }
        }).
        mount(el);

    },
    progress: {
      color: "#4B5563"
    }
  });

window.addEventListener("pageshow", (event) => {
  if (event.persisted) {
    window.location.reload();
  }
});

function nameSpanAfterRoute(context) {
  const routeName = route().current();
  if (!routeName) {
    return context;
  }

  return { ...context, name: "/" + routeName };
}

function withTranslatableProfileNames([, items]) {
  items.forEach(([{ type }, profile]) => {
    if (type === "profile_chunk" && profile.debug_meta?.images?.length === 0) {
      profile.debug_meta.images.push({ type: "sourcemap", code_file: "none", debug_id: "00000000-0000-0000-0000-000000000000" });
    }
  });
}

function withoutHttpErrorStack(event) {
  const exception = event.exception?.values?.[0];
  if (exception?.mechanism?.type?.startsWith("auto.http.client")) {
    delete exception.stacktrace;
  }

  return event;
}
