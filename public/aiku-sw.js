const VERBA_PATH = '/vx'
const OPEN_TIMEOUT_MS = 700

const isVerbaUrl = (url) => {
    const { origin, pathname } = new URL(url, self.location.origin)

    return origin === self.location.origin && (pathname === VERBA_PATH || pathname.startsWith(VERBA_PATH + '/'))
}

const openInClient = (client, url) => new Promise((resolve) => {
    const channel = new MessageChannel()
    const timer = setTimeout(() => resolve(false), OPEN_TIMEOUT_MS)
    channel.port1.onmessage = () => {
        clearTimeout(timer)
        resolve(true)
    }
    client.postMessage({ type: 'aiku-open-notification', url }, [channel.port2])
})

const openNotificationUrl = async (url) => {
    const windowClients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
    const existing = windowClients.find((client) => client.url === url)
    if (existing) {
        return existing.focus()
    }

    const verbaWindow = isVerbaUrl(url) && windowClients.find((client) => client.frameType === 'top-level' && isVerbaUrl(client.url))
    if (verbaWindow) {
        const focused = await verbaWindow.focus().catch(() => null)
        if (focused && await openInClient(focused, url)) {
            return focused
        }
    }

    return self.clients.openWindow(url)
}

const isWebKit = /iPad|iPhone|iPod/.test(self.navigator.userAgent)
    || (/Safari\//.test(self.navigator.userAgent) && !/Chrome\/|Chromium\/|Edg\//.test(self.navigator.userAgent))

const isAikuInFront = async () => {
    const windowClients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })

    return windowClients.some((client) => client.focused)
}

const showUnreadOnIcon = (count) => {
    const change = count > 0 ? self.navigator.setAppBadge?.(count) : self.navigator.clearAppBadge?.()

    return Promise.resolve(change).catch(() => null)
}

const CALL_OVER_SHOWN_MS = 1500

const closeCallOver = async (tag) => {
    await new Promise((resolve) => setTimeout(resolve, CALL_OVER_SHOWN_MS))
    const shown = await self.registration.getNotifications({ tag })
    shown.filter((notification) => notification.data?.kind === 'call_over').forEach((notification) => notification.close())
}

const showPush = async (data) => {
    const isOver = data.kind === 'call_over'

    if (Number.isInteger(data.unread)) {
        await showUnreadOnIcon(data.unread)
    }
    if (data.skip_in_front && !isWebKit && await isAikuInFront()) {
        return
    }

    await self.registration.showNotification(data.title || 'Aiku', {
        body: data.body || '',
        icon: '/favicon-180.png',
        badge: '/favicon-32.png',
        tag: data.tag,
        renotify: Boolean(data.tag) && !isOver,
        requireInteraction: data.kind === 'call',
        ...(isOver ? { silent: true } : { vibrate: data.kind === 'call' ? [600, 300, 600, 300, 600] : [200] }),
        data: { url: data.url || '/', kind: data.kind },
    })
    if (isOver) {
        await closeCallOver(data.tag)
    }
}

self.addEventListener('install', () => self.skipWaiting())

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()))

self.addEventListener('push', (event) => {
    event.waitUntil(showPush(event.data ? event.data.json() : {}))
})

self.addEventListener('notificationclick', (event) => {
    event.notification.close()
    event.waitUntil(openNotificationUrl(event.notification.data?.url || '/'))
})
