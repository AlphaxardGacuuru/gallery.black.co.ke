import { CheckCheck, SendHorizontal } from "lucide-react"
import {
	type FormEvent,
	type KeyboardEvent,
	type ReactNode,
	useEffect,
	useState,
} from "react"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Spinner } from "@/components/ui/spinner"
import { cn } from "@/lib/utils"
import type {
	SupportMessage,
	SupportMessageAuthor,
	SupportTicketStatus,
} from "@/queries/support"

// What the customer sees. The assistant and the team both reply as Black
// Gallery, so a hand-over to a person doesn't show.
const AUTHOR_LABELS: Record<SupportMessageAuthor, string> = {
	user: "You",
	assistant: "Black Gallery",
	agent: "Black Gallery",
}

const STATUS_LABELS: Record<SupportTicketStatus, string> = {
	open: "Assistant",
	needs_agent: "Waiting for team",
	in_progress: "With support team",
	resolved: "Solved",
	closed: "Closed",
}

const CUSTOMER_STATUS_LABELS: Record<SupportTicketStatus, string> = {
	open: "Open",
	needs_agent: "Open",
	in_progress: "Open",
	resolved: "Solved",
	closed: "Closed",
}

export function supportStatusLabel(status: SupportTicketStatus): string {
	return STATUS_LABELS[status] ?? status
}

/**
 * The ticket's status. `forCustomer` shows only open or finished, since
 * who's answering is the team's business.
 */
export function SupportStatusBadge({
	status,
	forCustomer = false,
}: {
	status: SupportTicketStatus
	forCustomer?: boolean
}) {
	if (forCustomer) {
		return (
			<Badge
				variant={status === "resolved" || status === "closed" ? "outline" : "secondary"}
				className={cn(
					"shrink-0",
					(status === "resolved" || status === "closed") && "text-muted-foreground"
				)}>
				{CUSTOMER_STATUS_LABELS[status] ?? status}
			</Badge>
		)
	}

	return (
		<Badge
			variant={status === "open" ? "secondary" : "outline"}
			className={cn(
				"shrink-0",
				status === "needs_agent" &&
					"border-transparent bg-amber-500/15 text-amber-700 dark:text-amber-400",
				status === "in_progress" &&
					"border-transparent bg-sky-500/15 text-sky-700 dark:text-sky-400",
				(status === "resolved" || status === "closed") &&
					"text-muted-foreground"
			)}>
			{supportStatusLabel(status)}
		</Badge>
	)
}

export function formatSupportTime(iso: string): string {
	const date = new Date(iso)
	const sameDay = date.toDateString() === new Date().toDateString()

	return date.toLocaleString(undefined, {
		...(sameDay ? {} : { day: "numeric", month: "short" }),
		hour: "numeric",
		minute: "2-digit",
	})
}

/**
 * The read receipt for the last message in a conversation: when the other
 * side opened it, if they have since it was sent. Only the last message
 * gets one, since an answer below a message already shows it was read.
 */
export function supportSeenAt(
	messages: SupportMessage[],
	mine: (message: SupportMessage) => boolean,
	readAt: string | null
): { messageId: string; at: string } | null {
	const last = messages.at(-1)

	// Read times are to the second, so a message from the same second as
	// the read counts as seen (as on the server's unread check).
	if (
		!last ||
		!readAt ||
		!mine(last) ||
		new Date(readAt).getTime() < Math.floor(new Date(last.createdAt).getTime() / 1000) * 1000
	) {
		return null
	}

	return { messageId: last.id, at: readAt }
}

/**
 * One chat bubble. `mine` puts it on the right in the primary colour: the
 * customer's own messages in the app, the team's replies in the admin inbox.
 * Without an `authorLabel`, replies are labelled the way the customer sees them.
 * `seenAt` adds a read receipt under it.
 */
export function SupportMessageBubble({
	message,
	mine,
	authorLabel,
	seenAt,
}: {
	message: SupportMessage
	mine: boolean
	authorLabel?: string
	seenAt?: string | null
}) {
	return (
		<div className={cn("flex flex-col gap-1", mine ? "items-end" : "items-start")}>
			<div
				className={cn(
					"max-w-[85%] rounded-2xl px-3.5 py-2 text-sm whitespace-pre-wrap wrap-break-word",
					mine
						? "rounded-br-sm bg-primary text-primary-foreground"
						: "rounded-bl-sm bg-muted text-foreground"
				)}>
				{message.body}
			</div>
			<span className="px-1 text-[11px] text-muted-foreground">
				{authorLabel ?? AUTHOR_LABELS[message.author]} ·{" "}
				{formatSupportTime(message.createdAt)}
				{seenAt && (
					<>
						{" · "}
						<CheckCheck className="inline size-3 align-[-2px] text-sky-500" />{" "}
						Seen {formatSupportTime(seenAt)}
					</>
				)}
			</span>
		</div>
	)
}

export function TypingIndicator() {
	return (
		<div
			className="flex items-start"
			aria-label="Black Gallery is typing">
			<div className="flex gap-1 rounded-2xl rounded-bl-sm bg-muted px-3.5 py-3">
				{[0, 150, 300].map((delay) => (
					<span
						key={delay}
						className="size-1.5 animate-bounce rounded-full bg-muted-foreground/60"
						style={{ animationDelay: `${delay}ms` }}
					/>
				))}
			</div>
		</div>
	)
}

/** Enter sends, Shift+Enter adds a new line. */
export function SupportComposer({
	onSend,
	sending,
	placeholder = "Type your message…",
	maxLength = 2000,
	autoFocus = false,
	draft = null,
	actions,
}: {
	onSend: (message: string) => Promise<unknown> | void
	sending: boolean
	placeholder?: string
	maxLength?: number
	autoFocus?: boolean
	/** Replaces what's in the box each time a new object is passed. */
	draft?: { body: string } | null
	/** Extra buttons shown before the message box. */
	actions?: ReactNode
}) {
	const [value, setValue] = useState("")

	useEffect(() => {
		if (draft) {
			setValue(draft.body)
		}
	}, [draft])

	async function submit(event?: FormEvent) {
		event?.preventDefault()

		const message = value.trim()

		if (!message || sending) {
			return
		}

		setValue("")

		try {
			await onSend(message)
		} catch {
			// Keep what they wrote so they can try again.
			setValue(message)
		}
	}

	function handleKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
		if (event.key === "Enter" && !event.shiftKey) {
			event.preventDefault()
			submit()
		}
	}

	return (
		<form
			onSubmit={submit}
			className="flex items-end gap-2 border-t bg-background p-3">
			{actions}
			{/* Message Start */}
			<textarea
				className="max-h-32 min-h-10 flex-1 resize-none rounded-xl border bg-transparent px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
				rows={1}
				value={value}
				maxLength={maxLength}
				placeholder={placeholder}
				autoFocus={autoFocus}
				onChange={(event) => setValue(event.target.value)}
				onKeyDown={handleKeyDown}
			/>
			{/* Message End */}
			<Button
				type="submit"
				size="icon"
				className="size-10 shrink-0 rounded-xl"
				disabled={sending || !value.trim()}
				aria-label="Send">
				{sending ? <Spinner className="size-4" /> : <SendHorizontal />}
			</Button>
		</form>
	)
}
