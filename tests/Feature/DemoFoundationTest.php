<?php

use App\Models\Broker;
use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\PersonalView;
use App\Models\Service;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\DemoDataset;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->sam = User::where('demo_account', 'sam')->sole();
    $this->alex = User::where('demo_account', 'alex')->sole();
    $this->generation = DemoState::sole()->generation;
});

it('sets a local password only for a seeded account after private confirmation', function (): void {
    $original = $this->sam->password;
    $password = Str::random(20);
    $this->artisan('demo:password', ['account' => 'unknown'])->assertFailed();
    $this->artisan('demo:password', ['account' => 'sam'])
        ->expectsQuestion('New local demo password (10 to 72 bytes)', $password)
        ->expectsQuestion('Repeat password', Str::random(20))
        ->assertFailed();
    expect($this->sam->refresh()->password)->toBe($original);
    $this->artisan('demo:password', ['account' => 'sam'])
        ->expectsQuestion('New local demo password (10 to 72 bytes)', $password)
        ->expectsQuestion('Repeat password', $password)
        ->assertSuccessful();
    expect(Hash::check($password, $this->sam->refresh()->password))->toBeTrue();
});

it('authenticates seeded active staff, changes the session and signs out', function (): void {
    $password = Str::random(20);
    $this->sam->update(['password' => $password]);
    $this->from('/login')->post('/login', ['email' => $this->sam->email, 'password' => Str::random(20)])
        ->assertRedirect('/login')->assertSessionHasErrors('email');
    $this->assertGuest();
    $before = session()->getId();
    $this->post('/login', ['email' => strtoupper($this->sam->email), 'password' => $password])
        ->assertRedirect(route('home'));
    $this->assertAuthenticatedAs($this->sam);
    expect(session()->getId())->not->toBe($before);
    $this->post('/logout')->assertRedirect(route('login'));
    $this->assertGuest();
    $this->get('/search?q=Maya')->assertRedirect(route('login'));
});

it('denies deactivated accounts on login and on already established sessions', function (): void {
    $password = Str::random(20);
    $this->sam->forceFill(['password' => $password, 'active' => false])->save();
    $this->post('/login', ['email' => $this->sam->email, 'password' => $password])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->actingAs($this->sam)->get('/')->assertForbidden();
    $this->assertGuest();
});

it('applies rate limiting to repeated bad credentials', function (): void {
    $fields = ['email' => $this->sam->email, 'password' => Str::random(20)];
    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', $fields)->assertSessionHasErrors('email');
    }
    $this->post('/login', $fields)->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Try again in a minute.']);
});

it('limits resetting to an authorized admin and requires deliberate confirmation and current generation', function (): void {
    $fields = ['confirmation' => 'RESET', 'generation' => $this->generation];
    $this->post('/setup/reset', $fields)->assertRedirect(route('login'));
    $this->actingAs($this->sam)->post('/setup/reset', $fields)->assertForbidden();
    $this->actingAs($this->alex)->post('/setup/reset', ['generation' => $this->generation])->assertSessionHasErrors('confirmation');
    expect(DemoState::sole()->generation)->toBe($this->generation);
    $this->post('/setup/reset', $fields)->assertRedirect(route('setup'));
    $newGeneration = DemoState::sole()->generation;
    expect($newGeneration)->not->toBe($this->generation);
    $this->post('/setup/reset', $fields)->assertSessionHasErrors('generation');
    $this->post('/leads', $fields)->assertSessionHasErrors('generation');
    expect(DemoState::sole()->generation)->toBe($newGeneration);
});

it('reproduces identical sample records after two resets, preserving credentials and non-demo records', function (): void {
    $snapshot = static fn () => collect([Broker::class, Service::class, Contact::class, Lead::class, LeadEvent::class])
        ->map(fn (string $model) => $model::orderBy('id')->get()->toArray())->all();
    $initial = $snapshot();
    expect(array_map('count', $initial))->toBe([4, 4, 4, 24, 42]);
    $password = Str::random(20);
    $this->sam->update(['password' => $password]);
    DB::table('brokers')->insert(['id' => 900, 'code' => 'outside', 'name' => 'Outside', 'normalized_name' => 'outside']);
    Broker::findOrFail(1)->update(['name' => 'Sample edit']);
    PersonalView::factory()->create(['user_id' => $this->sam->id]);
    $this->seed();
    expect(Broker::findOrFail(1)->name)->toBe('Sample edit')
        ->and(DemoState::sole()->generation)->toBe($this->generation);
    $this->artisan('demo:reset')->assertFailed();
    expect(Broker::findOrFail(1)->name)->toBe('Sample edit');
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $previous = DemoState::sole()->generation;
        $this->artisan('demo:reset', ['--target' => 'leviosa-demo'])->assertSuccessful();
        expect(DemoState::sole()->generation)->not->toBe($previous)
            ->and($snapshot())->toBe($initial)
            ->and(PersonalView::count())->toBe(0)
            ->and(Broker::find(900))->toBeNull()
            ->and(Hash::check($password, $this->sam->refresh()->password))->toBeTrue();
        $this->assertDatabaseHas('brokers', ['id' => 900, 'is_demo' => false]);
    }
});

