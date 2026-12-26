import {
	HandCoins,
	Hourglass,
	Loader2,
	Trophy,
	UserPlus,
	Users,
	X,
} from "lucide-react"
import { useState } from "react"
import type { ColumnDef } from "@tanstack/react-table"
import Heading from "@/components/heading"
import AdminStatCard from "@/components/admin/AdminStatCard"
import PayoutTotal from "@/components/admin/PayoutTotal"
import { AvatarPreviewDialog } from "@/components/avatar-preview-dialog"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { DataTable } from "@/components/ui/data-table"
import { Input } from "@/components/ui/input"
import { SelectField, SelectItem } from "@/components/ui/select"
import { Skeleton } from "@/components/ui/skeleton"
import { Head } from "@/lib/spa"
import toast from "@/lib/toast"
import {
	type AdminReferral,
	type AdminReferralLeaderboardEntry,
	type AdminReferralsData,
	type AdminReferralSearch,
	useAdminReferrals,
	useAdminRecentReferrals,
	useLoadReferralWallet,
	usePayReferrer,
	useUpdateReferralSettings,
} from "@/queries/admin"

type YesNo = AdminReferralSearch["flagged"]

const EMPTY_SEARCH: AdminReferralSearch = {
	referrer: "",
	referred: "",
	flagged: "",
	rewardPaid: "",
	photoBonusPaid: "",
}

function initials(name?: string | null): string {
	return (name?.trim() || "?").slice(0, 2).toUpperCase()
}

function referralColumns(startIndex: number): ColumnDef<AdminReferral>[] {
	return [
		{
			id: "number",
			header: "#",
			enableSorting: false,
			cell: ({ row }) => startIndex + row.index + 1,
			meta: { className: "w-12 text-muted-foreground" },
		},
		{
			accessorKey: "referrerName",
			header: "Referred by",
			cell: ({ row }) => row.original.referrerName ?? "—",
		},
		{
			accessorKey: "referredName",
			header: "New user",
			cell: ({ row }) => (
				<span className="flex items-center gap-1.5">
					{row.original.referredName ?? "—"}
					{row.original.referredFlagged && (
						<Badge variant="destructive">Flagged</Badge>
					)}
				</span>
			),
		},
		{
			accessorKey: "createdAt",
			header: "Signed up",
			cell: ({ row }) => new Date(row.original.createdAt).toLocaleString(),
		},
		{
			id: "paid",
			header: "Reward paid",
			enableSorting: false,
			cell: ({ row }) =>
				row.original.paidAt ? (
					<span className="text-emerald-500">
						KES {row.original.amountPaid}
					</span>
				) : (
					<span className="text-muted-foreground">-</span>
				),
		},
		{
			id: "photo bonus paid",
			header: "Photo bonus paid",
			enableSorting: false,
			cell: ({ row }) =>
				row.original.photoBonusPaidAt ? (
					<span className="text-emerald-500">
						KES {row.original.photoBonusAmount}
					</span>
				) : row.original.referredHasPosted ? (
					<span className="text-muted-foreground">Posted, unpaid</span>
				) : (
					<span className="text-muted-foreground">-</span>
				),
		},
		{
			id: "paid on",
			header: "Paid on",
			enableSorting: false,
			cell: ({ row }) =>
				row.original.paidAt ? (
					new Date(row.original.paidAt).toLocaleDateString()
				) : (
					<span className="text-muted-foreground">-</span>
				),
		},
	]
}

