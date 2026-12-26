import { CheckCircle2 } from "lucide-react"
import { useQueryClient } from "@tanstack/react-query"
import { useEffect, useRef } from "react"
import {
	SupportComposer,
	SupportMessageBubble,
	TypingIndicator,
} from "@/components/support/support-message"
import { Button } from "@/components/ui/button"
import { Skeleton } from "@/components/ui/skeleton"
import { useApp } from "@/contexts/AppContext"
import toast from "@/lib/toast"
import {
	isAwaitingReply,
	useCloseSupportTicket,
	useSendSupportMessage,
	useSupportConversation,
} from "@/queries/support"

const SUGGESTIONS = [
	"How do I enter this week's challenge?",
	"I paid but nothing unlocked",
	"When will I get my prize?",
	"How do referrals work?",
]

function errorMessage(error: unknown): string {
	const response = (
		error as { response?: { status?: number; data?: { message?: string } } }
	)?.response

	if (response?.status === 429) {
		return "You're sending messages too quickly. Wait a minute and try again."
	}

	return response?.data?.message ?? "Couldn't send your message. Try again."
}

function Greeting() {
	const { auth } = useApp()
	const firstName = auth?.name?.split(" ")[0]

	return (
		<div className="flex items-start">
			<div className="max-w-[85%] rounded-2xl rounded-bl-sm bg-muted px-3.5 py-2 text-sm">
				Hi{firstName ? ` ${firstName}` : ""}! I'm the Black Gallery assistant.
				Ask me anything about the photo challenge, payments or your account.
			</div>
		</div>
	)
}

/**
 * The customer's help chat: one conversation holding their whole history,
 * which the admin sees too. The AI assistant answers, and quietly hands it
 * to the team when a person has to act. Both reply as Black Gallery, so
 * nothing here shows who's answering.
 */
export function SupportChat() {
	const { data: ticket, isLoading, isError } = useSupportConversation()
	const sendMessage = useSendSupportMessage()
	const close = useCloseSupportTicket(ticket?.id ?? "")
	const bottomRef = useRef<HTMLDivElement>(null)
	const queryClient = useQueryClient()

	const messages = ticket?.messages ?? []
	const awaitingReply =
		isAwaitingReply(ticket ?? undefined) || sendMessage.isPending
	const hasReply = messages.some((message) => message.author !== "user")
	const finished = ticket?.status === "resolved" || ticket?.status === "closed"

	useEffect(() => {
		bottomRef.current?.scrollIntoView({ block: "end" })
	}, [messages.length, awaitingReply])

	// Loading the conversation marks it read on the server, so refresh the
	// Feedback badge once each new reply is on screen.
	useEffect(() => {
		if (!ticket) {
			return
		}

		queryClient.invalidateQueries({ queryKey: ["support-pending"] })
	}, [ticket?.id, messages.length, queryClient])

	async function send(message: string) {
		try {
			await sendMessage.mutateAsync(message)
		} catch (error) {
			toast.error(errorMessage(error))
			throw error
		}
	}

	return (
		<div className="flex h-full flex-col">
			<div className="flex-1 space-y-4 overflow-y-auto p-4">
				{isLoading && <Skeleton className="h-24 rounded-xl" />}
				{isError && (
					<p className="text-sm text-muted-foreground">
						We couldn't load your conversation.
					</p>
				)}
				{!isLoading && !isError && <Greeting />}
				{messages.map((message) => (
					<SupportMessageBubble
						key={message.id}
						message={message}
						mine={message.author === "user"}
					/>
				))}
				{sendMessage.isPending && (
					<SupportMessageBubble
						mine
						message={{
							id: "pending",
							author: "user",
							body: sendMessage.variables ?? "",
							createdAt: new Date().toISOString(),
						}}
					/>
				)}
				{awaitingReply && (!ticket || ticket.status === "open") && (
					<TypingIndicator />
				)}

				{/* First-timers get a few questions to start from. */}
				{!isLoading && !isError && !ticket && !sendMessage.isPending && (
					<div className="flex flex-wrap gap-2 pt-2">
						{SUGGESTIONS.map((suggestion) => (
							<button
								key={suggestion}
								type="button"
								onClick={() => send(suggestion).catch(() => {})}
								className="rounded-full border px-3 py-1.5 text-xs transition-colors hover:bg-muted">
								{suggestion}
							</button>
						))}
					</div>
				)}
				<div ref={bottomRef} />
			</div>

			{ticket && !finished && hasReply && !awaitingReply && (
				<div className="flex flex-wrap justify-center gap-2 px-4 pb-2">
					<Button
						variant="muted"
						size="sm"
						disabled={close.isPending}
						onClick={() => close.mutate()}>
						<CheckCircle2 />
						That solved it
					</Button>
				</div>
			)}

			<SupportComposer
				onSend={send}
				sending={sendMessage.isPending}
				placeholder={ticket ? undefined : "Ask a question…"}
				autoFocus={!ticket}
			/>
		</div>
	)
}
