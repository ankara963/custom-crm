<?php

namespace App\Contracts;

interface CallProvider
{
    /**
     * Bridge the configured rep to the verified destination. Use callKey as
     * provider idempotency key and echo it on every signed status event.
     * Never retry an uncertain provider request.
     *
     * @return array{provider_id:string,state:string}
     */
    public function start(string $account, string $callKey, int $actorId, string $phone): array;

    /** @return array{provider_id:string,state:string} */
    public function end(string $account, string $callKey, string $providerId): array;
}
