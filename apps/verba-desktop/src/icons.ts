export type IconDefinition = { readonly body: string }

const icon = (body: string): IconDefinition => ({ body })
const filled = (d: string) => `<path d="${d}" fill="currentColor"/>`
const dots = (points: Array<[number, number]>, r = 1.15) => `<g fill="currentColor" stroke="none">${points.map(([x, y]) => `<circle cx="${x}" cy="${y}" r="${r}"/>`).join("")}</g>`
const cutOut = (shape: string, holes: string) => `<mask id="{id}"><rect width="24" height="24" fill="#fff"/><g fill="#000" stroke="#000">${holes}</g></mask><g mask="url(#{id})">${shape}</g>`

const HOME = "M3 11.2 12 4l9 7.2"
const HOME_WALLS = "M5 9.6V20h4.5v-5.5h5V20H19V9.6"
const HOME_SOLID = "M12 3.6 4.4 9.7a1 1 0 0 0-.4.8V20h5.5v-5.5h5V20H20v-9.5a1 1 0 0 0-.4-.8z"
const BELL = "M6 15v-4.5a6 6 0 0 1 12 0V15l1.5 2.5h-15z"
const BELL_CLAPPER = "M10 19.6c.3 1 1.1 1.6 2 1.6s1.7-.6 2-1.6"
const PHONE = "M8.6 4.2l1.7 3.9-2 1.7c1.1 2.4 3.5 4.8 5.9 5.9l1.7-2 3.9 1.7-.4 2.2c-.2 1.3-1.4 2.2-2.7 2.1C9.9 19.2 4.8 14.1 4.3 7.3c-.1-1.3.8-2.5 2.1-2.7z"
const BUBBLE = "M5 4.5h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-7l-4.5 3.5v-3.5H5a2 2 0 0 1-2-2v-9a2 2 0 0 1 2-2z"
const BUBBLE_FRONT = "M10 9h8.5a2 2 0 0 1 2 2v4.5a2 2 0 0 1-2 2H18V20l-3-2.5h-5a2 2 0 0 1-2-2V11a2 2 0 0 1 2-2z"
const BUBBLE_BACK = "M16 7V5.5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h1.5"
const BUBBLE_BACK_SOLID = "M5 3.5h9a2 2 0 0 1 2 2V7h-6a3.5 3.5 0 0 0-3.5 3.5v3H5a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2z"
const SEARCH = `<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.4 15.4 20.5 20.5"/>`
const HASH = "M5 9h15M4 15h15M10 4 8 20M16 4l-2 16"
const CART = `<path d="M3 4h2.2l2.3 11h10.8l2-7.5H6.2"/>`
const WHEELS = `<circle cx="9" cy="19" r="1.4"/><circle cx="17" cy="19" r="1.4"/>`
const FOLDER = "M3.5 6.5a2 2 0 0 1 2-2h4l2 2.5h7a2 2 0 0 1 2 2v8.5a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2z"
const STAR = "M12 3.5 14.53 9.02 20.56 9.72 16.09 13.83 17.29 19.78 12 16.8 6.71 19.78 7.91 13.83 3.44 9.72 9.47 9.02z"
const SHIELD = "M12 3 4.5 6v5.5c0 4.6 3.1 8.1 7.5 9.5 4.4-1.4 7.5-4.9 7.5-9.5V6z"
const CHART_AXIS = "M4 3.5v16a1 1 0 0 0 1 1h15.5"
const CHART_BARS = `<rect x="7.5" y="11" width="2.5" height="5.5" rx=".5"/><rect x="11.75" y="7" width="2.5" height="9.5" rx=".5"/><rect x="16" y="9.5" width="2.5" height="7" rx=".5"/>`
const PERSON_FRONT = `<circle cx="9" cy="8.5" r="3.5"/>`
const PERSON_FRONT_BODY = "M3 20a6 6 0 0 1 12 0"
const PERSON_BACK = "M15 5.2a3.5 3.5 0 0 1 0 6.6M17.5 14.2A6 6 0 0 1 21 20"
const SIREN_DOME = "M6.5 16.5V12a5.5 5.5 0 0 1 11 0v4.5"
const SIREN_BASE = `<rect x="4.5" y="17" width="15" height="3.5" rx="1"/>`
const CIRCLE = `<circle cx="12" cy="12" r="8.5"/>`
const FILE = `<path d="M13.5 3.5H7a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9z"/><path d="M13.5 3.5V9H19"/>`
const MIC = `<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/>`
const MIC_SMALL = `<rect x="6.5" y="3" width="5.5" height="10" rx="2.75"/><path d="M3.5 10a5.75 5.75 0 0 0 11.5 0M9.25 15.75V20"/>`
const PADLOCK_SHACKLE = "M15.25 14.5v-1.75a2 2 0 0 1 4 0v1.75"
const PADLOCK_BODY = "M14.7 14.5h6.1a1.2 1.2 0 0 1 1.2 1.2v3.6a1.2 1.2 0 0 1-1.2 1.2h-6.1a1.2 1.2 0 0 1-1.2-1.2v-3.6a1.2 1.2 0 0 1 1.2-1.2z"
const VIDEO = `<rect x="3" y="6.5" width="12.5" height="11" rx="2"/><path d="M15.5 10.5 21 7.5v9l-5.5-3"/>`
const SLASH = `<path d="M3.5 3.5l17 17"/>`
const GEAR = "M10.07 5.69 10.62 3.31h2.76l.55 2.38a6.6 6.6 0 0 1 1.17.48l2.07-1.29 1.95 1.95-1.29 2.07a6.6 6.6 0 0 1 .48 1.17l2.38.55v2.76l-2.38.55a6.6 6.6 0 0 1-.48 1.17l1.29 2.07-1.95 1.95-2.07-1.29a6.6 6.6 0 0 1-1.17.48l-.55 2.38h-2.76l-.55-2.38a6.6 6.6 0 0 1-1.17-.48l-2.07 1.29-1.95-1.95 1.29-2.07a6.6 6.6 0 0 1-.48-1.17l-2.38-.55v-2.76l2.38-.55a6.6 6.6 0 0 1 .48-1.17L4.88 6.83l1.95-1.95 2.07 1.29a6.6 6.6 0 0 1 1.17-.48z"
const SUN_RAYS = "M12 5.2V3.2M16.81 7.19l1.41-1.41M18.8 12h2M16.81 16.81l1.41 1.41M12 18.8v2M7.19 16.81l-1.41 1.41M5.2 12h-2M7.19 7.19 5.78 5.78"

