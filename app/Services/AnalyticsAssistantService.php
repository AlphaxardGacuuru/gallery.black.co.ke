<?php

namespace App\Services;

use App\Ai\Agents\AnalyticsAgent;
use App\Jobs\AnswerAnalyticsQuestionJob;
use App\Models\AiUsage;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Responses\Data\ToolCall;

/**
 * The admin's analytics chat. An answer can take a minute of AI calls and
 * tool runs, so it's worked out by AnswerAnalyticsQuestionJob and kept in
 * the cache for the page to poll, instead of holding the request open.
 */
class AnalyticsAssistantService
{
    /** How long an answer waits to be picked up. */
    private const ANSWER_TTL_MINUTES = 15;

    public function __construct(protected AiUsageService $aiUsageService) {}

    /**
     * Queue the last message in $messages (the admin's question) with the
     * earlier ones as context, and return the id to poll for its answer.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function ask(User $admin, array $messages): string
    {
        if (! AiUsage::agentsEnabled()) {
            throw ValidationException::withMessages([
                'messages' => 'AI agents are switched off. Turn them on from the AI usage page.',
            ]);
        }

        $id = (string) Str::uuid();

        $this->store($id, $admin, ['status' => 'pending']);

        AnswerAnalyticsQuestionJob::dispatch($admin, $messages, $id);

        return $id;
    }

    /**
     * Answer the question and say which tools the answer came from.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function answer(User $admin, array $messages, string $id): void
    {
        $question = array_pop($messages);

        $response = app(AnalyticsAgent::class, ['history' => $messages])
            ->prompt($question['content']);

        $this->aiUsageService->record($admin->id, AiUsage::FEATURE_ANALYTICS, $response);

        $this->store($id, $admin, [
            'status' => 'answered',
            'answer' => $response->text,
            'toolCalls' => $response->toolCalls
                ->map(fn (ToolCall $call) => [
                    'name' => $call->name,
                    'arguments' => $call->arguments,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function fail(User $admin, string $id, string $error): void
    {
        $this->store($id, $admin, ['status' => 'failed', 'error' => $error]);
    }

    /**
     * The answer so far, or null if $id isn't one of $admin's questions
     * (or it expired).
     *
     * @return array{status: string, answer?: string, toolCalls?: array, error?: string}|null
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
        Cache::put($this->key($id), ['adminId' => $admin->id, ...$entry], now()->addMinutes(self::ANSWER_TTL_MINUTES));
    }

    private function key(string $id): string
    {
        return "analytics-answer:{$id}";
    }
}
