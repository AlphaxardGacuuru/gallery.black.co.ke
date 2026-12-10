import { Hourglass, Loader2, Send, Trophy } from "lucide-react"
import { useState } from "react"
import AdminStatCard from "@/components/admin/AdminStatCard"
import Heading from "@/components/heading"
import { PhoneLink } from "@/components/phone-link"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
	Card,
	CardContent,
	CardDescription,
	CardHeader,
	CardTitle,
} from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Skeleton } from "@/components/ui/skeleton"
import { Head } from "@/lib/spa"
import toast from "@/lib/toast"
import {
	type AdminLeaderboardChallenge,
	type AdminLeaderboardChallengeWinner,
	useAdminLeaderboardChallenge,
	usePayLeaderboardWinner,
	useUpdateLeaderboardPrizeTiers,
} from "@/queries/admin"

const POSITION_LABELS = [
	"1st",
	"2nd",
	"3rd",
	"4th",
	"5th",
	"6th",
	"7th",
	"8th",
	"9th",
	"10th",
]

/**
 * The monthly leaderboard challenge: its prizes, and each recent month's
 * winners with a Pay button for anyone not paid yet.
 */
export default function AdminLeaderboard() {
	const { data } = useAdminLeaderboardChallenge()

	return (
		<>
			<Head title="Leaderboard" />

			<div className="space-y-6">
				<Heading
					variant="small"
					title="Leaderboard"
					description="Monthly prizes for the top of the leaderboard, and who won them"
				/>

				{!data ? (
					<div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
						{Array.from({ length: 3 }).map((_, index) => (
							<Skeleton
								key={index}
								className="h-20"
							/>
						))}
					</div>
				) : (
					<>
						<LeaderboardTotals months={data.months} />
						<LeaderboardPrizeTiers prizeTiers={data.prizeTiers} />
						<LeaderboardWinners months={data.months} />
					</>
				)}
			</div>
		</>
	)
}

/** Seed prizes move no money, so they're left out of the totals. */
function LeaderboardTotals({
	months,
}: {
	months: AdminLeaderboardChallenge["months"]
}) {
	const winners = months
		.flatMap((month) => month.winners)
		.filter((winner) => !winner.isSeed)
	const paid = winners
		.filter((winner) => winner.prizePaidAt)
		.reduce((sum, winner) => sum + winner.prizeAmount, 0)
	const unpaid = winners
		.filter((winner) => !winner.prizePaidAt)
		.reduce((sum, winner) => sum + winner.prizeAmount, 0)

	return (
		<div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<AdminStatCard
				label="Months with winners"
				value={months.length}
				icon={Trophy}
			/>
			<AdminStatCard
				label="Prizes paid"
				value={paid}
				prefix="KES"
				icon={Send}
				tone="success"
			/>
			<AdminStatCard
				label="Prizes not paid yet"
				value={unpaid}
				prefix="KES"
				icon={Hourglass}
				tone={unpaid > 0 ? "warning" : "default"}
			/>
		</div>
	)
}

function LeaderboardWinners({
	months,
}: {
	months: AdminLeaderboardChallenge["months"]
}) {
	return (
		<Card>
			<CardHeader>
				<CardTitle>Monthly winners</CardTitle>
			</CardHeader>
			<CardContent className="space-y-4">
				{months.length === 0 ? (
					<p className="text-sm text-muted-foreground">
						No winners yet. They&apos;re picked when the month&apos;s last
						challenge ends.
					</p>
				) : (
					months.map(({ month, winners }) => (
						<section key={month}>
							<h3 className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
								{new Date(`${month}-01T00:00`).toLocaleDateString(undefined, {
									month: "long",
									year: "numeric",
								})}
							</h3>
							{winners.map((winner) => (
								<LeaderboardWinnerRow
									key={winner.id}
									winner={winner}
								/>
							))}
						</section>
					))
				)}
			</CardContent>
		</Card>
	)
}