export const faArrowLeft = icon(`<path d="M19 12H5M11 6l-6 6 6 6"/>`)
export const faArrowRight = icon(`<path d="M5 12h14M13 6l6 6-6 6"/>`)
export const faChevronDown = icon(`<path d="M6 9l6 6 6-6"/>`)
export const faChevronRight = icon(`<path d="M9 6l6 6-6 6"/>`)
export const faChevronLeft = icon(`<path d="M15 6l-6 6 6 6"/>`)
export const faCheck = icon(`<path d="M5 12.5l4.5 4.5L19 7.5"/>`)
export const faCheckDouble = icon(`<path d="M3 13l4 4 9-9.5M11.5 16.5l.5.5 9-9.5"/>`)
export const faTimes = icon(`<path d="M6 6l12 12M18 6 6 18"/>`)
export const faPlus = icon(`<path d="M12 5v14M5 12h14"/>`)
export const faMinus = icon(`<path d="M5 12h14"/>`)
export const faBullhorn = icon(`<path d="M4 10v4a1 1 0 0 0 1 1h2l8 4.5v-15L7 9H5a1 1 0 0 0-1 1zM7 15l1.2 4.5h2.3L9.5 15.6M18.5 9.5a3.5 3.5 0 0 1 0 5"/>`)
export const faBox = icon(`<path d="M12 3.5 20 7.5v9L12 20.5 4 16.5v-9zM4 7.5l8 4 8-4M12 11.5v9"/>`)
export const faWarehouse = icon(`<path d="M3.5 20V8.5L12 4l8.5 4.5V20M7 20v-8h10v8M7 15h10"/>`)
export const faChartLine = icon(`<path d="${CHART_AXIS}"/><path d="M7.5 15l3.5-4 3 2.5 5-6"/>`)
export const faNewspaper = icon(`<path d="M5.5 4.5h11a1 1 0 0 1 1 1V18a2 2 0 0 0 2 2H6a2 2 0 0 1-2-2V6a1.5 1.5 0 0 1 1.5-1.5zM17.5 9h2a1 1 0 0 1 1 1v8a2 2 0 0 1-4 0M7.5 8h6M7.5 11.5h6M7.5 15h4"/>`)
export const faGift = icon(`<rect x="4" y="8.5" width="16" height="4" rx="1"/><path d="M5.5 12.5V19a1 1 0 0 0 1 1h11a1 1 0 0 0 1-1v-6.5M12 8.5V20M12 8.5C10.5 5 7 4.5 7 6.5s3 2 5 2c2 0 5 0 5-2S13.5 5 12 8.5z"/>`)
export const faCake = icon(`<path d="M4.5 20h15M5.5 20v-6.5a1.5 1.5 0 0 1 1.5-1.5h10a1.5 1.5 0 0 1 1.5 1.5V20M5.5 15.5c1.4 1 2.6 1 4 0s2.6-1 4 0 2.6 1 4 0M12 12V9M12 6.5c-.8-.8-.8-1.7 0-3 .8 1.3.8 2.2 0 3z"/>`)
export const faMapPin =icon(`<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.5"/>`)
export const faEllipsisH = icon(dots([[5.5, 12], [12, 12], [18.5, 12]], 1.6))
export const faEllipsisV = icon(dots([[12, 5.5], [12, 12], [12, 18.5]], 1.6))
export const faCircle = icon(`<circle cx="12" cy="12" r="6" fill="currentColor"/>`)

