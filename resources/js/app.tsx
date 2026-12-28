import { configureEcho } from "@laravel/echo-react"
import { Workbox } from "workbox-window"
import Axios from "@/lib/axios"
import toast from "@/lib/toast"
import { StrictMode, createElement, useMemo } from "react"
import type { ComponentType, ReactNode } from "react"
import { createRoot } from "react-dom/client"
import {
	Outlet,
	RouterProvider,
	createRootRoute,
	createRoute,
	createRouter,
} from "@tanstack/react-router"
import { QueryClientProvider } from "@tanstack/react-query"
import { queryClient } from "@/lib/query-client"
import {
	getAuth,
	requireAdmin,
	requireAuth,
	requireGuest,
	requireSuperAdmin,
} from "@/middleware/auth"
import { AppPageProvider, useLayoutProps, usePage } from "@/lib/spa"
import { Toaster, FlashToastHandler } from "@/components/ui/sonner"
import { TooltipProvider } from "@/components/ui/tooltip"
import { initializeTheme } from "@/hooks/use-appearance"
import AppLayout from "@/layouts/app-layout"
import AuthLayout from "@/layouts/auth-layout"
import SettingsLayout from "@/layouts/settings/layout"
import AdminLayout from "@/layouts/admin/layout"
import { AppProvider } from "@/contexts/AppContext"
import { discoverPageRoutes } from "@/router/page-routes"
import { track } from "@/lib/analytics"
import NotFound from "@/components/not-found"
import { MobileInstallGate } from "@/components/mobile-install-gate"
import { NotificationsGate } from "@/components/notifications-gate"

// ─── Types ───────────────────────────────────────────────────────────────────

type RegisteredPageRoute = {
	componentName: string
	path: string
}

type SpaPage = {
	component: string
	props: Record<string, unknown>
	url: string
}

// ─── Router ──────────────────────────────────────────────────────────────────

const GUEST_ONLY = new Set([
	"auth/login",
	"auth/forgot-password",
	"auth/reset-password",
	"auth/two-factor-challenge",
	"auth/admin-login",
])

// Guests can open these too. The challenge pages show guests the photos
// but hide whatever needs an account (see useApp().auth checks).
const PUBLIC = new Set([
	"welcome",
	"auth/socialite-callback",
	// The verification email's link ends here, often in a browser that
	// isn't signed in.
	"auth/verify-email",
	"compete",
	"discover",
	"terms",
	"privacy",
])

const pages = import.meta.glob<{
	default: ComponentType<Record<string, unknown>>
}>("./pages/**/*.tsx", { eager: true })

const discoveredRoutes: RegisteredPageRoute[] = discoverPageRoutes(
	Object.keys(pages),
	"./pages/"
)

// Mounts once for the entire app lifetime — survives navigation
function RootLayout() {
	return (
		<QueryClientProvider client={queryClient}>
			<AppProvider>
				<TooltipProvider delayDuration={0}>
					<MobileInstallGate>
						<NotificationsGate>
							<Outlet />
						</NotificationsGate>
					</MobileInstallGate>
				</TooltipProvider>
				<Toaster />
			</AppProvider>
		</QueryClientProvider>
	)
}

const rootRoute = createRootRoute({
	component: RootLayout,
	notFoundComponent: NotFound,
})

