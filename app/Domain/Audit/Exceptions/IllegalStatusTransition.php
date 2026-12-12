<?php

namespace App\Domain\Audit\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A status change the state machine doesn't allow. Shown to the user as a validation error on
 * the status field (422 for JSON). Logged by TransitionStatus, not reported as an error.
 */
final class IllegalStatusTransition extends DomainException
{
    public function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }

    public static function notAllowed(string $field, ?string $from, string $to): self
    {
        return new self("The {$field} can't change from ".($from ?? 'none')." to {$to}.", $field);
    }

    public static function unchanged(string $field, string $status): self
    {
        return new self("The {$field} is already {$status}.", $field);
    }

    public static function reasonRequired(string $field, string $to): self
    {
        return new self("A reason is required to change the {$field} to {$to}.", 'reason');
    }

    public static function reasonTooLong(int $max): self
    {
        return new self("The reason may not be longer than {$max} characters.", 'reason');
    }

    public function report(): void
    {
        // Logged as a warning where it happens; not an application error.
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage(), 'errors' => [$this->field => [$this->getMessage()]]], 422);
        }

        return back()->withErrors([$this->field => $this->getMessage()]);
    }
}
