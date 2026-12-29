<?php

namespace App\Support;

use Illuminate\Http\Request;

final class RecordReturn
{
    public static function from(Request $request): ?string
    {
        $url = $request->input('return_to');
        if (! is_string($url) || strlen($url) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $url)) {
            return null;
        }

        [$path] = explode('?', $url, 2);
        [$path] = explode('#', $path, 2);
        if (in_array($path, ['/setup', '/reports', '/outlook'], true)) {
            return $request->user()?->can('admin') ? $url : null;
        }

        return preg_match('~^/(?:(?:leads|contacts|brokers|quotes|invoices)(?:/\d+)?|deals(?:/\d+(?:/quote)?)?|tasks|calls)?$~D', $path)
            ? $url : null;
    }
}
