/// <reference lib="webworker" />
import { cleanupOutdatedCaches, precacheAndRoute } from "workbox-precaching"
import { registerRoute } from "workbox-routing"
import {
	CacheFirst,
	NetworkFirst,
	NetworkOnly,
	StaleWhileRevalidate,
} from "workbox-strategies"
import { CacheableResponsePlugin } from "workbox-cacheable-response"
import { ExpirationPlugin } from "workbox-expiration"
import { BackgroundSyncPlugin } from "workbox-background-sync"

declare const self: ServiceWorkerGlobalScope

// ─── Precache Vite build assets ───────────────────────────────────────────────
// The build manifest is injected here by vite-plugin-pwa at build time.
precacheAndRoute(self.__WB_MANIFEST)
cleanupOutdatedCaches()

// Wait for the client's explicit "Refresh" click (app.tsx's
// wb.messageSkipWaiting()) instead of calling self.skipWaiting()
// unconditionally here — that would let every new version claim control of
// already-open tabs the instant it finishes installing, without ever
// populating registration.waiting, which is what the "new version
// available" toast in app.tsx depends on to fire at all.
self.addEventListener("message", (event) => {
	if (event.data?.type === "SKIP_WAITING") {
		self.skipWaiting()
	}
})
// Cached pages link the previous build's assets, which this version's
// precache no longer holds, so they're dropped on activation.
self.addEventListener("activate", (event) => {
	event.waitUntil(
		caches
			.delete("navigation")
			.then(() => self.clients.claim())
	)
})

// ─── Caching strategies ───────────────────────────────────────────────────────

// Static assets from the Vite build: cache-first, valid for 30 days.
registerRoute(
	({ url }) =>
		url.origin === self.location.origin && url.pathname.startsWith("/build/"),
	new CacheFirst({
		cacheName: "build-assets",
		plugins: [
			new ExpirationPlugin({
				maxEntries: 120,
				maxAgeSeconds: 30 * 24 * 60 * 60,
			}),
		],
	})
)

// Favicons and PWA icons: cache-first, valid for 30 days.
registerRoute(
	({ url }) =>
		url.origin === self.location.origin &&
		/\.(png|ico|svg)$/.test(url.pathname),
	new CacheFirst({
		cacheName: "static-icons",
		plugins: [
			new ExpirationPlugin({
				maxEntries: 20,
				maxAgeSeconds: 30 * 24 * 60 * 60,
			}),
		],
	})
)

// Web app manifest: network-first. A long-lived cache here would pin the
// app name/icons shown in the install prompt to whatever they were on the
// first visit, surviving rebrands for up to the cache's expiry.
registerRoute(
	({ url }) =>
		url.origin === self.location.origin &&
		url.pathname.endsWith(".webmanifest"),
	new NetworkFirst({
		cacheName: "webmanifest",
		plugins: [
			new ExpirationPlugin({
				maxEntries: 1,
				maxAgeSeconds: 24 * 60 * 60,
			}),
		],
	})
)

// The current-competition and discover feeds reflect the viewer's own
// just-submitted, just-liked, or just-deleted photos, so neither can
// tolerate the up-to-5-minute staleness stale-while-revalidate allows
// below — that strategy serves whatever's cached immediately, even a
// snapshot from moments before a mutation the viewer just made, undoing an
// optimistic UI update until the next revalidation happens to land.
// NetworkFirst here means a refetch (whether from invalidateQueries after a
// mutation or the query's own refetchInterval) actually gets live data,
// only falling back to the cache if the network request fails.
const NETWORK_FIRST_PHOTO_APIS = ["/api/photos/current", "/api/photos/discover"]

registerRoute(
	({ url }) =>
		url.origin === self.location.origin &&
		NETWORK_FIRST_PHOTO_APIS.some((path) => url.pathname === path),
	new NetworkFirst({ cacheName: "api-current-competition" })
)

