<?php

use App\Models\Broker;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Receipt;
use App\Models\Service;
use App\Models\User;
use App\Support\ReportQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class)->group('reports');

beforeEach(function (): void {
    config(['leviosa.now' => '2027-01-15 12:00:00', 'leviosa.timezone' => 'America/New_York']);
    $this->seed();
    $this->alex = User::where('demo_account', 'alex')->sole();
    $this->sam = User::where('demo_account', 'sam')->sole();
    $this->actingAs($this->alex);
});

function reportAction(): array
{
    return ['generation' => DemoState::sole()->generation, 'request_key' => (string) Str::uuid()];
}

function reportData(array $params = []): array
{
    $response = test()->get('/reports?'.http_build_query($params))->assertOk();
    expect($response->inertiaProps('issues'))->toBeEmpty();

    return $response->inertiaProps('report');
}

function giveReportQuote(string $given = '2027-01-15T12:00', string $due = '2027-01-22', bool $direct = false): Deal
{
    $command = reportAction();
    $person = $direct
        ? ['name' => 'Fifth customer', 'email' => 'fifth@example.test', 'source' => 'direct']
        : ['name' => 'Maya Torres', 'email' => 'maya@example.test', 'contact_id' => 1,
            'source' => 'broker', 'broker_id' => 1];
    $amount = $direct ? '800' : '1200';
    test()->post('/leads', $command + $person + ['service_id' => 2, 'owner_id' => 2])->assertSessionHasNoErrors();
    $lead = Lead::where('request_key', $command['request_key'])->sole();
    $preview = test()->getJson("/leads/$lead->id/conversion")->assertOk();
    test()->post("/leads/$lead->id/convert", reportAction() + ($direct ? ['choice' => 'new'] : ['choice' => 'reuse', 'contact_id' => 1]) + ['name' => $lead->name.' · Quick credit repair',
        'review' => $preview->json('review'), 'version' => 1, 'service_id' => 2])->assertSessionHasNoErrors();
    $deal = $lead->deal()->sole();
    test()->post("/deals/$deal->id/quotes", reportAction() + ['deal_version' => 1, 'current_quote_id' => null,
        'amount' => $amount, 'payment_type' => 'full', 'rows' => [['kind' => 'full', 'amount' => $amount, 'due_date' => $due]]])->assertSessionHasNoErrors();
    $quote = $deal->quotes()->sole();
    test()->post("/quotes/$quote->id/give", reportAction() + ['deal_version' => 2, 'current_quote_id' => null, 'revision' => 1, 'channel' => 'phone', 'occurred_at' => $given])->assertSessionHasNoErrors();

    return $deal->refresh();
}

it('includes new business on Home and Reports once the walkthrough customers are gone', function (): void {
    Lead::whereNotNull('walkthrough_key')->update(['walkthrough_key' => null]);
    $this->post('/leads', reportAction() + [
        'name' => 'First inquiry', 'email' => 'first@example.test', 'source' => 'direct', 'owner_id' => $this->alex->id,
    ])->assertSessionHasNoErrors();

    $management = $this->get('/')->assertOk()->inertiaProps('management');
    expect($management['filters']['scope'])->toBe('all');
    expect($management['totals']['booked'])->toBe(100000);
    expect(reportData()['totals'])->toBe($management['totals']);
    expect(reportData(['view' => 'pipeline'])['totals']['active'])->toBe(25);
    expect(reportData(['view' => 'pipeline', 'scope' => 'walkthrough'])['totals']['active'])->toBe(0);
});

