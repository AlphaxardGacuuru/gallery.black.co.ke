import {
	type InfiniteData,
	keepPreviousData,
	useInfiniteQuery,
	useMutation,
	useQuery,
	useQueryClient,
} from "@tanstack/react-query"
import Axios from "@/lib/axios"
import { index as aiUsageIndex } from "@/routes/admin/ai-usage"
import { index as communicationsIndex } from "@/routes/admin/communications"
import { index as userLoginsIndex } from "@/routes/admin/user-logins"
import type { SupportTicket, SupportTicketStatus } from "@/queries/support"
import type { UserSettings } from "@/types/auth"

export type AdminDashboardData = {
	totals: {
		totalUsers: number
		totalCompetitions: number
		totalPhotos: number
		totalLikes: number
	}
	dailyVolume: { date: string; submitted: number }[]
	finance: {
		revenue: number
		payouts: number
		net: number
		revenueBreakdown: {
			extraEntries: number
			extraPhotos: number
			photoSales: number
		}
		payoutsBreakdown: {
			prizes: number
			referralRewards: number
			photographerPayouts: number
			otherTransfers: number
		}
	}
	referrals: {
		totalReferrals: number
		totalReferrers: number
		totalPaidOut: number
		totalPendingPayout: number
	}
	activeUsers: ActiveUserCounts
}

/** Real users who used the app in the last day, week and month. */
export type ActiveUserCounts = {
	day: number
	week: number
	month: number
}

export function useAdminDashboard() {
	return useQuery({
		queryKey: ["admin", "dashboard"],
		queryFn: () =>
			Axios.get<{ data: AdminDashboardData }>("api/admin/dashboard").then(
				(res) => res.data.data
			),
	})
}

export type AdminUser = {
	id: string
	name: string
	email: string
	phone: string | null
	gender: "male" | "female" | "other" | null
	avatar: string | null
	verified: boolean
	/** Why the user got the verified badge, when they have it. */
	verificationReason?: string | null
	flaggedAt: string | null
	/** Admin-only note on why the user was flagged. */
	flagReason?: string | null
	/** When the flagged user disputed it by updating their phone number. */
	flagRefutedAt: string | null
	/** Flagged by sign-up screening until they add a phone number, which lifts it. */
	flaggedUntilPhone: boolean
	/** How many times the user was asked to add a phone number. */
	phoneRequestsCount: number
	phoneRequestedAt: string | null
	settings: UserSettings | null
	pushSubscriptionsCount: number
	/** Who this user is credited to as a referral, if anyone. */
	referredBy: { id: string; name: string } | null
	createdAt: string
}

type AdminUsersResponse = {
	data: AdminUser[]
	meta: { current_page: number; last_page: number; total: number }
}

/** Each yes/no filter is left out of the request when undefined ("any"). */
export type AdminUserFilters = {
	/** Name only. */
	name?: string
	/** Name, email or phone. */
	search?: string
	verified?: boolean
	hasPhone?: boolean
	seed?: boolean
	installed?: boolean
	referred?: boolean
	flagged?: boolean
}

export function useAdminUsers(
	filters: AdminUserFilters,
	page = 1,
	perPage = 20,
	enabled = true
) {
	return useQuery({
		enabled,
		queryKey: ["admin", "users", filters, page, perPage],
		queryFn: () =>
			Axios.get<AdminUsersResponse>("api/admin/users", {
				params: {
					...Object.fromEntries(
						Object.entries(filters)
							.filter(([, value]) => value !== undefined && value !== "")
							.map(([key, value]) => [
								key,
								typeof value === "boolean" ? Number(value) : value,
							])
					),
					page,
					per_page: perPage,
				},
			}).then((res) => res.data),
		placeholderData: keepPreviousData,
	})
}

export function useToggleUserVerified() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: ({
			userId,
			verified,
			reason,
		}: {
			userId: string
			verified: boolean
			/** Required when verifying, one of the settings' verificationReasons. */
			reason?: string
		}) => Axios.patch(`api/admin/users/${userId}/verify`, { verified, reason }),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "users"] })
		},
	})
}

/**
 * Credit a user to a referrer by hand, for someone who signed up without a
 * referral link. Refreshes both the users table (its "Referred by" column)
 * and the referrals page's totals/leaderboard.
 */
export function useAttachReferrer() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: ({
			userId,
			referrerId,
		}: {
			userId: string
			referrerId: string
		}) => Axios.post(`api/admin/users/${userId}/referrer`, { referrerId }),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "users"] })
			queryClient.invalidateQueries({ queryKey: ["admin", "referrals"] })
		},
	})
}

/**
 * Flag a user for suspected abuse (their likes stop counting and they're
 * notified on every channel) or lift the flag. Likes change too, so the
 * photo lists refresh along with the users table.
 */
export function useFlagUser() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: ({
			userId,
			flagged,
			reason,
		}: {
			userId: string
			flagged: boolean
			reason?: string
		}) => Axios.put(`api/admin/users/${userId}/flag`, { flagged, reason }),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "users"] })
			queryClient.invalidateQueries({ queryKey: ["photos"] })
		},
	})
}

/**
 * Permanently delete a user with everything they posted. The server refuses
 * admins and anyone with payment records.
 */
