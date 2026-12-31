<?php

use App\Models\Broker;
use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\Service;
use App\Models\User;
use App\Support\ActivityQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function intakeFixture(): array
{
    return [
        'generation' => DemoState::firstOrFail()->generation,
        'request_key' => (string) Str::uuid(),
        'name' => '  Drew Jordan  ',
        'email' => 'drew@example.test',
        'phone' => '+1 (202) 555-0199',
        'source' => 'broker',
        'broker_id' => 1,
        'owner_id' => 1,
        'service_id' => 4,
        'note' => 'Looking for a business credit line.',
        'next_action' => 'Call Drew',
        'next_action_date' => '2027-01-18',
    ];
}

function fullIntakeFixture(array $details = []): array
{
    return intakeFixture() + ['intake' => [
        'ssn' => '000-12-3456',
        'dob' => '1992-02-29',
        'address' => '42 Fictional Court, Example, NY 10001',
        'mothers_maiden_name' => 'Sampleton',
        ...$details,
    ]];
}

beforeEach(function () {
    $this->seed();
    $this->actingAs(User::findOrFail(2));
});

describe('lead intake', function () {
    it('preserves Getzy and Sam when Alex transfers ownership and the record reloads', function () {
        $request = intakeFixture() + ['stage' => 'Closed', 'creator_id' => 1, 'entered_at' => '2024-01-01', 'return_to' => '/leads?view=mine&page=2'];
        $response = $this->post('/leads', $request);

        $response->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $request['request_key'])->sole();
        $response->assertRedirect(route('leads.show', ['lead' => $lead, 'return_to' => '/leads?view=mine&page=2']));
        expect($lead->name)->toBe('Drew Jordan')
            ->and($lead->owner->name)->toBe('Alex')
            ->and($lead->contact_id)->toBeNull()
            ->and($lead->normalized_phone)->toBe('2025550199')
            ->and($lead->phone)->toBe('+1 (202) 555-0199')
            ->and($lead->entered_at->toDateTimeString())->toBe('2027-01-15 17:00:00')
            ->and($lead->next_action_date->toDateString())->toBe('2027-01-18')
            ->and($lead->events()->sole()->changes['Note']['new'])->toBe($request['note']);
        $this->assertDatabaseCount('contacts', 4);

        $this->actingAs(User::findOrFail(1))->patch("/leads/{$lead->id}/owner", [
            'generation' => $request['generation'], 'version' => 1, 'owner_id' => 2,
            'broker_id' => 4, 'creator_id' => 1,
        ])->assertRedirectToRoute('leads.show', $lead);
        $lead->refresh();
        expect($lead->creator->name)->toBe('Sam')
            ->and($lead->owner->name)->toBe('Sam')
            ->and($lead->broker->name)->toBe('Getzy')
            ->and($lead->version)->toBe(2)
            ->and($lead->stage)->toBe('New lead');
        $event = $lead->events()->where('type', 'reassigned')->sole();
        expect($event->actor->name)->toBe('Alex')
            ->and($event->changes['Owner'])->toMatchArray(['old' => 'Alex', 'new' => 'Sam', 'old_id' => 1, 'new_id' => 2]);

        $this->get("/leads/{$lead->id}")->assertOk()->assertInertia(fn ($page) => $page
            ->where('lead.broker.name', 'Getzy')->where('lead.creator.name', 'Sam')
            ->where('lead.owner.name', 'Sam')->has('lead.events', 2));
    });

    it('requires a broker for referrals and clears stale broker selections for direct or unknown leads', function (string $source) {
        $input = intakeFixture();
        $this->post('/leads', [...$input, 'broker_id' => null])->assertSessionHasErrors('broker_id');
        $this->post('/leads', [...$input, 'source' => $source, 'save_and_new' => true, 'return_to' => '/brokers'])
            ->assertRedirect('/brokers');

        $this->assertDatabaseHas('leads', ['request_key' => $input['request_key'], 'source' => $source, 'broker_id' => null]);
    })->with(['direct', 'unknown']);

    it('returns the first result on retry, rejects a changed payload and scopes retry keys by actor', function () {
        $input = intakeFixture();
        $first = $this->post('/leads', $input);
        $first->assertSessionHasNoErrors();
        $this->post('/leads', $input)->assertRedirect($first->headers->get('Location'));
        $this->post('/leads', [...$input, 'name' => 'Other lead'])->assertSessionHasErrors('request_key');
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        expect($lead->events()->sole()->type)->toBe('created');

        $this->actingAs(User::findOrFail(1))->post('/leads', [...$input, 'separate' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('leads', 26);
    });

    it('quick creates with one contact method and keeps save and new inside the workspace', function (array $detail) {
        $input = [
            'generation' => DemoState::firstOrFail()->generation, 'request_key' => (string) Str::uuid(),
            'name' => 'Ana Lee', 'source' => 'direct', 'owner_id' => 2, 'save_and_new' => true,
            'return_to' => '//example.test', ...$detail,
        ];
        $this->post('/leads', $input)->assertRedirect('/leads');
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        expect($lead->service_id)->toBeNull()
            ->and($lead->next_action)->toBeNull()
            ->and($lead->note)->toBeNull()
            ->and($lead->email)->toBe($detail['email'] ?? null)
            ->and($lead->phone)->toBe($detail['phone'] ?? null);
    })->with([
        'email only' => [['email' => 'ana@example.test']],
        'phone only' => [['phone' => '(202) 555-0199']],
    ]);

    it('rolls back a history write failure, retains form input and allows a retry', function () {
        $input = intakeFixture();
        DB::statement("CREATE TRIGGER stop_history BEFORE INSERT ON lead_events BEGIN SELECT RAISE(FAIL, 'synthetic failure'); END");
        $this->from('/leads')->post('/leads', $input)->assertRedirect('/leads')
            ->assertSessionHasErrors('save')->assertSessionHasInput('note', $input['note']);
        $this->assertDatabaseCount('leads', 24);

        DB::statement('DROP TRIGGER stop_history');
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        expect(Lead::where('request_key', $input['request_key'])->sole()->events()->count())->toBe(1);
    });

    it('rejects unusable intake details', function (array $change, string $field) {
        $this->post('/leads', [...intakeFixture(), ...$change])->assertSessionHasErrors($field);
        $this->assertDatabaseCount('leads', 24);
    })->with([
        'blank name' => [['name' => '   '], 'name'],
        'no contact method' => [['email' => '', 'phone' => ''], 'email'],
        'invalid phone even with valid email' => [['phone' => '1234'], 'phone'],
        'invalid email even with valid phone' => [['email' => 'no-at'], 'email'],
        'owner missing' => [['owner_id' => null], 'owner_id'],
        'source missing' => [['source' => null], 'source'],
        'invalid date' => [['next_action_date' => '2027-02-30'], 'next_action_date'],
        'date needs action' => [['next_action' => ''], 'next_action'],
        'bad request key' => [['request_key' => 'x'], 'request_key'],
    ]);

    it('rejects newly selected inactive options, including archived staff', function () {
        User::whereKey(1)->update(['active' => false]);
        Broker::whereKey(1)->update(['active' => false]);
        Service::whereKey(4)->update(['active' => false]);
        $input = intakeFixture();
        $this->post('/leads', $input)->assertSessionHasErrors('broker_id');
        $this->post('/leads', [...$input, 'source' => 'direct'])->assertSessionHasErrors('service_id');
        $this->post('/leads', [...$input, 'source' => 'direct', 'service_id' => null])->assertSessionHasErrors('owner_id');
        $this->assertDatabaseCount('leads', 24);
    });
});

describe('private lead intake', function () {
    it('protects the full intake and only sends the details on an explicit administrator request', function (): void {
        $input = fullIntakeFixture([
            'other' => 'Private intake comment',
            'experian' => ['username' => 'report@example.test', 'password' => '  Sample password  '],
            'equifax' => ['username' => 'sample-eq', 'password' => 'Test-only-2'],
            'transunion' => ['username' => 'sample-tu', 'password' => 'Test-only-3'],
        ]);

        $this->post('/leads', $input)->assertSessionHasNoErrors();

        $lead = Lead::where('request_key', $input['request_key'])->sole();
        $path = "/leads/{$lead->id}";
        $private = ['000-12-3456', '000123456', '1992-02-29', '42 Fictional Court', 'Sampleton', 'Private intake comment', 'report@example.test', 'Sample password'];
        $history = $lead->events->toJson();
        foreach ($private as $value) {
            expect($lead->getRawOriginal('private_intake'))->not->toContain($value);
            expect($history)->not->toContain($value);
        }
        $this->get($path)->assertOk()->assertDontSee($private)->assertInertia(fn ($page) => $page
            ->where('hasPrivateIntake', false)->missing('lead.private_intake'));
        $this->actingAs(User::findOrFail(1))->get($path)->assertOk()->assertDontSee($private)->assertInertia(fn ($page) => $page
            ->where('hasPrivateIntake', true)->missing('lead.private_intake'));
        $this->getJson($path.'/intake?generation='.$input['generation'])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson([...$input['intake'], 'ssn' => '000123456', 'attachments' => []]);
    });

    it('accepts an unformatted SSN and skips empty logins and attachments', function (): void {
        $input = fullIntakeFixture(['ssn' => '000123456', 'equifax' => ['username' => '', 'password' => '']]);
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $input['request_key'])->sole();

        $this->actingAs(User::findOrFail(1))->getJson("/leads/{$lead->id}/intake?generation=".$input['generation'])
            ->assertOk()->assertJsonPath('ssn', '000123456')->assertJsonPath('attachments', [])
            ->assertJsonMissingPaths(['equifax', 'experian', 'transunion']);
    });

    it('preserves private details on ordinary edits and rejects a retry with a changed password', function (): void {
        $input = fullIntakeFixture(['equifax' => ['username' => 'demo-eq', 'password' => 'fictional']]);
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        $input['intake']['equifax']['password'] = 'another value';

        $this->post('/leads', $input)->assertSessionHasErrors('request_key')->assertSessionMissingInput('intake');
        $this->patch("/leads/{$lead->id}", [
            'generation' => $input['generation'], 'version' => $lead->version, 'name' => $lead->name,
            'phone' => $lead->phone, 'email' => $lead->email, 'note' => 'Phone confirmed',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'note' => 'Phone confirmed']);
        $this->actingAs(User::findOrFail(1))->getJson("/leads/{$lead->id}/intake?generation=".$input['generation'])
            ->assertOk()->assertJsonPath('equifax.password', 'fictional');
    });

    it('returns 422 for missing email and identity fields even with a valid mobile number', function (): void {
        $input = fullIntakeFixture(['ssn' => '', 'dob' => '', 'address' => '', 'mothers_maiden_name' => '']);

        $this->postJson('/leads', [...$input, 'email' => null])->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'Enter an email address.', 'intake.ssn', 'intake.dob', 'intake.address', 'intake.mothers_maiden_name']);
        $this->assertDatabaseMissing('leads', ['request_key' => $input['request_key']]);
    });

    it('rejects invalid private details without flashing them to the session', function (): void {
        $input = fullIntakeFixture([
            'ssn' => '000-123-456', 'dob' => '2027-01-15',
            'experian' => ['username' => 'sample-user'], 'transunion' => ['password' => 'sample-password'],
        ]);

        $this->post('/leads', [...$input, 'phone' => null])->assertSessionHasErrors([
            'phone' => 'Enter a mobile number.',
            'intake.ssn' => 'Enter a nine-digit SSN, with or without hyphens.',
            'intake.dob' => 'Enter a date of birth before today.',
            'intake.experian.password' => 'Enter the password for this login.',
            'intake.transunion.username' => 'Enter the username for this login.',
        ])->assertSessionMissingInput('intake');
        $this->assertDatabaseMissing('leads', ['request_key' => $input['request_key']]);
    });

    it('returns 422 for injected attachment paths and excessively long identity and login fields', function (): void {
        $input = fullIntakeFixture([
            'attachments' => ['id_document' => 'another-lead.pdf'],
            'address' => str_repeat('a', 501), 'mothers_maiden_name' => str_repeat('a', 151), 'other' => str_repeat('a', 4001),
            'equifax' => ['username' => str_repeat('a', 255), 'password' => str_repeat('a', 256)],
        ]);

        $this->postJson('/leads', $input)->assertUnprocessable()->assertJsonValidationErrors([
            'intake', 'intake.address', 'intake.mothers_maiden_name', 'intake.other', 'intake.equifax.username', 'intake.equifax.password',
        ]);
        $this->assertDatabaseMissing('leads', ['request_key' => $input['request_key']]);
    });

    it('encrypts both documents once, detects changed retries and downloads the right file for each slot', function (): void {
        $disk = Storage::fake('client-documents');
        $pdf = "%PDF-1.4\nFictional address\n%%EOF\n";
        $input = fullIntakeFixture() + [
            'id_document' => UploadedFile::fake()->image('sample-id.png'),
            'proof_of_address' => UploadedFile::fake()->createWithContent('bill.pdf', $pdf),
        ];

        $this->post('/leads', $input)->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        $this->post('/leads', [...$input, 'proof_of_address' => UploadedFile::fake()->createWithContent('bill.pdf', $pdf)])
            ->assertRedirectToRoute('leads.show', $lead);
        $changed = UploadedFile::fake()->createWithContent('bill.pdf', str_replace('address', 'billing', $pdf));
        $this->post('/leads', [...$input, 'proof_of_address' => $changed])->assertSessionHasErrors('request_key')
            ->assertSessionMissingInput('intake');

        expect($disk->allFiles())->toHaveCount(2);
        foreach ($disk->allFiles() as $key) {
            expect($disk->get($key))->not->toContain('Fictional address')->not->toContain("\x89PNG");
        }
        $url = "/leads/{$lead->id}/intake";
        $query = '?generation='.$input['generation'];
        $this->actingAs(User::findOrFail(1))->getJson($url.$query)->assertOk()
            ->assertJsonPath('attachments', ['id_document', 'proof_of_address'])->assertDontSee(['sample-id.png', 'bill.pdf']);
        $this->get($url.'/id_document'.$query)->assertOk()->assertDownload()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private')->assertContent($input['id_document']->getContent());
        $this->get($url.'/proof_of_address'.$query)->assertOk()->assertDownload('proof-of-address.pdf')->assertContent($pdf);
    });

    it('denies employee, guest and stale access to private details and files', function (): void {
        $disk = Storage::fake('client-documents');
        $input = fullIntakeFixture() + ['id_document' => UploadedFile::fake()->image('sample.jpg')];
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        $url = "/leads/{$lead->id}/intake";
        $query = '?generation='.$input['generation'];

        foreach ([$url, $url.'/id_document'] as $endpoint) {
            $this->actingAs(User::findOrFail(2))->getJson($endpoint.$query)->assertForbidden();
            auth()->logout();
            $this->getJson($endpoint.$query)->assertUnauthorized();
            $this->actingAs(User::findOrFail(1))->getJson($endpoint.'?generation='.Str::uuid())->assertNotFound();
        }
        $this->getJson('/leads/1/intake'.$query)->assertNotFound();
        $this->getJson($url.'/proof_of_address'.$query)->assertNotFound();
        $this->getJson($url.'/unknown'.$query)->assertNotFound();
        $disk->put($disk->allFiles()[0], 'corrupted document');
        $this->getJson($url.'/id_document'.$query)->assertNotFound()->assertDontSee('corrupted document');
    });

    it('rejects disguised, oversized and out-of-context uploads before creating a lead', function (): void {
        $disk = Storage::fake('client-documents');
        $input = fullIntakeFixture();
        config(['leviosa.document_max_kb' => 1]);

        $this->postJson('/leads', $input + [
            'id_document' => UploadedFile::fake()->createWithContent('scan.png', "%PDF-1.4\n%%EOF"),
            'proof_of_address' => UploadedFile::fake()->image('address.jpg')->size(2),
        ])->assertUnprocessable()->assertJsonValidationErrors(['id_document', 'proof_of_address']);
        $this->postJson('/leads', intakeFixture() + ['id_document' => UploadedFile::fake()->image('id.png')])
            ->assertUnprocessable()->assertJsonValidationErrors('id_document');
        $this->patchJson('/leads/4', $input + ['version' => 1, 'id_document' => UploadedFile::fake()->image('id.png')])
            ->assertUnprocessable()->assertJsonValidationErrors(['intake', 'id_document']);
        $this->assertDatabaseCount('leads', 24);
        expect($disk->allFiles())->toBeEmpty();
    });

    it('enforces the upload limits shown on the lead form across both documents', function (): void {
        $disk = Storage::fake('client-documents');
        $limits = $this->get('/leads')->assertOk()->inertiaProps('leadUploadLimits');
        expect($limits['fileKb'])->toBeGreaterThan(0)->toBeLessThanOrEqual($limits['totalKb']);
        $size = intdiv($limits['totalKb'], 2) + 1;
        $bytes = str_pad("%PDF-1.4\n", $size * 1024 - 5, 'x').'%%EOF';
        $input = fullIntakeFixture() + [
            'id_document' => UploadedFile::fake()->createWithContent('id.pdf', $bytes),
            'proof_of_address' => UploadedFile::fake()->createWithContent('bill.pdf', $bytes),
        ];

        $this->postJson('/leads', $input)->assertUnprocessable()
            ->assertJsonValidationErrors($size > $limits['fileKb'] ? ['id_document', 'proof_of_address'] : ['attachments']);
        $this->assertDatabaseMissing('leads', ['request_key' => $input['request_key']]);
        expect($disk->allFiles())->toBeEmpty();
    });

    it('leaves no private files or lead behind if scheduling fails', function (): void {
        $disk = Storage::fake('client-documents');
        $input = [...fullIntakeFixture(), 'id_document' => UploadedFile::fake()->image('sample.jpg'),
            'next_action_type' => 'call', 'next_action_date' => null, 'assignee_id' => 2, 'due_at' => '2027-01-15T10:00'];

        $this->post('/leads', $input)->assertSessionHasErrors('due_at')->assertSessionMissingInput('intake');
        $this->assertDatabaseMissing('leads', ['request_key' => $input['request_key']]);
        expect($disk->allFiles())->toBeEmpty();
    });

    it('cleans up only the intake documents when resetting the demo', function (): void {
        $disk = Storage::fake('client-documents');
        $disk->put('unrelated', 'keep');
        $input = fullIntakeFixture() + ['proof_of_address' => UploadedFile::fake()->image('proof.png')];
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        $url = "/leads/{$lead->id}/intake";
        $query = '?generation='.$input['generation'];
        expect($disk->allFiles())->toHaveCount(2);

        $this->actingAs(User::findOrFail(1))->post('/setup/reset', ['generation' => $input['generation'], 'confirmation' => 'RESET'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('leads', ['request_key' => $input['request_key']]);
        expect($disk->allFiles())->toBe(['unrelated']);
        $this->getJson($url.$query)->assertNotFound();
        $this->getJson($url.'/proof_of_address'.$query)->assertNotFound();
    });
});

