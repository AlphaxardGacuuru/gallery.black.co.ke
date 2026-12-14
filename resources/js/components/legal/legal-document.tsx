import { ArrowLeft } from "lucide-react"
import type { ReactNode } from "react"
import { GlassCard } from "@/components/ui/glass-card"
import { Link } from "@/components/ui/link"
import { LEGAL } from "@/lib/legal"
import { Head } from "@/lib/spa"

export type LegalSection = {
	id: string
	title: string
	body: ReactNode
}

type Props = {
	title: string
	intro: ReactNode
	sections: LegalSection[]
}

/** A long-form legal page (terms, privacy) with a numbered table of contents. */
export default function LegalDocument({ title, intro, sections }: Props) {
	return (
		<>
			<Head title={`${title} | ${LEGAL.appName}`} />

			<div className="mx-auto w-full max-w-4xl lg:px-6">
				<div className="mb-4">
					<Link
						href="/"
						variant="ghost"
						size="sm">
						<ArrowLeft />
						Back
					</Link>
				</div>

				<h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
				<p className="mt-1 text-sm text-muted-foreground">
					Last updated {LEGAL.lastUpdated}
				</p>

				<GlassCard className="mt-6 p-6 sm:p-8">
					<div className="space-y-3 text-sm leading-7 [&_a]:underline [&_a]:underline-offset-4">
						{intro}
					</div>

					<nav
						aria-label="Contents"
						className="mt-6 rounded-2xl border border-border/60 p-4">
						<p className="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-muted-foreground">
							Contents
						</p>
						<ol className="grid list-decimal gap-1 pl-5 text-sm sm:grid-cols-2">
							{sections.map((section) => (
								<li key={section.id}>
									<a
										href={`#${section.id}`}
										className="hover:underline">
										{section.title}
									</a>
								</li>
							))}
						</ol>
					</nav>

					{sections.map((section, index) => (
						<section
							key={section.id}
							id={section.id}
							className="mt-8 scroll-mt-20">
							<h2 className="text-lg font-semibold tracking-tight">
								{index + 1}. {section.title}
							</h2>
							<div className="mt-2 space-y-3 text-sm leading-7 text-foreground/90 [&_a]:underline [&_a]:underline-offset-4 [&_li]:mt-1 [&_ul]:list-disc [&_ul]:pl-5">
								{section.body}
							</div>
						</section>
					))}
				</GlassCard>
			</div>
		</>
	)
}
