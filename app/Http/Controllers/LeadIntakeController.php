<?php

namespace App\Http\Controllers;

use App\Models\DemoState;
use App\Models\Lead;
use App\Support\LeadIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class LeadIntakeController extends Controller
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'no-referrer',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; base-uri 'none'",
    ];

    public function show(Request $request, Lead $lead): JsonResponse
    {
        $details = $this->details($request, $lead);
        $details['attachments'] = array_keys($details['attachments']);

        return response()->json($details, 200, self::HEADERS);
    }

    public function download(Request $request, Lead $lead, string $document): Response
    {
        $file = $this->details($request, $lead)['attachments'][$document] ?? null;
        abort_unless($file, 404);

        $path = LeadIntake::directory($request->query('generation')).'/'.$file['key'];
        $encrypted = Storage::disk('client-documents')->get($path);
        abort_unless($encrypted && hash_equals($file['digest'], hash('sha256', $encrypted)), 404);

        $bytes = Crypt::decryptString($encrypted);
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extension = match ($type) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => abort(404),
        };
        $name = str_replace('_', '-', $document).'.'.$extension;

        return response($bytes, 200, [
            ...self::HEADERS,
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /** @return array<string, mixed> */
    private function details(Request $request, Lead $lead): array
    {
        abort_unless($request->query('generation') === DemoState::sole()->generation, 404);

        return $lead->private_intake ?? abort(404);
    }
}
