import { useLayoutStore } from "@/Stores/layout"
import { useLocaleStore } from "@/Stores/locale"
import { router, usePage } from "@inertiajs/vue3"
import axios from "axios"
import { loadLanguageAsync } from "laravel-vue-i18n"
import { watch, watchEffect } from "vue"
import { useEchoGrpPersonal } from '@/Stores/echo-grp-personal.js'
import { useEchoGrpGeneral } from '@/Stores/echo-grp-general.js'
import { announcedUser, useLiveUsers } from '@/Stores/active-users'
import { focusUntil, isFocusOn } from '@/Composables/useFocusMode'
import { useChatAgentPresence } from '@/Composables/useChatAgentPresence'
import { resetStuckOverlays } from '@/Composables/resetStuckOverlays'
import { setSavedSidebarColour } from '@/Composables/useSidebarColour'
import { applyOwnBubbleColour, storedBubbleColour } from '@/Components/Messaging/chatWallpaper'
import { setComponentDebugInfo } from '@/Composables/useComponentDebugInfo'
import { buildNavigationTheme } from '@/Composables/useNavigationTheme'
import { startUiUsage } from '@/Composables/useUiUsage'
import { ctrans } from '@/Composables/useTrans'
import { isRightToLeft } from '@/Composables/isRightToLeft'

const PRIVATE_ROUTE_PREFIXES = ['grp.chat.staff.show', 'grp.chat.staff.ops.show', 'grp.chat.staff.groups.show', 'grp.chat.staff.groups.slack.show', 'grp.chat.staff.direct.slack.show', 'grp.chat.staff.access.', 'grp.chat.staff.help.', 'grp.chat.staff.calls.window']

