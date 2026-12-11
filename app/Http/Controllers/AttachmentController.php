<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreAttachmentRequest;
use App\Models\Attachment;
use App\Models\Task;
use App\Models\Ticket;
use App\Services\AttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __construct(private readonly AttachmentService $attachments) {}

    public function storeForTicket(StoreAttachmentRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->attachments->storeMany($request->file('files', []), $ticket, $request->user());

        return back()->with('success', __('ui.flash.attachment_added'));
    }

    public function storeForTask(StoreAttachmentRequest $request, Task $task): RedirectResponse
    {
        $this->attachments->storeMany($request->file('files', []), $task, $request->user());

        return back()->with('success', __('ui.flash.attachment_added'));
    }

    /** Files live on a private disk: they are only reachable through this authorised endpoint. */
    public function show(Attachment $attachment): StreamedResponse
    {
        $this->authorize('view', $attachment);

        return $this->attachments->download($attachment);
    }

    public function destroy(Request $request, Attachment $attachment): RedirectResponse
    {
        $this->authorize('delete', $attachment);
        $this->attachments->delete($attachment, $request->user());

        return back()->with('success', __('ui.flash.deleted'));
    }
}
