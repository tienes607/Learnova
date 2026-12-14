<?php

use App\Filament\Pages\AdminDashboard;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Instructors\Pages\CreateInstructor;
use App\Filament\Resources\Instructors\Pages\EditInstructor;
use App\Filament\Resources\Revenue\Pages\CreateRevenuePolicy;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

uses(DatabaseTransactions::class);

test('record pages show Vietnamese form actions and a guarded cancel link to the previous page', function (string $page, array $parameters, array $labels): void {
    $previousUrl = $page::getResource()::getUrl('index', ['page' => 2]);
    $response = $this->actingAs(User::factory()->admin()->create())
        ->from($previousUrl)
        ->get($page::getUrl($parameters))
        ->assertOk()
        ->assertSee('setUpSpaModeUnsavedDataChangesAlert')
        ->assertSeeHtml('role="alertdialog"')
        ->assertSeeTextInOrder([...$labels, 'Hủy', 'Bỏ thay đổi chưa lưu?', 'Tiếp tục chỉnh sửa', 'Bỏ thay đổi']);

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $cancel = (new DOMXPath($document))->query('//form//a[normalize-space(.)="Hủy"]')->item(0);
    expect($cancel)->toBeInstanceOf(DOMElement::class)
        ->and($cancel->getAttribute('href'))->toBe($previousUrl)
        ->and($cancel->hasAttribute('data-panel-back'))->toBeTrue()
        ->and($cancel->hasAttribute('wire:navigate.hover'))->toBeTrue();
})->with([
    'create category' => [CreateCategory::class, [], ['Tạo', 'Tạo & tạo thêm']],
    'create student' => [CreateUser::class, [], ['Tạo', 'Tạo & tạo thêm']],
    'create instructor' => [CreateInstructor::class, [], ['Tạo', 'Tạo & tạo thêm']],
    'create revenue policy' => [CreateRevenuePolicy::class, [], ['Tạo']],
    'edit category' => [EditCategory::class, fn (): array => ['record' => Category::factory()->create()], ['Lưu thay đổi']],
    'edit student' => [EditUser::class, fn (): array => ['record' => User::factory()->create()], ['Lưu thay đổi']],
    'edit instructor' => [EditInstructor::class, fn (): array => ['record' => User::factory()->instructor()->create()], ['Lưu thay đổi']],
    'edit course' => [EditCourse::class, fn (): array => ['record' => Course::factory()->create()], ['Lưu thay đổi']],
]);

test('opening a form directly gives cancel a destination in the same resource', function (string $referrer): void {
    $this->actingAs(User::factory()->admin()->create());
    $url = CreateCategory::getUrl();
    $response = $this->from($referrer === 'self' ? $url : $referrer)->get($url)->assertOk();

    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $href = (new DOMXPath($document))->evaluate('string(//form//a[normalize-space(.)="Hủy"]/@href)');
    expect($href)->toBe(CreateCategory::getResource()::getUrl('index'));
})->with(['same form' => 'self', 'external page' => 'https://example.org/']);

test('creating another category treats the fresh form as saved only after successful creation', function (): void {
    $form = Livewire::actingAs(User::factory()->admin()->create())->test(CreateCategory::class);
    $initialHash = $form->get('savedDataHash');
    expect($initialHash)->toBeString();

    $form->fillForm(['name' => 'Another category', 'slug' => 'invalid slug'])
        ->call('createAnother')
        ->assertHasFormErrors(['slug'])
        ->assertSet('savedDataHash', $initialHash)
        ->fillForm(['slug' => 'another-category'])
        ->call('createAnother')
        ->assertHasNoFormErrors()
        ->assertSet('data.name', null)
        ->assertSet('savedDataHash', $initialHash);

    $this->assertDatabaseHas('categories', ['slug' => 'another-category']);
});

test('an announcement form has a dismissal warning while it is open', function (): void {
    $page = Livewire::actingAs(User::factory()->admin()->create())
        ->test(AdminDashboard::class)
        ->assertDontSeeHtml('unsavedFormChanges.register')
        ->mountAction('createAnnouncement')
        ->assertActionMounted('createAnnouncement');

    expect($page->effects['partials']['action-modals'])
        ->toContain('unsavedFormChanges.register', 'unsavedFormChanges.ask');
});
