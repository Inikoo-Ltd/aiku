export const currentPageUrl = (): string => route(route().current() as string, { ...route().routeParams })
