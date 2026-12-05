<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Makes a change safe to send more than once. The mobile app saves changes made offline and
 * sends them when it is back online, each with an "Idempotency-Key" header. When the same key
 * arrives again (the first reply was lost, the phone retried), the first reply is sent back and
 * the change is not done twice. Requests without the header are untouched.
 */
class IdempotentRequests
{
    public const HEADER = 'Idempotency-Key';
    public const KEEP_DAYS = 14;

    public function handle(Request $request, Closure $next)
    {
        $key = trim((string) $request->header(self::HEADER));
        // sign-in replies carry tokens: never stored (signing in twice is harmless anyway)
        $signIn = $request->is('api/login', 'api/otp', 'api/verify*', 'api/register*', 'api/admin/login', 'api/*/login', 'api/*token*');
        if ($key === '' || $signIn || $request->isMethodSafe() || strlen($key) > 100 || ! $this->ready()) {
            return $next($request);
        }

        // keys belong to whoever sent them (a key from one account never answers another)
        $owner = optional(Auth::guard('api')->user())->getAuthIdentifier() ?? 'guest';
        $hash = hash('sha256', $owner.'|'.$key);
        $path = substr('/'.ltrim($request->path(), '/'), 0, 255);

        try {
            DB::table('api_idempotency_keys')->insert([
                'key_hash' => $hash, 'method' => $request->method(), 'path' => $path,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            return $this->replay($hash, $request->method(), $path) ?? $next($request);
        }

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->forget($hash); // nothing was saved: the change may be sent again
            throw $e;
        }

        $status = $response->getStatusCode();
        $hasToken = str_contains((string) $response->getContent(), '"token"');
        if ($status >= 500 || $status === 429 || $status === 401 || $hasToken) {
            $this->forget($hash); // not done: let the app try again later
        } else {
            DB::table('api_idempotency_keys')->where('key_hash', $hash)->update([
                'status' => $status,
                'body' => $response->getContent(),
                'content_type' => substr((string) $response->headers->get('Content-Type'), 0, 100),
                'updated_at' => now(),
            ]);
        }

        if (random_int(1, 200) === 1) {
            DB::table('api_idempotency_keys')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        }

        return $response;
    }

    private function replay(string $hash, string $method, string $path)
    {
        $row = DB::table('api_idempotency_keys')->where('key_hash', $hash)->first();
        if (! $row) {
            return null;
        }
        if ($row->method !== $method || $row->path !== $path) {
            return response()->json(['success' => false, 'message' => 'This Idempotency-Key was already used for another request'], 422);
        }
        if ($row->status === null) {
            return response()->json(['success' => false, 'message' => 'This change is still being saved, try again in a moment'], 503)
                ->header('Retry-After', '2');
        }

        return response($row->body, $row->status)
            ->header('Content-Type', $row->content_type ?: 'application/json')
            ->header('Idempotent-Replayed', 'true');
    }

    private function forget(string $hash): void
    {
        DB::table('api_idempotency_keys')->where('key_hash', $hash)->delete();
    }

    private function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('api_idempotency_keys');
    }
}
