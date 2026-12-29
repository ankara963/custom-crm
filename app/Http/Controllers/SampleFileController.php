<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientDocumentRequest;
use App\Http\Requests\SampleFileRequest;
use App\Models\ClientDocument;
use App\Models\ClientFileEvent;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\SampleFile;
use App\Support\ActionReceipt;
use App\Support\BusinessClock;
use App\Support\SampleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class SampleFileController extends Controller
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer'];

    public function __construct(private BusinessClock $clock) {}

    private function checkGeneration(Request $request): void
    {
        abort_unless($request->query('generation') === DemoState::sole()->generation, 404);
    }

    private function jobs(Contact $contact): Builder
    {
        return Deal::where('contact_id', $contact->id)->whereHas('lead', fn (Builder $lead) => $lead->where('contact_id', $contact->id));
    }

    public function index(Request $request, Contact $contact): JsonResponse
    {
        $this->checkGeneration($request);
        $fields = $request->validate(['deal_id' => ['nullable', 'integer', 'min:1']]);
        $job = $fields['deal_id'] ?? null;
        $jobs = $this->jobs($contact)->when($job, fn (Builder $query) => $query->whereKey($job))
            ->with(['quotes' => fn ($quotes) => $quotes->where('status', 'given')->latest('version')->select('id', 'deal_id', 'version'),
                'signature:id,deal_id'])
            ->latest('id')->get(['id', 'name', 'accepted_quote_id']);
        abort_if($job && $jobs->isEmpty(), 404);
        $actor = $request->user();
        $templates = SampleCatalog::templates($actor);
        $files = SampleFile::visibleTo($actor, $contact)
            ->when($job, fn (Builder $query) => $query->where('deal_id', $job))
            ->with(['actor:id,name', 'invoice:id,number'])
            ->latest('created_at')->latest('id')->get()
            ->map(fn (SampleFile $item) => [
                ...$item->only('id', 'deal_id', 'invoice_id', 'category', 'source', 'version', 'created_at'),
                'name' => $item->invoice?->number ?? $templates[$item->template]['name'],
                'actor' => $item->actor->name,
            ]);

        $documents = ClientDocument::visibleTo($actor, $contact)
            ->when($job, fn (Builder $query) => $query->where('deal_id', $job))
            ->with(['actor:id,name', 'quote:id,version'])->latest('id')->get()
            ->map(fn (ClientDocument $item) => [
                ...$item->only('id', 'deal_id', 'quote_id', 'signature_id', 'category', 'version', 'created_at', 'size_bytes', 'media_type'),
                'name' => $item->original_name, 'source' => 'upload', 'actor' => $item->actor->name,
                'quote_version' => $item->quote?->version,
            ]);

        return response()->json([
            'files' => $documents->concat($files), 'jobs' => $jobs, 'templates' => $templates, 'categories' => SampleCatalog::categories($actor),
            'max_kb' => ClientDocumentRequest::uploadLimitKb(),
            'history' => ClientFileEvent::recent($actor, $contact, $job, $files, $documents),
        ], 200, self::PRIVATE_HEADERS);
    }

    public function store(SampleFileRequest $request, Contact $contact): RedirectResponse
    {
        $data = $request->validated();
        ActionReceipt::run($request, "file.add:{$contact->id}", function () use ($request, $contact, $data): array {
            if (isset($data['deal_id']) && ! $this->jobs($contact)->whereKey($data['deal_id'])->exists()) {
                throw ValidationException::withMessages(['deal_id' => 'Choose a job for this contact.']);
            }
            $at = $this->clock->now()->utc();
            $item = SampleFile::create([
                'source' => 'sample', 'contact_id' => $contact->id, 'deal_id' => $data['deal_id'] ?? null,
                'category' => $data['category'], 'template' => $data['template'], 'added_by' => $request->user()->id,
                'created_at' => $at, 'updated_at' => $at,
            ]);
            ClientFileEvent::record($item, $request->user(), 'Sample linked');

            return ['file_id' => $item->id];
        });

        return back()->with('success', 'Sample file linked.');
    }

    public function update(SampleFileRequest $request, Contact $contact, int $file): RedirectResponse
    {
        ActionReceipt::run($request, "file.category:{$contact->id}:{$file}", function () use ($request, $contact, $file): array {
            $item = $this->editable($request, $contact, $file);
            $item->fill(['version' => $item->version + 1, 'category' => $request->validated('category'), 'updated_at' => $this->clock->now()->utc()]);
            ClientFileEvent::record($item, $request->user(), 'Changed category');
            $item->save();

            return ['file_id' => $item->id];
        });

        return back()->with('success', 'Sample category updated.');
    }

    public function destroy(SampleFileRequest $request, Contact $contact, int $file): RedirectResponse
    {
        ActionReceipt::run($request, "file.remove:{$contact->id}:{$file}", function () use ($request, $contact, $file): array {
            $item = $this->editable($request, $contact, $file);
            ClientFileEvent::record($item, $request->user(), 'Sample removed');
            $item->delete();

            return ['file_id' => $file];
        });

        return back()->with('success', 'Sample link removed.');
    }

    private function editable(SampleFileRequest $request, Contact $contact, int $file): SampleFile
    {
        $item = SampleFile::visibleTo($request->user(), $contact)->lockForUpdate()->findOrFail($file);
        abort_unless($item->source === 'sample', 403);
        if ($request->integer('version') !== $item->version) {
            throw ValidationException::withMessages(['version' => 'This file changed. Reload before continuing.']);
        }

        return $item;
    }

    public function preview(Request $request, Contact $contact, int $file): Response|RedirectResponse
    {
        $this->checkGeneration($request);
        $item = SampleFile::visibleTo($request->user(), $contact)->findOrFail($file);
        abort_if($request->has('deal_id') && $request->integer('deal_id') !== $item->deal_id, 404);
        if ($request->isMethod('get')) {
            ClientFileEvent::record($item, $request->user(), 'Previewed');
        }
        if ($item->invoice_id) {
            return redirect('/invoices/'.$item->invoice_id, 302, self::PRIVATE_HEADERS);
        }
        $nonce = base64_encode(random_bytes(18));

        return response()->view('files.preview', [
            'nonce' => $nonce,
            'name' => SampleCatalog::templates($request->user())[$item->template]['name'],
            'category' => SampleCatalog::CATEGORIES[$item->category],
            'description' => SampleCatalog::description($item->template),
            'contact' => $contact->name,
            'back' => $item->deal_id ? '/deals/'.$item->deal_id : '/contacts/'.$contact->id,
            'download' => route('files.download', ['contact' => $contact, 'file' => $file, 'generation' => $request->query('generation')], false),
        ], 200, self::PRIVATE_HEADERS + [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'nonce-{$nonce}'; script-src 'nonce-{$nonce}'; frame-ancestors 'none'; base-uri 'none'",
        ]);
    }

    public function download(Request $request, Contact $contact, int $file): Response|RedirectResponse
    {
        $this->checkGeneration($request);
        $item = SampleFile::visibleTo($request->user(), $contact)->findOrFail($file);
        abort_if($request->has('deal_id') && $request->integer('deal_id') !== $item->deal_id, 404);
        if ($item->invoice_id) {
            return redirect()->route('invoices.pdf', ['invoice' => $item->invoice_id, 'generation' => $request->query('generation')], 302, self::PRIVATE_HEADERS);
        }

        if ($request->isMethod('get')) {
            ClientFileEvent::record($item, $request->user(), 'Downloaded');
        }
        $title = SampleCatalog::templates($request->user())[$item->template]['name'];
        $body = "LEVIOSA  /  SAMPLE ONLY\n\n".$title."\n\n".SampleCatalog::description($item->template)."\n";

        return response($body, 200, self::PRIVATE_HEADERS + [
            'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="sample-'.$item->id.'.txt"',
        ]);
    }
}