function RewardSettings({
	threshold,
	rewardAmount,
	photoBonusAmount,
}: {
	threshold: number
	rewardAmount: number
	photoBonusAmount: number
}) {
	const updateSettings = useUpdateReferralSettings()
	const [thresholdInput, setThresholdInput] = useState(String(threshold))
	const [rewardInput, setRewardInput] = useState(String(rewardAmount))
	const [photoBonusInput, setPhotoBonusInput] = useState(
		String(photoBonusAmount)
	)

	function handleSave() {
		const parsedThreshold = Number(thresholdInput)
		const parsedReward = Number(rewardInput)
		const parsedPhotoBonus = Number(photoBonusInput)

		if (!Number.isFinite(parsedThreshold) || parsedThreshold < 1) {
			toast.error("Enter a valid referral threshold")
			return
		}

		if (!Number.isFinite(parsedReward) || parsedReward < 0) {
			toast.error("Enter a valid reward amount")
			return
		}

		if (!Number.isFinite(parsedPhotoBonus) || parsedPhotoBonus < 0) {
			toast.error("Enter a valid photo bonus")
			return
		}

		updateSettings.mutate(
			{
				threshold: parsedThreshold,
				rewardAmount: parsedReward,
				photoBonusAmount: parsedPhotoBonus,
			},
			{
				onSuccess: () => toast.success("Referral reward settings updated"),
				onError: () => toast.error("Couldn't update the reward settings"),
			}
		)
	}

	return (
		<div className="max-w-3xl space-y-3 rounded-lg border p-4">
			<Heading
				variant="small"
				title="Referral reward"
				description="Every full batch of referrals splits the reward evenly. The photo bonus works the same way, for every full batch of referred users who post a photo. Set it to 0 to turn it off."
			/>
			<div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
				<Input
					type="number"
					min={1}
					label="Referrals per reward"
					value={thresholdInput}
					onChange={(event) => setThresholdInput(event.target.value)}
				/>
				<Input
					type="number"
					min={0}
					label="Reward amount (KES)"
					value={rewardInput}
					onChange={(event) => setRewardInput(event.target.value)}
				/>
				<Input
					type="number"
					min={0}
					label="Photo bonus (KES)"
					value={photoBonusInput}
					onChange={(event) => setPhotoBonusInput(event.target.value)}
				/>
			</div>
			<div className="flex justify-end">
				<Button
					disabled={updateSettings.isPending}
					onClick={handleSave}>
					{updateSettings.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Save
				</Button>
			</div>
		</div>
	)
}

function LeaderboardEntryRow({
	entry,
}: {
	entry: AdminReferralLeaderboardEntry
}) {
	const payReferrer = usePayReferrer()

	function handlePay() {
		payReferrer.mutate(entry.userId, {
			onSuccess: () =>
				toast.success(
					`Payout to ${entry.name}'s Mpesa ${entry.phone} queued. You'll be notified if Kopokopo rejects it`
				),
			onError: (error) =>
				toast.error("Couldn't pay this referrer", {
					description: error.message,
				}),
		})
	}

	return (
		<li className="flex items-center gap-3">
			<AvatarPreviewDialog
				src={entry.avatar}
				alt={entry.name}
				fallback={initials(entry.name)}
				className="size-8 shrink-0"
				verified={entry.verified}
			/>
			<span className="min-w-0 flex-1 truncate text-sm font-medium">
				{entry.name}
			</span>
			<span className="shrink-0 text-sm tabular-nums text-muted-foreground">
				{entry.referralsCount}{" "}
				{entry.referralsCount === 1 ? "referral" : "referrals"}
			</span>
			{entry.eligibleAmount > 0 && (
				<Button
					variant="muted"
					size="sm"
					disabled={payReferrer.isPending}
					onClick={handlePay}>
					{payReferrer.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Pay KES {entry.eligibleAmount}
				</Button>
			)}
		</li>
	)
}

function ReferralPayoutTotals({
	totals,
}: {
	totals: AdminReferralsData["payoutTotals"]
}) {
	const loadWallet = useLoadReferralWallet()
	const { payouts, rewards, fees, total } = totals

	function handleLoadWallet() {
		loadWallet.mutate(undefined, {
			onSuccess: (data) =>
				toast.success(data.message, {
					description: "Approve the M-Pesa prompt on your phone.",
				}),
			onError: (error) =>
				toast.error("Couldn't load the wallet", {
					description: error.message,
				}),
		})
	}

	return (
		<div className="space-y-2 border-b pb-3">
			<div className="flex flex-wrap gap-2">
				<PayoutTotal
					label="Rewards owed"
					amount={rewards}
				/>
				<PayoutTotal
					label={`Fees (${payouts} × KES ${payouts ? fees / payouts : 0})`}
					amount={fees}
				/>
				<PayoutTotal
					label="Load to wallet"
					amount={total}
					emphasis
				/>
			</div>
			<p className="text-xs text-muted-foreground">
				{payouts === 0
					? "Nothing left to pay out."
					: "Each referrer is paid in one transfer, so each costs one fee. Load the wallet before paying them."}
			</p>
			<div className="flex justify-end">
				<Button
					size="sm"
					variant="secondary"
					disabled={total < 1 || loadWallet.isPending}
					onClick={handleLoadWallet}>
					{loadWallet.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Load wallet
				</Button>
			</div>
		</div>
	)
}

function Leaderboard({
	entries,
}: {
	entries: AdminReferralLeaderboardEntry[]
}) {
	if (entries.length === 0) {
		return (
			<p className="text-sm text-muted-foreground">
				No one has referred a friend yet.
			</p>
		)
	}

	return (
		<ol className="space-y-3">
			{entries.map((entry) => (
				<LeaderboardEntryRow
					key={entry.userId}
					entry={entry}
				/>
			))}
		</ol>
	)
}

export default function AdminReferrals() {
	const { data, isLoading } = useAdminReferrals()
	const [page, setPage] = useState(1)
	const [perPage, setPerPage] = useState(20)
	const [search, setSearch] = useState<AdminReferralSearch>(EMPTY_SEARCH)
	const { data: recent } = useAdminRecentReferrals(page, perPage, search)

	function updateSearch<Field extends keyof AdminReferralSearch>(
		field: Field,
		value: AdminReferralSearch[Field]
	) {
		setSearch((current) => ({ ...current, [field]: value }))
		setPage(1)
	}

	const isSearching = Object.values(search).some((value) => value !== "")

	return (
		<>
			<Head title="Referrals" />

			<div className="space-y-6">
				<Heading
					variant="small"
					title="Referrals"
					description="See who's bringing in new users, so you know who to reward"
				/>

				{isLoading || !data ? (
					<div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
						{Array.from({ length: 4 }).map((_, index) => (
							<Skeleton
								key={index}
								className="h-20"
							/>
						))}
					</div>
				) : (
					<div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
						<AdminStatCard
							label={isSearching ? "Matching referrals" : "Total referrals"}
							value={
								isSearching
									? (recent?.meta.total ?? data.totalReferrals)
									: data.totalReferrals
							}
							icon={UserPlus}
							tone="success"
						/>
						<AdminStatCard
							label="Users who've referred someone"
							value={data.totalReferrers}
							icon={Users}
						/>
						<AdminStatCard
							label="Paid out to referrers"
							value={data.totalPaidOut}
							prefix="KES"
							icon={HandCoins}
						/>
						<AdminStatCard
							label="Pending payouts"
							value={data.totalPendingPayout}
							prefix="KES"
							icon={Hourglass}
							tone="warning"
						/>
					</div>
				)}

				{data && (
					<RewardSettings
						threshold={data.threshold}
						rewardAmount={data.rewardAmount}
						photoBonusAmount={data.photoBonusAmount}
					/>
				)}

				<Card>
					<CardHeader className="pb-4">
						<CardTitle className="flex items-center gap-2">
							<Trophy className="size-4" />
							Top referrers
						</CardTitle>
					</CardHeader>
					<CardContent className="space-y-4">
						{data && <ReferralPayoutTotals totals={data.payoutTotals} />}
						<Leaderboard entries={data?.leaderboard ?? []} />
					</CardContent>
				</Card>

				<Card className="overflow-hidden">
					<CardHeader className="space-y-4 pb-4">
						<CardTitle>All referrals</CardTitle>
						<div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
							{/* Referrer Start */}
							<Input
								label="Referrer name or email"
								value={search.referrer}
								onChange={(event) =>
									updateSearch("referrer", event.target.value)
								}
							/>
							{/* Referrer End */}
							{/* Referred User Start */}
							<Input
								label="Referred user name or email"
								value={search.referred}
								onChange={(event) =>
									updateSearch("referred", event.target.value)
								}
							/>
							{/* Referred User End */}
						</div>
						<div className="flex flex-wrap items-end gap-2">
							{/* Flagged Start */}
							<SelectField
								label="Flagged"
								containerClassName="w-40"
								value={search.flagged}
								onValueChange={(value) =>
									updateSearch("flagged", value as YesNo)
								}>
								<SelectItem value="yes">Flagged</SelectItem>
								<SelectItem value="no">Not flagged</SelectItem>
							</SelectField>
							{/* Flagged End */}
							{/* Reward Paid Start */}
							<SelectField
								label="Reward paid"
								containerClassName="w-40"
								value={search.rewardPaid}
								onValueChange={(value) =>
									updateSearch("rewardPaid", value as YesNo)
								}>
								<SelectItem value="yes">Paid</SelectItem>
								<SelectItem value="no">Not paid</SelectItem>
							</SelectField>
							{/* Reward Paid End */}
							{/* Photo Bonus Paid Start */}
							<SelectField
								label="Photo bonus paid"
								containerClassName="w-40"
								value={search.photoBonusPaid}
								onValueChange={(value) =>
									updateSearch("photoBonusPaid", value as YesNo)
								}>
								<SelectItem value="yes">Paid</SelectItem>
								<SelectItem value="no">Not paid</SelectItem>
							</SelectField>
							{/* Photo Bonus Paid End */}
							{isSearching && (
								<Button
									variant="ghost"
									size="sm"
									className="gap-1"
									onClick={() => {
										setSearch(EMPTY_SEARCH)
										setPage(1)
									}}>
									<X className="size-3.5" />
									Clear
								</Button>
							)}
						</div>
					</CardHeader>
					<CardContent>
						<DataTable
							columns={referralColumns(
								((recent?.meta.current_page ?? 1) - 1) * perPage
							)}
							data={recent?.data ?? []}
							emptyMessage={
								isSearching
									? "No referrals match your search"
									: "No referrals yet"
							}
							pagination={{
								currentPage: recent?.meta.current_page ?? 1,
								lastPage: recent?.meta.last_page ?? 1,
								total: recent?.meta.total ?? 0,
								pageSize: perPage,
								onPageChange: setPage,
								onPageSizeChange: (size) => {
									setPerPage(size)
									setPage(1)
								},
							}}
						/>
					</CardContent>
				</Card>
			</div>
		</>
	)
}
