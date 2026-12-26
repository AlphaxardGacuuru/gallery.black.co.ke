/** One KES figure in a payout breakdown, such as what to load to the wallet. */
export default function PayoutTotal({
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
