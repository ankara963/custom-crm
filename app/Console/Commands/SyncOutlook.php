<?php

namespace App\Console\Commands;

use App\Support\OutlookException;
use App\Support\OutlookForwarder;
use App\Support\OutlookGateway;
use App\Support\OutlookHistory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('outlook:sync')]
#[Description('Reconcile linked messages with Outlook Sent Items and Inbox without sending mail')]
class SyncOutlook extends Command
{
    public function handle(OutlookForwarder $forwarder, OutlookGateway $gateway, OutlookHistory $history): int
    {
        if (! $forwarder->configured()) {
            $this->error('Configure the Outlook forwarder before syncing.');

            return self::FAILURE;
        }
        try {
            $result = $history->sync($gateway);
        } catch (OutlookException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        $this->info(sprintf('Sent items confirmed: %d. Replies linked: %d.', $result['sent'], $result['received']));

        return self::SUCCESS;
    }
}
