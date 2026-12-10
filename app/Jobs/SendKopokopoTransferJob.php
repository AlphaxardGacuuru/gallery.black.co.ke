<?php

namespace App\Jobs;

use App\Events\KopokopoTransferInitiated;
use App\Http\Services\Concerns\ParsesKopokopoLocation;
use App\Http\Services\KopokopoTransferService;
use App\Http\Services\Service;
use App\Models\User;
use App\Notifications\AdminPaymentFailedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one payout's transfer to Kopokopo, off the request (see
 * KopokopoTransferService::queueTransfer()). Only tried once: a retry
 * could pay the same person twice if Kopokopo got the first attempt.
 */
class SendKopokopoTransferJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, ParsesKopokopoLocation, Queueable, SerializesModels;

    public int $tries = 1;

    /**
     * @param  array{destinationReference: string, amount: int|float, recipientName: string, description?: string, userId: ?string}  $transfer
     */
    public function __construct(
        public array $transfer,
        public string $placeholder,
        public bool $announce = false,
    ) {
        $this->onQueue('payments');
    }

    public function handle(KopokopoTransferService $service): void
    {
        [$status, $message, $data] = $service->initiateTransfer(Request::create('/', 'POST', $this->transfer));

        if (! $status) {
            $this->reject($message);

            return;
        }

        KopokopoTransferService::recordQueuedTransfer($this->placeholder, $this->locationId($data['location'] ?? ''));

        if ($this->announce) {
            KopokopoTransferInitiated::dispatch(
                Service::normalizePhoneNumber($this->transfer['destinationReference']),
                (float) $this->transfer['amount'],
                $this->transfer['recipientName'],
                $this->transfer['description'] ?? null,
            );
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->reject($exception?->getMessage() ?? 'The transfer job failed');
    }

    /**
     * Free the payout for another try, and tell the admin, who would
     * otherwise only see the Pay button come back.
     */
    private function reject(string $message): void
    {
        KopokopoTransferService::releaseReference($this->placeholder);

        Log::warning('Queued Kopokopo transfer rejected', [
            'transfer' => $this->transfer,
            'message' => $message,
        ]);

        User::query()
            ->where('email', config('admin.email'))
            ->first()
            ?->notify(new AdminPaymentFailedNotification(
                "KES {$this->transfer['amount']} to {$this->transfer['recipientName']} wasn't sent: {$message}",
                '/admin/kopokopo-transfers',
            ));
    }
}