export function useDeleteUser() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (userId: string) => Axios.delete(`api/admin/users/${userId}`),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin"] })
			queryClient.invalidateQueries({ queryKey: ["photos"] })
		},
	})
}

/**
 * Email a user without a phone number asking them to add the M-Pesa number
 * that prizes and payouts are sent to.
 */
export type AdminUserSettings = {
	/** Whether an AI agent screens new sign-ups for fake or duplicate accounts. */
	screenNewSignups: boolean
	/** KES a user pays from a new phone number to confirm it (0 = free). */
	phoneVerificationFee: number
	/** Why an admin can verify someone, picked when switching the badge on. */
	verificationReasons: { value: string; label: string }[]
}

export function useAdminUserSettings() {
	return useQuery({
		queryKey: ["admin", "users", "settings"],
		queryFn: () =>
			Axios.get<{ data: AdminUserSettings }>("api/admin/users/settings").then(
				(res) => res.data.data
			),
	})
}

/** Switch AI screening of new sign-ups on or off. */
export function useUpdateScreenNewSignups() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (screenNewSignups: boolean) =>
			Axios.put("api/admin/users/settings", { screenNewSignups }),
		onSuccess: () =>
			queryClient.invalidateQueries({
				queryKey: ["admin", "users", "settings"],
			}),
	})
}

/** Set what users pay from a new phone number to confirm it. */
export function useUpdatePhoneVerificationFee() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (phoneVerificationFee: number) =>
			Axios.put("api/admin/users/settings", { phoneVerificationFee }),
		onSuccess: () =>
			queryClient.invalidateQueries({
				queryKey: ["admin", "users", "settings"],
			}),
	})
}

export function useRequestUserPhone() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (userId: string) =>
			Axios.post(`api/admin/users/${userId}/request-phone`),
		onSuccess: () =>
			queryClient.invalidateQueries({ queryKey: ["admin", "users"] }),
	})
}

/**
 * Set or change a user's M-Pesa phone number, including one that's locked
 * on their own profile page. The server only accepts Safaricom numbers.
 */
export function useUpdateUserPhone() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: ({ userId, phone }: { userId: string; phone: string }) =>
			Axios.patch(`api/admin/users/${userId}/verify`, { phone }),
		onSuccess: () =>
			queryClient.invalidateQueries({ queryKey: ["admin", "users"] }),
	})
}

export type PhotoCompetitionSchedule = {
	startDay: number
	startTime: string
	endDay: number
	endTime: string
}

export type AdminPhotoCompetitionWinner = {
	id: string
	position: number
	userName: string | null
	userPhone: string | null
	isSeed: boolean
	prizeAmount: number
	prizePaidAt: string | null
	kopokopoReference: string | null
}

export type AdminPhotoCompetitionSummary = {
	id: string
	startsAt: string
	endsAt: string
	status: string
	photosCount: number
	winners: AdminPhotoCompetitionWinner[]
	/** What the Kopokopo wallet needs for the prizes still to be paid. */
	payoutTotals: {
		payouts: number
		prizes: number
		/** Kopokopo's per-transfer fee, times payouts. */
		fees: number
		total: number
	}
}

export type AdminExtraSlotSettings = {
	enabled: boolean
	price: number
}

export type AdminExtraPhotoSettings = {
	enabled: boolean
	price: number
}

export type AdminPhotoSaleSettings = {
	enabled: boolean
	price: number
	/** Percentage of each sale paid on to the photographer. */
	photographerShare: number
}

export type AdminPhotoCompetitionsData = {
	current: {
		id: string
		endsAt: string
		photosCount: number
	} | null
	totals: {
		totalCompetitions: number
		totalPhotos: number
		totalLikes: number
		totalSlotPurchases: number
	}
	prizeTiers: number[]
	schedule: PhotoCompetitionSchedule
	extraSlot: AdminExtraSlotSettings
	extraPhoto: AdminExtraPhotoSettings
	photoSale: AdminPhotoSaleSettings
	/** How many seed users post photos each competition. */
	seedPosters: number
	/** How many photos each of them posts, one a day. */
	seedPhotosPerPoster: number
	/** Seed likes each real and seed photo gets over a competition. */
	seedLikes: AdminSeedLikeSettings
}

export type AdminSeedLikeSettings = {
	realPhoto: number
	seedPhoto: number
}

export function useAdminPhotoCompetitions() {
	return useQuery({
		queryKey: ["admin", "photo-competitions"],
		queryFn: () =>
			Axios.get<{ data: AdminPhotoCompetitionsData }>(
				"api/admin/photo-competitions"
			).then((res) => res.data.data),
	})
}

type AdminRecentPhotoCompetitionsResponse = {
	data: AdminPhotoCompetitionSummary[]
	meta: { current_page: number; last_page: number; total: number }
}

export function useAdminRecentPhotoCompetitions(page = 1, perPage = 10) {
	return useQuery({
		queryKey: ["admin", "photo-competitions", "recent", page, perPage],
		queryFn: () =>
			Axios.get<AdminRecentPhotoCompetitionsResponse>(
				"api/admin/photo-competitions/recent",
				{ params: { page, per_page: perPage } }
			).then((res) => res.data),
	})
}