export const faHomeAlt = icon(`<path d="${HOME}"/><path d="${HOME_WALLS}"/>`)
export const faHomeAltSolid = icon(filled(HOME_SOLID))
export const faSearch = icon(SEARCH)
export const faSearchSolid = icon(`<g stroke-width="2">${SEARCH}</g>`)
export const faHashtag = icon(`<path d="${HASH}"/>`)
export const faHashtagSolid = icon(`<path d="${HASH}" stroke-width="2"/>`)
export const faShoppingCart = icon(CART + WHEELS)
export const faShoppingCartSolid = icon(`<path d="M3 4h2.2l2.3 11h10.8"/>${filled("M6.2 7.5h14.1l-2 7.5H7.5z")}<g fill="currentColor">${WHEELS}</g>`)
export const faVOps = icon(`<path d="M2.8 4h2l2.4 11h11l1.2-4.6M6 7.5h3"/><rect x="11" y="3" width="9.5" height="5.5" rx="1.5"/><path d="M13 8.5v2l2.2-2"/>${WHEELS}`)
export const faVOpsSolid = icon(`<path d="M2.8 4h2l2.4 11h11"/>${filled("M6 7.5h4.5v3h9l-1.2 4.5H7.2z")}<rect x="11" y="3" width="9.5" height="5.5" rx="1.5" stroke-width="1.65"/><g fill="currentColor">${WHEELS}</g>`)
export const faBell = icon(`<path d="${BELL}"/><path d="${BELL_CLAPPER}"/>`)
export const faBellSolid = icon(`${filled(BELL)}<path d="${BELL_CLAPPER}"/>`)
export const faBellSlash = icon(`<path d="${BELL}"/><path d="${BELL_CLAPPER}"/>${SLASH}`)
export const faPhone = icon(`<path d="${PHONE}"/>`)
export const faPhoneSolid = icon(filled(PHONE))
export const faPhoneSlash = icon(`<path d="${PHONE}"/><path d="M20.5 3.5l-17 17"/>`)
export const faComments = icon(`<path d="${BUBBLE_BACK}"/><path d="${BUBBLE_FRONT}"/>`)
export const faCommentsSolid = icon(`<path d="${BUBBLE_BACK_SOLID}" fill="currentColor" stroke="none"/>${filled(BUBBLE_FRONT)}`)
export const faCommentDots = icon(`<path d="${BUBBLE}"/>${dots([[8, 11], [12, 11], [16, 11]])}`)
export const faCommentDotsSolid = icon(cutOut(filled(BUBBLE), `<circle cx="8" cy="11" r="1.1"/><circle cx="12" cy="11" r="1.1"/><circle cx="16" cy="11" r="1.1"/>`))
export const faCommentAlt = icon(`<path d="${BUBBLE}"/>`)
export const faCommentPlus = icon(`<path d="${BUBBLE}"/><path d="M12 7.5v7M8.5 11h7"/>`)
export const faFolder = icon(`<path d="${FOLDER}"/>`)
export const faFolderSolid = icon(filled(FOLDER))
export const faFolderPlus = icon(`<path d="${FOLDER}"/><path d="M12 11v5M9.5 13.5h5"/>`)
export const faArrowUp = icon(`<path d="M12 19V5M6 11l6-6 6 6"/>`)
export const faArrowDown = icon(`<path d="M12 5v14M6 13l6 6 6-6"/>`)
export const faChartBar = icon(`<path d="${CHART_AXIS}"/>${CHART_BARS}`)
export const faChartBarSolid = icon(`<path d="${CHART_AXIS}"/><g fill="currentColor">${CHART_BARS}</g>`)
export const faUsers = icon(`${PERSON_FRONT}<path d="${PERSON_FRONT_BODY}"/><path d="${PERSON_BACK}"/>`)
export const faUsersSolid = icon(`<g fill="currentColor">${PERSON_FRONT}<path d="${PERSON_FRONT_BODY}z"/></g><path d="${PERSON_BACK}" stroke-width="1.65"/>`)
export const faShield = icon(`<path d="${SHIELD}"/>`)
export const faShieldSolid = icon(filled(SHIELD))
export const faShieldCheck = icon(`<path d="${SHIELD}"/><path d="M8.8 12.2l2.2 2.2 4.2-4.4"/>`)
export const faStarRegular = icon(`<path d="${STAR}"/>`)
export const faStarSolid = icon(filled(STAR))
export const faSiren = icon(`<path d="${SIREN_DOME}"/>${SIREN_BASE}<path d="M12 11v2.5"/>`)
export const faSirenOn = icon(`<path d="${SIREN_DOME}"/>${SIREN_BASE}<path d="M12 11v2.5M12 2.8v1.4M4.8 5.2l1 1M19.2 5.2l-1 1M3 11h1.4M19.6 11H21"/>`)
export const faSirenSolid = icon(`${filled("M6.5 15.9V12a5.5 5.5 0 0 1 11 0v3.9z")}<g fill="currentColor">${SIREN_BASE}</g>`)
export const faMoon = icon(filled("M19.5 14.5A8 8 0 1 1 9.5 4.5a6.5 6.5 0 0 0 10 10z"))
export const faSun = icon(`<circle cx="12" cy="12" r="3.8" fill="currentColor"/><path d="${SUN_RAYS}"/>`)

