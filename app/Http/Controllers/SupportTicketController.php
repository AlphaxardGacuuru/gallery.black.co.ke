<?php

namespace App\Http\Controllers;

use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Http\Resources\SupportTicketResource;
use App\Http\Services\SupportTicketService;
use App\Models\SupportTicketMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's one support conversation, which keeps their whole
 * history. The admin side lives in Admin\AdminSupportTicketController.
 */
class SupportTicketController extends Controller
{
    public function __construct(protected SupportTicketService $service) {}

    /**
     * The conversation with its history, or null before the user has
     * written. Viewing it counts as reading it, like show().
     */
    public function mine(Request $request): JsonResponse|SupportTicketResource
    {
        $supportTicket = $this->service->conversationFor($request->user());

        if (! $supportTicket) {
            return response()->json(['data' => null]);
        }

        $supportTicket->markReadByCustomer();

        return SupportTicketResource::make($supportTicket);
    }

    /**
     * Send a message, starting the conversation the first time (a 201).
     * The AI assistant replies in the background; the client polls mine()
     * until the reply lands.
     */
    public function store(Request $request): SupportTicketResource
    {
        $this->validate($request, [
            "message" => "required|string|max:2000",
            "category" => "nullable|in:".implode(',', SupportTicketCategory::values()),
            "subject" => "nullable|string|max:255",
            "priority" => "nullable|in:".implode(',', SupportTicketPriority::values()),
            "temporaryUploadIds" => "nullable|array",
            "temporaryUploadIds.*" => "integer|exists:temporary_uploads,id",
        ]);

        $supportTicket = $this->service->send($request, $request->user());

        $supportTicket->markReadByCustomer();

        // The assistant may already have replied (sync queue), so reload the
        // conversation without losing wasRecentlyCreated (the 201).
        return SupportTicketResource::make($supportTicket->load('messages'));
    }

    /**
     * What the badge on the floating Feedback button counts.
     */
    public function pending(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->service->pending($request->user())]);
    }

    /**
     * Viewing the conversation counts as reading it. The chat polls this
     * while it's open, so replies that land on screen are read too.
     */
    public function show(Request $request, string $id): SupportTicketResource
    {
        $supportTicket = $this->service->findForUser($request->user(), $id);

        $supportTicket->markReadByCustomer();

        return SupportTicketResource::make($supportTicket);
    }

    public function storeMessage(Request $request, string $id): SupportTicketResource
    {
        $this->validate($request, [
            "message" => "required|string|max:2000",
        ]);

        $supportTicket = $this->service->findForUser($request->user(), $id);

        $this->service->addMessage(
            $supportTicket,
            SupportTicketMessage::AUTHOR_USER,
            $request->input('message'),
            $request->user(),
        );

        // Writing back means they've seen everything before it.
        $supportTicket->markReadByCustomer();

        return SupportTicketResource::make($supportTicket->fresh(['user', 'messages']));
    }

    public function close(Request $request, string $id): SupportTicketResource
    {
        $supportTicket = $this->service->findForUser($request->user(), $id);

        $supportTicket->update(['status' => SupportTicketStatus::RESOLVED->value]);

        return SupportTicketResource::make($supportTicket->fresh(['user', 'messages']));
    }
}
