import { ChevronLeft, ChevronRight, Sparkles } from "lucide-react"
import { useState } from "react"
import Heading from "@/components/heading"
import { Button } from "@/components/ui/button"
import { Skeleton } from "@/components/ui/skeleton"
import { Switch } from "@/components/ui/switch"
import { Head } from "@/lib/spa"
import toast from "@/lib/toast"
import { useAdminAiUsage, useUpdateAiAgentsEnabled } from "@/queries/admin"

function currentMonth(): string {
	const now = new Date()

	return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}`
}

function shiftMonth(month: string, by: number): string {
	const [year, monthNumber] = month.split("-").map(Number)
	const shifted = new Date(year, monthNumber - 1 + by, 1)

	return `${shifted.getFullYear()}-${String(shifted.getMonth() + 1).padStart(2, "0")}`
}

function monthLabel(month: string): string {
	const [year, monthNumber] = month.split("-").map(Number)

	return new Date(year, monthNumber - 1, 1).toLocaleDateString("en-KE", {
		month: "long",
		year: "numeric",
	})
}

/** Costs are stored in micro-dollars; a single reply is often well under a cent. */
function formatCost(costMicros: number): string {
	const dollars = costMicros / 1_000_000

	return `$${dollars.toLocaleString("en-KE", { minimumFractionDigits: 4, maximumFractionDigits: 4 })}`
}

const formatNumber = (value: number) => value.toLocaleString("en-KE")

/** Switches every AI agent on or off, to cap spend. */
function AgentsToggle({ enabled }: { enabled: boolean }) {
	const updateAgentsEnabled = useUpdateAiAgentsEnabled()

	function handleChange(checked: boolean) {
		updateAgentsEnabled.mutate(checked, {
			onSuccess: () =>
				toast.success(
					checked ? "AI agents switched on" : "AI agents switched off"
				),
			onError: () => toast.error("Couldn't update AI agents"),
		})
	}

	return (
		<div className="flex items-center justify-between gap-4 rounded-xl border bg-card p-4 shadow-xs">
			<div>
				<p className="text-sm font-medium">Run AI agents</p>
				<p className="mt-1 text-sm text-muted-foreground">
					{enabled
						? "The support assistant answers new messages."
						: "Off. New support messages go straight to your team and no AI requests are made."}
				</p>
			</div>
			{/* Run AI Agents Start */}
			<Switch
				checked={enabled}
				disabled={updateAgentsEnabled.isPending}
				onCheckedChange={handleChange}
				aria-label="Run AI agents"
			/>
			{/* Run AI Agents End */}
		</div>
	)
}

export default function AdminAiUsage() {
	const [month, setMonth] = useState(currentMonth)
	const isCurrentMonth = month === currentMonth()

	const { data: report, isPending, isError } = useAdminAiUsage(month)

	const summary = [
		{
			label: "Cost",
			value: report ? formatCost(report.totals.costMicros) : null,
		},
		{
			label: "AI requests",
			value: report ? formatNumber(report.totals.requests) : null,
		},
		{
			label: "Support replies",
			value: report ? formatNumber(report.totals.supportReplies) : null,
		},
		{
			label: "Tokens in / out",
			value: report
				? `${formatNumber(report.totals.inputTokens)} / ${formatNumber(report.totals.outputTokens)}`
				: null,
		},
	]

	return (
		<>
			<Head title="AI usage" />

			<div className="space-y-6">
				<div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
					<Heading
						variant="small"
						title="AI usage"
						description="Tokens used and what they cost, per user. Every support assistant reply counts."
					/>
					<div className="flex items-center gap-1">
						<Button
							variant="muted"
							size="icon"
							aria-label="Previous month"
							onClick={() => setMonth((current) => shiftMonth(current, -1))}>
							<ChevronLeft />
						</Button>
						<span className="min-w-36 text-center text-sm font-medium">
							{monthLabel(month)}
						</span>
						<Button
							variant="muted"
							size="icon"
							aria-label="Next month"
							disabled={isCurrentMonth}
							onClick={() => setMonth((current) => shiftMonth(current, 1))}>
							<ChevronRight />
						</Button>
					</div>
				</div>

				{isError ? (
					<p className="text-sm text-destructive">
						Couldn't load AI usage. You may not have access to this page.
					</p>
				) : (
					<>
						{report && <AgentsToggle enabled={report.agentsEnabled} />}

						<div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
							{summary.map((stat) => (
								<div
									key={stat.label}
									className="rounded-xl border bg-card p-4 shadow-xs">
									<p className="text-xs text-muted-foreground">{stat.label}</p>
									{stat.value === null ? (
										<Skeleton className="mt-2 h-6 w-20" />
									) : (
										<p className="mt-1 text-lg font-semibold tabular-nums">
											{stat.value}
										</p>
									)}
								</div>
							))}
						</div>

						{isPending ? (
							<div
								className="space-y-2"
								aria-busy="true"
								aria-label="Loading AI usage">
								{[0, 1, 2].map((row) => (
									<Skeleton
										key={row}
										className="h-14 w-full rounded-xl"
									/>
								))}
							</div>
						) : report.users.length === 0 ? (
							<div className="flex flex-col items-center gap-2 rounded-xl border border-dashed p-10 text-center text-muted-foreground">
								<Sparkles className="size-8" />
								<p className="text-sm">
									No AI requests in {monthLabel(month)}.
								</p>
							</div>
						) : (
							<div className="overflow-x-auto rounded-xl border bg-card shadow-sm">
								<table className="w-full text-sm">
									<thead className="border-b text-left text-xs text-muted-foreground">
										<tr>
											<th className="p-3 font-medium">User</th>
											<th className="p-3 text-right font-medium">Replies</th>
											<th className="hidden p-3 text-right font-medium sm:table-cell">
												Requests
											</th>
											<th className="hidden p-3 text-right font-medium md:table-cell">
												Tokens in
											</th>
											<th className="hidden p-3 text-right font-medium md:table-cell">
												Tokens out
											</th>
											<th className="p-3 text-right font-medium">Cost</th>
										</tr>
									</thead>
									<tbody className="divide-y">
										{report.users.map((user) => (
											<tr key={user.userId}>
												<td className="max-w-48 p-3">
													<p className="truncate font-medium">{user.name}</p>
													<p className="truncate text-xs text-muted-foreground">
														{user.email}
													</p>
												</td>
												<td className="p-3 text-right tabular-nums">
													{formatNumber(user.supportReplies)}
												</td>
												<td className="hidden p-3 text-right tabular-nums sm:table-cell">
													{formatNumber(user.requests)}
												</td>
												<td className="hidden p-3 text-right tabular-nums md:table-cell">
													{formatNumber(user.inputTokens)}
												</td>
												<td className="hidden p-3 text-right tabular-nums md:table-cell">
													{formatNumber(user.outputTokens)}
												</td>
												<td className="p-3 text-right font-semibold tabular-nums">
													{formatCost(user.costMicros)}
												</td>
											</tr>
										))}
									</tbody>
								</table>
							</div>
						)}
					</>
				)}
			</div>
		</>
	)
}