// Notifications change the moment they're read or deleted, so a refetch
// must reach the network (falling back to the cache only when offline);
// stale-while-revalidate would hand back the list from before the change.
registerRoute(
	({ url }) =>
		url.origin === self.location.origin &&
		url.pathname.startsWith("/api/notifications"),
	new NetworkFirst({ cacheName: "api-notifications" })
)

// Read API routes: stale-while-revalidate so the last-fetched response
// renders immediately — offline or not — while a fresh copy is fetched in
// the background for next time. Auth-sensitive and current-competition/
// discover routes are intentionally excluded above/below.
const STALE_WHILE_REVALIDATE_APIS = ["/api/photos"]

registerRoute(
	({ url }) =>
		url.origin === self.location.origin &&
		STALE_WHILE_REVALIDATE_APIS.some((prefix) =>
			url.pathname.startsWith(prefix)
		),
	new StaleWhileRevalidate({
		cacheName: "api-stale",
		plugins: [
			new ExpirationPlugin({
				maxEntries: 60,
				maxAgeSeconds: 5 * 60, // 5 minutes max staleness
			}),
		],
	})
)

// Auth routes: always network-first, never serve stale data.
const NETWORK_ONLY_APIS = ["/api/auth", "/api/broadcasting"]

registerRoute(
	({ url }) =>
		url.origin === self.location.origin &&
		NETWORK_ONLY_APIS.some((prefix) => url.pathname.startsWith(prefix)),
	new NetworkFirst({ cacheName: "api-auth" })
)

// ─── Background sync for mutation requests ────────────────────────────────────
// Queues PUT/DELETE/POST requests that fail due to lost connectivity and
// replays them automatically once the connection is restored.
const bgSyncPlugin = new BackgroundSyncPlugin("mutation-queue", {
	maxRetentionTime: 24 * 60, // Retry for up to 24 hours
})

registerRoute(
	({ url, request }) =>
		url.origin === self.location.origin &&
		url.pathname.startsWith("/api/") &&
		["PUT", "DELETE", "POST", "PATCH"].includes(request.method),
	new NetworkOnly({ plugins: [bgSyncPlugin] }),
	"PUT"
)

registerRoute(
	({ url, request }) =>
		url.origin === self.location.origin &&
		url.pathname.startsWith("/api/") &&
		["PUT", "DELETE", "POST", "PATCH"].includes(request.method),
	new NetworkOnly({ plugins: [bgSyncPlugin] }),
	"DELETE"
)

registerRoute(
	({ url, request }) =>
		url.origin === self.location.origin &&
		url.pathname.startsWith("/api/") &&
		["PUT", "DELETE", "POST", "PATCH"].includes(request.method),
	new NetworkOnly({ plugins: [bgSyncPlugin] }),
	"POST"
)

registerRoute(
	({ url, request }) =>
		url.origin === self.location.origin &&
		url.pathname.startsWith("/api/") &&
		["PUT", "DELETE", "POST", "PATCH"].includes(request.method),
	new NetworkOnly({ plugins: [bgSyncPlugin] }),
	"PATCH"
)

// ─── Web push notifications ───────────────────────────────────────────────────

type PushAction = { action: string; title: string }

// What each button does, keyed by its action name (see
// App\Notifications\Messages\WebPushMessage): open a page, or post to a
// signed link in the background.
type PushActionLink = { url?: string; post?: string }

type PushNotificationData = {
	url?: string
	actions?: Record<string, PushActionLink>
}

type PushPayload = {
	title?: string
	body?: string
	icon?: string
	badge?: string
	tag?: string
	renotify?: boolean
	actions?: PushAction[]
	data?: PushNotificationData
}

// Every push must show a notification: Safari cancels the subscription of a
// site whose pushes show nothing, and Chrome shows its own "updated in the
// background" message instead. So a push with no data, or data that isn't
// JSON, still shows something.
function readPayload(data: PushMessageData | null): PushPayload {
	if (!data) {
		return {}
	}

	try {
		return data.json() as PushPayload
	} catch {
		return { body: data.text() }
	}
}

