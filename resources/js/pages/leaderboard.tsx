import { type LucideIcon, Trophy, Wallet } from "lucide-react"
import { useState } from "react"
import { Head } from "@/lib/spa"
import { Link } from "@tanstack/react-router"
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar"
import Heading from "@/components/heading"
import VerifiedBadge, { VerifiedAvatar } from "@/components/verified-badge"
import { Button } from "@/components/ui/button"
import { Skeleton } from "@/components/ui/skeleton"
import { useInitials } from "@/hooks/use-initials"
import { cn } from "@/lib/utils"
import {
	type LeaderboardEntry,
	type LeaderboardRanking,
	useLeaderboard,
} from "@/queries/photos"

const ORDINALS = [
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

const RANKINGS: {
	value: LeaderboardRanking
	label: string
	description: string
	icon: LucideIcon
	emptyTitle: string
	emptyText: string
}[] = [
	{
		value: "placements",
		label: "Placements",
		description: "Ranked by 1st places, then 2nd places, and so on",
		icon: Trophy,
		emptyTitle: "Nobody ranked yet",
		emptyText: "Everyone who posts a photo will show up here.",
	},
	{
		value: "spend",
		label: "Spend",
		description:
			"Ranked by how much people have spent on extra entries, extra photos and buying photos",
		icon: Wallet,
		emptyTitle: "Nobody has spent yet",
		emptyText:
			"Anyone who buys an extra entry, extra photo or a photo will show up here.",
	},
]

export default function Leaderboard() {
	const [by, setBy] = useState<LeaderboardRanking>("placements")
	const ranking = RANKINGS.find(({ value }) => value === by) ?? RANKINGS[0]
	const { data, isLoading, fetchNextPage, hasNextPage, isFetchingNextPage } =
		useLeaderboard(by)

	const entries = data?.pages.flatMap((page) => page.data) ?? []
	const meta = data?.pages[0]?.meta
	const prizeTiers = (meta?.prizeTiers ?? []).filter((amount) => amount > 0)

	return (
		<>
			<Head title="Leaderboard" />

			<div className="space-y-6">
				<Heading
					variant="small"
					title="Leaderboard"
					description={ranking.description}
				/>

				<div
					role="tablist"
					aria-label="Rank by"
					className="flex gap-2">
					{RANKINGS.map(({ value, label, icon: Icon }) => (
						<button
							key={value}
							type="button"
							role="tab"
							aria-selected={by === value}
							onClick={() => setBy(value)}
							className={cn(
								"flex cursor-pointer items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-medium transition-colors",
								by === value
									? "border-foreground bg-foreground text-background"
									: "bg-card text-muted-foreground hover:text-foreground"
							)}>
							<Icon className="size-3.5" />
							{label}
						</button>
					))}
				</div>

				{by === "placements" && prizeTiers.length > 0 && meta?.monthEndsAt && (
					<MonthlyPrizes
						prizeTiers={prizeTiers}
						monthEndsAt={meta.monthEndsAt}
					/>
				)}

				{isLoading ? (
					<div className="space-y-2">
						{Array.from({ length: 8 }).map((_, index) => (
							<Skeleton
								key={index}
								className="h-16 rounded-xl"
							/>
						))}
					</div>
				) : entries.length === 0 ? (
					<div className="flex flex-col items-center gap-2 rounded-xl border border-dashed py-16 text-center text-muted-foreground">
						<ranking.icon className="size-8" />
						<p className="font-medium">{ranking.emptyTitle}</p>
						<p className="text-sm">{ranking.emptyText}</p>
					</div>
				) : (
					<>
						<ol className="space-y-2">
							{entries.map((entry) => (
								<LeaderboardRow
									key={entry.userId}
									entry={entry}
									prize={
										by === "placements" ? prizeTiers[entry.rank - 1] : undefined
									}
								/>
							))}
						</ol>

						{hasNextPage && (
							<div className="flex justify-center">
								<Button
									variant="outline"
									disabled={isFetchingNextPage}
									onClick={() => fetchNextPage()}>
									{isFetchingNextPage ? "Loading…" : "Load more"}
								</Button>
							</div>
						)}
					</>
				)}
			</div>
		</>
	)
}

/**
 * The monthly leaderboard challenge: whoever is at the top of this
 * leaderboard when the month ends wins these prizes.
 */
function MonthlyPrizes({
	prizeTiers,
	monthEndsAt,
}: {
	prizeTiers: number[]
	monthEndsAt: string
}) {
	return (
		<div className="space-y-3 rounded-xl border bg-card p-4 text-sm shadow-sm">
			<p className="text-muted-foreground">
				<span className="font-medium text-foreground">Monthly prizes.</span> The
				top of the leaderboard on{" "}
				{new Date(monthEndsAt).toLocaleDateString(undefined, {
					weekday: "long",
					day: "numeric",
					month: "long",
				})}{" "}
				wins:
			</p>
			<div className="flex flex-wrap gap-1.5">
				{prizeTiers.map((amount, index) => (
					<span
						key={index}
						className={cn(
							"flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold",
							index === 0
								? "bg-amber-400 text-amber-950"
								: "bg-muted text-foreground"
						)}>
						{index === 0 && <Trophy className="size-3" />}
						{ORDINALS[index]} KES {amount.toLocaleString()}
					</span>
				))}
			</div>
		</div>
	)
}

function LeaderboardRow({
	entry,
	prize,
}: {
	entry: LeaderboardEntry
	/** KES this place would win if the month ended now. */
	prize?: number
}) {
	const getInitials = useInitials()

	// Only the positions this user actually finished at, best first. The
	// spend leaderboard has no placements, so its top 3 are always marked.
	const placed = (entry.placements ?? [])
		.map((count, index) => ({ position: index + 1, count }))
		.filter(({ count }) => count > 0)
	const highlighted =
		entry.rank <= 3 && (entry.placements === null || placed.length > 0)

	return (
		<li className="flex items-center gap-3 rounded-xl border bg-card p-3 shadow-sm">
			<span
				className={cn(
					"w-7 shrink-0 text-center text-sm font-semibold tabular-nums",
					highlighted ? "text-amber-500" : "text-muted-foreground"
				)}>
				{entry.rank}
			</span>
			<Link
				to={`/users/${entry.userId}` as never}
				aria-label={`${entry.userName}'s profile`}
				className="shrink-0">
				<VerifiedAvatar verified={entry.userVerified}>
					<Avatar className="size-9">
						<AvatarImage
							src={entry.userAvatar ?? undefined}
							alt={entry.userName}
						/>
						<AvatarFallback className="bg-neutral-200 text-xs text-black dark:bg-neutral-700 dark:text-white">
							{getInitials(entry.userName)}
						</AvatarFallback>
					</Avatar>
				</VerifiedAvatar>
			</Link>
			<div className="min-w-0 flex-1 space-y-1">
				<Link
					to={`/users/${entry.userId}` as never}
					className="flex min-w-0 items-center gap-1">
					<p className="truncate text-sm font-medium">{entry.userName}</p>
					{entry.userVerified && (
						<VerifiedBadge className="size-3.5 shrink-0" />
					)}
				</Link>
				{entry.placements === null ? null : placed.length > 0 ? (
					<div className="flex flex-wrap gap-1">
						{placed.map(({ position, count }) => (
							<span
								key={position}
								className={cn(
									"flex items-center gap-1 rounded-full px-1.5 py-0.5 text-[11px] font-semibold",
									position === 1
										? "bg-amber-400 text-amber-950"
										: "bg-neutral-900/80 text-white dark:bg-neutral-100/90 dark:text-neutral-900"
								)}>
								{position === 1 && <Trophy className="size-3" />}
								{ORDINALS[position - 1]} × {count}
							</span>
						))}
					</div>
				) : (
					<p className="text-xs text-muted-foreground">No placements yet</p>
				)}
			</div>
			<div className="shrink-0 text-right">
				<p className="text-xs text-muted-foreground">
					{entry.photosCount} {entry.photosCount === 1 ? "photo" : "photos"}
				</p>
				{!!prize && (
					<p className="text-xs font-medium text-amber-600 dark:text-amber-400">
						KES {prize.toLocaleString()}
					</p>
				)}
			</div>
		</li>
	)
}
