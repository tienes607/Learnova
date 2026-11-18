<?php

use App\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

test('CategoryRelationships maps two independent trees and a nullable parent', function (): void {
    $root = Category::create(['name' => 'Lập trình', 'slug' => (string) Str::uuid()]);
    $other = Category::create(['name' => 'Thiết kế', 'slug' => (string) Str::uuid()]);
    $child = $root->children()->create(['name' => 'PHP', 'slug' => (string) Str::uuid()]);
    $otherChild = $other->children()->create(['name' => 'UI', 'slug' => (string) Str::uuid()]);

    $roots = Category::query()->with(['parent', 'children'])->findMany([$root->id, $other->id])->keyBy('id');
    $loadedChild = $child->fresh(['parent']);

    expect($roots[$root->id]->parent)->toBeNull();
    expect($roots[$root->id]->children->modelKeys())->toBe([$child->id]);
    expect($roots[$other->id]->children->modelKeys())->toBe([$otherChild->id]);
    expect($loadedChild->parent->is($root))->toBeTrue();
    expect($loadedChild->created_at)->toBeInstanceOf(CarbonImmutable::class);
    expect(Category::roots()->whereKey([$root->id, $child->id])->pluck('id')->all())->toBe([$root->id]);
});

test('CategoryRelationships does not accept parent ownership through fill', function (): void {
    $category = new Category;
    $category->fill(['name' => 'PHP', 'slug' => 'php', 'parent_id' => 123]);

    expect($category->name)->toBe('PHP');
    expect($category->parent_id)->toBeNull();
});

test('CategoryRelationships rejects a nonexistent parent', function (): void {
    $root = Category::create(['name' => 'Root', 'slug' => (string) Str::uuid()]);
    $missingId = ((int) Category::max('id')) + 1;
    $root->parent_id = $missingId;

    expect(fn () => $root->save())->toThrow(QueryException::class);
});

test('CategoryRelationships rejects duplicate slugs', function (): void {
    $slug = (string) Str::uuid();
    Category::create(['name' => 'First', 'slug' => $slug]);

    expect(fn () => Category::create(['name' => 'Second', 'slug' => $slug]))
        ->toThrow(QueryException::class);
});

test('CategoryRelationships uses bounded queries when loading children', function (): void {
    $ids = [];
    foreach (range(1, 3) as $number) {
        $root = Category::create(['name' => 'Root '.$number, 'slug' => (string) Str::uuid()]);
        $root->children()->create(['name' => 'Child', 'slug' => (string) Str::uuid()]);
        $ids[] = $root->id;
    }
    $connection = DB::connection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();

    try {
        $roots = Category::with('children')->whereKey($ids)->get();
        foreach ($roots as $root) {
            expect($root->children)->toHaveCount(1);
        }
        expect($connection->getQueryLog())->toHaveCount(2);
    } finally {
        $connection->disableQueryLog();
        $connection->flushQueryLog();
    }
});
