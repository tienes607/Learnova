# Hướng dẫn thiết kế & tự triển khai — Danh sách khóa học của tôi (Task 1.4: Instructor Course List)

Ngày soạn: **27/11/2026**.  
Trạng thái: **Tài liệu hướng dẫn tự triển khai** (chưa áp dụng code mới vào `app/` hay `resources/views/instructor/courses/index.blade.php` để bạn tự làm theo từng bước).

Tài liệu này hướng dẫn chi tiết cách biến màn hình **`Khóa học của tôi`** (`/instructor/courses`, hiện đang là trang placeholder *"Chưa có nội dung"*) thành màn hình **Danh sách khóa học của Giảng viên** hoàn chỉnh, chuẩn nghiệp vụ **Learnova MVP** và đồng bộ 100% với **Course Basic** hiện có.

---

## 1. Hiện trạng & Mục tiêu

### 1.1 Những gì dự án đang có
- **Layout & Sidebar:** `resources/views/layouts/instructor.blade.php` và `resources/views/components/navigation/sidebar.blade.php` (thanh bên đã cố định trên desktop, mục **Khóa học của tôi** trỏ tới route `instructor.courses.index`).
- **Route hiện tại (`routes/web.php`):**
  - `GET /instructor/courses` (`instructor.courses.index`) đang trỏ tạm về `PlaceholderSectionController`.
  - `create`, `store`, `edit`, `update`, `thumbnail` đang xử lý bởi `App\Http\Controllers\Instructor\CourseController`.
- **Middleware bảo vệ (`EnsureCourseInstructor`):**
  - Kiểm tra `config('course-basic.enabled') === true` (không bật → `503`).
  - Kiểm tra đăng nhập guard `web` (chưa đăng nhập → `401`).
  - Kiểm tra `role === 'instructor'`, `status === 'active'`, `! trashed()` (không đạt → `403`).
- **Dữ liệu demo có sẵn (`LearnovaDemoSeeder`):**
  - Tài khoản `minh@learnova.test` (`LearnovaDemo!2026`) đang có **3 khóa học**:
    1. *Laravel: bổ sung bài tập tối ưu truy vấn* (`published`, có `CourseSubmission` v2 đang `pending`, có 2 học viên đã mua).
    2. *Git cơ bản dành cho người mới* (`published`, miễn phí `0 ₫`, có 2 enrollment trong đó 1 grant bị `revoked`).
    3. *SQL thực hành cho lập trình viên* (`draft`, chưa có revision, `299.000 ₫` → **được phép chỉnh sửa**).
  - Tài khoản `linh@learnova.test` (`LearnovaDemo!2026`) có **1 khóa học** (*Figma...*) để test cô lập quyền sở hữu.

### 1.2 Mục tiêu màn hình `Khóa học của tôi`
1. **Hiển thị đúng phạm vi sở hữu:** Chỉ tải các khóa học thuộc giảng viên đang đăng nhập (`instructor_id = auth()->id()`), tự động loại khóa đã `soft-delete`.
2. **Thẻ thống kê nhanh (Summary Cards):** Tổng khóa học, Đang xuất bản, Bản nháp, Đang chờ duyệt — tính trên toàn bộ khóa của giảng viên (không bị sai lệch khi lọc hoặc phân trang).
3. **Tìm kiếm, lọc, sắp xếp & phân trang:**
   - Tìm theo tiêu đề (`q`), lọc trạng thái xuất bản (`status`), lọc danh mục (`category_id`), sắp xếp (`sort`).
   - Toàn bộ input đều có allowlist / validate ở server qua Form Request.
   - Phân trang (`paginate(10)->withQueryString()`) giữ nguyên bộ lọc khi chuyển trang.
4. **Phản ánh đúng nghiệp vụ Learnova MVP:**
   - Tách bạch **trạng thái xuất bản** (`courses.status`: `draft` / `published` / `unpublished`), **trạng thái bị khóa quản trị** (`blocked_at !== null`) và **trạng thái xét duyệt gần nhất** (`course_submissions.status`: `pending` / `approved` / `rejected`).
   - Đếm **bài học hoạt động** (bỏ bài và chương đã `archived_at`) và **học viên đang có quyền học** (`enrollment_grants.revoked_at IS NULL`, không cộng nhầm học viên đã bị thu hồi quyền).
   - Hiển thị tiền **VND nguyên đồng chính xác bằng xử lý chuỗi**, tuyệt đối không ép kiểu `float` (đảm bảo chuẩn cả khi giá tới 17 chữ số).
   - Hiển thị ảnh đại diện riêng tư (nếu khóa có managed thumbnail), không lỗi `403` với khóa đã xuất bản.
   - Nút **Chỉnh sửa** chỉ hiện khi thỏa `CoursePolicy::update()` — không tạo nút dẫn sang trang `403`.
5. **Hiệu năng & Trải nghiệm:**
   - Không có lỗi **N+1 query** (kể cả khi kiểm tra `can('update', $course)` trên từng dòng!).
   - Responsive mượt trên cả desktop (bảng rõ ràng) và mobile (dạng thẻ dễ chạm, touch target `≥ 44px`).
   - Tách riêng 2 trạng thái rỗng: *"Chưa có khóa học nào"* vs *"Không tìm thấy khóa học phù hợp bộ lọc"*.

### 1.3 Sơ đồ luồng xử lý

```mermaid
flowchart LR
    A["Browser: GET /instructor/courses?q=...&status=..."] --> B["Middleware: EnsureCourseInstructor"]
    B --> C["FormRequest: ListInstructorCoursesRequest"]
    C --> D["CourseController::index()"]
    D --> E["CoursePolicy::viewAny()"]
    D --> F["InstructorCourseListService"]
    F --> G["Owner-scoped Eloquent Query\n+ Eager load + withCount"]
    F --> H["Summary Stats Query"]
    D --> I["View: instructor/courses/index.blade.php"]
```

---

## 2. Những bẫy kỹ thuật & quy tắc nghiệp vụ cần tránh

