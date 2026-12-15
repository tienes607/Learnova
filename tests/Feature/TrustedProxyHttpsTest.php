<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

test('proxy headers preserve secure signed URLs and the client IP', function (): void {
    Route::get('/proxy-check', fn (Request $request): array => [
        'secure' => $request->isSecure(),
        'ip' => $request->ip(),
    ])->middleware('signed')->name('proxy-check');

    Route::getRoutes()->refreshNameLookups();
    URL::forceScheme('https');
    $signedUrl = URL::temporarySignedRoute('proxy-check', now()->addMinutes(5));
    URL::forceScheme(null);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
        ->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '203.0.113.42',
        ])
        ->get(str_replace('https://', 'http://', $signedUrl))
        ->assertOk()
        ->assertExactJson(['secure' => true, 'ip' => '203.0.113.42']);
});

test('URL scheme follows the configured application URL', function (string $appUrl, string $expectedScheme): void {
    config(['app.url' => $appUrl]);
    URL::forceScheme(null);
    URL::setRequest(Request::create('http://localhost'));

    app()->getProvider(AppServiceProvider::class)->boot();

    expect(URL::to('/example'))->toBe($expectedScheme.'://localhost/example');
})->with([
    'HTTPS deployment' => ['https://learnova.example', 'https'],
    'HTTP local development' => ['http://localhost', 'http'],
]);
