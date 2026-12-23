import type { ReactNode } from "react"
import { cn } from "@/lib/utils"

type Props = {
	src: string
	alt: string
	/** Width / height. Clamped so very wide or tall shots still hang neatly. */
	aspectRatio: number
	/** The little museum label under the frame. */
	caption?: ReactNode
	className?: string
}

/**
 * A photo hung like a print: a dark moulding, a cream mat with a bevelled
 * window, and a soft shadow on the wall behind it.
 */
export function FramedPhoto({
	src,
	alt,
	aspectRatio,
	caption,
	className,
}: Props) {
	return (
		<figure className={cn("flex flex-col items-center gap-3", className)}>
			{/* Moulding */}
			<div className="w-full rounded-[3px] bg-linear-to-br from-neutral-700 via-neutral-950 to-neutral-800 p-2 shadow-[0_22px_40px_-18px_rgba(0,0,0,0.55),0_2px_4px_rgba(0,0,0,0.25)] ring-1 ring-black/60 sm:p-2.5 dark:from-neutral-500 dark:via-neutral-800 dark:to-neutral-600 dark:shadow-[0_22px_40px_-18px_rgba(0,0,0,0.9)] dark:ring-white/15">
				{/* Mat */}
				<div className="bg-[#f6f3ec] p-3 shadow-[inset_0_2px_6px_rgba(0,0,0,0.35)] sm:p-5 dark:bg-[#e8e4da]">
					{/* Bevelled window */}
					<div className="overflow-hidden shadow-[0_0_0_1px_rgba(0,0,0,0.08),0_1px_0_1px_rgba(255,255,255,0.9)]">
						<img
							src={src}
							alt={alt}
							loading="lazy"
							style={{
								aspectRatio: Math.min(Math.max(aspectRatio, 0.75), 1.4),
							}}
							className="block h-auto w-full object-cover"
						/>
					</div>
				</div>
			</div>
			{caption && (
				<figcaption className="rounded-[2px] border border-border/70 bg-background/80 px-3 py-1.5 text-center text-xs shadow-sm backdrop-blur-sm">
					{caption}
				</figcaption>
			)}
		</figure>
	)
}
