import { useQueryClient } from "@tanstack/react-query"
import { useState } from "react"
import TermsConsent from "@/components/legal/terms-consent"
import { Button } from "@/components/ui/button"
import {
	Dialog,
	DialogContent,
	DialogDescription,
	DialogFooter,
	DialogHeader,
	DialogTitle,
} from "@/components/ui/dialog"
import { Spinner } from "@/components/ui/spinner"
import { useApp } from "@/contexts/AppContext"
import { useLogout } from "@/hooks/use-logout"
import Axios from "@/lib/axios"
import { LEGAL } from "@/lib/legal"
import toast from "@/lib/toast"

const TERMS_ERROR = "Please accept the Terms of Service and Privacy Policy to continue."

/**
 * Asks a signed in user who hasn't accepted the current terms (accounts
 * made before they existed, or after an update) to accept them. It can't be
 * dismissed: the only ways out are accepting or logging out.
 */
export default function TermsAcceptanceModal() {
	const { auth } = useApp()
	const queryClient = useQueryClient()
	const { logout, loggingOut } = useLogout()

	const [termsAccepted, setTermsAccepted] = useState(false)
	const [error, setError] = useState("")
	const [processing, setProcessing] = useState(false)

	function accept() {
		if (!termsAccepted) {
			setError(TERMS_ERROR)

			return
		}

		setProcessing(true)

		Axios.post("api/terms/accept", { terms: true })
			.then(() => queryClient.invalidateQueries({ queryKey: ["auth"] }))
			.catch(() => toast.error("Couldn't save that. Please try again."))
			.finally(() => setProcessing(false))
	}

	return (
		<Dialog open={Boolean(auth?.mustAcceptTerms)}>
			<DialogContent
				showCloseButton={false}
				onEscapeKeyDown={(event) => event.preventDefault()}
				onPointerDownOutside={(event) => event.preventDefault()}
				onInteractOutside={(event) => event.preventDefault()}>
				<DialogHeader>
					<DialogTitle>Our terms have been updated</DialogTitle>
					<DialogDescription>
						We've published new Terms of Service and a Privacy Policy for{" "}
						{LEGAL.appName} (last updated {LEGAL.lastUpdated}). Please read and
						accept them to keep using your account.
					</DialogDescription>
				</DialogHeader>

				{/* Terms Start */}
				<TermsConsent
					checked={termsAccepted}
					onCheckedChange={(checked) => {
						setTermsAccepted(checked)
						setError("")
					}}
					error={error}
				/>
				{/* Terms End */}

				<DialogFooter className="gap-2">
					<Button
						variant="ghost"
						disabled={loggingOut || processing}
						onClick={logout}>
						Log out
					</Button>
					<Button
						disabled={processing || loggingOut}
						onClick={accept}>
						{processing && <Spinner />}
						Accept and continue
					</Button>
				</DialogFooter>
			</DialogContent>
		</Dialog>
	)
}
