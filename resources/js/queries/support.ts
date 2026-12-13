import {
	useMutation,
	useQuery,
	useQueryClient,
} from "@tanstack/react-query"
import Axios from "@/lib/axios"

export type SupportTicketStatus =
	| "open"
	| "needs_agent"
	| "in_progress"
	| "resolved"
	| "closed"

export type SupportMessageAuthor = "user" | "assistant" | "agent"

export type SupportMessage = {
	id: string
	author: SupportMessageAuthor
	body: string
	createdAt: string
}

export type SupportTicket = {
	id: string
	number: string
	userId: string
	userName: string | null
	userAvatar: string | null
	userPhone: string | null
	category: string
	subject: string
	status: SupportTicketStatus
	createdAt: string
	lastActivityAt: string
	/** When the customer last opened the conversation. */
	userReadAt: string | null
	/** When someone on the support team last opened the conversation. */
	agentReadAt: string | null
	latestMessage?: SupportMessage | null
	messages?: SupportMessage[]
}

/**
 * The assistant replies in a background job, so after the customer writes
 * on a ticket it's still handling, the reply is on its way.
 */
export function isAwaitingReply(ticket: SupportTicket | undefined): boolean {
	const messages = ticket?.messages ?? []

	return ticket?.status === "open" && messages.at(-1)?.author === "user"
}

// Quick while the assistant is typing, slow while waiting on a person
// (who also triggers a push notification), off once it's settled.
function pollInterval(ticket: SupportTicket | null | undefined): number | false {
	if (!ticket) {
		return false
	}

	if (isAwaitingReply(ticket)) {
		return 2_000
	}

	if (ticket.status === "needs_agent" || ticket.status === "in_progress") {
		return 20_000
	}

	return false
}

/** What the badge on the floating Feedback button counts. `waiting` is
 *  only set for the admin: tickets waiting on a person. */
export type SupportPending = {
	unread: number
	waiting: number | null
}

export function useSupportPending() {
	return useQuery({
		queryKey: ["support-pending"],
		queryFn: () =>
			Axios.get<{ data: SupportPending }>("api/support-tickets/pending").then(
				(res) => res.data.data
			),
		refetchInterval: 60_000,
	})
}

/** The user's one conversation with its whole history, or null before
 *  they've written for the first time. */
export function useSupportConversation() {
	return useQuery({
		queryKey: ["support-conversation"],
		queryFn: () =>
			Axios.get<{ data: SupportTicket | null }>("api/support-tickets/mine").then(
				(res) => res.data.data
			),
		refetchInterval: (query) => pollInterval(query.state.data),
	})
}

/** Every write returns the whole conversation, so drop it straight in the
 *  cache. */
function useConversationMutation<Variables>(
	request: (variables: Variables) => Promise<SupportTicket>
) {
	const queryClient = useQueryClient()

	return useMutation({
		mutationFn: request,
		onSuccess: (ticket) => {
			queryClient.setQueryData(["support-conversation"], ticket)
		},
	})
}

/** Starts the conversation the first time, and adds to it after that. */
export function useSendSupportMessage() {
	return useConversationMutation((message: string) =>
		Axios.post<{ data: SupportTicket }>("api/support-tickets", {
			message,
		}).then((res) => res.data.data)
	)
}

export function useCloseSupportTicket(id: string) {
	return useConversationMutation<void>(() =>
		Axios.post<{ data: SupportTicket }>(`api/support-tickets/${id}/close`).then(
			(res) => res.data.data
		)
	)
}