it('11.A and 11.B reconciles each January total to the four people through the fifth inquiry and the missed call', function (): void {
    $check = function (array $amounts, array $pipeline, array $sales, array $payments, array $balances, array $finishes): void {
        $report = reportData(['scope' => 'walkthrough']);
        expect($report['period'])->toBe(['from' => '2027-01-01', 'to' => '2027-01-15', 'today' => '2027-01-15', 'timezone' => 'America/New_York']);
        expect(array_values($report['totals']))->toBe($amounts);
        expect(test()->get('/?scope=walkthrough')->inertiaProps('management.totals'))->toBe($report['totals']);
        $getzy = collect($report['rows'])->firstWhere('name', 'Getzy');
        expect($getzy['values']['booked'])->toBe(count($sales) === 1 ? 0 : 120000)->and($getzy['values']['cash'])->toBe(0);
        $expected = ['won' => $sales, 'booked' => $sales, 'cash' => $payments, 'outstanding' => $balances, 'overdue' => $amounts[4] ? [2] : [], 'completed' => $finishes];
        foreach ($expected as $metric => $ids) {
            $detail = reportData(['scope' => 'walkthrough', 'metric' => $metric])['detail'];
            expect(array_column($detail['records'], 'id'))->toEqualCanonicalizing($ids);
            expect(array_sum(array_column($detail['records'], 'value')))->toBe($report['totals'][$metric]);
        }
        $current = reportData(['scope' => 'walkthrough', 'view' => 'pipeline']);
        expect(array_values($current['totals']))->toBe([...$pipeline, array_sum($pipeline), 0, 1, 60000, 0, 0, 0]);
    };
    $check([1, 100000, 35000, 65000, 15000, 0], [1, 1, 1, 1], [2], [2, 3], [2], []);
    $deal = giveReportQuote();
    expect($deal->lead->walkthrough_key)->toBe('maya');
    $accepted = $this->postJson("/deals/$deal->id/signature", reportAction() + ['quote_id' => $deal->current_quote_id,
        'occurred_at' => '2027-01-15T12:00', 'reference' => 'Example confirmation'])->assertOk()->json();
    $sales = [2, $deal->id];
    $invoices = [2, $accepted['invoice_id']];
    $check([2, 220000, 35000, 185000, 15000, 0], [1, 1, 2, 1], $sales, [2, 3], $invoices, []);
    $receipt = $this->postJson('/deals/2/receipts', reportAction() + ['quote_id' => 2, 'amount' => '150.00', 'received_on' => '2027-01-15', 'reference' => 'Catch-up'])->assertOk()->json();
    $this->postJson('/deals/2/complete', reportAction() + ['quote_id' => 2, 'confirmed' => true])->assertOk();
    $after = [2, 220000, 50000, 170000, 0, 1];
    $check($after, [1, 1, 1, 2], $sales, [2, 3, $receipt['receipt_id']], $invoices, [2]);
    $this->postJson('/leads/3/interactions', reportAction() + ['kind' => 'call', 'direction' => 'outbound', 'task_id' => 1, 'revision' => 1,
        'outcome' => 'No answer', 'occurred_at' => '2027-01-15T12:00', 'participant_id' => 2, 'next' => 'callback',
        'assignee_id' => 2, 'due_at' => '2027-01-16T10:00'])->assertOk();
    expect($this->get('/calls?view=followups&staff=2&due=today')->inertiaProps('total'))->toBe(0);
    expect($this->get('/calls?view=followups&staff=2&due=future')->inertiaProps('total'))->toBe(1);
    expect(array_values(reportData(['scope' => 'walkthrough'])['totals']))->toBe($after);
    expect(reportData(['scope' => 'walkthrough', 'view' => 'service', 'metric' => 'booked', 'group' => 2])['detail']['value'])->toBe(220000);
    expect(array_column(reportData(['scope' => 'walkthrough', 'metric' => 'booked', 'group' => 1])['detail']['records'], 'id'))->toBe([$deal->id]);
    expect(reportData(['scope' => 'walkthrough', 'view' => 'collections'])['totals'])->toBe(['receipts' => 3, 'cash' => 50000, 'outstanding' => 170000, 'overdue' => 0]);
    expect(array_values(reportData(['scope' => 'walkthrough', 'view' => 'entries'])['totals']))->toBe([4, 3, 2, 1, 10]);
    expect(Lead::whereNotNull('walkthrough_key')->distinct()->count('contact_id'))->toBe(4);
    expect($this->get('/deals')->inertiaProps('total'))->toBe(4);
    expect(Lead::findOrFail(4)->deal)->toBeNull();
});

