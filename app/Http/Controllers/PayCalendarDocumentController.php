<?php

namespace App\Http\Controllers;

use App\Models\PayCalendarDocument;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayCalendarDocumentController extends Controller
{
    /**
     * Opens a payroll calendar PDF: published versions for pay audit users, any version for admins.
     */
    public function __invoke(PayCalendarDocument $document): StreamedResponse
    {
        abort_unless(Gate::allows('view', $document), 404);
        $disk = Storage::disk($document->disk);
        abort_unless($disk->exists($document->path), 404);

        return $disk->response($document->path, $document->original_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }
}
