<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppTickets\Http\Controllers;

use Hwkdo\IntranetAppTickets\Models\TicketRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketRequestAttachmentController extends Controller
{
    public function __invoke(TicketRequest $ticketRequest, int $attachment): StreamedResponse
    {
        Gate::authorize('downloadAttachment', $ticketRequest);

        $file = $ticketRequest->attachments()->whereKey($attachment)->firstOrFail();

        abort_unless(Storage::disk($file->disk)->exists($file->path), 404);

        $mimeType = $file->mime_type !== null && $file->mime_type !== ''
            ? $file->mime_type
            : 'application/octet-stream';

        $disposition = str_starts_with($mimeType, 'image/') || $mimeType === 'application/pdf'
            ? 'inline'
            : 'attachment';

        return Storage::disk($file->disk)->response(
            $file->path,
            $file->original_name,
            ['Content-Type' => $mimeType],
            $disposition,
        );
    }
}