it('11.C keeps a January booking and cutoff intact when paid and completed in February', function (): void {
    $this->postJson('/deals/3/signature', reportAction() + ['quote_id' => 3, 'occurred_at' => '2027-01-15T12:00', 'reference' => 'Sample'])->assertOk();
    config(['leviosa.now' => '2027-02-08 08:00:00']);
    $jan = ['range' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-31', 'source' => 'direct'];
    $before = reportData($jan);
    expect(array_values($before['totals']))->toBe([1, 60000, 0, 60000, 60000, 0]);
    $payment = $this->postJson('/deals/3/receipts', reportAction() + ['quote_id' => 3, 'amount' => '600', 'received_on' => '2027-02-01', 'reference' => 'February'])->assertOk()->json();
    $this->postJson('/deals/3/complete', reportAction() + ['quote_id' => 3, 'confirmed' => true])->assertOk();
    expect(reportData($jan))->toBe($before);
    expect(reportData($jan + ['metric' => 'outstanding'])['detail']['records'][0]['id'])->toBe($payment['invoice_id']);
    $feb = reportData(['metric' => 'cash', 'source' => 'direct']);
    expect(array_values($feb['totals']))->toBe([0, 0, 60000, 0, 0, 1]);
    expect(array_column($feb['detail']['records'], 'id'))->toBe([$payment['receipt_id']]);
    expect(reportData(['range' => 'today', 'source' => 'direct'])['totals']['completed'])->toBe(1);
});

it('assigns the last local minute and next midnight to different periods and ignores conversion for stage entries', function (): void {
    config(['leviosa.now' => '2027-01-31 23:59:00']);
    $deal = giveReportQuote('2027-01-31T23:59', '2027-02-10');
    config(['leviosa.now' => '2027-02-01 00:00:00']);
    $this->postJson("/deals/$deal->id/signature", reportAction() + ['quote_id' => $deal->current_quote_id, 'occurred_at' => '2027-02-01T00:00', 'reference' => 'Midnight'])->assertOk();
    $last = ['source' => '1', 'range' => 'custom', 'from' => '2027-01-31', 'to' => '2027-01-31'];
    $entries = reportData($last + ['view' => 'entries', 'metric' => 'pending']);
    expect(array_values($entries['totals']))->toBe([1, 1, 0, 0, 2]);
    expect($entries['detail']['records'][0]['id'])->toBe($deal->lead_id);
    expect(reportData($last)['totals']['won'])->toBe(0);
    $feb = reportData(['source' => '1', 'view' => 'entries', 'metric' => 'closed']);
    expect(array_values($feb['totals']))->toBe([0, 0, 1, 0, 1]);
    expect($feb['detail']['records'][0]['id'])->toBe($deal->lead_id);
    expect(reportData(['source' => '1', 'metric' => 'booked'])['detail']['records'][0]['id'])->toBe($deal->id);
    expect(reportData($last + ['view' => 'pipeline'])['totals']['closed'])->toBe(1);
});

it('counts two equal prices separately and a split $400 payment exactly once', function (): void {
    $deal = Deal::findOrFail(3);
    $version = Quote::factory()->for($deal)->create([
        'version' => 2, 'status' => 'given', 'given_at' => '2027-01-15 16:00:00', 'given_by' => 2,
        'amount_cents' => 100000, 'payment_type' => 'installments',
    ]);
    foreach (['2027-01-15', '2027-02-15', '2027-03-15', '2027-04-15'] as $i => $date) {
        $version->rows()->create(['position' => $i + 1, 'kind' => 'installment', 'amount_cents' => 25000, 'due_date' => $date]);
    }
    $deal->update(['current_quote_id' => $version->id]);
    $result = $this->postJson('/deals/3/receipts', reportAction() + ['quote_id' => $version->id, 'amount' => '400', 'received_on' => '2027-01-15', 'reference' => 'Partial'])->assertOk()->json();
    expect(Receipt::findOrFail($result['receipt_id'])->allocations->pluck('amount_cents')->all())->toBe([25000, 15000]);
    $sales = reportData(['metric' => 'booked']);
    expect($sales['totals']['won'])->toBe(2)->and($sales['totals']['booked'])->toBe(200000);
    expect(array_column($sales['detail']['records'], 'id'))->toBe([2, 3]);
    $cash = reportData(['source' => 'direct', 'metric' => 'cash']);
    expect($cash['count'])->toBe(1)->and($cash['totals']['cash'])->toBe(40000)->and($cash['totals']['won'])->toBe(1);
    expect($cash['detail']['records'][0]['id'])->toBe($result['receipt_id']);
});

it('keeps source credit when a broker is renamed or inactive, and separates Direct from Unknown', function (): void {
    Broker::findOrFail(4)->update(['active' => false, 'name' => 'Former partner']);
    Lead::findOrFail(2)->update(['broker_id' => 1, 'owner_id' => 2, 'service_id' => 1]);
    $this->postJson('/deals/3/signature', reportAction() + ['quote_id' => 3, 'reference' => 'Direct job', 'occurred_at' => '2027-01-15T12:00'])->assertOk();
    $other = giveReportQuote();
    $other->lead->update(['source' => 'unknown', 'broker_id' => null]);
    $this->postJson("/deals/$other->id/signature", reportAction() + ['quote_id' => $other->current_quote_id, 'reference' => 'Unknown job', 'occurred_at' => '2027-01-15T12:00'])->assertOk();
    $report = reportData();
    $rows = collect($report['rows'])->keyBy('name');
    expect($rows['Nissi']['values']['booked'])->toBe(100000)->and($rows['Getzy']['values']['booked'])->toBe(0)
        ->and($rows['Direct']['values']['booked'])->toBe(60000)->and($rows['Unknown']['values']['booked'])->toBe(120000);
    expect(reportData(['service' => 2, 'source' => 4])['totals']['cash'])->toBe(35000);
    expect(reportData(['view' => 'pipeline', 'service' => 1, 'source' => 1])['totals']['closed'])->toBe(0);
    expect(reportData(['view' => 'pipeline', 'service' => 2, 'source' => 1])['totals']['closed'])->toBe(1);
    expect(reportData(['source' => 1])['rows'])->toBe([]);
});

it('treats outstanding as a cutoff, applies Monday presets and excludes parked inquiries only from active counts', function (): void {
    expect(reportData(['range' => 'week'])['period']['from'])->toBe('2027-01-11');
    $one = reportData(['range' => 'custom', 'from' => '2027-01-10', 'to' => '2027-01-10']);
    expect(array_values($one['totals']))->toBe([0, 0, 10000, 65000, 0, 0]);
    expect(reportData(['range' => 'today'])['totals']['overdue'])->toBe(15000);
    $empty = reportData(['range' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30']);
    expect($empty['rows'])->toBe([])->and($empty['totals']['booked'])->toBe(0);
    $this->post('/leads/4/park', reportAction() + ['version' => 1, 'confirmed' => true, 'park_reason' => 'Rehearsal pause'])->assertSessionHasNoErrors();
    $work = reportData(['view' => 'pipeline', 'scope' => 'walkthrough', 'metric' => 'parked']);
    expect(array_values($work['totals']))->toBe([0, 1, 1, 1, 3, 1, 1, 60000, 0, 0, 0]);
    expect(array_column($work['detail']['records'], 'id'))->toBe([4]);
    $all = reportData(['view' => 'pipeline', 'scope' => 'all', 'metric' => 'active', 'page' => 2]);
    expect($all['pages'])->toBe(2)->and($all['count'])->toBe($all['totals']['active']);
    expect(count($all['detail']['records']))->toBe($all['count'] - 15);
    expect(reportData(['view' => 'pipeline', 'scope' => 'all', 'metric' => 'active'])['totals'])->toBe($all['totals']);
});

it('returns 422 for invalid report parameters without returning misleading totals', function (array $query, string $key): void {
    $path = '/reports?'.http_build_query($query);
    $this->getJson($path)->assertUnprocessable()->assertJsonValidationErrors($key);
    $response = $this->get($path)->assertOk();
    expect($response->inertiaProps('report'))->toBeNull()->and($response->inertiaProps('issues'))->toHaveKey($key);
})->with([
    [['range' => 'custom', 'from' => '2027-01-12', 'to' => '2027-01-10'], 'to'],
    [['range' => 'custom', 'from' => '2027-01-12', 'to' => '2027-01-16'], 'to'],
    [['range' => 'custom', 'from' => '2027-01-12', 'to' => '2027-02-30'], 'to'],
    [['range' => 'custom', 'from' => 'oops'], 'from'],
    [['range' => 'today', 'from' => '2027-01-01'], 'from'],
    [['range' => 'all'], 'range'], [['view' => 'files'], 'view'], [['scope' => 'users'], 'scope'],
    [['service' => '1 OR 1=1'], 'service'], [['source' => ['1']], 'source'],
    [['view' => 'pipeline', 'metric' => 'cash'], 'metric'], [['group' => '2'], 'group'], [['metric' => 'cash', 'group' => '-1'], 'group'],
]);

it('returns 401 or 403 before any report data or validation for guests, Sam and inactive accounts', function (): void {
    auth()->logout();
    $this->getJson('/reports')->assertUnauthorized();
    $this->get('/reports')->assertRedirect('/login');
    $this->actingAs($this->sam);
    foreach (['/reports', '/reports?metric=booked&group=4', '/reports?range=custom', '/reports?scope=all&view=collections'] as $url) {
        $this->get($url)->assertForbidden();
    }
    expect($this->get('/')->inertiaProps('management'))->toBeNull();
    expect(fn () => app(ReportQuery::class)->run($this->sam))->toThrow(AuthorizationException::class);
    $this->alex->active = false;
    $this->actingAs($this->alex)->get('/reports')->assertForbidden();
});

it('flags unavailable historical evidence separately and omits private data and background records', function (): void {
    $this->get('/reports?metric=cash')->assertOk()->assertDontSee('id_example')->assertDontSee('card_example')->assertDontSee('private_notes');
    Lead::whereKey(4)->update(['is_demo' => false]);
    expect(reportData(['view' => 'pipeline', 'scope' => 'walkthrough'])['totals']['active'])->toBe(3);
    Deal::findOrFail(2)->update(['billing_gap' => 'Review prior history']);
    $report = reportData();
    expect($report['missing'])->toBeTrue()->and($report['totals']['cash'])->toBeNull();
    expect(reportData(['metric' => 'cash'])['detail']['records'])->toBeEmpty();
});

it('keeps a later billing gap out of earlier totals and drilldowns through the local cutoff', function (): void {
    config(['leviosa.now' => '2027-02-01 00:00:00']);
    $january = ['range' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-31'];
    $this->postJson('/deals/3/signature', reportAction() + [
        'quote_id' => 3, 'occurred_at' => '2027-02-01T00:00', 'reference' => 'February agreement',
    ])->assertOk();
    Deal::findOrFail(3)->update(['billing_gap' => 'Review February evidence']);

    foreach (['broker' => 'booked', 'service' => 'cash', 'collections' => 'outstanding'] as $view => $metric) {
        $report = reportData($january + compact('view', 'metric'));
        expect($report['missing'])->toBeFalse()
            ->and($report['totals'])->toMatchArray(['cash' => 35000, 'outstanding' => 65000])
            ->and(array_sum(array_column($report['detail']['records'], 'value')))->toBe($report['totals'][$metric]);
    }
    expect(reportData()['totals']['booked'])->toBeNull();
});

it('identifies the invoiced customer in sale and payment details after inquiry and customer edits', function (): void {
    $deal = Deal::findOrFail(2);
    $deal->lead->update(['name' => 'New intake name', 'owner_id' => 2]);
    $deal->contact->update(['name' => 'Current customer name']);

    foreach (['broker' => 'booked', 'service' => 'cash', 'collections' => 'outstanding'] as $view => $metric) {
        $detail = reportData(compact('view', 'metric'))['detail'];
        expect(array_unique(array_column($detail['records'], 'name')))->toBe(['Eli Reed'])
            ->and(array_unique(array_column($detail['records'], 'lead_id')))->toBe([2]);
    }
    expect(reportData(['view' => 'collections'])['rows'][0]['name'])->toBe('Current customer name');
});

it('11 verifies every nonzero baseline row and grand total against the exact source IDs behind it', function (): void {
    $sales = ['won' => [2], 'booked' => [2], 'cash' => [2, 3], 'outstanding' => [2], 'overdue' => [2]];
    $examples = [
        'broker' => ['4' => $sales], 'service' => ['2' => $sales],
        'collections' => ['2' => ['receipts' => [2, 3], 'cash' => [2, 3], 'outstanding' => [2], 'overdue' => [2]]],
        'pipeline' => [
            '1' => ['pending' => [3], 'active' => [3], 'open_deals' => [3], 'open' => [3]], '2' => ['closed' => [2], 'active' => [2]],
            '3' => ['completed' => [1], 'active' => [1]], '4' => ['created' => [4], 'active' => [4]],
        ],
        'entries' => [
            '1' => ['created' => [3], 'pending' => [3], 'entries' => [3, 3]],
            '2' => ['created' => [2], 'pending' => [2], 'closed' => [2], 'entries' => [2, 2, 2]],
            '4' => ['created' => [4], 'entries' => [4]],
        ],
    ];
    foreach ($examples as $view => $expected) {
        $summary = reportData(['scope' => 'walkthrough', 'view' => $view]);
        $all = [];
        foreach ($expected as $group => $measures) {
            foreach ($measures as $metric => $ids) {
                $all[$metric] = array_merge($all[$metric] ?? [], $ids);
            }
        }
        foreach ([...$summary['rows'], ['key' => 'all', 'values' => $summary['totals']]] as $row) {
            $group = $row['key'];
            $measures = $group === 'all' ? $all : ($expected[$group] ?? []);
            foreach ($row['values'] as $metric => $value) {
                if (! isset($measures[$metric])) {
                    expect($value)->toBe(0);

                    continue;
                }
                $detail = reportData(['scope' => 'walkthrough', 'view' => $view, 'metric' => $metric] + ($group === 'all' ? [] : ['group' => $group]))['detail'];
                expect(array_column($detail['records'], 'id'))->toEqualCanonicalizing($measures[$metric]);
                expect($detail['value'])->toBe($value)->and(array_sum(array_column($detail['records'], 'value')))->toBe($value);
                if ($view === 'entries') {
                    expect(array_unique(array_column($detail['records'], 'event_id')))->toHaveCount(count($measures[$metric]));
                }
            }
        }
    }
});

it('keeps a damaged allocation unavailable on Home without losing independent bookings or showing a false zero', function (): void {
    Receipt::factory()->create(['invoice_id' => 2, 'amount_cents' => 15000]);
    $home = $this->get('/')->assertOk()->inertiaProps('management');
    expect($home['totals']['booked'])->toBe(100000)->and($home['totals']['cash'])->toBeNull()->and($home['missing'])->toBeTrue();
    expect(reportData(['metric' => 'cash'])['detail']['records'])->toBeEmpty();
});

it('counts a fifth direct sale once by default and keeps the explicit rehearsal separate', function (): void {
    $deal = giveReportQuote(direct: true);
    $this->postJson("/deals/$deal->id/signature", reportAction() + ['quote_id' => $deal->current_quote_id,
        'occurred_at' => '2027-01-15T12:00', 'reference' => 'Fifth signature'])->assertOk();

    foreach (['all' => [2, 180000, 35000, 145000, 15000, 0], 'walkthrough' => [1, 100000, 35000, 65000, 15000, 0]] as $scope => $expected) {
        $params = $scope === 'all' ? [] : ['scope' => $scope];
        $report = reportData($params);
        expect($report['filters']['scope'])->toBe($scope);
        expect(array_values($report['totals']))->toBe($expected);
        $management = $this->get('/?'.http_build_query($params))->inertiaProps('management');
        expect($management['totals'])->toBe($report['totals']);
        expect($management['filters'])->toBe($report['filters']);
    }
    expect(array_column(reportData(['metric' => 'booked', 'group' => 'direct'])['detail']['records'], 'id'))->toBe([$deal->id]);
    expect($this->actingAs($this->sam)->get('/?scope=walkthrough')->inertiaProps('management'))->toBeNull();
});

it('groups converted pipeline by current service without changing intake or financial history', function (): void {
    $params = ['scope' => 'walkthrough', 'view' => 'pipeline', 'metric' => 'created'];
    expect(reportData($params + ['service' => 4])['detail']['value'])->toBe(1);
    $preview = $this->getJson('/leads/4/conversion')->assertOk();
    $this->post('/leads/4/convert', reportAction() + ['choice' => 'reuse', 'contact_id' => 4, 'name' => 'AuditQ9Blue',
        'review' => $preview->json('review'), 'version' => 1, 'service_id' => 2])->assertSessionHasNoErrors();
    expect(Lead::findOrFail(4)->service_id)->toBe(4);
    expect(reportData($params + ['service' => 4])['detail']['value'])->toBe(0);
    expect(array_column(reportData($params + ['service' => 2])['detail']['records'], 'id'))->toBe([4]);
    $original = Deal::findOrFail(2)->accepted_service_name;
    Service::whereKey(2)->update(['name' => 'Revised name', 'active' => false]);
    expect(reportData($params + ['service' => 2])['detail']['records'][0]['service'])->toBe('Revised name');
    expect(reportData(['view' => 'service', 'metric' => 'booked', 'group' => 2])['detail']['records'][0]['service'])->toBe($original);
    $this->post('/leads', reportAction() + ['name' => 'No service', 'email' => 'noservice@example.test', 'source' => 'direct', 'owner_id' => 1])->assertSessionHasNoErrors();
    expect(collect(reportData(['view' => 'pipeline', 'metric' => 'created', 'group' => 'unassigned'])['detail']['records'])->pluck('name'))->toContain('No service');
});

it('keeps the summary page separate from detail pagination and preserves its grouping and dates', function (): void {
    $base = ['view' => 'broker', 'scope' => 'walkthrough', 'range' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-15'];
    $detail = reportData($base + ['metric' => 'cash', 'group' => '4', 'summary_page' => 2]);
    parse_str(parse_url($detail['detail']['back'], PHP_URL_QUERY), $back);
    expect($back)->toEqual($base + ['page' => '2']);
    expect($detail['filters'])->toEqual($base);
    expect($detail['page'])->toBe(1);
    expect($detail['detail']['group'])->toBe('Nissi');
});

it('separates current open, deferred and lost quotes without changing stage history or revenue', function (): void {
    $params = ['view' => 'pipeline'];
    $lost = giveReportQuote();
    $deferred = giveReportQuote(direct: true);
    $report = reportData();
    $entries = reportData(['view' => 'entries']);
    $this->post('/deals/'.$lost->id.'/follow-up', reportAction() + [
        'action' => 'decline', 'reason' => 'Price', 'version' => $lost->version, 'quote_id' => $lost->current_quote_id,
    ])->assertSessionHasNoErrors();
    $this->post('/deals/'.$deferred->id.'/follow-up', reportAction() + [
        'action' => 'postpone', 'due_at' => '2027-01-16T10:00', 'assignee_id' => $this->sam->id,
        'version' => $deferred->version, 'quote_id' => $deferred->current_quote_id,
    ])->assertSessionHasNoErrors();
    Quote::factory()->for($lost)->create(['version' => 2, 'amount_cents' => 100000]);

    $current = reportData($params);
    expect($current['totals'])->toMatchArray(['open' => 60000, 'lost' => 120000, 'deferred' => 80000, 'do_not_contact' => 0]);
    foreach (['open' => 3, 'lost' => $lost->id, 'deferred' => $deferred->id] as $metric => $job) {
        $detail = reportData($params + ['metric' => $metric])['detail'];
        expect(array_column($detail['records'], 'url'))->toBe(['/deals/'.$job])
            ->and($detail['records'][0]['value'])->toBe($current['totals'][$metric]);
    }
    expect(reportData())->toBe($report)->and(reportData(['view' => 'entries']))->toBe($entries);
    config(['leviosa.now' => '2027-01-16 10:00:00']);
    expect(reportData($params)['totals'])->toMatchArray(['open_deals' => 2, 'open' => 140000, 'deferred' => 0, 'lost' => 120000]);
    $this->post('/deals/'.$lost->id.'/follow-up', reportAction() + [
        'action' => 'resume', 'version' => $lost->refresh()->version, 'quote_id' => $lost->current_quote_id,
    ])->assertSessionHasNoErrors();
    $reopened = reportData($params + ['metric' => 'open_deals']);
    expect($reopened['totals'])->toMatchArray(['open_deals' => 3, 'open' => 140000, 'lost' => 0])
        ->and(array_column($reopened['detail']['records'], 'id'))->toContain($lost->id);
});

it('counts a restricted customer once across multiple inquiries and services and keeps their booked work', function (): void {
    $first = giveReportQuote();
    $second = giveReportQuote();
    $sales = reportData(['range' => 'custom', 'from' => '2026-12-01', 'to' => '2027-01-15']);
    $params = ['view' => 'pipeline'];
    expect(reportData($params)['totals']['open'])->toBe(300000);
    $this->post('/contacts/'.$first->contact_id.'/preference', reportAction() + [
        'action' => 'restrict', 'version' => $first->contact->version,
    ])->assertSessionHasNoErrors();
    $report = reportData($params);
    expect($report['totals'])->toMatchArray(['open_deals' => 1, 'open' => 60000, 'do_not_contact' => 1, 'completed' => 1]);
    foreach ([[], ['group' => 2], ['group' => 3], ['source' => 1]] as $filter) {
        $detail = reportData($params + $filter + ['metric' => 'do_not_contact'])['detail'];
        expect($detail['value'])->toBe(1)->and(array_column($detail['records'], 'url'))->toBe(['/contacts/1']);
    }
    expect(reportData(['range' => 'custom', 'from' => '2026-12-01', 'to' => '2027-01-15']))->toBe($sales);
    expect($second->contact_id)->toBe($first->contact_id);
});