export type AdminPhotoSlotPurchase = {
	id: string
	userName: string | null
	userPhone: string | null
	competitionStartsAt: string | null
	type: "extra_entry" | "extra_photo"
	amount: number
	status: "pending" | "paid" | "failed"
	failureReason: string | null
	createdAt: string
	paidAt: string | null
}

type AdminPhotoSlotPurchasesResponse = {
	data: AdminPhotoSlotPurchase[]
	meta: { current_page: number; last_page: number; total: number }
}

export function useAdminPhotoSlotPurchases(page = 1, perPage = 10) {
	return useQuery({
		queryKey: ["admin", "photo-slot-purchases", page, perPage],
		queryFn: () =>
			Axios.get<AdminPhotoSlotPurchasesResponse>(
				"api/admin/photo-slot-purchases",
				{ params: { page, per_page: perPage } }
			).then((res) => res.data),
	})
}

/** STK pushes the admin's wallet number for a competition's payout total. */
export function useLoadKopokopoWallet() {
	return useMutation({
		// Same status-in-body convention as usePayCompetitionWinner.
		mutationFn: (competitionId: string) =>
			Axios.post<{ status: unknown; message: string }>(
				`api/admin/photo-competitions/${competitionId}/load-wallet`
			).then((res) => {
				if (res.data.status !== true) {
					throw new Error(res.data.message)
				}

				return res.data
			}),
	})
}

export function usePayCompetitionWinners() {
	const queryClient = useQueryClient()

	return useMutation({
		// Same status-in-body convention as usePayCompetitionWinner.
		mutationFn: (competitionId: string) =>
			Axios.post<{
				status: unknown
				message: string
				data: {
					paid: number
					amount: number
					failed: { name: string; message: string }[]
				}
			}>(`api/admin/photo-competitions/${competitionId}/pay-winners`).then(
				(res) => {
					if (res.data.status !== true) {
						throw new Error(res.data.message)
					}

					return res.data
				}
			),
		onSettled: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export function usePayCompetitionWinner() {
	const queryClient = useQueryClient()

	return useMutation({
		// Same status-in-body convention as useSendKopokopoTransfer.
		mutationFn: (winnerId: string) =>
			Axios.post<{ status: unknown; message: string }>(
				`api/admin/photo-competition-winners/${winnerId}/pay`
			).then((res) => {
				if (res.data.status !== true) {
					throw new Error(res.data.message)
				}

				return res.data
			}),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export function useUpdatePrizeTiers() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (prizeTiers: number[]) =>
			Axios.put("api/admin/photo-competitions/prize-tiers", { prizeTiers }),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export function useUpdateExtraSlot() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (payload: AdminExtraSlotSettings) =>
			Axios.put("api/admin/photo-competitions/extra-slot", payload),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export function useUpdateSeedPosters() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (payload: { count: number; photosPerPoster: number }) =>
			Axios.put("api/admin/photo-competitions/seed-posters", payload),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export function useUpdateSeedLikes() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (payload: AdminSeedLikeSettings) =>
			Axios.put("api/admin/photo-competitions/seed-likes", payload),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export function useUpdateExtraPhoto() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (payload: AdminExtraPhotoSettings) =>
			Axios.put("api/admin/photo-competitions/extra-photo", payload),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export function useUpdatePhotoSale() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (payload: AdminPhotoSaleSettings) =>
			Axios.put("api/admin/photo-purchases/settings", payload),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export type AdminPhotoPurchase = {
	id: string
	photoId: string
	photoThumbnailUrl: string | null
	buyerName: string | null
	buyerPhone: string | null
	sellerName: string | null
	sellerPhone: string | null
	amount: number
	sellerAmount: number
	status: "pending" | "paid" | "failed"
	createdAt: string
	paidAt: string | null
	payoutReference: string | null
	payoutPaidAt: string | null
}

type AdminPhotoPurchasesResponse = {
	data: AdminPhotoPurchase[]
	meta: { current_page: number; last_page: number; total: number }
}

export function useAdminPhotoPurchases(page = 1, perPage = 10) {
	return useQuery({
		queryKey: ["admin", "photo-purchases", page, perPage],
		queryFn: () =>
			Axios.get<AdminPhotoPurchasesResponse>("api/admin/photo-purchases", {
				params: { page, per_page: perPage },
			}).then((res) => res.data),
	})
}

export function usePayPhotographer() {
	const queryClient = useQueryClient()

	return useMutation({
		// Same status-in-body convention as usePayCompetitionWinner.
		mutationFn: (purchaseId: string) =>
			Axios.post<{ status: unknown; message: string }>(
				`api/admin/photo-purchases/${purchaseId}/pay`
			).then((res) => {
				if (res.data.status !== true) {
					throw new Error(res.data.message)
				}

				return res.data
			}),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "photo-purchases"] })
		},
	})
}

export function useUpdatePhotoCompetitionSchedule() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (schedule: PhotoCompetitionSchedule) =>
			Axios.put("api/admin/photo-competitions/schedule", schedule),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export function useUpdateActiveCompetition() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (payload: { endsAt: string }) =>
			Axios.put("api/admin/photo-competitions/active", payload),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-competitions"],
			})
		},
	})
}

