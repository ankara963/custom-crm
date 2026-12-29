<?php

use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoCall;
use App\Models\DemoState;
use App\Models\EmailDraft;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Quote;
use App\Models\User;
use App\Support\DemoDataset;
use App\Support\Outreach;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\CallProvider;

beforeEach(function (): void {
    $socket = getenv('CRM_TEST_MYSQL_SOCKET');
    if (! $socket) {
        $this->markTestSkipped('Provide a disposable MySQL socket in CRM_TEST_MYSQL_SOCKET.');
    }

    $database = 'crm_test_'.bin2hex(random_bytes(8));
    $connection = [
        'driver' => 'mysql', 'unix_socket' => $socket, 'username' => getenv('CRM_TEST_MYSQL_USER') ?: 'root',
        'password' => getenv('CRM_TEST_MYSQL_PASSWORD') ?: '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
    ];
    config([
        'database.connections.server' => $connection + ['database' => ''],
        'database.connections.workspace' => $connection + ['database' => $database],
    ]);
    $server = Schema::connection('server');
    $server->createDatabase($database);
    $this->beforeApplicationDestroyed(function () use ($server, $database): void {
        DB::purge('workspace');
        $server->dropDatabaseIfExists($database);
    });
    DB::setDefaultConnection('workspace');
});

it('migrates and rolls back the sales cycle with billing and communication protections on MySQL', function (): void {
    $this->artisan('migrate')->assertSuccessful();
    $invoice = Invoice::factory()->create();
    $deal = $invoice->deal;
    $deal->update(['current_quote_id' => $invoice->quote_id]);
    expect(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['total_cents' => 1]))->toThrow(QueryException::class);
    expect(fn () => Invoice::factory()->create(['total_cents' => 0]))->toThrow(QueryException::class);
    Quote::factory()->for($deal)->create(['version' => 2, 'status' => 'given']);
    Quote::factory()->for($deal)->create(['version' => 3]);
    expect(fn () => Quote::factory()->for($deal)->create(['version' => 4]))->toThrow(UniqueConstraintViolationException::class);

    $actor = $deal->converted_by;
    $call = DemoCall::factory()->create(['actor_id' => $actor, 'lead_id' => $deal->lead_id]);
    expect(fn () => DemoCall::factory()->create(['actor_id' => $actor, 'state' => 'ended']))->toThrow(UniqueConstraintViolationException::class);
    $call->update(['state' => 'finished']);
    DemoCall::factory()->create(['actor_id' => $actor, 'lead_id' => $deal->lead_id]);
    $draft = ['author_id' => $actor, 'lead_id' => $deal->lead_id];
    EmailDraft::factory()->create($draft);
    expect(fn () => EmailDraft::factory()->create($draft))->toThrow(UniqueConstraintViolationException::class);
    foreach (['closed', 'receipt'] as $type) {
        $event = ['lead_id' => $deal->lead_id, 'actor_id' => $actor, 'type' => $type, 'source_type' => $type, 'source_id' => 1];
        LeadEvent::factory()->create($event);
        expect(fn () => LeadEvent::factory()->create($event))->toThrow(UniqueConstraintViolationException::class);
    }

    $this->artisan('migrate:rollback', ['--step' => DB::table('migrations')->where('migration', '>=', '2026_12_28_213633')->count()])->assertSuccessful();
    $this->artisan('migrate')->assertSuccessful();
    $this->assertDatabaseCount('quotes', 0);
});

it('resumes the MySQL 1824 failure without losing existing deals or allowing duplicate conversions', function (): void {
    $this->artisan('migrate')->assertSuccessful();
    $this->artisan('migrate:rollback', ['--step' => DB::table('migrations')->where('migration', '>=', '2026_12_29')->count()])->assertSuccessful();
    // Recreate the committed DDL at the old forward reference, before the fluent unique index.
    Schema::table('deals', function (Blueprint $table): void {
        $table->dropForeign(['current_quote_id']);
        $table->index('lead_id', 'lead_lookup');
        $table->dropUnique(['lead_id']);
    });
    Schema::drop('quote_rows');
    Schema::drop('quotes');
    DB::table('migrations')->where('migration', '2026_12_28_213633_add_sales_workflow')->delete();
    $deal = Deal::factory()->create();

    $this->artisan('migrate')->assertSuccessful();
    $this->assertModelExists($deal);
    expect(fn () => $deal->update(['current_quote_id' => 999]))->toThrow(QueryException::class);
    expect(fn () => $deal->replicate()->fill(['current_quote_id' => null])->save())->toThrow(UniqueConstraintViolationException::class);
    $quote = Quote::factory()->for($deal)->create();
    $deal->update(['current_quote_id' => $quote->id]);
    $this->assertDatabaseHas('deals', ['id' => $deal->id, 'current_quote_id' => $quote->id]);
});

