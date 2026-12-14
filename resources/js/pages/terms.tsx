import LegalDocument, { type LegalSection } from "@/components/legal/legal-document"
import { LEGAL } from "@/lib/legal"

const sections: LegalSection[] = [
	{
		id: "about",
		title: "About these terms",
		body: (
			<>
				<p>
					These Terms of Service ("Terms") are a binding agreement between you and{" "}
					{LEGAL.operator} ("we", "us"), the operator of {LEGAL.appName} at{" "}
					<a href={LEGAL.website}>{LEGAL.website}</a> (the "Service"). By continuing
					with Google, entering a challenge, buying anything or otherwise using the
					Service, you accept these Terms and our{" "}
					<a href="/privacy">Privacy Policy</a>. If you do not agree, do not use the
					Service.
				</p>
				<p>
					These Terms are governed by the laws of Kenya, including the Consumer
					Protection Act, 2012, the Copyright Act, 2001, the Data Protection Act,
					2019 and the Computer Misuse and Cybercrimes Act, 2018. Nothing in these
					Terms takes away rights you have under those laws that cannot be waived.
				</p>
			</>
		),
	},
	{
		id: "eligibility",
		title: "Eligibility and your account",
		body: (
			<>
				<p>
					You must be at least 18 years old to use the Service, or have the consent
					and supervision of a parent or legal guardian who accepts these Terms on
					your behalf. Entering challenges, paying, selling photos and receiving
					prizes or payouts are only for account holders aged 18 or over.
				</p>
				<ul>
					<li>
						You sign in with your Google account. Keep it and your devices secure.
						You are responsible for activity on your account. Tell us at once at{" "}
						<a href={`mailto:${LEGAL.supportEmail}`}>{LEGAL.supportEmail}</a> if
						you think it has been compromised.
					</li>
					<li>
						Keep one account only. Your M-Pesa phone number must be a Safaricom
						number registered to you, and each number can only be used on one
						account.
					</li>
					<li>
						Do not impersonate anyone, or create or use other accounts to like your
						own photos, boost your ranking or earn referral rewards.
					</li>
				</ul>
			</>
		),
	},
	{
		id: "challenges",
		title: "Photo challenges",
		body: (
			<>
				<p>
					We run a weekly photo challenge and a monthly leaderboard challenge. The
					start and end times, the number of free entries, the prizes for each place
					and the price of any extras are shown in the app before and during each
					challenge. Times are Nairobi time (EAT).
				</p>
				<ul>
					<li>
						<strong>Entries:</strong> you need an M-Pesa phone number on your profile
						to enter. Every photo you enter must be your own original work, taken by
						you. Do not enter photos taken by someone else, downloaded from the
						internet or generated or substantially altered by AI so as to mislead.
					</li>
					<li>
						<strong>People in your photos:</strong> you must have the consent of
						every identifiable person in your photo to post it and to let it be sold
						(see "Selling and buying photos"), and the consent of a parent or
						guardian for any child.
					</li>
					<li>
						<strong>Likes:</strong> each account can like a photo once, and likes
						cannot be taken back. Likes are frozen when the challenge ends.
					</li>
					<li>
						<strong>Winners:</strong> when a weekly challenge ends, entries are
						ranked by the number of likes they received, with ties going to the entry
						submitted first. The monthly leaderboard prizes go to the people at the
						top of the Leaderboard's Placements ranking when the month ends. Likes
						from flagged accounts do not count.
					</li>
					<li>
						<strong>Sample entries:</strong> to keep challenges active, some entries
						are sample photos from Unsplash posted by accounts we run. They are
						ranked like any other entry. If a sample entry places, no prize is paid
						for that place.
					</li>
					<li>
						<strong>Fair play:</strong> we may disqualify entries, discount likes,
						withhold or recover prizes and flag or close accounts where we reasonably
						believe there has been fraud, fake or duplicate accounts, bought or
						automated likes, or a breach of these Terms. You can dispute this as set
						out in "Account checks and flags".
					</li>
				</ul>
			</>
		),
	},
	{
		id: "content",
		title: "Your photos and the licence you give us",
		body: (
			<>
				<p>
					You keep the copyright in the photos and captions you post. You grant us a
					worldwide, non-exclusive, royalty-free licence to host, store, copy,
					resize, display and share them on and in connection with the Service,
					including on the Compete, Discover, Leaderboard and profile pages, in
					notifications, and to promote the Service and its challenges.
				</p>
				<p>
					Once a challenge has ended, you also authorise us to sell copies of the
					full-resolution photos in your entries to other users, on the terms in
					"Selling and buying photos". This licence ends when you delete the photo
					or your account, except for copies already sold, which buyers may keep
					using, and backups kept for a limited time. Entries cannot be changed or
					deleted after a challenge ends.
				</p>
				<p>By posting a photo you confirm that:</p>
				<ul>
					<li>
						you own it or hold every right and consent needed to post it and grant
						the licences above; and
					</li>
					<li>
						it does not infringe anyone's copyright, trade mark, privacy or other
						rights.
					</li>
				</ul>
			</>
		),
	},
	{
		id: "community",
		title: "Community rules",
		body: (
			<>
				<p>You must not use the Service to post, send or do anything that:</p>
				<ul>
					<li>infringes copyright or other intellectual property rights;</li>
					<li>
						is unlawful, defamatory, hateful, harassing, threatening or incites
						violence or discrimination;
					</li>
					<li>
						is sexually explicit, or sexualises or endangers children in any way;
					</li>
					<li>
						shows someone in a private situation, or shares their private
						information, without their consent;
					</li>
					<li>is spam, a scam, fraud or misleading;</li>
					<li>
						manipulates likes, rankings, payments or referrals, including through
						fake or duplicate accounts; or
					</li>
					<li>
						contains malware, or tries to break, overload, scrape or gain
						unauthorised access to the Service or other accounts.
					</li>
				</ul>
				<p>
					We may remove content and restrict, flag, suspend or close accounts that
					break these rules or the law, and we may report illegal content to the
					authorities.
				</p>
			</>
		),
	},
	{
		id: "checks",
		title: "Account checks and flags",
		body: (
			<>
				<p>
					To keep challenges fair, we check accounts for signs of fake or duplicate
					accounts. New sign-ups are screened automatically (see our{" "}
					<a href="/privacy#automated">Privacy Policy</a>), and our team reviews
					accounts that share an M-Pesa number or network with others.
				</p>
				<ul>
					<li>
						An account flagged by the automatic screening cannot like photos until
						it adds an M-Pesa phone number. Adding a valid number lifts that flag
						straight away.
					</li>
					<li>
						An account flagged by our team cannot like photos, enter challenges or
						buy extras, its likes do not count, its entries cannot win, and its
						prizes, referral rewards and sale payouts are held. We tell you when your
						account is flagged. You can dispute a flag by updating your M-Pesa phone
						number in Settings, or by contacting us, and a member of our team will
						review it.
					</li>
					<li>
						If you change your phone number, we may pause your account until you
						pay a small confirmation fee from the new number (the amount is shown in
						the app). This proves the number is a real M-Pesa line you control.
					</li>
				</ul>
			</>
		),
	},
	{
		id: "payments",
		title: "Payments, fees and refunds",
		body: (
			<>
				<p>
					Prices are shown in Kenya Shillings (KES) in the app before you pay. All
					payments are made by an M-Pesa prompt (STK push) sent to the number on your
					profile and processed by Kopo Kopo and Safaricom. We never see your M-Pesa
					PIN. You may pay for:
				</p>
				<ul>
					<li>extra entries and extra photo slots in the current challenge;</li>
					<li>full-resolution photos from past challenges; and</li>
					<li>the phone number confirmation fee described above.</li>
				</ul>
				<p>
					Extras only apply to the challenge they were bought for and do not carry
					over. Pay only through the prompt in the app: payments made directly to
					our till cannot be matched to your purchase.
				</p>
				<p>
					Because extras and photos are delivered immediately, payments are
					generally final and the phone confirmation fee is not refundable. If you
					were charged but did not receive what you paid for, were charged twice, or
					what you received is materially different from its description, contact us
					within 14 days with your M-Pesa confirmation code and our team will review
					it and credit or refund you where appropriate. This does not affect your
					rights under the Consumer Protection Act, 2012.
				</p>
			</>
		),
	},
	{
		id: "photo-sales",
		title: "Selling and buying photos",
		body: (
			<>
				<p>
					When photo sales are switched on, other users can buy the full-resolution
					originals of entries from ended challenges. Sample photos and your own
					photos cannot be bought.
				</p>
				<p>
					<strong>If you are the photographer:</strong> you receive a share of each
					sale price that we set, which we will tell you on request. Your share is
					sent to your M-Pesa number after the sale is paid.
				</p>
				<p>
					<strong>If you are the buyer:</strong> you get a perpetual,
					non-exclusive, non-transferable licence to download, keep, print and use
					the photo for your own personal purposes, including sharing it on your
					personal social media with credit to the photographer. Unless the
					photographer agrees otherwise in writing, you may not resell, sublicense
					or distribute the photo as a file, use it for advertising or other
					commercial purposes, claim it as your own work, or use it in a way that is
					unlawful or shows anyone in it in a false or offensive light. The
					photographer keeps the copyright.
				</p>
			</>
		),
	},
	{
		id: "payouts",
		title: "Prizes, payouts and tax",
		body: (
			<>
				<p>
					We send prizes, monthly leaderboard prizes, referral rewards and
					photographers' shares of sales through Kopo Kopo to the M-Pesa number on
					your account. A member of our team starts prize payouts after a challenge
					ends, so they may not be instant. We pay Kopo Kopo's transfer charge.
				</p>
				<ul>
					<li>
						You must have a valid M-Pesa number on your account to be paid. We are
						not responsible for payouts sent to a number you entered incorrectly.
					</li>
					<li>
						We may hold payouts while an account is flagged or under review, and
						withhold or recover amounts won or earned through fraud, fake accounts,
						refunded sales or content that infringes others' rights.
					</li>
					<li>
						You are responsible for declaring and paying any tax on prizes and
						earnings to the Kenya Revenue Authority. Where the law requires us to
						deduct tax before paying you, we will.
					</li>
				</ul>
			</>
		),
	},
	{
		id: "referrals",
		title: "Referral rewards",
		body: (
			<>
				<p>
					You can invite friends with your referral link in Settings. A friend
					counts as your referral only if they create a new account through your
					link. Existing accounts cannot be referred, and you cannot refer
					yourself.
				</p>
				<p>
					Rewards are paid for every complete batch of referrals, and any photo bonus
					for every complete batch of referred friends who post a photo, at the
					amounts shown in the app. Referrals of flagged, fake or duplicate accounts
					do not earn rewards. We may change or end the referral programme at any
					time, but we will pay rewards already earned under the rules in force at
					the time, unless they were earned through fraud.
				</p>
			</>
		),
	},
	{
		id: "copyright",
		title: "Copyright complaints",
		body: (
			<>
				<p>
					If you believe a photo on the Service infringes your copyright, email{" "}
					<a href={`mailto:${LEGAL.privacyEmail}`}>{LEGAL.privacyEmail}</a> with:
					your name and contact details, the work you own, the link to the photo
					you say infringes it, and a statement that the information is accurate
					and that you are the owner or are authorised to act for the owner.
				</p>
				<p>
					We will act on valid notices in line with section 35B of the Copyright
					Act, 2001, which may include removing the photo, stopping its sale and
					notifying the person who posted it, who may respond with a
					counter-notice. We close the accounts of repeat infringers.
				</p>
			</>
		),
	},
	{
		id: "support",
		title: "Support",
		body: (
			<p>
				Questions sent through the in-app Feedback chat are first answered by an AI
				assistant, which can make mistakes. Anything it cannot resolve, and any
				request for a person, is passed to a member of our team. The assistant
				cannot promise refunds, prizes or changes to your account on our behalf.
			</p>
		),
	},
	{
		id: "termination",
		title: "Suspension and closing your account",
		body: (
			<>
				<p>
					You can delete your account at any time from Settings. Deleting your
					account removes your profile and content as described in our{" "}
					<a href="/privacy">Privacy Policy</a>. Make sure any prizes or earnings
					owed to you have been paid before you delete your account, or contact us
					first.
				</p>
				<p>
					We may suspend, flag or close your account if you break these Terms, if
					required by law, or to protect users or the Service. Where reasonable, we
					will tell you why and give you a chance to respond.
				</p>
			</>
		),
	},
	{
		id: "liability",
		title: "Disclaimers and liability",
		body: (
			<>
				<p>
					The Service is provided "as is" and "as available". We work to keep it
					running and secure, but we do not promise it will be uninterrupted or
					error free. Photos and captions posted by users are their responsibility,
					not ours.
				</p>
				<p>
					To the extent the law allows, we are not liable for indirect or
					consequential loss, loss of profits, or loss of data, and our total
					liability to you for any claim is limited to the amount you paid us in
					the 12 months before the claim, or any prize or earnings owed to you,
					whichever is greater. Nothing in these Terms limits liability for fraud,
					for death or personal injury caused by negligence, or any liability that
					cannot be limited under Kenyan law.
				</p>
				<p>
					You agree to compensate us for claims brought by others arising from
					photos you post or your breach of these Terms.
				</p>
			</>
		),
	},
	{
		id: "changes",
		title: "Changes to the Service and these Terms",
		body: (
			<p>
				We may update these Terms, prizes, prices and challenge rules to reflect
				changes to the Service or the law. Changes to a challenge's prizes or rules
				will not apply to a challenge that is already running unless they benefit
				you. We will post the new Terms here, update the date above and, for
				material changes, notify you in the app or by email before they take
				effect. If you keep using the Service after that, you accept the updated
				Terms.
			</p>
		),
	},
	{
		id: "law",
		title: "Governing law and disputes",
		body: (
			<p>
				These Terms are governed by the laws of Kenya. If you have a complaint,
				contact us first and we will try to resolve it within 30 days. Any dispute
				we cannot resolve will be decided by the courts of Kenya.
			</p>
		),
	},
	{
		id: "contact",
		title: "Contact us",
		body: (
			<p>
				Questions about these Terms: use the Feedback chat in the app or email{" "}
				<a href={`mailto:${LEGAL.supportEmail}`}>{LEGAL.supportEmail}</a>.
			</p>
		),
	},
]

export default function Terms() {
	return (
		<LegalDocument
			title="Terms of Service"
			intro={
				<p>
					Please read these Terms carefully. They explain your rights and
					obligations when you enter photo challenges, like, buy or sell photos, and
					receive prizes or rewards on {LEGAL.appName}.
				</p>
			}
			sections={sections}
		/>
	)
}