it('rolls back all records and the generation if fixture insertion fails', function (): void {
    Broker::findOrFail(1)->update(['name' => 'Keep me']);
    DB::statement("CREATE TRIGGER fail_seed BEFORE INSERT ON leads BEGIN SELECT RAISE(ABORT, 'injected fixture failure'); END");
    expect(fn () => app(DemoDataset::class)->reset())->toThrow(QueryException::class);
    expect(DemoState::sole()->generation)->toBe($this->generation)
        ->and(Broker::findOrFail(1)->name)->toBe('Keep me')
        ->and(Lead::count())->toBe(24)
        ->and(LeadEvent::count())->toBe(42);
});

it('never cascades a reset into an unmarked record linked to a demo lead', function (): void {
    $event = LeadEvent::firstOrFail();
    DB::table('lead_events')->where('id', $event->id)->update(['is_demo' => false]);
    expect(fn () => app(DemoDataset::class)->reset())->toThrow(QueryException::class);
    expect(DemoState::sole()->generation)->toBe($this->generation)
        ->and(Lead::count())->toBe(24)
        ->and(LeadEvent::count())->toBe(41);
    $this->assertDatabaseHas('lead_events', ['id' => $event->id, 'is_demo' => false]);
});

it('rejects SQLite storage with an unrelated filename before seeding or resetting', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'unrelated-crm-');
    $original = DB::getDefaultConnection();
    config(['database.connections.unrelated' => ['driver' => 'sqlite', 'database' => $file]]);
    DB::setDefaultConnection('unrelated');
    try {
        $dataset = app(DemoDataset::class);
        expect(fn () => $dataset->seed())->toThrow(RuntimeException::class, 'dedicated local');
        expect(fn () => $dataset->reset())->toThrow(RuntimeException::class, 'dedicated local');
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('unrelated');
        unlink($file);
    }
});

it('refuses to reset an unmarked database or a nonlocal environment', function (): void {
    $dataset = app(DemoDataset::class);
    app()->instance('env', 'production');
    expect(fn () => $dataset->reset())->toThrow(RuntimeException::class, 'dedicated local');
    app()->instance('env', 'testing');
    DemoState::sole()->update(['target' => 'unknown']);
    expect(fn () => $dataset->reset())->toThrow(RuntimeException::class, 'marker missing');
    expect(Lead::count())->toBe(24);
});

it('keeps the rehearsal clock independent of system time and stores events in UTC', function (): void {
    $clock = app(BusinessClock::class);
    expect($clock->now()->format('Y-m-d H:i T'))->toBe('2027-01-15 12:00 EST');
    $rae = Lead::where('walkthrough_key', 'rae')->sole();
    expect($rae->entered_at->format('Y-m-d H:i T'))->toBe('2027-01-14 14:00 UTC')
        ->and($rae->events()->sole()->actor_id)->toBe($this->sam->id)
        ->and($rae->service->name)->toBe('Card stacking and business lines of credit')
        ->and($rae->broker->name)->toBe('Chaim Herman');
    config(['leviosa.timezone' => 'America/Chicago', 'leviosa.now' => '2027-01-01 13:45:00']);
    expect($clock->now()->format('Y-m-d H:i T'))->toBe('2027-01-01 13:45 CST');
});

it('blocks outgoing HTTP from the web runtime and jobs and limits mail to local memory', function (): void {
    expect(fn () => Http::get('https://forwarder.example.test/me/messages'))->toThrow(StrayRequestException::class);
    expect(fn () => dispatch_sync(new class
    {
        public function handle(): void
        {
            Http::post('https://forwarder.example.test/me/sendMail');
        }
    }))->toThrow(StrayRequestException::class);
    expect(config('mail.default'))->toBe('array')
        ->and(array_keys(config('mail.mailers')))->toBe(['array']);
    expect(fn () => Mail::mailer('smtp'))->toThrow(InvalidArgumentException::class);
});
