<?php

namespace App\Jobs;

use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SupportDraftService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class DraftSupportReplyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** SupportDraftService already retries the AI request. */
    public int $tries = 1;

    /** Same room as AnswerSupportTicketJob, for the same retries. */
    public int $timeout = 80;

    public function __construct(
        public User $admin,
        public SupportTicket $ticket,
        public string $id,
    ) {}

    public function handle(SupportDraftService $service): void
    {
        $service->draft($this->admin, $this->ticket, $this->id);
    }

    public function failed(?Throwable $exception): void
    {
        report($exception);

        app(SupportDraftService::class)
            ->fail($this->admin, $this->id, 'The assistant couldn\'t draft a reply. Try again, or write one yourself.');
    }
}
