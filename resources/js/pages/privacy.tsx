import LegalDocument, { type LegalSection } from "@/components/legal/legal-document"
import { LEGAL } from "@/lib/legal"

const sections: LegalSection[] = [
	{
		id: "who-we-are",
		title: "Who we are",
		body: (
			<p>
				{LEGAL.appName} is operated by {LEGAL.operator} in Kenya. We are the data
				controller for the personal data described in this policy, and we process
				it in line with the Data Protection Act, 2019 and its regulations. For
				anything about your data, email{" "}
				<a href={`mailto:${LEGAL.privacyEmail}`}>{LEGAL.privacyEmail}</a>.
			</p>
		),
	},
	{
		id: "data-we-collect",
		title: "Data we collect",
		body: (
			<>
				<p>
					<strong>Account data:</strong> from Google when you sign in, your name,
					email address, profile photo and Google account ID. You may also give us
					your M-Pesa phone number (we also keep a one-way hash of it to match
					payments), a profile photo you upload, your gender, and your
					notification and other settings.
				</p>
				<p>
					<strong>Content:</strong> the photos and captions you enter, your likes
					and bookmarks, your challenge placements, and the messages you send
					through the Feedback chat.
				</p>
				<p>
					<strong>Payment and payout data:</strong> M-Pesa payments for extras,
					photos and phone confirmation fees, including the paying phone number,
					the payer name returned by M-Pesa, amounts and transaction references;
					and prizes, referral rewards and sale shares we pay you, including your
					Kopo Kopo recipient details and transfer records. We do not see or store
					your M-Pesa PIN.
				</p>
				<p>
					<strong>Usage and device data:</strong> your IP address and browser
					(user agent) each time you log in, the IP addresses your account uses
					each day, when you were last active, the pages you open and actions you
					take in the app (linked to a random ID stored in your browser, and to
					your account once you sign in), records of the emails we send you and
					whether they were delivered, and your push notification subscriptions.
				</p>
				<p>
					<strong>Referrals:</strong> who invited you, and the people you invite.
				</p>
			</>
		),
	},
	{
		id: "how-we-use",
		title: "How we use your data and our legal bases",
		body: (
			<ul>
				<li>
					<strong>To provide the Service</strong> (performance of our contract with
					you): your account, running challenges and ranking entries, processing
					payments, delivering bought photos, paying prizes, rewards and sale
					shares, support, and notifications about your account.
				</li>
				<li>
					<strong>To keep challenges fair and the Service safe</strong> (legitimate
					interests): detecting fake and duplicate accounts, fraud and manipulated
					likes, including by comparing M-Pesa numbers and IP addresses between
					accounts, and enforcing our Terms.
				</li>
				<li>
					<strong>To improve the Service</strong> (legitimate interests):
					understanding how features are used, fixing errors and monitoring
					performance.
				</li>
				<li>
					<strong>To meet legal obligations:</strong> keeping financial records,
					responding to lawful requests and handling copyright notices.
				</li>
				<li>
					<strong>With your consent:</strong> push notifications and optional
					emails. You can withdraw consent at any time in Settings, with the
					unsubscribe link in any email, or in your browser.
				</li>
			</ul>
		),
	},
	{
		id: "automated",
		title: "Automated decisions and AI",
		body: (
			<>
				<p>
					<strong>Sign-up screening:</strong> when you create an account, we send
					your name and email address, and the names, emails, join dates and
					shared-network status of similar existing accounts, to Google's Gemini AI
					service, which suggests whether your account looks fake or like a second
					account of someone already signed up. If it does, your account is flagged
					automatically and cannot like photos until you add an M-Pesa phone number.
					Adding a valid number lifts the flag at once. This screening does not
					stop you entering challenges, winning or being paid.
				</p>
				<p>
					Under section 35 of the Data Protection Act, 2019 you have the right not
					to be subject to a decision based solely on automated processing that
					significantly affects you. Flags that hold prizes or payouts, block
					entries or stop your likes counting are only applied by a member of our
					team, who reviews any dispute. If you want a person to review an
					automatic flag instead of adding a phone number, contact us through the
					Feedback chat or at{" "}
					<a href={`mailto:${LEGAL.privacyEmail}`}>{LEGAL.privacyEmail}</a>.
				</p>
				<p>
					<strong>Support:</strong> messages you send through the Feedback chat are
					answered first by an AI assistant (Google Gemini). To help you, it is
					given details from your account, such as your recent payments, wins,
					payouts, referrals and whether your account is flagged. A member of our
					team can read the conversation and take over at any time, and does so
					when the assistant cannot help or you ask for a person.
				</p>
			</>
		),
	},
	{
		id: "public",
		title: "What other people can see",
		body: (
			<p>
				Your name, profile photo, verified badge, the photos and captions you enter,
				their likes, your placements, prizes won and leaderboard rank can be seen by
				other users. Photos in challenges can also be seen by visitors without an
				account. When someone likes your photo you may be told who it was, and they
				may be told when you like theirs. Your email address, phone number, payments
				and bookmarks are not shown to other users. Buyers of your photos can
				download the full-resolution files.
			</p>
		),
	},
	{
		id: "sharing",
		title: "Who we share data with",
		body: (
			<>
				<p>
					We do not sell your personal data. We share it only with service
					providers who process it on our behalf under contract, and only as needed:
				</p>
				<ul>
					<li>
						Google, for Google sign-in, and Google Gemini, for sign-up screening and
						support replies;
					</li>
					<li>Kopo Kopo and Safaricom, for M-Pesa payments and payouts;</li>
					<li>Mailgun, to send emails;</li>
					<li>
						browser push services (such as Google, Apple and Mozilla), to deliver
						push notifications;
					</li>
					<li>
						our hosting provider, and Laravel Nightwatch for error and performance
						monitoring;
					</li>
					<li>Bunny Fonts, which serves the fonts used by the app; and</li>
					<li>
						Unsplash, from which we load some sample photos (we do not send them
						your personal data).
					</li>
				</ul>
				<p>
					We may also disclose data when required by law, a court order or a
					lawful request from a public authority, or to protect the rights and
					safety of our users or the public.
				</p>
			</>
		),
	},
	{
		id: "transfers",
		title: "Transfers outside Kenya",
		body: (
			<p>
				Some of our providers store or process data outside Kenya, for example in
				the European Union or the United States. When we transfer data abroad we do
				so in line with Part VI of the Data Protection Act, 2019, relying on
				providers that offer appropriate safeguards for personal data.
			</p>
		),
	},
	{
		id: "retention",
		title: "How long we keep data",
		body: (
			<ul>
				<li>
					Account data and content: for as long as your account is open. When you
					delete your account we delete it, except where we must keep it.
				</li>
				<li>
					Payment, prize and payout records: up to 7 years, to meet tax and
					accounting obligations.
				</li>
				<li>
					Log in history and daily IP records: 180 days. Page view records: 90
					days, after which only daily totals are kept. Email delivery records: 90
					days.
				</li>
				<li>
					Debugging logs: up to 30 days. Backups are overwritten on a rolling
					basis.
				</li>
			</ul>
		),
	},
	{
		id: "security",
		title: "How we protect your data",
		body: (
			<p>
				We use encryption in transit (HTTPS), hashed passwords, optional two-factor
				authentication, access controls and monitoring to protect your data. No
				system is perfectly secure. If a breach is likely to put you at risk, we
				will notify you and the Office of the Data Protection Commissioner as the
				law requires.
			</p>
		),
	},
	{
		id: "rights",
		title: "Your rights",
		body: (
			<>
				<p>Under the Data Protection Act, 2019 you have the right to:</p>
				<ul>
					<li>be informed of how your data is used;</li>
					<li>access the personal data we hold about you;</li>
					<li>have inaccurate or misleading data corrected;</li>
					<li>have your data deleted;</li>
					<li>object to or restrict processing of your data;</li>
					<li>receive your data in a portable format;</li>
					<li>
						not be subject to a decision based solely on automated processing (see
						"Automated decisions and AI"); and
					</li>
					<li>withdraw consent where we rely on it.</li>
				</ul>
				<p>
					You can update most details and delete your account in Settings. For a
					copy of your data or anything else, email{" "}
					<a href={`mailto:${LEGAL.privacyEmail}`}>{LEGAL.privacyEmail}</a>. We will
					respond within the time the law requires. If you are not satisfied, you
					can complain to the Office of the Data Protection Commissioner at{" "}
					<a
						href="https://www.odpc.go.ke"
						target="_blank"
						rel="noreferrer">
						www.odpc.go.ke
					</a>
					.
				</p>
			</>
		),
	},
	{
		id: "cookies",
		title: "Cookies and local storage",
		body: (
			<>
				<p>
					We use only the cookies and browser storage needed to run the Service:
				</p>
				<ul>
					<li>session and security (XSRF) cookies that keep you logged in;</li>
					<li>your log in token, saved in your browser's local storage;</li>
					<li>your theme and sidebar preferences;</li>
					<li>a referral cookie and stored code that remember who invited you; and</li>
					<li>
						a random ID in local storage that links the pages you view to your
						account once you sign in (our own usage records, see above).
					</li>
				</ul>
				<p>
					We do not use advertising or third-party tracking cookies. You can clear
					cookies and site data in your browser at any time, which will log you
					out.
				</p>
			</>
		),
	},
	{
		id: "children",
		title: "Children",
		body: (
			<p>
				The Service is meant for people aged 18 and over. Anyone younger may only use
				it with the consent and supervision of a parent or guardian. If you believe a
				child has given us personal data without that consent, contact us and we
				will delete it.
			</p>
		),
	},
	{
		id: "changes",
		title: "Changes to this policy",
		body: (
			<p>
				We may update this policy from time to time. We will post the new version
				here and update the date above. For material changes we will also notify
				you in the app or by email.
			</p>
		),
	},
]

export default function Privacy() {
	return (
		<LegalDocument
			title="Privacy Policy"
			intro={
				<p>
					This policy explains what personal data {LEGAL.appName} collects, why, who
					we share it with and the rights you have over it.
				</p>
			}
			sections={sections}
		/>
	)
}
