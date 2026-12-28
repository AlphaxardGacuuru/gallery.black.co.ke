import { Bell, BellOff } from "lucide-react"
import { useEffect, useMemo, useState, type ReactNode } from "react"
import { useLocation } from "@tanstack/react-router"
import AppLogo from "@/components/app-logo"
import LegalLinks from "@/components/legal/legal-links"
import { Button } from "@/components/ui/button"
import { Spinner } from "@/components/ui/spinner"
import { useApp } from "@/contexts/AppContext"
import {
	pushIsSupported,
	pushTurnedOffHere,
	usePushNotifications,
} from "@/hooks/use-push-notifications"
import { isMobileDevice, isStandalone } from "@/lib/device"
import toast from "@/lib/toast"

// Sent once the gate turns notifications on, so every check re-reads them.
const GATE_REFRESH_EVENT = "notifications-gate:refresh"

// The legal pages the screen links to stay readable.
const ALWAYS_OPEN = [/^\/terms$/, /^\/privacy$/]

/**
 * Notifications are how you hear about challenges, likes and sales, so in the installed app on a phone or tablet this screen
 * stands in front of every page until they're on for this device. Browsers
 * without push are let through, since there's nothing to turn on.
 */
export function useIsNotificationsGated(): boolean {
	const { pathname } = useLocation()
	const { auth } = useApp()
	const [permission, setPermission] = useState(() =>
		pushIsSupported() ? Notification.permission : "granted"
	)
	const [turnedOff, setTurnedOff] = useState(pushTurnedOffHere)

	// Neither can change during a visit (installing opens a new window).
	const mustNotifyHere = useMemo(() => isMobileDevice() && isStandalone(), [])

	// Picks up allowing them in the browser's site settings, or from the
	// gate, without a reload.
	useEffect(() => {
		if (!pushIsSupported()) {
			return
		}

		const refresh = () => {
			setPermission(Notification.permission)
			setTurnedOff(pushTurnedOffHere())
		}
		let status: PermissionStatus | null = null

		navigator.permissions
			?.query({ name: "notifications" })
			.then((result) => {
				status = result
				status.addEventListener("change", refresh)
			})
			.catch(() => {
				// No Permissions API: the gate's own buttons refresh it.
			})
		window.addEventListener("focus", refresh)
		window.addEventListener(GATE_REFRESH_EVENT, refresh)

		return () => {
			status?.removeEventListener("change", refresh)
			window.removeEventListener("focus", refresh)
			window.removeEventListener(GATE_REFRESH_EVENT, refresh)
		}
	}, [])

	return (
		Boolean(auth) &&
		mustNotifyHere &&
		!ALWAYS_OPEN.some((path) => path.test(pathname)) &&
		(permission !== "granted" || turnedOff)
	)
}

export function NotificationsGate({ children }: { children: ReactNode }) {
	if (!useIsNotificationsGated()) {
		return children
	}

	return <NotificationsScreen />
}

function NotificationsScreen() {
	const { permission, subscribe } = usePushNotifications()
	const [processing, setProcessing] = useState(false)
	const isBlocked = permission === "denied"

	async function handleEnable() {
		setProcessing(true)

		try {
			const enabled = await subscribe()

			if (!enabled && Notification.permission !== "denied") {
				toast.error("Couldn't turn on notifications", {
					description: "Please try again.",
				})
			}
		} finally {
			setProcessing(false)
			window.dispatchEvent(new Event(GATE_REFRESH_EVENT))
		}
	}

	return (
		<div className="flex min-h-svh flex-col items-center justify-between gap-8 bg-background px-4 py-10 text-foreground">
			<AppLogo className="h-14 w-auto" />

			<div className="flex w-full max-w-sm flex-col items-center gap-6 text-center">
				<div className="flex size-16 items-center justify-center rounded-full bg-primary/10">
					{isBlocked ? (
						<BellOff className="size-8 text-primary" />
					) : (
						<Bell className="size-8 text-primary" />
					)}
				</div>

				<div className="space-y-2">
					<h1 className="text-2xl font-bold tracking-tight">
						{isBlocked
							? "Notifications are blocked"
							: "Turn on notifications to continue"}
					</h1>
					<p className="text-sm text-muted-foreground">
						{isBlocked
							? "Black Gallery needs notifications to tell you about challenges, likes and sales. Allow them for this app in your browser or phone settings, then come back here."
							: "Black Gallery tells you when a challenge starts or ends and when your photos are liked or sold, even when the app isn't open."}
					</p>
				</div>

				{isBlocked ? (
					<Button
						type="button"
						size="lg"
						className="w-full"
						onClick={() => window.location.reload()}>
						I&apos;ve allowed them
					</Button>
				) : (
					<Button
						type="button"
						size="lg"
						className="w-full"
						disabled={processing}
						onClick={() => void handleEnable()}>
						{processing && <Spinner className="size-4" />}
						Turn on notifications
					</Button>
				)}
			</div>

			<LegalLinks />
		</div>
	)
}
