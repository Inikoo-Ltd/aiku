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

self.addEventListener('push', (event) => {
    const data = event.data ? event.data.json() : {}

    event.waitUntil(
        self.registration.showNotification(data.title || 'Aiku', {
            body: data.body || '',
            icon: data.icon || '/favicon-180.png',
            badge: '/favicon-32.png',
            tag: data.tag,
            renotify: Boolean(data.tag),
            requireInteraction: data.kind === 'call',
            vibrate: data.kind === 'call' ? [600, 300, 600, 300, 600] : [200],
            data: { url: data.url || '/' },
        })
    )
})

self.addEventListener('notificationclick', (event) => {
    event.notification.close()
    event.waitUntil(openNotificationUrl(event.notification.data?.url || '/'))
})
