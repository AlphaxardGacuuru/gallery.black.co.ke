import { useCallback, useEffect, useState } from "react"
import PushSubscriptionController from "@/actions/App/Http/Controllers/PushSubscriptionController"
import Axios from "@/lib/axios"

// Set when the user turns notifications off on this device, so the sync
// below doesn't quietly subscribe them again on their next visit.
const DISABLED_KEY = "push-notifications-disabled"

function urlBase64ToUint8Array(base64String: string): Uint8Array<ArrayBuffer> {
	const padding = "=".repeat((4 - (base64String.length % 4)) % 4)
	const base64 = (base64String + padding).replace(/-/g, "+").replace(/_/g, "/")

	const rawData = window.atob(base64)
	const outputArray = new Uint8Array(new ArrayBuffer(rawData.length))

	for (let i = 0; i < rawData.length; ++i) {
		outputArray[i] = rawData.charCodeAt(i)
	}

	return outputArray
}

/** Whether the user turned notifications off on this device. */
export function pushTurnedOffHere(): boolean {
	try {
		return localStorage.getItem(DISABLED_KEY) === "1"
	} catch {
		return false
	}
}

export function pushIsSupported(): boolean {
	return (
		"serviceWorker" in navigator &&
		"PushManager" in window &&
		"Notification" in window
	)
}

/**
 * This device's push subscription, created if the browser has none (it
 * drops a subscription its push service has expired), and saved to the
 * signed-in user's account on the server.
 */
async function saveSubscription(): Promise<boolean> {
	const vapidPublicKey = import.meta.env.VITE_VAPID_PUBLIC_KEY

	if (!vapidPublicKey) {
		return false
	}

	const registration = await navigator.serviceWorker.ready
	const subscription =
		(await registration.pushManager.getSubscription()) ??
		(await registration.pushManager.subscribe({
			userVisibleOnly: true,
			applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
		}))

	const json = subscription.toJSON()

	await Axios.post(PushSubscriptionController.store.url(), {
		endpoint: json.endpoint,
		keys: json.keys,
	})

	return true
}

// The user whose subscription was last saved on this page, so the sync
// runs once per sign-in rather than on every render.
let syncedUserId: string | null = null

/**
 * Saves this device's subscription to the signed-in user's account on every
 * page load, as long as notifications are allowed and the user hasn't turned
 * them off here. The server's copy goes missing when the push service
 * expires it, when the browser replaces it, when the first save failed, or
 * when someone else signed in on this device, and the browser never says
 * so: this puts it back.
 */
export function useSyncPushSubscription(
	userId: string | number | null | undefined
) {
	useEffect(() => {
		if (
			userId === null ||
			userId === undefined ||
			syncedUserId === String(userId) ||
			!pushIsSupported() ||
			Notification.permission !== "granted" ||
			localStorage.getItem(DISABLED_KEY) === "1"
		) {
			return
		}

		syncedUserId = String(userId)

		saveSubscription().catch(() => {
			// Try again on the next page load.
			syncedUserId = null
		})
	}, [userId])
}

/**
 * Removes this device from the signed-in user's account before they log
 * out, so their notifications stop arriving here. The browser keeps its
 * subscription, and whoever signs in next takes it over through the sync.
 */
export async function forgetPushSubscription(): Promise<void> {
	syncedUserId = null

	if (!pushIsSupported()) {
		return
	}

	const registration = await navigator.serviceWorker.getRegistration()
	const subscription = await registration?.pushManager.getSubscription()

	if (!subscription) {
		return
	}

	await Axios.delete(PushSubscriptionController.destroy.url(), {
		data: { endpoint: subscription.endpoint },
	})
}

export function usePushNotifications() {
	const isSupported = pushIsSupported()

	const [permission, setPermission] = useState<NotificationPermission>(
		isSupported ? Notification.permission : "denied"
	)
	const [isSubscribed, setIsSubscribed] = useState(false)

	useEffect(() => {
		if (!isSupported) {
			return
		}

		navigator.serviceWorker.ready
			.then((registration) => registration.pushManager.getSubscription())
			.then((subscription) => setIsSubscribed(subscription !== null))
			.catch(() => {
				// Ignore, treated as not subscribed.
			})
	}, [isSupported])

	const subscribe = useCallback(async (): Promise<boolean> => {
		if (!isSupported) {
			return false
		}

		const result = await Notification.requestPermission()
		setPermission(result)

		if (result !== "granted") {
			return false
		}

		try {
			if (!(await saveSubscription())) {
				return false
			}

			localStorage.removeItem(DISABLED_KEY)
			setIsSubscribed(true)

			return true
		} catch {
			return false
		}
	}, [isSupported])

	const unsubscribe = useCallback(async (): Promise<void> => {
		if (!isSupported) {
			return
		}

		localStorage.setItem(DISABLED_KEY, "1")

		const registration = await navigator.serviceWorker.ready
		const subscription = await registration.pushManager.getSubscription()

		if (!subscription) {
			setIsSubscribed(false)
			return
		}

		const endpoint = subscription.endpoint
		await subscription.unsubscribe()

		await Axios.delete(PushSubscriptionController.destroy.url(), {
			data: { endpoint },
		})

		setIsSubscribed(false)
	}, [isSupported])

	return { isSupported, permission, isSubscribed, subscribe, unsubscribe }
}
