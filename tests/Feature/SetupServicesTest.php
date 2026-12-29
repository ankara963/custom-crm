<?php

use App\Models\Broker;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('activates the four approved services in an empty directory without seeding sample data', function (): void {
    $this->artisan('crm:setup-services')->assertSuccessful();

    expect(Service::where('active', true)->orderBy('name')->pluck('name')->all())->toBe([
        'Card stacking and business lines of credit',
        'Inquiry removal',
        'Maxed-out credit card relief',
        'Quick credit repair',
    ]);
    foreach (['brokers', 'users', 'leads', 'contacts', 'deals'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
});

it('previews a mixed directory without writing to it', function (): void {
    Service::factory()->create(['name' => 'Quick credit repair']);
    Service::factory()->create(['name' => 'Inquiry removal', 'active' => false]);
    $before = Service::orderBy('id')->get()->toArray();

    $this->artisan('crm:setup-services', ['--dry-run' => true])
        ->expectsOutputToContain('Already active · Quick credit repair')
        ->expectsOutputToContain('Reactivate · Inquiry removal')
        ->expectsOutputToContain('Create · Maxed-out credit card relief')
        ->assertSuccessful();

    expect(Service::orderBy('id')->get()->toArray())->toBe($before);
});

it('reuses approved entries in place and leaves other services and brokers alone on repeated runs', function (): void {
    $active = Service::factory()->create(['name' => 'QUICK credit Repair']);
    $archived = Service::factory()->create(['name' => 'Maxed–out Credit Card Relief', 'active' => false]);
    $combined = Service::factory()->create(['name' => 'Card Stacking & Business Lines of Credit']);
    $unrelated = Service::factory()->create(['name' => 'Quick credit repair plus', 'active' => false]);
    $broker = Broker::factory()->create(['name' => 'Getzy', 'active' => false]);
    $unchanged = [$active->refresh(), $combined->refresh(), $unrelated->refresh(), $broker->refresh()];

    $this->artisan('crm:setup-services')->assertSuccessful();

    $this->assertDatabaseCount('services', 5);
    $this->assertDatabaseHas('services', ['id' => $archived->id, 'code' => $archived->code, 'name' => $archived->name, 'active' => true]);
    $this->assertDatabaseHas('services', ['name' => 'Inquiry removal', 'active' => true]);
    foreach ($unchanged as $entry) {
        expect($entry->fresh()->toArray())->toBe($entry->toArray());
    }
    $this->assertDatabaseCount('brokers', 1);

    $after = Service::orderBy('id')->get()->toArray();
    $this->travel(2)->minutes();
    $this->artisan('crm:setup-services')->assertSuccessful();
    expect(Service::orderBy('id')->get()->toArray())->toBe($after);
});

it('stops before changing any services if the combined service is ambiguous', function (): void {
    Service::factory()->create(['name' => 'Quick credit repair', 'active' => false]);
    Service::factory()->create(['name' => 'Card stacking & business lines of credit', 'active' => false]);
    Service::factory()->create(['name' => 'Card stacking and business lines of credit']);
    $before = Service::orderBy('id')->get()->toArray();

    $this->artisan('crm:setup-services')->expectsOutputToContain('directory conflict')->assertFailed();

    expect(Service::orderBy('id')->get()->toArray())->toBe($before);
});

it('protects records outside the CRM and conflicting normalized names', function (string $name, bool $inWorkspace): void {
    DB::table('services')->insert([
        'code' => 'existing', 'name' => $name, 'normalized_name' => 'inquiry removal',
        'is_demo' => $inWorkspace, 'active' => false,
    ]);

    $this->artisan('crm:setup-services')->assertFailed();

    $this->assertDatabaseCount('services', 1);
    $this->assertDatabaseHas('services', ['code' => 'existing', 'name' => $name, 'active' => false, 'is_demo' => $inWorkspace]);
})->with([['Inquiry removal', false], ['Separate service', true]]);