export type AdminKopokopoTransfer = {
	id: string
	user: string | null
	kopokopoId: string | null
	kopokopoCreatedAt: string | null
	amount: string
	currency: string | null
	recipientName: string | null
	recipientPhone: string | null
	status: string | null
	errors: unknown
	transferBatches: unknown
	metadata: unknown
	createdAt: string
}

type AdminKopokopoTransfersResponse = {
	data: AdminKopokopoTransfer[]
	meta: { current_page: number; last_page: number; total: number }
}

/** What a transfer paid, matched by the reference each payout keeps. */
export type KopokopoTransferType =
	| "winnings"
	| "referrals"
	| "photographers"
	| "other"

/** All transfers when no type is given. */
export function useAdminKopokopoTransfers(
	page = 1,
	perPage = 20,
	type: KopokopoTransferType | null = null
) {
	return useQuery({
		queryKey: ["admin", "kopokopo-transfers", page, perPage, type],
		queryFn: () =>
			Axios.get<AdminKopokopoTransfersResponse>(
				"api/admin/kopokopo-transfers",
				{ params: { page, per_page: perPage, ...(type ? { type } : {}) } }
			).then((res) => res.data),
		placeholderData: keepPreviousData,
	})
}

export function useSendKopokopoTransfer() {
	const queryClient = useQueryClient()

	return useMutation({
		// The endpoint always responds 200, even on failure — Kopokopo/M-Pesa
		// errors surface in the body's `status`/`message`, not the HTTP
		// status, so a non-success body is turned into a rejected promise
		// here to fit react-query's normal onSuccess/onError handling.
		mutationFn: (payload: {
			recipientName: string
			destinationReference: string
			amount: number
			description?: string
		}) =>
			Axios.post<{ status: unknown; message: string }>(
				"api/admin/kopokopo-transfers/initiate",
				payload
			).then((res) => {
				if (res.data.status !== true) {
					throw new Error(res.data.message)
				}

				return res.data
			}),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "kopokopo-transfers"],
			})
		},
	})
}

export type KopokopoRecipientType =
	| "mobile_wallet"
	| "bank_account"
	| "till"
	| "paybill"

export type AdminKopokopoRecipient = {
	id: string
	type: KopokopoRecipientType
	firstName: string | null
	lastName: string | null
	email: string | null
	phoneNumber: string | null
	accountName: string | null
	accountNumber: string | null
	tillName: string | null
	tillNumber: string | null
	paybillName: string | null
	paybillNumber: string | null
	paybillAccountNumber: string | null
	description: string | null
}

export function useAdminKopokopoRecipients() {
	return useQuery({
		queryKey: ["admin", "kopokopo-recipients"],
		queryFn: () =>
			Axios.get<{ data: AdminKopokopoRecipient[] }>(
				"api/admin/kopokopo-recipients"
			).then((res) => res.data.data),
	})
}

export type AddKopokopoRecipientPayload = {
	type: KopokopoRecipientType
	description: string
	firstName?: string
	lastName?: string
	email?: string
	phoneNumber?: string
	accountName?: string
	accountNumber?: string
	bankBranchRef?: string
	tillName?: string
	tillNumber?: string
	paybillName?: string
	paybillNumber?: string
	paybillAccountNumber?: string
}

export function useAddKopokopoRecipient() {
	const queryClient = useQueryClient()

	return useMutation({
		// Same status-in-body convention as useSendKopokopoTransfer above.
		mutationFn: (payload: AddKopokopoRecipientPayload) =>
			Axios.post<{ status: unknown; message: string }>(
				"api/admin/kopokopo-recipients",
				payload
			).then((res) => {
				if (res.data.status !== true) {
					throw new Error(res.data.message)
				}

				return res.data
			}),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "kopokopo-recipients"],
			})
		},
	})
}

export type AdminReferralLeaderboardEntry = {
	userId: string
	name: string
	avatar: string | null
	verified: boolean
	phone: string | null
	referralsCount: number
	eligibleAmount: number
}

export type AdminReferralsData = {
	totalReferrals: number
	totalReferrers: number
	totalPaidOut: number
	totalPendingPayout: number
	threshold: number
	rewardAmount: number
	/** One-off KES bonus for each referred user who posts a photo. */
	photoBonusAmount: number
	leaderboard: AdminReferralLeaderboardEntry[]
	/** What the Kopokopo wallet needs to pay every referrer owed. */
	payoutTotals: {
		payouts: number
		rewards: number
		/** Kopokopo's per-transfer fee, times payouts. */
		fees: number
		total: number
	}
}

export function useAdminReferrals() {
	return useQuery({
		queryKey: ["admin", "referrals"],
		queryFn: () =>
			Axios.get<{ data: AdminReferralsData }>("api/admin/referrals").then(
				(res) => res.data.data
			),
	})
}

export type AdminReferral = {
	id: string
	referrerName: string | null
	referredName: string | null
	referredFlagged: boolean
	createdAt: string
	amountPaid: number | null
	paidAt: string | null
	referredHasPosted: boolean
	photoBonusAmount: number | null
	photoBonusPaidAt: string | null
}

type AdminRecentReferralsResponse = {
	data: AdminReferral[]
	meta: { current_page: number; last_page: number; total: number }
}

