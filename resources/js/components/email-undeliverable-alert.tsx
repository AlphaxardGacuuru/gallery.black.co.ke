import { useState } from "react"
import { useQueryClient } from "@tanstack/react-query"
import NotificationPreferencesController from "@/actions/App/Http/Controllers/Settings/NotificationPreferencesController"
import { errorMessage } from "@/components/photos/upload-errors"
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import { Spinner } from "@/components/ui/spinner"
import { useApp } from "@/contexts/AppContext"
import Axios from "@/lib/axios"
import toast from "@/lib/toast"

/**
 * Shown once Mailgun reported the user's address as bad (it bounced, or the
 * inbox stayed full) and emails stopped. The address comes from Google and
 * can't be changed here, so the user fixes their inbox and starts emails
 * again. If it still bounces, this comes back.
 */
export function EmailUndeliverableAlert() {
	const { auth } = useApp()
	const queryClient = useQueryClient()
	const [processing, setProcessing] = useState(false)

	async function handleResume() {
		setProcessing(true)

		try {
			await Axios.post(NotificationPreferencesController.resumeEmail.url())
			await queryClient.invalidateQueries({ queryKey: ["auth"] })
			toast.success("Emails will start again")
		} catch (error) {
			toast.error("Couldn't start emails again", {
				description: errorMessage(error, "Please try again."),
			})
		} finally {
			setProcessing(false)
		}
	}

	return (
		<Alert variant="destructive">
			<AlertTitle>We can&apos;t email you</AlertTitle>
			<AlertDescription className="space-y-3">
				<p>
					Emails to {auth?.email} keep bouncing, so we&apos;ve stopped sending
					them.
					{auth?.emailUndeliverableReason &&
						` ${auth.emailUndeliverableReason}`}{" "}
					If your inbox was full, free up some space, then start them again. You
					still get notifications in the app.
				</p>
				<Button
					type="button"
					size="sm"
					variant="outline"
					disabled={processing}
					onClick={handleResume}>
					{processing && <Spinner className="size-4" />}
					Start emails again
				</Button>
			</AlertDescription>
		</Alert>
	)
}
