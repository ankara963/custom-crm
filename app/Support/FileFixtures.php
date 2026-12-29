<?php

namespace App\Support;

use App\Models\Deal;
use App\Models\Invoice;
use App\Models\SampleFile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class FileFixtures
{
    public static function import(): void
    {
        DB::transaction(function (): void {
            Invoice::orderBy('id')->each(fn (Invoice $invoice) => SampleFile::attachInvoice($invoice));
            $eli = Deal::whereHas('lead', fn ($query) => $query->where('key', 'demo-eli'))->first();
            if (! $eli) {
                return;
            }
            $actor = User::where('demo_account', 'alex')->sole();
            foreach ([
                [10, 'id_example', 'id', null, '2027-01-01 08:30'],
                [11, 'card_example', 'ss_card', $eli->id, '2027-01-02 11:10'],
                [12, 'agreement_example', 'agreement', $eli->id, '2027-01-02 11:15'],
            ] as [$id,$template,$category,$job,$time]) {
                $at = CarbonImmutable::parse($time, config('leviosa.timezone'))->utc();
                SampleFile::firstOrCreate(['id' => $id], [
                    'contact_id' => $eli->contact_id, 'deal_id' => $job, 'added_by' => $actor->id,
                    'template' => $template, 'category' => $category, 'source' => 'sample', 'created_at' => $at, 'updated_at' => $at,
                ]);
            }
        });
    }
}