/** Each search matches the user's name or email; empty ones are left out. */
/** The yes/no filters are "" for either. */
export type AdminReferralSearch = {
	referrer: string
	referred: string
	flagged: "" | "yes" | "no"
	rewardPaid: "" | "yes" | "no"
	photoBonusPaid: "" | "yes" | "no"
}

export function useAdminRecentReferrals(
	page = 1,
	perPage = 20,
	search: AdminReferralSearch = {
		referrer: "",
		referred: "",
		flagged: "",
		rewardPaid: "",
		photoBonusPaid: "",
	}
) {
	return useQuery({
		queryKey: ["admin", "referrals", "recent", page, perPage, search],
		queryFn: () =>
			Axios.get<AdminRecentReferralsResponse>("api/admin/referrals/recent", {
				params: {
					page,
					per_page: perPage,
					...(search.referrer ? { referrer: search.referrer } : {}),
					...(search.referred ? { referred: search.referred } : {}),
					...(search.flagged ? { flagged: search.flagged } : {}),
					...(search.rewardPaid ? { reward_paid: search.rewardPaid } : {}),
					...(search.photoBonusPaid
						? { photo_bonus_paid: search.photoBonusPaid }
						: {}),
				},
			}).then((res) => res.data),
		placeholderData: keepPreviousData,
	})
}

export function useUpdateReferralSettings() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (payload: {
			threshold: number
			rewardAmount: number
			photoBonusAmount: number
		}) => Axios.put("api/admin/referrals/settings", payload),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "referrals"] })
		},
	})
}

export function usePayReferrer() {
	const queryClient = useQueryClient()

	return useMutation({
		// Same status-in-body convention as useSendKopokopoTransfer.
		mutationFn: (userId: string) =>
			Axios.post<{ status: unknown; message: string }>(
				`api/admin/referrals/${userId}/pay`
			).then((res) => {
				if (res.data.status !== true) {
					throw new Error(res.data.message)
				}

				return res.data
			}),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "referrals"] })
		},
	})
}

/** STK pushes the admin's wallet number for what every referrer is owed. */
export function useLoadReferralWallet() {
	return useMutation({
		// Same status-in-body convention as usePayCompetitionWinner.
		mutationFn: () =>
			Axios.post<{ status: unknown; message: string }>(
				"api/admin/referrals/load-wallet"
			).then((res) => {
				if (res.data.status !== true) {
					throw new Error(res.data.message)
				}

				return res.data
			}),
	})
}

export type AdminPhotoLiker = {
	id: string
	name: string
	avatar: string | null
	verified: boolean
	isSeed: boolean
	isFlagged: boolean
	likesPhoto: boolean
}

type AdminPhotoLikersPage = {
	data: AdminPhotoLiker[]
	meta: { current_page: number; last_page: number; total: number }
}

// Only mounted while the dialog is open, and gcTime 0 drops the pages as
// soon as it closes, so every open starts from page 1 with fresh like state
// instead of flashing whatever was cached from the last time.
export type AdminPhotoLikersSeedFilter = "only" | "exclude" | null

export function useAdminPhotoLikers(
	photoId: string,
	search: string,
	seed: AdminPhotoLikersSeedFilter = null,
	likedOnly = false,
	flaggedOnly = false
) {
	return useInfiniteQuery({
		queryKey: [
			"admin",
			"photo-likes",
			photoId,
			search,
			seed,
			likedOnly,
			flaggedOnly,
		],
		queryFn: ({ pageParam }) =>
			Axios.get<AdminPhotoLikersPage>(`api/admin/photos/${photoId}/likes`, {
				params: {
					name: search || undefined,
					seed: seed ?? undefined,
					liked: likedOnly ? 1 : undefined,
					flagged: flaggedOnly ? 1 : undefined,
					page: pageParam,
				},
			}).then((res) => res.data),
		initialPageParam: 1,
		getNextPageParam: (lastPage) =>
			lastPage.meta.current_page < lastPage.meta.last_page
				? lastPage.meta.current_page + 1
				: undefined,
		gcTime: 0,
	})
}

/** Delete every like on this photo from flagged users, then refetch. */
export function useRemoveFlaggedLikes(photoId: string) {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: () =>
			Axios.delete<{ data: { removed: number; likesCount: number } }>(
				`api/admin/photos/${photoId}/likes/flagged`
			).then((res) => res.data.data),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "photo-likes", photoId],
			})
			queryClient.invalidateQueries({ queryKey: ["photos"] })
		},
	})
}

export function useToggleAdminPhotoLike(photoId: string) {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (userId: string) =>
			Axios.post<{
				data: { userId: string; liked: boolean; likesCount: number }
			}>(`api/admin/photos/${photoId}/likes/${userId}`).then(
				(res) => res.data.data
			),
		onSuccess: ({ userId, liked }) => {
			// Patch the one row in place rather than refetching every loaded
			// page, which would reset the list under the admin's scroll.
			queryClient.setQueriesData<InfiniteData<AdminPhotoLikersPage>>(
				{ queryKey: ["admin", "photo-likes", photoId] },
				(current) =>
					current && {
						...current,
						pages: current.pages.map((page) => ({
							...page,
							data: page.data.map((user) =>
								user.id === userId ? { ...user, likesPhoto: liked } : user
							),
						})),
					}
			)
			queryClient.invalidateQueries({ queryKey: ["photos", "current"] })
			queryClient.invalidateQueries({ queryKey: ["photos", "discover"] })
			queryClient.invalidateQueries({ queryKey: ["photos", "show", photoId] })
		},
	})
}

