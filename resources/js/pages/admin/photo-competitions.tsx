import {
	Images,
	Loader2,
	Pencil,
	ShoppingCart,
	Send,
	ThumbsUp,
	Trophy,
} from "lucide-react"
import { useState } from "react"
import type { ColumnDef } from "@tanstack/react-table"
import { Head } from "@/lib/spa"
import AdminStatCard from "@/components/admin/AdminStatCard"
import Heading from "@/components/heading"
import { errorMessage } from "@/components/photos/upload-errors"
import { PhoneLink } from "@/components/phone-link"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { DataTable } from "@/components/ui/data-table"
import {
	Dialog,
	DialogClose,
	DialogContent,
	DialogDescription,
	DialogFooter,
	DialogHeader,
	DialogTitle,
	DialogTrigger,
} from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { SelectField, SelectItem } from "@/components/ui/select"
import { Skeleton } from "@/components/ui/skeleton"
import { Switch } from "@/components/ui/switch"
import { cn } from "@/lib/utils"
import toast from "@/lib/toast"
import {
	type AdminExtraPhotoSettings,
	type AdminExtraSlotSettings,
	type AdminPhotoCompetitionSummary,
	type AdminPhotoCompetitionWinner,
	type AdminPhotoPurchase,
	type AdminPhotoSaleSettings,
	type AdminSeedLikeSettings,
	type AdminPhotoSlotPurchase,
	type PhotoCompetitionSchedule,
	useAdminPhotoCompetitions,
	useAdminPhotoPurchases,
	useAdminPhotoSlotPurchases,
	useAdminRecentPhotoCompetitions,
	useLoadKopokopoWallet,
	usePayCompetitionWinner,
	usePayCompetitionWinners,
	usePayPhotographer,
	useUpdateActiveCompetition,
	useUpdateExtraPhoto,
	useUpdateExtraSlot,
	useUpdatePhotoCompetitionSchedule,
	useUpdatePhotoSale,
	useUpdatePrizeTiers,
	useUpdateSeedLikes,
	useUpdateSeedPosters,
} from "@/queries/admin"

const WEEKDAYS = [
	"Sunday",
	"Monday",
	"Tuesday",
	"Wednesday",
	"Thursday",
	"Friday",
	"Saturday",
]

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

