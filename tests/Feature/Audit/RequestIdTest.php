<?php

use App\Http\Middleware\AssignRequestId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Route::get('/__request-id', fn () => response()->json(['id' => Context::get('request_id')]));
});

it('generates a request id and returns it on the response', function (): void {
    $response = $this->getJson('/__request-id');

    $id = $response->headers->get(AssignRequestId::HEADER);
    expect($id)->toMatch('/^[0-9A-Z]{26}$/')
        ->and($response->json('id'))->toBe($id);
});

it('keeps a well-formed incoming request id', function (): void {
    $this->withHeader('X-Request-Id', 'edge-abc-12345678')->getJson('/__request-id')
        ->assertHeader('X-Request-Id', 'edge-abc-12345678')
        ->assertJson(['id' => 'edge-abc-12345678']);
});

it('replaces a malformed incoming request id', function (string $bad): void {
    $id = $this->withHeader('X-Request-Id', $bad)->getJson('/__request-id')->headers->get('X-Request-Id');

    expect($id)->not->toBe($bad)->toMatch('/^[0-9A-Z]{26}$/');
})->with(['short', 'has spaces in it', "line\nbreak-123456", str_repeat('a', 200)]);

it('adds the request id to every page, including errors', function (): void {
    $this->get('/this-page-does-not-exist')->assertNotFound()->assertHeader('X-Request-Id');
});

it('carries the request id into queued jobs', function (): void {
    Route::get('/__dispatch', function () {
        dispatch(fn () => null)->onConnection('database');

        return 'ok';
    });

    $this->withHeader('X-Request-Id', 'trace-0000-1111')->get('/__dispatch')->assertOk();

    $payload = json_decode((string) DB::table('jobs')->value('payload'), true);

    expect($payload['illuminate:log:context']['data']['request_id'] ?? null)->toContain('trace-0000-1111');
});
