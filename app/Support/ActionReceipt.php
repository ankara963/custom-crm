<?php

namespace App\Support;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class ActionReceipt
{
    /**
     * @param  Closure(): array  $work
     * @param  array<string,mixed>|null  $normalized  Canonical validated fields when several inputs have identical meaning.
     */
    public static function run(Request $request, string $operation, Closure $work, ?array $normalized = null): array
    {
        $key = $request->validate(['request_key' => ['required', 'uuid']])['request_key'];
        $identity = ['actor_id' => $request->user()->id, 'operation' => $operation, 'request_key' => strtolower($key), 'is_demo' => true];
        $payload = $normalized ?? $request->except(['_token', '_method', 'request_key', 'generation', 'return_to']);
        $fingerprint = hash('sha256', json_encode(self::canonical($payload), JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($identity, $fingerprint, $work): array {
                $existing = DB::table('action_receipts')->where($identity)->lockForUpdate()->first();
                if ($existing) {
                    if ($fingerprint !== $existing->fingerprint) {
                        throw ValidationException::withMessages(['request_key' => 'This action was saved with different values. Refresh to see the result.']);
                    }

                    return json_decode($existing->result, true, flags: JSON_THROW_ON_ERROR);
                }
                $result = $work();
                DB::table('action_receipts')->insert([...$identity, 'fingerprint' => $fingerprint, 'result' => json_encode($result, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);

                return $result;
            });
        } catch (QueryException $e) {
            if (str_starts_with($operation, 'document.')) {
                Log::error('Document write failed', [
                    'operation' => explode(':', $operation, 2)[0],
                    'sqlstate' => (string) $e->getCode(),
                ]);
            } else {
                report($e);
            }
            throw ValidationException::withMessages(['save' => 'Could not save. No changes were made. Check the latest record and retry.']);
        }
    }

    private static function canonical(array $data): array
    {
        ksort($data);
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::canonical($value);
            }
        }

        return $data;
    }
}