it('initializes staff without sample sales, allows login and prevents demo resets on MySQL', function (): void {
    $this->artisan('migrate')->assertSuccessful();
    $this->seed();
    $generation = DemoState::sole()->generation;
    $admin = User::where('demo_account', 'alex')->sole();
    $password = Str::random(24);
    $this->artisan('demo:password alex')
        ->expectsQuestion('New password (10 to 72 bytes)', $password)
        ->expectsQuestion('Repeat password', $password)->assertSuccessful();
    $this->seed();
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('leads', 0);
    $this->post('/login', ['email' => $admin->email, 'password' => $password])->assertRedirect(route('home'));
    $this->assertAuthenticatedAs($admin);
    $this->get('/')->assertOk();
    $this->get('/setup')->assertInertia(fn (Assert $page) => $page->where('canResetDemo', false));
    $this->post('/leads', [
        'name' => 'Test inquiry', 'email' => 'inquiry@example.test', 'owner_id' => $admin->id,
        'source' => 'direct', 'request_key' => (string) Str::uuid(), 'generation' => $generation,
    ])->assertSessionHasNoErrors();
    $this->post('/setup/reset', ['generation' => $generation, 'confirmation' => 'RESET'])->assertForbidden();
    expect(fn () => app(DemoDataset::class)->reset())->toThrow(RuntimeException::class);
    $this->assertDatabaseHas('leads', ['email' => 'inquiry@example.test']);
    expect(DemoState::sole()->generation)->toBe($generation);
});

it('issues the first invoice from a given quote without importing any sample ledger', function (): void {
    $this->artisan('migrate')->assertSuccessful();
    $this->seed();
    $this->actingAs(User::where('demo_account', 'alex')->sole());
    $deal = Deal::factory()->create();
    $identity = ['generation' => DemoState::sole()->generation, 'current_quote_id' => null];
    $this->post("/deals/{$deal->id}/quotes", $identity + [
        'deal_version' => 1, 'request_key' => (string) Str::uuid(), 'amount' => '100', 'payment_type' => 'full',
        'rows' => [['kind' => 'full', 'amount' => '100', 'due_date' => '2027-01-15']],
    ])->assertSessionHasNoErrors();
    $quote = $deal->quotes()->sole();
    $this->post("/quotes/{$quote->id}/give", $identity + [
        'deal_version' => 2, 'revision' => 1, 'request_key' => (string) Str::uuid(),
        'channel' => 'phone', 'occurred_at' => '2027-01-15T12:00',
    ])->assertSessionHasNoErrors();

    $this->postJson("/deals/{$deal->id}/receipts", [
        'generation' => $identity['generation'], 'quote_id' => $quote->id, 'request_key' => (string) Str::uuid(),
        'amount' => '100', 'received_on' => '2027-01-15', 'reference' => 'First receipt',
    ])->assertOk();
    $this->assertDatabaseHas('invoices', ['number' => 'SAMPLE-0001', 'quote_id' => $quote->id, 'total_cents' => 10000]);
    $this->assertDatabaseCount('allocations', 1);
    $this->get('/invoices/'.Invoice::sole()->id.'/pdf?generation='.$identity['generation'])
        ->assertOk()->assertDownload('SAMPLE-0001.pdf')->assertHeader('Content-Type', 'application/pdf')
        ->assertSee('Pay in full')->assertSee('$100.00')->assertDontSee('First receipt');
    $this->get('/deals')->assertOk();
    $this->get('/reports')->assertOk();
});