export type AdminNoticeAudience =
	| "all"
	| "never_referred"
	| "not_entered_active_competition"

export type AdminNoticeInput = {
	key: string
	title: string
	body: string
	icon: string
	primaryLabel: string
	primaryUrl: string | null
	secondaryLabel: string | null
	audience: AdminNoticeAudience
	priority: number
	cooldownHours: number
	maxImpressions: number | null
	stopAfterClick: boolean
	isActive: boolean
	startsAt: string | null
	endsAt: string | null
}

export type AdminNotice = AdminNoticeInput & {
	id: string
	stats: {
		shown: number
		uniqueViewers: number
		primaryClicks: number
		secondaryClicks: number
		dismissed: number
	}
}

export type AdminNoticeLimits = {
	dailyLimit: number
	minGapHours: number
}

export type AdminNoticeVariable = {
	name: string
	description: string
	/** The value it would render as right now, for the admin. */
	example: string | null
}

export type AdminNoticesData = {
	notices: AdminNotice[]
	limits: AdminNoticeLimits
	variables: AdminNoticeVariable[]
	audiences: AdminNoticeAudience[]
	icons: string[]
}

export function useAdminNotices() {
	return useQuery({
		queryKey: ["admin", "notices"],
		queryFn: () =>
			Axios.get<{ data: AdminNoticesData }>("api/admin/notices").then(
				(res) => res.data.data
			),
	})
}

export function useSaveNotice() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: ({ id, ...payload }: AdminNoticeInput & { id?: string }) =>
			id
				? Axios.put(`api/admin/notices/${id}`, payload)
				: Axios.post("api/admin/notices", payload),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "notices"] })
		},
	})
}

export function useDeleteNotice() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (id: string) => Axios.delete(`api/admin/notices/${id}`),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "notices"] })
		},
	})
}

export function useUpdateNoticeLimits() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (payload: AdminNoticeLimits) =>
			Axios.put("api/admin/notices/limits", payload),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "notices"] })
		},
	})
}

export type AdminNoticeEvent = {
	id: string
	noticeKey: string | null
	userName: string | null
	userPhone: string | null
	version: string
	action: "shown" | "primary_click" | "secondary_click" | "dismissed"
	createdAt: string
}

type AdminNoticeEventsResponse = {
	data: AdminNoticeEvent[]
	meta: { current_page: number; last_page: number; total: number }
}

export function useAdminNoticeEvents(
	page = 1,
	perPage = 20,
	filters: { noticeId?: string; action?: string } = {}
) {
	return useQuery({
		queryKey: ["admin", "notices", "events", page, perPage, filters],
		queryFn: () =>
			Axios.get<AdminNoticeEventsResponse>("api/admin/notices/events", {
				params: {
					page,
					per_page: perPage,
					notice_id: filters.noticeId || undefined,
					action: filters.action || undefined,
				},
			}).then((res) => res.data),
	})
}

export type AdminSupportTicketsPage = {
	data: SupportTicket[]
	meta: {
		current_page: number
		last_page: number
		total: number
		counts: Record<SupportTicketStatus, number>
	}
}

export function useAdminSupportTickets(
	status: SupportTicketStatus | null,
	page: number
) {
	return useQuery({
		queryKey: ["admin", "support-tickets", status, page],
		queryFn: () =>
			Axios.get<AdminSupportTicketsPage>("api/admin/support-tickets", {
				params: { status: status ?? undefined, page },
			}).then((res) => res.data),
		refetchInterval: 30_000,
	})
}

export function useAdminSupportTicket(id: string | null) {
	return useQuery({
		queryKey: ["admin", "support-tickets", "show", id],
		queryFn: () =>
			Axios.get<{ data: SupportTicket }>(
				`api/admin/support-tickets/${id}`
			).then((res) => res.data.data),
		enabled: Boolean(id),
		refetchInterval: 15_000,
	})
}

function useAdminSupportTicketMutation<Variables>(
	request: (variables: Variables) => Promise<SupportTicket>
) {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: request,
		onSuccess: (ticket) => {
			queryClient.setQueryData(
				["admin", "support-tickets", "show", ticket.id],
				ticket
			)
			queryClient.invalidateQueries({ queryKey: ["admin", "support-tickets"] })
		},
	})
}

export function useReplyToSupportTicket(id: string) {
	return useAdminSupportTicketMutation((message: string) =>
		Axios.post<{ data: SupportTicket }>(
			`api/admin/support-tickets/${id}/messages`,
			{ message }
		).then((res) => res.data.data)
	)
}

export function useUpdateSupportTicketStatus(id: string) {
	return useAdminSupportTicketMutation((status: SupportTicketStatus) =>
		Axios.put<{ data: SupportTicket }>(
			`api/admin/support-tickets/${id}/status`,
			{ status }
		).then((res) => res.data.data)
	)
}