| Vấn đề thường gặp | Cách làm sai (tránh) | Cách làm đúng trong hướng dẫn này |
|---|---|---|
| **Lộ dữ liệu giảng viên khác** | Lấy `Course::all()` rồi `@if ($course->instructor_id === auth()->id())` trong Blade | Luôn ràng buộc `where('instructor_id', $instructor->id)` ngay trong SQL query |
| **N+1 query từ `CoursePolicy::update()`** | Gọi `@can('update', $course)` trong vòng lặp khiến `$course->revisions()->exists()` chạy 1 SQL cho mỗi khóa draft | Dùng `withCount('revisions')` trong query và cho `CoursePolicy::update()` ưu tiên đọc `$course->revisions_count` nếu đã được tải |
| **Gộp sai trạng thái duyệt vào `courses.status`** | Kiểm tra `$course->status === 'pending'` | `courses.status` chỉ có `draft`, `published`, `unpublished`. Trạng thái `pending`/`rejected` phải lấy từ quan hệ `latestSubmission` |
| **Đếm sai học viên đang học** | Dùng `withCount('enrollments')` | Học viên bị thu hồi quyền vẫn còn dòng trong `enrollments` (MVP §9). Phải đếm `enrollments` có `grant` với `revoked_at IS NULL` |
| **Lỗi 403 ảnh thumbnail khóa `published`** | Để `CourseController::thumbnail()` kiểm tra `Gate::authorize('update', $course)` | Tách quyền `CoursePolicy::viewThumbnail()` (cho phép chủ sở hữu xem ảnh mọi trạng thái khóa chưa xóa mềm) |
| **Mất độ chính xác giá tiền lớn** | Dùng `number_format((float) $course->price)` | Tách phần nguyên từ chuỗi `decimal:2` và chèn dấu chấm phân tách bằng regex thuần |
| **Wildcard / SQL injection ở search & sort** | `->orderBy($request->sort)` hoặc `like '%'.$q.'%'` không escape | Validate `sort` theo allowlist cố định; escape `\`, `%`, `_` trong chuỗi tìm kiếm |

---

## 3. Danh sách file cần tạo & chỉnh sửa

| STT | File | Hành động | Vai trò |
|---|---|---|---|
| 1 | `app/Models/Course.php` | Chỉnh sửa | Thêm quan hệ `latestSubmission()` và hàm tĩnh `formatVnd()` định dạng tiền an toàn chuỗi |
| 2 | `app/Policies/CoursePolicy.php` | Chỉnh sửa | Thêm `viewAny()`, `viewThumbnail()` và tối ưu `update()` tránh N+1 |
| 3 | `app/Http/Requests/ListInstructorCoursesRequest.php` | Tạo mới | Validate & chuẩn hóa bộ lọc `q`, `status`, `category_id`, `sort` |
| 4 | `app/Services/InstructorCourseListService.php` | Tạo mới | Truy vấn danh sách owner-scoped, eager load, thống kê tổng quan |
| 5 | `app/Http/Controllers/Instructor/CourseController.php` | Chỉnh sửa | Thêm `index()` và đổi `thumbnail()` sang quyền `viewThumbnail` |
| 6 | `routes/web.php` | Chỉnh sửa | Đổi `instructor.courses.index` từ placeholder sang `CourseController@index` |
| 7 | `app/Http/Controllers/Instructor/PlaceholderSectionController.php` | Chỉnh sửa | Gỡ mục `'courses'` vì đã được triển khai thật |
| 8 | `resources/views/components/course/status-badge.blade.php` | Tạo mới | Blade component tái sử dụng hiển thị badge trạng thái xuất bản, bị khóa, và xét duyệt |
| 9 | `resources/views/instructor/courses/index.blade.php` | Tạo mới | Giao diện đầy đủ màn hình **Khóa học của tôi** (desktop + mobile) |
| 10 | `tests/Feature/InstructorPlaceholderSectionsTest.php` | Chỉnh sửa | Gỡ case `'courses index'` khỏi bộ test placeholder |
| 11 | `tests/Feature/InstructorCourseListTest.php` | Tạo mới | Bộ test Pest đầy đủ cho toàn bộ hành vi, bảo mật, lọc, phân trang và chống N+1 |

---

## 4. Hướng dẫn triển khai từng bước

> **Lưu ý về lệnh Artisan trong dự án này:**
> - Các lệnh tạo file (`php artisan make:...`) có thể chạy trực tiếp trên máy host để file thuộc đúng user của bạn.
> - Các lệnh cần kết nối MySQL (`php artisan test`, `php artisan migrate`, `php artisan tinker`) hãy chạy qua Docker: `docker exec learnova-app-service php artisan ...`.

---

### Bước 1: Cập nhật Model `Course`

**File:** `app/Models/Course.php`

**Giải thích:**
1. Thêm quan hệ `latestSubmission(): HasOne` sử dụng `latestOfMany('id')`:
   - Tại sao dùng `latestOfMany('id')`? Trong Laravel 12, `latestOfMany('id')` tạo subquery tìm bản ghi `course_submissions` có `id` lớn nhất cho mỗi `course_id`, hoàn toàn xác định ngay cả khi 2 submission có cùng timestamp `submitted_at`, và eager-load được bằng `->with('latestSubmission')` mà không bị N+1.
2. Thêm hàm `formatVnd(?string $amount): string`:
   - Cột `price` và `sale_price` là `DECIMAL(19,2)` nguyên đồng (cast `decimal:2` trả về dạng `'499000.00'` hoặc `'0.00'`).
   - Xử lý thuần bằng chuỗi giúp giữ chính xác tuyệt đối tới 17 chữ số (`99.999.999.999.999.999 ₫`) thay vì bị sai số IEEE-754 khi ép `float`.

**Toàn bộ nội dung file `app/Models/Course.php`:**

```php
<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'title',
        'slug',
        'short_description',
        'description',
        'objectives',
        'prerequisites',
        'level',
        'thumbnail',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'content_version' => 'integer',
            'published_at' => 'immutable_datetime',
            'blocked_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function effectivePrice(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->sale_price ?? $this->price,
        );
    }

    public static function formatVnd(?string $amount): string
    {
        if ($amount === null) {
            return '';
        }

        $integerPart = explode('.', trim($amount))[0];

        if ($integerPart === '' || $integerPart === '0') {
            return 'Miễn phí';
        }

        $formatted = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integerPart);

        return $formatted.' ₫';
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function blockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by', 'id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'published_revision_id', 'id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'course_id', 'id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'course_id', 'id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CourseRevision::class, 'course_id', 'id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class, 'course_id', 'id');
    }

    public function latestSubmission(): HasOne
    {
        return $this->hasOne(CourseSubmission::class, 'course_id', 'id')->latestOfMany('id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'course_id', 'id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'course_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'course_id', 'id');
    }
}
```

---

### Bước 2: Cập nhật `CoursePolicy`

**File:** `app/Policies/CoursePolicy.php`

**Giải thích:**
1. **`viewAny(User $user): bool`:** Xác nhận người dùng là giảng viên đang hoạt động (dùng cho `CourseController::index()`).
2. **`viewThumbnail(User $user, Course $course): Response`:**
   - Cho phép chủ sở hữu xem ảnh đại diện của **mọi khóa học thuộc về mình chưa xóa mềm** (kể cả `published` hay `unpublished`), để ảnh hiển thị đúng trên trang Danh sách khóa học.
   - Giảng viên khác truy cập vẫn nhận `404` (`Response::denyAsNotFound()`) để không tiết lộ sự tồn tại của khóa học.
3. **Tối ưu chống N+1 trong `update()`:**
   - Khi danh sách đã gọi `->withCount('revisions')`, thuộc tính `$course->revisions_count` có sẵn trong bộ nhớ → policy đọc trực tiếp thay vì phát sinh câu SQL `select exists(...)` cho từng dòng.
   - Khi gọi đơn lẻ ở `edit()` / `update()` (không có `withCount`), fallback về `$course->revisions()->exists()` như cũ — giữ nguyên 100% độ an toàn.

**Toàn bộ nội dung file `app/Policies/CoursePolicy.php`:**

```php
<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isActiveInstructor($user);
    }

    public function create(User $user): bool
    {
        return $this->isActiveInstructor($user);
    }

    public function viewThumbnail(User $user, Course $course): Response
    {
        if (! $this->isActiveInstructor($user)) {
            return Response::deny('Tài khoản không có quyền quản lý khóa học.');
        }

        if ((string) $course->instructor_id !== (string) $user->id || $course->trashed()) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function update(User $user, Course $course): Response
    {
        if (! $this->isActiveInstructor($user)) {
            return Response::deny('Tài khoản không có quyền quản lý khóa học.');
        }

        if ((string) $course->instructor_id !== (string) $user->id || $course->trashed()) {
            return Response::denyAsNotFound();
        }

        $hasRevisions = array_key_exists('revisions_count', $course->getAttributes())
            ? (int) $course->getAttribute('revisions_count') > 0
            : $course->revisions()->exists();

        if ($course->status !== 'draft'
            || $course->blocked_at !== null
            || $course->published_revision_id !== null
            || $hasRevisions) {
            return Response::deny('Khóa học nằm ngoài phạm vi sửa của Course Basic hiện tại.');
        }

        return Response::allow();
    }

    private function isActiveInstructor(User $user): bool
    {
        return $user->role === 'instructor'
            && $user->status === 'active'
            && ! $user->trashed();
    }
}
```

---

### Bước 3: Tạo Form Request `ListInstructorCoursesRequest`

Chạy lệnh tạo file:
```bash
php artisan make:request ListInstructorCoursesRequest --no-interaction
```

**File:** `app/Http/Requests/ListInstructorCoursesRequest.php`

**Giải thích:**
- Gọi `Gate::authorize('viewAny', Course::class)` trong `authorize()`.
- Validate chặt chẽ toàn bộ query string (`q`, `status`, `category_id`, `sort`) theo allowlist cố định.
- Cung cấp hàm `filters()` trả về mảng cấu trúc rõ ràng (PHPDoc array shape) để truyền sang Service và View, giúp Controller cực kỳ gọn nhẹ.

**Toàn bộ nội dung file `app/Http/Requests/ListInstructorCoursesRequest.php`:**

```php
<?php

