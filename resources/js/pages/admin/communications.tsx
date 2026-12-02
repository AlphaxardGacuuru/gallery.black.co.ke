import { formatDistanceToNow } from "date-fns"
import { CircleCheck, CircleX, Flag, Mail, TriangleAlert } from "lucide-react"
import { useState } from "react"
import type { ColumnDef } from "@tanstack/react-table"
import AdminStatCard from "@/components/admin/AdminStatCard"
import Heading from "@/components/heading"
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { DataTable } from "@/components/ui/data-table"
import { Input } from "@/components/ui/input"
import { SelectField, SelectItem } from "@/components/ui/select"
import { Skeleton } from "@/components/ui/skeleton"
import { useInitials } from "@/hooks/use-initials"
import { Head } from "@/lib/spa"
import { cn } from "@/lib/utils"
import {
	type AdminEmailLog,
	type AdminEmailLogFilters,
	type EmailFailureCategory,
	type EmailStatus,
	useAdminEmailLogs,
} from "@/queries/admin"

const STATUS_LABELS: Record<EmailStatus, string> = {
	sent: "Sent",
	delayed: "Delayed",
	delivered: "Delivered",
	failed: "Failed",
	complained: "Spam report",
}

const STATUS_CLASSES: Record<EmailStatus, string> = {
	sent: "bg-muted text-muted-foreground",
	delayed: "bg-amber-500/10 text-amber-700 dark:text-amber-400",
	delivered: "bg-emerald-500/10 text-emerald-700 dark:text-emerald-400",
	failed: "bg-red-500/10 text-red-700 dark:text-red-400",
	complained: "bg-red-500/10 text-red-700 dark:text-red-400",
}

const FAILURES: Record<
	EmailFailureCategory,
	{ label: string; description: string }
> = {
	bad_address: {
		label: "Bad address",
		description:
			"The mailbox or domain doesn't exist. Email to that user stops until they change it.",
	},
	mailbox_full: {
		label: "Inbox full",
		description:
			"Email stops once the inbox stays full on 3 emails over a week.",
	},
	sender_blocked: {
		label: "Refused our domain",
		description:
			"Gmail or another provider throttled or blocked us, not the user. Nothing changes for them.",
	},
	suppressed: {
		label: "On Mailgun's complaint list",
		description:
			"They reported us as spam before, so Mailgun won't send to them.",
	},
	temporary: {
		label: "Other temporary",
		description: "Mailgun retries these on its own.",
	},
	other: {
		label: "Other",
		description: "Permanent failures that don't say why.",
	},
}

const DEFAULT_FILTERS: AdminEmailLogFilters = {
	search: "",
	status: "any",
	type: "any",
	failure: "any",
	days: 30,
}

/** "PhotoLikedNotification" to "Photo liked". */
function typeLabel(type: string): string {
	const words = type
		.replace(/Notification$/, "")
		.replace(/([a-z])([A-Z])/g, "$1 $2")
		.toLowerCase()

	return words.charAt(0).toUpperCase() + words.slice(1)
}

const percent = (part: number, whole: number) =>
	whole > 0 ? Math.round((part / whole) * 100) : 0

const timeAgo = (date: string) =>
	formatDistanceToNow(new Date(date), { addSuffix: true })