self.addEventListener("push", (event) => {
	const payload = readPayload(event.data)

	// `renotify` and `actions` are real, supported NotificationOptions
	// fields missing from TypeScript's bundled DOM lib — widen the type
	// locally instead of casting away the rest of the options' checking.
	const options: NotificationOptions & {
		renotify?: boolean
		actions?: PushAction[]
	} = {
		body: payload.body,
		icon: payload.icon ?? "/notification-badge-192x192.png",
		badge: payload.badge ?? "/notification-badge-192x192.png",
		tag: payload.tag,
		renotify: payload.renotify,
		actions: payload.actions,
		data: payload.data,
	}

	event.waitUntil(
		self.registration.showNotification(
			payload.title ?? "New notification",
			options
		)
	)
})

// Opens the notification's target URL (or focuses it if already open in
// some tab) — the fallback for a plain click.
function openTargetUrl(url: string) {
	return self.clients
		.matchAll({ type: "window", includeUncontrolled: true })
		.then((clients) => {
			const targetPath = new URL(url, self.location.origin).pathname
			const existing = clients.find(
				(client) => new URL(client.url).pathname === targetPath
			)

			if (existing) {
				return existing.focus()
			}

			return self.clients.openWindow(new URL(url, self.location.origin).href)
		})
}

// Posts a button's signed link. The signature stands in for the user's
// token, which the service worker can't read. If it fails (the link
// expired, the challenge ended, or the phone is offline) the notification's
// page opens instead, so the user can do it in the app.
function runSignedAction(post: string, fallbackUrl?: string) {
	return fetch(new URL(post, self.location.origin), {
		method: "POST",
		headers: { Accept: "application/json" },
	})
		.then((response) => {
			if (!response.ok) {
				throw new Error(`Push action failed with ${response.status}`)
			}
		})
		.catch(() => (fallbackUrl ? openTargetUrl(fallbackUrl) : undefined))
}

self.addEventListener("notificationclick", (event) => {
	event.notification.close()

	const data = event.notification.data as PushNotificationData | undefined
	// event.action is empty for a click on the notification itself.
	const link = event.action ? data?.actions?.[event.action] : undefined

	if (link?.post) {
		event.waitUntil(runSignedAction(link.post, data?.url))

		return
	}

	const url = link?.url ?? data?.url

	if (!url) {
		return
	}

	event.waitUntil(openTargetUrl(url))
})

// ─── Offline page ─────────────────────────────────────────────────────────────
// Shown instead of the browser's own error page when a page can't be loaded
// and has no cached copy (never visited, or expired). public/offline.html
// inlines its icon, so it needs no other request while offline.
const OFFLINE_URL = "/offline.html"

self.addEventListener("install", (event) => {
	event.waitUntil(
		caches
			.open("offline")
			.then((cache) => cache.add(new Request(OFFLINE_URL, { cache: "reload" })))
	)
})

// ─── SPA navigation fallback ──────────────────────────────────────────────────
// Every page is the app shell, routed on the client by TanStack Router, so any
// cached page can stand in for another. After the phone has been idle the first
// request often stalls instead of failing, so the cached shell is served straight
// away and refreshed in the background for the next visit. Only a first visit
// waits on the network. Kept for a month so the app still opens while offline.
const NAVIGATION_CACHE = "navigation"

registerRoute(
	({ request }) => request.mode === "navigate",
	new StaleWhileRevalidate({
		cacheName: NAVIGATION_CACHE,
		plugins: [
			new CacheableResponsePlugin({ statuses: [200] }),
			new ExpirationPlugin({ maxEntries: 10, maxAgeSeconds: 30 * 24 * 60 * 60 }),
			{
				// A page not visited before (e.g. opened from a notification) uses
				// the shell saved for any other page.
				cachedResponseWillBeUsed: async ({ cachedResponse }) => {
					if (cachedResponse) {
						return cachedResponse
					}

					const cache = await caches.open(NAVIGATION_CACHE)
					const [key] = await cache.keys()

					return (key && (await cache.match(key))) || null
				},
			},
			{ handlerDidError: () => caches.match(OFFLINE_URL) },
		],
	})
)
