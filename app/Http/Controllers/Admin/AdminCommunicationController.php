<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Services\EmailLogService;
use App\Models\EmailLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCommunicationController extends Controller
{
    public function __construct(protected EmailLogService $service) {}

    /**
     * Emails sent, what Mailgun said happened to them, and totals for the
     * filtered set.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(EmailLog::STATUSES)],
            'type' => ['nullable', 'string', 'max:255'],
            'failure' => ['nullable', Rule::in(EmailLog::FAILURE_CATEGORIES)],
            'days' => ['nullable', Rule::in([1, 7, 30, 90])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->service
            ->query([
                'search' => $request->string('search')
                    ->trim()
                    ->toString(),
                'status' => $request->input('status'),
                'type' => $request->input('type'),
                'failure' => $request->input('failure'),
                'days' => $request->integer('days', 30),
            ]);

        $emails = $this->service
            ->paginate($query, $request->integer('per_page', 20));

        return response()->json([
            'data' => $emails
                ->getCollection()
                ->map(fn (EmailLog $email) => [
                    'id' => $email->id,
                    'recipient' => $email->recipient,
                    'subject' => $email->subject,
                    'notificationType' => $email->notification_type,
                    'category' => $email->category?->label(),
                    'status' => $email->status,
                    'failureCategory' => $email->failure_category,
                    'failureCode' => $email->failure_code,
                    'failureMessage' => $email->failure_message,
                    'createdAt' => $email->created_at->toIso8601String(),
                    'user' => $email->user
                        ? [
                            'id' => $email->user->id,
                            'name' => $email->user->name,
                            'avatar' => $email->user->avatar,
                        ]
                        : null,
                ]),
            'meta' => [
                'current_page' => $emails->currentPage(),
                'last_page' => $emails->lastPage(),
                'total' => $emails->total(),
                'totals' => $this->service->totals($query),
                'failures' => $this->service->failures($query),
                'byType' => $this->service->byType($query),
                'types' => $this->service->types(),
                'senderBlockedLastDay' => $this->service->senderBlockedLastDay(),
                'undeliverableUsers' => $this->service->undeliverableUsers(),
            ],
        ]);
    }
}