export default function AdminCommunications() {
	const [filters, setFilters] = useState(DEFAULT_FILTERS)
	const [page, setPage] = useState(1)
	const [perPage, setPerPage] = useState(20)
	const getInitials = useInitials()

	const { data, isLoading } = useAdminEmailLogs(filters, page, perPage)
	const meta = data?.meta

	function updateFilter<K extends keyof AdminEmailLogFilters>(
		key: K,
		value: AdminEmailLogFilters[K]
	) {
		setFilters((current) => ({ ...current, [key]: value }))
		setPage(1)
	}

	const hasActiveFilters =
		JSON.stringify(filters) !== JSON.stringify(DEFAULT_FILTERS)

	const columns: ColumnDef<AdminEmailLog>[] = [
		{
			id: "recipient",
			header: "Recipient",
			enableSorting: false,
			cell: ({ row }) => (
				<div className="flex min-w-0 items-center gap-3">
					<Avatar className="size-9 shrink-0">
						<AvatarImage
							src={row.original.user?.avatar ?? undefined}
							alt={row.original.user?.name ?? row.original.recipient}
						/>
						<AvatarFallback>
							{getInitials(row.original.user?.name ?? row.original.recipient)}
						</AvatarFallback>
					</Avatar>
					<div className="min-w-0">
						<p className="truncate font-medium">
							{row.original.user?.name ?? "Not a user"}
						</p>
						<p className="truncate text-xs text-muted-foreground">
							{row.original.recipient}
						</p>
					</div>
				</div>
			),
		},
		{
			id: "type",
			header: "Type",
			enableSorting: false,
			cell: ({ row }) => (
				<div className="min-w-0">
					<p className="truncate">{typeLabel(row.original.notificationType)}</p>
					<p
						className="max-w-64 truncate text-xs text-muted-foreground"
						title={row.original.subject ?? undefined}>
						{row.original.subject}
					</p>
				</div>
			),
		},
		{
			id: "status",
			header: "Status",
			enableSorting: false,
			cell: ({ row }) => (
				<Badge
					variant="outline"
					className={cn(
						"border-transparent",
						STATUS_CLASSES[row.original.status]
					)}>
					{STATUS_LABELS[row.original.status]}
				</Badge>
			),
		},
		{
			id: "failure",
			header: "Reason",
			enableSorting: false,
			cell: ({ row }) =>
				row.original.failureCategory ? (
					<div className="min-w-0">
						<p className="truncate">
							{FAILURES[row.original.failureCategory].label}
							{row.original.failureCode && (
								<span className="text-muted-foreground">
									{" "}
									({row.original.failureCode})
								</span>
							)}
						</p>
						<p
							className="max-w-72 truncate text-xs text-muted-foreground"
							title={row.original.failureMessage ?? undefined}>
							{row.original.failureMessage}
						</p>
					</div>
				) : (
					<span className="text-muted-foreground">-</span>
				),
		},
		{
			id: "sent",
			header: "Sent",
			enableSorting: false,
			cell: ({ row }) => (
				<span
					className="whitespace-nowrap"
					title={new Date(row.original.createdAt).toLocaleString()}>
					{timeAgo(row.original.createdAt)}
				</span>
			),
		},
	]

	return (
		<>
			<Head title="Admin communications" />

			<div className="space-y-6">
				<Heading
					variant="small"
					title="Communications"
					description="Every email sent and what Mailgun reported back"
				/>

				{!!meta?.senderBlockedLastDay && (
					<Alert variant="destructive">
						<TriangleAlert />
						<AlertTitle>Email providers are refusing our domain</AlertTitle>
						<AlertDescription>
							{meta.senderBlockedLastDay.toLocaleString()} emails in the last
							day were refused because of our domain, not the address (for
							example Gmail&apos;s 4.7.28 rate limit). Lower
							MAIL_RATE_LIMIT_PER_MINUTE, check SPF, DKIM and DMARC in Mailgun,
							and watch the domain in Google Postmaster Tools.
						</AlertDescription>
					</Alert>
				)}

				<div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
					{meta ? (
						<>
							<AdminStatCard
								label="Sent"
								value={meta.totals.total}
								icon={Mail}
							/>
							<AdminStatCard
								label={`Delivered (${percent(meta.totals.delivered + meta.totals.complained, meta.totals.total)}%)`}
								value={meta.totals.delivered + meta.totals.complained}
								icon={CircleCheck}
								tone="success"
							/>
							<AdminStatCard
								label={`Failed (${meta.totals.delayed.toLocaleString()} delayed)`}
								value={meta.totals.failed}
								icon={CircleX}
								tone="danger"
							/>
							<AdminStatCard
								label="Spam reports"
								value={meta.totals.complained}
								icon={Flag}
								tone="warning"
							/>
						</>
					) : (
						Array.from({ length: 4 }).map((_, index) => (
							<Skeleton
								key={index}
								className="h-20"
							/>
						))
					)}
				</div>

				<div className="grid gap-4 lg:grid-cols-2">
					<Card>
						<CardHeader>
							<CardTitle>Failures by cause</CardTitle>
						</CardHeader>
						<CardContent>
							{meta ? (
								<ul className="space-y-3">
									{(Object.keys(FAILURES) as EmailFailureCategory[]).map(
										(category) => (
											<li
												key={category}
												className="flex items-start justify-between gap-4">
												<div className="min-w-0">
													<p className="font-medium">
														{FAILURES[category].label}
													</p>
													<p className="text-xs text-muted-foreground">
														{FAILURES[category].description}
													</p>
												</div>
												<span className="font-semibold tabular-nums">
													{meta.failures[category].toLocaleString()}
												</span>
											</li>
										)
									)}
								</ul>
							) : (
								<Skeleton className="h-48" />
							)}
							{!!meta?.undeliverableUsers && (
								<p className="mt-4 border-t pt-4 text-sm text-muted-foreground">
									{meta.undeliverableUsers.toLocaleString()} users aren&apos;t
									being emailed because their address is bad. They&apos;re asked
									to change it in their profile settings.
								</p>
							)}
						</CardContent>
					</Card>

					<Card>
						<CardHeader>
							<CardTitle>By notification type</CardTitle>
						</CardHeader>
						<CardContent>
							{meta ? (
								meta.byType.length ? (
									<table className="w-full text-sm">
										<thead className="text-left text-xs text-muted-foreground">
											<tr>
												<th className="pb-2 font-medium">Type</th>
												<th className="pb-2 text-right font-medium">Sent</th>
												<th className="pb-2 text-right font-medium">
													Delivered
												</th>
												<th className="pb-2 text-right font-medium">Failed</th>
												<th className="pb-2 text-right font-medium">Spam</th>
											</tr>
										</thead>
										<tbody className="tabular-nums">
											{meta.byType.map((row) => (
												<tr
													key={row.type}
													className="border-t">
													<td className="py-2">{typeLabel(row.type)}</td>
													<td className="py-2 text-right">
														{row.total.toLocaleString()}
													</td>
													<td className="py-2 text-right">
														{percent(row.delivered + row.complained, row.total)}
														%
													</td>
													<td className="py-2 text-right">
														{row.failed.toLocaleString()}
													</td>
													<td className="py-2 text-right">
														{row.complained.toLocaleString()}
													</td>
												</tr>
											))}
										</tbody>
									</table>
								) : (
									<p className="text-sm text-muted-foreground">
										No emails in this period.
									</p>
								)
							) : (
								<Skeleton className="h-48" />
							)}
						</CardContent>
					</Card>
				</div>

				<Card className="overflow-hidden">
					<CardHeader>
						<CardTitle>Emails</CardTitle>
					</CardHeader>
					<CardContent className="space-y-4">
						<div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
							<div className="sm:col-span-2 lg:col-span-1">
								{/* Search Start */}
								<Input
									label="Search email, name or subject"
									value={filters.search}
									onChange={(event) =>
										updateFilter("search", event.target.value)
									}
								/>
								{/* Search End */}
							</div>
							<div>
								{/* Period Start */}
								<SelectField
									label="Period"
									value={String(filters.days)}
									onValueChange={(value) =>
										updateFilter("days", Number(value))
									}>
									<SelectItem value="1">Last 24 hours</SelectItem>
									<SelectItem value="7">Last 7 days</SelectItem>
									<SelectItem value="30">Last 30 days</SelectItem>
									<SelectItem value="90">Last 90 days</SelectItem>
								</SelectField>
								{/* Period End */}
							</div>
							<div>
								{/* Status Start */}
								<SelectField
									label="Status"
									value={filters.status}
									onValueChange={(value) =>
										updateFilter(
											"status",
											value as AdminEmailLogFilters["status"]
										)
									}>
									<SelectItem value="any">Any</SelectItem>
									{(Object.keys(STATUS_LABELS) as EmailStatus[]).map(
										(status) => (
											<SelectItem
												key={status}
												value={status}>
												{STATUS_LABELS[status]}
											</SelectItem>
										)
									)}
								</SelectField>
								{/* Status End */}
							</div>
							<div>
								{/* Type Start */}
								<SelectField
									label="Type"
									value={filters.type}
									onValueChange={(value) => updateFilter("type", value)}>
									<SelectItem value="any">Any</SelectItem>
									{meta?.types.map((type) => (
										<SelectItem
											key={type}
											value={type}>
											{typeLabel(type)}
										</SelectItem>
									))}
								</SelectField>
								{/* Type End */}
							</div>
							<div>
								{/* Reason Start */}
								<SelectField
									label="Reason"
									value={filters.failure}
									onValueChange={(value) =>
										updateFilter(
											"failure",
											value as AdminEmailLogFilters["failure"]
										)
									}>
									<SelectItem value="any">Any</SelectItem>
									{(Object.keys(FAILURES) as EmailFailureCategory[]).map(
										(category) => (
											<SelectItem
												key={category}
												value={category}>
												{FAILURES[category].label}
											</SelectItem>
										)
									)}
								</SelectField>
								{/* Reason End */}
							</div>
						</div>
						{hasActiveFilters && (
							<Button
								variant="ghost"
								onClick={() => {
									setFilters(DEFAULT_FILTERS)
									setPage(1)
								}}>
								Clear filters
							</Button>
						)}
						<DataTable
							columns={columns}
							data={data?.data ?? []}
							emptyMessage={isLoading ? "Loading…" : "No emails match"}
							pagination={{
								currentPage: meta?.current_page ?? 1,
								lastPage: meta?.last_page ?? 1,
								total: meta?.total ?? 0,
								pageSize: perPage,
								onPageChange: setPage,
								onPageSizeChange: (size) => {
									setPerPage(size)
									setPage(1)
								},
							}}
							getItemLabel={(email) => email.recipient}
						/>
					</CardContent>
				</Card>
			</div>
		</>
	)
}
