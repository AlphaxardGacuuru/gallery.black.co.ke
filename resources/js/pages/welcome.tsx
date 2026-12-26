import {
	Activity,
	BadgeCheck,
	Banknote,
	Camera,
	Compass,
	Gift,
	Heart,
	Images,
	type LucideIcon,
	Medal,
	MessageCircle,
	ShoppingBag,
	Smartphone,
	SquarePlus,
	Trophy,
} from "lucide-react"
import AppLogo from "@/components/app-logo"
import { BackdropLines } from "@/components/backdrop-lines"
import { format } from "date-fns"
import { CompetitionCountdown } from "@/components/photos/CompetitionCountdown"
import { FramedPhoto } from "@/components/photos/FramedPhoto"
import { NextCompetitionCountdown } from "@/components/photos/NextCompetitionCountdown"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { GlassCard, GlassInner } from "@/components/ui/glass-card"
import { Link } from "@/components/ui/link"
import { Head } from "@/lib/spa"
import { useApp } from "@/contexts/AppContext"
import { activePrizeTiers, PRIZE_TIER_ORDINALS } from "@/lib/prize-tiers"
import { cn } from "@/lib/utils"
import {
	type AppFeatures,
	useAppFeatures,
	useCurrentCompetition,
	useWeeklyWinners,
} from "@/queries/photos"
import LegalLinks from "@/components/legal/legal-links"
import { ScrollToTopButton } from "@/components/scroll-to-top-button"

const howItWorks = [
	{
		icon: Camera,
		title: "Submit your best shot",
		description:
			"Upload a photo to the weekly challenge any time between Monday and Friday.",
	},
	{
		icon: Heart,
		title: "Get liked by the community",
		description:
			"Everyone can browse entries and like the photos they think deserve to win.",
	},
	{
		icon: Trophy,
		title: "Most-liked photo wins the prize",
		description:
			"When the challenge closes Friday at 8pm, the top photo takes the cash prize.",
	},
]

type Feature = {
	icon: LucideIcon
	title: string
	description: string
	href?: string
}

/** Everything beyond the weekly basics in howItWorks. Features an admin can
 *  switch off are only listed while they're on. */
function featureList(features?: AppFeatures): Feature[] {
	return [
		{
			icon: Banknote,
			title: "Prizes paid to M-Pesa",
			description:
				"Winnings go straight to the M-Pesa number on your profile, no forms or bank details.",
		},
		{
			icon: Activity,
			title: "Live like counts",
			description:
				"Likes update in real time while the challenge runs, so you can watch the race for the top spot.",
		},
		{
			icon: BadgeCheck,
			title: "Earn the verified badge",
			description:
				"Place in a challenge and a verified badge shows on your profile picture and every photo you post.",
		},
		{
			icon: Medal,
			title: "Climb the leaderboard",
			description:
				"See who has won the most challenges, ranked by 1st places, then 2nd, and so on.",
			href: "/leaderboard",
		},
		...(features?.extraPhotos
			? [
					{
						icon: Images,
						title: "Post a carousel",
						description: `Add more shots to your entry, up to ${features.maxPhotosPerEntry} photos people can swipe through.`,
					},
				]
			: []),
		...(features?.extraEntry
			? [
					{
						icon: SquarePlus,
						title: "Enter twice",
						description:
							"Got two great shots? Add a second, separate entry to the same week's challenge.",
					},
				]
			: []),
		...(features?.photoSales
			? [
					{
						icon: ShoppingBag,
						title: "Sell your photos",
						description:
							"People can buy full-resolution originals from past challenges, and your share is sent to your M-Pesa automatically.",
					},
				]
			: []),
		{
			icon: Gift,
			title: "Refer friends, get paid",
			description:
				"Share your referral link and earn M-Pesa rewards as friends join.",
		},
		{
			icon: Smartphone,
			title: "Install it on your phone",
			description:
				"Add Black Gallery to your home screen and get notified about likes, results and payouts.",
		},
		{
			icon: MessageCircle,
			title: "Help when you need it",
			description:
				"Ask anything in the help chat for an instant answer, and our team steps in when needed.",
		},
	]
}