namespace App\Http\Requests;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ListInstructorCoursesRequest extends FormRequest
{
    public const STATUSES = ['draft', 'published', 'unpublished'];

    public const SORTS = ['updated_desc', 'created_desc', 'title_asc', 'price_asc', 'price_desc'];

    public function authorize(): bool
    {
        Gate::authorize('viewAny', Course::class);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'sort' => ['nullable', 'string', Rule::in(self::SORTS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'q.max' => 'Từ khóa tìm kiếm tối đa 100 ký tự.',
            'status.in' => 'Trạng thái lọc không hợp lệ.',
            'category_id.integer' => 'Danh mục lọc không hợp lệ.',
            'category_id.exists' => 'Danh mục lọc không tồn tại.',
            'sort.in' => 'Tùy chọn sắp xếp không hợp lệ.',
        ];
    }

    /**
     * @return array{q: ?string, status: ?string, category_id: ?int, sort: string}
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'q' => isset($validated['q']) && $validated['q'] !== '' ? (string) $validated['q'] : null,
            'status' => isset($validated['status']) ? (string) $validated['status'] : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'sort' => isset($validated['sort']) ? (string) $validated['sort'] : 'updated_desc',
        ];
    }
}
```

---

### Bước 4: Tạo Service `InstructorCourseListService`

Chạy lệnh tạo file:
```bash
php artisan make:class Services/InstructorCourseListService --no-interaction
```

**File:** `app/Services/InstructorCourseListService.php`

**Giải thích từng phần quan trọng:**
1. **Owner scoping bắt buộc:** Cả `paginate()` lẫn `summary()` đều bắt đầu từ `Course::query()->where('instructor_id', $instructor->id)`.
2. **Eager loading & `withCount`:**
   - `with(['category:id,name', 'latestSubmission:course_submissions.id,course_submissions.course_id,course_submissions.status,course_submissions.reason,course_submissions.submitted_at'])` — chỉ tải đúng các cột cần hiển thị.
   - `withCount('revisions')` — phục vụ `CoursePolicy::update()` không sinh N+1.
   - `active_lessons_count` — chỉ đếm bài học chưa bị archive nằm trong chương chưa bị archive.
   - `active_enrollments_count` — chỉ đếm lượt ghi danh có `enrollment_grants.revoked_at IS NULL` (chuẩn MVP §9).
3. **Escape ký tự wildcard trong `LIKE`:**
   - Hàm `escapeLike()` chuyển `\`, `%`, `_` thành `\\`, `\%`, `\_` trước khi đưa vào `where('title', 'like', '%'.$escaped.'%')` để tìm kiếm từ khóa như `"100%"` không bị khớp nhầm toàn bộ bảng.
4. **Sắp xếp bằng `match` cố định + tie-breaker `id`:**
   - Luôn có `->orderByDesc('id')` (hoặc `->orderBy('id')`) làm tiêu chí phụ để thứ tự phân trang luôn ổn định, không bị trùng/nhảy dòng giữa các trang khi 2 khóa có cùng `updated_at` hoặc `price`.
5. **Thống kê tổng quan `summary()`:**
   - Đếm `total`, `published`, `draft`, `pending_review` trong **1 câu query SQL tổng hợp duy nhất** (dùng `SUM(CASE WHEN ...)` + `EXISTS` trên `course_submissions`) thay vì 4 câu `count()` riêng lẻ!

**Toàn bộ nội dung file `app/Services/InstructorCourseListService.php`:**

```php
<?php

namespace App\Services;

use App\Models\Course;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class InstructorCourseListService
{
    public const PER_PAGE = 10;

    /**
     * @param  array{q: ?string, status: ?string, category_id: ?int, sort: string}  $filters
     * @return LengthAwarePaginator<int, Course>
     */
    public function paginate(User $instructor, array $filters): LengthAwarePaginator
    {
        $query = Course::query()
            ->where('instructor_id', $instructor->id)
            ->with([
                'category:id,name',
                'latestSubmission:course_submissions.id,course_submissions.course_id,course_submissions.status,course_submissions.reason,course_submissions.submitted_at',
            ])
            ->withCount([
                'revisions',
                'lessons as active_lessons_count' => function (Builder $lessonQuery): void {
                    $lessonQuery
                        ->whereNull('archived_at')
                        ->whereHas('section', function (Builder $sectionQuery): void {
                            $sectionQuery->whereNull('archived_at');
                        });
                },
                'enrollments as active_enrollments_count' => function (Builder $enrollmentQuery): void {
                    $enrollmentQuery->whereHas('grant', function (Builder $grantQuery): void {
                        $grantQuery->whereNull('revoked_at');
                    });
                },
            ]);

        if ($filters['q'] !== null) {
            $escaped = $this->escapeLike($filters['q']);
            $query->where('title', 'like', '%'.$escaped.'%');
        }

        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }

        if ($filters['category_id'] !== null) {
            $query->where('category_id', $filters['category_id']);
        }

        match ($filters['sort']) {
            'created_desc' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'title_asc' => $query->orderBy('title')->orderBy('id'),
            'price_asc' => $query->orderByRaw('COALESCE(sale_price, price) ASC')->orderBy('id'),
            'price_desc' => $query->orderByRaw('COALESCE(sale_price, price) DESC')->orderByDesc('id'),
            default => $query->orderByDesc('updated_at')->orderByDesc('id'),
        };

        return $query->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * @return array{total: int, published: int, draft: int, pending_review: int}
     */
    public function summary(User $instructor): array
    {
        $row = Course::query()
            ->where('instructor_id', $instructor->id)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published")
            ->selectRaw("SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft")
            ->selectRaw(
                "SUM(CASE WHEN EXISTS (
                    SELECT 1 FROM course_submissions cs
                    WHERE cs.course_id = courses.id AND cs.status = 'pending'
                ) THEN 1 ELSE 0 END) as pending_review"
            )
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'published' => (int) ($row?->published ?? 0),
            'draft' => (int) ($row?->draft ?? 0),
            'pending_review' => (int) ($row?->pending_review ?? 0),
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
```

> **Mẹo kiểm tra nhanh:** Để ý dòng `orderByRaw('COALESCE(sale_price, price) ASC')` — sắp xếp theo **giá hiệu lực** (`effective_price`, MVP §6: lấy `sale_price` nếu có, ngược lại `price`), nên khóa `599k` giảm còn `299k` sẽ được xếp đúng theo mức `299k`!

---

### Bước 5: Cập nhật `CourseController`

**File:** `app/Http/Controllers/Instructor/CourseController.php`

**Giải thích:**
- Inject thêm `InstructorCourseListService` qua constructor property promotion.
- Thêm action `index(ListInstructorCoursesRequest $request): View` truyền `courses`, `summary`, `categories`, `filters`, `hasActiveFilters` ra view `instructor.courses.index`.
- Đổi `thumbnail()` từ `Gate::authorize('update', $course)` sang `Gate::authorize('viewThumbnail', $course)` để ảnh đại diện của khóa `published` / `unpublished` hiển thị được trên trang danh sách mà vẫn chặn hoàn toàn người khác (`404`).

**Toàn bộ nội dung file `app/Http/Controllers/Instructor/CourseController.php`:**

```php
<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListInstructorCoursesRequest;
use App\Http\Requests\SaveCourseDraftRequest;
use App\Models\Category;
use App\Models\Course;
use App\Services\CourseBasicService;
use App\Services\InstructorCourseListService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseController extends Controller
{
    public function __construct(
        private CourseBasicService $service,
        private InstructorCourseListService $listService,
    ) {}

    public function index(ListInstructorCoursesRequest $request): View
    {
        Gate::authorize('viewAny', Course::class);

        $filters = $request->filters();
        $instructor = $request->user('web');

        return view('instructor.courses.index', [
            'courses' => $this->listService->paginate($instructor, $filters),
            'summary' => $this->listService->summary($instructor),
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'filters' => $filters,
            'hasActiveFilters' => $filters['q'] !== null
                || $filters['status'] !== null
                || $filters['category_id'] !== null
                || $filters['sort'] !== 'updated_desc',
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Course::class);

        return $this->form(new Course);
    }

    public function store(SaveCourseDraftRequest $request): RedirectResponse
    {
        $course = $this->service->save(
            $request->user(),
            $request->safe()->except(['thumbnail']),
            $request->file('thumbnail'),
        );

        return redirect()->route('instructor.courses.edit', $course)
            ->with('status', 'Đã lưu bản nháp.');
    }

    public function edit(Course $course): View
    {
        Gate::authorize('update', $course);

        return $this->form($course);
    }

    public function update(SaveCourseDraftRequest $request, Course $course): RedirectResponse
    {
        $saved = $this->service->save(
            $request->user(),
            $request->safe()->except(['thumbnail']),
            $request->file('thumbnail'),
            $course,
        );

        return redirect()->route('instructor.courses.edit', $saved)
            ->with('status', 'Đã lưu bản nháp.');
    }

    public function thumbnail(Course $course): StreamedResponse
    {
        Gate::authorize('viewThumbnail', $course);
        $path = $course->thumbnail;
        abort_unless(is_string($path) && CourseBasicService::isManagedThumbnail($path), 404);
        $disk = Storage::disk((string) config('course-basic.thumbnail_disk'));
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function form(Course $course): View
    {
        return view('instructor.courses.form', [
            'course' => $course,
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
        ]);
    }
}
```

---

### Bước 6: Cập nhật `routes/web.php` và `PlaceholderSectionController`

**1. Sửa `routes/web.php`:**
- Xóa route placeholder `Route::get('courses', PlaceholderSectionController::class)->defaults('section', 'courses')->name('courses.index');`.
- Thêm `'index'` vào `Route::resource('courses', CourseController::class)->only(['index', 'create', 'store', 'edit', 'update']);`.

**Toàn bộ nhóm route `instructor` trong `routes/web.php`:**

```php
Route::prefix('instructor')->name('instructor.')
    ->middleware(EnsureCourseInstructor::class)
    ->group(function (): void {
        Route::get('dashboard', PlaceholderSectionController::class)
            ->defaults('section', 'dashboard')
            ->name('dashboard');
        Route::resource('courses', CourseController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::get('courses/{course}/thumbnail', [CourseController::class, 'thumbnail'])
            ->name('courses.thumbnail');
        Route::get('students', PlaceholderSectionController::class)
            ->defaults('section', 'students')
            ->name('students.index');
        Route::get('reviews', PlaceholderSectionController::class)
            ->defaults('section', 'reviews')
            ->name('reviews.index');
        Route::get('revenue', PlaceholderSectionController::class)
            ->defaults('section', 'revenue')
            ->name('revenue.index');
        Route::get('payouts', PlaceholderSectionController::class)
            ->defaults('section', 'payouts')
            ->name('payouts.index');
        Route::get('profile', PlaceholderSectionController::class)
            ->defaults('section', 'profile')
            ->name('profile.edit');
    });
```

**2. Dọn mục `'courses'` khỏi `app/Http/Controllers/Instructor/PlaceholderSectionController.php`:**
Xóa block `'courses' => [...]` trong hằng số `SECTIONS` của `PlaceholderSectionController` để không còn mã chết.

---

### Bước 7: Tạo Blade Component & Giao diện `index.blade.php`

#### 7.1 Tạo component `resources/views/components/course/status-badge.blade.php`

**Giải thích:**
- Tách riêng logic hiển thị badge giúp `index.blade.php` gọn, sạch, dễ tái dùng ở trang chi tiết hoặc admin sau này.
- Hiển thị rõ tối đa 3 lớp trạng thái độc lập theo nghiệp vụ MVP §7:
  1. **Trạng thái xuất bản** (`draft` / `published` / `unpublished`).
  2. **Trạng thái xét duyệt gần nhất** từ `course_submissions` (`pending` → *Chờ duyệt*, `rejected` → *Bị từ chối*, kèm `title` chứa lý do nếu bị từ chối).
  3. **Cảnh báo quản trị** nếu `blocked_at !== null` (*Đang bị khóa*).

**Toàn bộ nội dung file `resources/views/components/course/status-badge.blade.php`:**

```blade
@props([
    'course',
])

@php
    $statusMeta = match ($course->status) {
        'published' => ['label' => 'Đã xuất bản', 'classes' => 'border-emerald-200 bg-emerald-50 text-emerald-800'],
        'unpublished' => ['label' => 'Đã ẩn', 'classes' => 'border-slate-200 bg-slate-100 text-slate-700'],
        default => ['label' => 'Bản nháp', 'classes' => 'border-amber-200 bg-amber-50 text-amber-800'],
    };

    $submission = $course->latestSubmission;
    $submissionMeta = match ($submission?->status) {
        'pending' => ['label' => 'Chờ duyệt', 'classes' => 'border-brand/20 bg-tint text-brand'],
        'rejected' => ['label' => 'Bị từ chối', 'classes' => 'border-red-200 bg-red-50 text-red-700'],
        default => null,
    };
@endphp

<div {{ $attributes->class(['flex flex-wrap items-center gap-1.5']) }}>
    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $statusMeta['classes'] }}">
        {{ $statusMeta['label'] }}
    </span>

    @if ($submissionMeta !== null)
        <span
            @if ($submission?->status === 'rejected' && filled($submission->reason))
                title="{{ $submission->reason }}"
            @endif
            class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $submissionMeta['classes'] }}"
        >
            {{ $submissionMeta['label'] }}
        </span>
    @endif

    @if ($course->blocked_at !== null)
        <span
            @if (filled($course->block_reason))
                title="{{ $course->block_reason }}"
            @endif
            class="inline-flex items-center rounded-full border border-red-300 bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800"
        >
            Đang bị khóa
        </span>
    @endif
