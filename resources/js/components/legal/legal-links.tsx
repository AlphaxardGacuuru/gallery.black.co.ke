import { cn } from "@/lib/utils"

type Props = {
	className?: string
	/** Prefix sentence shown before the links, e.g. on the log in screen. */
	notice?: string
}

/** Links to the terms and privacy policy, for footers and auth screens. */
export default function LegalLinks({ className, notice }: Props) {
	return (
		<p className={cn("text-center text-xs text-muted-foreground", className)}>
			{notice && <>{notice} </>}
			<a
				href="/terms"
				className="underline underline-offset-4 hover:text-foreground">
				Terms of Service
			</a>
			{notice ? " and " : " · "}
			<a
				href="/privacy"
				className="underline underline-offset-4 hover:text-foreground">
				Privacy Policy
			</a>
			{notice && "."}
		</p>
	)
}