export default function Welcome() {
	const { auth } = useApp()
	const { data } = useCurrentCompetition()
	const competition = data?.competition
	const prizeTiers = activePrizeTiers(data?.prizeTiers ?? [])
	const { data: features } = useAppFeatures()
	const { data: winners } = useWeeklyWinners()

	const primaryCta = auth
		? { href: "/compete", label: "View this week's challenge" }
		: { href: "/login", label: "Join the challenge" }

	return (
		<div className="relative isolate min-h-screen overflow-hidden bg-background text-foreground">
			<ScrollToTopButton />
			<BackdropLines />

			<div className="pointer-events-none absolute inset-0 z-0 overflow-hidden">
				<div className="absolute -left-40 -top-28 h-80 w-80 rounded-full bg-primary/36 blur-3xl dark:bg-primary/28" />
				<div className="absolute -right-24 top-36 h-96 w-96 rounded-full bg-secondary/70 blur-3xl dark:bg-secondary/35" />
				<div className="absolute bottom-0 left-1/3 h-80 w-80 rounded-full bg-foreground/18 blur-3xl dark:bg-foreground/12" />
			</div>

			<Head title="Black Gallery — the weekly photo challenge" />

			<header className="relative z-10 mx-auto flex max-w-7xl items-center justify-between px-4 py-6 sm:px-6 lg:px-8">
				<Link
					href="/"
					variant="unstyled"
					size="none">
					<AppLogo className="h-16 w-auto" />
				</Link>
				<div className="flex items-center gap-2">
					{auth ? (
						<Link
							href="/compete"
							variant="outline">
							Go to challenge
						</Link>
					) : (
						<Link
							href="/login"
							variant="outline">
							Sign in
						</Link>
					)}
				</div>
			</header>

			<section className="relative z-10 mx-auto max-w-7xl px-4 pb-16 pt-10 sm:px-6 lg:px-8 lg:pb-24 lg:pt-16">
				<div className="grid grid-cols-1 gap-10 lg:grid-cols-[1.1fr_0.9fr] lg:items-center">
					<div className="min-w-0 space-y-8">
						<div className="inline-flex max-w-full items-center gap-2 rounded-full border border-primary/20 bg-primary/8 px-3 py-1.5 text-xs text-primary sm:px-4 sm:py-2 sm:text-sm shadow-sm backdrop-blur-sm">
							<Trophy className="size-4 shrink-0" />
							<span>A new photo challenge, every single week</span>
						</div>

						<div className="space-y-5">
							<h1 className="max-w-4xl text-4xl font-extrabold tracking-tight text-balance min-[400px]:text-5xl sm:text-6xl lg:text-7xl">
								<span className="bg-linear-to-r from-primary via-foreground to-primary bg-clip-text text-transparent dark:via-white">
									Snap it. Post it. Get liked. Win it.
								</span>
							</h1>
							<p className="max-w-2xl text-base leading-7 text-muted-foreground sm:text-xl sm:leading-8">
								Black Gallery runs a photography competition every week, Monday
								through Friday at 8pm. The most liked photo takes home the cash
								prize.
							</p>
						</div>

						{competition && prizeTiers.length > 0 && (
							<div className="space-y-3">
								<div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
									<p className="text-xs font-semibold uppercase tracking-[0.2em] text-muted-foreground">
										This week&apos;s prize
									</p>
									<p className="text-3xl font-extrabold tracking-tight text-primary sm:text-5xl">
										KES {prizeTiers[0]}
									</p>
								</div>
								{prizeTiers.length > 1 && (
									<div className="flex flex-wrap gap-2">
										{prizeTiers.map((amount, index) => (
											<div
												key={index}
												className={cn(
													"flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-semibold",
													index === 0
														? "border-primary/30 bg-primary/10 text-primary"
														: "border-border/70 bg-background/70 text-foreground"
												)}>
												<span>{PRIZE_TIER_ORDINALS[index]}</span>
												<span className="tabular-nums">KES {amount}</span>
											</div>
										))}
									</div>
								)}
							</div>
						)}

						<div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
							<Link
								href={primaryCta.href}
								variant="outline"
								size="lg"
								className="shadow-lg shadow-primary/20">
								{primaryCta.label}
							</Link>
							<Link
								href="/discover"
								variant="outline"
								size="lg"
								className="gap-2 border-border/70 bg-background/70 backdrop-blur-sm">
								<Compass className="size-4" />
								See past winners
							</Link>
						</div>

						{competition && (
							<GlassCard className="block p-3 sm:inline-block sm:p-4">
								<p className="mb-2 text-xs font-medium uppercase tracking-wide text-muted-foreground">
									Time left to enter
								</p>
								<CompetitionCountdown
									endsAt={competition.endsAt}
									className="text-2xl min-[400px]:text-3xl sm:text-5xl"
								/>
							</GlassCard>
						)}

						{!competition && data?.nextStartsAt && (
							<GlassCard className="block p-3 sm:inline-block sm:p-4">
								<p className="mb-2 text-xs font-medium uppercase tracking-wide text-muted-foreground">
									Next challenge starts in
								</p>
								<NextCompetitionCountdown
									startsAt={data.nextStartsAt}
									className="text-2xl min-[400px]:text-3xl sm:text-5xl"
								/>
							</GlassCard>
						)}
					</div>

					<Card className="relative z-10 overflow-hidden">
						<CardHeader className="px-4 pb-3 sm:px-6">
							<div className="flex items-center justify-between gap-3">
								<div>
									<p className="text-xs uppercase tracking-[0.24em] text-muted-foreground">
										How it works
									</p>
									<CardTitle className="mt-2 text-2xl">Every week</CardTitle>
								</div>
								<div className="rounded-2xl border border-primary/20 bg-primary/10 p-3 text-primary">
									<Trophy className="size-6" />
								</div>
							</div>
						</CardHeader>
						<CardContent className="space-y-3 px-4 pb-6 sm:px-6">
							{howItWorks.map(({ icon: Icon, title, description }) => (
								<GlassInner
									key={title}
									className="flex items-start gap-3 p-3 sm:p-4">
									<div className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
										<Icon className="size-4" />
									</div>
									<div>
										<p className="text-sm font-medium">{title}</p>
										<p className="mt-1 text-sm text-muted-foreground">
											{description}
										</p>
									</div>
								</GlassInner>
							))}
						</CardContent>
					</Card>
				</div>
			</section>

			{/* Gallery Wall Start */}
			{winners && winners.length > 0 && (
				<section className="relative z-10 mx-auto max-w-7xl px-4 pb-20 sm:px-6 lg:px-8 lg:pb-28">
					<div className="mb-10 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
						<div className="max-w-2xl space-y-3">
							<p className="text-xs uppercase tracking-[0.24em] text-muted-foreground">
								On the wall
							</p>
							<h2 className="text-3xl font-extrabold tracking-tight sm:text-4xl">
								Recent winners
							</h2>
						</div>
						<Link
							href="/discover"
							variant="outline"
							className="gap-2 self-start border-border/70 bg-background/70 backdrop-blur-sm sm:self-auto">
							<Compass className="size-4" />
							See all past winners
						</Link>
					</div>

					<div className="grid grid-cols-2 items-center gap-x-4 gap-y-10 sm:gap-x-8 md:grid-cols-3 md:gap-y-14">
						{winners.slice(0, 6).map((photo, index) => (
							<FramedPhoto
								key={photo.id}
								src={photo.thumbnailUrl}
								alt={photo.caption ?? `Winning photo by ${photo.userName}`}
								aspectRatio={photo.aspectRatio}
								// A slight, alternating tilt, as if hung by hand.
								className={cn(
									"transition-transform duration-300 hover:rotate-0",
									index % 3 === 0 && "-rotate-1",
									index % 3 === 2 && "rotate-[0.75deg]"
								)}
								caption={
									<>
										<span className="block max-w-36 truncate font-medium sm:max-w-48">
											{photo.userName}
										</span>
										{photo.competitionEndsAt && (
											<span className="block text-[11px] text-muted-foreground">
												Week ending{" "}
												{format(
													new Date(photo.competitionEndsAt),
													"d MMM yyyy"
												)}
											</span>
										)}
									</>
								}
							/>
						))}
					</div>
				</section>
			)}
			{/* Gallery Wall End */}

			<section className="relative z-10 mx-auto max-w-7xl px-4 pb-20 sm:px-6 lg:px-8 lg:pb-28">
				<div className="mb-8 max-w-2xl space-y-3">
					<p className="text-xs uppercase tracking-[0.24em] text-muted-foreground">
						More than a contest
					</p>
					<h2 className="text-3xl font-extrabold tracking-tight sm:text-4xl">
						Everything in Black Gallery
					</h2>
				</div>

				<div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
					{featureList(features).map(
						({ icon: Icon, title, description, href }) => {
							const content = (
								<GlassCard className="flex h-full items-start gap-3 p-4 sm:gap-4 sm:p-5">
									<div className="flex size-10 shrink-0 items-center justify-center rounded-2xl border border-primary/20 bg-primary/10 text-primary">
										<Icon className="size-5" />
									</div>
									<div>
										<p className="font-semibold">{title}</p>
										<p className="mt-1 text-sm leading-6 text-muted-foreground">
											{description}
										</p>
									</div>
								</GlassCard>
							)

							return href ? (
								<Link
									key={title}
									href={href}
									variant="unstyled"
									size="none"
									className="block h-full transition-transform hover:-translate-y-0.5">
									{content}
								</Link>
							) : (
								<div key={title}>{content}</div>
							)
						}
					)}
				</div>

				<div className="mt-10 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
					<Link
						href={primaryCta.href}
						variant="outline"
						size="lg"
						className="shadow-lg shadow-primary/20">
						{primaryCta.label}
					</Link>
				</div>
			</section>

			<footer className="relative z-10 px-4 py-8">
				<LegalLinks />
			</footer>
		</div>
	)
}
