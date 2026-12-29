<?php

use App\Models\ClientDocument;
use App\Models\ClientFileEvent;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('client-documents');
    $this->seed();
    $this->admin = User::where('demo_account', 'alex')->sole();
    $this->employee = User::where('demo_account', 'sam')->sole();
    $this->generation = DemoState::sole()->generation;
    $this->base = '/contacts/2/files';
    $this->uploads = $this->base.'/uploads';
    $this->suffix = '?generation='.$this->generation;
    $this->fields = fn (): array => ['request_key' => (string) Str::uuid(), 'generation' => $this->generation];
    $this->upload = fn (string $category = 'credit'): array => ($this->fields)() + [
        'document' => UploadedFile::fake()->createWithContent('test.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n"),
        'category' => $category,
    ];
});

it('retrieves private bytes for every category after a fresh request, with a scoped history', function (string $category, bool $private): void {
    $data = ($this->upload)($category) + ['deal_id' => 2];
    $bytes = $data['document']->getContent();
    $this->actingAs($this->admin)->post($this->uploads, $data)->assertSessionHasNoErrors();
    $file = ClientDocument::sole();
    expect($file->category)->toBe($category)
        ->and($file->original_name)->toBe('test.pdf')
        ->and($file->media_type)->toBe('application/pdf')
        ->and($file->size_bytes)->toBe(strlen($bytes))
        ->and($file->added_by)->toBe($this->admin->id)
        ->and(Str::isUuid($file->storage_key))->toBeTrue();
    Storage::disk('client-documents')->assertExists($file->storage_key);
    Storage::disk('public')->assertMissing($file->storage_key);
    $path = $this->uploads.'/'.$file->id;
    $preview = $this->get($path.'/preview'.$this->suffix)->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($preview->headers->get('Content-Disposition'))->toStartWith('inline;');
    expect($preview->streamedContent())->toBe($bytes);
    $download = $this->get($path.'/download'.$this->suffix)->assertOk()->assertDownload('test.pdf');
    expect($download->streamedContent())->toBe($bytes);
    $this->getJson($this->base.$this->suffix)->assertOk()
        ->assertJsonPath('files.0.name', 'test.pdf')->assertJsonPath('files.0.source', 'upload')
        ->assertJsonPath('files.0.actor', 'Alex')->assertJsonCount(3, 'history')
        ->assertJsonPath('history.0.action', 'Downloaded')
        ->assertDontSee($file->storage_key)->assertDontSee('storage_key')->assertDontSee('%PDF');
    $this->actingAs($this->employee);
    if ($private) {
        $this->getJson($this->base.$this->suffix)->assertJsonCount(0, 'history')->assertDontSee('test.pdf');
        $this->get($path.'/preview'.$this->suffix)->assertNotFound();
        $this->get($path.'/download'.$this->suffix)->assertNotFound();
        $this->patchJson($path, ($this->fields)() + ['version' => 1, 'category' => 'credit'])->assertNotFound();
        $this->postJson($this->uploads, ($this->upload)($category))->assertJsonValidationErrors('category');
    } else {
        $this->getJson($this->base.$this->suffix)->assertJsonCount(3, 'history')->assertSee('test.pdf');
        $this->get($path.'/download'.$this->suffix)->assertDownload('test.pdf');
    }
})->with([['id', true], ['ss_card', true], ['credit', false], ['invoice', false], ['agreement', false]]);

it('checks access to the initial and latest categories even after correction and denies stale writes', function (): void {
    $this->actingAs($this->admin)->post($this->uploads, ($this->upload)('id'))->assertSessionHasNoErrors();
    $this->post($this->uploads, ($this->upload)())->assertSessionHasNoErrors();
    $this->patch($this->uploads.'/1', ($this->fields)() + ['version' => 1, 'category' => 'credit'])->assertSessionHasNoErrors();
    $this->patchJson($this->uploads.'/1', ($this->fields)() + ['version' => 1, 'category' => 'invoice'])->assertJsonValidationErrors('version');
    $this->actingAs($this->employee)->patchJson($this->uploads.'/2', ($this->fields)() + ['version' => 1, 'category' => 'ss_card'])->assertJsonValidationErrors('category');
    $this->actingAs($this->admin)->patch($this->uploads.'/2', ($this->fields)() + ['version' => 1, 'category' => 'ss_card'])->assertSessionHasNoErrors();
    $this->actingAs($this->employee)->getJson($this->base.$this->suffix)->assertJsonCount(0, 'history')->assertDontSee('test.pdf');
    foreach ([1, 2] as $id) {
        $this->get($this->uploads.'/'.$id.'/download'.$this->suffix)->assertNotFound();
    }
});

