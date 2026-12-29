<?php

namespace Tests\Fakes;

use App\Contracts\CallProvider as Adapter;
use RuntimeException;

final class CallProvider implements Adapter
{
    public int $starts = 0;

    public int $ends = 0;

    public bool $timeout = false;

    public function start(string $account, string $callKey, int $actorId, string $phone): array
    {
        $this->starts++;
        if ($this->timeout) {
            throw new RuntimeException('Example provider timeout');
        }

        return ['provider_id' => 'fake-'.$callKey, 'state' => 'ringing'];
    }

    public function end(string $account, string $callKey, string $providerId): array
    {
        $this->ends++;
        if ($this->timeout) {
            throw new RuntimeException('Example provider timeout');
        }

        return ['provider_id' => $providerId, 'state' => 'completed'];
    }
}