export const faUser = icon(`<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5a7.5 7.5 0 0 1 15 0"/>`)
export const faUserCircle = icon(`${CIRCLE}<circle cx="12" cy="10" r="3"/><path d="M6.5 18.2a6.5 6.5 0 0 1 11 0"/>`)
export const faUserPlus = icon(`<circle cx="9.5" cy="8" r="3.5"/><path d="M3 20a6.5 6.5 0 0 1 13 0M18.5 8.5v5M16 11h5"/>`)
export const faUserMinus = icon(`<circle cx="9.5" cy="8" r="3.5"/><path d="M3 20a6.5 6.5 0 0 1 13 0M16 11h5"/>`)
export const faCamera = icon(`<path d="M4.5 7.5h3l1.5-2.5h6l1.5 2.5h3a1.5 1.5 0 0 1 1.5 1.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18V9a1.5 1.5 0 0 1 1.5-1.5z"/><circle cx="12" cy="13" r="3.5"/>`)
export const faKey = icon(`<circle cx="8" cy="15" r="4"/><path d="M11 12l8-8M16 7l2.5 2.5M14 9l2 2"/>`)
export const faLock = icon(`<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5v-3a4 4 0 0 1 8 0v3M12 14.5v2"/>`)
export const faLockOpen = icon(`<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5v-3a4 4 0 0 1 7.7-1.5M12 14.5v2"/>`)
export const faUnlock = icon(`<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5v-3a4 4 0 0 1 7.7-1.5M12 14.5v2"/>`)
export const faEye = icon(`<path d="M2.8 12C4.8 7.8 8.1 5.5 12 5.5s7.2 2.3 9.2 6.5c-2 4.2-5.3 6.5-9.2 6.5S4.8 16.2 2.8 12z"/><circle cx="12" cy="12" r="3"/>`)
export const faAt = icon(`<circle cx="12" cy="12" r="3.5"/><path d="M15.5 8.5v4.75a2.25 2.25 0 0 0 4.5 0V12a8 8 0 1 0-3.2 6.4"/>`)
export const faArchive = icon(`<rect x="3.5" y="4" width="17" height="4.5" rx="1"/><path d="M5 8.5v10A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5v-10M10 12.5h4"/>`)
export const faBookmark = icon(`<path d="M6.5 3.5h11a1 1 0 0 1 1 1v16L12 16.5l-6.5 4v-16a1 1 0 0 1 1-1z"/>`)
export const faThumbtack = icon(`<path d="M9 3.5h6M10 3.5V9l-3.5 4h11L14 9V3.5M12 13v7.5"/>`)
export const faTrashAlt = icon(`<path d="M4 6.5h16M9.5 6.5v-2h5v2M6 6.5l1 13a1.5 1.5 0 0 0 1.5 1.4h7a1.5 1.5 0 0 0 1.5-1.4l1-13M10 10.5V17M14 10.5V17"/>`)
export const faNotes = icon(`<path d="M5.5 3.5h9l4 4v11a2 2 0 0 1-2 2h-11a2 2 0 0 1-2-2v-13a2 2 0 0 1 2-2z"/><path d="M14.5 3.5v4h4M8 11.5h8M8 15h5.5"/>`)
export const faCopy = icon(`<rect x="8.5" y="8.5" width="12" height="12" rx="2"/><path d="M15.5 8.5v-3a2 2 0 0 0-2-2h-8a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h3"/>`)
export const faLink = icon(`<path d="M10 14a4 4 0 0 0 5.7 0l3.2-3.2a4 4 0 0 0-5.7-5.7L12 6.3M14 10a4 4 0 0 0-5.7 0l-3.2 3.2a4 4 0 0 0 5.7 5.7l1.2-1.2"/>`)
export const faExternalLink = icon(`<path d="M13.5 4H20v6.5M20 4l-9 9M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"/>`)
export const faShare = icon(`<path d="M14 5l6 6-6 6M20 11h-8.5A7.5 7.5 0 0 0 4 18.5V20"/>`)
export const faSignOut = icon(`<path d="M9.5 20H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h3.5M15.5 7.5 20 12l-4.5 4.5M20 12H9.5"/>`)
export const faPaperPlane = icon(`<path d="M20.5 3.5 3.5 10.5l7 3 3 7zM20.5 3.5l-10 10"/>`)
export const faPaperclip = icon(`<path d="M19 11.5l-7.2 7.2a4.5 4.5 0 0 1-6.4-6.4l7.8-7.8a3 3 0 0 1 4.2 4.2l-7.6 7.6a1.5 1.5 0 0 1-2.1-2.1l6.8-6.8"/>`)
export const faBan = icon(`${CIRCLE}<path d="M5.8 5.8l12.4 12.4"/>`)
export const faTint = icon(`<path d="M12 3.5c3.4 4.2 6 7.3 6 10.6a6 6 0 0 1-12 0c0-3.3 2.6-6.4 6-10.6z"/>`)
export const faUpload = icon(`<path d="M12 15.5V4.5M7.5 9 12 4.5 16.5 9M4.5 15.5v3a1.5 1.5 0 0 0 1.5 1.5h12a1.5 1.5 0 0 0 1.5-1.5v-3"/>`)
export const faPencil = icon(`<path d="M15.5 4.5l4 4-11 11-5 1 1-5zM13 7l4 4"/>`)
export const faEraser = icon(`<path d="M8.5 20H20M4.6 14.4l8.8-8.8a2 2 0 0 1 2.8 0l3.2 3.2a2 2 0 0 1 0 2.8L12.6 18.4 8.5 20l-3.9-3.9a1.2 1.2 0 0 1 0-1.7zM9.5 10.5l5 5"/>`)
export const faPenToSquare = icon(`<path d="M11 4.5H6a2 2 0 0 0-2 2V18a2 2 0 0 0 2 2h11.5a2 2 0 0 0 2-2v-5M17.5 3.5l3 3-8.5 8.5-3.8.8.8-3.8z"/>`)
export const faPencilPaintbrush = icon(`<path d="M20 4c-1-1-6.5 4-8.5 6.5l2 2C16 10.5 21 5 20 4zM11 12.5c-2.2-.3-4 1.3-4 3.4 0 1.3-.8 2.6-2.5 3.1 2.6 1.5 7.2 1 7.9-2.4.3-1.6-.2-3.2-1.4-4.1z"/>`)
export const faSmile = icon(`${CIRCLE}<path d="M8.5 14a4.5 4.5 0 0 0 7 0"/>${dots([[9, 10], [15, 10]], 1.1)}`)
export const faSmilePlus = icon(`<circle cx="10.5" cy="13.5" r="7"/><path d="M7.5 15.5a3.8 3.8 0 0 0 6 0M18.5 3v5M16 5.5h5"/>${dots([[8, 12], [13, 12]], 1)}`)
export const faClock = icon(`${CIRCLE}<path d="M12 7.5V12l3 2"/>`)
export const faAlarmClock = icon(`<circle cx="12" cy="13" r="7"/><path d="M12 9.5V13l2.5 1.5M4 6.5 6.5 4M20 6.5 17.5 4M7.2 19 5.8 20.5M16.8 19l1.4 1.5"/>`)
export const faHistory = icon(`<path d="M4 12a8 8 0 1 0 2.4-5.7L4 8.5M4 4.5v4h4M12 8v4.5l3 1.8"/>`)
export const faRedo = icon(`<path d="M20 12a8 8 0 1 1-2.4-5.7L20 8.5M20 4.5v4h-4"/>`)
export const faCalendarAlt = icon(`<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>${dots([[8, 14], [12, 14], [16, 14]], 0.9)}`)
export const faExclamationCircle = icon(`${CIRCLE}<path d="M12 7.5V13"/>${dots([[12, 16.3]], 1.1)}`)
export const faInfoCircle = icon(`${CIRCLE}<path d="M12 11v5.5"/>${dots([[12, 7.8]], 1.1)}`)
export const faCheckCircle = icon(`${CIRCLE}<path d="M8.3 12.3l2.5 2.5 5-5.2"/>`)
export const faLifeRing = icon(`${CIRCLE}<circle cx="12" cy="12" r="3.5"/><path d="M6 6l3.5 3.5M14.5 14.5 18 18M18 6l-3.5 3.5M9.5 14.5 6 18"/>`)
export const faCog = icon(`<path d="${GEAR}"/><circle cx="12" cy="12" r="2.8"/>`)
export const faDesktop = icon(`<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M9 20.5h6M12 16v4.5"/>`)
export const faKeyboard = icon(`<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M7 10h.01M10.3 10h.01M13.7 10h.01M17 10h.01" stroke-width="1.5"/><path d="M8 14h8"/>`)
export const faLanguage = icon(`<path d="M3.5 5.5h9M8 3.5v2M10.5 5.5c-.8 3.5-3.2 6.3-6.5 7.8M6 8.5c1 2 2.6 3.6 4.5 4.5M12.5 20.5l4-9.5 4 9.5M14 17h5"/>`)
export const faEnvelope = icon(`<path d="M3.5 6.5h17v11a1.5 1.5 0 0 1-1.5 1.5H5a1.5 1.5 0 0 1-1.5-1.5zM3.5 7l8.5 6.5L20.5 7"/>`)
export const faEnvelopeOpen = icon(`<path d="M3.5 10 12 4l8.5 6v9a1.5 1.5 0 0 1-1.5 1.5H5A1.5 1.5 0 0 1 3.5 19zM3.5 10l8.5 6 8.5-6"/>`)
export const faTasks = icon(`<path d="M3.8 6.5 5.3 8 8 5.3M3.8 12.5 5.3 14 8 11.3M11 7h9M11 13h9M11 19h9"/><rect x="4" y="17" width="3.5" height="3.5" rx=".8"/>`)
export const faList = icon(`<path d="M9 6h11M9 12h11M9 18h11"/><g fill="currentColor" stroke="none"><rect x="3.5" y="4.8" width="2.4" height="2.4" rx=".5"/><rect x="3.5" y="10.8" width="2.4" height="2.4" rx=".5"/><rect x="3.5" y="16.8" width="2.4" height="2.4" rx=".5"/></g>`)
export const faListUl = icon(`<path d="M9 6h11M9 12h11M9 18h11"/>${dots([[4.8, 6], [4.8, 12], [4.8, 18]], 1.3)}`)
export const faListOl = icon(`<path d="M10 6h10M10 12h10M10 18h10M4 4.5h1.2v3.5M3.8 8h2.6M3.8 11.3a1.3 1.3 0 0 1 2.5.5c0 .8-2.5 2.2-2.5 2.2h2.6M3.8 16.5h2.4l-1.3 1.3a1.3 1.3 0 1 1-1.1 2"/>`)
export const faBold = icon(`<path d="M7 4.5h6a3.5 3.5 0 0 1 0 7H7zM7 11.5h7a4 4 0 0 1 0 8H7z" stroke-width="1.75"/>`)
export const faItalic = icon(`<path d="M10 4.5h8M6 19.5h8M14.5 4.5l-5 15"/>`)
export const faStrikethrough = icon(`<path d="M17 7.5c-.6-2-2.6-3-5-3-3 0-5 1.5-5 3.7 0 1.2.7 2.3 2.2 3M4 12h16M16.6 15c.3.5.4 1 .4 1.5 0 2.3-2.2 3.5-5 3.5-2.6 0-4.5-1-5.2-3"/>`)
export const faQuoteRight = icon(`<path d="M5 18c2.5-1 4-3.2 4-6.5V7H4.5v5H9M14.5 18c2.5-1 4-3.2 4-6.5V7H14v5h4.5"/>`)
export const faCode = icon(`<path d="M8 7l-5 5 5 5M16 7l5 5-5 5M13.5 5l-3 14"/>`)
export const faBracketsCurly = icon(`<path d="M8.5 4H8a2 2 0 0 0-2 2v3.5A2.5 2.5 0 0 1 3.5 12 2.5 2.5 0 0 1 6 14.5V18a2 2 0 0 0 2 2h.5M15.5 4h.5a2 2 0 0 1 2 2v3.5a2.5 2.5 0 0 0 2.5 2.5 2.5 2.5 0 0 0-2.5 2.5V18a2 2 0 0 1-2 2h-.5"/>`)

