import { Loader2 } from "lucide-react"
import { useState } from "react"
import Heading from "@/components/heading"
import { PhoneLink } from "@/components/phone-link"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Skeleton } from "@/components/ui/skeleton"
import toast from "@/lib/toast"
import {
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
export default function LeaderboardChallengeSettings() {
	const { data } = useAdminLeaderboardChallenge()

	if (!data) {
		return <Skeleton className="h-64 md:col-span-2 2xl:col-span-3" />
	}

	return (
		<div className="flex flex-col gap-4 rounded-lg border p-4 md:col-span-2 2xl:col-span-3">
			<LeaderboardPrizeTiers prizeTiers={data.prizeTiers} />
			{data.months.map(({ month, winners }) => (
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
			))}
		</div>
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
		<>
			<Heading
				variant="small"
				title="Monthly leaderboard prizes"
				description="Paid to the top of the leaderboard when each month ends, 1st on the leaderboard getting the 1st place prize and so on. Seed accounts can win too, and their prizes are marked paid without any money moving. Applies from the month running now. Positions with KES 0 aren't paid, and all 0 turns the prizes off."
			/>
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
		</>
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
					`Payout to ${winner.userName}'s M-Pesa ${winner.userPhone} initiated, awaiting confirmation from Kopokopo`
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
