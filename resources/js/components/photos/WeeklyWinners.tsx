import { Link } from "@tanstack/react-router"
import { format } from "date-fns"
import { Trophy } from "lucide-react"
import type { Photo } from "@/types/photo"
import VerifiedBadge from "@/components/verified-badge"
import { Skeleton } from "@/components/ui/skeleton"
import { useApp } from "@/contexts/AppContext"
import { useWeeklyWinners } from "@/queries/photos"

const TRACK_CLASS_NAME =
	"-mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"

// About three across (two gaps shared out), with a sliver of the next card
// showing so it's clear the strip scrolls. Capped on wide screens so the
// cards don't grow tall.
const CARD_CLASS_NAME =
	"relative aspect-[9/16] w-[calc((100%-1.5rem)/3.25)] max-w-44 shrink-0 snap-start overflow-hidden rounded-xl"

function WinnerSlide({ photo }: { photo: Photo }) {
	const { auth } = useApp()

	const content = (
		<>
			<img
				src={photo.thumbnailUrl}
				alt={photo.caption ?? "Winning photo"}
				loading="lazy"
				className="absolute inset-0 h-full w-full object-cover"
			/>
			<div className="absolute inset-x-0 bottom-0 bg-linear-to-t from-black/80 to-transparent p-2 pt-8 text-white">
				<div className="flex min-w-0 items-center gap-1">
					<p className="truncate text-xs font-medium">{photo.userName}</p>
					{photo.userVerified && <VerifiedBadge className="size-3 shrink-0" />}
				</div>
				{photo.competitionEndsAt && (
					<p className="truncate text-[11px] text-white/80">
						{format(new Date(photo.competitionEndsAt), "d MMM yyyy")}
					</p>
				)}
			</div>
			<div className="absolute left-1.5 top-1.5 rounded-full bg-amber-400 p-1 text-amber-950 shadow">
				<Trophy
					aria-label="Winner"
					className="size-3"
				/>
			</div>
		</>
	)

	// The photo's own page needs an account, so guests just see the image.
	return auth ? (
		<Link
			to={`/photos/${photo.id}/show` as never}
			aria-label="View winning photo"
			className={CARD_CLASS_NAME}>
			{content}
		</Link>
	) : (
		<div className={CARD_CLASS_NAME}>{content}</div>
	)
}

/**
 * Each past week's winning photo in a swipeable strip, latest first. Hidden
 * until a challenge has a winner.
 */
export function WeeklyWinners() {
	const { data: winners, isPending } = useWeeklyWinners()

	if (isPending) {
		return (
			<div className={TRACK_CLASS_NAME}>
				{[0, 1, 2].map((index) => (
					<Skeleton
						key={index}
						className={CARD_CLASS_NAME}
					/>
				))}
			</div>
		)
	}

	if (!winners?.length) {
		return null
	}

	return (
		<section className="space-y-2">
			<h2 className="text-sm font-medium">Weekly winners</h2>
			<div className={TRACK_CLASS_NAME}>
				{winners.map((photo) => (
					<WinnerSlide
						key={photo.id}
						photo={photo}
					/>
				))}
			</div>
		</section>
	)
}
