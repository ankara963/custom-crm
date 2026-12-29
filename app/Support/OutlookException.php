<?php

namespace App\Support;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

final class OutlookException extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly int $status,
        public readonly string $reason,
        string $message,
        public readonly bool $uncertain = false,
    ) {
        parent::__construct($message);
    }

    public static function fromStatus(int $status, bool $write, #[\SensitiveParameter] ?string $error = null): self
    {
        return match (true) {
            $status === 401 => new self(503, 'invalid_key', 'Ask an administrator to check the Outlook forwarding key.'),
            $status === 403 => new self(403, 'access_denied', 'Check the connected mailbox permissions for this operation.'),
            $status === 404 && $error === 'path_not_allowed' => new self(502, 'path_not_allowed', 'Check the Outlook forwarding path.'),
            $status === 404 => new self(404, 'not_found', 'This Outlook item could not be found. Refresh the list.'),
            in_array($status, [409, 412], true) => new self(409, 'conflict', 'This Outlook item changed. Refresh before editing it.'),
            $status === 413 => new self(413, 'too_large', 'Reduce the message or attachment size and try again.'),
            $status === 429 => new self(429, 'rate_limited', 'Outlook is limiting requests. Wait a moment before trying again.'),
            $status === 503 && $error === 'outlook_not_connected' => new self(503, 'outlook_not_connected', 'Ask an administrator to reconnect the shared Outlook mailbox.'),
            $status >= 500 || $status === 408 => self::unconfirmed($write),
            $status >= 400 => new self(422, 'invalid_request', 'Outlook rejected the request. Check the details and try again.'),
            default => self::unconfirmed($write, 'invalid_response'),
        };
    }

    public static function unconfirmed(bool $write, string $reason = 'outlook_unreachable'): self
    {
        return new self(502, $reason, $write
            ? 'Outlook did not confirm the change. Check the shared mailbox or calendar before trying again.'
            : 'Could not load data from Outlook. Check the forwarding connection and try again.', $write);
    }
}