</div>
```

#### 7.2 Tạo view chính `resources/views/instructor/courses/index.blade.php`

**Giải thích:**
- Dùng đúng hệ design token Learnova hiện có (`bg-surface`, `bg-canvas`, `border-line`, `rounded-panel`, `text-ink`, `text-muted`, `bg-tint`, `text-brand`, `learnova-control`, `learnova-primary`).
- Kiểm tra `\App\Services\CourseBasicService::isManagedThumbnail($course->thumbnail)` trước khi render thẻ `<img>` trỏ tới `route('instructor.courses.thumbnail', $course)`, tránh ảnh gãy nếu dữ liệu cũ có URL ngoài hoặc chưa upload ảnh.
- Kiểm tra `@can('update', $course)` để quyết định hiện nút **Chỉnh sửa** hay nhãn *"Chưa mở sửa nhanh"* (và không gây N+1 nhờ `withCount('revisions')` ở Bước 4 + Bước 2!).
- Có cảnh báo lỗi validation nếu người dùng tự sửa query string không hợp lệ trên URL.
- Đầy đủ responsive: desktop hiển thị dạng bảng rõ cột, mobile (`< md`) hiển thị dạng thẻ dọc gọn gàng, mọi nút/link có chiều cao tối thiểu `min-h-11` (`44px`).

**Toàn bộ nội dung file `resources/views/instructor/courses/index.blade.php`:**

```blade
@extends('layouts.instructor', [
    'title' => 'Khóa học của tôi',
    'heading' => 'Khóa học của tôi',
    'activeNav' => 'courses',
])