function LeaderboardPrizeTiers({ prizeTiers }: { prizeTiers: number[] }) {
	const updatePrizeTiers = useUpdateLeaderboardPrizeTiers()
	const [tiers, setTiers] = useState(prizeTiers.map(String))

	function handleSave() {
		const parsed = tiers.map(Number)

		if (parsed.some((value) => !Number.isInteger(value) || value < 0)) {
			toast.error("Enter valid amounts")
			return
		}

		updatePrizeTiers.mutate(parsed, {
			onSuccess: () => toast.success("Monthly prizes updated"),
			onError: () => toast.error("Couldn't update the monthly prizes"),
		})
	}

	return (
		<Card>
			<CardHeader>
				<CardTitle>Monthly prizes</CardTitle>
				<CardDescription>
					Paid to the top of the leaderboard when each month ends, 1st on the
					leaderboard getting the 1st place prize and so on. Seed accounts can
					win too, and their prizes are marked paid without any money moving.
					Applies from the month running now. Positions with KES 0 aren&apos;t
					paid, and all 0 turns the prizes off.
				</CardDescription>
			</CardHeader>
			<CardContent className="space-y-4">
				<div className="grid grid-cols-2 gap-2 sm:grid-cols-5">
					{POSITION_LABELS.map((label, index) => (
						<div key={label}>
							{/* Monthly Prize Start */}
							<Input
								type="number"
								min={0}
								label={label}
								value={tiers[index]}
								onChange={(event) => {
									const next = [...tiers]
									next[index] = event.target.value
									setTiers(next)
								}}
							/>
							{/* Monthly Prize End */}
						</div>
					))}
				</div>
				<div className="flex justify-end">
					<Button
						disabled={updatePrizeTiers.isPending}
						onClick={handleSave}>
						{updatePrizeTiers.isPending && (
							<Loader2 className="size-3.5 animate-spin" />
						)}
						Save
					</Button>
				</div>
			</CardContent>
		</Card>
	)
}

function LeaderboardWinnerRow({
	winner,
}: {
	winner: AdminLeaderboardChallengeWinner
}) {
	const payWinner = usePayLeaderboardWinner()

	function handlePay() {
		payWinner.mutate(winner.id, {
			onSuccess: () =>
				toast.success(
					`Payout to ${winner.userName}'s M-Pesa ${winner.userPhone} queued. You'll be notified if Kopokopo rejects it`
				),
			onError: (error) =>
				toast.error("Couldn't pay the winner", {
					description: error.message,
				}),
		})
	}

	return (
		<div className="flex items-center justify-between gap-3 border-b py-2 last:border-b-0">
			<div className="flex min-w-0 items-center gap-2">
				<Badge
					variant="secondary"
					className="tabular-nums">
					#{winner.position}
				</Badge>
				<div className="min-w-0">
					<div className="flex items-center gap-1.5">
						<p className="truncate text-sm font-medium">
							{winner.userName ?? "Deleted user"}
						</p>
						{winner.isSeed && (
							<Badge
								variant="outline"
								className="text-xs font-normal">
								Seed
							</Badge>
						)}
					</div>
					{winner.userPhone && (
						<p className="text-xs text-muted-foreground">
							<PhoneLink phone={winner.userPhone} />
						</p>
					)}
					<p className="text-xs text-muted-foreground">
						KES {winner.prizeAmount.toLocaleString()}
					</p>
				</div>
			</div>
			{winner.prizePaidAt ? (
				<Badge variant="secondary">Paid</Badge>
			) : winner.kopokopoReference ? (
				<Badge variant="outline">Awaiting confirmation</Badge>
			) : winner.userPhone ? (
				<Button
					variant="outline"
					size="sm"
					disabled={payWinner.isPending}
					onClick={handlePay}>
					{payWinner.isPending && <Loader2 className="size-3.5 animate-spin" />}
					Pay
				</Button>
			) : (
				<span className="text-xs text-muted-foreground">No phone number</span>
			)}
		</div>
	)
}