it('accepts real image bytes, isolates jobs and prevents retries from replacing files', function (): void {
    $other = Deal::factory()->create(['contact_id' => 2]);
    $first = ['document' => UploadedFile::fake()->image('test.png'), 'deal_id' => 2, 'category' => 'credit'] + ($this->fields)();
    $this->actingAs($this->employee)->post($this->uploads, $first)->assertSessionHasNoErrors();
    $this->post($this->uploads, $first)->assertSessionHasNoErrors();
    $this->postJson($this->uploads, ['document' => UploadedFile::fake()->image('test.png', 50, 50)] + $first)->assertJsonValidationErrors('request_key');
    $this->post($this->uploads, ['document' => UploadedFile::fake()->image('other.jpg'), 'deal_id' => $other->id] + ($this->upload)())->assertSessionHasNoErrors();
    $this->post($this->uploads, ($this->upload)())->assertSessionHasNoErrors();
    $this->assertDatabaseCount('client_documents', 3);
    expect(Storage::disk('client-documents')->allFiles())->toHaveCount(3);
    $this->getJson($this->base.$this->suffix)->assertJsonCount(3, 'history')->assertJsonCount(5, 'files');
    $this->getJson($this->base.$this->suffix.'&deal_id=2')->assertJsonCount(1, 'history')
        ->assertJsonPath('files.0.name', 'test.png')->assertDontSee('other.jpg')->assertDontSee('test.pdf');
    $this->getJson($this->base.$this->suffix.'&deal_id='.$other->id)->assertJsonCount(1, 'files')
        ->assertJsonPath('files.0.media_type', 'image/jpeg')->assertDontSee('test.png');
    $this->get($this->uploads.'/1/preview'.$this->suffix.'&deal_id='.$other->id)->assertNotFound();
    $this->get('/contacts/1/files/uploads/1/preview'.$this->suffix)->assertNotFound();
    $this->get($this->uploads.'/1/download?generation='.Str::uuid())->assertNotFound();
});

it('rejects invalid uploads without persisting metadata or bytes', function (): void {
    $this->postJson($this->uploads, ($this->upload)())->assertUnauthorized();
    $this->getJson($this->uploads.'/1/download'.$this->suffix)->assertUnauthorized();
    $this->actingAs($this->admin);
    config(['leviosa.document_max_kb' => 1]);
    foreach ([
        ['document' => UploadedFile::fake()->createWithContent('test.pdf', 'this is plain text')],
        ['document' => UploadedFile::fake()->createWithContent('test.pdf', '%PDF-1.4 truncated')],
        ['document' => UploadedFile::fake()->createWithContent('test.jpg', "%PDF-1.4\n%%EOF")],
        ['document' => UploadedFile::fake()->createWithContent('test.pdf', "%PDF-1.4\n".str_repeat('x', 1024)."\n%%EOF")],
        ['document' => UploadedFile::fake()->image('x.gif')],
        ['document' => UploadedFile::fake()->image('x.php.jpg.php')],
        ['storage_key' => 'private-key'],
        ['added_by' => 2],
        ['deal_id' => 1],
        ['category' => 'agreement', 'deal_id' => 2, 'quote_id' => 1],
        ['generation' => (string) Str::uuid()],
    ] as $invalid) {
        $this->postJson($this->uploads, $invalid + ($this->upload)())->assertUnprocessable();
    }
    $this->assertDatabaseCount('client_documents', 0);
    $this->assertDatabaseCount('client_file_events', 0);
    expect(Storage::disk('client-documents')->allFiles())->toBeEmpty();
});

it('advertises a usable upload limit under both PHP and CRM limits', function (): void {
    $this->actingAs($this->admin);
    $configured = config('leviosa.document_max_kb');
    $limit = $this->getJson($this->base.$this->suffix)->assertOk()->json('max_kb');
    expect($limit)->toBeGreaterThan(0)->toBeLessThanOrEqual($configured);
    $phpLimit = ini_parse_quantity(ini_get('upload_max_filesize'));
    $postLimit = ini_parse_quantity(ini_get('post_max_size'));
    if ($phpLimit > 0) {
        expect($limit * 1024)->toBeLessThanOrEqual($phpLimit);
    }
    if ($postLimit > 0) {
        expect($limit * 1024)->toBeLessThan($postLimit);
    }
    config(['leviosa.document_max_kb' => 100]);
    $this->getJson($this->base.$this->suffix)->assertJsonPath('max_kb', min($limit, 100));
});

it('rejects a truncated scan before saving a file or logging an upload', function (string $extension): void {
    $name = 'incomplete.'.$extension;
    $image = UploadedFile::fake()->image($name, 30, 30);
    $partial = UploadedFile::fake()->createWithContent($name, substr($image->getContent(), 0, -12));
    $this->actingAs($this->admin)
        ->postJson($this->uploads, ['document' => $partial] + ($this->upload)('id'))
        ->assertJsonValidationErrors('document');
    $this->assertDatabaseCount('client_documents', 0);
    $this->assertDatabaseCount('client_file_events', 0);
    expect(Storage::disk('client-documents')->allFiles())->toBeEmpty();
})->with(['png', 'jpg']);

