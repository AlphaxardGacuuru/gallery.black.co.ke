// Components
import { Head } from "@/lib/spa"
import { CheckCircle2, CircleAlert } from "lucide-react"
import { useState } from "react"
import { Link } from "@/components/ui/link"
import { Button } from "@/components/ui/button"
import { Spinner } from "@/components/ui/spinner"
import { useApp } from "@/contexts/AppContext"
import axios from "@/lib/axios"
import { logout } from "@/routes"
import { send } from "@/routes/verification"

// Set by EmailVerificationPromptController after the email's link is opened.
type LinkStatus = "verified" | "invalid" | null

function linkStatus(): LinkStatus {
	const status = new URLSearchParams(window.location.search).get("status")

	return status === "verified" || status === "invalid" ? status : null
}

export default function VerifyEmail({ status }: { status?: string }) {
	const { auth } = useApp()
	const [processing, setProcessing] = useState(false)
	const result = linkStatus()

	async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
		event.preventDefault()
		setProcessing(true)
		try {
			const { action, method } = send.form()
			const response = await axios.request({ url: action, method })
			const finalUrl = (response.request as XMLHttpRequest | null)?.responseURL
			if (finalUrl) {
				window.location.assign(finalUrl)
			}
		} finally {
			setProcessing(false)
		}
	}

	if (result === "verified") {
		return (
			<>
				<Head title="Email verified" />

				<div className="flex flex-col items-center gap-3 text-center">
					<CheckCircle2 className="size-10 text-green-600" />
					<p className="font-medium">Your email address is verified.</p>
					<p className="text-sm text-muted-foreground">
						You can close this page and carry on in Black Gallery.
					</p>
					<Link
						href="/compete"
						variant="outline">
						Go to this week&apos;s challenge
					</Link>
				</div>
			</>
		)
	}

	return (
		<>
			<Head title="Email verification" />

			{result === "invalid" && (
				<div className="mb-4 flex items-start gap-2 rounded-md border border-destructive/40 p-3 text-left text-sm">
					<CircleAlert className="mt-0.5 size-4 shrink-0 text-destructive" />
					<p>
						This verification link has expired or isn&apos;t valid.
						{auth
							? " Send yourself a new one below."
							: " Sign in to send yourself a new one."}
					</p>
				</div>
			)}

			{status === "verification-link-sent" && (
				<div className="mb-4 text-center text-sm font-medium text-green-600">
					A new verification link has been sent to the email address you
					provided during registration.
				</div>
			)}

			{auth ? (
				<form
					onSubmit={handleSubmit}
					className="space-y-6 text-center">
					<Button
						disabled={processing}
						variant="muted">
						{processing && <Spinner />}
						Resend verification email
					</Button>

					<Link
						href={logout().url}
						variant="text"
						size="none"
						className="mx-auto block text-sm">
						Log out
					</Link>
				</form>
			) : (
				<Link
					href="/login"
					variant="outline"
					className="mx-auto flex w-fit">
					Sign in
				</Link>
			)}
		</>
	)
}

VerifyEmail.layout = {
	title: "Verify email",
	description: "Confirm the email address on your account.",
}
