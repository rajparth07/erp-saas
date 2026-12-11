<?php

use App\Domain\Tenancy\Actions\NextSequenceNumber;
use App\Domain\Tenancy\Enums\SequenceKey;
use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Models\TenantSequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');
});

it('hands out padded numbers in order per key', function (): void {
    $numbers = Tenancy::as($this->a, fn () => [
        app(NextSequenceNumber::class)->handle(SequenceKey::Order),
        app(NextSequenceNumber::class)->handle(SequenceKey::Order),
        app(NextSequenceNumber::class)->handle(SequenceKey::Batch),
        app(NextSequenceNumber::class)->handle(SequenceKey::CodRemittance),
    ]);

    expect($numbers)->toBe(['ORD-000001', 'ORD-000002', 'BAT-000001', 'CODR-000001']);
});

it('keeps a separate counter per business', function (): void {
    Tenancy::as($this->a, fn () => app(NextSequenceNumber::class)->handle(SequenceKey::Order));
    Tenancy::as($this->a, fn () => app(NextSequenceNumber::class)->handle(SequenceKey::Order));

    expect(Tenancy::as($this->b, fn () => app(NextSequenceNumber::class)->handle(SequenceKey::Order)))->toBe('ORD-000001');
});

it('grows past the padding instead of wrapping', function (): void {
    Tenancy::as($this->a, fn () => TenantSequence::query()->where('sequence_key', 'order')->update(['next_value' => 1_000_000]));

    expect(Tenancy::as($this->a, fn () => app(NextSequenceNumber::class)->handle(SequenceKey::Order)))->toBe('ORD-1000000');
});

it('needs a tenant context', function (): void {
    expect(fn () => app(NextSequenceNumber::class)->handle(SequenceKey::Order))->toThrow(MissingTenantContext::class);
});

it('does not burn a number when the surrounding transaction rolls back', function (): void {
    Tenancy::as($this->a, function (): void {
        try {
            DB::transaction(function (): void {
                app(NextSequenceNumber::class)->handle(SequenceKey::Order);
                throw new RuntimeException('order save failed');
            });
        } catch (RuntimeException) {
        }

        expect(app(NextSequenceNumber::class)->handle(SequenceKey::Order))->toBe('ORD-000001');
    });
});
