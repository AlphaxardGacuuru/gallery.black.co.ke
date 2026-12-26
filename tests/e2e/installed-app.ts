import { test as base, type BrowserContext } from "@playwright/test"

/**
 * Signed-in phones only get the app once it's installed (MobileInstallGate),
 * so the smoke tests run as the installed app: iOS's navigator.standalone flag is
 * one of the two signals isStandalone() reads. Running installed also brings
 * up the notifications prompt, so it starts dismissed for the visit, the
 * same as tapping "Not now".
 */
export async function runAsInstalledApp(
	context: BrowserContext
): Promise<void> {
	await context.addInitScript(() => {
		Object.defineProperty(navigator, "standalone", { get: () => true })
		sessionStorage.setItem("notifications-prompt-dismissed", "1")
	})
}

export const test = base.extend({
	context: async ({ context }, use) => {
		await runAsInstalledApp(context)
		await use(context)
	},
})

export { expect } from "@playwright/test"
