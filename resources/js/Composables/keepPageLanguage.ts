/**
 * laravel-vue-i18n writes its own language onto <html> whenever it loads one. An embedded widget
 * passes the returned callback as onLoad, so the page it sits on keeps the language it declared.
 */
export const keepPageLanguage = (page: HTMLElement) => {
    const language = page.getAttribute("lang")

    return () => language === null ? page.removeAttribute("lang") : page.setAttribute("lang", language)
}
