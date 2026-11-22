<?php

use Illuminate\Support\Facades\Cache;

test('database cache store persists values', function () {
    Cache::store('database')->put('database-cache-regression', 'cached value', 60);

    expect(Cache::store('database')->get('database-cache-regression'))->toBe('cached value');
});
