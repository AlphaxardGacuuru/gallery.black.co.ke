<?php

namespace App\Jobs;

use App\Http\Services\MPESATransactionService;
use App\Models\User;
use App\Notifications\AdminPaymentFailedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the M-Pesa prompt that tops up the Kopokopo wallet before
 * competition prizes or referral rewards are paid, off the request. Only
 * tried once, so the admin's phone doesn't get a second prompt.
 */
class LoadKopokopoWalletJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /**
     * @param  string  $adminPage  The admin page the top-up is for, linked
     *                             from the failure notification.
     */
    public function __construct(
        public User $admin,
        public int $amount,
        public string $adminPage,
    ) {
        $this->onQueue('payments');
    }

    public function handle(MPESATransactionService $service): void
    {
        [$status, $message, $data] = $service->stkPush($this->admin, $this->amount, config('admin.wallet_phone'));

        if ($status !== 'success') {
            // stkPush() only says "Request Failed", so the admin gets (and
            // the log keeps) Kopokopo's own reason instead.
            $this->reject(data_get($data, 'data.errorMessage', $message), $data);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->reject("Kopokopo couldn't be reached: {$exception?->getMessage()}");
    }

    private function reject(string $message, mixed $response = null): void
    {
        Log::warning('Loading the Kopokopo wallet failed', [
            'for' => $this->adminPage,
            'amount' => $this->amount,
            'response' => $response,
        ]);

        $this->admin->notify(new AdminPaymentFailedNotification(
            'The KES ' . number_format($this->amount) . " wallet top-up prompt to " . config('admin.wallet_phone') . " wasn't sent: {$message}",
            $this->adminPage,
        ));
    }
}
