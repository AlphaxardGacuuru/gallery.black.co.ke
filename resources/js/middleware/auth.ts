import { redirect } from "@tanstack/react-router"
import { queryOptions } from "@tanstack/react-query"
import { isAxiosError } from "axios"
import { queryClient } from "@/lib/query-client"
import Axios from "@/lib/axios"
import type { User } from "@/types"

// After the phone has sat idle its first request often stalls instead of
// failing. The route guards wait on this request before any page renders, so
// without a limit the screen stays blank until it gives up.
const AUTH_TIMEOUT_MS = 8000

export const AUTH_QUERY = queryOptions({
	queryKey: ["auth"] as const,
	queryFn: (): Promise<User> =>
		Axios.get("api/auth", { timeout: AUTH_TIMEOUT_MS })
			.then((res) => res.data.data),
	// A 401 means the session is gone, and a timeout already waited
	// AUTH_TIMEOUT_MS: retrying either only holds the page up longer.
	retry: (failureCount, error) =>
		!isUnauthenticated(error) && !isTimeout(error) && failureCount < 3,
})

export function isUnauthenticated(error: unknown): boolean {
	return isAxiosError(error) && error.response?.status === 401
}

function isTimeout(error: unknown): boolean {
	return (
		isAxiosError(error) &&
		(error.code === "ECONNABORTED" || error.code === "ETIMEDOUT")
	)
}

/** The user AppContext saved on the last visit, if this browser still holds a token. */
function storedAuth(): User | null {
	try {
		const raw = localStorage.getItem("auth")

		return raw && localStorage.getItem("sanctumToken")
			? (JSON.parse(raw) as User)
			: null
	} catch {
		return null
	}
}

export async function getAuth(): Promise<User | null> {
	if (!localStorage.getItem("sanctumToken")) {
		return null
	}

	const cached = queryClient.getQueryData<User>(AUTH_QUERY.queryKey)

	if (cached !== undefined) {
		return cached
	}

	// Render straight away as the user saved on the last visit instead of
	// waiting on the network. It's marked stale, so AppContext's auth query
	// refreshes it in the background (and signs out on a 401).
	const stored = storedAuth()

	if (stored) {
		queryClient.setQueryData(AUTH_QUERY.queryKey, stored, { updatedAt: 0 })

		return stored
	}

	// The check already failed this visit without the server answering (it
	// timed out, or the phone is offline). Don't hold the next page up waiting
	// on it again; AppContext's auth query keeps retrying in the background.
	const state = queryClient.getQueryState(AUTH_QUERY.queryKey)

	if (state?.status === "error" && !isUnauthenticated(state.error)) {
		return null
	}

	try {
		return await queryClient.fetchQuery(AUTH_QUERY)
	} catch {
		return null
	}
}

/** Redirect unauthenticated users to /login. Use on protected routes. */
export async function requireAuth() {
	const auth = await getAuth()
	if (!auth) {
		throw redirect({ to: "/login" })
	}
}

/** Redirect authenticated users away from guest-only routes (e.g. login, register). */
export async function requireGuest() {
	const auth = await getAuth()
	if (auth) {
		throw redirect({ to: "/compete" })
	}
}

type SuperAdminRoleEntry = {
	name?: unknown
	roleNames?: unknown
}

type SuperAdminAuthShape = {
	name?: unknown
	roleNames?: unknown
}

type RouteLocation = {
	pathname: string
}

function isSuperAdmin(auth: SuperAdminAuthShape): boolean {
	if (!Array.isArray(auth.roleNames)) {
		return false
	}

	return auth.roleNames.some((role) => {
		if (typeof role === "string") {
			return role === "Super Admin"
		}

		if (role && typeof role === "object") {
			const typedRole = role as SuperAdminRoleEntry

			if (typedRole.name === "Super Admin") {
				return true
			}

			if (Array.isArray(typedRole.roleNames)) {
				return typedRole.roleNames.includes("Super Admin")
			}
		}

		return false
	})
}

/** Restrict /super/ routes to super admins. */
export async function requireSuperAdmin({
	location,
}: {
	location: RouteLocation
}) {
	if (!location.pathname.includes("/super/")) {
		return
	}

	const auth = (await getAuth()) as (User & SuperAdminAuthShape) | null

	if (!auth || !isSuperAdmin(auth)) {
		throw redirect({ to: "/compete" })
	}
}

/** Restrict /admin/ routes to the admin accounts. Server-side enforcement lives in the `admin` middleware. */
export async function requireAdmin({ location }: { location: RouteLocation }) {
	if (!location.pathname.includes("/admin/")) {
		return
	}

	const auth = await getAuth()

	if (!auth?.isAdmin) {
		throw redirect({ to: "/compete" })
	}
}

/** Clear the auth cache — call this after logout. */
export function clearAuth() {
	localStorage.removeItem("sanctumToken")
	localStorage.removeItem("auth")
	queryClient.cancelQueries({ queryKey: AUTH_QUERY.queryKey })
	queryClient.setQueryData(AUTH_QUERY.queryKey, undefined)
}

/** Bust the auth cache — call this after storing a new token so the next render fetches fresh user data. */
export function invalidateAuth() {
	// The new token may be another account's: don't start it as the saved user.
	localStorage.removeItem("auth")
	queryClient.setQueryData(AUTH_QUERY.queryKey, undefined)
	queryClient.invalidateQueries({ queryKey: AUTH_QUERY.queryKey })
}
