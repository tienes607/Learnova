<?php

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\User;
use App\Services\ManageCategories;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('category creation reports duplicate names using the category field', function (): void {
    $category = Category::factory()->create();

    expect(fn () => app(ManageCategories::class)->save(new Category, ['name' => $category->name, 'slug' => 'new-slug']))
        ->toThrow(fn (ValidationException $error) => expect($error->errors())->toHaveKey('name'));
});

test('non-admin cannot access category management', function (): void {
    $student = User::factory()->create(['role' => 'student']);

    $this->actingAs($student)
        ->get('/admin/categories')
        ->assertForbidden();
});

test('admin sees expandable category branches with children nested under their parent', function (): void {
    $admin = User::factory()->admin()->create();
    $root = Category::factory()->create(['name' => 'Programming']);
    $child = Category::factory()->for($root, 'parent')->create(['name' => 'Backend']);
    $grandchild = Category::factory()->for($child, 'parent')->create(['name' => 'Laravel']);
    $otherRoot = Category::factory()->create(['name' => 'Design']);

    $page = Livewire::actingAs($admin)
        ->test(ListCategories::class)
        ->assertSee('Cây danh mục')
        ->assertSee('Dạng bảng')
        ->assertSee('Thêm danh mục');

    $document = new DOMDocument;
    $document->loadHTML('<meta charset="UTF-8">'.$page->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $tree = new DOMXPath($document);
    $rootPath = "//li[@id='category-tree-{$root->id}']";
    $childPath = "$rootPath/details[@open][summary]/ul/li[@id='category-tree-{$child->id}']";

    expect($tree->evaluate("count($childPath/details[@open][summary]/ul/li[@id='category-tree-{$grandchild->id}'])"))->toBe(1.0);
    expect($tree->evaluate("count($rootPath/../li[@id='category-tree-{$otherRoot->id}'])"))->toBe(1.0);
    expect($tree->evaluate("count($childPath//a[contains(@href, '/categories/{$child->id}/edit')])"))->toBe(1.0);
    expect($tree->evaluate("count($rootPath/div//button[span[normalize-space(.)='Xóa']])"))->toBe(1.0);
});

test('admin can switch to the searchable table', function (): void {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create(['name' => 'Table search fixture']);
    $otherCategory = Category::factory()->create(['name' => 'An unrelated category']);

    Livewire::actingAs($admin)
        ->withQueryParams(['view' => 'table'])
        ->test(ListCategories::class)
        ->assertSee('Dạng cây')
        ->assertDontSee('Cây danh mục')
        ->searchTable($category->name)
        ->assertCanSeeTableRecords([$category])
        ->assertCanNotSeeTableRecords([$otherCategory]);
});

test('admin sees the flat table when a stored category cycle prevents rendering the tree', function (): void {
    $admin = User::factory()->admin()->create();
    $first = Category::factory()->create(['name' => 'Cycle One']);
    $second = Category::factory()->for($first, 'parent')->create(['name' => 'Cycle Two']);
    $root = Category::factory()->create(['name' => 'Cycle Test Root']);
    $first->parent()->associate($second)->save();

    Livewire::actingAs($admin)
        ->test(ListCategories::class)
        ->assertSee('Không thể hiển thị cây danh mục')
        ->assertDontSee('Cây danh mục')
        ->searchTable('Cycle')
        ->assertCanSeeTableRecords([$first, $second, $root]);
});

test('admin can create a root category and slug is unique', function (): void {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(CreateCategory::class)
        ->fillForm([
            'name' => 'Thiết kế đồ họa',
            'slug' => 'thiet-ke-do-hoa',
            'description' => 'Danh mục về thiết kế',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $category = Category::query()->where('slug', 'thiet-ke-do-hoa')->first();

    expect($category)->not->toBeNull()
        ->and($category->name)->toBe('Thiết kế đồ họa')
        ->and($category->parent_id)->toBeNull();
});

test('admin can create a subcategory with a valid parent', function (): void {
    $admin = User::factory()->admin()->create();
    $root = Category::factory()->create(['name' => 'Công nghệ']);

    Livewire::actingAs($admin)
        ->test(CreateCategory::class)
        ->fillForm([
            'name' => 'Web Development',
            'slug' => 'web-development',
            'parent_id' => $root->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $sub = Category::query()->where('slug', 'web-development')->first();

    expect($sub)->not->toBeNull()
        ->and($sub->parent_id)->toBe($root->id);
});

test('category name and slug are required on create', function (): void {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(CreateCategory::class)
        ->fillForm(['name' => '', 'slug' => ''])
        ->call('create')
        ->assertHasFormErrors(['name', 'slug']);
});

test('slug must be unique across categories', function (): void {
    $admin = User::factory()->admin()->create();
    Category::factory()->create(['name' => 'Existing', 'slug' => 'existing-slug']);

    Livewire::actingAs($admin)
        ->test(CreateCategory::class)
        ->fillForm(['name' => 'Another', 'slug' => 'existing-slug'])
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

test('admin can edit category name and description', function (): void {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create(['name' => 'Old Name', 'slug' => 'old-name']);

    Livewire::actingAs($admin)
        ->test(EditCategory::class, ['record' => $category->getRouteKey()])
        ->fillForm([
            'name' => 'New Name',
            'slug' => 'new-name',
            'description' => 'Updated description',
            'parent_id' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($category->fresh()->name)->toBe('New Name')
        ->and($category->fresh()->description)->toBe('Updated description');
});

test('slug must remain unique when editing a different category', function (): void {
    $admin = User::factory()->admin()->create();
    Category::factory()->create(['name' => 'Other', 'slug' => 'taken-slug']);
    $category = Category::factory()->create(['name' => 'Mine', 'slug' => 'mine-slug']);

    Livewire::actingAs($admin)
        ->test(EditCategory::class, ['record' => $category->getRouteKey()])
        ->fillForm([
            'name' => 'Mine Updated',
            'slug' => 'taken-slug',
            'parent_id' => null,
        ])
        ->call('save')
        ->assertHasFormErrors(['slug']);
});

test('admin cannot delete a category that has courses', function (): void {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create(['name' => 'Has Courses']);
    Course::factory()->create(['category_id' => $category->id]);

    Livewire::actingAs($admin)
        ->test(ListCategories::class)
        ->callTableAction('delete', $category)
        ->assertNotified();

    expect(Category::find($category->id))->not->toBeNull();
});

test('category names must be unique even when the slugs differ', function (): void {
    $existing = Category::factory()->create();
    Livewire::actingAs(User::factory()->admin()->create())->test(CreateCategory::class)
        ->fillForm(['name' => $existing->name, 'slug' => 'another-slug'])
        ->call('create')->assertHasFormErrors(['name' => 'unique']);
    expect(Category::where('slug', 'another-slug')->exists())->toBeFalse();
});

test('an admin can move a branch to another root but cannot make a descendant its parent', function (): void {
    $root = Category::factory()->create();
    $child = Category::factory()->for($root, 'parent')->create();
    $grandchild = Category::factory()->for($child, 'parent')->create();
    $other = Category::factory()->create();

    $page = Livewire::actingAs(User::factory()->admin()->create())->test(EditCategory::class, ['record' => $root->id]);
    $page->fillForm(['parent_id' => $grandchild->id])->call('save')->assertHasFormErrors(['parent_id']);
    expect($root->fresh()->parent_id)->toBeNull();
    $page->fillForm(['parent_id' => $other->id])->call('save')->assertHasNoFormErrors();
    expect($root->fresh()->parent_id)->toBe($other->id);
});

test('a historical course prevents deleting a category and detaching its children', function (): void {
    $category = Category::factory()->create();
    $child = Category::factory()->for($category, 'parent')->create();
    Course::factory()->for($category)->create()->delete();
    Livewire::actingAs(User::factory()->admin()->create())->test(EditCategory::class, ['record' => $category->id])
        ->callAction('delete')->assertNotified();
    expect($category->fresh())->not->toBeNull()->and($child->fresh()->parent_id)->toBe($category->id);
});

test('a revision keeps its historical category after the course has been reclassified', function (): void {
    $historical = Category::factory()->create();
    $child = Category::factory()->for($historical, 'parent')->create();
    $course = Course::factory()->for($historical)->create();
    $revision = CourseRevision::factory()->for($course)->create();
    $course->category()->associate(Category::factory()->create())->saveOrFail();

    Livewire::actingAs(User::factory()->admin()->create())->test(EditCategory::class, ['record' => $historical->id])
        ->callAction('delete')->assertNotified();

    $this->assertModelExists($historical);
    $this->assertDatabaseHas('categories', ['id' => $child->id, 'parent_id' => $historical->id]);
    $this->assertDatabaseHas('course_revisions', ['id' => $revision->id, 'category_id' => $historical->id]);
});

test('a parent deleted after opening the category editor cannot leave a partial rename or orphan a branch', function (): void {
    $parent = Category::factory()->create();
    $category = Category::factory()->for($parent, 'parent')->create();
    $unavailable = Category::factory()->create();
    $unavailable->delete();

    expect(fn () => app(ManageCategories::class)->save($category, [
        'name' => 'Tên mới', 'slug' => $category->slug, 'parent_id' => $unavailable->id,
    ]))->toThrow(fn (ValidationException $error) => expect($error->errors())->toHaveKey('parent_id'));

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => $category->name, 'parent_id' => $parent->id]);
});

test('admin can delete an empty category with no courses or children', function (): void {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create(['name' => 'Empty Category']);

    Livewire::actingAs($admin)
        ->test(ListCategories::class)
        ->callTableAction('delete', $category)
        ->assertHasNoTableActionErrors();

    expect(Category::find($category->id))->toBeNull();
});

test('deleting a parent category moves children to root (parent_id becomes null)', function (): void {
    $admin = User::factory()->admin()->create();
    $parent = Category::factory()->create(['name' => 'Parent']);
    $child = Category::factory()->create(['name' => 'Child']);
    $child->parent_id = $parent->id;
    $child->save();

    Livewire::actingAs($admin)
        ->test(ListCategories::class)
        ->callTableAction('delete', $parent)
        ->assertHasNoTableActionErrors()
        ->assertDontSeeHtml('id="category-tree-'.$parent->id.'"')
        ->assertSeeHtml('id="category-tree-'.$child->id.'"');

    expect(Category::find($parent->id))->toBeNull()
        ->and($child->fresh()->parent_id)->toBeNull();
});

test('bulk delete is blocked when any selected category has courses', function (): void {
    $admin = User::factory()->admin()->create();
    $occupied = Category::factory()->create(['name' => 'Occupied']);
    $empty = Category::factory()->create(['name' => 'Empty']);
    Course::factory()->create(['category_id' => $occupied->id]);

    Livewire::actingAs($admin)
        ->withQueryParams(['view' => 'table'])
        ->test(ListCategories::class)
        ->callTableBulkAction('delete', [$occupied, $empty])
        ->assertNotified();

    expect(Category::find($occupied->id))->not->toBeNull()
        ->and(Category::find($empty->id))->not->toBeNull();
});

test('delete action on edit page blocks deletion if category has courses', function (): void {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create(['name' => 'Protected']);
    Course::factory()->create(['category_id' => $category->id]);

    Livewire::actingAs($admin)
        ->test(EditCategory::class, ['record' => $category->getRouteKey()])
        ->callAction('delete')
        ->assertNotified();

    expect(Category::find($category->id))->not->toBeNull();
});