export const faMicrophone = icon(MIC)
export const faWaveform = icon(`<path d="M3.5 10.5v3M7.75 7v10M12 4v16M16.25 7v10M20.5 10.5v3"/>`)
export const faMicrophoneSlash = icon(MIC + SLASH)
export const faMicrophoneLock = icon(`${cutOut(MIC_SMALL, `<rect x="12.25" y="9.75" width="11" height="12.5" rx="2.5"/>`)}<path d="${PADLOCK_SHACKLE}"/>${filled(PADLOCK_BODY)}`)
export const faVideo = icon(VIDEO)
export const faVideoSlash = icon(VIDEO + SLASH)
export const faPlay = icon(`<path d="M7.5 4.8v14.4a1 1 0 0 0 1.5.9l11.3-7.2a1 1 0 0 0 0-1.8L9 3.9a1 1 0 0 0-1.5.9z"/>`)
export const faPause = icon(`<rect x="6.5" y="4.5" width="3.5" height="15" rx="1" fill="currentColor"/><rect x="14" y="4.5" width="3.5" height="15" rx="1" fill="currentColor"/>`)
export const faPlaySolid = icon(filled("M7.5 4.8v14.4a1 1 0 0 0 1.5.9l11.3-7.2a1 1 0 0 0 0-1.8L9 3.9a1 1 0 0 0-1.5.9z"))
export const faVolume = icon(`<path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5z"/><path d="M15.5 9a4.2 4.2 0 0 1 0 6M18 6.5a7.8 7.8 0 0 1 0 11"/>`)
export const faVolumeMute = icon(`<path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5z"/><path d="M16 9.5l5 5M21 9.5l-5 5"/>`)
export const faPictureInPicture = icon(`<path d="M20.5 11V7a2 2 0 0 0-2-2h-13a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2H10"/><rect x="13" y="13.5" width="8" height="6" rx="1.2" fill="currentColor"/>`)
export const faDownload = icon(`<path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M4.5 19.5h15"/>`)
export const faCompressAlt = icon(`<path d="M4 20l6-6M10 18.5V14H5.5M20 4l-6 6M14 5.5V10h4.5"/>`)
export const faExpandAlt = icon(`<path d="M14 10l6-6M15 4h5v5M10 14l-6 6M4 15v5h5"/>`)
export const faThLarge = icon(`<rect x="4" y="4" width="6.5" height="6.5" rx="1.2"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.2"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.2"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.2"/>`)
export const faSignal = icon(`<path d="M5 19v-3M10 19v-6M15 19v-9M20 19V5"/>`)

