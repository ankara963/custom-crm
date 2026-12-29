<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientDocumentRequest;
use App\Models\ClientDocument;
use App\Models\ClientFileEvent;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoState;
use App\Support\ActionReceipt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientDocumentController extends Controller
{
    public function store(ClientDocumentRequest $request, Contact $contact): RedirectResponse
    {
        $upload = $request->file('document');
        $fields = [
            'category' => $request->validated('category'),
            'deal_id' => $request->integer('deal_id') ?: null,
            'quote_id' => $request->integer('quote_id') ?: null,
            'original_name' => $upload->getClientOriginalName(),
            'media_type' => (new \finfo(FILEINFO_MIME_TYPE))->file($upload->getRealPath()),
            'size_bytes' => $upload->getSize(),
        ];

        ActionReceipt::run($request, "document.add:{$contact->id}", function () use ($request, $contact, $fields, $upload): array {
            $job = $fields['deal_id'] ? Deal::where('contact_id', $contact->id)
                ->whereHas('lead', fn ($lead) => $lead->where('contact_id', $contact->id))
                ->lockForUpdate()->find($fields['deal_id']) : null;
            if ($fields['deal_id'] && ! $job) {
                throw ValidationException::withMessages(['deal_id' => 'Choose a job for this contact.']);
            }
            if ($fields['quote_id'] && ! $job?->quotes()->where('status', 'given')->whereKey($fields['quote_id'])->exists()) {
                throw ValidationException::withMessages(['quote_id' => 'Choose a given quote from this job.']);
            }

            $document = ClientDocument::create([
                ...$fields, 'contact_id' => $contact->id, 'original_category' => $fields['category'],
                'storage_key' => (string) Str::uuid(), 'added_by' => $request->user()->id,
            ]);
            $disk = Storage::disk('client-documents');
            $key = $document->storage_key;
            DB::afterRollBack(fn () => $disk->delete($key));
            try {
                $stored = $disk->putFileAs('', $upload, $key, ['visibility' => 'private'])
                    && $disk->size($key) === $document->size_bytes;
            } catch (FilesystemException) {
                $stored = false;
            }
            if (! $stored) {
                throw ValidationException::withMessages(['document' => 'Could not save this document. Retry the upload.']);
            }
            ClientFileEvent::record($document, $request->user(), 'Uploaded');

            return ['document_id' => $document->id];
        }, [...$fields, 'digest' => hash_file('sha256', $upload->getRealPath())]);

        return back()->with('success', 'Document uploaded.');
    }

    public function update(ClientDocumentRequest $request, Contact $contact, int $document): RedirectResponse
    {
        $evidence = $request->routeIs('documents.evidence');
        $operation = $evidence ? 'evidence' : 'category';
        ActionReceipt::run($request, "document.{$operation}:{$contact->id}:{$document}", function () use ($request, $contact, $document, $evidence): array {
            $file = ClientDocument::visibleTo($request->user(), $contact)->lockForUpdate()->findOrFail($document);
            if ($request->integer('version') !== $file->version) {
                throw ValidationException::withMessages(['version' => 'This document changed. Reload before continuing.']);
            }
            abort_if($file->signature_id, 403);
            if ($evidence) {
                $quote = $request->integer('quote_id');
                $signature = $request->integer('signature_id');
                $job = $file->deal;
                if ($file->category !== 'agreement' || ! $job || $job->accepted_quote_id !== $quote
                    || ($file->quote_id && $file->quote_id !== $quote)
                    || ! $job->quotes()->whereKey($quote)->where('status', 'given')->exists()
                    || ! $job->signature()->whereKey($signature)->exists()) {
                    throw ValidationException::withMessages(['signature_id' => 'Choose the recorded signature and accepted quote for this job.']);
                }
                $file->quote_id = $quote;
                $file->signature_id = $signature;
            } else {
                $file->category = $request->validated('category');
                if ($file->category !== 'agreement') {
                    $file->quote_id = null;
                }
            }
            $file->version++;
            ClientFileEvent::record($file, $request->user(), $evidence ? 'Linked signed agreement' : 'Changed category');
            $file->save();

            return ['document_id' => $file->id];
        });

        return back()->with('success', $evidence ? 'Agreement linked to the existing signature.' : 'Document category updated.');
    }

    public function show(Request $request, Contact $contact, int $document): StreamedResponse
    {
        abort_unless($request->query('generation') === DemoState::sole()->generation, 404);
        $file = ClientDocument::visibleTo($request->user(), $contact)->findOrFail($document);
        abort_if($request->has('deal_id') && $request->integer('deal_id') !== $file->deal_id, 404);
        abort_unless(Str::isUuid($file->storage_key), 404);
        $stream = Storage::disk('client-documents')->readStream($file->storage_key);
        abort_unless(is_resource($stream), 404);
        if ((fstat($stream)['size'] ?? null) !== $file->size_bytes) {
            fclose($stream);
            abort(404);
        }
        $preview = $request->routeIs('documents.preview');
        $actor = $request->user();

        return response()->streamDownload(static function () use ($stream, $file, $actor, $preview): void {
            try {
                if (fpassthru($stream) === $file->size_bytes) {
                    ClientFileEvent::record($file, $actor, $preview ? 'Previewed' : 'Downloaded');
                }
            } finally {
                fclose($stream);
            }
        }, $file->original_name, [
            'Content-Type' => $file->media_type,
            'Content-Length' => (string) $file->size_bytes,
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; base-uri 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ], $preview ? 'inline' : 'attachment');
    }
}
