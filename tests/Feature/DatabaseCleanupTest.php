<?php

test('home renders without a database connection', function () {
    config(['database.default' => 'unavailable']);

    $this->get('/')->assertOk();
});

test('starter authentication and account pages are no longer available', function (string $path) {
    $this->get($path)->assertNotFound();
})->with([
    '/login',
    '/register',
    '/forgot-password',
    '/reset-password/demo-token',
    '/verify-email',
    '/verify-email/1/demo-hash',
    '/confirm-password',
    '/dashboard',
    '/settings',
    '/settings/profile',
    '/settings/password',
    '/settings/appearance',
]);

test('the starter logout endpoint is no longer available', function () {
    $this->post('/logout')->assertNotFound();
});
