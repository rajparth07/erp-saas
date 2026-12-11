<?php

namespace App\Domain\Idempotency\Middleware;

use App\Domain\Idempotency\Models\IdempotencyKey;
use App\Domain\Tenancy\Support\TenantContext;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Idempotency-Key support for POST requests on business routes (system architecture §7).
 *
 * A POST with the header is run once per business, user, route and key. Repeating it with the
 * same request returns the stored response (with Idempotent-Replayed: true); the same key with a
 * different request is refused (422); a repeat while the first is still running gets 409. Keys
 * are kept 24 hours. Server errors (5xx) and exceptions release the key so the client can retry.
 * Requests without the header are not affected.
 */
final class EnsureIdempotency
{
    public const string HEADER = 'Idempotency-Key';

    public const int TTL_HOURS = 24;

    private const int MAX_STORED_BODY = 1_000_000;

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->headers->get(self::HEADER);

        if ($key === null || ! $request->isMethod('POST')) {
            return $next($request);
        }

        if (preg_match('/^[A-Za-z0-9._:-]{8,128}$/', $key) !== 1) {
            return $this->error($request, 400, 'The Idempotency-Key header must be 8 to 128 letters, digits or . _ : -');
        }

        $this->context->id(); // Fails closed outside a business.

        $scope = $this->scope($request);
        $hash = $this->hash($request);

        $record = $this->claim($scope, $key, $hash);

        if ($record->wasRecentlyCreated === false) {
            return match (true) {
                $record->request_hash !== $hash => $this->error($request, 422, 'This Idempotency-Key was already used with a different request.'),
                $record->status === IdempotencyKey::PROCESSING => $this->error($request, 409, 'A request with this Idempotency-Key is still being processed. Try again shortly.'),
                default => $this->replay($record),
            };
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $record->delete();

            throw $e;
        }

        $this->store($record, $response);

        return $response;
    }

    /**
     * Inserts the key, or returns the existing unexpired one. The unique index on
     * (tenant_id, scope, idem_key) makes concurrent first requests safe.
     */
    private function claim(string $scope, string $key, string $hash): IdempotencyKey
    {
        return DB::transaction(function () use ($scope, $key, $hash): IdempotencyKey {
            $existing = IdempotencyKey::query()->where('scope', $scope)->where('idem_key', $key)->lockForUpdate()->first();

            if ($existing !== null && ! $existing->isExpired()) {
                return $existing;
            }

            $existing?->delete();

            try {
                return IdempotencyKey::query()->create([
                    'scope' => $scope,
                    'idem_key' => $key,
                    'request_hash' => $hash,
                    'status' => IdempotencyKey::PROCESSING,
                    'expires_at' => now()->addHours(self::TTL_HOURS),
                ]);
            } catch (UniqueConstraintViolationException) {
                return IdempotencyKey::query()->where('scope', $scope)->where('idem_key', $key)->firstOrFail();
            }
        });
    }

    private function store(IdempotencyKey $record, Response $response): void
    {
        $storable = ! $response instanceof StreamedResponse
            && ! $response instanceof BinaryFileResponse
            && $response->getStatusCode() < 500
            && strlen((string) $response->getContent()) <= self::MAX_STORED_BODY;

        if (! $storable) {
            $record->delete();

            return;
        }

        $record->forceFill([
            'status' => IdempotencyKey::COMPLETED,
            'response_status' => $response->getStatusCode(),
            'response_content_type' => $response->headers->get('Content-Type'),
            'response_body' => $response instanceof RedirectResponse ? null : (string) $response->getContent(),
            'response_location' => $response->headers->get('Location'),
        ])->save();
    }

    private function replay(IdempotencyKey $record): Response
    {
        $response = new Response((string) $record->response_body, (int) $record->response_status);

        if ($record->response_content_type !== null) {
            $response->headers->set('Content-Type', $record->response_content_type);
        }

        if ($record->response_location !== null) {
            $response->headers->set('Location', $record->response_location);
        }

        $response->headers->set('Idempotent-Replayed', 'true');

        return $response;
    }

    /**
     * Business (via the tenant filter), user and route. Hashed when longer than the column.
     */
    private function scope(Request $request): string
    {
        $route = $request->route();
        $name = $route?->getName() ?? $request->method().' '.($route?->uri() ?? $request->path());
        $scope = 'user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$name;

        return strlen($scope) <= 96 ? $scope : 'h:'.hash('sha256', $scope);
    }

    /**
     * SHA-256 of the method, path and input (keys sorted; uploaded files by content hash).
     */
    private function hash(Request $request): string
    {
        $input = $request->except(['_token']);
        $files = array_map(
            fn ($file) => $file instanceof UploadedFile ? hash_file('sha256', $file->getRealPath()) : null,
            $request->allFiles(),
        );

        return hash('sha256', json_encode([
            $request->method(),
            $request->path(),
            self::sorted($input),
            self::sorted($files),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function sorted(array $values): array
    {
        ksort($values);

        return array_map(fn ($value) => is_array($value) ? self::sorted($value) : $value, $values);
    }

    private function error(Request $request, int $status, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        abort($status, $message);
    }
}