@php
    use App\Models\Course;
    use App\Services\CourseBasicService;

    $levelLabels = [
        'beginner' => 'Cơ bản',
        'intermediate' => 'Trung cấp',
        'advanced' => 'Nâng cao',
    ];
@endphp

@section('page-actions')
    <a href="{{ route('instructor.courses.create') }}" class="learnova-primary">Tạo khóa học mới</a>
@endsection

@section('content')
    @if (session('status'))
        <p role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm text-emerald-800">
            {{ session('status') }}
        </p>
    @endif

    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-semibold">Bộ lọc tìm kiếm không hợp lệ:</p>
            <ul class="mt-1.5 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 1. Thẻ thống kê nhanh --}}
    <section aria-label="Thống kê khóa học" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-panel border border-line bg-surface p-5">
            <p class="text-xs font-semibold tracking-wider text-muted uppercase">Tổng khóa học</p>
            <p class="mt-2 font-heading text-heading-2 text-ink">{{ $summary['total'] }}</p>
        </div>
        <div class="rounded-panel border border-line bg-surface p-5">
            <p class="text-xs font-semibold tracking-wider text-muted uppercase">Đang xuất bản</p>
            <p class="mt-2 font-heading text-heading-2 text-emerald-700">{{ $summary['published'] }}</p>
        </div>
        <div class="rounded-panel border border-line bg-surface p-5">
            <p class="text-xs font-semibold tracking-wider text-muted uppercase">Bản nháp</p>
            <p class="mt-2 font-heading text-heading-2 text-amber-700">{{ $summary['draft'] }}</p>
        </div>
        <div class="rounded-panel border border-line bg-surface p-5">
            <p class="text-xs font-semibold tracking-wider text-muted uppercase">Đang chờ duyệt</p>
            <p class="mt-2 font-heading text-heading-2 text-brand">{{ $summary['pending_review'] }}</p>
        </div>
    </section>

    {{-- 2. Thanh tìm kiếm & bộ lọc --}}
    <section aria-label="Tìm kiếm và lọc khóa học" class="mt-6 rounded-panel border border-line bg-surface p-5">
        <form method="GET" action="{{ route('instructor.courses.index') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-[minmax(0,1.4fr)_repeat(3,minmax(0,1fr))_auto]">
            <div>
                <label for="filter-q" class="mb-1.5 block text-xs font-semibold text-ink">Tìm theo tên khóa học</label>
                <input
                    id="filter-q"
                    type="search"
                    name="q"
                    value="{{ old('q', $filters['q']) }}"
                    maxlength="100"
                    placeholder="Nhập tên khóa học..."
                    class="learnova-control py-2.5"
                >
            </div>

            <div>
                <label for="filter-status" class="mb-1.5 block text-xs font-semibold text-ink">Trạng thái</label>
                <select id="filter-status" name="status" class="learnova-control py-2.5">
                    <option value="">Tất cả trạng thái</option>
                    <option value="draft" @selected($filters['status'] === 'draft')>Bản nháp</option>
                    <option value="published" @selected($filters['status'] === 'published')>Đã xuất bản</option>
                    <option value="unpublished" @selected($filters['status'] === 'unpublished')>Đã ẩn</option>
                </select>
            </div>

            <div>
                <label for="filter-category" class="mb-1.5 block text-xs font-semibold text-ink">Danh mục</label>
                <select id="filter-category" name="category_id" class="learnova-control py-2.5">
                    <option value="">Tất cả danh mục</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($filters['category_id'] === $category->id)>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="filter-sort" class="mb-1.5 block text-xs font-semibold text-ink">Sắp xếp</label>
                <select id="filter-sort" name="sort" class="learnova-control py-2.5">
                    <option value="updated_desc" @selected($filters['sort'] === 'updated_desc')>Cập nhật mới nhất</option>
                    <option value="created_desc" @selected($filters['sort'] === 'created_desc')>Tạo mới nhất</option>
                    <option value="title_asc" @selected($filters['sort'] === 'title_asc')>Tên A → Z</option>
                    <option value="price_asc" @selected($filters['sort'] === 'price_asc')>Giá thấp → cao</option>
                    <option value="price_desc" @selected($filters['sort'] === 'price_desc')>Giá cao → thấp</option>
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" class="learnova-primary w-full xl:w-auto">Lọc</button>
                @if ($hasActiveFilters)
                    <a
                        href="{{ route('instructor.courses.index') }}"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        Đặt lại
                    </a>
                @endif
            </div>
        </form>
    </section>

    {{-- 3. Danh sách khóa học hoặc trạng thái rỗng --}}
    @if ($courses->isEmpty())
        <section class="mt-6 flex min-h-72 flex-col items-center justify-center rounded-panel border border-dashed border-line bg-surface px-6 py-12 text-center">
            @if ($summary['total'] === 0)
                <h2 class="font-heading text-heading-3 text-ink">Bạn chưa có khóa học nào</h2>
                <p class="mt-2 max-w-md text-sm leading-6 text-muted">
                    Bắt đầu bằng cách tạo bản nháp khóa học đầu tiên với thông tin cơ bản, danh mục và mức giá.
                </p>
                <a href="{{ route('instructor.courses.create') }}" class="learnova-primary mt-6">
                    Tạo khóa học mới
                </a>
            @else
                <h2 class="font-heading text-heading-3 text-ink">Không tìm thấy khóa học phù hợp</h2>
                <p class="mt-2 max-w-md text-sm leading-6 text-muted">
                    Thử thay đổi từ khóa hoặc xóa bộ lọc hiện tại để xem lại toàn bộ khóa học của bạn.
                </p>
                <a
                    href="{{ route('instructor.courses.index') }}"
                    class="mt-6 inline-flex min-h-11 items-center justify-center rounded-lg border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink transition-colors hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    Xóa bộ lọc
                </a>
            @endif
        </section>
    @else
        {{-- Giao diện bảng cho màn hình từ md trở lên --}}
        <section aria-label="Danh sách khóa học" class="mt-6 hidden overflow-hidden rounded-panel border border-line bg-surface md:block">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[780px] border-collapse text-left text-sm">
                    <thead class="border-b border-line bg-canvas text-xs font-semibold tracking-wider text-muted uppercase">
                        <tr>
                            <th scope="col" class="px-5 py-3.5">Khóa học</th>
                            <th scope="col" class="px-4 py-3.5">Trạng thái</th>
                            <th scope="col" class="px-4 py-3.5">Giá bán</th>
                            <th scope="col" class="px-4 py-3.5">Bài học / Học viên</th>
                            <th scope="col" class="px-4 py-3.5">Cập nhật</th>
                            <th scope="col" class="px-5 py-3.5 text-right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($courses as $course)
                            @php
                                $hasManagedThumbnail = is_string($course->thumbnail) && CourseBasicService::isManagedThumbnail($course->thumbnail);
                            @endphp
                            <tr class="transition-colors hover:bg-canvas/60">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3.5">
                                        @if ($hasManagedThumbnail)
                                            <img
                                                src="{{ route('instructor.courses.thumbnail', $course) }}"
                                                alt="Ảnh đại diện {{ $course->title }}"
                                                class="h-12 w-20 shrink-0 rounded-lg border border-line object-cover"
                                            >
                                        @else
                                            <div class="flex h-12 w-20 shrink-0 items-center justify-center rounded-lg border border-line bg-canvas text-xs font-medium text-muted" aria-hidden="true">
                                                Chưa có ảnh
                                            </div>
                                        @endif

                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-ink" title="{{ $course->title }}">
                                                {{ $course->title }}
                                            </p>
                                            <p class="mt-0.5 text-xs text-muted">
                                                {{ $course->category?->name ?? 'Chưa phân loại' }}
                                                @if ($course->level !== null && isset($levelLabels[$course->level]))
                                                    · {{ $levelLabels[$course->level] }}
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-4 align-middle">
                                    <x-course.status-badge :course="$course" />
                                </td>

                                <td class="px-4 py-4 align-middle whitespace-nowrap">
                                    @if ($course->sale_price !== null)
                                        <p class="font-semibold text-ink">{{ Course::formatVnd($course->sale_price) }}</p>
                                        <p class="text-xs text-muted line-through">{{ Course::formatVnd($course->price) }}</p>
                                    @else
                                        <p class="font-semibold text-ink">{{ Course::formatVnd($course->price) }}</p>
                                    @endif
                                </td>

                                <td class="px-4 py-4 align-middle whitespace-nowrap text-xs text-muted">
                                    <p><span class="font-semibold text-ink">{{ $course->active_lessons_count }}</span> bài học</p>
                                    <p class="mt-0.5"><span class="font-semibold text-ink">{{ $course->active_enrollments_count }}</span> học viên</p>
                                </td>

                                <td class="px-4 py-4 align-middle whitespace-nowrap text-xs text-muted">
                                    {{ $course->updated_at?->format('d/m/Y H:i') }}
                                </td>

                                <td class="px-5 py-4 text-right align-middle whitespace-nowrap">
                                    @can('update', $course)
                                        <a
                                            href="{{ route('instructor.courses.edit', $course) }}"
                                            class="inline-flex min-h-11 items-center justify-center rounded-lg border border-brand/30 bg-tint px-4 py-2 text-xs font-semibold text-brand transition-colors hover:bg-brand hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                        >
                                            Chỉnh sửa
                                        </a>
                                    @else
                                        <span
                                            class="inline-flex min-h-11 items-center text-xs text-muted"
                                            title="Khóa học đã có revision hoặc đã xuất bản/bị khóa nên nằm ngoài phạm vi sửa của Course Basic hiện tại."
                                        >
                                            Chỉ xem
                                        </span>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Giao diện thẻ dọc cho màn hình nhỏ (< md) --}}
        <section aria-label="Danh sách khóa học trên di động" class="mt-6 space-y-4 md:hidden">
            @foreach ($courses as $course)
                @php
                    $hasManagedThumbnail = is_string($course->thumbnail) && CourseBasicService::isManagedThumbnail($course->thumbnail);
                @endphp
                <article class="rounded-panel border border-line bg-surface p-4">
                    <div class="flex items-start gap-3">
                        @if ($hasManagedThumbnail)
                            <img
                                src="{{ route('instructor.courses.thumbnail', $course) }}"
                                alt="Ảnh đại diện {{ $course->title }}"
                                class="h-14 w-24 shrink-0 rounded-lg border border-line object-cover"
                            >
                        @else
                            <div class="flex h-14 w-24 shrink-0 items-center justify-center rounded-lg border border-line bg-canvas text-xs text-muted" aria-hidden="true">
                                Chưa có ảnh
                            </div>
                        @endif

                        <div class="min-w-0 flex-1">
                            <h2 class="font-semibold text-ink">{{ $course->title }}</h2>
                            <p class="mt-0.5 text-xs text-muted">
                                {{ $course->category?->name ?? 'Chưa phân loại' }}
                                @if ($course->level !== null && isset($levelLabels[$course->level]))
                                    · {{ $levelLabels[$course->level] }}
                                @endif
                            </p>
                        </div>
                    </div>

                    <x-course.status-badge :course="$course" class="mt-3" />

                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs text-muted">
                        <div>
                            <span class="text-sm font-semibold text-ink">
                                {{ Course::formatVnd($course->sale_price ?? $course->price) }}
                            </span>
                            @if ($course->sale_price !== null)
                                <span class="ml-1 line-through">{{ Course::formatVnd($course->price) }}</span>
                            @endif
                            <p class="mt-1">{{ $course->active_lessons_count }} bài học · {{ $course->active_enrollments_count }} học viên</p>
                        </div>

                        @can('update', $course)
                            <a
                                href="{{ route('instructor.courses.edit', $course) }}"
                                class="inline-flex min-h-11 items-center justify-center rounded-lg border border-brand/30 bg-tint px-4 py-2 text-xs font-semibold text-brand"
                            >
                                Chỉnh sửa
                            </a>
                        @else
                            <span class="text-xs text-muted">Chỉ xem</span>
                        @endcan
                    </div>
                </article>
            @endforeach
        </section>

        {{-- 4. Phân trang --}}
        @if ($courses->hasPages())
            <div class="mt-6">
                {{ $courses->links() }}
            </div>
        @endif
    @endif
