<?php

namespace App\Jobs;

use App\Services\EmailDeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Applies one Mailgun webhook event off the request, so Mailgun gets its
 * 200 straight away.
 */
class ProcessMailgunEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $eventData  Mailgun's "event-data"
     */
    public function __construct(public array $eventData) {}

    public function handle(EmailDeliveryService $emailDeliveryService): void
    {
        $emailDeliveryService->handle($this->eventData);
    }
}
