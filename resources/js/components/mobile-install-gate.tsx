import { CheckCircle2, Download } from "lucide-react"
import { useMemo, useState, type ReactNode } from "react"
import { useLocation } from "@tanstack/react-router"
import AppLogo from "@/components/app-logo"
import LegalLinks from "@/components/legal/legal-links"
import ManualInstallSteps from "@/components/manual-install-steps"
import { Button } from "@/components/ui/button"
import { Spinner } from "@/components/ui/spinner"
import { useApp } from "@/contexts/AppContext"
import { usePwaInstall } from "@/hooks/use-pwa-install"
import { isCrawler, isMobileDevice, isStandalone } from "@/lib/device"
import { getManualInstallGuide } from "@/lib/manual-install"

// Pages opened from outside the app that have to work in the browser: the
// Google sign-in return, links from emails (reset password, verify email),
// and the legal pages the install screen links to.
const OPEN_IN_BROWSER = [
	/^\/socialite-callback/,
	/^\/reset-password\//,
	/^\/email\/verify/,
	/^\/terms$/,
	/^\/privacy$/,
]

/**
 * On phones and tablets signed-in users only get the app installed: in a
 * browser tab every page except OPEN_IN_BROWSER is replaced by the install
 * screen, which can't be dismissed. Guests browse and sign in as usual, and
 * desktop browsers are left alone.
 */
export function MobileInstallGate({ children }: { children: ReactNode }) {
	const { pathname } = useLocation()
	const { auth } = useApp()

	// None of these can change during a visit (installing opens a new
	// window rather than turning this tab into the app).
	const mustInstall = useMemo(
		() => isMobileDevice() && !isStandalone() && !isCrawler(),
		[]
	)

	if (
		!mustInstall ||
		!auth ||
		OPEN_IN_BROWSER.some((path) => path.test(pathname))
	) {
		return children
	}

	return <InstallScreen />
}

function InstallScreen() {
	const { canInstall, install, isInstalled } = usePwaInstall()
	const [processing, setProcessing] = useState(false)
	const manualGuide = useMemo(
		() => getManualInstallGuide({ includeBrowserMenu: true }),
		[]
	)

	async function handleInstall() {
		setProcessing(true)

		try {
			await install()
		} finally {
			setProcessing(false)
		}
	}

	return (
		<div className="flex min-h-svh flex-col items-center justify-between gap-8 bg-background px-4 py-10 text-foreground">
			<AppLogo className="h-14 w-auto" />

			<div className="flex w-full max-w-sm flex-col items-center gap-6 text-center">
				<div className="flex size-16 items-center justify-center rounded-full bg-primary/10">
					{isInstalled ? (
						<CheckCircle2 className="size-8 text-primary" />
					) : (
						<Download className="size-8 text-primary" />
					)}
				</div>

				{isInstalled ? (
					<div className="space-y-2">
						<h1 className="text-2xl font-bold tracking-tight">
							Black Gallery is installed
						</h1>
						<p className="text-sm text-muted-foreground">
							Open it from your home screen to carry on.
						</p>
					</div>
				) : (
					<>
						<div className="space-y-2">
							<h1 className="text-2xl font-bold tracking-tight">
								Install Black Gallery to continue
							</h1>
							<p className="text-sm text-muted-foreground">
								On phones and tablets, Black Gallery runs as an app from your
								home screen. It takes a few seconds and gets you notified about
								likes, results and payouts.
							</p>
						</div>

						{canInstall ? (
							<Button
								type="button"
								size="lg"
								className="w-full"
								disabled={processing}
								onClick={() => void handleInstall()}>
								{processing && <Spinner className="size-4" />}
								Install app
							</Button>
						) : (
							manualGuide && (
								<ManualInstallSteps
									guide={manualGuide}
									className="w-full rounded-xl border bg-card p-4"
								/>
							)
						)}
					</>
				)}
			</div>

			<LegalLinks />
		</div>
	)
}
