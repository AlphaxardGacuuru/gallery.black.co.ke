<?php

namespace App\Services;

use App\Ai\Agents\SupportDraftAgent;
use App\Http\Services\SupportTicketService;
use App\Jobs\DraftSupportReplyJob;
use App\Models\AiUsage;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The "Draft reply" button in the admin support inbox. The draft is written
 * by DraftSupportReplyJob and kept in the cache for the page to poll, like
 * the analytics assistant's answers.
 */
class SupportDraftService
{
    /** How long a draft waits to be picked up. */
    private const DRAFT_TTL_MINUTES = 15;

    public function __construct(protected AiUsageService $aiUsageService) {}

    /**
     * Queue a draft for the ticket and return the id to poll for it.
     */
    public function request(User $admin, SupportTicket $supportTicket): string
    {
        if (! AiUsage::agentsEnabled()) {
            throw ValidationException::withMessages([
                'ticket' => 'AI agents are switched off. Turn them on from the AI usage page.',
            ]);
        }

        $id = (string) Str::uuid();

        $this->store($id, $admin, ['status' => 'pending']);

        DraftSupportReplyJob::dispatch($admin, $supportTicket, $id);

        return $id;
    }

    /**
     * Write the draft. A failed AI request is retried like the assistant's
     * replies, since Gemini sometimes fails one outright.
     */
    public function draft(User $admin, SupportTicket $supportTicket, string $id): void
    {
        $agent = new SupportDraftAgent($supportTicket);

        $response = retry(
            SupportTicketService::ASSISTANT_ATTEMPTS,
            fn () => $agent->prompt($agent->draftPrompt()),
            fn (int $attempt) => $attempt * 1000,
        );

        $this->aiUsageService->record($admin->id, AiUsage::FEATURE_SUPPORT_DRAFT, $response, $supportTicket);

        $draft = trim((string) ($response['reply'] ?? ''));

        $draft === ''
            ? $this->fail($admin, $id, 'The assistant came back with an empty draft. Try again.')
            : $this->store($id, $admin, ['status' => 'drafted', 'draft' => $draft]);
    }

    public function fail(User $admin, string $id, string $error): void
    {
        $this->store($id, $admin, ['status' => 'failed', 'error' => $error]);
    }

    /**
     * The draft so far, or null if $id isn't one of $admin's (or it expired).
     *
     * @return array{status: string, draft?: string, error?: string}|null
     */
    public function result(User $admin, string $id): ?array
    {
        $entry = Cache::get($this->key($id));

        return $entry && $entry['adminId'] === $admin->id
            ? collect($entry)
                ->except('adminId')
                ->all()
            : null;
    }

    private function store(string $id, User $admin, array $entry): void
    {
        Cache::put($this->key($id), ['adminId' => $admin->id, ...$entry], now()->addMinutes(self::DRAFT_TTL_MINUTES));
    }

    private function key(string $id): string
    {
        return "support-draft:{$id}";
    }
}
