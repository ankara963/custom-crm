<?php

use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Invoice;
use App\Models\SampleFile;
use App\Models\User;
use App\Support\FileFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->alex = User::where('demo_account', 'alex')->sole();
    $this->sam = User::where('demo_account', 'sam')->sole();
    $this->generation = DemoState::sole()->generation;
    $this->suffix = '?generation='.$this->generation;
    $this->fields = fn () => ['generation' => $this->generation, 'request_key' => (string) Str::uuid()];
});

it('09.B authorizes current staff on every catalog, preview and download request', function (): void {
    $path = '/contacts/2/files';
    $this->getJson($path.$this->suffix)->assertUnauthorized();
    $this->get($path.'/10/preview'.$this->suffix)->assertRedirect('/login');
    $this->actingAs($this->alex)->getJson($path.$this->suffix)
        ->assertOk()->assertJsonCount(4, 'files')->assertJsonCount(5, 'templates')
        ->assertJsonCount(5, 'categories')->assertJsonPath('files.1.name', 'Social Security card placeholder');
    $preview = $this->get($path.'/10/preview'.$this->suffix)->assertOk()->assertSee('Identification placeholder')
        ->assertSee('/leviosa-boost.png')
        ->assertSee('SAMPLE ONLY')->assertHeader('Cache-Control', 'no-store, private');
    expect($preview->headers->get('Content-Security-Policy'))->toContain("default-src 'none'", "img-src 'self'");
    $this->get($path.'/11/download'.$this->suffix)->assertOk()->assertDownload('sample-11.txt')->assertSee('SAMPLE ONLY');
    $this->get('/contacts/1/files/10/preview'.$this->suffix)->assertNotFound();
    $this->actingAs($this->sam)->getJson($path.$this->suffix)->assertOk()->assertJsonCount(2, 'files')
        ->assertJsonCount(3, 'categories')->assertJsonCount(3, 'templates')->assertDontSee('Identification placeholder')
        ->assertDontSee('Social Security card')->assertDontSee('id_example')->assertDontSee('card_example');
    foreach ([10, 11] as $id) {
        $this->get($path.'/'.$id.'/preview'.$this->suffix)->assertNotFound();
        $this->get($path.'/'.$id.'/download'.$this->suffix)->assertNotFound();
        $this->patchJson($path.'/'.$id, ($this->fields)() + ['category' => 'credit', 'version' => 1])->assertNotFound();
        $this->deleteJson($path.'/'.$id, ($this->fields)() + ['confirmed' => true, 'version' => 1])->assertNotFound();
    }
    $this->get($path.'/12/preview'.$this->suffix)->assertOk()->assertSee('Agreement example');
    $this->get($path.'/2/download'.$this->suffix)->assertRedirect('/invoices/2/pdf'.$this->suffix);
    $this->get($path.'/2/preview'.$this->suffix)->assertRedirect('/invoices/2');
});

it('checks both permission dimensions when the category is corrected', function (): void {
    $path = '/contacts/2/files';
    $this->actingAs($this->alex)->patch($path.'/11', ($this->fields)() + ['category' => 'credit', 'version' => 1])->assertSessionHasNoErrors();
    $this->patch($path.'/12', ($this->fields)() + ['category' => 'id', 'version' => 1])->assertSessionHasNoErrors();
    $this->actingAs($this->sam)->getJson($path.$this->suffix)->assertOk()->assertJsonCount(1, 'files')
        ->assertJsonPath('files.0.name', 'SAMPLE-0002');
    foreach ([11, 12] as $id) {
        $this->get($path.'/'.$id.'/preview'.$this->suffix)->assertNotFound();
        $this->get($path.'/'.$id.'/download'.$this->suffix)->assertNotFound();
    }
    $this->postJson($path, ($this->fields)() + ['template' => 'id_example', 'category' => 'invoice'])
        ->assertUnprocessable()->assertJsonValidationErrors('template');
    $this->postJson($path, ($this->fields)() + ['template' => 'credit_example', 'category' => 'ss_card'])
        ->assertUnprocessable()->assertJsonValidationErrors('category');
    $this->assertDatabaseCount('sample_files', 5);
});