type SupportDraft =
	| { status: "pending" }
	| { status: "drafted"; draft: string }
	| { status: "failed"; error: string }

/** How often, and for how long, the inbox checks for a queued draft. */
const SUPPORT_DRAFT_POLL_MS = 2000
const SUPPORT_DRAFT_GIVE_UP_MS = 120_000

/**
 * Have the AI draft the team's next reply on a ticket. The draft is
 * written in a queued job, so this polls for it until it's ready.
 */
export function useDraftSupportReply(id: string) {
	return useMutation({
		mutationFn: async () => {
			const draftId = await Axios.post<{ data: { id: string } }>(
				`api/admin/support-tickets/${id}/drafts`
			).then((res) => res.data.data.id)

			const giveUpAt = Date.now() + SUPPORT_DRAFT_GIVE_UP_MS

			while (Date.now() < giveUpAt) {
				await new Promise((resolve) => setTimeout(resolve, SUPPORT_DRAFT_POLL_MS))

				const result = await Axios.get<{ data: SupportDraft }>(
					`api/admin/support-tickets/drafts/${draftId}`
				).then((res) => res.data.data)

				if (result.status === "drafted") {
					return result.draft
				}

				if (result.status === "failed") {
					throw new Error(result.error)
				}
			}

			throw new Error("The draft is taking too long. Try again.")
		},
	})
}

export type AiUsageTotals = {
	requests: number
	supportReplies: number
	inputTokens: number
	outputTokens: number
	costMicros: number
}

export type AiUsageUser = AiUsageTotals & {
	userId: string
	name: string
	email: string
}

export type AiUsageReport = {
	/** The month the report covers, as "YYYY-MM". */
	month: string
	/** Whether AI agents (the support assistant) may run. */
	agentsEnabled: boolean
	users: AiUsageUser[]
	totals: AiUsageTotals
}

/** AI requests, tokens and cost per user for a month ("YYYY-MM"). */
export function useAdminAiUsage(month: string) {
	return useQuery({
		queryKey: ["admin", "ai-usage", month],
		queryFn: () =>
			Axios.get<AiUsageReport>(aiUsageIndex.url({ query: { month } })).then(
				(res) => res.data
			),
		placeholderData: keepPreviousData,
	})
}

/** Switch AI agents on or off. */
export function useUpdateAiAgentsEnabled() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (agentsEnabled: boolean) =>
			Axios.put("api/admin/ai-usage/settings", { agentsEnabled }),
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ["admin", "ai-usage"] })
		},
	})
}

export type UserLoginMethod = "google" | "password"

export type AdminUserLogin = {
	id: string
	method: UserLoginMethod
	ipAddress: string | null
	userAgent: string | null
	createdAt: string
	user: {
		id: string
		name: string
		email: string
		avatar: string | null
		lastActiveAt: string | null
	}
}

type AdminUserLoginsResponse = {
	data: AdminUserLogin[]
	meta: {
		current_page: number
		last_page: number
		total: number
		activeUsers: ActiveUserCounts
		/** Sign-ins and distinct users signing in per day, oldest first. */
		daily: { date: string; logins: number; users: number }[]
	}
}

/** Sign-ins, newest first, searchable by name or email. */
export function useAdminUserLogins(search: string, page = 1, perPage = 20) {
	return useQuery({
		queryKey: ["admin", "user-logins", search, page, perPage],
		queryFn: () =>
			Axios.get<AdminUserLoginsResponse>(
				userLoginsIndex.url({
					query: { ...(search ? { search } : {}), page, per_page: perPage },
				})
			).then((res) => res.data),
		placeholderData: keepPreviousData,
	})
}

export type AnalyticsChatMessage = {
	role: "user" | "assistant"
	content: string
	/** For answers: the tools the agent ran, so its numbers can be checked. */
	toolCalls?: { name: string; arguments: Record<string, unknown> }[]
}

type AnalyticsAnswer =
	| { status: "pending" }
	| {
			status: "answered"
			answer: string
			toolCalls: NonNullable<AnalyticsChatMessage["toolCalls"]>
	  }
	| { status: "failed"; error: string }

/** How often, and for how long, the page checks for a queued answer. */
const ANALYTICS_POLL_MS = 2000
const ANALYTICS_GIVE_UP_MS = 120_000

/**
 * Ask the analytics agent a question. The chat lives in the page, so the
 * whole conversation is sent with the question last. The answer is worked
 * out in a queued job, so this polls for it until it's ready.
 */
export function useAskAnalytics() {
	return useMutation({
		mutationFn: async (messages: AnalyticsChatMessage[]) => {
			const { id } = await Axios.post<{ data: { id: string } }>(
				"api/admin/analytics/ask",
				{ messages: messages.map(({ role, content }) => ({ role, content })) }
			).then((res) => res.data.data)

			const giveUpAt = Date.now() + ANALYTICS_GIVE_UP_MS

			while (Date.now() < giveUpAt) {
				await new Promise((resolve) => setTimeout(resolve, ANALYTICS_POLL_MS))

				const result = await Axios.get<{ data: AnalyticsAnswer }>(
					`api/admin/analytics/answers/${id}`
				).then((res) => res.data.data)

				if (result.status === "answered") {
					return { answer: result.answer, toolCalls: result.toolCalls }
				}

				if (result.status === "failed") {
					throw new Error(result.error)
				}
			}

			throw new Error("The assistant is taking too long. Try again.")
		},
	})
}