it('keeps uploaded files and provider history scoped to the correct MySQL workspace and staff role', function (): void {
    $this->artisan('migrate')->assertSuccessful();
    $this->seed();
    Storage::fake('client-documents');
    Http::preventStrayRequests();
    Http::fakeSequence()->push(['value' => []])->push('', 202);
    config([
        'calling.adapter' => CallProvider::class, 'calling.account' => 'qa', 'calling.webhook_secret' => 'test-only',
        'services.outlook.url' => 'https://forwarder.test', 'services.outlook.key' => 'fake',
        'services.outlook.mailbox' => 'qa-mailbox', 'services.outlook.address' => 'shared@example.test',
    ]);
    $admin = User::where('demo_account', 'alex')->sole();
    $this->actingAs($admin);
    $contact = Contact::factory()->create(['phone' => '+1 202 555 0123']);
    $lead = Lead::factory()->create([
        'contact_id' => $contact->id, 'email' => $contact->email, 'phone' => $contact->phone,
        'creator_id' => $admin->id, 'owner_id' => $admin->id,
    ]);
    $generation = DemoState::sole()->generation;
    $action = fn () => ['generation' => $generation, 'request_key' => (string) Str::uuid()];
    $files = "/contacts/{$contact->id}/files";
    $this->post($files.'/uploads', $action() + [
        'category' => 'id', 'document' => UploadedFile::fake()->image('dummy-id.png'),
    ])->assertSessionHasNoErrors();
    $this->getJson($files.'?generation='.$generation)->assertOk()->assertJsonCount(1, 'files')
        ->assertJsonPath('history.0.action', 'Uploaded');
    $version = Outreach::for($lead)['version'];
    $start = $action() + ['outreach_version' => $version, 'cold' => true];
    $call = $this->postJson("/leads/{$lead->id}/calls", $start)->assertOk()->json('call.id');
    $this->postJson("/leads/{$lead->id}/calls", $start)->assertOk()->assertJsonPath('call.id', $call);
    $this->get('/calls?view=cold')->assertInertia(fn (Assert $page) => $page->where('rows.0.live_call.state', 'ringing'));
    $this->postJson("/calls/{$call}/end", $action())->assertOk()->assertJsonPath('call.state', 'completed');
    $this->getJson('/outlook/api/check')->assertOk();
    $send = [
        'from' => 'shared@example.test', 'to' => [$contact->email], 'subject' => 'QA', 'body' => 'Synthetic message',
        'outreach' => ['lead_id' => $lead->id, 'version' => $version],
        'request_key' => (string) Str::uuid(), 'confirmed' => true,
    ];
    $this->postJson('/outlook/api/send', $send)->assertOk();
    $this->postJson('/outlook/api/send', $send)->assertOk();
    Http::assertSentCount(2);
    $this->get("/contacts/{$contact->id}")->assertInertia(fn (Assert $page) => $page->has('providerEvents', 2));
    $this->actingAs(User::where('demo_account', 'sam')->sole());
    $this->getJson($files.'?generation='.$generation)->assertJsonCount(0, 'files')->assertJsonCount(0, 'history');
    $this->get("/leads/{$lead->id}")->assertInertia(fn (Assert $page) => $page->has('providerEvents', 1)
        ->where('providerEvents.0.source_type', 'dialer'));
    $this->assertDatabaseCount('live_calls', 1);
    $this->assertDatabaseCount('outlook_events', 1);
});

it('runs the approved directory setup twice then defers, declines and restricts a MySQL opportunity', function (): void {
    $this->artisan('migrate')->assertSuccessful();
    $this->seed();
    $admin = User::where('demo_account', 'alex')->sole();
    $this->actingAs($admin);
    $write = fn (array $fields) => $fields + [
        'generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid(),
    ];
    $this->post('/setup/services', $write(['name' => 'Quick credit repair']))->assertSessionHasNoErrors();
    $this->artisan('crm:setup-services')->assertSuccessful();
    $this->artisan('crm:setup-services')->assertSuccessful();
    $this->assertDatabaseCount('services', 4);
    $this->assertDatabaseCount('brokers', 0);
    $this->post('/leads', $write([
        'name' => 'QA Customer', 'email' => 'qa@example.test', 'source' => 'direct',
        'owner_id' => $admin->id, 'service_id' => 1,
    ]))->assertSessionHasNoErrors();
    $preview = $this->getJson('/leads/1/conversion')->assertOk()->json();
    $this->post('/leads/1/convert', $write([
        'choice' => 'new', 'service_id' => 1, 'name' => 'QA sale', 'version' => $preview['lead']['version'],
        'review' => $preview['review'],
    ]))->assertSessionHasNoErrors();
    $this->post('/deals/1/quotes', $write([
        'deal_version' => 1, 'amount' => '500', 'payment_type' => 'full', 'current_quote_id' => null,
        'rows' => [['kind' => 'full', 'amount' => '500', 'due_date' => '2027-01-22']],
    ]))->assertSessionHasNoErrors();
    $this->post('/quotes/1/give', $write([
        'deal_version' => 2, 'revision' => 1, 'current_quote_id' => null,
        'channel' => 'email', 'occurred_at' => '2027-01-15T12:00',
    ]))->assertSessionHasNoErrors();

    $followUp = fn (string $action, array $fields = []) => $this->post('/deals/1/follow-up', $write($fields + [
        'action' => $action, 'version' => Deal::sole()->version, 'quote_id' => 1,
    ]))->assertSessionHasNoErrors()->assertRedirect();
    $followUp('postpone', ['due_at' => '2027-01-22T10:00', 'assignee_id' => $admin->id]);
    $this->get('/deals?view=progress')->assertInertia(fn (Assert $page) => $page->where('total', 0));
    $this->get('/deals?view=postponed')->assertInertia(fn (Assert $page) => $page->where('total', 1));
    $followUp('resume');
    $followUp('decline', ['reason' => 'Customer declined']);
    $this->get('/deals?view=declined')->assertInertia(fn (Assert $page) => $page->where('total', 1));
    $this->post('/contacts/1/preference', $write(['action' => 'restrict', 'version' => 1]))->assertSessionHasNoErrors();
    $this->get('/deals?view=restricted')->assertInertia(fn (Assert $page) => $page->where('total', 1));
    $this->get('/reports?view=pipeline')->assertOk();
    $this->assertDatabaseCount('invoices', 0);
});