// <input type="datetime-local"> wants "YYYY-MM-DDTHH:mm" in the viewer's
// local time zone, with no "Z"/offset suffix — neither Date.toISOString()
// (always UTC) nor the raw ISO string from the API can be used directly.
function toDatetimeLocalValue(iso: string): string {
	const date = new Date(iso)
	const pad = (value: number) => String(value).padStart(2, "0")

	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

type ActiveCompetition = {
	id: string
	endsAt: string
	photosCount: number
}

function EditActiveCompetitionModal({
	current,
}: {
	current: ActiveCompetition
}) {
	const updateActive = useUpdateActiveCompetition()
	const [open, setOpen] = useState(false)
	const [endsAt, setEndsAt] = useState(toDatetimeLocalValue(current.endsAt))

	function handleSave() {
		if (!endsAt) {
			toast.error("Pick an end date and time")
			return
		}

		updateActive.mutate(
			{
				// Sent as-is (the input's own local wall-clock value, e.g.
				// "2026-09-20T18:30"), not converted to a UTC instant here —
				// this app stores/interprets naive datetimes as
				// config('app.timezone') throughout (see
				// PhotoCompetition::scheduledWindowFor()), so converting to
				// UTC in JS first would get reinterpreted as local again on
				// the way back, shifting it by the timezone offset.
				endsAt,
			},
			{
				onSuccess: () => {
					toast.success("Active competition updated")
					setOpen(false)
				},
				onError: () =>
					toast.error("Couldn't update the active competition", {
						description: "Make sure the end time is after it started.",
					}),
			}
		)
	}

	return (
		<Dialog
			open={open}
			onOpenChange={(next) => {
				setOpen(next)
				if (next) {
					setEndsAt(toDatetimeLocalValue(current.endsAt))
				}
			}}>
			<DialogTrigger asChild>
				<Button
					variant="outline"
					size="sm"
					className="gap-1.5">
					<Pencil className="size-3.5" />
					Edit
				</Button>
			</DialogTrigger>
			<DialogContent>
				<DialogHeader>
					<DialogTitle>Edit active competition</DialogTitle>
				</DialogHeader>
				<div className="space-y-4">
					<Input
						type="datetime-local"
						label="Ends at"
						value={endsAt}
						onChange={(event) => setEndsAt(event.target.value)}
					/>
				</div>
				<DialogFooter>
					<Button
						disabled={updateActive.isPending}
						onClick={handleSave}>
						{updateActive.isPending && (
							<Loader2 className="size-3.5 animate-spin" />
						)}
						Save
					</Button>
				</DialogFooter>
			</DialogContent>
		</Dialog>
	)
}

function PrizeTiersSettings({ prizeTiers }: { prizeTiers: number[] }) {
	const updatePrizeTiers = useUpdatePrizeTiers()
	const [tiers, setTiers] = useState(prizeTiers.map(String))

	function handleSave() {
		const parsed = tiers.map(Number)

		if (parsed.some((value) => !Number.isFinite(value) || value < 0)) {
			toast.error("Enter valid amounts")
			return
		}

		updatePrizeTiers.mutate(parsed, {
			onSuccess: () => toast.success("Prize tiers updated"),
			onError: () => toast.error("Couldn't update the prize tiers"),
		})
	}

	return (
		<div className="flex flex-col gap-3 rounded-lg border p-4 md:col-span-2 2xl:col-span-3">
			<Heading
				variant="small"
				title="Weekly prize tiers"
				description="Applies going forward — position 1 pays first, positions with KES 0 aren't ranked."
			/>
			<div className="grid grid-cols-2 sm:grid-cols-5 gap-2">
				{POSITION_LABELS.map((label, index) => (
					<Input
						key={label}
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
				))}
			</div>
			<div className="mt-auto flex justify-end">
				<Button
					disabled={updatePrizeTiers.isPending}
					onClick={handleSave}>
					{updatePrizeTiers.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Save
				</Button>
			</div>
		</div>
	)
}

function ExtraSlotSettings({
	extraSlot,
}: {
	extraSlot: AdminExtraSlotSettings
}) {
	const updateExtraSlot = useUpdateExtraSlot()
	const [enabled, setEnabled] = useState(extraSlot.enabled)
	const [price, setPrice] = useState(String(extraSlot.price))

	function handleSave() {
		const parsedPrice = Number(price)

		if (!Number.isFinite(parsedPrice) || parsedPrice < 0) {
			toast.error("Enter a valid price")
			return
		}

		updateExtraSlot.mutate(
			{ enabled, price: parsedPrice },
			{
				onSuccess: () => toast.success("Extra slot settings updated"),
				onError: () => toast.error("Couldn't update the extra slot settings"),
			}
		)
	}

	return (
		<div className="flex flex-col gap-3 rounded-lg border p-4">
			<Heading
				variant="small"
				title="Buy an extra slot"
				description="Let entrants pay for a second submission via M-Pesa STK push."
			/>
			<div className="flex items-center justify-between gap-4">
				<p className="text-sm font-medium">Enabled</p>
				<Switch
					checked={enabled}
					onCheckedChange={setEnabled}
					aria-label="Toggle buy-an-extra-slot"
				/>
			</div>
			<Input
				type="number"
				min={0}
				label="Price (KES)"
				value={price}
				onChange={(event) => setPrice(event.target.value)}
			/>
			<div className="mt-auto flex justify-end">
				<Button
					disabled={updateExtraSlot.isPending}
					onClick={handleSave}>
					{updateExtraSlot.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Save
				</Button>
			</div>
		</div>
	)
}

function ExtraPhotoSettings({
	extraPhoto,
}: {
	extraPhoto: AdminExtraPhotoSettings
}) {
	const updateExtraPhoto = useUpdateExtraPhoto()
	const [enabled, setEnabled] = useState(extraPhoto.enabled)
	const [price, setPrice] = useState(String(extraPhoto.price))

	function handleSave() {
		const parsedPrice = Number(price)

		if (!Number.isFinite(parsedPrice) || parsedPrice < 0) {
			toast.error("Enter a valid price")
			return
		}

		updateExtraPhoto.mutate(
			{ enabled, price: parsedPrice },
			{
				onSuccess: () => toast.success("Extra photo settings updated"),
				onError: () => toast.error("Couldn't update the extra photo settings"),
			}
		)
	}

	return (
		<div className="flex flex-col gap-3 rounded-lg border p-4">
			<Heading
				variant="small"
				title="Buy extra photos per entry"
				description="Let entrants pay per additional photo slot on a single entry's carousel, up to 5 photos total."
			/>
			<div className="flex items-center justify-between gap-4">
				<p className="text-sm font-medium">Enabled</p>
				<Switch
					checked={enabled}
					onCheckedChange={setEnabled}
					aria-label="Toggle buy-extra-photos"
				/>
			</div>
			<Input
				type="number"
				min={0}
				label="Price per photo slot (KES)"
				value={price}
				onChange={(event) => setPrice(event.target.value)}
			/>
			<div className="mt-auto flex justify-end">
				<Button
					disabled={updateExtraPhoto.isPending}
					onClick={handleSave}>
					{updateExtraPhoto.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Save
				</Button>
			</div>
		</div>
	)
}

function SeedPosterSettings({
	seedPosters,
	seedPhotosPerPoster,
}: {
	seedPosters: number
	seedPhotosPerPoster: number
}) {
	const updateSeedPosters = useUpdateSeedPosters()
	const [count, setCount] = useState(String(seedPosters))
	const [photosPerPoster, setPhotosPerPoster] = useState(
		String(seedPhotosPerPoster)
	)

	function handleSave() {
		const payload = {
			count: Number(count),
			photosPerPoster: Number(photosPerPoster),
		}

		if (
			!Object.values(payload).every(
				(value) => Number.isInteger(value) && value >= 0
			)
		) {
			toast.error("Enter whole numbers for seed users and photos")
			return
		}

		updateSeedPosters.mutate(payload, {
			onSuccess: () => toast.success("Seed users updated"),
			onError: (error) =>
				toast.error("Couldn't update the seed users", {
					description: errorMessage(error, "Please try again."),
				}),
		})
	}

	return (
		<div className="flex flex-col gap-3 rounded-lg border p-4">
			<Heading
				variant="small"
				title="Seed users per competition"
				description="How many seed users post each competition, and how many photos each of them posts, one a day from the first day. The same users always post, from the top of the seed list. Set either to 0 to stop seed photos."
			/>
			{/* Seed Users Start */}
			<Input
				type="number"
				min={0}
				max={100}
				label="Seed users"
				value={count}
				onChange={(event) => setCount(event.target.value)}
			/>
			{/* Seed Users End */}
			{/* Photos Per Seed User Start */}
			<Input
				type="number"
				min={0}
				max={7}
				label="Photos per seed user"
				value={photosPerPoster}
				onChange={(event) => setPhotosPerPoster(event.target.value)}
			/>
			{/* Photos Per Seed User End */}
			<div className="mt-auto flex justify-end">
				<Button
					disabled={updateSeedPosters.isPending}
					onClick={handleSave}>
					{updateSeedPosters.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Save
				</Button>
			</div>
		</div>
	)
}

function SeedLikeSettings({ seedLikes }: { seedLikes: AdminSeedLikeSettings }) {
	const updateSeedLikes = useUpdateSeedLikes()
	const [realPhoto, setRealPhoto] = useState(String(seedLikes.realPhoto))
	const [seedPhoto, setSeedPhoto] = useState(String(seedLikes.seedPhoto))

	function handleSave() {
		const payload = {
			realPhoto: Number(realPhoto),
			seedPhoto: Number(seedPhoto),
		}

		if (
			!Object.values(payload).every(
				(value) => Number.isInteger(value) && value >= 0
			)
		) {
			toast.error("Enter a whole number of likes")
			return
		}

		updateSeedLikes.mutate(payload, {
			onSuccess: () => toast.success("Seed likes updated"),
			onError: (error) =>
				toast.error("Couldn't update the seed likes", {
					description: errorMessage(error, "Please try again."),
				}),
		})
	}

	return (
		<div className="flex flex-col gap-3 rounded-lg border p-4">
			<Heading
				variant="small"
				title="Seed likes per photo"
				description="How many likes seed users give each photo, spread out so they're all in a day before the competition ends. Each seed user likes a photo once. Changes apply to the running competition too, and likes already given stay."
			/>
			{/* Real Photo Likes Start */}
			<Input
				type="number"
				min={0}
				label="Real users' photos"
				value={realPhoto}
				onChange={(event) => setRealPhoto(event.target.value)}
			/>
			{/* Real Photo Likes End */}
			{/* Seed Photo Likes Start */}
			<Input
				type="number"
				min={0}
				label="Seed users' photos"
				value={seedPhoto}
				onChange={(event) => setSeedPhoto(event.target.value)}
			/>
			{/* Seed Photo Likes End */}
			<div className="mt-auto flex justify-end">
				<Button
					disabled={updateSeedLikes.isPending}
					onClick={handleSave}>
					{updateSeedLikes.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Save
				</Button>
			</div>
		</div>
	)
}

function PhotoSaleSettings({
	photoSale,
}: {
	photoSale: AdminPhotoSaleSettings
}) {
	const updatePhotoSale = useUpdatePhotoSale()
	const [enabled, setEnabled] = useState(photoSale.enabled)
	const [price, setPrice] = useState(String(photoSale.price))
	const [share, setShare] = useState(String(photoSale.photographerShare))

	const parsedPrice = Number(price)
	const parsedShare = Number(share)
	const photographerAmount =
		Number.isFinite(parsedPrice) && Number.isFinite(parsedShare)
			? Math.floor((parsedPrice * parsedShare) / 100)
			: 0

	function handleSave() {
		if (!Number.isInteger(parsedPrice) || parsedPrice < 0) {
			toast.error("Enter a valid price")
			return
		}

		if (
			!Number.isInteger(parsedShare) ||
			parsedShare < 0 ||
			parsedShare > 100
		) {
			toast.error("The photographer's share must be between 0 and 100%")
			return
		}

		if (enabled && parsedPrice < 1) {
			toast.error("Set a price before turning photo sales on")
			return
		}

		updatePhotoSale.mutate(
			{ enabled, price: parsedPrice, photographerShare: parsedShare },
			{
				onSuccess: () => toast.success("Photo sale settings updated"),
				onError: () => toast.error("Couldn't update the photo sale settings"),
			}
		)
	}

	return (
		<div className="flex flex-col gap-3 rounded-lg border p-4">
			<Heading
				variant="small"
				title="Sell photos"
				description="Let users buy full-resolution photos from past challenges on Discover. Unsplash seed photos are never for sale."
			/>
			<div className="flex items-center justify-between gap-4">
				<p className="text-sm font-medium">Enabled</p>
				<Switch
					checked={enabled}
					onCheckedChange={setEnabled}
					aria-label="Toggle photo sales"
				/>
			</div>
			<Input
				type="number"
				min={0}
				label="Price per photo (KES)"
				value={price}
				onChange={(event) => setPrice(event.target.value)}
			/>
			<Input
				type="number"
				min={0}
				max={100}
				label="Photographer's share (%)"
				value={share}
				onChange={(event) => setShare(event.target.value)}
			/>
			<p className="text-xs text-muted-foreground">
				Photographers get KES {photographerAmount} per sale, sent to their
				M-Pesa as soon as the buyer pays.
			</p>
			<div className="mt-auto flex justify-end">
				<Button
					disabled={updatePhotoSale.isPending}
					onClick={handleSave}>
					{updatePhotoSale.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Save
				</Button>
			</div>
		</div>
	)
}

function ScheduleSettings({
	schedule,
}: {
	schedule: PhotoCompetitionSchedule
}) {
	const updateSchedule = useUpdatePhotoCompetitionSchedule()
	const [startDay, setStartDay] = useState(schedule.startDay)
	const [startTime, setStartTime] = useState(schedule.startTime)
	const [endDay, setEndDay] = useState(schedule.endDay)
	const [endTime, setEndTime] = useState(schedule.endTime)

	function handleSave() {
		updateSchedule.mutate(
			{ startDay, startTime, endDay, endTime },
			{
				onSuccess: () => toast.success("Schedule updated"),
				onError: () =>
					toast.error("Couldn't update the schedule", {
						description: "Make sure the challenge ends after it starts.",
					}),
			}
		)
	}

	return (
		<div className="flex flex-col gap-3 rounded-lg border p-4">
			<Heading
				variant="small"
				title="Weekly schedule"
				description="When future competitions automatically start and end."
			/>
			<div className="grid grid-cols-2 gap-2">
				<SelectField
					label="Start day"
					value={String(startDay)}
					onValueChange={(value) => setStartDay(Number(value))}>
					{WEEKDAYS.map((day, index) => (
						<SelectItem
							key={day}
							value={String(index)}>
							{day}
						</SelectItem>
					))}
				</SelectField>
				<Input
					type="time"
					label="Start time"
					value={startTime}
					onChange={(event) => setStartTime(event.target.value)}
				/>
			</div>
			<div className="grid grid-cols-2 gap-2">
				<SelectField
					label="End day"
					value={String(endDay)}
					onValueChange={(value) => setEndDay(Number(value))}>
					{WEEKDAYS.map((day, index) => (
						<SelectItem
							key={day}
							value={String(index)}>
							{day}
						</SelectItem>
					))}
				</SelectField>
				<Input
					type="time"
					label="End time"
					value={endTime}
					onChange={(event) => setEndTime(event.target.value)}
				/>
			</div>
			<div className="mt-auto flex justify-end">
				<Button
					disabled={updateSchedule.isPending}
					onClick={handleSave}>
					{updateSchedule.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Save
				</Button>
			</div>
		</div>
	)
}

function WinnerRow({ winner }: { winner: AdminPhotoCompetitionWinner }) {
	const payWinner = usePayCompetitionWinner()

	function handlePay() {
		payWinner.mutate(winner.id, {
			onSuccess: () =>
				toast.success(
					`Payout to ${winner.userName}'s Mpesa ${winner.userPhone} queued. You'll be notified if Kopokopo rejects it`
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
				<div>
					<div className="flex items-center gap-1.5">
						<p className="text-sm font-medium">{winner.userName ?? "—"}</p>
						{/* Seed prizes are marked paid automatically, no money moves. */}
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
						KES {winner.prizeAmount}
					</p>
				</div>
			</div>
			{winner.prizePaidAt ? (
				<Badge variant="secondary">Paid</Badge>
			) : winner.kopokopoReference ? (
				<Badge variant="outline">Awaiting confirmation</Badge>
			) : winner.userPhone ? (
				// Kopokopo's sendMoney() call takes the phone number/amount
				// directly (see KopokopoTransferService::payWinner()), it
				// never looks up a saved KopokopoRecipient, so paying doesn't
				// need one to exist first.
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

function PayoutTotal({
	label,
	amount,
	emphasis = false,
}: {
	label: string
	amount: number
	emphasis?: boolean
}) {
	return (
		<div className="min-w-[6.5rem] flex-1 rounded-md bg-muted/50 px-3 py-2">
			<p className="text-xs text-muted-foreground">{label}</p>
			<p
				className={
					emphasis
						? "text-base font-semibold tabular-nums"
						: "text-sm font-medium tabular-nums"
				}>
				KES {amount.toLocaleString()}
			</p>
		</div>
	)
}

function PayoutTotals({
	competition,
}: {
	competition: AdminPhotoCompetitionSummary
}) {
	const loadWallet = useLoadKopokopoWallet()
	const payWinners = usePayCompetitionWinners()
	const [confirmingPayAll, setConfirmingPayAll] = useState(false)
	const { payouts, prizes, fees, total } = competition.payoutTotals

	function handlePayAll() {
		payWinners.mutate(competition.id, {
			onSettled: () => setConfirmingPayAll(false),
			onSuccess: (data) => {
				const skipped = data.data.failed
					.map((failure) => `${failure.name}: ${failure.message}`)
					.join(". ")

				if (skipped) {
					toast.warning(data.message, {
						description: `Not paid. ${skipped}`,
					})

					return
				}

				toast.success(data.message)
			},
			onError: (error) =>
				toast.error("Couldn't pay the winners", {
					description: error.message,
				}),
		})
	}

	function handleLoadWallet() {
		loadWallet.mutate(competition.id, {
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
		<div className="shrink-0 space-y-2 border-b pb-3">
			<div className="flex flex-wrap gap-2">
				<PayoutTotal
					label="Prize cash"
					amount={prizes}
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
					: "Pay all sends one transfer per person, so someone who won more than one place costs one fee. Load the wallet first."}
			</p>
			<div className="flex flex-wrap justify-end gap-2">
				<Button
					size="sm"
					variant="outline"
					disabled={total < 1 || loadWallet.isPending}
					onClick={handleLoadWallet}>
					{loadWallet.isPending && (
						<Loader2 className="size-3.5 animate-spin" />
					)}
					Load wallet
				</Button>
				<Dialog
					open={confirmingPayAll}
					onOpenChange={(open) =>
						!payWinners.isPending && setConfirmingPayAll(open)
					}>
					<DialogTrigger asChild>
						<Button
							size="sm"
							disabled={payouts === 0 || payWinners.isPending}>
							{payWinners.isPending && (
								<Loader2 className="size-3.5 animate-spin" />
							)}
							Pay all unpaid ({payouts})
						</Button>
					</DialogTrigger>
					<DialogContent
						className="sm:max-w-md"
						showCloseButton={!payWinners.isPending}>
						<DialogHeader className="items-center text-center sm:items-start sm:text-left">
							<div className="flex size-11 items-center justify-center rounded-full bg-primary/10 text-primary">
								<Send className="size-5" />
							</div>
							<DialogTitle>
								Pay {payouts} winner{payouts === 1 ? "" : "s"}?
							</DialogTitle>
							<DialogDescription>
								Each winner gets one M-Pesa transfer from the Kopokopo wallet.
								Make sure the wallet is loaded first, this can't be undone.
							</DialogDescription>
						</DialogHeader>
						<dl className="divide-y rounded-lg border text-sm">
							<div className="flex items-center justify-between px-4 py-2.5">
								<dt className="text-muted-foreground">Prize cash</dt>
								<dd className="tabular-nums">KES {prizes.toLocaleString()}</dd>
							</div>
							<div className="flex items-center justify-between px-4 py-2.5">
								<dt className="text-muted-foreground">
									Fees ({payouts} × KES {payouts ? fees / payouts : 0})
								</dt>
								<dd className="tabular-nums">KES {fees.toLocaleString()}</dd>
							</div>
							<div className="flex items-center justify-between bg-muted/50 px-4 py-3">
								<dt className="font-medium">Wallet needs</dt>
								<dd className="text-base font-semibold tabular-nums">
									KES {total.toLocaleString()}
								</dd>
							</div>
						</dl>
						<DialogFooter>
							<DialogClose asChild>
								<Button
									variant="secondary"
									disabled={payWinners.isPending}>
									Cancel
								</Button>
							</DialogClose>
							<Button
								disabled={payWinners.isPending}
								onClick={handlePayAll}>
								{payWinners.isPending && (
									<Loader2 className="size-3.5 animate-spin" />
								)}
								Send KES {prizes.toLocaleString()}
							</Button>
						</DialogFooter>
					</DialogContent>
				</Dialog>
			</div>
		</div>
	)
}

function WinnerSection({
	title,
	winners,
}: {
	title: string
	winners: AdminPhotoCompetitionWinner[]
}) {
	if (winners.length === 0) {
		return null
	}

	return (
		<section>
			<h3 className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
				{title} ({winners.length})
			</h3>
			{winners.map((winner) => (
				<WinnerRow
					key={winner.id}
					winner={winner}
				/>
			))}
		</section>
	)
}

function WinnersDialog({
	competition,
}: {
	competition: AdminPhotoCompetitionSummary
}) {
	if (competition.winners.length === 0) {
		return <span className="text-muted-foreground">—</span>
	}

	const paid = competition.winners.filter((winner) => winner.prizePaidAt)
	const unpaid = competition.winners.filter((winner) => !winner.prizePaidAt)
	const paidCount = paid.length

	return (
		<Dialog>
			<DialogTrigger asChild>
				<Button
					variant="outline"
					size="sm">
					{paidCount}/{competition.winners.length} paid
				</Button>
			</DialogTrigger>
			{/* Capped to the screen: the header and totals stay put and only
			    the winners list scrolls. */}
			<DialogContent className="flex max-h-[90dvh] flex-col">
				<DialogHeader>
					<DialogTitle>Winners</DialogTitle>
				</DialogHeader>
				<PayoutTotals competition={competition} />
				<div className="-mx-6 min-h-0 flex-1 space-y-4 overflow-y-auto px-6">
					<WinnerSection
						title="Not paid"
						winners={unpaid}
					/>
					<WinnerSection
						title="Paid"
						winners={paid}
					/>
				</div>
			</DialogContent>
		</Dialog>
	)
}

function CompetitionStatusBadge({ status }: { status: string }) {
	return (
		<Badge
			variant="secondary"
			className={cn(
				"capitalize border-transparent ",
				status === "active"
					? "bg-emerald-500/10 text-emerald-600 dark:text-emerald-400"
					: "bg-red-200 text-red-800 dark:text-red-800"
			)}>
			{status}
		</Badge>
	)
}

const SLOT_PURCHASE_STATUS_CLASSES: Record<
	AdminPhotoSlotPurchase["status"],
	string
> = {
	paid: "border-transparent bg-emerald-500/10 text-emerald-600 dark:text-emerald-400",
	pending:
		"border-transparent bg-amber-500/10 text-amber-600 dark:text-amber-400",
	failed: "border-transparent bg-red-500/10 text-red-600 dark:text-red-400",
}

function SlotPurchaseStatusBadge({
	status,
}: {
	status: AdminPhotoSlotPurchase["status"]
}) {
	return (
		<Badge
			variant="secondary"
			className={cn("capitalize", SLOT_PURCHASE_STATUS_CLASSES[status])}>
			{status}
		</Badge>
	)
}

function SlotPurchasesTable() {
	const [page, setPage] = useState(1)
	const [perPage, setPerPage] = useState(10)
	const { data } = useAdminPhotoSlotPurchases(page, perPage)

	const columns: ColumnDef<AdminPhotoSlotPurchase>[] = [
		{
			id: "buyer",
			header: "Buyer",
			cell: ({ row }) => (
				<div>
					<p className="font-medium">{row.original.userName ?? "—"}</p>
					{row.original.userPhone && (
						<p className="text-xs text-muted-foreground">
							{row.original.userPhone}
						</p>
					)}
				</div>
			),
		},
		{
			accessorKey: "competitionStartsAt",
			header: "Week",
			cell: ({ row }) =>
				row.original.competitionStartsAt
					? new Date(row.original.competitionStartsAt).toLocaleDateString()
					: "—",
		},
		{
			accessorKey: "type",
			header: "Type",
			cell: ({ row }) =>
				row.original.type === "extra_entry" ? "Extra entry" : "Extra photo",
		},
		{
			accessorKey: "amount",
			header: "Amount",
			cell: ({ row }) => `KES ${row.original.amount}`,
		},
		{
			accessorKey: "status",
			header: "Status",
			cell: ({ row }) => (
				<div className="space-y-1">
					<SlotPurchaseStatusBadge status={row.original.status} />
					{row.original.status === "failed" && (
						<p className="max-w-56 text-xs text-muted-foreground">
							{row.original.failureReason ?? "No reason recorded"}
						</p>
					)}
				</div>
			),
		},
		{
			accessorKey: "createdAt",
			header: "Purchased at",
			cell: ({ row }) => new Date(row.original.createdAt).toLocaleString(),
		},
		{
			accessorKey: "paidAt",
			header: "Paid at",
			cell: ({ row }) =>
				row.original.paidAt
					? new Date(row.original.paidAt).toLocaleString()
					: "—",
		},
	]

	return (
		<Card className="overflow-hidden">
			<CardHeader className="pb-4">
				<CardTitle>Slot & photo purchases</CardTitle>
			</CardHeader>
			<CardContent>
				<DataTable
					columns={columns}
					data={data?.data ?? []}
					emptyMessage="No one has bought an extra slot yet"
					pagination={{
						currentPage: data?.meta.current_page ?? 1,
						lastPage: data?.meta.last_page ?? 1,
						total: data?.meta.total ?? 0,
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
	)
}

function PhotographerPayout({ purchase }: { purchase: AdminPhotoPurchase }) {
	const payPhotographer = usePayPhotographer()

	if (purchase.status !== "paid" || purchase.sellerAmount < 1) {
		return <span className="text-muted-foreground">—</span>
	}

	if (purchase.payoutPaidAt) {
		return <Badge variant="secondary">Paid</Badge>
	}

	if (purchase.payoutReference) {
		return <Badge variant="outline">Awaiting confirmation</Badge>
	}

	if (!purchase.sellerPhone) {
		return (
			<span className="text-xs text-muted-foreground">No phone number</span>
		)
	}

	// The payout starts automatically when the buyer pays, so landing here
	// means that attempt failed or Kopokopo later reported the transfer as
	// failed. Retrying sends a fresh transfer.
	return (
		<Button
			variant="outline"
			size="sm"
			disabled={payPhotographer.isPending}
			onClick={() =>
				payPhotographer.mutate(purchase.id, {
					onSuccess: () => toast.success("Payout sent to Kopokopo"),
					onError: (error) =>
						toast.error("Couldn't pay the photographer", {
							description: error.message,
						}),
				})
			}>
			{payPhotographer.isPending && (
				<Loader2 className="size-3.5 animate-spin" />
			)}
			Pay
		</Button>
	)
}

function PhotoPurchasesTable() {
	const [page, setPage] = useState(1)
	const [perPage, setPerPage] = useState(10)
	const { data } = useAdminPhotoPurchases(page, perPage)

	const columns: ColumnDef<AdminPhotoPurchase>[] = [
		{
			id: "photo",
			header: "Photo",
			cell: ({ row }) =>
				row.original.photoThumbnailUrl ? (
					<img
						src={row.original.photoThumbnailUrl}
						alt=""
						className="size-10 rounded object-cover"
					/>
				) : (
					"—"
				),
		},
		{
			id: "buyer",
			header: "Buyer",
			cell: ({ row }) => (
				<div>
					<p className="font-medium">{row.original.buyerName ?? "—"}</p>
					{row.original.buyerPhone && (
						<p className="text-xs text-muted-foreground">
							{row.original.buyerPhone}
						</p>
					)}
				</div>
			),
		},
		{
			id: "seller",
			header: "Photographer",
			cell: ({ row }) => (
				<div>
					<p className="font-medium">{row.original.sellerName ?? "—"}</p>
					{row.original.sellerPhone && (
						<p className="text-xs text-muted-foreground">
							{row.original.sellerPhone}
						</p>
					)}
				</div>
			),
		},
		{
			accessorKey: "amount",
			header: "Amount",
			cell: ({ row }) => (
				<div>
					<p>KES {row.original.amount}</p>
					<p className="text-xs text-muted-foreground">
						KES {row.original.sellerAmount} to photographer
					</p>
				</div>
			),
		},
		{
			accessorKey: "status",
			header: "Status",
			cell: ({ row }) => (
				<SlotPurchaseStatusBadge status={row.original.status} />
			),
		},
		{
			id: "payout",
			header: "Payout",
			enableSorting: false,
			cell: ({ row }) => <PhotographerPayout purchase={row.original} />,
		},
		{
			accessorKey: "createdAt",
			header: "Purchased at",
			cell: ({ row }) => new Date(row.original.createdAt).toLocaleString(),
		},
	]

	return (
		<Card className="overflow-hidden">
			<CardHeader className="pb-4">
				<CardTitle>Photo sales</CardTitle>
			</CardHeader>
			<CardContent>
				<DataTable
					columns={columns}
					data={data?.data ?? []}
					emptyMessage="No one has bought a photo yet"
					pagination={{
						currentPage: data?.meta.current_page ?? 1,
						lastPage: data?.meta.last_page ?? 1,
						total: data?.meta.total ?? 0,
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
	)
}

export default function AdminPhotoCompetitions() {
	const { data, isLoading } = useAdminPhotoCompetitions()
	const [page, setPage] = useState(1)
	const [perPage, setPerPage] = useState(10)
	const { data: recent } = useAdminRecentPhotoCompetitions(page, perPage)

	const competitionColumns: ColumnDef<AdminPhotoCompetitionSummary>[] = [
		{
			accessorKey: "startsAt",
			header: "Starts at",
			cell: ({ row }) => new Date(row.original.startsAt).toLocaleString(),
		},
		{
			accessorKey: "endsAt",
			header: "Ends at",
			cell: ({ row }) => new Date(row.original.endsAt).toLocaleString(),
		},
		{
			accessorKey: "status",
			header: "Status",
			cell: ({ row }) => (
				<CompetitionStatusBadge status={row.original.status} />
			),
		},
		{
			accessorKey: "photosCount",
			header: "Entries",
		},
		{
			id: "winners",
			header: "Winners",
			enableSorting: false,
			cell: ({ row }) => <WinnersDialog competition={row.original} />,
		},
	]

	return (
		<>
			<Head title="Photo challenge" />

			<div className="space-y-6">
				<Heading
					variant="small"
					title="Photo challenge"
					description="Weekly competition stats and settings"
				/>

				{isLoading || !data ? (
					<div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
						{Array.from({ length: 4 }).map((_, index) => (
							<Skeleton
								key={index}
								className="h-20"
							/>
						))}
					</div>
				) : (
					<>
						<div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
							<AdminStatCard
								label="Competitions run"
								value={data.totals.totalCompetitions}
								icon={Trophy}
							/>
							<AdminStatCard
								label="Photos submitted"
								value={data.totals.totalPhotos}
								icon={Images}
								tone="success"
							/>
							<AdminStatCard
								label="Total likes"
								value={data.totals.totalLikes}
								icon={ThumbsUp}
							/>
							<AdminStatCard
								label="Slot & photo purchases"
								value={data.totals.totalSlotPurchases}
								icon={ShoppingCart}
								tone="success"
							/>
						</div>

						{data.current && (
							<div className="flex items-center justify-between gap-4 rounded-lg border p-4 text-sm">
								<div>
									<p className="font-medium">Active competition</p>
									<p className="mt-1 text-muted-foreground">
										{data.current.photosCount} entries so far · ends{" "}
										{new Date(data.current.endsAt).toLocaleString()} · top prize
										KES {data.prizeTiers[0]}
									</p>
								</div>
								<EditActiveCompetitionModal current={data.current} />
							</div>
						)}

						<div className="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
							<PrizeTiersSettings prizeTiers={data.prizeTiers} />
							<ExtraSlotSettings extraSlot={data.extraSlot} />
							<ExtraPhotoSettings extraPhoto={data.extraPhoto} />
							<PhotoSaleSettings photoSale={data.photoSale} />
							<ScheduleSettings schedule={data.schedule} />
							<SeedPosterSettings
								seedPosters={data.seedPosters}
								seedPhotosPerPoster={data.seedPhotosPerPoster}
							/>
							<SeedLikeSettings seedLikes={data.seedLikes} />
						</div>

						<Card className="overflow-hidden">
							<CardHeader className="pb-4">
								<CardTitle>Recent competitions</CardTitle>
							</CardHeader>
							<CardContent>
								<DataTable
									columns={competitionColumns}
									data={recent?.data ?? []}
									emptyMessage="No competitions yet"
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

						<SlotPurchasesTable />

						<PhotoPurchasesTable />
					</>
				)}
			</div>
		</>
	)
}