export const faFile = icon(FILE)
export const faFileAlt = icon(`${FILE}<path d="M9 12.5h6M9 16h6M9 9h2.5"/>`)
export const faFileExcel = icon(`${FILE}<path d="M9.5 12.5l5 5M14.5 12.5l-5 5"/>`)
export const faFileWord = icon(`${FILE}<path d="M8.5 12.5l1.3 5 2.2-3.8 2.2 3.8 1.3-5"/>`)
export const faFilePdf = icon(`${FILE}<path d="M10 18v-6h2a2 2 0 0 1 0 4h-2"/>`)
export const faFileArchive = icon(`${FILE}<path d="M10 3.5v1.5M11.5 6.5H10M10 8h1.5M11.5 9.5H10"/><rect x="9.25" y="11.5" width="3" height="3.5" rx=".6"/>`)
export const faFileVideo = icon(`${FILE}<path d="M10.5 12v5l4-2.5z"/>`)
export const faFileSlides = icon(`${FILE}<rect x="8.5" y="11.5" width="7" height="5" rx=".8"/><path d="M12 16.5V18.5"/>`)
export const faFileImage = icon(`${FILE}<circle cx="10" cy="12.5" r="1"/><path d="M8.5 18l2.6-3 1.9 1.9 1.4-1.4 1.6 2.5"/>`)
export const faFileAudio = icon(`${FILE}<path d="M11 17.5v-5l4-1v5"/><circle cx="10" cy="17.5" r="1"/><circle cx="14" cy="16.5" r="1"/>`)