const tanstackRoutes = discoveredRoutes.map((discoveredRoute) => {
	let route: any = null

	const component = () => {
		if (!route) {
			throw new Error("Route instance was not initialized.")
		}

		const params = route.useParams() as Record<string, string>
		const email = new URLSearchParams(window.location.search).get("email")

		const sharedProps: Record<string, unknown> = {
			auth: { user: null },
			sidebarOpen: true,
			name: "Property Black",
		}

		const pageSpecificProps: Record<string, unknown> = {
			...params,
			...(discoveredRoute.componentName === "auth/reset-password"
				? { email: email ?? "" }
				: {}),
		}

		const page: SpaPage = {
			component: discoveredRoute.componentName,
			props: { ...sharedProps, ...pageSpecificProps },
			url: `${window.location.pathname}${window.location.search}`,
		}

		return (
			<AppPageProvider page={page}>
				<PageRenderer />
				<FlashToastHandler />
			</AppPageProvider>
		)
	}

	const routePath =
		discoveredRoute.componentName === "welcome"
			? "/"
			: discoveredRoute.path.replace(/^\//, "")

	route = createRoute({
		getParentRoute: () => rootRoute,
		path: routePath,
		component,
		beforeLoad: GUEST_ONLY.has(discoveredRoute.componentName)
			? requireGuest
			: PUBLIC.has(discoveredRoute.componentName)
				? // Loads a signed-in viewer before the first render, so the page
					// doesn't flash its guest version at them.
					async () => {
						await getAuth()
					}
				: async (ctx) => {
						await requireAuth()
						await requireSuperAdmin(ctx)
						await requireAdmin(ctx)
					},
	})

	return route
})

const routeTree = rootRoute.addChildren(tanstackRoutes)

const router = createRouter({ routeTree, defaultNotFoundComponent: NotFound })

// A page view for every page opened, including the first. The route is the
// page's pattern (e.g. /users/$id), so views group by page, not by URL.
router.subscribe("onResolved", ({ pathChanged }) => {
	if (!pathChanged) {
		return
	}

	track("page.viewed", {
		properties: { route: router.state.matches.at(-1)?.routeId ?? null },
	})
})

declare module "@tanstack/react-router" {
	interface Register {
		router: typeof router
	}
}

// ─── Components ──────────────────────────────────────────────────────────────

function resolvePage(componentName: string) {
	const modulePath = `./pages/${componentName}.tsx`
	const resolved = pages[modulePath]

	if (!resolved) {
		throw new Error(`Unable to resolve page component: ${componentName}`)
	}

	return resolved.default
}

function applyLayout(
	componentName: string,
	element: ReactNode,
	layoutProps: Record<string, unknown>
) {
	switch (true) {
		case componentName === "welcome":
			return element
		case componentName.startsWith("auth/"):
			return <AuthLayout {...layoutProps}>{element}</AuthLayout>
		case componentName.startsWith("settings/"):
			return (
				<AppLayout {...layoutProps}>
					<SettingsLayout>{element}</SettingsLayout>
				</AppLayout>
			)
		case componentName.startsWith("admin/"):
			return (
				<AppLayout {...layoutProps}>
					<AdminLayout>{element}</AdminLayout>
				</AppLayout>
			)
		default:
			return <AppLayout {...layoutProps}>{element}</AppLayout>
	}
}

function PageRenderer() {
	const page = usePage<Record<string, unknown>>()
	const dynamicLayoutProps = useLayoutProps()

	const PageComponent = useMemo(
		() => resolvePage(page.component),
		[page.component]
	)

	const staticLayoutProps =
		typeof (PageComponent as { layout?: unknown }).layout === "object" &&
		(PageComponent as { layout?: unknown }).layout !== null
			? ((PageComponent as { layout?: Record<string, unknown> }).layout ?? {})
			: {}

	const mergedLayoutProps = { ...staticLayoutProps, ...dynamicLayoutProps }

	return applyLayout(
		page.component,
		createElement(PageComponent, page.props),
		mergedLayoutProps
	)
}

// ─── Mount ───────────────────────────────────────────────────────────────────

// A shared link (e.g. "?ref=<userId>") can land on any page — the welcome
// page, straight on /login, anywhere — and the visitor might browse a
// bit before signing up, so the code is captured here on every load and
// held in localStorage until login.tsx (or the Google OAuth redirect)
// consumes it.
const referralCode = new URLSearchParams(window.location.search).get("ref")

if (referralCode) {
	window.localStorage.setItem("referralCode", referralCode)
}

const container = document.getElementById("app")

if (!container) {
	throw new Error("Unable to mount application: #app not found.")
}

type RootedContainer = HTMLElement & {
	_reactRoot?: ReturnType<typeof createRoot>
}

const rootedContainer = container as RootedContainer

if (!rootedContainer._reactRoot) {
	rootedContainer._reactRoot = createRoot(container)
}

rootedContainer._reactRoot.render(
	<StrictMode>
		<RouterProvider
			router={router}
			defaultPendingMs={0}
		/>
	</StrictMode>
)

if ("serviceWorker" in navigator) {
	const wb = new Workbox("/sw.js")

	// A new service worker is installed and waiting — don't force a reload
	// mid-session (that can drop an in-progress draft or scroll position).
	// Let the user pick the moment via the toast instead.
	wb.addEventListener("waiting", () => {
		toast("A new version is available", {
			duration: Infinity,
			action: {
				label: "Refresh",
				onClick: () => {
					wb.addEventListener("controlling", () => {
						window.location.reload()
					})
					wb.messageSkipWaiting()
				},
			},
		})
	})

	wb.register().catch(() => {
		// Ignore registration failures and keep the web app functional.
	})
}

initializeTheme()

configureEcho({
	broadcaster: "reverb",
	key: import.meta.env.VITE_REVERB_APP_KEY,
	wsHost: import.meta.env.VITE_REVERB_HOST,
	wsPort: import.meta.env.VITE_REVERB_PORT,
	wssPort: import.meta.env.VITE_REVERB_PORT,
	forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? "https") === "https",
	enabledTransports: ["ws", "wss"],
	authorizer: (channel) => {
		return {
			authorize: (socketId, callback) => {
				Axios.post("/api/broadcasting/auth", {
					socket_id: socketId,
					channel_name: channel.name,
				})
					.then((response) => callback(null, response.data))
					.catch((error: unknown) => {
						const callbackError =
							error instanceof Error
								? error
								: new Error("Broadcast auth failed")

						callback(callbackError, null)
					})
			},
		}
	},
})
