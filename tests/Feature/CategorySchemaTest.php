<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

test('categories enforce unique slugs and reject their own parent', function (): void {
    $now = now();
    $id = DB::table('categories')->insertGetId(['name' => 'Programming', 'slug' => 'programming', 'created_at' => $now, 'updated_at' => $now]);

    try {
        DB::table('categories')->where('id', $id)->update(['parent_id' => $id]);
        $this->fail('A category cannot be its own parent.');
    } catch (QueryException) {
        expect(DB::table('categories')->where('id', $id)->value('parent_id'))->toBeNull();
    }

    expect(fn () => DB::table('categories')->insert(['name' => 'Duplicate', 'slug' => 'programming', 'created_at' => $now, 'updated_at' => $now]))->toThrow(QueryException::class);
});

test('a course cannot publish a revision belonging to another course', function (): void {
    $now = now();
    $user = DB::table('users')->insertGetId(['name' => 'Instructor', 'email' => 'instructor@example.com', 'password' => 'hash', 'created_at' => $now, 'updated_at' => $now]);
    $category = DB::table('categories')->insertGetId(['name' => 'Programming', 'slug' => 'programming', 'created_at' => $now, 'updated_at' => $now]);
    $course = ['instructor_id' => $user, 'category_id' => $category, 'title' => 'Course', 'created_at' => $now, 'updated_at' => $now];
    $first = DB::table('courses')->insertGetId($course + ['slug' => 'first']);
    $second = DB::table('courses')->insertGetId($course + ['slug' => 'second']);
    $revision = DB::table('course_revisions')->insertGetId(['course_id' => $first, 'version_no' => 1, 'source_edit_version' => 1, 'title' => 'Course', 'category_id' => $category, 'content_snapshot' => '{}', 'snapshot_hash' => str_repeat('a', 64), 'created_by' => $user, 'created_at' => $now]);

    expect(fn () => DB::table('courses')->where('id', $second)->update(['published_revision_id' => $revision]))->toThrow(QueryException::class);
    expect(DB::table('courses')->where('id', $first)->update(['published_revision_id' => $revision]))->toBe(1);
});