@endsection
```

---

### Bước 8: Build lại CSS của Tailwind v4

Vì view mới sử dụng thêm các utility class Tailwind (`min-w-[780px]`, `line-through`, `divide-y`, `border-amber-200`, `bg-amber-50`, v.v.), bạn bắt buộc build lại assets:

```bash
npm run build
```

*(Hoặc chạy `npm run dev` trong lúc đang chỉnh giao diện.)*

---

## 5. Hướng dẫn viết & chạy bộ Test tự động (Pest 3)

### 5.1 Cập nhật `tests/Feature/InstructorPlaceholderSectionsTest.php`
Vì `instructor.courses.index` giờ đã là màn hình thật chứ không còn là placeholder, hãy **xóa dòng `'courses index'`** khỏi dataset `->with([...])` và xóa đoạn `if ($routeName === 'instructor.courses.index') { ... }` trong `tests/Feature/InstructorPlaceholderSectionsTest.php`.

### 5.2 Tạo mới `tests/Feature/InstructorCourseListTest.php`

Chạy lệnh tạo file:
```bash
php artisan make:test --pest InstructorCourseListTest --no-interaction
```

**Giải thích các nhóm test sẽ viết:**
1. **Cô lập quyền sở hữu (Ownership & Soft-delete):** Chỉ hiện khóa của chính giảng viên, tuyệt đối không lộ khóa người khác hoặc khóa đã `soft-delete`.
2. **Thống kê & Hiển thị nghiệp vụ:**
   - Đếm đúng `active_enrollments_count` (không đếm grant đã bị `revoked`).
   - Đếm đúng `active_lessons_count` (không đếm lesson/section đã `archived_at`).
   - Hiển thị đúng badge `Đã xuất bản`, `Bản nháp`, `Chờ duyệt`, `Bị từ chối`, `Đang bị khóa`.
   - Hiển thị đúng tiền VND (bao gồm miễn phí, giá giảm, và số nguyên 17 chữ số không mất độ chính xác).
   - Nút **Chỉnh sửa** chỉ xuất hiện với khóa `draft` chưa có revision / chưa bị khóa.
3. **Tìm kiếm, lọc, sắp xếp & phân trang:**
   - Tìm `q` kể cả chứa ký tự wildcard `%` và kiểm tra escape XSS khi tiêu đề có `<script>`.
   - Lọc theo `status`, `category_id`, sắp xếp theo `sort` (`price_asc`, `title_asc`, ...).
   - Phân trang giữ lại query string (`withQueryString()`).
4. **Validation bộ lọc:** Truyền `status` / `sort` / `category_id` rác bị từ chối và trả về lỗi validation.
5. **Trạng thái rỗng:** Phân biệt giữa chưa có khóa nào vs lọc không có kết quả.
6. **Thumbnail trên danh sách:** Chủ sở hữu xem được ảnh của khóa `published` (`200`), giảng viên khác bị `404`.
7. **Authorization & Feature Flag:** `enabled = false` → `503`, guest → `401`, student/admin/locked instructor → `403`.
8. **Chống N+1 query:** So sánh số lượng SQL queries giữa 2 khóa và 6 khóa — số query phải **bằng nhau hoàn toàn**!

**Toàn bộ nội dung file `tests/Feature/InstructorCourseListTest.php`:**

```php
<?php

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\CourseSubmission;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true, 'course-basic.thumbnail_disk' => 'local']);
});

