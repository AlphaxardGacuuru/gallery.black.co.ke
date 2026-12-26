// Phones and tablets, whatever their screen width. A tablet in landscape is
// wider than the useIsMobile() breakpoint but still installs the app from the
// browser the same way a phone does, so install and notification prompts go
// by the device rather than the viewport.
const MOBILE_USER_AGENT =
	/Android|iPhone|iPad|iPod|Mobile|Silk|Kindle|Opera Mini/i

// Search engines' smartphone crawlers have to see the real pages, not the
// install screen.
const CRAWLER_USER_AGENT =
	/bot|crawler|spider|crawling|Lighthouse|Google-InspectionTool/i

export function isMobileDevice(): boolean {
	if (typeof window === "undefined") {
		return false
	}

	const ua = navigator.userAgent

	// iPadOS reports itself as a Mac, but Macs don't have touch screens.
	const isIpad = /Macintosh/.test(ua) && navigator.maxTouchPoints > 1
	const isTouchOnly = window.matchMedia(
		"(pointer: coarse) and (hover: none)"
	).matches

	return MOBILE_USER_AGENT.test(ua) || isIpad || isTouchOnly
}

export function isCrawler(): boolean {
	return (
		typeof navigator !== "undefined" &&
		CRAWLER_USER_AGENT.test(navigator.userAgent)
	)
}

/** Running from the home screen rather than in a browser tab. */
export function isStandalone(): boolean {
	if (typeof window === "undefined") {
		return false
	}

	return (
		window.matchMedia("(display-mode: standalone)").matches ||
		("standalone" in navigator &&
			Boolean((navigator as Navigator & { standalone?: boolean }).standalone))
	)
}
