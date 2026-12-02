<?php

namespace App\Http\Controllers;

use App\Http\Services\MailgunWebhookService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MailgunWebhookController extends Controller
{
    public function __construct(protected MailgunWebhookService $mailgunWebhookService)
    {
        //
    }

    /**
     * Delivered, failed and complained events for the emails we send. A bad
     * signature gets 406, which tells Mailgun not to retry it.
     */
    public function store(Request $request): Response
    {
        if (! $this->mailgunWebhookService->hasValidSignature($request)) {
            return response()->noContent(406);
        }

        $this->mailgunWebhookService->queue($request);

        return response()->noContent(200);
    }
}
