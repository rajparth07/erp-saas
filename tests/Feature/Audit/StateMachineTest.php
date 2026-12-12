<?php

use App\Domain\Audit\Actions\TransitionStatus;
use App\Domain\Audit\Enums\ActorType;
use App\Domain\Audit\Enums\TransitionSource;
use App\Domain\Audit\Events\StatusChanged;
use App\Domain\Audit\Exceptions\AuditLogIsAppendOnly;
use App\Domain\Audit\Exceptions\IllegalStatusTransition;
use App\Domain\Audit\Models\StatusTransition;
use App\Domain\Tenancy\Exceptions\TenantMismatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\Fixtures\Audit\Enums\ParcelStatus;
use Tests\Fixtures\Audit\Models\Parcel;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');
    $this->parcel = Tenancy::as($this->a, fn () => Parcel::query()->create(['reference' => 'P-1', 'status' => ParcelStatus::Draft]));
});

function transition(Parcel $parcel, ParcelStatus $to, ?string $reason = null): StatusTransition
{
    return app(TransitionStatus::class)->handle($parcel, 'status', $to, TransitionSource::Ui, $reason);
}

it('describes allowed moves and terminal statuses in the enum', function (): void {
    expect(ParcelStatus::Draft->canTransitionTo(ParcelStatus::Packed))->toBeTrue()
        ->and(ParcelStatus::Draft->canTransitionTo(ParcelStatus::Delivered))->toBeFalse()
        ->and(ParcelStatus::Draft->canTransitionTo(ParcelStatus::Draft))->toBeFalse()
        ->and(ParcelStatus::Delivered->isTerminal())->toBeTrue()
        ->and(ParcelStatus::Shipped->isTerminal())->toBeFalse()
        ->and(ParcelStatus::Cancelled->requiresReason())->toBeTrue();
});

it('changes the status and writes the history in one step', function (): void {
    Event::fake([StatusChanged::class]);
    $this->actingAs($this->owner);

    $row = Tenancy::as($this->a, fn () => transition($this->parcel, ParcelStatus::Packed));

    expect($this->parcel->status)->toBe(ParcelStatus::Packed)
        ->and($this->parcel->fresh()?->status)->toBe(ParcelStatus::Packed)
        ->and($row->tenant_id)->toBe($this->a->id)
        ->and($row->subject_type)->toBe($this->parcel->getMorphClass())
        ->and($row->subject_id)->toBe($this->parcel->id)
        ->and($row->field)->toBe('status')
        ->and($row->from_status)->toBe('draft')
        ->and($row->to_status)->toBe('packed')
        ->and($row->source)->toBe(TransitionSource::Ui)
        ->and($row->actor_type)->toBe(ActorType::User)
        ->and($row->actor_id)->toBe($this->owner->id);

    Event::assertDispatched(StatusChanged::class, fn (StatusChanged $e) => $e->transition->is($row));
});

it('refuses illegal moves, logs them and writes nothing', function (): void {
    Log::spy();

    Tenancy::as($this->a, function (): void {
        expect(fn () => transition($this->parcel, ParcelStatus::Delivered))->toThrow(IllegalStatusTransition::class);
        expect(fn () => transition($this->parcel, ParcelStatus::Draft))->toThrow(IllegalStatusTransition::class);
        expect(StatusTransition::query()->count())->toBe(0);
    });

    expect($this->parcel->fresh()?->status)->toBe(ParcelStatus::Draft);
    Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'status.transition_refused')->twice();
});

it('refuses moves out of a terminal status', function (): void {
    Tenancy::as($this->a, function (): void {
        transition($this->parcel, ParcelStatus::Cancelled, 'Customer changed their mind');

        expect(fn () => transition($this->parcel, ParcelStatus::Packed))->toThrow(IllegalStatusTransition::class);
    });
});

it('requires a reason where the status needs one', function (): void {
    Tenancy::as($this->a, function (): void {
        expect(fn () => transition($this->parcel, ParcelStatus::Cancelled))->toThrow(IllegalStatusTransition::class)
            ->and(fn () => transition($this->parcel, ParcelStatus::Cancelled, '   '))->toThrow(IllegalStatusTransition::class);

        $row = transition($this->parcel, ParcelStatus::Cancelled, ' Out of stock ');
        expect($row->reason)->toBe('Out of stock');
    });
});

it('checks the move against the current stored status, not a stale copy', function (): void {
    Tenancy::as($this->a, function (): void {
        $stale = Parcel::query()->findOrFail($this->parcel->id);

        transition($this->parcel, ParcelStatus::Packed);
        transition($this->parcel, ParcelStatus::Shipped);

        // The stale copy still says draft; draft → cancelled would be allowed, shipped → cancelled is not.
        expect(fn () => transition($stale, ParcelStatus::Cancelled, 'late'))->toThrow(IllegalStatusTransition::class);
        expect(StatusTransition::query()->count())->toBe(2);
    });
});

it('rolls back the status change when the surrounding work fails', function (): void {
    Tenancy::as($this->a, function (): void {
        try {
            DB::transaction(function (): void {
                transition($this->parcel, ParcelStatus::Packed);

                throw new RuntimeException('label printing failed');
            });
        } catch (RuntimeException) {
        }

        expect($this->parcel->fresh()?->status)->toBe(ParcelStatus::Draft)
            ->and(StatusTransition::query()->count())->toBe(0);
    });
});

it('does not dispatch StatusChanged when the transaction rolls back', function (): void {
    Event::fake([StatusChanged::class]);

    Tenancy::as($this->a, function (): void {
        try {
            DB::transaction(function (): void {
                transition($this->parcel, ParcelStatus::Packed);

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }
    });

    Event::assertNotDispatched(StatusChanged::class);
});

it('refuses a record of another business', function (): void {
    Tenancy::as($this->b, fn () => transition($this->parcel, ParcelStatus::Packed));
})->throws(TenantMismatch::class);

it('keeps the history append-only and per business', function (): void {
    $row = Tenancy::as($this->a, fn () => transition($this->parcel, ParcelStatus::Packed));

    expect(fn () => $row->forceFill(['to_status' => 'shipped'])->save())->toThrow(AuditLogIsAppendOnly::class)
        ->and(fn () => $row->delete())->toThrow(AuditLogIsAppendOnly::class);

    expect(Tenancy::as($this->b, fn () => StatusTransition::query()->count()))->toBe(0);
});

it('answers illegal moves in requests with a validation error', function (): void {
    $error = IllegalStatusTransition::notAllowed('status', 'draft', 'delivered');
    $response = $error->render(Request::create('/x', 'POST', server: ['HTTP_ACCEPT' => 'application/json']));

    expect($response->getStatusCode())->toBe(422)
        ->and($response->getData(true)['errors'])->toHaveKey('status');
});