test('course list enforces feature flag authentication and active instructor access', function (): void {
    config(['course-basic.enabled' => false]);
    $this->get(route('instructor.courses.index'))->assertServiceUnavailable();

    config(['course-basic.enabled' => true]);
    $this->get(route('instructor.courses.index'))->assertUnauthorized();

    $student = User::factory()->create();
    $this->actingAs($student)->get(route('instructor.courses.index'))->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('instructor.courses.index'))->assertForbidden();

    $lockedInstructor = User::factory()->instructor()->locked()->create();
    $this->actingAs($lockedInstructor)->get(route('instructor.courses.index'))->assertForbidden();
});

test('instructor only sees their own non-deleted courses with correct edit link permissions', function (): void {
    $instructor = User::factory()->instructor()->create();
    $otherInstructor = User::factory()->instructor()->create();
    $admin = User::factory()->admin()->create();

    $editableDraft = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa nháp có thể sửa',
        'price' => '99999999999999999',
        'sale_price' => '99999999999999998',
    ]);

    $publishedCourse = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa đã xuất bản của tôi',
        'price' => '0',
    ]);
    $revision = CourseRevision::factory()->for($publishedCourse)->create();
    $publishedCourse->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    $blockedDraft = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa nháp bị khóa',
    ]);
    $blockedDraft->forceFill([
        'blocked_at' => now(),
        'blocked_by' => $admin->id,
        'block_reason' => 'Vi phạm bản quyền nội dung.',
    ])->saveOrFail();

    $deletedCourse = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa đã xóa mềm',
    ]);
    $deletedCourse->delete();

    Course::factory()->for($otherInstructor, 'instructor')->create([
        'title' => 'Khóa bí mật của giảng viên khác',
    ]);

    $response = $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('Khóa nháp có thể sửa')
        ->assertSee('Khóa đã xuất bản của tôi')
        ->assertSee('Khóa nháp bị khóa')
        ->assertSee('Đang bị khóa')
        ->assertSee('Miễn phí')
        ->assertSee('99.999.999.999.999.998 ₫')
        ->assertSee('99.999.999.999.999.999 ₫')
        ->assertSee(route('instructor.courses.edit', $editableDraft))
        ->assertDontSee(route('instructor.courses.edit', $publishedCourse))
        ->assertDontSee(route('instructor.courses.edit', $blockedDraft))
        ->assertDontSee('Khóa đã xóa mềm')
        ->assertDontSee('Khóa bí mật của giảng viên khác');

    expect($response->viewData('summary'))->toBe([
        'total' => 3,
        'published' => 1,
        'draft' => 2,
        'pending_review' => 0,
    ]);
});

test('course list counts only active lessons active grants and displays latest submission badge', function (): void {
    $instructor = User::factory()->instructor()->create();
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa học có thống kê chuẩn',
    ]);

    $activeSection = Section::factory()->for($course)->create(['order_index' => 1]);
    Lesson::factory()->for($activeSection)->create(['order_index' => 1]);
    Lesson::factory()->for($activeSection)->create(['order_index' => 2, 'archived_at' => now()]);

    $archivedSection = Section::factory()->for($course)->create(['order_index' => 2, 'archived_at' => now()]);
    Lesson::factory()->for($archivedSection)->create(['order_index' => 1]);

    $revision = CourseRevision::factory()->for($course)->create(['version_no' => 1]);
    $course->forceFill([
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    $pendingRevision = CourseRevision::factory()->for($course)->create(['version_no' => 2, 'source_edit_version' => 2]);
    $submission = new CourseSubmission;
    $submission->forceFill([
        'course_id' => $course->id,
        'revision_id' => $pendingRevision->id,
        'submitted_by' => $instructor->id,
        'status' => 'pending',
        'submitted_at' => now(),
    ])->saveOrFail();

    // 1 học viên có grant hợp lệ
    $activeLearner = User::factory()->create();
    $activeEnrollment = new Enrollment;
    $activeEnrollment->forceFill([
        'user_id' => $activeLearner->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ])->saveOrFail();

    $activeGrant = new EnrollmentGrant;
    $activeGrant->forceFill([
        'enrollment_id' => $activeEnrollment->id,
        'payment_id' => null,
        'source' => 'free',
        'source_key' => 'test-active-grant-'.$activeEnrollment->id,
        'granted_at' => now(),
        'granted_revision_id' => $revision->id,
    ])->saveOrFail();

    // 1 học viên có grant đã bị thu hồi (revoked) -> không được tính vào active_enrollments_count
    $revokedLearner = User::factory()->create();
    $revokedEnrollment = new Enrollment;
    $revokedEnrollment->forceFill([
        'user_id' => $revokedLearner->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ])->saveOrFail();

    $revokedGrant = new EnrollmentGrant;
    $revokedGrant->forceFill([
        'enrollment_id' => $revokedEnrollment->id,
        'payment_id' => null,
        'source' => 'free',
        'source_key' => 'test-revoked-grant-'.$revokedEnrollment->id,
        'granted_at' => now(),
        'granted_revision_id' => $revision->id,
        'revoked_at' => now(),
        'revoked_by' => $admin->id,
        'revocation_reason' => 'Thu hồi quyền để kiểm thử.',
    ])->saveOrFail();

    $response = $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('Đã xuất bản')
        ->assertSee('Chờ duyệt');

    $listedCourse = $response->viewData('courses')->first();
    expect($listedCourse->active_lessons_count)->toBe(1);
    expect($listedCourse->active_enrollments_count)->toBe(1);
    expect($response->viewData('summary')['pending_review'])->toBe(1);
});

