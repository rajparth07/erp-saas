<?php

namespace App\Domain\Idempotency\Middleware;

use App\Domain\Idempotency\Models\IdempotencyKey;
use App\Domain\Tenancy\Support\TenantContext;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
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
 * are kept 24 hours. Requests without the header are not affected.
 *
 * Only final answers are stored. The key is released (so the same key can be used again) after
 * server errors and exceptions, validation failures, refusals that may change (401, 403, 409,
 * 419, 423, 429 …) and redirects to sign-in, password confirmation, email verification or a
 * two-factor challenge. A key left "processing" by a request that died (fatal error, timeout)
 * can be taken over after PROCESSING_LEASE_MINUTES.
 */
final class EnsureIdempotency
{
    public const string HEADER = 'Idempotency-Key';

    public const int TTL_HOURS = 24;

    public const int PROCESSING_LEASE_MINUTES = 5;

    /** Statuses that depend on the moment or the user's state, not on the request. */
    private const array RETRYABLE_STATUSES = [401, 403, 408, 409, 419, 422, 423, 425, 429];

    /** Routes a request is sent to when it can't go ahead yet. */
    private const array INTERRUPTION_ROUTES = ['login', 'password.confirm', 'verification.notice', 'two-factor.login', 'platform.login', 'platform.two-factor.create', 'security.edit'];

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

        $this->store($request, $record, $response);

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

            $abandoned = $existing !== null
                && $existing->status === IdempotencyKey::PROCESSING
                && $existing->updated_at->lt(now()->subMinutes(self::PROCESSING_LEASE_MINUTES));

            if ($existing !== null && ! $existing->isExpired() && ! $abandoned) {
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

    private function store(Request $request, IdempotencyKey $record, Response $response): void
    {
        $storable = ! $response instanceof StreamedResponse
            && ! $response instanceof BinaryFileResponse
            && $this->isFinal($request, $response)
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

    /**
     * Whether the response is the request's final outcome, safe to give again for a retry.
     */
    private function isFinal(Request $request, Response $response): bool
    {
        $status = $response->getStatusCode();

        if ($status >= 500 || in_array($status, self::RETRYABLE_STATUSES, true)) {
            return false;
        }

        // A form that failed validation is sent back with the errors flashed to the session. Only
        // errors flashed by this request count: errors flashed by the previous request stay
        // readable for one more request and say nothing about this one.
        if ($request->hasSession() && in_array('errors', (array) $request->session()->get('_flash.new', []), true)) {
            return false;
        }

        if ($response->isRedirection()) {
            $target = parse_url((string) $response->headers->get('Location'), PHP_URL_PATH) ?: '/';

            foreach (self::INTERRUPTION_ROUTES as $name) {
                if (Route::has($name) && $target === (parse_url(route($name), PHP_URL_PATH) ?: '/')) {
                    return false;
                }
            }
        }

        return true;
    }

    private function replay(IdempotencyKey $record): Response
    {
        $response = $record->response_location !== null && $record->response_status >= 300 && $record->response_status < 400
            ? new RedirectResponse($record->response_location, (int) $record->response_status)
            : new IlluminateResponse((string) $record->response_body, (int) $record->response_status);

        if ($record->response_content_type !== null) {
            $response->headers->set('Content-Type', $record->response_content_type);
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
