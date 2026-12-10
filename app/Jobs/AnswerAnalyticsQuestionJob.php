<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\AnalyticsAssistantService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class AnswerAnalyticsQuestionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Each try is a paid AI call, so a failure is shown instead of retried. */
    public int $tries = 1;

    /** Under the queue's retry_after of 90 seconds, like AnswerSupportTicketJob. */
    public int $timeout = 85;

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function __construct(
        public User $admin,
        public array $messages,
        public string $id,
    ) {}

    public function handle(AnalyticsAssistantService $service): void
    {
        $service->answer($this->admin, $this->messages, $this->id);
    }

    public function failed(?Throwable $exception): void
    {
        report($exception);

        app(AnalyticsAssistantService::class)
            ->fail($this->admin, $this->id, 'The assistant couldn\'t answer that. Try again, or ask a simpler question.');
    }
}
