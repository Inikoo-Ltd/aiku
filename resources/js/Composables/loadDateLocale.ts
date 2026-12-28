import { localesCode } from '@/Composables/useFormatTime'

// Kept out of useFormatTime: the widgets are built as one file and would carry every language listed here.
const lazyLocales: Record<string, () => Promise<unknown>> = {
    ar: () => import('date-fns/locale/ar').then((module) => module.ar),
    bn: () => import('date-fns/locale/bn').then((module) => module.bn),
    da: () => import('date-fns/locale/da').then((module) => module.da),
    el: () => import('date-fns/locale/el').then((module) => module.el),
    et: () => import('date-fns/locale/et').then((module) => module.et),
    fi: () => import('date-fns/locale/fi').then((module) => module.fi),
    he: () => import('date-fns/locale/he').then((module) => module.he),
    ko: () => import('date-fns/locale/ko').then((module) => module.ko),
    lt: () => import('date-fns/locale/lt').then((module) => module.lt),
    lv: () => import('date-fns/locale/lv').then((module) => module.lv),
    ms: () => import('date-fns/locale/ms').then((module) => module.ms),
    nb: () => import('date-fns/locale/nb').then((module) => module.nb),
    ru: () => import('date-fns/locale/ru').then((module) => module.ru),
    sl: () => import('date-fns/locale/sl').then((module) => module.sl),
    th: () => import('date-fns/locale/th').then((module) => module.th),
    vi: () => import('date-fns/locale/vi').then((module) => module.vi),
    'zh-Hant': () => import('date-fns/locale/zh-TW').then((module) => module.zhTW),
}
const loadingLocales: Record<string, Promise<void>> = {}

export const loadDateLocale = (locale: string): Promise<void> => {
    const code = locale.replace('_', '-')
    if (localesCode[code] || !lazyLocales[code]) {
        return Promise.resolve()
    }

    return loadingLocales[code] ??= lazyLocales[code]().then((locale) => { localesCode[code] = locale }).catch(() => { delete loadingLocales[code] })
}