export const faHeadset = icon(`<path d="M4.5 14v-2a7.5 7.5 0 0 1 15 0v2"/><rect x="3.5" y="13" width="4" height="6" rx="1.5"/><rect x="16.5" y="13" width="4" height="6" rx="1.5"/><path d="M18.5 19c0 1.5-2 2.5-5 2.5"/>`)
export const faTruck = icon(`<path d="M2.5 6.5h11v9.5h-11zM13.5 10h4l3 3.2V16h-7"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>`)
export const faCalculator = icon(`<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8"/><path stroke-width="1.5" d="M8.5 11.5h.01M12 11.5h.01M15.5 11.5h.01M8.5 15h.01M12 15h.01M15.5 15h.01M8.5 18h.01M12 18h.01"/>`)
export const faCrown = icon(`<path d="M3.5 8l4 3.5L12 5l4.5 6.5 4-3.5-1.5 10h-14z"/><path d="M5.5 20.5h13"/>`)
export const faStar = icon(`<path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.8z"/>`)
export const faGlobe = icon(`<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.4 3.5 5.3 3.5 8.5s-1.1 6.1-3.5 8.5c-2.4-2.4-3.5-5.3-3.5-8.5S9.6 5.9 12 3.5"/>`)
export const faHeart = icon(`<path d="M12 20s-7.5-4.6-7.5-10A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.5 10c0 5.4-7.5 10-7.5 10z"/>`)
export const faBolt = icon(`<path d="M13.5 2.5 5 13.5h6l-1 8 8.5-11h-6z"/>`)
export const faFutbol = icon(`<circle cx="12" cy="12" r="8.5"/><path d="M12 8l3 2.2-1.1 3.6h-3.8L9 10.2zM12 3.5V8M15 10.2l4.8-1.6M13.9 13.8l2.9 4.1M10.1 13.8l-2.9 4.1M9 10.2 4.2 8.6"/>`)
export const faIndustry = icon(`<path d="M3 20.5V10l5 3V10l5 3V10l5 3V4.5h3v16z"/>`)
export const faStore = icon(`<path d="M4 9.5 5.5 4h13L20 9.5M4 9.5h16a2.7 2.7 0 0 1-5.3.6 2.7 2.7 0 0 1-5.4 0A2.7 2.7 0 0 1 4 9.5M5.5 12v8.5h13V12M10 20.5v-5h4v5"/>`)