export const initialiseApp = () => {
    const layout = useLayoutStore()
    const locale = useLocaleStore()

    // Declaring here cuz some component failing retrieve on first load (EmployeePosition.vue)
    layout.currentParams = route().routeParams

    let storageLayout: any
    if (typeof window !== "undefined") {
        storageLayout = JSON.parse(localStorage.getItem('layout') || '{}')  // Get layout from localStorage
        layout.organisationsState = storageLayout  // { 'awa' : { currentShop: 'bali', currentWarehouse: 'ed' }, ... }
    }

    setComponentDebugInfo()

    const echoPersonal = useEchoGrpPersonal()
    const echoGeneral = useEchoGrpGeneral()


    useLiveUsers().subscribe()  // Websockets: active users
    echoGeneral.subscribe(usePage().props.layout?.group?.id)  // Websockets: notification


    if (usePage().props?.auth?.user) {
        echoPersonal.subscribe(usePage().props.auth.user.id)
        startUiUsage()

        if (usePage().props.auth.user.agent_id) {
            useChatAgentPresence().start()  // Chat agent liveness: heartbeat + idle detection
        }

        router.on('navigate', (event) => {

            // Close overlays left open by the previous page so they don't block clicks
            layout.stackedComponents = []
            resetStuckOverlays()

            setComponentDebugInfo()  // To see PHP action and Vue filename in console (window.component)

            layout.currentParams = route().routeParams  // current params
            layout.currentQuery = route().queryParams  // current query
            layout.currentRoute = route().current() || ''  // current route
            layout.shopState =   null// current route

            const currentRouteSplit = layout.currentRoute.split('.')  // to handle grp with route grp.xxx.zzz with org with route grp.org.xxx.zzz
            layout.currentModule = currentRouteSplit[1] == 'org' ? layout.currentRoute.split('.')[2] : layout.currentRoute.split('.')[1]  // grp.org.xxx.yyy.zzz to xxx

            if (layout.currentParams?.organisation) {
                // Set current shop, current warehouse, current fulfilment
                layout.organisationsState = {
                    ...layout.organisationsState,
                    [layout.currentParams.organisation]: {
                        currentShop: route().params.shop ?? layout.organisationsState?.[layout.currentParams.organisation]?.currentShop,
                        currentWarehouse: route().params.warehouse ?? layout.organisationsState?.[layout.currentParams.organisation]?.currentWarehouse,
                        currentFulfilment: route().params.fulfilment ?? layout.organisationsState?.[layout.currentParams.organisation]?.currentFulfilment,
                        currentType: route().params.shop ? 'shop' : route().params.fulfilment ? 'fulfilment' : layout.organisationsState?.[layout.currentParams.organisation]?.currentType
                    }
                }

                if (typeof window !== "undefined") {
                    localStorage.setItem('layout', JSON.stringify({
                        ...layout.organisationsState,
                        [layout.currentParams.organisation]: {
                            currentShop: layout.organisationsState?.[layout.currentParams.organisation]?.currentShop,
                            currentWarehouse: layout.organisationsState?.[layout.currentParams.organisation]?.currentWarehouse,
                            currentFulfilment: layout.organisationsState?.[layout.currentParams.organisation]?.currentFulfilment,
                            currentType: layout.organisationsState?.[layout.currentParams.organisation]?.currentType
                        }
                    }))
                }

               if(layout.currentParams.shop){
                  let organisation = layout?.organisations?.data.find((item)=> item.slug == layout.currentParams?.organisation)
                  if(organisation) {
                      let shop = organisation?.authorised_shops.find((item) => item.slug == layout.currentParams.shop)
                      layout.shopState = shop
                  }
               }
            }

            if (layout.currentParams?.agent) {
                // Set current shop, current warehouse, current fulfilment
                layout.agentsState = {
                    ...layout.agentsState,
                    [layout.currentParams.agent]: {
                        currentShop: route().params.shop ?? layout.agentsState?.[layout.currentParams.agent]?.currentShop,
                        currentWarehouse: route().params.warehouse ?? layout.agentsState?.[layout.currentParams.agent]?.currentWarehouse,
                        currentFulfilment: route().params.fulfilment ?? layout.agentsState?.[layout.currentParams.agent]?.currentFulfilment,
                        currentType: route().params.shop ? 'shop' : route().params.fulfilment ? 'fulfilment' : layout.organisationsState?.[layout.currentParams.agent]?.currentType
                    }
                }

                if (typeof window !== "undefined") {
                    localStorage.setItem('layout', JSON.stringify({
                        ...storageLayout,
                        [layout.currentParams.agent]: {
                            currentShop: layout.agentsState?.[layout.currentParams.agent]?.currentShop,
                            currentWarehouse: layout.agentsState?.[layout.currentParams.agent]?.currentWarehouse,
                            currentFulfilment: layout.agentsState?.[layout.currentParams.agent]?.currentFulfilment,
                            currentType: layout.agentsState?.[layout.currentParams.agent]?.currentType
                        }
                    }))
                }
            }

            const isPrivatePlace = PRIVATE_ROUTE_PREFIXES.some((prefix) => layout.currentRoute?.startsWith(prefix))
            const dataActiveUser = {
                ...announcedUser(usePage().props.auth.user),
                last_active: new Date(),
                action: 'navigate',
                focus_until: isFocusOn() ? focusUntil.value : null,
                avatar_thumbnail: usePage().props.avatar_thumbnail,
                current_page: {
                    route_name: isPrivatePlace ? null : layout.currentRoute,
                    route_params: isPrivatePlace ? null : layout.currentParams,
                    label: isPrivatePlace ? ctrans('In a chat') : event.detail.page.props.title,
                    url: isPrivatePlace ? null : event.detail.page.url,
                    icon_left: usePage().props.live_users?.icon_left || null,
                    icon_right: usePage().props.live_users?.icon_right || null,
                },
            }

            // To avoid emit on logout
            if (dataActiveUser.id && layout.currentRoute !== 'grp.websites.preview' && layout.currentRoute !== 'grp.websites.webpage.preview') {
                // Set to self
                useLiveUsers().liveUsers[usePage().props.auth.user.id] = dataActiveUser

                // Websockets: broadcast to others
                window.Echo.join(`grp.live.users`).whisper('otherIsNavigating', dataActiveUser)
            }

        })
    }

    let isFirstLanguage = true
    watch(() => usePage().props.localeData?.language?.code, (code) => {
        const isPageLoad = isFirstLanguage
        isFirstLanguage = false
        if (!code) return

        const pageIsRightToLeft = document.documentElement.dir === 'rtl'
        if (!isPageLoad && isRightToLeft(code) !== pageIsRightToLeft) {
            window.location.reload()
            return
        }
        loadLanguageAsync(code)
    }, { immediate: true })

    const applyBadges = (badges: Record<string, any>) => {
        layout.notifications = badges.notifications
        layout.ticket_badges = badges.ticket_badges
        layout.task_badges = badges.task_badges
        layout.development_badges = badges.development_badges
        layout.leave_covers = badges.leave_covers
        layout.dispatching_waiting_count = badges.dispatching_waiting_count
        layout.dispatching_production_count = badges.dispatching_production_count ?? 0
        layout.crm_waiting_count = badges.crm_waiting_count
        layout.crm_return_count = badges.crm_return_count
        layout.products_need_review_count = badges.products_need_review_count
        layout.master_updated_count = badges.master_updated_count
        layout.faire_skipped_count = badges.faire_skipped_count
        layout.supplier_submissions_received_count = badges.supplier_submissions_received_count ?? 0

        const coveredLeaveIds = layout.leave_covers.map((cover) => cover.id).join(",")
        layout.rightSidebar.leaveCovers = {
            show: layout.leave_covers.length > 0 && localStorage.getItem("leaveCoversDismissed") !== coveredLeaveIds,
            coveredLeaveIds,
        }
    }

    const fetchBadgesAfterPageLoad = () => {
        axios.get(route("grp.json.layout.badges"))
            .then(({ data }) => applyBadges(data))
            .catch(() => {})
    }

    if (usePage().props?.auth?.user && typeof window !== "undefined") {
        if (document.readyState === "complete") {
            fetchBadgesAfterPageLoad()
        } else {
            window.addEventListener("load", fetchBadgesAfterPageLoad, { once: true })
        }
    }

    const organisationNavigationRequested = new Set<string>()

    // Compared by identity so a colour the user has just picked in their profile is not immediately
    // overwritten by the props of the page load they picked it on
    let appliedAppTheme: string[] | undefined
    let appliedOrganisationColours: { [key: string]: string } | undefined
    let appliedChatTheme: string | undefined


    watchEffect(() => {
        // Aiku

        if (usePage().props.help_portal_url) {
            layout.help_portal_url = usePage().props.help_portal_url
        }

        if (typeof usePage().props.supplier_submissions_received_count === "number") {
            layout.supplier_submissions_received_count = usePage().props.supplier_submissions_received_count as number
        }

        // Set group
        if (usePage().props.layout?.group) {
            layout.group = usePage().props.layout.group
        }
        if (usePage().props.layout) {
            layout.has_group_access = !!usePage().props.layout.has_group_access
            layout.can_view_devops = !!usePage().props.layout.can_view_devops
            layout.second_step_prompt = usePage().props.layout.second_step_prompt ?? null
        }


        // Set App theme
        const propAppTheme = usePage().props.layout?.app_theme

        if (propAppTheme && propAppTheme !== appliedAppTheme) {
            appliedAppTheme = propAppTheme
            layout.app.theme = propAppTheme
        }

        /*
         * Kept in the store rather than read straight from the props: layout is a first load only
         * prop, so after an Inertia visit to another organisation the map is gone and the left
         * navigation would fall back to the app theme, which is the confusion this is here to end.
         */
        const propOrganisationColours = usePage().props.layout?.org_themes as { [key: string]: string } | undefined

        if (propOrganisationColours && propOrganisationColours !== appliedOrganisationColours) {
            appliedOrganisationColours = propOrganisationColours
            layout.app.organisation_colours = propOrganisationColours
        }

        // Left navigation follows the colour the user gave the organisation they are in, so they
        // can tell at a glance which one that is, and the app theme when they gave it none
        const currentOrganisation = layout.currentParams?.organisation
        const organisationColour = currentOrganisation ? layout.app.organisation_colours?.[currentOrganisation] : null

        layout.app.navigation_theme = buildNavigationTheme(organisationColour) ?? layout.app.theme

        // Set Chat theme
        const propChatTheme = usePage().props.layout?.chat_theme as string | undefined

        const propRightBarTheme = usePage().props.layout?.right_bar_theme as string | null | undefined
        const propThemes = `${propChatTheme}|${propRightBarTheme}`

        if (propChatTheme && propThemes !== appliedChatTheme) {
            appliedChatTheme = propThemes
            setSavedSidebarColour(propChatTheme, propRightBarTheme ?? propChatTheme)
        }
        applyOwnBubbleColour(storedBubbleColour())

        // Set App Environment
        if (usePage().props?.environment) {
            layout.app.environment = usePage().props?.environment
        }

        // Set latest app deployment time
        if (usePage().props?.last_deployment_at) {
            layout.app.last_deployment_at = usePage().props?.last_deployment_at
        }
        if (usePage().props?.last_deployment_hash) {
            layout.app.last_deployment_hash = usePage().props?.last_deployment_hash
        }
        if (usePage().props?.last_deployment_version) {
            layout.app.last_deployment_version = usePage().props?.last_deployment_version
        }


        // Set Organisations, Agents, Digital Agency (for Multiselect in TopBar)
        if (usePage().props.layout?.organisations) {
            layout.organisations = usePage().props.layout.organisations
        }
        if (usePage().props.layout?.agents) {
            layout.agents = usePage().props.layout.agents
        }
        if (usePage().props.layout?.digital_agency) {
            layout.digital_agency = usePage().props.layout.digital_agency
            // console.log('%c digital_agency', 'background: red; color: white', usePage().props.layout.digital_agency)
        }


        // Set Navigation (for LeftSidebar)
        if (usePage().props.layout?.navigation) {
            const navigation = usePage().props.layout.navigation
            layout.navigation = { ...navigation, org: Array.isArray(navigation.org) ? {} : navigation.org }
            organisationNavigationRequested.clear()
        }

        // Set Bookmarks (for Breadcrumbs), sent on first load only
        if (usePage().props.layout?.bookmarks) {
            layout.bookmarks = Array.isArray(usePage().props.layout.bookmarks)
                ? usePage().props.layout.bookmarks
                : []
        }


        // Set data of Locale (Language)
        if (usePage().props.localeData) {
            locale.locale_iso = usePage().props.localeData.locale_iso
            locale.language = usePage().props.localeData.language
            locale.languageOptions = usePage().props.localeData.languageOptions
        }


        // Set data of User (comes from app/Http/Resources/UI/GetLoggedUser.php)
        if (usePage().props.auth?.user) {
            layout.user = usePage().props.auth.user
        }

        if (usePage().props.avatar_thumbnail) {
            layout.avatar_thumbnail = usePage().props.avatar_thumbnail
        }

        if (usePage().props.order_alerts !== undefined) {
            layout.order_alerts = usePage().props.order_alerts as any
        }

        layout.app.name = "Aiku"
    })

    watchEffect(() => {
        const organisation = layout.currentParams?.organisation
        if (!organisation || !layout.navigation?.org || layout.navigation.org[organisation] || organisationNavigationRequested.has(organisation)) {
            return
        }

        organisationNavigationRequested.add(organisation)
        axios.get(route("grp.json.layout.organisation_navigation", { organisation }))
            .then(({ data }) => {
                layout.navigation.org[organisation] = data.navigation
            })
            .catch(() => organisationNavigationRequested.delete(organisation))
    })
}
