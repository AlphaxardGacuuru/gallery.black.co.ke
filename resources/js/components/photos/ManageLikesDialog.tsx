import { Flag, Heart } from "lucide-react"
import { useState } from "react"
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
	Dialog,
	DialogContent,
	DialogHeader,
	DialogTitle,
} from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { Spinner } from "@/components/ui/spinner"
import { VerifiedAvatar } from "@/components/verified-badge"
import { useInitials } from "@/hooks/use-initials"
import toast from "@/lib/toast"
import { cn } from "@/lib/utils"
import {
	type AdminPhotoLikersSeedFilter,
	useAdminPhotoLikers,
	useRemoveFlaggedLikes,
	useToggleAdminPhotoLike,
} from "@/queries/admin"

const SEED_FILTERS: { value: AdminPhotoLikersSeedFilter; label: string }[] = [
	{ value: null, label: "All" },
	{ value: "exclude", label: "Real users" },
	{ value: "only", label: "Seed accounts" },
]

/** Admin-only: browse/search users and toggle whether each one likes this
 *  photo, on their behalf (a moderation tool, not the public like button). */
export function ManageLikesDialog({
	photoId,
	open,
	onOpenChange,
}: {
	photoId: string
	open: boolean
	onOpenChange: (open: boolean) => void
}) {
	return (
		<Dialog
			open={open}
			onOpenChange={onOpenChange}>
			<DialogContent className="flex max-h-[80vh] flex-col gap-4">
				<DialogHeader>
					<DialogTitle>Manage likes</DialogTitle>
				</DialogHeader>
				{/* Mounted only while open, so the search box and the fetched
				    list reset every time the dialog is reopened. */}
				{open && <ManageLikesBody photoId={photoId} />}
			</DialogContent>
		</Dialog>
	)
}

function ManageLikesBody({ photoId }: { photoId: string }) {
	const [search, setSearch] = useState("")
	const [seed, setSeed] = useState<AdminPhotoLikersSeedFilter>(null)
	const [likedOnly, setLikedOnly] = useState(false)
	const [flaggedOnly, setFlaggedOnly] = useState(false)
	const { data, isLoading, fetchNextPage, hasNextPage, isFetchingNextPage } =
		useAdminPhotoLikers(photoId, search, seed, likedOnly, flaggedOnly)
	const toggleLike = useToggleAdminPhotoLike(photoId)
	const removeFlaggedLikes = useRemoveFlaggedLikes(photoId)
	const getInitials = useInitials()
	const users = data?.pages.flatMap((page) => page.data) ?? []

	return (
		<>
			<Input
				label="Search by name"
				value={search}
				onChange={(event) => setSearch(event.target.value)}
			/>
			<div className="flex flex-wrap gap-1.5">
				{SEED_FILTERS.map((filter) => (
					<button
						key={filter.label}
						type="button"
						onClick={() => setSeed(filter.value)}
						className={cn(
							"rounded-full border px-3 py-1 text-xs transition-colors",
							seed === filter.value
								? "border-primary bg-primary text-primary-foreground"
								: "hover:bg-muted"
						)}>
						{filter.label}
					</button>
				))}
				{/* Combines with the seed filters above. */}
				<button
					type="button"
					aria-pressed={likedOnly}
					onClick={() => setLikedOnly((current) => !current)}
					className={cn(
						"flex items-center gap-1 rounded-full border px-3 py-1 text-xs transition-colors",
						likedOnly
							? "border-primary bg-primary text-primary-foreground"
							: "hover:bg-muted"
					)}>
					<Heart className={cn("size-3", likedOnly && "fill-current")} />
					Liked
				</button>
				<button
					type="button"
					aria-pressed={flaggedOnly}
					onClick={() => setFlaggedOnly((current) => !current)}
					className={cn(
						"flex items-center gap-1 rounded-full border px-3 py-1 text-xs transition-colors",
						flaggedOnly
							? "border-destructive bg-destructive text-white"
							: "hover:bg-muted"
					)}>
					<Flag className="size-3" />
					Flagged
				</button>
			</div>
			{/* Flagged users' likes already don't count; this deletes them. */}
			{flaggedOnly && users.some((user) => user.likesPhoto) && (
				<Button
					variant="destructive"
					size="sm"
					disabled={removeFlaggedLikes.isPending}
					onClick={() =>
						removeFlaggedLikes.mutate(undefined, {
							onSuccess: ({ removed }) =>
								toast.success(
									`Removed ${removed} flagged ${removed === 1 ? "like" : "likes"}`
								),
							onError: () => toast.error("Couldn't remove the flagged likes"),
						})
					}>
					{removeFlaggedLikes.isPending && <Spinner className="size-3.5" />}
					Remove all flagged likes
				</Button>
			)}
			<div className="min-h-0 flex-1 space-y-1 overflow-y-auto">
				{isLoading ? (
					<div className="flex justify-center py-6">
						<Spinner className="size-5 text-muted-foreground" />
					</div>
				) : users.length === 0 ? (
					<p className="py-6 text-center text-sm text-muted-foreground">
						{flaggedOnly && likedOnly
							? "No flagged users like this photo."
							: likedOnly
								? "No one has liked this photo yet."
								: "No users found."}
					</p>
				) : (
					<>
						{users.map((user, index) => (
							<button
								key={user.id}
								type="button"
								disabled={toggleLike.isPending}
								onClick={() => toggleLike.mutate(user.id)}
								className="flex w-full cursor-pointer items-center gap-3 rounded-lg px-2 py-2 text-left text-sm transition-colors hover:bg-muted disabled:cursor-default disabled:opacity-60">
								<span className="w-6 shrink-0 text-right text-xs tabular-nums text-muted-foreground">
									{index + 1}
								</span>
								<VerifiedAvatar verified={user.verified}>
									<Avatar className="size-8 shrink-0">
										<AvatarImage
											src={user.avatar ?? undefined}
											alt={user.name}
										/>
										<AvatarFallback className="text-xs">
											{getInitials(user.name)}
										</AvatarFallback>
									</Avatar>
								</VerifiedAvatar>
								<span className="min-w-0 flex-1 truncate font-medium">
									{user.name}
								</span>
								{user.isFlagged && (
									<Badge
										variant="destructive"
										className="shrink-0 text-xs font-normal">
										Flagged
									</Badge>
								)}
								{user.isSeed && (
									<Badge
										variant="outline"
										className="shrink-0 text-xs font-normal">
										Seed
									</Badge>
								)}
								<Heart
									className={cn(
										"size-4 shrink-0 text-muted-foreground",
										user.likesPhoto && "fill-red-500 text-red-500"
									)}
								/>
							</button>
						))}
						{hasNextPage && (
							<div className="flex justify-center pt-2">
								<Button
									variant="outline"
									size="sm"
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
