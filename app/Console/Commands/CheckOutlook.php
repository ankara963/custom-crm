<?php

namespace App\Console\Commands;

use App\Support\OutlookException;
use App\Support\OutlookGateway;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('outlook:check')]
#[Description('Verify read access to the shared mailbox without printing messages or sending mail')]
class CheckOutlook extends Command
{
    public function handle(OutlookGateway $gateway): int
    {
        try {
            $gateway->check();
        } catch (OutlookException $error) {
            $this->error($error->getMessage());
            if ($error->reason === 'not_configured') {
                $this->line('Set OUTLOOK_FORWARDER_BASE_URL and OUTLOOK_FORWARDER_API_KEY in .env and clear cached configuration.');
            }

            return self::FAILURE;
        }

        $this->info('Outlook mailbox read succeeded. No mail was sent.');

        return self::SUCCESS;
    }
}
