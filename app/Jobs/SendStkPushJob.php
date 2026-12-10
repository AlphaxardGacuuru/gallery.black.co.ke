<?php

namespace App\Jobs;

use App\Http\Services\Concerns\ParsesKopokopoLocation;
use App\Http\Services\MPESATransactionService;
use App\Models\PhoneVerification;
use App\Models\PhotoPurchase;
use App\Models\PhotoSlotPurchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Sends the M-Pesa prompt for a pending payment, off the request. The
 * payer's screen polls the payment's status, so a failure here shows up
 * there as a failed payment. Only tried once: a retry would send a second
 * prompt for the same payment.
 */
class SendStkPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, ParsesKopokopoLocation, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public PhotoSlotPurchase|PhotoPurchase|PhoneVerification $payment)
    {
        $this->onQueue('payments');
    }

    public function handle(MPESATransactionService $service): void
    {
        // Expired (or otherwise settled) while it waited in the queue.
        if ($this->payment->status !== $this->payment::STATUS_PENDING) {
            return;
        }

        $payer = $this->payment instanceof PhotoPurchase
            ? $this->payment->buyer
            : $this->payment->user;

        [$status, , $data] = $service->stkPush($payer, $this->payment->amount);

        if ($status !== 'success') {
            $this->payment->update(['status' => $this->payment::STATUS_FAILED]);

            return;
        }

        $this->payment->update(['kopokopo_reference' => $this->locationId($data['location'] ?? '')]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->payment->update(['status' => $this->payment::STATUS_FAILED]);
    }
}