it('rejects arbitrary content, metadata injection and mismatched links', function (): void {
    $path = '/contacts/2/files';
    $this->actingAs($this->alex);
    $fields = ($this->fields)() + ['template' => 'invoice_example', 'category' => 'invoice'];
    foreach (['https://example.test/unknown', '../../../file', 'data:sample', 'issued_invoice', 'unknown'] as $template) {
        $this->postJson($path, ['template' => $template] + $fields)->assertUnprocessable()->assertJsonValidationErrors('template');
    }
    foreach (['url', 'path', 'bytes', 'source', 'added_by', 'contact_id', 'invoice_id'] as $extra) {
        $this->postJson($path, $fields + [$extra => '12'])->assertUnprocessable()->assertJsonValidationErrors('sample');
    }
    $this->post($path, $fields + ['attachment' => UploadedFile::fake()->create('fictional.txt', 1)])
        ->assertSessionHasErrors('sample');
    $this->postJson($path, $fields + ['deal_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('deal_id');
    $this->getJson($path.$this->suffix.'&deal_id=1')->assertNotFound();
    $this->patchJson('/contacts/1/files/12', ($this->fields)() + ['version' => 1, 'category' => 'credit'])->assertNotFound();
    $this->assertDatabaseCount('sample_files', 5);
});

it('limits an individual job to its own files even when a contact has two jobs', function (): void {
    $second = Deal::factory()->create(['contact_id' => 2]);
    $item = SampleFile::factory()->create(['contact_id' => 2, 'deal_id' => $second->id]);
    $invalid = SampleFile::factory()->create(['contact_id' => 2, 'deal_id' => 1]);
    $this->actingAs($this->alex)->getJson('/contacts/2/files'.$this->suffix)->assertOk()->assertJsonCount(5, 'files');
    $this->getJson('/contacts/2/files'.$this->suffix.'&deal_id='.$second->id)->assertOk()
        ->assertJsonCount(1, 'files')->assertJsonPath('files.0.id', $item->id);
    $this->getJson('/contacts/2/files'.$this->suffix.'&deal_id=2')->assertOk()->assertJsonCount(3, 'files')
        ->assertJsonPath('files.0.id', 12)->assertJsonPath('files.1.id', 11)->assertJsonPath('files.2.id', 2);
    $this->get('/contacts/2/files/'.$invalid->id.'/preview'.$this->suffix)->assertNotFound();
});

it('retries file links and protects stale classifications, removals and signature evidence', function (): void {
    $path = '/contacts/2/files';
    $signature = Deal::findOrFail(2)->signature->getAttributes();
    $this->actingAs($this->sam);
    $fields = ($this->fields)() + ['category' => 'agreement', 'template' => 'agreement_example', 'deal_id' => 2];
    $this->post($path, $fields)->assertSessionHasNoErrors();
    $this->post($path, $fields)->assertSessionHasNoErrors();
    $this->postJson($path, ['category' => 'credit'] + $fields)->assertJsonValidationErrors('request_key');
    $this->assertDatabaseCount('sample_files', 6);
    $new = SampleFile::latest('id')->firstOrFail();
    expect($new->added_by)->toBe($this->sam->id)->and($new->created_at->toDateTimeString())->toBe('2027-01-15 17:00:00');
    $url = $path.'/'.$new->id;
    $this->patchJson($url, ($this->fields)() + ['category' => 'id', 'version' => 1])->assertJsonValidationErrors('category');
    $this->patch($url, ($this->fields)() + ['category' => 'credit', 'version' => 1])->assertSessionHasNoErrors();
    $this->patchJson($url, ($this->fields)() + ['category' => 'invoice', 'version' => 1])->assertJsonValidationErrors('version');
    expect($new->refresh()->category)->toBe('credit')->and($new->template)->toBe('agreement_example');
    $this->deleteJson($url, ($this->fields)() + ['version' => 2])->assertJsonValidationErrors('confirmed');
    $delete = ($this->fields)() + ['version' => 2, 'confirmed' => true];
    $this->delete($url, $delete)->assertSessionHasNoErrors();
    $this->delete($url, $delete)->assertSessionHasNoErrors();
    $this->assertModelMissing($new);
    expect(Deal::findOrFail(2)->signature->getAttributes())->toEqual($signature);
});

it('keeps one generated protected link per invoice across reseeding and resets', function (): void {
    $this->actingAs($this->alex);
    $path = '/contacts/2/files/2';
    $this->patchJson($path, ($this->fields)() + ['version' => 1, 'category' => 'credit'])->assertForbidden();
    $this->deleteJson($path, ($this->fields)() + ['version' => 1, 'confirmed' => true])->assertForbidden();
    $baseline = SampleFile::orderBy('id')->get()->toArray();
    FileFixtures::import();
    SampleFile::attachInvoice(Invoice::findOrFail(2));
    expect(SampleFile::orderBy('id')->get()->toArray())->toBe($baseline);
    foreach ([1, 2] as $pass) {
        $this->post('/setup/reset', ['generation' => DemoState::sole()->generation, 'confirmation' => 'RESET'])->assertSessionHasNoErrors();
        expect(SampleFile::orderBy('id')->get()->toArray())->toBe($baseline);
        $this->get($path.'/preview'.$this->suffix)->assertNotFound();
        $this->get($path.'/download'.$this->suffix)->assertNotFound();
    }
});
