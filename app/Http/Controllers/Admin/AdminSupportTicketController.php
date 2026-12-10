<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SupportTicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\SupportTicketResource;
use App\Http\Services\SupportTicketService;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\SupportDraftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminSupportTicketController extends Controller
{
    public function __construct(
        protected SupportTicketService $service,
        protected SupportDraftService $draftService,
    ) {}

    /**
     * The support inbox, most recently active first, plus how many tickets
     * sit in each status (for the filter tabs).
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(SupportTicketStatus::values())],
        ]);

        $tickets = $this->service
            ->search(SupportTicket::with(['user', 'latestMessage']), $request)
            ->orderByDesc('updated_at')
            ->paginate($request->integer('per_page', 20));

        $counts = SupportTicket::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json([
            'data' => SupportTicketResource::collection($tickets->getCollection()),
            'meta' => [
                'current_page' => $tickets->currentPage(),
                'last_page' => $tickets->lastPage(),
                'total' => $tickets->total(),
                'counts' => collect(SupportTicketStatus::values())
                    ->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)]),
            ],
        ]);
    }

    /**
     * Viewing the conversation counts as the team reading it. The inbox
     * polls this while it's open, so new messages on screen are read too.
     */
    public function show(SupportTicket $supportTicket): SupportTicketResource
    {
        $supportTicket->markReadByAgent();

        return SupportTicketResource::make($supportTicket->load(['user', 'messages']));
    }

    /**
     * Reply as the support team. The customer gets a notification.
     */
    public function storeMessage(Request $request, SupportTicket $supportTicket): SupportTicketResource
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $this->service->addMessage(
            $supportTicket,
            SupportTicketMessage::AUTHOR_AGENT,
            $data['message'],
            $request->user(),
        );

        // Replying means they've seen everything before it.
        $supportTicket->markReadByAgent();

        return SupportTicketResource::make($supportTicket->fresh(['user', 'messages']));
    }

    /**
     * Start an AI draft of the team's next reply. The inbox polls
     * showDraft() with the returned id.
     */
    public function draft(Request $request, SupportTicket $supportTicket): JsonResponse
    {
        return response()->json([
            'data' => ['id' => $this->draftService->request($request->user(), $supportTicket)],
        ], 202);
    }

    public function showDraft(Request $request, string $id): JsonResponse
    {
        $result = $this->draftService->result($request->user(), $id);

        abort_if($result === null, 404);

        return response()->json(['data' => $result]);
    }

    /**
     * Setting a ticket back to "open" hands it back to the AI assistant.
     */
    public function updateStatus(Request $request, SupportTicket $supportTicket): SupportTicketResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(SupportTicketStatus::values())],
        ]);

        $supportTicket->update(['status' => $data['status']]);

        return SupportTicketResource::make($supportTicket->fresh(['user', 'messages']));
    }
}
