<?php

test('home renders without a database connection', function () {
    config(['database.default' => 'unavailable']);

    $this->get('/')->assertOk()
        ->assertSee(route('login'))
        ->assertSee(route('register'));
});

test('starter authentication and account pages are no longer available', function (string $path) {
    $this->get($path)->assertNotFound();
})->with([
    '/verify-email',
    '/verify-email/1/demo-hash',
    '/confirm-password',
    '/dashboard',
    '/settings',
    '/settings/profile',
    '/settings/password',
    '/settings/appearance',
]);

test('guests posting to logout are directed to sign in', function () {
    $this->post('/logout')->assertRedirectToRoute('login');
});