export type EmailStatus =
	| "sent"
	| "delayed"
	| "delivered"
	| "failed"
	| "complained"

export type EmailFailureCategory =
	| "bad_address"
	| "mailbox_full"
	| "sender_blocked"
	| "suppressed"
	| "temporary"
	| "other"

export type AdminEmailLog = {
	id: string
	recipient: string
	subject: string | null
	/** The notification class, e.g. "PhotoLikedNotification". */
	notificationType: string
	/** The preference it belongs to, for emails users can switch off. */
	category: string | null
	status: EmailStatus
	failureCategory: EmailFailureCategory | null
	failureCode: string | null
	failureMessage: string | null
	createdAt: string
	user: { id: string; name: string; avatar: string | null } | null
}

export type AdminEmailLogFilters = {
	search: string
	status: EmailStatus | "any"
	type: string
	failure: EmailFailureCategory | "any"
	days: number
}

type AdminEmailLogsResponse = {
	data: AdminEmailLog[]
	meta: {
		current_page: number
		last_page: number
		total: number
		/** Counts for the filtered emails, by status, plus their total. */
		totals: Record<EmailStatus | "total", number>
		/** Failed and delayed emails by cause. */
		failures: Record<EmailFailureCategory, number>
		byType: {
			type: string
			total: number
			delivered: number
			failed: number
			complained: number
		}[]
		types: string[]
		/** Emails refused because of our domain (e.g. Gmail's 4.7.28) in the last day. */
		senderBlockedLastDay: number
		undeliverableUsers: number
	}
}

/** Emails sent and what Mailgun reported back, newest first. */
export function useAdminEmailLogs(
	filters: AdminEmailLogFilters,
	page = 1,
	perPage = 20
) {
	return useQuery({
		queryKey: ["admin", "communications", filters, page, perPage],
		queryFn: () =>
			Axios.get<AdminEmailLogsResponse>(
				communicationsIndex.url({
					query: {
						...(filters.search ? { search: filters.search } : {}),
						...(filters.status !== "any" ? { status: filters.status } : {}),
						...(filters.type !== "any" ? { type: filters.type } : {}),
						...(filters.failure !== "any" ? { failure: filters.failure } : {}),
						days: filters.days,
						page,
						per_page: perPage,
					},
				})
			).then((res) => res.data),
		placeholderData: keepPreviousData,
	})
}

export type AdminRelatedAccount = {
	id: string
	name: string
	email: string
	avatar: string | null
	flagged: boolean
	createdAt: string
	/** M-Pesa numbers both accounts have had, e.g. "0712345678". */
	mpesaNumbers: string[]
	ips: {
		ipAddress: string
		/** Days the related account used this IP. */
		days: number
		/** Of those, days this user used it too. */
		sameDays: number
		/** "2026-12-01" */
		lastSeenOn: string
	}[]
}

/**
 * Accounts that may belong to the same person as this user, through a
 * shared M-Pesa number or IP address. Only fetched while the dialog is open.
 */
export function useAdminRelatedAccounts(userId: string, enabled: boolean) {
	return useQuery({
		enabled,
		queryKey: ["admin", "users", userId, "related"],
		queryFn: () =>
			Axios.get<{ data: AdminRelatedAccount[] }>(
				`api/admin/users/${userId}/related`
			).then((res) => res.data.data),
	})
}

export type AdminLeaderboardChallengeWinner = {
	id: string
	position: number
	prizeAmount: number
	prizePaidAt: string | null
	kopokopoReference: string | null
	userName: string | null
	userPhone: string | null
	isSeed: boolean
}

export type AdminLeaderboardChallenge = {
	prizeTiers: number[]
	/** Recent months that had winners, newest first. "2026-11" */
	months: { month: string; winners: AdminLeaderboardChallengeWinner[] }[]
}

export function useAdminLeaderboardChallenge() {
	return useQuery({
		queryKey: ["admin", "leaderboard-challenge"],
		queryFn: () =>
			Axios.get<{ data: AdminLeaderboardChallenge }>(
				"api/admin/leaderboard-challenge"
			).then((res) => res.data.data),
	})
}

export function useUpdateLeaderboardPrizeTiers() {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: (prizeTiers: number[]) =>
			Axios.put("api/admin/leaderboard-challenge/prize-tiers", { prizeTiers }),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "leaderboard-challenge"],
			})
		},
	})
}

export function usePayLeaderboardWinner() {
	const queryClient = useQueryClient()

	return useMutation({
		// Same status-in-body convention as usePayCompetitionWinner.
		mutationFn: (winnerId: string) =>
			Axios.post<{ status: unknown; message: string }>(
				`api/admin/leaderboard-challenge-winners/${winnerId}/pay`
			).then((res) => {
				if (res.data.status !== true) {
					throw new Error(res.data.message)
				}

				return res.data
			}),
		onSuccess: () => {
			queryClient.invalidateQueries({
				queryKey: ["admin", "leaderboard-challenge"],
			})
		},
	})
}