it('cleans up the private upload when its history cannot be saved', function (): void {
    ClientFileEvent::creating(function (): void {
        throw ValidationException::withMessages(['save' => 'Synthetic failure']);
    });
    $this->actingAs($this->admin)->postJson($this->uploads, ($this->upload)())->assertJsonValidationErrors('save');
    $this->assertDatabaseCount('client_documents', 0);
    expect(Storage::disk('client-documents')->allFiles())->toBeEmpty();
});

it('keeps private metadata and SQL bindings out of document insert failure logs', function (): void {
    Log::spy();
    ClientDocument::creating(function (ClientDocument $document): void {
        $document->added_by = null;
    });
    $this->actingAs($this->admin)->postJson($this->uploads, ($this->upload)('id'))
        ->assertJsonValidationErrors('save')->assertDontSee('test.pdf')->assertDontSee('storage_key');
    Log::shouldHaveReceived('error')->once()->with('Document write failed', [
        'operation' => 'document.add', 'sqlstate' => '23000',
    ]);
    $this->assertDatabaseCount('client_documents', 0);
    expect(Storage::disk('client-documents')->allFiles())->toBeEmpty();
});

it('does not record a successful read for a missing or incomplete upload', function (): void {
    $this->actingAs($this->admin)->post($this->uploads, ($this->upload)())->assertSessionHasNoErrors();
    $file = ClientDocument::sole();
    $disk = Storage::disk('client-documents');
    $path = $this->uploads.'/'.$file->id;
    $pending = $this->get($path.'/download'.$this->suffix)->assertOk();
    $disk->put($file->storage_key, '%PDF-');
    expect($pending->streamedContent())->toBe('%PDF-');
    $this->get($path.'/preview'.$this->suffix)->assertNotFound();
    $disk->delete($file->storage_key);
    $this->get($path.'/download'.$this->suffix)->assertNotFound();
    expect(ClientFileEvent::sole()->action)->toBe('Uploaded');
});

it('associates explicit evidence only with the recorded signature for its own job and quote', function (): void {
    $this->actingAs($this->employee);
    $fields = ($this->upload)('agreement') + ['deal_id' => 3, 'quote_id' => 3];
    $path = '/contacts/3/files/uploads';
    $this->post($path, $fields)->assertSessionHasNoErrors();
    $job = Deal::findOrFail(3);
    expect($job->lead->stage)->toBe('Pending')->and($job->signature)->toBeNull();
    $this->assertDatabaseMissing('invoices', ['deal_id' => 3]);
    $evidence = ['quote_id' => 3, 'version' => 1];
    $this->patchJson($path.'/1/evidence', ['signature_id' => 2] + $evidence + ($this->fields)())->assertJsonValidationErrors('signature_id');
    $this->post('/deals/3/signature', ($this->fields)() + ['quote_id' => 3, 'reference' => 'TEST-ONLY', 'occurred_at' => '2027-01-15T12:00'])->assertSessionHasNoErrors();
    $signature = $job->refresh()->signature;
    $this->patchJson($path.'/1/evidence', ['signature_id' => $signature->id, 'quote_id' => 2] + $evidence + ($this->fields)())->assertJsonValidationErrors('signature_id');
    $this->patch($path.'/1/evidence', ['signature_id' => $signature->id] + $evidence + ($this->fields)())->assertSessionHasNoErrors();
    $this->getJson('/contacts/3/files'.$this->suffix)->assertJsonCount(2, 'files')
        ->assertJsonPath('files.0.signature_id', $signature->id)->assertJsonPath('files.0.quote_version', 1)
        ->assertJsonPath('files.1.source', 'generated');
    $this->patchJson($path.'/1', ['category' => 'credit', 'version' => 2] + ($this->fields)())->assertForbidden();
    $this->deleteJson($path.'/1', ($this->fields)())->assertStatus(405);
    $this->assertDatabaseCount('signatures', 3);
    $this->assertDatabaseCount('invoices', 3);
});

it('clears only the current demo uploads during an authorized local reset', function (): void {
    $disk = Storage::disk('client-documents');
    $disk->put('unrelated', 'separate test file');
    $this->actingAs($this->admin)->post($this->uploads, ($this->upload)('ss_card') + ['deal_id' => 2])->assertSessionHasNoErrors();
    $key = ClientDocument::sole()->storage_key;
    $reset = ['generation' => $this->generation, 'confirmation' => 'RESET'];

    $this->actingAs($this->employee)->post('/setup/reset', $reset)->assertForbidden();
    $disk->assertExists($key);
    $this->actingAs($this->admin)->post('/setup/reset', $reset)->assertSessionHasNoErrors();

    $disk->assertMissing($key)->assertExists('unrelated');
    $this->assertDatabaseCount('client_documents', 0);
    $this->assertDatabaseCount('client_file_events', 0);
    $this->get($this->uploads.'/1/preview'.$this->suffix)->assertNotFound();
});
