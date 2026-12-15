<?php

use App\Policies\OrderPolicy;

test('a guest requesting their purchase history must authenticate', function (): void {
    $decision = (new OrderPolicy)->viewPurchaseHistory(null);

    expect($decision->denied())->toBeTrue()
        ->and($decision->status())->toBe(401);
});