describe('returning people', function () {
    it('matches mixed-case email and normalized phone without matching names or exposing private fields', function () {
        $this->getJson('/leads/matches?email=MAYA%40Example.test&phone=202-555-0102')
            ->assertOk()->assertJsonCount(2, 'contacts')->assertJsonCount(2, 'leads')
            ->assertJsonPath('leads.0.owner', 'Alex')->assertJsonPath('leads.1.referrer', 'Aharon')
            ->assertJsonMissingPath('leads.1.note');
        $this->getJson('/leads/matches?name=Maya')->assertExactJson(['contacts' => [], 'leads' => []]);
    });

    it('requires a deliberate choice between conflicting matches and preserves Maya’s older job', function () {
        $input = [...intakeFixture(), 'name' => 'Maya Torres', 'email' => 'MAYA@example.test', 'phone' => '202.555.0102'];
        $this->post('/leads', $input)->assertSessionHasErrors('contact_id');
        $this->post('/leads', [...$input, 'contact_id' => 4])->assertSessionHasErrors('contact_id');
        $this->post('/leads', [...$input, 'contact_id' => 1])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leads', ['id' => 1, 'walkthrough_key' => 'maya', 'broker_id' => 2, 'stage' => 'Completed', 'note' => null]);
        $this->assertDatabaseHas('leads', ['contact_id' => 1, 'broker_id' => 1, 'stage' => 'New lead', 'walkthrough_key' => 'maya']);
        expect(Contact::findOrFail(1)->phone)->toBe('+1 202 555 0101');
        $this->assertDatabaseCount('contacts', 4);
    });

    it('permits a distinct person to share an email after acknowledgment', function () {
        $this->post('/leads', [...intakeFixture(), 'email' => 'maya@example.test', 'separate' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leads', ['name' => 'Drew Jordan', 'contact_id' => null, 'walkthrough_key' => null]);
    });

    it('does not expose matches or lead writes to a guest', function () {
        auth()->logout();
        $this->getJson('/leads/matches?email=maya%40example.test')->assertUnauthorized();
        $this->post('/leads', intakeFixture())->assertRedirectToRoute('login');
        $this->assertDatabaseCount('leads', 24);
    });
});

describe('lead maintenance', function () {
    it('keeps omitted contact details, clears the date when an action is removed and rejects stale edits', function () {
        $input = intakeFixture();
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        $edit = [
            'generation' => $input['generation'], 'version' => 1,
            'name' => 'Drew', 'email' => $lead->email, 'next_action' => null,
        ];
        $this->patch("/leads/{$lead->id}", $edit)->assertSessionHasNoErrors();
        $this->patch("/leads/{$lead->id}", [...$edit, 'name' => 'Old draft'])->assertSessionHasErrors('version');
        $lead->refresh();
        expect($lead->name)->toBe('Drew')
            ->and($lead->phone)->toBe($input['phone'])
            ->and($lead->next_action_date)->toBeNull()
            ->and($lead->events()->count())->toBe(2);
    });

    it('retains original attribution and archived references on edit and refuses a stale reassignment', function () {
        $lead = Lead::findOrFail(4);
        Broker::whereKey(3)->update(['active' => false]);
        Service::whereKey(4)->update(['active' => false]);
        $input = [...intakeFixture(), 'version' => 1, 'creator_id' => 1, 'stage' => 'Completed'];
        $this->patch('/leads/4', $input)->assertSessionHasNoErrors();
        $this->patch('/leads/4/owner', $input)->assertSessionHasErrors('version');

        $lead->refresh();
        expect($lead->creator->name)->toBe('Sam')
            ->and($lead->owner->name)->toBe('Sam')
            ->and($lead->broker->name)->toBe('Chaim Herman')
            ->and($lead->stage)->toBe('New lead')
            ->and($lead->contact_id)->toBe(4)
            ->and($lead->name)->toBe('Drew Jordan')
            ->and($lead->events()->where('type', 'updated')->sole()->changes['Name']['old'])->toBe('Rae Lin');
    });

    it('parks with confirmation and a reason, then restores with a fresh next action', function () {
        $input = intakeFixture();
        $this->post('/leads', $input)->assertSessionHasNoErrors();
        $lead = Lead::where('request_key', $input['request_key'])->sole();
        $url = "/leads/{$lead->id}";
        $payload = ['version' => 1, 'generation' => $input['generation']];
        $this->post($url.'/park', $payload)->assertSessionHasErrors(['park_reason', 'confirmed']);
        $this->post('/leads/1/park', $payload + ['park_reason' => 'Unavailable', 'confirmed' => true])
            ->assertSessionHasErrors('park_reason');
        $this->post($url.'/park', $payload + ['park_reason' => 'Unavailable', 'confirmed' => true])
            ->assertRedirect($url);
        $lead->refresh();
        expect($lead->next_action)->toBe('Call Drew')
            ->and($lead->parked_at)->not->toBeNull();
        $payload['version'] = 2;
        $this->post($url.'/restore', $payload)->assertSessionHasErrors('next_action');
        $this->post($url.'/restore', $payload + ['next_action' => 'Check in', 'next_action_date' => '2027-01-14'])
            ->assertSessionHasErrors('next_action_date');
        $this->post($url.'/restore', $payload + ['next_action' => 'Check in'])->assertRedirect($url);

        $lead->refresh();
        expect($lead->next_action)->toBe('Check in')
            ->and($lead->next_action_date->toDateString())->toBe('2027-01-15')
            ->and($lead->nextTask->subject)->toBe('Check in')
            ->and($lead->park_reason)->toBeNull()
            ->and($lead->parked_at)->toBeNull()
            ->and($lead->stage)->toBe('New lead')
            ->and($lead->events()->orderBy('id')->pluck('type')->all())->toBe(['created', 'parked', 'restored']);
    });
});

it('schedules one assigned call at intake and projects it into follow-ups even after a retry', function (): void {
    $data = array_replace(intakeFixture(), ['next_action_type' => 'call', 'next_action_date' => null, 'due_at' => '2027-01-15T14:30', 'assignee_id' => 2]);
    $before = $this->get('/')->inertiaProps('work.today.count');
    $this->post('/leads', $data)->assertSessionHasNoErrors();
    $this->post('/leads', $data)->assertSessionHasNoErrors();
    $lead = Lead::where('request_key', $data['request_key'])->sole();
    $task = $lead->tasks()->sole();
    expect($task->kind)->toBe('call')->and($task->assignee_id)->toBe(2)->and($task->due_at->toISOString())->toBe('2027-01-15T19:30:00.000000Z');
    expect($lead->next_action)->toBe('Call Drew')->and($lead->next_action_date->toDateString())->toBe('2027-01-15');
    expect($lead->owner_id)->toBe(1);
    expect($this->get('/')->inertiaProps('work.today.count'))->toBe($before + 1);
    $rows = $this->get('/calls?view=followups&staff=2&due=today')->inertiaProps('rows');
    expect(collect($rows)->where('lead.id', $lead->id))->toHaveCount(1);
    expect(ActivityQueue::coldCalls()->whereKey($lead)->exists())->toBeFalse();
});

it('keeps task and no-action intake distinct without guessing from the title', function (): void {
    $data = intakeFixture();
    $this->post('/leads', $data)->assertSessionHasNoErrors();
    expect(Lead::where('request_key', $data['request_key'])->sole()->tasks()->sole()->kind)->toBe('task');
    $this->post('/leads', array_replace(intakeFixture(), ['email' => 'blank@example.test', 'phone' => null, 'next_action' => null, 'next_action_date' => null]))->assertSessionHasNoErrors();
    expect(Lead::whereEmail('blank@example.test')->sole()->tasks()->count())->toBe(0);
});

it('rolls back an invalid scheduled call and its inquiry', function (array $input, string $key): void {
    $data = array_replace(intakeFixture(), ['next_action_type' => 'call', 'next_action_date' => null, 'due_at' => '2027-01-15T14:30', 'assignee_id' => 2], $input);
    $this->postJson('/leads', $data)->assertUnprocessable()->assertJsonValidationErrors($key);
    expect(Lead::where('request_key', $data['request_key'])->exists())->toBeFalse();
})->with([
    [['phone' => null], 'phone'], [['due_at' => '2027-03-14T02:30'], 'due_at'], [['due_at' => '2027-11-07T01:30'], 'due_at'],
    [['due_at' => '2027-01-15T10:00'], 'due_at'], [['assignee_id' => 99999], 'assignee_id'], [['due_at' => null], 'due_at'],
    [['next_action_type' => 'wrong'], 'next_action_type'],
]);
