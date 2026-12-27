import { Head } from "@/lib/spa"
import { LoaderCircle } from "lucide-react"
import { useState } from "react"
import { useQuery, useQueryClient } from "@tanstack/react-query"
import { useApp } from "@/contexts/AppContext"
import ProfileController from "@/actions/App/Http/Controllers/Settings/ProfileController"
import { AvatarUploadField } from "@/components/avatar-upload-field"
import DeleteUser from "@/components/delete-user"
import EmailNotificationSettings from "@/components/email-notification-settings"
import Heading from "@/components/heading"
import InputError from "@/components/input-error"
import PushNotificationSettings from "@/components/push-notification-settings"
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Skeleton } from "@/components/ui/skeleton"
import { Spinner } from "@/components/ui/spinner"
import { EmailUndeliverableAlert } from "@/components/email-undeliverable-alert"
import { VerifyPhoneAlert } from "@/components/verify-phone-alert"
import { useInitials } from "@/hooks/use-initials"
import Axios from "@/lib/axios"
import toast from "@/lib/toast"
import { AUTH_QUERY } from "@/middleware/auth"
import { edit } from "@/routes/profile"
import { send } from "@/routes/verification"

export default function Profile({
	mustVerifyEmail = false,
	status,
}: {
	mustVerifyEmail: boolean
	status?: string
}) {
	const { auth } = useApp()
	const queryClient = useQueryClient()
	const getInitials = useInitials()
	const {
		data: cachedAuth,
		isFetchedAfterMount,
		isError,
	} = useQuery(AUTH_QUERY)
	// The form copies its values once, so it waits for this visit's data
	// rather than starting from the copy saved on the last visit, which may
	// predate the last save.
	const profile = isFetchedAfterMount ? cachedAuth : undefined
	const user = {
		name: auth?.name ?? "",
		email: auth?.email ?? "",
		phone: auth?.phone ?? "",
		email_verified_at: auth?.email_verified_at ?? null,
		avatar: auth?.avatar,
	}
	const phoneVerificationFee = auth?.phoneVerificationFee ?? 0

	const [processing, setProcessing] = useState(false)
	const [errors, setErrors] = useState<Record<string, string>>({})
	const [resendingVerification, setResendingVerification] = useState(false)

	function handleResendVerification() {
		setResendingVerification(true)
		Axios.request({ url: send().url, method: send().method }).finally(() =>
			setResendingVerification(false)
		)
	}

	function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
		event.preventDefault()
		setProcessing(true)
		setErrors({})
		const fd = new FormData(event.currentTarget)
		const { action, method } = ProfileController.update.form()

		Axios.request({
			url: action,
			method,
			data: Object.fromEntries(fd),
		})
			.then((response: { data: { message?: string } }) => {
				toast.success(response.data.message ?? "Profile updated.")
				queryClient.invalidateQueries({ queryKey: ["auth"] })
			})
			.catch((err: unknown) => {
				const e = err as {
					response?: {
						status?: number
						data?: { errors?: Record<string, string | string[]> }
					}
				}

				if (e.response?.status === 422) {
					const raw = e.response.data?.errors ?? {}
					setErrors(
						Object.fromEntries(
							Object.entries(raw).map(([k, v]) => [
								k,
								Array.isArray(v) ? String(v[0] ?? "") : String(v),
							])
						)
					)
				}
			})
			.finally(() => {
				setProcessing(false)
			})
	}

	return (
		<>
			<Head title="Profile settings" />

			<h1 className="sr-only">Profile settings</h1>

			<div className="space-y-6">
				<Heading
					variant="small"
					title="Profile information"
					description="Update your profile picture, name and phone number"
				/>

				{auth?.flaggedUntilPhone && (
					<Alert>
						<AlertTitle>Add your phone number to start liking</AlertTitle>
						<AlertDescription>
							Add your M-Pesa phone number below to like photos. Each number can
							only be on one account, which keeps likes fair, and it's where
							your prizes are sent.
						</AlertDescription>
					</Alert>
				)}

				{auth?.flaggedUntilPhoneVerified && <VerifyPhoneAlert />}

				{auth?.emailUndeliverable && <EmailUndeliverableAlert />}

				{auth?.flaggedAt &&
					!auth.flaggedUntilPhone &&
					!auth.flaggedUntilPhoneVerified && (
						<Alert variant="destructive">
							<AlertTitle>Your account is flagged</AlertTitle>
							<AlertDescription>
								{auth.flagRefutedAt
									? "Thanks for updating your phone number. We're reviewing your account. Until then your likes don't count and payouts are on hold."
									: "We noticed unusual activity on your account, so your likes don't count and payouts are on hold. If this is a mistake, update your M-Pesa phone number below and we'll review your account."}
							</AlertDescription>
						</Alert>
					)}

				{/* Avatar Start */}
				<AvatarUploadField
					avatar={user.avatar}
					initials={getInitials(user.name)}
				/>
				{/* Avatar End */}

				{!profile && !isError && (
					<div className="space-y-6">
						{Array.from({ length: 3 }).map((_, index) => (
							<Skeleton
								key={index}
								className="h-14"
							/>
						))}
					</div>
				)}

				{profile && (
					<form
						key={profile.id}
						onSubmit={handleSubmit}
						className="space-y-6">
						<div className="grid gap-2">
							<Input
								id="name"
								label="Full name"
								className="mt-1 block w-full"
								defaultValue={profile.name}
								name="name"
								required
								autoComplete="name"
							/>

							<InputError
								className="mt-2"
								message={errors.name}
							/>
						</div>

						<div className="grid gap-2">
							<Input
								id="email"
								label="Email address"
								type="email"
								className="mt-1 block w-full"
								defaultValue={profile.email}
								name="email"
								required
								autoComplete="username"
								readOnly
							/>

							<InputError
								className="mt-2"
								message={errors.email}
							/>
						</div>

						<div className="grid gap-2">
							{/* Phone Start */}
							<Input
								id="phone"
								label="M-Pesa phone number"
								className="mt-1 block w-full"
								defaultValue={profile.phone ?? ""}
								name="phone"
								autoComplete="tel"
							/>
							{/* Phone End */}
							<p className="text-sm text-muted-foreground">
								Required before you can submit a photo. This is where your prize
								money is sent, so it must be a Safaricom M-Pesa number.
								{user.phone &&
									phoneVerificationFee > 0 &&
									` If you change it, you'll pay KES ${phoneVerificationFee} from the new number to confirm it. Until then you can't like photos or enter the challenge.`}
							</p>

							<InputError
								className="mt-2"
								message={errors.phone}
							/>
						</div>

						{mustVerifyEmail && user.email_verified_at === null && (
							<div>
								<p className="-mt-4 text-sm text-muted-foreground">
									Your email address is unverified.{" "}
									<button
										type="button"
										onClick={handleResendVerification}
										disabled={resendingVerification}
										className="inline-flex items-center gap-1.5 text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! disabled:cursor-not-allowed disabled:opacity-50 dark:decoration-neutral-500">
										{resendingVerification && <Spinner className="size-3.5" />}
										Click here to resend the verification email.
									</button>
								</p>

								{status === "verification-link-sent" && (
									<div className="mt-2 text-sm font-medium text-green-600">
										A new verification link has been sent to your email address.
									</div>
								)}
							</div>
						)}

						<div className="flex items-center justify-end gap-4">
							<Button
								disabled={processing}
								data-test="update-profile-button">
								Save
								{processing && (
									<LoaderCircle className="h-4 w-4 animate-spin" />
								)}
							</Button>
						</div>
					</form>
				)}
			</div>

			<div className="space-y-6">
				<Heading
					variant="small"
					title="Notifications"
					description="Choose how you want to be notified about the weekly challenge."
				/>
				<PushNotificationSettings />
				<EmailNotificationSettings />
			</div>

			<DeleteUser />
		</>
	)
}

Profile.layout = {
	breadcrumbs: [
		{
			title: "Profile settings",
			href: edit(),
		},
	],
}