test('search filters sort pagination and wildcard escaping work cleanly', function (): void {
    $instructor = User::factory()->instructor()->create();
    $webCategory = Category::factory()->create(['name' => 'Lập trình Web']);
    $designCategory = Category::factory()->create(['name' => 'Thiết kế']);

    Course::factory()->for($instructor, 'instructor')->for($webCategory)->create([
        'title' => 'Giảm 50% Laravel <script>alert(1)</script>',
        'price' => '500000',
        'sale_price' => '250000',
    ]);
    Course::factory()->for($instructor, 'instructor')->for($designCategory)->create([
        'title' => 'Thiết kế Figma cơ bản',
        'price' => '300000',
        'sale_price' => null,
    ]);

    // Tìm với ký tự % thật sự không được khớp nhầm sang khóa không chứa dấu %
    $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['q' => '50%']))
        ->assertOk()
        ->assertSee('Giảm 50% Laravel <script>alert(1)</script>')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('Thiết kế Figma cơ bản');

    // Lọc theo danh mục
    $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['category_id' => $designCategory->id]))
        ->assertOk()
        ->assertSee('Thiết kế Figma cơ bản')
        ->assertDontSee('Giảm 50% Laravel');

    // Sắp xếp theo giá hiệu lực tăng dần (250k đứng trước 300k)
    $response = $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['sort' => 'price_asc']))
        ->assertOk();

    $titles = $response->viewData('courses')->pluck('title')->all();
    expect($titles)->toBe([
        'Giảm 50% Laravel <script>alert(1)</script>',
        'Thiết kế Figma cơ bản',
    ]);
});

test('course list paginates and preserves active filter query parameters', function (): void {
    $instructor = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    Course::factory()->count(12)->for($instructor, 'instructor')->for($category)->create([
        'title' => 'Khóa học phân trang',
    ]);

    $response = $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['status' => 'draft', 'page' => 2]))
        ->assertOk();

    $paginator = $response->viewData('courses');
    expect($paginator->count())->toBe(2);
    expect($paginator->total())->toBe(12);
    expect($paginator->previousPageUrl())->toContain('status=draft');
});

test('invalid filter query parameters are rejected by validation', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->from(route('instructor.courses.index'))
        ->get(route('instructor.courses.index', [
            'status' => 'hacked',
            'sort' => 'DROP TABLE courses',
            'category_id' => 999999999,
        ]))
        ->assertRedirect(route('instructor.courses.index'))
        ->assertSessionHasErrors(['status', 'sort', 'category_id']);
});

test('empty states distinguish between no courses at all and no filter matches', function (): void {
    $instructor = User::factory()->instructor()->create();

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index'))
        ->assertOk()
        ->assertSee('Bạn chưa có khóa học nào')
        ->assertSee(route('instructor.courses.create'));

    Course::factory()->for($instructor, 'instructor')->create([
        'title' => 'Khóa học Laravel',
    ]);

    $this->actingAs($instructor)
        ->get(route('instructor.courses.index', ['q' => 'không tồn tại']))
        ->assertOk()
        ->assertSee('Không tìm thấy khóa học phù hợp')
        ->assertSee('Xóa bộ lọc');
});

test('owner can load private thumbnail of a published course while another instructor gets 404', function (): void {
    Storage::fake('local');
    $instructor = User::factory()->instructor()->create();
    $otherInstructor = User::factory()->instructor()->create();

    $course = Course::factory()->for($instructor, 'instructor')->create();
    $path = Storage::disk('local')->putFile('course-thumbnails/'.$instructor->id, UploadedFile::fake()->image('cover.png'));
    $revision = CourseRevision::factory()->for($course)->create();
    $course->forceFill([
        'thumbnail' => $path,
        'status' => 'published',
        'published_revision_id' => $revision->id,
        'published_at' => now(),
    ])->saveOrFail();

    $this->actingAs($instructor)
        ->get(route('instructor.courses.thumbnail', $course))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    $this->actingAs($otherInstructor)
        ->get(route('instructor.courses.thumbnail', $course))
        ->assertNotFound();
});

test('course list executes a constant number of queries without n plus one', function (): void {
    $instructor = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    Course::factory()->count(2)->for($instructor, 'instructor')->for($category)->create();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($instructor)->get(route('instructor.courses.index'))->assertOk();
    $queriesForTwo = count(DB::getQueryLog());

    Course::factory()->count(4)->for($instructor, 'instructor')->for($category)->create();

    DB::flushQueryLog();
    $this->actingAs($instructor)->get(route('instructor.courses.index'))->assertOk();
    $queriesForSix = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesForSix)->toBe($queriesForTwo);
});
```

---

## 6. Lệnh kiểm chứng & Checklist nghiệm thu

### 6.1 Chạy kiểm thử & format code
Sau khi hoàn thành các bước trên, chạy lần lượt các lệnh sau:

```bash
# 1. Build CSS/JS
npm run build

# 2. Format PHP theo chuẩn dự án
vendor/bin/pint --dirty --format agent

# 3. Chạy nhóm test vừa tạo & liên quan
docker exec learnova-app-service php artisan test --compact \
  tests/Feature/InstructorCourseListTest.php \
  tests/Feature/InstructorPlaceholderSectionsTest.php \
  tests/Feature/CourseBasicTest.php \
  tests/Feature/InstructorShellTest.php

# 4. Chạy toàn bộ test suite trước khi commit
docker exec learnova-app-service php artisan test --compact
```

### 6.2 Tự kiểm tra trên trình duyệt (`http://localhost:8080/instructor/courses`)
1. Đăng nhập **`minh@learnova.test`** (`LearnovaDemo!2026`):
   - Thấy đúng **3 khóa học** (không thấy khóa *Figma* của `linh@learnova.test`).
   - Thẻ thống kê hiển thị: Tổng `3`, Đang xuất bản `2`, Bản nháp `1`, Đang chờ duyệt `1`.
   - Khóa *Laravel...* hiện đồng thời 2 badge **`Đã xuất bản`** + **`Chờ duyệt`**, cột thao tác hiện **`Chỉ xem`**.
   - Khóa *Git cơ bản...* hiện **`Miễn phí`**, số học viên là **`1`** (đã loại trừ 1 grant bị thu hồi trong dữ liệu demo!).
   - Khóa *SQL thực hành...* hiện **`Bản nháp`**, giá **`299.000 ₫`**, và có nút **`Chỉnh sửa`** dẫn đúng tới `/instructor/courses/4/edit`.
2. Nhấn **Tạo khóa học mới**, upload 1 ảnh đại diện JPG/PNG/WebP (≤ 512 KiB), bấm **Lưu bản nháp**, sau đó nhấn lại **Khóa học của tôi** ở thanh bên:
   - Khóa vừa tạo xuất hiện đầu danh sách kèm ảnh đại diện hiển thị bình thường.
3. Thử tìm kiếm tên khóa, lọc theo trạng thái `Bản nháp`, đổi sắp xếp `Giá thấp → cao`, bấm **Đặt lại**.
4. Thu nhỏ cửa sổ trình duyệt xuống kích thước mobile (~390px) để kiểm tra giao diện chuyển sang thẻ dọc không tràn ngang, thanh bên đóng/mở được bằng nút menu.
5. Đăng xuất và đăng nhập **`linh@learnova.test`** → chỉ thấy 1 khóa *Figma*, không thấy khóa nào của Minh.
