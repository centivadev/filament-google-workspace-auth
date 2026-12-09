<?php

use CentivaDev\FilamentGoogleWorkspaceAuth\Http\Middleware\CheckGoogleSessionLifetime;
use CentivaDev\FilamentGoogleWorkspaceAuth\Tests\Fixtures\MarkerPage;
use Filament\Facades\Filament;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware(['web', CheckGoogleSessionLifetime::class])
        ->get('/_test/google-session', fn () => response('ok'));
});

it('logs out on a livewire/update call once the absolute lifetime is exceeded, without running it', function () {
    Config::set('app.env', 'local');
    Config::set('filament-google-workspace-auth.session_lifetime', 60);
    MarkerPage::$calls = [];

    $snapshot = markerPageSnapshot($this, createSuperAdmin());

    session()->put('filament-google.authenticated_at', time() - (61 * 60));

    callMark($this, $snapshot)->assertRedirect(Filament::getPanel('admin')->getLoginUrl());

    expect(MarkerPage::$calls)->toBe([])
        ->and(Auth::guard('filament')->check())->toBeFalse();
});

it('redirects to login when absolute session lifetime is exceeded', function () {
    Config::set('filament-google-workspace-auth.session_lifetime', 60);
    Filament::shouldReceive('getLoginUrl')->andReturn('/login');

    $response = $this->withSession([
        'filament-google.authenticated_at' => time() - (61 * 60),
    ])->get('/_test/google-session');

    $response->assertRedirect('/login');
});

it('keeps the requested url as intended in the new session after a forced logout', function () {
    Config::set('filament-google-workspace-auth.session_lifetime', 60);

    $this->withSession([
        'filament-google.authenticated_at' => time() - (61 * 60),
        'unrelated.marker' => true,
    ])->get('/_test/google-session?tab=2')->assertRedirect(Filament::getLoginUrl());

    expect(session('url.intended'))->toBe(url('/_test/google-session?tab=2'))
        ->and(session()->has('unrelated.marker'))->toBeFalse();
});

it('keeps the page, not livewire/update, as intended after a forced logout on a livewire call', function () {
    Config::set('app.env', 'local');
    Config::set('filament-google-workspace-auth.session_lifetime', 60);

    $snapshot = markerPageSnapshot($this, createSuperAdmin());
    $pageUrl = MarkerPage::getUrl(panel: 'admin');

    session()->put('filament-google.authenticated_at', time() - (61 * 60));

    $this->withHeader('Referer', $pageUrl);

    callMark($this, $snapshot)->assertRedirect(Filament::getPanel('admin')->getLoginUrl());

    expect(session('url.intended'))->toBe($pageUrl);
});

it('passes through when absolute session lifetime has not elapsed', function () {
    Config::set('filament-google-workspace-auth.session_lifetime', 60);

    $response = $this->withSession([
        'filament-google.authenticated_at' => time() - (30 * 60),
    ])->get('/_test/google-session');

    $response->assertOk();
});

it('skips userinfo check when interval has not elapsed', function () {
    Config::set('filament-google-workspace-auth.userinfo_check_interval', 60);

    Http::fake();

    $response = $this->withSession([
        'filament-google.access_token' => 'valid-token',
        'filament-google.access_token_expires_at' => time() + 3600,
        'filament-google.last_userinfo_check' => time() - (30 * 60),
    ])->get('/_test/google-session');

    $response->assertOk();
    Http::assertNothingSent();
});

it('redirects to login when userinfo returns 401 (revoked token)', function () {
    Config::set('filament-google-workspace-auth.userinfo_check_interval', 5);

    Http::fake([
        'openidconnect.googleapis.com/*' => Http::response(null, 401),
    ]);

    Filament::shouldReceive('getLoginUrl')->andReturn('/login');

    $response = $this->withSession([
        'filament-google.access_token' => 'revoked-token',
        'filament-google.access_token_expires_at' => time() + 3600,
        'filament-google.last_userinfo_check' => 0,
    ])->get('/_test/google-session');

    $response->assertRedirect('/login');
    Http::assertSentCount(1);
});

it('redirects to login when userinfo returns 403 (suspended account)', function () {
    Config::set('filament-google-workspace-auth.userinfo_check_interval', 5);

    Http::fake([
        'openidconnect.googleapis.com/*' => Http::response(null, 403),
    ]);

    Filament::shouldReceive('getLoginUrl')->andReturn('/login');

    $response = $this->withSession([
        'filament-google.access_token' => 'suspended-token',
        'filament-google.access_token_expires_at' => time() + 3600,
        'filament-google.last_userinfo_check' => 0,
    ])->get('/_test/google-session');

    $response->assertRedirect('/login');
    Http::assertSentCount(1);
});

it('fails open on network errors during userinfo check', function () {
    Config::set('filament-google-workspace-auth.userinfo_check_interval', 5);

    Http::fake(function () {
        throw new ConnectionException('Network error');
    });

    $response = $this->withSession([
        'filament-google.access_token' => 'valid-token',
        'filament-google.access_token_expires_at' => time() + 3600,
        'filament-google.last_userinfo_check' => 0,
    ])->get('/_test/google-session');

    $response->assertOk();
});
