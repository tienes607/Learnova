# Learnova — Hướng dẫn thực hành Models & Relationships

Ngày khảo sát: 18/11/2026. **Đây là tài liệu code đề xuất để tự thực hành; không phải chứng nhận code đã triển khai.** Chỉ tài liệu này được ghi trong lượt xây dựng hướng dẫn. Đọc từng bài, tự gõ code, chạy kiểm tra và gửi kết quả review trước khi qua bài sau. Việc có đủ 22 file code ở đây không có nghĩa phải chép toàn bộ một lần.

Nguồn: [Nghiệp vụ chính thức](../NGHIEP_VU_LEARNOVA_MVP.md), toàn bộ `database/migrations`, [kế hoạch trước](models-relationships-plan.md). Không lấy nghiệp vụ từ diagram. Không chỉnh tài liệu nghiệp vụ hoặc kế hoạch cũ. Phụ lục cuối giữ nguyên phần khai báo schema của 27 migration để đọc các CHECK/index đầy đủ, không phải script để chạy.

## 1. Khảo sát, trạng thái và cách dùng sách thực hành

- Laravel installed **12.69.1**; PHP CLI **8.5.12**, composer yêu cầu `^8.2`. Cấu trúc `bootstrap/app.php` của Laravel mới. Pest 3 theo composer và bộ test hiện hữu; không giả định Laravel 11 chỉ từ tên nhiệm vụ.
- 27 migration, 24 bảng ứng dụng, 322 cột sau hợp nhất; 22 domain model. Hai bảng hạ tầng là `password_reset_tokens`, `sessions`. Bảng `migrations` do framework quản lý, không thuộc 24 bảng này.
- Chỉ `app/Models/Category.php` hiện hữu: extends Model, thân class rỗng; không fillable/casts/traits/relations/scopes/mutators. 21 model còn lại chưa tồn tại.
- `CategoryFactory.php` hiện hữu nhưng definition rỗng. `composer.json` chỉ autoload `App\` và autoload-dev `Tests\`, **chưa có `Database\Factories\`**. Không thêm mapping trùng; không chỉnh Composer trong nhiệm vụ này.
- `config/auth.php` guards/providers/brokers rỗng: User model không đủ để đăng nhập. Session file hiện dùng được mà không cần Session model.
- Test hiện tại dùng query builder. `MvpDatabaseIntegrityTest` dùng DatabaseTransactions; `CategorySchemaTest` dùng LazilyRefreshDatabase, có thể reset schema nên không chạy theo hướng dẫn này.
- Skill áp dụng: **laravel-best-practices** (eloquent, security, migrations, architecture); **testing-best-practices** (isolation, assertions, test-data); **tutor** (thực hành từng bước), **ponytail** (giới hạn phạm vi). Yêu cầu rõ của bạn về tài liệu và code đầy đủ được ưu tiên so với mặc định tutor chỉ đưa gợi ý. Không cài skill/package. infer-conventions, UI/Volt/Flux không cần cho phần này.
- Boost search-docs không có trong tools được expose. API được đối chiếu framework installed: HasRelationships, HasAttributes, HasTimestamps, SoftDeletes. `.ai/rules` chưa có. Không truy vấn database vận hành để suy schema; bằng chứng là migration trong repository.

### Cách chia nhóm mới

Tên G0–G4 bên dưới theo yêu cầu mới, không cùng nghĩa số nhóm G0–G10 của kế hoạch cũ. Bước chuẩn bị autoload được gọi là **P0** để tránh nhầm G0 Category.

| Nhóm | Thứ tự bài | Vì sao |
| --- | --- | --- |
| P0 | Kiểm môi trường, autoload, DB test | Không sửa môi trường âm thầm; ngăn test chạy nhầm database |
| G0 | Category | Không phụ thuộc model khác để học parent/children; root nullable |
| G1 | User → RevenuePolicy | User không FK; Policy chỉ cần Admin, học decimal và created_at-only |
| G2 | Course → CourseRevision → Section → Lesson → LessonAsset → CourseSubmission → Enrollment → EnrollmentGrant → LessonProgress → Review → ReviewReport | Đi từ nội dung tới quyền free và tương tác; quan hệ paid ở Grant kiểm sau G3 |
| G3 | Order → Payment → PaymentNotification → RevenueAllocation | Tách snapshot/attempt/winner/inbox/recognition; không cấp quyền từ model events |
| G4 | FinancialAdjustment → Payout → PayoutItem → AuditLog | Điều chỉnh tiền, partial payout và audit phụ thuộc nhiều domain |

Các file hoàn chỉnh chứa inverse tới model học sau. PHP không cần class đích tồn tại cho tới lúc gọi method đó. Ở mỗi bài chỉ gọi quan hệ tới model đã có; tới cuối quay lại kiểm inverse còn lại. Không eager-load toàn graph khi class đích chưa viết. Không gọi mọi relations theo vòng lặp recursive vì có vòng Course↔Revision, Order↔Payment.

### Sổ trạng thái cần đọc trước code

| ID | Phân loại | Kết luận/đề xuất |
| --- | --- | --- |
| D01 | CONFIRMED | Một role `users.role`, một course/order; không Role model/pivot hay OrderItem |
| D02 | CONFIRMED | Quyền theo grant trọn đời, revoke/restore cùng grant; free không order/payment giả |
| D03 | CONFIRMED | Public snapshot qua approval; học revision hiện hành, giữ revision mua/cấp trong lịch sử |
| D04 | CONFIRMED | 30 phút deadline; 7 ngày chờ; 70/30 global; half-up phần Instructor, Platform nhận dư |
| D05 | CONFIRMED | OD-04B: late success phải đối soát; không model observer tự grant/allocation |
| D06 | CONFIRMED | RESTRICT cho lịch sử; sessions.user_id là ngoại lệ CASCADE xóa vật lý |
| T01 | TECHNICAL_ISSUE / OPEN cách triển khai | Thiếu factory autoload. Đề xuất mapping autoload-dev nếu chỉ dùng factory cho test; chưa sửa |
| T02 | TECHNICAL_ISSUE / OPEN cách triển khai | Review SoftDeletes mặc định không đồng bộ status. Xem ba phương án bên dưới; không tự chọn code lifecycle |
| T03 | TECHNICAL_ISSUE | Auth trống; config authentication ngoài phạm vi model; chưa được đổi |
| T04 | OPEN kỹ thuật | Enum backed có thể thêm sau, nhưng hiện dùng strings đúng CHECK để không phụ thuộc file enum chưa tồn tại; không thêm trạng thái |
| T05 | TECHNICAL_ISSUE | guarded/UPDATED_AT=null không bảo đảm append-only hoặc authorization; cần service/Policy và kiểm soát write paths sau |
| B01 | OPEN nghiệp vụ §17 | TTL session/reset/signed URL; giới hạn merchant/payload/chữ ký; chuẩn chứng từ/reference |
| B02 | OPEN nghiệp vụ §17 | Giới hạn cây danh mục; preflight khóa học; bàn giao Admin; nghĩa vụ tài chính khi đổi role; xử lý sai lệch payout ngoài hệ thống |

OD-01–13 đều APPROVED; các B01/B02 không mở lại quyết định đã chốt. Giới hạn độ sâu cây chưa rõ không cho phép tự đặt max=3. Database chỉ ngăn self-parent, service vẫn phải ngăn chu trình nhiều node.

### Review: ba lựa chọn giữ nguyên trạng thái OPEN

Migration `2026_11_17_120013_create_reviews_table.php:28`:

```sql
CHECK ((status = 'deleted' AND deleted_at IS NOT NULL)
    OR (status <> 'deleted' AND deleted_at IS NULL))
```

`status` chỉ published/hidden/deleted. SoftDeletes::runSoftDelete chỉ ghi deleted_at/updated_at; gán status trong deleting event nhưng không đưa vào cùng UPDATE chưa giải quyết vấn đề. Hai UPDATE trong một transaction cũng không đủ vì CHECK được kiểm mỗi câu.

| Phương án | Ưu | Nhược/điều kiện |
| --- | --- | --- |
| SoftDeletes + đồng bộ status | Giữ schema, có deleted_at và read scope Eloquent | Cần một UPDATE cho cặp trạng thái; kiểm delete/restore/bulk/forceDelete; audit trong transaction. Khuyến nghị, chưa phê duyệt |
| Chỉ status | Một nguồn trạng thái | Với schema này vẫn phải ghi deleted_at, nếu bỏ hoàn toàn phải sửa schema; tự viết scope/lịch sử, không dùng SoftDeletes chuẩn |
| Đổi CHECK/ý nghĩa trạng thái | Có thể giữ moderation published/hidden độc lập deleted_at | Cần duyệt thiết kế và chuyển đổi dữ liệu; chỉ nới CHECK tạo mâu thuẫn, không tự làm |

Nghiệp vụ §12 yêu cầu xóa mềm/ẩn không tính rating và owner sửa không gỡ hidden. §15 giữ lịch sử. Chưa có quyết định cụ thể về restore review: không tự đưa hidden thành published. Bài Review cung cấp đầy đủ class **cho mapping/đọc/sửa rating có kiểm quyền ở tầng gọi**, không cung cấp lifecycle delete/restore đang OPEN; không sử dụng class đó như implementation moderation hoàn chỉnh.

## 2. Model, migration và Eloquent: hiểu trước khi gõ

Migration mô tả cấu trúc và ràng buộc MySQL: Category có name, slug unique, parent_id nullable FK. Model là lớp PHP đại diện bản ghi và khai báo cách truy xuất/cast. Eloquent là ORM chuyển thao tác đối tượng sang SQL có parameter binding. Viết parent() không tạo FK trong database; bỏ parent() cũng không xóa FK đã có.

Trong MVC, Controller/Livewire nhận thao tác và gọi xử lý; FormRequest/validation kiểm input, Policy kiểm quyền; service giữ quy trình nhiều bảng/transaction; model cung cấp persistence và quan hệ. Không gắn xác minh gateway/chuyển tiền vào saved observer. View không nên tự query nhiều lần trong foreach.

Một đối tượng Category có thể chưa lưu (`exists=false`); new Category không INSERT. create()/save() mới ghi database. Collection là tập đối tượng; Builder là câu truy vấn chưa thực thi. find() có thể null; findOrFail() ném ModelNotFoundException khi ID không có. Lấy được model không đồng nghĩa có quyền xem.

### Giải phẫu thành phần — các dòng dưới là minh họa, không file cần chép

| Dòng/cấu trúc | Giải thích và lúc dùng |
| --- | --- |
| `namespace App\Models;` | Danh tính lớp; App được Composer ánh xạ app/. Đặt file đúng tên/phân biệt hoa thường |
| `use Illuminate\Database\Eloquent\Model;` | Import tên Model, không tạo đối tượng hoặc query |
| `class Category extends Model` | Kế thừa query/save/casts; User extends Authenticatable để có contract auth |
| `protected $table = 'lesson_progress';` | Chỉ định bảng đặc biệt; Category suy ra categories nên không khai báo thừa |
| `protected $primaryKey = 'id';` | Đây là mặc định cho 22 model; không cần chép. Không dùng array primaryKey cho FK ghép |
| `protected $fillable = ['name', 'slug', 'description'];` | Allowlist cho fill/create/update mảng; parent_id gán qua associate từ code tin cậy |
| `protected $guarded = ['*'];` | Chặn mass assignment tất cả cột ở model tiền/quyền; gán thuộc tính trực tiếp vẫn được, không là Policy |
| `protected function casts(): array` | Laravel 12 gọi để biết cách chuyển thuộc tính; thay cho khai báo $casts property, không khai báo cả hai với giá trị mâu thuẫn |
| `'amount' => 'decimal:2'` | Đọc ra string như '5.00', không float; NULL giữ NULL |
| `'created_at' => 'immutable_datetime'` | CarbonImmutable; addDay trả đối tượng mới, không mutate đối tượng cũ |
| `'content_snapshot' => 'array'` | Chuyển JSON↔array; không validate cấu trúc snapshot hoặc tạo relationship |
| `'destination_snapshot' => 'encrypted:array'` | JSON mã hóa trong TEXT; cần APP_KEY hợp lệ; không where theo nội dung ciphertext |
| `protected $hidden = ['password', 'remember_token'];` | Loại khỏi toArray/toJson, không mã hóa và không chặn PHP đọc thuộc tính |
| `public $timestamps = false;` | Chỉ dùng nếu bảng không có cả hai timestamp; KHÔNG dùng cho bảng còn created_at |
| `public const UPDATED_AT = null;` | Vẫn tự ghi created_at, không query cột updated_at không tồn tại |
| `protected $dateFormat = 'Y-m-d H:i:s.u';` | Giữ 6 chữ số microseconds đúng DATETIME(6); không tự đặt timezone |
| `use HasFactory;` trong class | Trait cung cấp factory(); cần import Factories\HasFactory và class factory thật. Hiện không thêm trong code chính vì chưa có factory hoàn chỉnh/autoload; xem P0 |
| `use SoftDeletes;` trong class | Scope mặc định where deleted_at IS NULL và methods xóa mềm. Chỉ users/courses/reviews có cột này; Review cần gate riêng |
| `return $this->belongsTo(User::class, 'created_by', 'id');` | FK nằm trên model hiện tại; truyền tên vì creator() mặc định suy creator_id sai |
| `return $this->hasMany(Lesson::class, 'section_id', 'id');` | FK nằm lessons; local id là khóa Section; trả relation builder |

Code mẫu scope trong Category bên dưới: scopeRoots nhận Builder và trả Builder với whereNull(parent_id); gọi Category::roots(), Laravel bỏ tiền tố scope. Đây là bộ lọc tùy chọn, không global scope nên query lịch sử không bị che ngầm.

User.email() là mutator Attribute::make(set: ...): trim bỏ khoảng trắng hai đầu; mb_strtolower chuyển chữ thường trước lưu. Query where('email', $input) không đi qua mutator, nên login/validation vẫn chuẩn hóa input. Course.effectivePrice() là accessor chỉ đọc: sale_price không NULL thì lấy sale, nếu không lấy price; decimal cast giữ string. Chỉ gọi trên model đã load giá đầy đủ, không select chỉ id rồi đọc accessor. Không thêm $appends để mọi serialization tự tính/lộ giá draft.

### Relationship và truy vấn SQL

`$category->children` thực thi/lấy cache Collection. `$category->children()` trả HasMany builder để thêm where/orderBy/count/create; không phải Collection. parent là object hoặc null; children là collection có thể rỗng. Sau ghi relation, dùng refresh()/load() để tránh cache cũ.

belongsTo mặc định suy FK từ tên method; hasMany/hasOne suy từ tên class cha. Tài liệu truyền FK tường minh để creator/reviewer/buyer/learner không suy sai. BelongsTo truy vấn parent.id = child.FK; hasMany truy vấn child.FK = parent.id. hasOne chỉ là hình thức đọc một record; UNIQUE database mới chặn record thứ hai.

with(['parent','children']) thường dùng một SELECT chính + một SELECT cho mỗi relation cần load, theo WHERE IN. Không tự JOIN. SoftDeletes có thể làm relation User/Course trả null dù FK hợp lệ; lịch sử được authorize có thể dùng relation()->withTrashed(). Không withDefault cho grant/payment để che thiếu quyền.

Nhiều-nhiều User↔Course qua enrollments và Payout↔Allocation qua payout_items có dữ liệu/lifecycle riêng, nên model Enrollment/PayoutItem extends Model, không custom Pivot. Không có polymorphic: AuditLog dùng FK typed. Không thêm Role/Favorite/Certificate/Refund/InstructorApplication/OrderItem model.

## 3. Chuẩn bị thực hành và lệnh

### Chạy terminal ở đâu?

Mở terminal tại thư mục gốc Learnova, nơi có file `artisan` và `composer.json`. Nếu terminal đang ở thư mục khác, chạy:

```bash
cd /home/tungnguyen/Documents/hk1-Nam4/chuyen_de_tong_hop/code/Learnova-main
```

`cd` chuyển thư mục làm việc; đường dẫn trên là repository đã khảo sát. Các lệnh tạo file nằm ngay trước code của từng bài và từng file test bên dưới. **Chỉ chạy lệnh của bài đang học**, không tạo toàn bộ model cùng lúc. Lệnh được ghi trong tài liệu để bạn tự chạy; Agent chưa chạy các lệnh tạo file.

Với Neovim, `nvim đường/dẫn/file.php` mở file. Nhấn `i` để nhập/chỉnh sửa, `Esc` để trở lại Normal mode, gõ `:w` rồi Enter để lưu, hoặc `:wq` để lưu và thoát. File có sẵn thì mở sửa; không dùng `--force` để ghi đè. File mới do Artisan tạo là khung: thay nội dung bằng **toàn bộ code của đúng bài**, không dán thêm một class trùng xuống cuối file.

**Chưa chạy các lệnh ghi dưới đây trong lượt tạo tài liệu.** Sau khi bạn cho phép thực hành, kiểm database test đã có schema và credentials dùng DB riêng. phpunit.xml force MySQL/learnova_test; không rely vào đó nếu app có cached config trỏ live. Thiếu schema thì dừng báo, không chạy fresh/reset. Tinker mặc định theo config ứng dụng, không tự là database test.

P0 factory OPEN: đề xuất thêm `"Database\\Factories\\": "database/factories/"` vào autoload-dev.psr-4 cạnh Tests nếu chỉ dùng factory cho test; không phải Laravel tự thêm cho repo này. Chưa sửa. `composer dump-autoload --no-scripts` chỉ sau duyệt sẽ dựng autoload, bỏ scripts; không install/update package. Bài dưới dùng fixture Eloquent trong test để không buộc giải quyết factory trước học relations; đây là dữ liệu test tường minh, không factory/seed production. CategoryFactory rỗng hiện tại không tái dùng được. Sau khi duyệt factory, chuyển setup test vào factory có states thích hợp, giữ assertions.

| Lệnh bạn chạy khi tới bước | Mục đích/thành công |
| --- | --- |
| `php artisan make:model User --no-interaction` | Tạo model chưa tồn tại bằng Artisan, không -m/-a nên không migration. Thay User bằng tên bài; Category đã có nên chỉ edit, không --force |
| `php -l app/Models/Category.php` | PHP kiểm cú pháp file, không chạy ứng dụng; không chứng minh FK/query đúng |
| `php artisan tinker` | Mở REPL ứng dụng; chạy các truy vấn đọc bên dưới, exit để thoát. Không create/save trên DB thật để thử |
| `php artisan make:test --pest CategoryRelationshipsTest --no-interaction` | Tạo file tests/Feature dạng Pest, chỉ sau duyệt thực hành; nếu có rồi thì edit |
| `php artisan test --compact tests/Feature/CategoryRelationshipsTest.php` | Chạy đúng file, compact gọn output; cần DB test đã chuẩn bị |
| `php artisan test --compact --filter=CategoryRelationships` | Lọc test có tên class/file/test phù hợp; dùng file path ở trên để chắc phạm vi |
| `vendor/bin/pint --dirty --format agent` | Định dạng PHP đã thay đổi khi thực hành; đọc diff, không sửa code ngoài bài âm thầm |

Không yêu cầu chạy toàn suite vì test CategorySchemaTest đang dùng refresh. Feature test phù hợp Eloquent có DB/container; Unit test cho hàm thuần không cần DB, không dùng để thay chứng minh relationships. DatabaseTransactions rollback rows test nhưng không rollback auto-increment; việc test chạy vẫn là ghi DB test, chỉ được thực hiện ở giai đoạn bạn thực hành cho phép.

Trong Tinker, kiểm trước `config('database.default')` và `DB::connection()->getDatabaseName()` (chỉ đọc cấu hình/kết nối). Dùng tên class đầy đủ `\App\Models\Category` để khỏi thiếu import. Dữ liệu rỗng không phải lỗi relation. Không cố tạo dữ liệu thật chỉ để ví dụ có kết quả.

## 4. Danh mục bài và mapping

| Bảng | Model | Vai trò | PK | FK (child → parent) |
| --- | --- | --- | --- | --- |
| users | User | Danh tính, role đơn, profile và trạng thái | id | Không |
| categories | Category | Cây danh mục | id | parent_id → categories(id) |
| courses | Course | Draft và giá thương mại, pointer public | id | instructor_id → users(id); category_id → categories(id); blocked_by → users(id); id,published_revision_id → course_revisions(course_id,id) |
| sections | Section | Chương trong draft | id | course_id → courses(id) |
| lessons | Lesson | Bài học có identity ổn định | id | section_id → sections(id); course_id → courses(id); section_id,course_id → sections(id,course_id) |
| lesson_assets | LessonAsset | Tham chiếu private object/version | id | lesson_id → lessons(id) |
| course_revisions | CourseRevision | Snapshot public bất biến | id | course_id → courses(id); category_id → categories(id); created_by → users(id) |
| course_submissions | CourseSubmission | Gửi và quyết định duyệt revision | id | course_id → courses(id); revision_id → course_revisions(id); submitted_by → users(id); reviewed_by → users(id); course_id,revision_id → course_revisions(course_id,id) |
| orders | Order | Một course/đơn, snapshot giá | id | user_id → users(id); course_id → courses(id); instructor_id → users(id); purchased_revision_id → course_revisions(id); course_id,purchased_revision_id → course_revisions(course_id,id); id,settled_payment_id → payments(order_id,id) |
| payments | Payment | Nhiều attempts và đối soát | id | order_id → orders(id); reconciled_by → users(id) |
| payment_notifications | PaymentNotification | Inbox webhook/query | id | payment_id → payments(id) |
| enrollments | Enrollment | Identity user/course, started_at | id | user_id → users(id); course_id → courses(id) |
| enrollment_grants | EnrollmentGrant | Quyền paid/free và revoke trên cùng grant | id | enrollment_id → enrollments(id); payment_id → payments(id); granted_revision_id → course_revisions(id); revoked_by → users(id) |
| lesson_progress | LessonProgress | Manual completion theo bài | id | enrollment_id → enrollments(id); lesson_id → lessons(id); last_revision_id → course_revisions(id); completed_revision_id → course_revisions(id) |
| reviews | Review | Rating/comment và moderation | id | enrollment_id → enrollments(id) |
| review_reports | ReviewReport | Báo cáo review và kết luận | id | review_id → reviews(id); user_id → users(id); resolved_by → users(id) |
| revenue_policies | RevenuePolicy | Policy global theo version | id | approved_by → users(id) |
| revenue_allocations | RevenueAllocation | Phân chia exact và eligibility lịch sử | id | payment_id → payments(id); instructor_id → users(id); policy_id → revenue_policies(id) |
| financial_adjustments | FinancialAdjustment | Corrections/fee confirmation/reversal | id | allocation_id → revenue_allocations(id); reverses_id → financial_adjustments(id); approved_by → users(id) |
| payouts | Payout | Chuyển khoản thủ công cùng Admin | id | instructor_id → users(id); created_by → users(id); confirmed_by → users(id) |
| payout_items | PayoutItem | Khoản partial payout thuộc allocation | id | payout_id → payouts(id); allocation_id → revenue_allocations(id) |
| audit_logs | AuditLog | Lịch sử typed context, không sổ tiền | id | actor_id → users(id); subject_user_id → users(id); category_id → categories(id); course_id → courses(id); revision_id → course_revisions(id); submission_id → course_submissions(id); order_id → orders(id); payment_id → payments(id); notification_id → payment_notifications(id); enrollment_id → enrollments(id); grant_id → enrollment_grants(id); lesson_id → lessons(id); review_id → reviews(id); report_id → review_reports(id); policy_id → revenue_policies(id); allocation_id → revenue_allocations(id); adjustment_id → financial_adjustments(id); payout_id → payouts(id) |

Bảng password_reset_tokens dùng email làm PK, token và created_at nullable timestamp; Laravel password broker quản lý, không model riêng. sessions dùng id string PK, user_id nullable FK CASCADE; Laravel session handler quản lý, không Session domain model. Migration repository quản lý bảng migrations. Phụ lục chứa cả hai bảng hạ tầng.


### Mở đúng bài đang học

- [01. Category](#model-category)
- [02. User](#model-user)
- [03. RevenuePolicy](#model-revenuepolicy)
- [04. Course](#model-course)
- [05. CourseRevision](#model-courserevision)
- [06. Section](#model-section)
- [07. Lesson](#model-lesson)
- [08. LessonAsset](#model-lessonasset)
- [09. CourseSubmission](#model-coursesubmission)
- [10. Enrollment](#model-enrollment)
- [11. EnrollmentGrant](#model-enrollmentgrant)
- [12. LessonProgress](#model-lessonprogress)
- [13. Review](#model-review)
- [14. ReviewReport](#model-reviewreport)
- [15. Order](#model-order)
- [16. Payment](#model-payment)
- [17. PaymentNotification](#model-paymentnotification)
- [18. RevenueAllocation](#model-revenueallocation)
- [19. FinancialAdjustment](#model-financialadjustment)
- [20. Payout](#model-payout)
- [21. PayoutItem](#model-payoutitem)
- [22. AuditLog](#model-auditlog)

[Kiểm thử Category](#71-category-bài-đầu-chạy-độc-lập) · [Fixture và Pest](#72-fixture-dùng-chung-cho-các-bài-tiếp-theo) · [Quan hệ phức tạp](#6-quan-hệ-phức-tạp-đọc-đúng-ý-nghĩa-trước-khi-ghi)

## 5. Các bài thực hành theo thứ tự

Mỗi bài dùng cùng quy trình: **Plan → Explain → Code → bạn Implement → bạn Test → Review**. Code dưới là toàn bộ nội dung file đề xuất của bài, không phải file hiện hữu. Chỉ khi lifecycle OPEN đã chốt mới bổ sung xử lý mutation tương ứng. Mọi quan hệ đều owner/local key id; cột FK và composite constraints trong mục B, phụ lục là căn cứ.


<a id="model-category"></a>

### Bài 01. Category

#### A. Mục tiêu

`app/Models/Category.php` đại diện `categories`: Cây danh mục. parent_id nullable là root; FK RESTRICT và trigger cấm self-parent. Chu trình A→B→A vẫn cần kiểm nghiệp vụ. Không SoftDeletes vì không deleted_at.

Liên quan: AuditLog, Category, Course, CourseRevision.

#### B. Đọc migration

Nguồn: `2026_11_10_101439_create_categories_table.php`, `2026_11_15_074819_complete_categories_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| parent_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| name | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| slug | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| description | TEXT | Có | NULL |  | Không cần cast riêng |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. parent_id nullable là root; FK RESTRICT và trigger cấm self-parent. Chu trình A→B→A vẫn cần kiểm nghiệp vụ. Không SoftDeletes vì không deleted_at.

#### C. File model hoàn chỉnh

**Mở file đã tồn tại — không cần tạo lại:**

```bash
nvim app/Models/Category.php
```

`nvim` mở model Category hiện có để bạn thay phần khung bằng code bên dưới. Không chạy `make:model Category --force`; migration và file model này đã tồn tại.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id', 'id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id', 'id');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'category_id', 'id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CourseRevision::class, 'category_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'category_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `fillable=[name,slug,description]`. Chỉ những cột liệt kê được fill/create/update từ mảng; actor/ownership/lifecycle không nằm allowlist.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `scopeRoots`: Builder nhận điều kiện parent_id NULL; gọi Category::roots(). Root không phải một status mới. parent() không suy category_id; children() phải cùng parent_id.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| parent() | BelongsTo → Category | categories.parent_id | FK trên categories; SELECT categories WHERE id = parent_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| children() | HasMany → Category | categories.parent_id | FK trên categories; SELECT categories WHERE parent_id = categories.id; trả Collection, không có con thì rỗng. |
| courses() | HasMany → Course | courses.category_id | FK trên courses; SELECT courses WHERE category_id = categories.id; trả Collection, không có con thì rỗng. |
| revisions() | HasMany → CourseRevision | course_revisions.category_id | FK trên course_revisions; SELECT course_revisions WHERE category_id = categories.id; trả Collection, không có con thì rỗng. |
| auditLogs() | HasMany → AuditLog | audit_logs.category_id | FK trên audit_logs; SELECT audit_logs WHERE category_id = categories.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Category` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\Category::query()->with('parent')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->parent;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `Category`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Root parent null; parent/children hai chiều, eager loading nhiều root không trộn children, slug unique, parent không tồn tại bị từ chối, parent_id không mass assign.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-user"></a>

### Bài 02. User

#### A. Mục tiêu

`app/Models/User.php` đại diện `users`: Danh tính, role đơn, profile và trạng thái. Role là string trên một tài khoản, không quan hệ nhiều role. Email cần trim/lowercase; password dùng hashed. SoftDeletes không giải phóng email unique. Config auth hiện trống; model không tự bật đăng nhập.

Liên quan: AuditLog, Course, CourseRevision, CourseSubmission, Enrollment, EnrollmentGrant, FinancialAdjustment, Order, Payment, Payout, RevenueAllocation, RevenuePolicy, ReviewReport.

#### B. Đọc migration

Nguồn: `2026_11_10_100450_create_user_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| name | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| email | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| password | VARCHAR(255) | Không | Không |  | hashed |
| avatar | VARCHAR(1024) | Có | NULL |  | Không cần cast riêng |
| phone | VARCHAR(32) | Có | NULL |  | Không cần cast riêng |
| bio | TEXT | Có | NULL |  | Không cần cast riêng |
| experience | TEXT | Có | NULL |  | Không cần cast riêng |
| role | VARCHAR(20) | Không | 'student' |  | Không cần cast riêng |
| status | VARCHAR(20) | Không | 'active' |  | Không cần cast riêng |
| payouts_blocked | TINYINT(1) | Không | false |  | boolean |
| email_verified_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| deleted_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| remember_token | VARCHAR(100) | Có | NULL |  | Không cần cast riêng |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Role là string trên một tài khoản, không quan hệ nhiều role. Email cần trim/lowercase; password dùng hashed. SoftDeletes không giải phóng email unique. Config auth hiện trống; model không tự bật đăng nhập.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model User --no-interaction
nvim app/Models/User.php
```

`php artisan make:model` tạo lớp Eloquent `User` tại `app/Models/User.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'avatar',
        'phone',
        'bio',
        'experience',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'payouts_blocked' => 'boolean',
            'email_verified_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'password' => 'hashed',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => mb_strtolower(trim($value)),
        );
    }

    public function taughtCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id', 'id');
    }

    public function blockedCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'blocked_by', 'id');
    }

    public function createdRevisions(): HasMany
    {
        return $this->hasMany(CourseRevision::class, 'created_by', 'id');
    }

    public function submittedCourseSubmissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class, 'submitted_by', 'id');
    }

    public function reviewedCourseSubmissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class, 'reviewed_by', 'id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id', 'id');
    }

    public function soldOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'instructor_id', 'id');
    }

    public function reconciledPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'reconciled_by', 'id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'user_id', 'id');
    }

    public function revokedGrants(): HasMany
    {
        return $this->hasMany(EnrollmentGrant::class, 'revoked_by', 'id');
    }

    public function reviewReports(): HasMany
    {
        return $this->hasMany(ReviewReport::class, 'user_id', 'id');
    }

    public function resolvedReviewReports(): HasMany
    {
        return $this->hasMany(ReviewReport::class, 'resolved_by', 'id');
    }

    public function approvedRevenuePolicies(): HasMany
    {
        return $this->hasMany(RevenuePolicy::class, 'approved_by', 'id');
    }

    public function revenueAllocations(): HasMany
    {
        return $this->hasMany(RevenueAllocation::class, 'instructor_id', 'id');
    }

    public function approvedAdjustments(): HasMany
    {
        return $this->hasMany(FinancialAdjustment::class, 'approved_by', 'id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'instructor_id', 'id');
    }

    public function createdPayouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'created_by', 'id');
    }

    public function confirmedPayouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'confirmed_by', 'id');
    }

    public function performedAuditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id', 'id');
    }

    public function subjectAuditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'subject_user_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Authenticatable để phục vụ auth tương lai, không tự cấu hình guards.

- Mass assignment: `fillable=[name,email,password,avatar,phone,bio,experience]`. Chỉ những cột liệt kê được fill/create/update từ mảng; actor/ownership/lifecycle không nằm allowlist.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `$hidden`: password, remember_token. Chỉ hạn chế serialize; không tự kiểm quyền xem hoặc mã hóa ngoài cast đã khai báo.

- `SoftDeletes`: truy vấn bình thường bỏ deleted_at khác NULL; lịch sử dùng withTrashed có kiểm quyền. Không forceDelete để dọn dữ liệu. 

- `email(): Attribute`: mutator set chuẩn hóa email trước lưu. Password hashed tự hash input plain; không dùng encrypted để lưu password. Không in hash/token trong Tinker.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| taughtCourses() | HasMany → Course | courses.instructor_id | FK trên courses; SELECT courses WHERE instructor_id = users.id; trả Collection, không có con thì rỗng. |
| blockedCourses() | HasMany → Course | courses.blocked_by | FK trên courses; SELECT courses WHERE blocked_by = users.id; trả Collection, không có con thì rỗng. |
| createdRevisions() | HasMany → CourseRevision | course_revisions.created_by | FK trên course_revisions; SELECT course_revisions WHERE created_by = users.id; trả Collection, không có con thì rỗng. |
| submittedCourseSubmissions() | HasMany → CourseSubmission | course_submissions.submitted_by | FK trên course_submissions; SELECT course_submissions WHERE submitted_by = users.id; trả Collection, không có con thì rỗng. |
| reviewedCourseSubmissions() | HasMany → CourseSubmission | course_submissions.reviewed_by | FK trên course_submissions; SELECT course_submissions WHERE reviewed_by = users.id; trả Collection, không có con thì rỗng. |
| orders() | HasMany → Order | orders.user_id | FK trên orders; SELECT orders WHERE user_id = users.id; trả Collection, không có con thì rỗng. |
| soldOrders() | HasMany → Order | orders.instructor_id | FK trên orders; SELECT orders WHERE instructor_id = users.id; trả Collection, không có con thì rỗng. |
| reconciledPayments() | HasMany → Payment | payments.reconciled_by | FK trên payments; SELECT payments WHERE reconciled_by = users.id; trả Collection, không có con thì rỗng. |
| enrollments() | HasMany → Enrollment | enrollments.user_id | FK trên enrollments; SELECT enrollments WHERE user_id = users.id; trả Collection, không có con thì rỗng. |
| revokedGrants() | HasMany → EnrollmentGrant | enrollment_grants.revoked_by | FK trên enrollment_grants; SELECT enrollment_grants WHERE revoked_by = users.id; trả Collection, không có con thì rỗng. |
| reviewReports() | HasMany → ReviewReport | review_reports.user_id | FK trên review_reports; SELECT review_reports WHERE user_id = users.id; trả Collection, không có con thì rỗng. |
| resolvedReviewReports() | HasMany → ReviewReport | review_reports.resolved_by | FK trên review_reports; SELECT review_reports WHERE resolved_by = users.id; trả Collection, không có con thì rỗng. |
| approvedRevenuePolicies() | HasMany → RevenuePolicy | revenue_policies.approved_by | FK trên revenue_policies; SELECT revenue_policies WHERE approved_by = users.id; trả Collection, không có con thì rỗng. |
| revenueAllocations() | HasMany → RevenueAllocation | revenue_allocations.instructor_id | FK trên revenue_allocations; SELECT revenue_allocations WHERE instructor_id = users.id; trả Collection, không có con thì rỗng. |
| approvedAdjustments() | HasMany → FinancialAdjustment | financial_adjustments.approved_by | FK trên financial_adjustments; SELECT financial_adjustments WHERE approved_by = users.id; trả Collection, không có con thì rỗng. |
| payouts() | HasMany → Payout | payouts.instructor_id | FK trên payouts; SELECT payouts WHERE instructor_id = users.id; trả Collection, không có con thì rỗng. |
| createdPayouts() | HasMany → Payout | payouts.created_by | FK trên payouts; SELECT payouts WHERE created_by = users.id; trả Collection, không có con thì rỗng. |
| confirmedPayouts() | HasMany → Payout | payouts.confirmed_by | FK trên payouts; SELECT payouts WHERE confirmed_by = users.id; trả Collection, không có con thì rỗng. |
| performedAuditLogs() | HasMany → AuditLog | audit_logs.actor_id | FK trên audit_logs; SELECT audit_logs WHERE actor_id = users.id; trả Collection, không có con thì rỗng. |
| subjectAuditLogs() | HasMany → AuditLog | audit_logs.subject_user_id | FK trên audit_logs; SELECT audit_logs WHERE subject_user_id = users.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Course` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\User::query()->with('taughtCourses')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->taughtCourses;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `User`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Email trim/lowercase; password hash/hidden; default role student sau refresh; role/status không mass assign; soft delete giữ email unique.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-revenuepolicy"></a>

### Bài 03. RevenuePolicy

#### A. Mục tiêu

`app/Models/RevenuePolicy.php` đại diện `revenue_policies`: Policy global theo version. Chính sách global theo version; không rate trên Instructor. Rate 0.700000 và kỳ chờ 7 ngày lấy từ nghiệp vụ, không đặt default model tự thay lịch sử. effective_to cần quy trình đóng policy, không hiểu mọi cột đều vĩnh viễn bất biến.

Liên quan: AuditLog, RevenueAllocation, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120015_create_revenue_policies_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| version | INT UNSIGNED | Không | Không |  | integer |
| effective_from | DATETIME(6) | Không | Không |  | immutable_datetime |
| effective_to | DATETIME(6) | Có | NULL |  | immutable_datetime |
| instructor_rate | DECIMAL(9,6) | Không | Không |  | decimal:6 |
| basis_rule | VARCHAR(50) | Không | Không |  | Không cần cast riêng |
| fee_bearer | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| fee_rule | VARCHAR(50) | Không | Không |  | Không cần cast riêng |
| rounding_rule | VARCHAR(50) | Không | Không |  | Không cần cast riêng |
| waiting_period_days | INT UNSIGNED | Không | Không |  | integer |
| eligibility_basis | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| approved_by | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| approved_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Chính sách global theo version; không rate trên Instructor. Rate 0.700000 và kỳ chờ 7 ngày lấy từ nghiệp vụ, không đặt default model tự thay lịch sử. effective_to cần quy trình đóng policy, không hiểu mọi cột đều vĩnh viễn bất biến.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model RevenuePolicy --no-interaction
nvim app/Models/RevenuePolicy.php
```

`php artisan make:model` tạo lớp Eloquent `RevenuePolicy` tại `app/Models/RevenuePolicy.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RevenuePolicy extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'effective_from' => 'immutable_datetime',
            'effective_to' => 'immutable_datetime',
            'instructor_rate' => 'decimal:6',
            'waiting_period_days' => 'integer',
            'approved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RevenueAllocation::class, 'policy_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'policy_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `UPDATED_AT = null`: bỏ updated_at nhưng giữ created_at tự động; không đặt timestamps=false. Không có updated_at không có nghĩa model tự bất biến.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| approver() | BelongsTo → User | revenue_policies.approved_by | FK trên revenue_policies; SELECT users WHERE id = approved_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| allocations() | HasMany → RevenueAllocation | revenue_allocations.policy_id | FK trên revenue_allocations; SELECT revenue_allocations WHERE policy_id = revenue_policies.id; trả Collection, không có con thì rỗng. |
| auditLogs() | HasMany → AuditLog | audit_logs.policy_id | FK trên audit_logs; SELECT audit_logs WHERE policy_id = revenue_policies.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `User` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\RevenuePolicy::query()->with('approver')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->approver;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `RevenuePolicy`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Rate decimal:6, waiting_period_days integer, approver đúng; save không hỏi updated_at; version unique, effective_to sau effective_from.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-course"></a>

### Bài 04. Course

#### A. Mục tiêu

`app/Models/Course.php` đại diện `courses`: Draft và giá thương mại, pointer public. Các cột nội dung là draft; publishedRevision mới là nội dung public. Giá trực tiếp sale_price??price, không discount percentage; archive/unpublish không đồng nghĩa revoke. blocked_by là User chặn khóa.

Liên quan: AuditLog, Category, CourseRevision, CourseSubmission, Enrollment, Lesson, Order, Section, User.

#### B. Đọc migration

Nguồn: `2026_11_10_102000_create_courses_table.php`, `2026_11_10_103601_add_published_revision_fk_to_courses.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| instructor_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| category_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| title | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| slug | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| short_description | TEXT | Có | NULL |  | Không cần cast riêng |
| description | LONGTEXT | Có | NULL |  | Không cần cast riêng |
| objectives | TEXT | Có | NULL |  | Không cần cast riêng |
| prerequisites | TEXT | Có | NULL |  | Không cần cast riêng |
| level | VARCHAR(30) | Có | NULL |  | Không cần cast riêng |
| price | DECIMAL(19,2) | Không | 0 |  | decimal:2 |
| sale_price | DECIMAL(19,2) | Có | NULL |  | decimal:2 |
| currency | CHAR(3) | Không | 'VND' |  | Không cần cast riêng |
| thumbnail | VARCHAR(1024) | Có | NULL |  | Không cần cast riêng |
| status | VARCHAR(24) | Không | 'draft' |  | Không cần cast riêng |
| content_version | INT UNSIGNED | Không | 1 |  | integer |
| published_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| published_revision_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| blocked_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| blocked_by | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| block_reason | TEXT | Có | NULL |  | Không cần cast riêng |
| deleted_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Các cột nội dung là draft; publishedRevision mới là nội dung public. Giá trực tiếp sale_price??price, không discount percentage; archive/unpublish không đồng nghĩa revoke. blocked_by là User chặn khóa.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model Course --no-interaction
nvim app/Models/Course.php
```

`php artisan make:model` tạo lớp Eloquent `Course` tại `app/Models/Course.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Course extends Model
{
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


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `fillable=[title,slug,short_description,description,objectives,prerequisites,level,thumbnail]`. Chỉ những cột liệt kê được fill/create/update từ mảng; actor/ownership/lifecycle không nằm allowlist.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `SoftDeletes`: truy vấn bình thường bỏ deleted_at khác NULL; lịch sử dùng withTrashed có kiểm quyền. Không forceDelete để dọn dữ liệu. 

- `effectivePrice(): Attribute`: accessor get đọc sale_price hoặc price, trả decimal string. `$course->effective_price` không là cột và không save xuống DB; không query where effective_price.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| instructor() | BelongsTo → User | courses.instructor_id | FK trên courses; SELECT users WHERE id = instructor_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| category() | BelongsTo → Category | courses.category_id | FK trên courses; SELECT categories WHERE id = category_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| blockedBy() | BelongsTo → User | courses.blocked_by | FK trên courses; SELECT users WHERE id = blocked_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| publishedRevision() | BelongsTo → CourseRevision | courses.published_revision_id | FK trên courses; SELECT course_revisions WHERE id = published_revision_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| sections() | HasMany → Section | sections.course_id | FK trên sections; SELECT sections WHERE course_id = courses.id; trả Collection, không có con thì rỗng. |
| lessons() | HasMany → Lesson | lessons.course_id | FK trên lessons; SELECT lessons WHERE course_id = courses.id; trả Collection, không có con thì rỗng. |
| revisions() | HasMany → CourseRevision | course_revisions.course_id | FK trên course_revisions; SELECT course_revisions WHERE course_id = courses.id; trả Collection, không có con thì rỗng. |
| submissions() | HasMany → CourseSubmission | course_submissions.course_id | FK trên course_submissions; SELECT course_submissions WHERE course_id = courses.id; trả Collection, không có con thì rỗng. |
| orders() | HasMany → Order | orders.course_id | FK trên orders; SELECT orders WHERE course_id = courses.id; trả Collection, không có con thì rỗng. |
| enrollments() | HasMany → Enrollment | enrollments.course_id | FK trên enrollments; SELECT enrollments WHERE course_id = courses.id; trả Collection, không có con thì rỗng. |
| auditLogs() | HasMany → AuditLog | audit_logs.course_id | FK trên audit_logs; SELECT audit_logs WHERE course_id = courses.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `User` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\Course::query()->with('instructor')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->instructor;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `Course`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Instructor/category đúng; public pointer null khi draft; effective_price giữ string; sale đúng; User/Course soft deleted trong truy vấn lịch sử.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-courserevision"></a>

### Bài 05. CourseRevision

#### A. Mục tiêu

`app/Models/CourseRevision.php` đại diện `course_revisions`: Snapshot public bất biến. Snapshot JSON chứa manifest nội dung có version tệp; không khai báo lessons() dựa trên JSON. category_id ở revision là taxonomy lịch sử, không taxonomy draft. Bản ghi không có updated_at; không sửa snapshot đã phát hành.

Liên quan: AuditLog, Category, Course, CourseSubmission, EnrollmentGrant, LessonProgress, Order, User.

#### B. Đọc migration

Nguồn: `2026_11_10_103000_create_course_revisions_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| course_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| version_no | INT UNSIGNED | Không | Không |  | integer |
| source_edit_version | INT UNSIGNED | Không | Không |  | integer |
| title | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| category_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| level | VARCHAR(30) | Có | NULL |  | Không cần cast riêng |
| thumbnail | VARCHAR(1024) | Có | NULL |  | Không cần cast riêng |
| snapshot_hash | CHAR(64) | Không | Không |  | Không cần cast riêng |
| created_by | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| content_snapshot | JSON | Không | Không |  | array |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Snapshot JSON chứa manifest nội dung có version tệp; không khai báo lessons() dựa trên JSON. category_id ở revision là taxonomy lịch sử, không taxonomy draft. Bản ghi không có updated_at; không sửa snapshot đã phát hành.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model CourseRevision --no-interaction
nvim app/Models/CourseRevision.php
```

`php artisan make:model` tạo lớp Eloquent `CourseRevision` tại `app/Models/CourseRevision.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CourseRevision extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $hidden = [
        'content_snapshot',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'source_edit_version' => 'integer',
            'content_snapshot' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function publishedCourse(): HasOne
    {
        return $this->hasOne(Course::class, 'published_revision_id', 'id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function submission(): HasOne
    {
        return $this->hasOne(CourseSubmission::class, 'revision_id', 'id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'purchased_revision_id', 'id');
    }

    public function grants(): HasMany
    {
        return $this->hasMany(EnrollmentGrant::class, 'granted_revision_id', 'id');
    }

    public function lastSeenProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class, 'last_revision_id', 'id');
    }

    public function completedProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class, 'completed_revision_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'revision_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `UPDATED_AT = null`: bỏ updated_at nhưng giữ created_at tự động; không đặt timestamps=false. Không có updated_at không có nghĩa model tự bất biến.

- `$hidden`: content_snapshot. Chỉ hạn chế serialize; không tự kiểm quyền xem hoặc mã hóa ngoài cast đã khai báo.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| publishedCourse() | HasOne → Course | courses.published_revision_id | FK trên courses; SELECT courses WHERE published_revision_id = course_revisions.id LIMIT 1; unique/cardinality trong schema bảo đảm tối đa một. |
| course() | BelongsTo → Course | course_revisions.course_id | FK trên course_revisions; SELECT courses WHERE id = course_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| category() | BelongsTo → Category | course_revisions.category_id | FK trên course_revisions; SELECT categories WHERE id = category_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| creator() | BelongsTo → User | course_revisions.created_by | FK trên course_revisions; SELECT users WHERE id = created_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| submission() | HasOne → CourseSubmission | course_submissions.revision_id | FK trên course_submissions; SELECT course_submissions WHERE revision_id = course_revisions.id LIMIT 1; unique/cardinality trong schema bảo đảm tối đa một. |
| orders() | HasMany → Order | orders.purchased_revision_id | FK trên orders; SELECT orders WHERE purchased_revision_id = course_revisions.id; trả Collection, không có con thì rỗng. |
| grants() | HasMany → EnrollmentGrant | enrollment_grants.granted_revision_id | FK trên enrollment_grants; SELECT enrollment_grants WHERE granted_revision_id = course_revisions.id; trả Collection, không có con thì rỗng. |
| lastSeenProgress() | HasMany → LessonProgress | lesson_progress.last_revision_id | FK trên lesson_progress; SELECT lesson_progress WHERE last_revision_id = course_revisions.id; trả Collection, không có con thì rỗng. |
| completedProgress() | HasMany → LessonProgress | lesson_progress.completed_revision_id | FK trên lesson_progress; SELECT lesson_progress WHERE completed_revision_id = course_revisions.id; trả Collection, không có con thì rỗng. |
| auditLogs() | HasMany → AuditLog | audit_logs.revision_id | FK trên audit_logs; SELECT audit_logs WHERE revision_id = course_revisions.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Course` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\CourseRevision::query()->with('course')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->course;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `CourseRevision`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

JSON roundtrip, creator/category/course đúng; không updated_at; course/version unique; public pointer không trỏ revision khóa khác.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-section"></a>

### Bài 06. Section

#### A. Mục tiêu

`app/Models/Section.php` đại diện `sections`: Chương trong draft. order_index duy nhất trong course. archived_at giữ anchors lịch sử; không SoftDeletes. Không lọc archive bằng global scope vì báo cáo/history cần đọc.

Liên quan: Course, Lesson.

#### B. Đọc migration

Nguồn: `2026_11_17_120003_create_sections_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| course_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| title | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| description | TEXT | Có | NULL |  | Không cần cast riêng |
| order_index | INT UNSIGNED | Không | Không |  | integer |
| archived_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. order_index duy nhất trong course. archived_at giữ anchors lịch sử; không SoftDeletes. Không lọc archive bằng global scope vì báo cáo/history cần đọc.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model Section --no-interaction
nvim app/Models/Section.php
```

`php artisan make:model` tạo lớp Eloquent `Section` tại `app/Models/Section.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Section extends Model
{
    protected $fillable = [
        'title',
        'description',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'order_index' => 'integer',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'section_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `fillable=[title,description]`. Chỉ những cột liệt kê được fill/create/update từ mảng; actor/ownership/lifecycle không nằm allowlist.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| course() | BelongsTo → Course | sections.course_id | FK trên sections; SELECT courses WHERE id = course_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| lessons() | HasMany → Lesson | lessons.section_id | FK trên lessons; SELECT lessons WHERE section_id = sections.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Course` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\Section::query()->with('course')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->course;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `Section`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Course.sections chứa đúng section; order_index trong khóa unique; archived_at có cast và không bị global scope loại khỏi history.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-lesson"></a>

### Bài 07. Lesson

#### A. Mục tiêu

`app/Models/Lesson.php` đại diện `lessons`: Bài học có identity ổn định. Có cả section_id và course_id cùng composite FK; một lesson không thể thuộc section của course khác. ID ổn định cho progress; bài thay đổi bản chất cần ID mới, không reset mọi progress.

Liên quan: AuditLog, Course, LessonAsset, LessonProgress, Section.

#### B. Đọc migration

Nguồn: `2026_11_17_120004_create_lessons_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| section_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| course_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| title | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| content | LONGTEXT | Có | NULL |  | Không cần cast riêng |
| media_type | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| duration | INT UNSIGNED | Không | 0 |  | integer |
| order_index | INT UNSIGNED | Không | Không |  | integer |
| archived_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Có cả section_id và course_id cùng composite FK; một lesson không thể thuộc section của course khác. ID ổn định cho progress; bài thay đổi bản chất cần ID mới, không reset mọi progress.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model Lesson --no-interaction
nvim app/Models/Lesson.php
```

`php artisan make:model` tạo lớp Eloquent `Lesson` tại `app/Models/Lesson.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lesson extends Model
{
    protected $fillable = [
        'title',
        'content',
        'media_type',
        'duration',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'duration' => 'integer',
            'order_index' => 'integer',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id', 'id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(LessonAsset::class, 'lesson_id', 'id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class, 'lesson_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'lesson_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `fillable=[title,content,media_type,duration]`. Chỉ những cột liệt kê được fill/create/update từ mảng; actor/ownership/lifecycle không nằm allowlist.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| section() | BelongsTo → Section | lessons.section_id | FK trên lessons; SELECT sections WHERE id = section_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| course() | BelongsTo → Course | lessons.course_id | FK trên lessons; SELECT courses WHERE id = course_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| assets() | HasMany → LessonAsset | lesson_assets.lesson_id | FK trên lesson_assets; SELECT lesson_assets WHERE lesson_id = lessons.id; trả Collection, không có con thì rỗng. |
| progress() | HasMany → LessonProgress | lesson_progress.lesson_id | FK trên lesson_progress; SELECT lesson_progress WHERE lesson_id = lessons.id; trả Collection, không có con thì rỗng. |
| auditLogs() | HasMany → AuditLog | audit_logs.lesson_id | FK trên audit_logs; SELECT audit_logs WHERE lesson_id = lessons.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Section` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\Lesson::query()->with('section')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->section;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `Lesson`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Section và course cùng khóa; FK ghép từ chối khác khóa; duration integer; archived history giữ nguyên.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-lessonasset"></a>

### Bài 08. LessonAsset

#### A. Mục tiêu

`app/Models/LessonAsset.php` đại diện `lesson_assets`: Tham chiếu private object/version. Private object_key/object_version, size/hash phải khớp tệp. hidden chỉ giấu serialize, không bảo vệ file. Không nối URL public từ key; Policy và signed URL làm sau.

Liên quan: Lesson.

#### B. Đọc migration

Nguồn: `2026_11_17_120005_create_lesson_assets_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| lesson_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| kind | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| storage_disk | VARCHAR(50) | Không | Không |  | Không cần cast riêng |
| object_key | VARCHAR(1024) | Không | Không |  | Không cần cast riêng |
| object_version | VARCHAR(255) | Có | NULL |  | Không cần cast riêng |
| original_name | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| mime_type | VARCHAR(100) | Không | Không |  | Không cần cast riêng |
| size_bytes | BIGINT UNSIGNED | Không | Không |  | integer |
| sha256 | CHAR(64) | Không | Không |  | Không cần cast riêng |
| order_index | INT UNSIGNED | Không | Không |  | integer |
| archived_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Private object_key/object_version, size/hash phải khớp tệp. hidden chỉ giấu serialize, không bảo vệ file. Không nối URL public từ key; Policy và signed URL làm sau.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model LessonAsset --no-interaction
nvim app/Models/LessonAsset.php
```

`php artisan make:model` tạo lớp Eloquent `LessonAsset` tại `app/Models/LessonAsset.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonAsset extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'object_key',
        'object_version',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'order_index' => 'integer',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'lesson_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `$hidden`: object_key, object_version. Chỉ hạn chế serialize; không tự kiểm quyền xem hoặc mã hóa ngoài cast đã khai báo.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| lesson() | BelongsTo → Lesson | lesson_assets.lesson_id | FK trên lesson_assets; SELECT lessons WHERE id = lesson_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Lesson` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\LessonAsset::query()->with('lesson')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->lesson;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `LessonAsset`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Lesson.assets đúng; key/version hidden; size_bytes integer; archive không phá snapshot.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-coursesubmission"></a>

### Bài 09. CourseSubmission

#### A. Mục tiêu

`app/Models/CourseSubmission.php` đại diện `course_submissions`: Gửi và quyết định duyệt revision. revision_id unique: mỗi revision một submission, course có nhiều submissions. Pending không có reviewer/reason; rejected bắt buộc reason. Không cancelled/withdrawn trong MVP.

Liên quan: AuditLog, Course, CourseRevision, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120006_create_course_submissions_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| course_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| revision_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| submitted_by | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| status | VARCHAR(24) | Không | 'pending' |  | Không cần cast riêng |
| submitted_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| reviewed_by | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| reviewed_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| reason | TEXT | Có | NULL |  | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. revision_id unique: mỗi revision một submission, course có nhiều submissions. Pending không có reviewer/reason; rejected bắt buộc reason. Không cancelled/withdrawn trong MVP.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model CourseSubmission --no-interaction
nvim app/Models/CourseSubmission.php
```

`php artisan make:model` tạo lớp Eloquent `CourseSubmission` tại `app/Models/CourseSubmission.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseSubmission extends Model
{
    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'revision_id', 'id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by', 'id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'submission_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| course() | BelongsTo → Course | course_submissions.course_id | FK trên course_submissions; SELECT courses WHERE id = course_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| revision() | BelongsTo → CourseRevision | course_submissions.revision_id | FK trên course_submissions; SELECT course_revisions WHERE id = revision_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| submitter() | BelongsTo → User | course_submissions.submitted_by | FK trên course_submissions; SELECT users WHERE id = submitted_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| reviewer() | BelongsTo → User | course_submissions.reviewed_by | FK trên course_submissions; SELECT users WHERE id = reviewed_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| auditLogs() | HasMany → AuditLog | audit_logs.submission_id | FK trên audit_logs; SELECT audit_logs WHERE submission_id = course_submissions.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Course` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\CourseSubmission::query()->with('course')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->course;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `CourseSubmission`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Pending reviewer null; revision.submission một-một; rejected cần reason; approve cần actor/time.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-enrollment"></a>

### Bài 10. Enrollment

#### A. Mục tiêu

`app/Models/Enrollment.php` đại diện `enrollments`: Identity user/course, started_at. Một user/course duy nhất. enrolled_at khác started_at. Không đặt revoked_at ở đây; Enrollment không đủ chứng minh quyền học khi thiếu grant.

Liên quan: AuditLog, Course, EnrollmentGrant, LessonProgress, Review, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120010_create_enrollments_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| user_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| course_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| enrolled_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| started_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Một user/course duy nhất. enrolled_at khác started_at. Không đặt revoked_at ở đây; Enrollment không đủ chứng minh quyền học khi thiếu grant.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model Enrollment --no-interaction
nvim app/Models/Enrollment.php
```

`php artisan make:model` tạo lớp Eloquent `Enrollment` tại `app/Models/Enrollment.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Enrollment extends Model
{
    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function learner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function grant(): HasOne
    {
        return $this->hasOne(EnrollmentGrant::class, 'enrollment_id', 'id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class, 'enrollment_id', 'id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'enrollment_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'enrollment_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| learner() | BelongsTo → User | enrollments.user_id | FK trên enrollments; SELECT users WHERE id = user_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| course() | BelongsTo → Course | enrollments.course_id | FK trên enrollments; SELECT courses WHERE id = course_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| grant() | HasOne → EnrollmentGrant | enrollment_grants.enrollment_id | FK trên enrollment_grants; SELECT enrollment_grants WHERE enrollment_id = enrollments.id LIMIT 1; unique/cardinality trong schema bảo đảm tối đa một. |
| progress() | HasMany → LessonProgress | lesson_progress.enrollment_id | FK trên lesson_progress; SELECT lesson_progress WHERE enrollment_id = enrollments.id; trả Collection, không có con thì rỗng. |
| review() | HasOne → Review | reviews.enrollment_id | FK trên reviews; SELECT reviews WHERE enrollment_id = enrollments.id LIMIT 1; unique/cardinality trong schema bảo đảm tối đa một. |
| auditLogs() | HasMany → AuditLog | audit_logs.enrollment_id | FK trên audit_logs; SELECT audit_logs WHERE enrollment_id = enrollments.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `User` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\Enrollment::query()->with('learner')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->learner;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `Enrollment`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Learner/course đúng, pair unique; started_at nullable; grant chưa có thì null, không coi enrollment là quyền.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-enrollmentgrant"></a>

### Bài 11. EnrollmentGrant

#### A. Mục tiêu

`app/Models/EnrollmentGrant.php` đại diện `enrollment_grants`: Quyền paid/free và revoke trên cùng grant. Một enrollment một grant; payment nullable chỉ cho free. Paid cần winner đã xác minh, quan hệ payment không tự chứng minh điều kiện. Restore cùng ID, không cấp grant mới; không expiry.

Liên quan: AuditLog, CourseRevision, Enrollment, Payment, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120011_create_enrollment_grants_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| enrollment_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| payment_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| source | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| source_key | VARCHAR(100) | Không | Không |  | Không cần cast riêng |
| granted_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| granted_revision_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| revoked_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| revoked_by | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| revocation_reason | TEXT | Có | NULL |  | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Một enrollment một grant; payment nullable chỉ cho free. Paid cần winner đã xác minh, quan hệ payment không tự chứng minh điều kiện. Restore cùng ID, không cấp grant mới; không expiry.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model EnrollmentGrant --no-interaction
nvim app/Models/EnrollmentGrant.php
```

`php artisan make:model` tạo lớp Eloquent `EnrollmentGrant` tại `app/Models/EnrollmentGrant.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EnrollmentGrant extends Model
{
    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'granted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id', 'id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }

    public function grantedRevision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'granted_revision_id', 'id');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'grant_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| enrollment() | BelongsTo → Enrollment | enrollment_grants.enrollment_id | FK trên enrollment_grants; SELECT enrollments WHERE id = enrollment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| payment() | BelongsTo → Payment | enrollment_grants.payment_id | FK trên enrollment_grants; SELECT payments WHERE id = payment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| grantedRevision() | BelongsTo → CourseRevision | enrollment_grants.granted_revision_id | FK trên enrollment_grants; SELECT course_revisions WHERE id = granted_revision_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| revoker() | BelongsTo → User | enrollment_grants.revoked_by | FK trên enrollment_grants; SELECT users WHERE id = revoked_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| auditLogs() | HasMany → AuditLog | audit_logs.grant_id | FK trên audit_logs; SELECT audit_logs WHERE grant_id = enrollment_grants.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Enrollment` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\EnrollmentGrant::query()->with('enrollment')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->enrollment;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `EnrollmentGrant`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Free payment null; enrollment.grant đúng; revoked group all-null/all-set; sau G3 thêm paid winner; không đổi ID khi restore dữ liệu test.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-lessonprogress"></a>

### Bài 12. LessonProgress

#### A. Mục tiêu

`app/Models/LessonProgress.php` đại diện `lesson_progress`: Manual completion theo bài. Tên bảng lesson_progress đặt tường minh. Completion true phải đồng thời có completed_at, method manual, completed_revision_id. % không là cột. Không đếm các lesson draft để tính tỷ lệ.

Liên quan: CourseRevision, Enrollment, Lesson.

#### B. Đọc migration

Nguồn: `2026_11_17_120012_create_lesson_progress_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| enrollment_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| lesson_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| is_completed | TINYINT(1) | Không | 0 |  | boolean |
| completed_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| completion_method | VARCHAR(24) | Có | NULL |  | Không cần cast riêng |
| last_accessed_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| last_position_seconds | INT UNSIGNED | Không | 0 |  | integer |
| last_revision_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| completed_revision_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Tên bảng lesson_progress đặt tường minh. Completion true phải đồng thời có completed_at, method manual, completed_revision_id. % không là cột. Không đếm các lesson draft để tính tỷ lệ.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model LessonProgress --no-interaction
nvim app/Models/LessonProgress.php
```

`php artisan make:model` tạo lớp Eloquent `LessonProgress` tại `app/Models/LessonProgress.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonProgress extends Model
{
    protected $table = 'lesson_progress';

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'is_completed' => 'boolean',
            'completed_at' => 'immutable_datetime',
            'last_accessed_at' => 'immutable_datetime',
            'last_position_seconds' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id', 'id');
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'lesson_id', 'id');
    }

    public function lastRevision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'last_revision_id', 'id');
    }

    public function completedRevision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'completed_revision_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| enrollment() | BelongsTo → Enrollment | lesson_progress.enrollment_id | FK trên lesson_progress; SELECT enrollments WHERE id = enrollment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| lesson() | BelongsTo → Lesson | lesson_progress.lesson_id | FK trên lesson_progress; SELECT lessons WHERE id = lesson_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| lastRevision() | BelongsTo → CourseRevision | lesson_progress.last_revision_id | FK trên lesson_progress; SELECT course_revisions WHERE id = last_revision_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| completedRevision() | BelongsTo → CourseRevision | lesson_progress.completed_revision_id | FK trên lesson_progress; SELECT course_revisions WHERE id = completed_revision_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Enrollment` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\LessonProgress::query()->with('enrollment')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->enrollment;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `LessonProgress`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

is_completed boolean; manual group đầy đủ, lastRevision null; completion không tự tính từ vị trí video; pair unique.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-review"></a>

### Bài 13. Review

#### A. Mục tiêu

`app/Models/Review.php` đại diện `reviews`: Rating/comment và moderation. OPEN lifecycle: trait SoftDeletes dùng đọc lọc; delete/restore mặc định KHÔNG được gọi khi chưa giải quyết CHECK. Code dưới là mapping hoàn chỉnh, chưa là triển khai xóa/khôi phục production. Public scope loại hidden. Enrollment unique, không course_id/user_id trực tiếp.

Liên quan: AuditLog, Enrollment, ReviewReport.

#### B. Đọc migration

Nguồn: `2026_11_17_120013_create_reviews_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| enrollment_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| rating | TINYINT UNSIGNED | Không | Không |  | integer |
| comment | TEXT | Có | NULL |  | Không cần cast riêng |
| status | VARCHAR(24) | Không | 'published' |  | Không cần cast riêng |
| deleted_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. OPEN lifecycle: trait SoftDeletes dùng đọc lọc; delete/restore mặc định KHÔNG được gọi khi chưa giải quyết CHECK. Code dưới là mapping hoàn chỉnh, chưa là triển khai xóa/khôi phục production. Public scope loại hidden. Enrollment unique, không course_id/user_id trực tiếp.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model Review --no-interaction
nvim app/Models/Review.php
```

`php artisan make:model` tạo lớp Eloquent `Review` tại `app/Models/Review.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Review extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'rating',
        'comment',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id', 'id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class, 'review_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'review_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `fillable=[rating,comment]`. Chỉ những cột liệt kê được fill/create/update từ mảng; actor/ownership/lifecycle không nằm allowlist.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `SoftDeletes`: truy vấn bình thường bỏ deleted_at khác NULL; lịch sử dùng withTrashed có kiểm quyền. Không forceDelete để dọn dữ liệu. Riêng Review dừng delete/restore theo T02.

- `scopePublished`: lọc status published; kết hợp global SoftDeletes loại cả hidden/deleted khỏi rating. Không tự bỏ hidden khi owner cập nhật rating/comment.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| enrollment() | BelongsTo → Enrollment | reviews.enrollment_id | FK trên reviews; SELECT enrollments WHERE id = enrollment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| reports() | HasMany → ReviewReport | review_reports.review_id | FK trên review_reports; SELECT review_reports WHERE review_id = reviews.id; trả Collection, không có con thì rỗng. |
| auditLogs() | HasMany → AuditLog | audit_logs.review_id | FK trên audit_logs; SELECT audit_logs WHERE review_id = reviews.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Enrollment` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\Review::query()->with('enrollment')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->enrollment;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `Review`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Rating integer; enrollment.review đúng; published scope loại hidden; delete/restore test chờ T02, không coi lint là lifecycle pass.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-reviewreport"></a>

### Bài 14. ReviewReport

#### A. Mục tiêu

`app/Models/ReviewReport.php` đại diện `review_reports`: Báo cáo review và kết luận. Không unique (review_id,user_id) trong schema: không tự tuyên bố chỉ một report. Resolver nullable khi pending; resolved/dismissed cần resolver/time/resolution.

Liên quan: AuditLog, Review, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120014_create_review_reports_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| review_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| user_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| reason | TEXT | Không | Không |  | Không cần cast riêng |
| status | VARCHAR(24) | Không | 'pending' |  | Không cần cast riêng |
| resolved_by | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| resolved_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| resolution | TEXT | Có | NULL |  | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Không unique (review_id,user_id) trong schema: không tự tuyên bố chỉ một report. Resolver nullable khi pending; resolved/dismissed cần resolver/time/resolution.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model ReviewReport --no-interaction
nvim app/Models/ReviewReport.php
```

`php artisan make:model` tạo lớp Eloquent `ReviewReport` tại `app/Models/ReviewReport.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReviewReport extends Model
{
    protected $fillable = [
        'reason',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'review_id', 'id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'report_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `fillable=[reason]`. Chỉ những cột liệt kê được fill/create/update từ mảng; actor/ownership/lifecycle không nằm allowlist.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| review() | BelongsTo → Review | review_reports.review_id | FK trên review_reports; SELECT reviews WHERE id = review_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| reporter() | BelongsTo → User | review_reports.user_id | FK trên review_reports; SELECT users WHERE id = user_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| resolver() | BelongsTo → User | review_reports.resolved_by | FK trên review_reports; SELECT users WHERE id = resolved_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| auditLogs() | HasMany → AuditLog | audit_logs.report_id | FK trên audit_logs; SELECT audit_logs WHERE report_id = review_reports.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Review` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\ReviewReport::query()->with('review')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->review;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `ReviewReport`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Reporter khác resolver; pending resolver null; resolved cần resolution; không giả unique pair.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-order"></a>

### Bài 15. Order

#### A. Mục tiêu

`app/Models/Order.php` đại diện `orders`: Một course/đơn, snapshot giá. Một course, snapshot tiêu đề/giá/revision/người thụ hưởng. expires_at phải đúng created_at+30 phút, cùng microseconds. Không tạo order 0 cho free. paid cần winner và paid_at trong một UPDATE.

Liên quan: AuditLog, Course, CourseRevision, Payment, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120007_create_orders_table.php`, `2026_11_17_120021_add_settlement_and_currency_constraints.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| user_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| course_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| instructor_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| order_number | VARCHAR(50) | Không | Không |  | Không cần cast riêng |
| checkout_key | VARCHAR(100) | Không | Không |  | Không cần cast riêng |
| course_title | VARCHAR(255) | Không | Không |  | Không cần cast riêng |
| list_price | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| discount_amount | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| amount | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| currency | CHAR(3) | Không | 'VND' |  | Không cần cast riêng |
| status | VARCHAR(24) | Không | 'pending' |  | Không cần cast riêng |
| expires_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| settled_payment_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| paid_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| cancelled_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| expired_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| purchased_revision_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Một course, snapshot tiêu đề/giá/revision/người thụ hưởng. expires_at phải đúng created_at+30 phút, cùng microseconds. Không tạo order 0 cho free. paid cần winner và paid_at trong một UPDATE.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model Order --no-interaction
nvim app/Models/Order.php
```

`php artisan make:model` tạo lớp Eloquent `Order` tại `app/Models/Order.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'list_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'expires_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id', 'id');
    }

    public function purchasedRevision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'purchased_revision_id', 'id');
    }

    public function settledPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'settled_payment_id', 'id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'order_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| buyer() | BelongsTo → User | orders.user_id | FK trên orders; SELECT users WHERE id = user_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| course() | BelongsTo → Course | orders.course_id | FK trên orders; SELECT courses WHERE id = course_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| instructor() | BelongsTo → User | orders.instructor_id | FK trên orders; SELECT users WHERE id = instructor_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| purchasedRevision() | BelongsTo → CourseRevision | orders.purchased_revision_id | FK trên orders; SELECT course_revisions WHERE id = purchased_revision_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| settledPayment() | BelongsTo → Payment | orders.settled_payment_id | FK trên orders; SELECT payments WHERE id = settled_payment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| payments() | HasMany → Payment | payments.order_id | FK trên payments; SELECT payments WHERE order_id = orders.id; trả Collection, không có con thì rỗng. |
| auditLogs() | HasMany → AuditLog | audit_logs.order_id | FK trên audit_logs; SELECT audit_logs WHERE order_id = orders.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `User` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\Order::query()->with('buyer')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->buyer;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `Order`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Buyer khác instructor; purchasedRevision đúng; pending winner null; deadline đúng 30 phút tới microseconds; inverse payments sau G3.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-payment"></a>

### Bài 16. Payment

#### A. Mục tiêu

`app/Models/Payment.php` đại diện `payments`: Nhiều attempts và đối soát. Một attempt thuộc order. order() khác settledOrder(): thứ hai null nếu attempt không được chọn. Success muộn chỉ đối soát, không tạo quyền bằng observer. IDs provider phân biệt hoa/thường theo collation, không lowercase.

Liên quan: AuditLog, EnrollmentGrant, Order, PaymentNotification, RevenueAllocation, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120008_create_payments_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| order_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| provider | VARCHAR(24) | Không | 'momo' |  | Không cần cast riêng |
| environment | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| merchant_account | VARCHAR(64) | Không | Không |  | Không cần cast riêng |
| request_id | VARCHAR(100) | Không | Không |  | Không cần cast riêng |
| provider_order_id | VARCHAR(200) | Không | Không |  | Không cần cast riêng |
| provider_transaction_id | VARCHAR(100) | Có | NULL |  | Không cần cast riêng |
| amount | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| currency | CHAR(3) | Không | 'VND' |  | Không cần cast riêng |
| status | VARCHAR(24) | Không | 'pending' |  | Không cần cast riêng |
| result_code | VARCHAR(30) | Có | NULL |  | Không cần cast riêng |
| verified_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| succeeded_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| provider_paid_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| verification_source | VARCHAR(24) | Có | NULL |  | Không cần cast riêng |
| reconciliation_status | VARCHAR(24) | Không | 'none' |  | Không cần cast riêng |
| next_reconcile_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| reconciled_by | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| reconciled_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| reconciliation_outcome | VARCHAR(40) | Có | NULL |  | Không cần cast riêng |
| reconciliation_reference | VARCHAR(200) | Có | NULL |  | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Một attempt thuộc order. order() khác settledOrder(): thứ hai null nếu attempt không được chọn. Success muộn chỉ đối soát, không tạo quyền bằng observer. IDs provider phân biệt hoa/thường theo collation, không lowercase.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model Payment --no-interaction
nvim app/Models/Payment.php
```

`php artisan make:model` tạo lớp Eloquent `Payment` tại `app/Models/Payment.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'verified_at' => 'immutable_datetime',
            'succeeded_at' => 'immutable_datetime',
            'provider_paid_at' => 'immutable_datetime',
            'next_reconcile_at' => 'immutable_datetime',
            'reconciled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function settledOrder(): HasOne
    {
        return $this->hasOne(Order::class, 'settled_payment_id', 'id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'id');
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by', 'id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(PaymentNotification::class, 'payment_id', 'id');
    }

    public function grant(): HasOne
    {
        return $this->hasOne(EnrollmentGrant::class, 'payment_id', 'id');
    }

    public function allocation(): HasOne
    {
        return $this->hasOne(RevenueAllocation::class, 'payment_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'payment_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| settledOrder() | HasOne → Order | orders.settled_payment_id | FK trên orders; SELECT orders WHERE settled_payment_id = payments.id LIMIT 1; unique/cardinality trong schema bảo đảm tối đa một. |
| order() | BelongsTo → Order | payments.order_id | FK trên payments; SELECT orders WHERE id = order_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| reconciler() | BelongsTo → User | payments.reconciled_by | FK trên payments; SELECT users WHERE id = reconciled_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| notifications() | HasMany → PaymentNotification | payment_notifications.payment_id | FK trên payment_notifications; SELECT payment_notifications WHERE payment_id = payments.id; trả Collection, không có con thì rỗng. |
| grant() | HasOne → EnrollmentGrant | enrollment_grants.payment_id | FK trên enrollment_grants; SELECT enrollment_grants WHERE payment_id = payments.id LIMIT 1; unique/cardinality trong schema bảo đảm tối đa một. |
| allocation() | HasOne → RevenueAllocation | revenue_allocations.payment_id | FK trên revenue_allocations; SELECT revenue_allocations WHERE payment_id = payments.id LIMIT 1; unique/cardinality trong schema bảo đảm tối đa một. |
| auditLogs() | HasMany → AuditLog | audit_logs.payment_id | FK trên audit_logs; SELECT audit_logs WHERE payment_id = payments.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Order` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\Payment::query()->with('order')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->order;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `Payment`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

order đúng, settledOrder null trước winner; succeeded không tự grant; provider identity có scope; FK winner cùng order.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-paymentnotification"></a>

### Bài 17. PaymentNotification

#### A. Mục tiêu

`app/Models/PaymentNotification.php` đại diện `payment_notifications`: Inbox webhook/query. Inbox lưu payload JSON, payment_id có thể null trước matching. applied cần valid+payment+processed_at. Không log payload nhạy cảm, không coi cast array là xác thực chữ ký.

Liên quan: AuditLog, Payment.

#### B. Đọc migration

Nguồn: `2026_11_17_120009_create_payment_notifications_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| payment_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| provider | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| environment | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| merchant_account | VARCHAR(64) | Không | Không |  | Không cần cast riêng |
| delivery_key | CHAR(64) | Không | Không |  | Không cần cast riêng |
| source | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| payload_hash | CHAR(64) | Không | Không |  | Không cần cast riêng |
| verification_status | VARCHAR(24) | Không | 'received' |  | Không cần cast riêng |
| processing_status | VARCHAR(24) | Không | 'pending' |  | Không cần cast riêng |
| received_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| processed_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| error_reason | TEXT | Có | NULL |  | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| payload | JSON | Không | Không |  | array |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Inbox lưu payload JSON, payment_id có thể null trước matching. applied cần valid+payment+processed_at. Không log payload nhạy cảm, không coi cast array là xác thực chữ ký.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model PaymentNotification --no-interaction
nvim app/Models/PaymentNotification.php
```

`php artisan make:model` tạo lớp Eloquent `PaymentNotification` tại `app/Models/PaymentNotification.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentNotification extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'payload',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'notification_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `$hidden`: payload. Chỉ hạn chế serialize; không tự kiểm quyền xem hoặc mã hóa ngoài cast đã khai báo.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| payment() | BelongsTo → Payment | payment_notifications.payment_id | FK trên payment_notifications; SELECT payments WHERE id = payment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| auditLogs() | HasMany → AuditLog | audit_logs.notification_id | FK trên audit_logs; SELECT audit_logs WHERE notification_id = payment_notifications.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Payment` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\PaymentNotification::query()->with('payment')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->payment;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `PaymentNotification`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Unmatched payment null; payload array hidden; applied cần valid+matched+processed_at; delivery duplicate từ chối.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-revenueallocation"></a>

### Bài 18. RevenueAllocation

#### A. Mục tiêu

`app/Models/RevenueAllocation.php` đại diện `revenue_allocations`: Phân chia exact và eligibility lịch sử. payment_id unique chống nhân doanh thu. unknown fee=NULL khác confirmed 0. basis=instructor+platform; instructor half-up, platform remainder; rate và rounding_delta 6 chữ số. Không tính tiền float hoặc dùng collection sum không kiểm kiểu.

Liên quan: AuditLog, FinancialAdjustment, Payment, PayoutItem, RevenuePolicy, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120016_create_revenue_allocations_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| payment_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| instructor_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| policy_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| basis_amount | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| gateway_fee_amount | DECIMAL(19,2) | Có | NULL |  | decimal:2 |
| instructor_rate | DECIMAL(9,6) | Không | Không |  | decimal:6 |
| instructor_amount | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| platform_amount | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| rounding_delta | DECIMAL(19,6) | Không | Không |  | decimal:6 |
| currency | CHAR(3) | Không | 'VND' |  | Không cần cast riêng |
| recognized_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| eligible_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. payment_id unique chống nhân doanh thu. unknown fee=NULL khác confirmed 0. basis=instructor+platform; instructor half-up, platform remainder; rate và rounding_delta 6 chữ số. Không tính tiền float hoặc dùng collection sum không kiểm kiểu.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model RevenueAllocation --no-interaction
nvim app/Models/RevenueAllocation.php
```

`php artisan make:model` tạo lớp Eloquent `RevenueAllocation` tại `app/Models/RevenueAllocation.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RevenueAllocation extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'basis_amount' => 'decimal:2',
            'gateway_fee_amount' => 'decimal:2',
            'instructor_rate' => 'decimal:6',
            'instructor_amount' => 'decimal:2',
            'platform_amount' => 'decimal:2',
            'rounding_delta' => 'decimal:6',
            'recognized_at' => 'immutable_datetime',
            'eligible_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id', 'id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(RevenuePolicy::class, 'policy_id', 'id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(FinancialAdjustment::class, 'allocation_id', 'id');
    }

    public function payoutItems(): HasMany
    {
        return $this->hasMany(PayoutItem::class, 'allocation_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'allocation_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `UPDATED_AT = null`: bỏ updated_at nhưng giữ created_at tự động; không đặt timestamps=false. Không có updated_at không có nghĩa model tự bất biến.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| payment() | BelongsTo → Payment | revenue_allocations.payment_id | FK trên revenue_allocations; SELECT payments WHERE id = payment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| instructor() | BelongsTo → User | revenue_allocations.instructor_id | FK trên revenue_allocations; SELECT users WHERE id = instructor_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| policy() | BelongsTo → RevenuePolicy | revenue_allocations.policy_id | FK trên revenue_allocations; SELECT revenue_policies WHERE id = policy_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| adjustments() | HasMany → FinancialAdjustment | financial_adjustments.allocation_id | FK trên financial_adjustments; SELECT financial_adjustments WHERE allocation_id = revenue_allocations.id; trả Collection, không có con thì rỗng. |
| payoutItems() | HasMany → PayoutItem | payout_items.allocation_id | FK trên payout_items; SELECT payout_items WHERE allocation_id = revenue_allocations.id; trả Collection, không có con thì rỗng. |
| auditLogs() | HasMany → AuditLog | audit_logs.allocation_id | FK trên audit_logs; SELECT audit_logs WHERE allocation_id = revenue_allocations.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Payment` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\RevenueAllocation::query()->with('payment')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->payment;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `RevenueAllocation`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

payment.allocation đúng; NULL fee không biến 0; amount split 4+1=5, rate .7 và delta .5; một payment một allocation.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-financialadjustment"></a>

### Bài 19. FinancialAdjustment

#### A. Mục tiêu

`app/Models/FinancialAdjustment.php` đại diện `financial_adjustments`: Corrections/fee confirmation/reversal. reverses_id unique nullable: reversal một-một có hướng. Trigger cấm tự đảo mình; không tự bảo đảm toàn bộ giá trị là đối dấu original. Fee confirmation riêng, không sửa allocation. Không updated_at.

Liên quan: AuditLog, FinancialAdjustment, RevenueAllocation, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120017_create_financial_adjustments_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| allocation_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| reverses_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| idempotency_key | VARCHAR(100) | Không | Không |  | Không cần cast riêng |
| kind | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| instructor_delta | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| platform_delta | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| basis_delta | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| gateway_fee_delta | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| reason | TEXT | Không | Không |  | Không cần cast riêng |
| approved_by | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| approved_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| effective_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| evidence_key | VARCHAR(1024) | Không | Không |  | Không cần cast riêng |
| evidence_hash | CHAR(64) | Không | Không |  | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. reverses_id unique nullable: reversal một-một có hướng. Trigger cấm tự đảo mình; không tự bảo đảm toàn bộ giá trị là đối dấu original. Fee confirmation riêng, không sửa allocation. Không updated_at.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model FinancialAdjustment --no-interaction
nvim app/Models/FinancialAdjustment.php
```

`php artisan make:model` tạo lớp Eloquent `FinancialAdjustment` tại `app/Models/FinancialAdjustment.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FinancialAdjustment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $hidden = [
        'evidence_key',
        'evidence_hash',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'instructor_delta' => 'decimal:2',
            'platform_delta' => 'decimal:2',
            'basis_delta' => 'decimal:2',
            'gateway_fee_delta' => 'decimal:2',
            'approved_at' => 'immutable_datetime',
            'effective_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(RevenueAllocation::class, 'allocation_id', 'id');
    }

    public function reversedAdjustment(): BelongsTo
    {
        return $this->belongsTo(FinancialAdjustment::class, 'reverses_id', 'id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(FinancialAdjustment::class, 'reverses_id', 'id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'adjustment_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `UPDATED_AT = null`: bỏ updated_at nhưng giữ created_at tự động; không đặt timestamps=false. Không có updated_at không có nghĩa model tự bất biến.

- `$hidden`: evidence_key, evidence_hash. Chỉ hạn chế serialize; không tự kiểm quyền xem hoặc mã hóa ngoài cast đã khai báo.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| allocation() | BelongsTo → RevenueAllocation | financial_adjustments.allocation_id | FK trên financial_adjustments; SELECT revenue_allocations WHERE id = allocation_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| reversedAdjustment() | BelongsTo → FinancialAdjustment | financial_adjustments.reverses_id | FK trên financial_adjustments; SELECT financial_adjustments WHERE id = reverses_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| reversal() | HasOne → FinancialAdjustment | financial_adjustments.reverses_id | FK trên financial_adjustments; SELECT financial_adjustments WHERE reverses_id = financial_adjustments.id LIMIT 1; unique/cardinality trong schema bảo đảm tối đa một. |
| approver() | BelongsTo → User | financial_adjustments.approved_by | FK trên financial_adjustments; SELECT users WHERE id = approved_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| auditLogs() | HasMany → AuditLog | audit_logs.adjustment_id | FK trên audit_logs; SELECT audit_logs WHERE adjustment_id = financial_adjustments.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `RevenueAllocation` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\FinancialAdjustment::query()->with('allocation')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->allocation;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `FinancialAdjustment`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Original reversedAdjustment null; reversal inverse đúng; no updated_at; exact reversal/fee confirmation không sửa original.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-payout"></a>

### Bài 20. Payout

#### A. Mục tiêu

`app/Models/Payout.php` đại diện `payouts`: Chuyển khoản thủ công cùng Admin. Cùng Admin tạo/xác nhận, approved_at theo luồng; snapshot bank encrypted:array, proof hidden. requested/processing/unknown còn reserve; relation sum không bảo đảm số dư dưới concurrent writers.

Liên quan: AuditLog, PayoutItem, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120018_create_payouts_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| instructor_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| currency | CHAR(3) | Không | 'VND' |  | Không cần cast riêng |
| environment | VARCHAR(24) | Không | Không |  | Không cần cast riêng |
| payout_number | VARCHAR(50) | Không | Không |  | Không cần cast riêng |
| idempotency_key | VARCHAR(100) | Không | Không |  | Không cần cast riêng |
| amount | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| method | VARCHAR(40) | Không | 'manual_bank_transfer' |  | Không cần cast riêng |
| channel_account | VARCHAR(100) | Không | Không |  | Không cần cast riêng |
| external_reference | VARCHAR(200) | Có | NULL |  | Không cần cast riêng |
| destination_snapshot | TEXT | Không | Không |  | encrypted:array |
| status | VARCHAR(24) | Không | 'requested' |  | Không cần cast riêng |
| created_by | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| approved_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| confirmed_by | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| confirmed_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| paid_at | DATETIME(6) | Có | NULL |  | immutable_datetime |
| evidence_key | VARCHAR(1024) | Có | NULL |  | Không cần cast riêng |
| evidence_hash | CHAR(64) | Có | NULL |  | Không cần cast riêng |
| failure_reason | TEXT | Có | NULL |  | Không cần cast riêng |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| updated_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Cùng Admin tạo/xác nhận, approved_at theo luồng; snapshot bank encrypted:array, proof hidden. requested/processing/unknown còn reserve; relation sum không bảo đảm số dư dưới concurrent writers.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model Payout --no-interaction
nvim app/Models/Payout.php
```

`php artisan make:model` tạo lớp Eloquent `Payout` tại `app/Models/Payout.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payout extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'destination_snapshot',
        'evidence_key',
        'evidence_hash',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'approved_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'destination_snapshot' => 'encrypted:array',
        ];
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayoutItem::class, 'payout_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'payout_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `$hidden`: destination_snapshot, evidence_key, evidence_hash. Chỉ hạn chế serialize; không tự kiểm quyền xem hoặc mã hóa ngoài cast đã khai báo.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| instructor() | BelongsTo → User | payouts.instructor_id | FK trên payouts; SELECT users WHERE id = instructor_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| creator() | BelongsTo → User | payouts.created_by | FK trên payouts; SELECT users WHERE id = created_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| confirmer() | BelongsTo → User | payouts.confirmed_by | FK trên payouts; SELECT users WHERE id = confirmed_by LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| items() | HasMany → PayoutItem | payout_items.payout_id | FK trên payout_items; SELECT payout_items WHERE payout_id = payouts.id; trả Collection, không có con thì rỗng. |
| auditLogs() | HasMany → AuditLog | audit_logs.payout_id | FK trên audit_logs; SELECT audit_logs WHERE payout_id = payouts.id; trả Collection, không có con thì rỗng. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `User` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\Payout::query()->with('instructor')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->instructor;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `Payout`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Creator/confirmer đúng, encrypted array roundtrip + ciphertext raw khác plaintext, hidden; unknown giữ items; confirmed_by khác created_by bị từ chối.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-payoutitem"></a>

### Bài 21. PayoutItem

#### A. Mục tiêu

`app/Models/PayoutItem.php` đại diện `payout_items`: Khoản partial payout thuộc allocation. Model thực sự dù liên kết hai bảng: có id, amount, created_at và partial payout. Pair payout/allocation unique; allocation có nhiều items qua các payout. Không updated_at; không attach/detach/sync tùy tiện.

Liên quan: Payout, RevenueAllocation.

#### B. Đọc migration

Nguồn: `2026_11_17_120019_create_payout_items_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| payout_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| allocation_id | BIGINT UNSIGNED | Không | Không | FK | Không cần cast riêng |
| amount | DECIMAL(19,2) | Không | Không |  | decimal:2 |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. Model thực sự dù liên kết hai bảng: có id, amount, created_at và partial payout. Pair payout/allocation unique; allocation có nhiều items qua các payout. Không updated_at; không attach/detach/sync tùy tiện.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model PayoutItem --no-interaction
nvim app/Models/PayoutItem.php
```

`php artisan make:model` tạo lớp Eloquent `PayoutItem` tại `app/Models/PayoutItem.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutItem extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class, 'payout_id', 'id');
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(RevenueAllocation::class, 'allocation_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `UPDATED_AT = null`: bỏ updated_at nhưng giữ created_at tự động; không đặt timestamps=false. Không có updated_at không có nghĩa model tự bất biến.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| payout() | BelongsTo → Payout | payout_items.payout_id | FK trên payout_items; SELECT payouts WHERE id = payout_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| allocation() | BelongsTo → RevenueAllocation | payout_items.allocation_id | FK trên payout_items; SELECT revenue_allocations WHERE id = allocation_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `Payout` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\PayoutItem::query()->with('payout')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->payout;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `PayoutItem`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

Payout.items và allocation.payoutItems; partial cùng allocation khác payout; duplicate pair từ chối; no updated_at.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.


<a id="model-auditlog"></a>

### Bài 22. AuditLog

#### A. Mục tiêu

`app/Models/AuditLog.php` đại diện `audit_logs`: Lịch sử typed context, không sổ tiền. 18 FK typed gồm actor/subject, không polymorphic. Ít nhất một subject; actor nullable cho nguồn hệ thống. action/idempotency/time cùng context; không log heartbeat dày đặc hay secrets. Không updated_at.

Liên quan: Category, Course, CourseRevision, CourseSubmission, Enrollment, EnrollmentGrant, FinancialAdjustment, Lesson, Order, Payment, PaymentNotification, Payout, RevenueAllocation, RevenuePolicy, Review, ReviewReport, User.

#### B. Đọc migration

Nguồn: `2026_11_17_120020_create_audit_logs_table.php`. PK `id` BIGINT UNSIGNED tự tăng.

| Cột | Kiểu | Nullable | Default DB | Key | Cast |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED AUTO_INCREMENT | Không | Không | PK | Không cần cast riêng |
| actor_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| action | VARCHAR(80) | Không | Không |  | Không cần cast riêng |
| idempotency_key | VARCHAR(100) | Không | Không |  | Không cần cast riêng |
| correlation_key | VARCHAR(100) | Có | NULL |  | Không cần cast riêng |
| subject_user_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| category_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| course_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| revision_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| submission_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| order_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| payment_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| notification_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| enrollment_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| grant_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| lesson_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| review_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| report_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| policy_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| allocation_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| adjustment_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| payout_id | BIGINT UNSIGNED | Có | NULL | FK | Không cần cast riêng |
| from_status | VARCHAR(24) | Có | NULL |  | Không cần cast riêng |
| to_status | VARCHAR(24) | Có | NULL |  | Không cần cast riêng |
| reason | TEXT | Có | NULL |  | Không cần cast riêng |
| evidence_key | VARCHAR(1024) | Có | NULL |  | Không cần cast riêng |
| occurred_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| created_at | DATETIME(6) | Không | Không |  | immutable_datetime |
| before_data | JSON | Có | NULL |  | array |
| after_data | JSON | Có | NULL |  | array |


Unique/index/CHECK/trigger và ON DELETE/UPDATE: xem khai báo nguyên văn trong phụ lục của các file nguồn trên. Những ràng buộc không là cột không thể thay bằng $fillable. 18 FK typed gồm actor/subject, không polymorphic. Ít nhất một subject; actor nullable cho nguồn hệ thống. action/idempotency/time cùng context; không log heartbeat dày đặc hay secrets. Không updated_at.

#### C. File model hoàn chỉnh

**Tạo file khi bắt đầu bài này, rồi mở để viết code:**

```bash
php artisan make:model AuditLog --no-interaction
nvim app/Models/AuditLog.php
```

`php artisan make:model` tạo lớp Eloquent `AuditLog` tại `app/Models/AuditLog.php`; `--no-interaction` tắt câu hỏi tương tác. Lệnh không có `-m`, `-a`, `-f` nên không yêu cầu sinh migration, seeder hay factory. `nvim` mở file vừa tạo; thay toàn bộ khung bằng code dưới đây và lưu. Nếu file đã có từ lần thực hành trước, bỏ qua lệnh tạo và chỉ chạy lệnh mở file.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $hidden = [
        'before_data',
        'after_data',
        'evidence_key',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'before_data' => 'array',
            'after_data' => 'array',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id', 'id');
    }

    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'revision_id', 'id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(CourseSubmission::class, 'submission_id', 'id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(PaymentNotification::class, 'notification_id', 'id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id', 'id');
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(EnrollmentGrant::class, 'grant_id', 'id');
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'lesson_id', 'id');
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'review_id', 'id');
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ReviewReport::class, 'report_id', 'id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(RevenuePolicy::class, 'policy_id', 'id');
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(RevenueAllocation::class, 'allocation_id', 'id');
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(FinancialAdjustment::class, 'adjustment_id', 'id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class, 'payout_id', 'id');
    }
}
```


#### D. Giải thích thuộc tính và phương thức


- `namespace` và `use`: lớp nằm trong App\Models, imports chỉ các kiểu được sử dụng; không tạo query. Class kế thừa Model để có query/save và Eloquent mapping.

- Mass assignment: `guarded=['*']`. Dữ liệu được gán từng thuộc tính từ giá trị tin cậy; request không được dùng forceFill hoặc unguard.

- `casts()` trả mapping ở bảng cột trên: Laravel chuyển kiểu khi đọc/ghi; không validation, không tự sửa CHECK sai. Các string trạng thái giữ đúng allowlist migration; nullable giữ NULL. `dateFormat` bảo toàn microseconds.

- `UPDATED_AT = null`: bỏ updated_at nhưng giữ created_at tự động; không đặt timestamps=false. Không có updated_at không có nghĩa model tự bất biến.

- `$hidden`: before_data, after_data, evidence_key. Chỉ hạn chế serialize; không tự kiểm quyền xem hoặc mã hóa ngoài cast đã khai báo.


Mỗi method quan hệ sau có return type đúng; return trả builder, chưa truy vấn tới khi truy cập property/get/first/count:

| Method | Loại → model | FK thực tế | Giải thích và SQL khi dùng |
| --- | --- | --- | --- |
| actor() | BelongsTo → User | audit_logs.actor_id | FK trên audit_logs; SELECT users WHERE id = actor_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| subjectUser() | BelongsTo → User | audit_logs.subject_user_id | FK trên audit_logs; SELECT users WHERE id = subject_user_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| category() | BelongsTo → Category | audit_logs.category_id | FK trên audit_logs; SELECT categories WHERE id = category_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| course() | BelongsTo → Course | audit_logs.course_id | FK trên audit_logs; SELECT courses WHERE id = course_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| revision() | BelongsTo → CourseRevision | audit_logs.revision_id | FK trên audit_logs; SELECT course_revisions WHERE id = revision_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| submission() | BelongsTo → CourseSubmission | audit_logs.submission_id | FK trên audit_logs; SELECT course_submissions WHERE id = submission_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| order() | BelongsTo → Order | audit_logs.order_id | FK trên audit_logs; SELECT orders WHERE id = order_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| payment() | BelongsTo → Payment | audit_logs.payment_id | FK trên audit_logs; SELECT payments WHERE id = payment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| notification() | BelongsTo → PaymentNotification | audit_logs.notification_id | FK trên audit_logs; SELECT payment_notifications WHERE id = notification_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| enrollment() | BelongsTo → Enrollment | audit_logs.enrollment_id | FK trên audit_logs; SELECT enrollments WHERE id = enrollment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| grant() | BelongsTo → EnrollmentGrant | audit_logs.grant_id | FK trên audit_logs; SELECT enrollment_grants WHERE id = grant_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| lesson() | BelongsTo → Lesson | audit_logs.lesson_id | FK trên audit_logs; SELECT lessons WHERE id = lesson_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| review() | BelongsTo → Review | audit_logs.review_id | FK trên audit_logs; SELECT reviews WHERE id = review_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| report() | BelongsTo → ReviewReport | audit_logs.report_id | FK trên audit_logs; SELECT review_reports WHERE id = report_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| policy() | BelongsTo → RevenuePolicy | audit_logs.policy_id | FK trên audit_logs; SELECT revenue_policies WHERE id = policy_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| allocation() | BelongsTo → RevenueAllocation | audit_logs.allocation_id | FK trên audit_logs; SELECT revenue_allocations WHERE id = allocation_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| adjustment() | BelongsTo → FinancialAdjustment | audit_logs.adjustment_id | FK trên audit_logs; SELECT financial_adjustments WHERE id = adjustment_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |
| payout() | BelongsTo → Payout | audit_logs.payout_id | FK trên audit_logs; SELECT payouts WHERE id = payout_id LIMIT 1; có thể null nếu FK NULL hoặc soft-delete scope. |


#### E. Truy vấn đọc trong Tinker

Chỉ thực hiện sau khi model đích `User` đã có. Đây là **ví dụ đọc**, không cấp quyền nghiệp vụ hoặc tạo dữ liệu.

```php
$rows = \App\Models\AuditLog::query()->with('actor')->orderBy('id')->limit(5)->get();
$row = $rows->first();
$row?->actor;
```

with tải relation theo tập khóa; first() trên Collection không tạo SQL. `?->` tránh lỗi khi bảng chưa có dữ liệu. Với belongsTo/hasOne có thể null; hasMany là Collection. Không dump cả model tiền/người dùng lên log công khai.


#### F. Kiểm thử và checkpoint

Dùng fixture test và file Pest ở mục 7 với target `AuditLog`. Fixture gán đủ cột bắt buộc, tạo đúng FK; không sao chép cách ghi fixtures thành service nghiệp vụ. Kiểm riêng:

actor khác subjectUser; typed subjects; before/after arrays; at least one subject; immutable datetime, không updated_at.

- [ ] Đọc migration, cột, PK/FK và constraints trong phụ lục.
- [ ] Giải thích được fillable/guarded, casts và trait của bài.
- [ ] Tự tạo/sửa file đúng path, không tạo migration kèm theo.
- [ ] Lint file; kiểm các relation đã có model đích bằng Tinker đọc.
- [ ] Chạy test trên learnova_test; kiểm null, FK, cast và inverse.
- [ ] Gửi code/kết quả để review; giữ các inverse chưa đủ dependency ở checklist chưa hoàn thành.
- [ ] Chỉ qua bài tiếp khi đã hiểu và kiểm thử phần hiện tại thành công.

## 6. Quan hệ phức tạp: đọc đúng ý nghĩa trước khi ghi

### Course, CourseRevision và curriculum

Course.revisions là hasMany qua course_id; Course.publishedRevision là belongsTo qua published_revision_id. FK `(courses.id,published_revision_id) → (course_revisions.course_id,id)` chặn trỏ public sang khóa khác. Eloquent vẫn dùng PK id đơn. Không khai báo `$primaryKey = ['course_id','id']`, không thêm `where('course_id', $this->id)` trong relationship: khi eager load, model dùng xây query có thể chưa có id.

Section.course và Lesson.section/course là belongsTo. Composite FK lessons(section_id,course_id) giữ membership. Các relation này đọc vùng draft/anchors; public curriculum nằm content_snapshot. Grant.grantedRevision và Order.purchasedRevision giữ lịch sử, không pin việc học: học revision public hiện hành theo TD-08. Không viết `CourseRevision::lessons()` giả dựa vào JSON.

### Order, Payment và quyền học

```php
$order = \App\Models\Order::query()
    ->with(['buyer', 'purchasedRevision', 'payments', 'settledPayment'])
    ->orderBy('id')
    ->first();
$attempts = $order?->payments;
$winner = $order?->settledPayment;
```

Đây là truy vấn đọc sau G3: payments có thể nhiều; settledPayment tối đa một. Payment.order trỏ đơn nguồn, Payment.settledOrder chỉ có khi được chọn. FK ghép chặn winner khác order. Không có Order.enrollment FK trực tiếp nên không bịa belongsTo Enrollment qua order_id. Truy ngược quyền từ Payment.grant (unique payment_id) và Grant.enrollment; free có payment NULL, không thất bại relation.

Một payment succeeded chưa đủ cấp quyền: cần xác minh, đúng người/khóa/tiền, winner, deadline hoặc quyết định đối soát. Model relationships không chứng minh các điều kiện này. Transaction service tạo settlement/grant/allocation/audit nhất quán; không có code service đó trong sách này.

### Many-to-many và model trung gian

```php
$learner = \App\Models\User::query()->with('enrollments.course')->first();
$enrollments = $learner?->enrollments;
$payout = \App\Models\Payout::query()->with('items.allocation')->first();
$items = $payout?->items;
```

Enrollment có enrolled_at/started_at và grant/review/progress; PayoutItem có amount/id/created_at. Cả hai là domain entity, không pivot thuần. `belongsToMany` chỉ là lựa chọn đọc convenience nếu cần sau này, ví dụ **minh họa, chưa thêm vào class**:

```php
return $this->belongsToMany(
    \App\Models\RevenueAllocation::class,
    'payout_items',
    'payout_id',
    'allocation_id',
)->withPivot(['id', 'amount', 'created_at']);
```

Dòng này chỉ có nghĩa bên trong một method của Payout. Không withTimestamps() vì bảng thiếu updated_at. Không attach/detach/sync để chi tiền hoặc cấp quyền; chúng không biết balance, audit, eligibility. Chưa cần extends Pivot hay polymorphic.

### Tự tham chiếu và foreign key tùy biến

Category.parent/children dùng parent_id trong cùng bảng, không query đệ quy tự động mọi cấp. FinancialAdjustment.reversedAdjustment/reversal dùng reverses_id unique nullable: một original tối đa một row trực tiếp đảo nó. Unique không tự kiểm đủ quy tắc đảo tiền.

User có nhiều vai trò actor khác nhau trên các bảng: Course.instructor, Course.blockedBy; Submission.submitter/reviewer; Payout.creator/confirmer. Luôn truyền FK tương ứng instructor_id/blocked_by/submitted_by/reviewed_by/created_by/confirmed_by, không dùng user_id cho tất cả. AuditLog.actor khác subjectUser; không morphTo.

## 7. Thực hành tạo dữ liệu và Pest — không cần factory chưa hoàn thiện

### 7.1 Category: bài đầu chạy độc lập

**Tạo và mở file test riêng cho Category:**

```bash
php artisan make:test --pest CategoryRelationshipsTest --no-interaction
nvim tests/Feature/CategoryRelationshipsTest.php
```

`make:test` tạo Feature Test theo mặc định; `--pest` chọn cú pháp Pest, `--no-interaction` tắt câu hỏi. Kết quả là `tests/Feature/CategoryRelationshipsTest.php`. Không thêm `Feature/` vào tên test và không dùng `--unit` vì bài cần database. Nếu file đã tồn tại, chỉ mở bằng `nvim`, không tạo lại hoặc ghi đè bằng `--force`. Sau khi mở, thay khung bằng code đầy đủ bên dưới.

Bạn sửa Category.php theo bài 01. Chưa có Course/AuditLog thì không gọi courses/revisions/auditLogs. Tinker chỉ đọc: `\App\Models\Category::roots()->with('children')->get()`; roots lọc NULL, with tải children theo parent_id, get thực thi. Bảng rỗng trả Collection rỗng.

Để học INSERT an toàn, dùng test dưới, không tạo danh mục demo trong DB vận hành. **File đề xuất:** `tests/Feature/CategoryRelationshipsTest.php`. Đây là file mới khi bạn thực hành, không phải file đã được Agent tạo.

```php
<?php

use App\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
```

Giải thích lần lượt:

1. Imports là model, kiểu ngày và exception cần assert; DatabaseTransactions mở/rollback transaction cho từng test. Str::uuid tạo slug khác nhau, không dựa dữ liệu sẵn trong DB test.
2. create dùng fillable rồi INSERT; timestamps tự ghi. children()->create tự đặt parent_id từ root dù cột đó không mở cho input mass assignment. Đây không phải validation quyền đổi cha/cycle; test chỉ tạo node mới.
3. Hai root/two children phát hiện relationship trộn dữ liệu. with tải graph; findMany giới hạn hai root vừa tạo, keyBy giúp tìm từng root không lệ thuộc thứ tự DB. fresh reload child để không nhầm dữ liệu cache.
4. modelKeys kiểm đúng ID, is so danh tính model; không chỉ assert count=1 vì có thể trả sai child. Root parent NULL là hợp lệ.
5. Test mass assignment không dùng factory/unguard. Với AppServiceProvider hiện tại, trường ngoài allowlist bị bỏ qua. Nếu sau này bật preventSilentlyDiscardingAttributes thì đổi assertion sang MassAssignmentException, không tắt strictness cho tiện.
6. FK test chọn max+1 trong DB test độc lập; không dựa ID 999 có tồn tại hay không. Chỉ chạy test hẹp, không chạy writer khác cùng database test trong lúc kiểm.
7. Slug unique test qua Eloquent chứng minh model path bị constraint chặn. Dữ liệu rollback; không cần xóa bằng delete.

Chạy lệnh file path đã giải thích ở mục 3. Kỳ vọng **4 tests pass**; đây là kỳ vọng, không kết quả đã chạy. Lỗi thiếu table/connection thì dừng; không chạy migrate:fresh. Xong gửi code và output, chưa chuyển User nếu chưa hiểu parent/children.

### 7.2 Fixture dùng chung cho các bài tiếp theo

**Tạo thư mục và mở file helper khi tới bài User:**

```bash
mkdir -p tests/Support
nvim tests/Support/LearnovaGuideFixture.php
```

`mkdir -p` tạo thư mục `tests/Support` nếu chưa có, không báo lỗi nếu đã tồn tại. `nvim` mở một buffer mới nếu helper chưa có; chép toàn bộ code helper bên dưới rồi `:w` để tạo file trên đĩa. Đây là file chứa hàm hỗ trợ test, không phải model/test case nên không dùng `make:model` hoặc `make:test` cho file này. Nếu đã có helper thì đọc và cập nhật, không xóa nội dung cũ tùy tiện.

Để từng model có ví dụ tạo đủ cột/FK, dùng một helper chỉ dành cho test. File đề xuất khi bạn tới User: `tests/Support/LearnovaGuideFixture.php`. Nó không là Service/Repository và không là cách xử lý checkout thật. Hàm memoize `$get` chỉ tạo dependency cần thiết cho target; không tạo toàn bộ graph mỗi lần. **Không copy helper vào app hoặc chạy từ production Tinker.** CategoryFactory hiện rỗng nên chưa tái sử dụng; helper tường minh giúp học các trường required trước khi chuyển sang factories được duyệt.

`$insert` gán trực tiếp các giá trị do test định nghĩa, gọi saveOrFail rồi refresh để nhận default DB. Đây là lý do fixtures có thể tạo role/actor dù guarded; không dùng cơ chế này cho input request. `$get` giữ models theo key để hai quan hệ dùng cùng parent. User/Instructor/Admin là ba đối tượng khác nhau; các model khác chỉ tạo khi được yêu cầu.

```php
<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** @return array{root: Model, models: array<string, Model>} */
function learnovaGuideFixture(string $target): array
{
    $models = [];
    $stamp = '2026-11-18 00:00:00.000000';
    $key = (string) Str::uuid();

    /** @param class-string<Model> $class @param array<string, mixed> $attributes */
    $insert = function (string $class, array $attributes): Model {
        $model = new $class;
        foreach ($attributes as $column => $value) {
            $model->setAttribute($column, $value);
        }
        $model->saveOrFail();

        return $model->refresh();
    };

    $get = function (string $name) use (&$get, &$models, $insert, $stamp, $key): Model {
        if (isset($models[$name])) {
            return $models[$name];
        }

        if (in_array($name, ['User', 'Instructor', 'Admin'], true)) {
            $role = match ($name) {
                'Instructor' => 'instructor',
                'Admin' => 'admin',
                default => 'student',
            };
            return $models[$name] = $insert(\App\Models\User::class, [
                'name' => $name,
                'email' => '  '.strtoupper($name).'-'.$key.'@EXAMPLE.TEST  ',
                'password' => 'test-password-only',
                'role' => $role,
            ]);
        }

        $attributes = match ($name) {
            'Category' => ['name' => 'Lập trình', 'slug' => 'category-'.$key],
            'RevenuePolicy' => [
                'version' => ((int) \App\Models\RevenuePolicy::max('version')) + 1,
                'effective_from' => $stamp, 'instructor_rate' => '0.700000',
                'basis_rule' => 'net_paid_before_gateway_fee', 'fee_bearer' => 'platform',
                'fee_rule' => 'platform_absorbs_gateway_fee',
                'rounding_rule' => 'half_up_instructor_remainder_platform',
                'waiting_period_days' => 7, 'eligibility_basis' => 'payment_verified_at',
                'approved_by' => $get('Admin')->id, 'approved_at' => $stamp,
            ],
            'Course' => [
                'instructor_id' => $get('Instructor')->id, 'category_id' => $get('Category')->id,
                'title' => 'PHP căn bản', 'slug' => 'course-'.$key, 'price' => '0.00',
            ],
            'CourseRevision' => [
                'course_id' => $get('Course')->id, 'version_no' => 1, 'source_edit_version' => 1,
                'title' => 'PHP căn bản', 'category_id' => $get('Category')->id,
                'content_snapshot' => ['fixture' => true], 'snapshot_hash' => str_repeat('a', 64),
                'created_by' => $get('Instructor')->id,
            ],
            'Section' => ['course_id' => $get('Course')->id, 'title' => 'Mở đầu', 'order_index' => 1],
            'Lesson' => [
                'section_id' => $get('Section')->id, 'course_id' => $get('Course')->id,
                'title' => 'Biến', 'media_type' => 'text', 'order_index' => 1,
            ],
            'LessonAsset' => [
                'lesson_id' => $get('Lesson')->id, 'kind' => 'document', 'storage_disk' => 'local',
                'object_key' => 'test/'.$key.'.pdf', 'original_name' => 'lesson.pdf',
                'mime_type' => 'application/pdf', 'size_bytes' => 10,
                'sha256' => str_repeat('b', 64), 'order_index' => 1,
            ],
            'CourseSubmission' => [
                'course_id' => $get('Course')->id, 'revision_id' => $get('CourseRevision')->id,
                'submitted_by' => $get('Instructor')->id, 'submitted_at' => $stamp,
            ],
            'Enrollment' => [
                'user_id' => $get('User')->id, 'course_id' => $get('Course')->id,
                'enrolled_at' => $stamp,
            ],
            'EnrollmentGrant' => [
                'enrollment_id' => $get('Enrollment')->id, 'source' => 'free',
                'source_key' => 'free-'.$key, 'granted_at' => $stamp,
                'granted_revision_id' => $get('CourseRevision')->id,
            ],
            'LessonProgress' => [
                'enrollment_id' => $get('Enrollment')->id, 'lesson_id' => $get('Lesson')->id,
                'is_completed' => true, 'completed_at' => $stamp, 'completion_method' => 'manual',
                'completed_revision_id' => $get('CourseRevision')->id,
            ],
            'Review' => ['enrollment_id' => $get('Enrollment')->id, 'rating' => 5, 'comment' => 'Dễ hiểu'],
            'ReviewReport' => ['review_id' => $get('Review')->id, 'user_id' => $get('User')->id, 'reason' => 'Đề nghị kiểm tra'],
            'Order' => [
                'user_id' => $get('User')->id, 'instructor_id' => $get('Instructor')->id,
                'course_id' => $get('Course')->id, 'purchased_revision_id' => $get('CourseRevision')->id,
                'order_number' => 'order-'.$key, 'checkout_key' => $key, 'course_title' => 'PHP căn bản',
                'list_price' => '5.00', 'discount_amount' => '0.00', 'amount' => '5.00',
                'created_at' => $stamp, 'expires_at' => '2026-11-18 00:30:00.000000',
            ],
            'Payment' => [
                'order_id' => $get('Order')->id, 'environment' => 'sandbox',
                'merchant_account' => 'test-merchant', 'request_id' => $key,
                'provider_order_id' => 'attempt-'.$key, 'amount' => '5.00',
            ],
            'PaymentNotification' => [
                'provider' => 'momo', 'environment' => 'sandbox', 'merchant_account' => 'test-merchant',
                'delivery_key' => hash('sha256', $key), 'source' => 'ipn',
                'payload' => ['fixture' => true], 'payload_hash' => str_repeat('c', 64), 'received_at' => $stamp,
            ],
            'RevenueAllocation' => [
                'payment_id' => $get('Payment')->id, 'instructor_id' => $get('Instructor')->id,
                'policy_id' => $get('RevenuePolicy')->id, 'basis_amount' => '5.00',
                'gateway_fee_amount' => null, 'instructor_rate' => '0.700000',
                'instructor_amount' => '4.00', 'platform_amount' => '1.00', 'rounding_delta' => '0.500000',
                'recognized_at' => $stamp, 'eligible_at' => '2026-11-25 00:00:00.000000',
            ],
            'FinancialAdjustment' => [
                'allocation_id' => $get('RevenueAllocation')->id, 'idempotency_key' => $key,
                'kind' => 'gateway_fee_confirmation', 'instructor_delta' => '0.00',
                'platform_delta' => '0.00', 'basis_delta' => '0.00', 'gateway_fee_delta' => '0.00',
                'reason' => 'Xác nhận phí bằng 0', 'approved_by' => $get('Admin')->id,
                'approved_at' => $stamp, 'effective_at' => $stamp,
                'evidence_key' => 'test/fee-'.$key, 'evidence_hash' => str_repeat('d', 64),
            ],
            'Payout' => [
                'instructor_id' => $get('Instructor')->id, 'environment' => 'sandbox',
                'payout_number' => 'payout-'.$key, 'idempotency_key' => $key, 'amount' => '2.00',
                'channel_account' => 'test-source', 'destination_snapshot' => ['fixture' => true],
                'created_by' => $get('Admin')->id,
            ],
            'PayoutItem' => [
                'payout_id' => $get('Payout')->id, 'allocation_id' => $get('RevenueAllocation')->id, 'amount' => '2.00',
            ],
            'AuditLog' => [
                'actor_id' => $get('Admin')->id, 'subject_user_id' => $get('User')->id,
                'action' => 'user.locked', 'idempotency_key' => $key, 'occurred_at' => $stamp,
                'before_data' => ['status' => 'active'], 'after_data' => ['status' => 'locked'],
            ],
            default => throw new InvalidArgumentException('Unknown fixture target: '.$name),
        };

        if (in_array($name, ['EnrollmentGrant', 'LessonProgress', 'Review'], true)) {
            $get('CourseRevision');
            $course = $get('Course');
            $course->published_revision_id = $models['CourseRevision']->id;
            $course->status = 'published';
            $course->published_at = $stamp;
            $course->saveOrFail();
        }
        if (in_array($name, ['LessonProgress', 'Review'], true)) {
            $get('EnrollmentGrant');
            $enrollment = $get('Enrollment');
            $enrollment->started_at = $stamp;
            $enrollment->saveOrFail();
        }
        if ($name === 'Order') {
            $course = $get('Course');
            $course->price = '5.00';
            $course->published_revision_id = $get('CourseRevision')->id;
            $course->status = 'published';
            $course->published_at = $stamp;
            $course->saveOrFail();
        }
        if ($name === 'RevenueAllocation') {
            $payment = $get('Payment');
            $payment->status = 'succeeded';
            $payment->provider_transaction_id = 'transaction-'.$key;
            $payment->verified_at = $stamp;
            $payment->succeeded_at = $stamp;
            $payment->verification_source = 'query';
            $payment->saveOrFail();
            $order = $get('Order');
            $order->status = 'paid';
            $order->settled_payment_id = $payment->id;
            $order->paid_at = $stamp;
            $order->saveOrFail();
        }
        if ($name === 'AuditLog') {
            $user = $get('User');
            $user->status = 'locked';
            $user->saveOrFail();
        }

        $class = 'App\\Models\\'.$name;
        return $models[$name] = $insert($class, $attributes);
    };

    $root = $get($target);

    return ['root' => $root, 'models' => $models];
}
```

Snapshot/hash, payload/signature và destination ở đây chỉ là fixture tối thiểu kiểm mapping/casts, **không phải manifest public hoặc bằng chứng ngân hàng hợp lệ**. Allocation fixture chuẩn bị verified/winner nhưng không chạy full grant/audit workflow. Không dùng nó để chứng nhận nghiệp vụ checkout; mục đích là tránh test relationship phụ thuộc service chưa có. Từng model bài E có truy vấn đọc độc lập; việc tạo record thật phải qua service/Policy sau này. Helper không tự định nghĩa format nghiệp vụ cho những JSON đang chưa có contract chi tiết.

### 7.3 File test chung, chạy mỗi lần đúng target

**Tạo file test chung một lần, rồi mở để viết:**

```bash
php artisan make:test --pest LearnovaModelGuideTest --no-interaction
nvim tests/Feature/LearnovaModelGuideTest.php
```

Lệnh đầu tạo `tests/Feature/LearnovaModelGuideTest.php` theo cú pháp Pest; lệnh sau mở file. Thay khung bằng code của mục này. Các khối test ở mục 7.4 và 7.5 được thêm vào **cùng file** khi tới bước tương ứng, không chạy `make:test` thêm lần nữa và không thêm thẻ `<?php` thứ hai. Cần lưu helper ở mục 7.2 trước khi chạy test để `require_once` tìm được file.

File đề xuất `tests/Feature/LearnovaModelGuideTest.php`. Require helper tường minh, không cần chỉnh Tests autoload. Dataset bên dưới có đủ 22 model; **khi chưa viết hết model chỉ chạy filter tên target**, không chạy cả file. G0 dùng test Category riêng ở trên. HasFactory không được khai báo vì chưa có factory dùng được; đây là lựa chọn học tập có giải thích, không vô tình bỏ trait.

```php
<?php

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;

require_once __DIR__.'/../Support/LearnovaGuideFixture.php';

uses(DatabaseTransactions::class);

test('model guide persists and reloads a target', function (string $name): void {
    $fixture = learnovaGuideFixture($name);
    $model = $fixture['root']->fresh();

    $this->assertModelExists($model);
    expect($model->created_at)->toBeInstanceOf(CarbonImmutable::class);
    expect($model->getKey())->toBe($fixture['root']->getKey());

})->with([
    'Category' => ['Category'],
    'User' => ['User'],
    'RevenuePolicy' => ['RevenuePolicy'],
    'Course' => ['Course'],
    'CourseRevision' => ['CourseRevision'],
    'Section' => ['Section'],
    'Lesson' => ['Lesson'],
    'LessonAsset' => ['LessonAsset'],
    'CourseSubmission' => ['CourseSubmission'],
    'Enrollment' => ['Enrollment'],
    'EnrollmentGrant' => ['EnrollmentGrant'],
    'LessonProgress' => ['LessonProgress'],
    'Review' => ['Review'],
    'ReviewReport' => ['ReviewReport'],
    'Order' => ['Order'],
    'Payment' => ['Payment'],
    'PaymentNotification' => ['PaymentNotification'],
    'RevenueAllocation' => ['RevenueAllocation'],
    'FinancialAdjustment' => ['FinancialAdjustment'],
    'Payout' => ['Payout'],
    'PayoutItem' => ['PayoutItem'],
    'AuditLog' => ['AuditLog'],
]);
```

File trên là smoke test tạo/đọc và cast thời gian; không đủ nghiệm thu relationships. Phần tiếp theo bổ sung test từng FK để tránh chỉ biết save thành công. Mỗi hành vi đặc biệt có test riêng bên dưới; không nhồi service tests vào smoke test.

Ví dụ chạy đúng User: `php artisan test --compact tests/Feature/LearnovaModelGuideTest.php --filter='persists and reloads.*"User"'`. `--filter` là regex khớp tên dataset có dấu nháy, không khớp Instructor. Khi phiên bản runner hiển thị tên dataset khác, kiểm danh sách bằng `vendor/bin/pest tests/Feature/LearnovaModelGuideTest.php --list-tests` (chỉ liệt kê, không chạy test), rồi dùng tên hiện ra. Không bỏ filter và chạy cả file khi models chưa có. `--compact` giảm output, file path giới hạn suite.

### 7.4 Test từng FK và inverse (chỉ chạy đầy đủ sau G4)

Dán khối này **vào cuối file LearnovaModelGuideTest.php**, không thêm thẻ PHP thứ hai. Mỗi dataset là một FK logic với hai phương thức; 68 cặp tương đương 136 methods. Đây là kiểm relation thực thi, không chỉ Reflection kiểm method tồn tại.

Test tạo fixture child, lấy FK gốc làm expected, eager-load relation, kiểm id/class rồi inverse của parent. Nếu FK NULL, kiểm null là hành vi đúng nhưng **chưa chứng minh nhánh non-null**; checklist từng bài vẫn phải bổ sung nhánh optional có dữ liệu. Những ví dụ quan trọng ở mục 7.5. Không coi 68 datasets pass là hoàn thành mọi nhánh nghiệp vụ.

```php
test('model guide resolves a foreign key and its inverse', function (
    string $childClass,
    string $method,
    string $parentClass,
    string $inverse,
    string $foreignKey,
    string $inverseType,
): void {
    $child = learnovaGuideFixture($childClass)['root'];
    $expectedKey = $child->getAttribute($foreignKey);
    $loaded = $child->fresh([$method]);
    expect($loaded->relationLoaded($method))->toBeTrue();
    $parent = $loaded->getRelation($method);

    if ($expectedKey === null) {
        expect($parent)->toBeNull();
        return;
    }

    expect($parent)->toBeInstanceOf('App\\Models\\'.$parentClass);
    expect((string) $parent->getKey())->toBe((string) $expectedKey);
    $parent->load($inverse);
    $reverse = $parent->getRelation($inverse);

    if ($inverseType === 'hasOne') {
        expect($reverse->is($child))->toBeTrue();
    } else {
        expect($reverse->contains(fn ($item): bool => $item->is($child)))->toBeTrue();
    }
})->with([
    'Category.parent' => ['Category', 'parent', 'Category', 'children', 'parent_id', 'hasMany'],
    'Course.instructor' => ['Course', 'instructor', 'User', 'taughtCourses', 'instructor_id', 'hasMany'],
    'Course.category' => ['Course', 'category', 'Category', 'courses', 'category_id', 'hasMany'],
    'Course.blockedBy' => ['Course', 'blockedBy', 'User', 'blockedCourses', 'blocked_by', 'hasMany'],
    'Course.publishedRevision' => ['Course', 'publishedRevision', 'CourseRevision', 'publishedCourse', 'published_revision_id', 'hasOne'],
    'Section.course' => ['Section', 'course', 'Course', 'sections', 'course_id', 'hasMany'],
    'Lesson.section' => ['Lesson', 'section', 'Section', 'lessons', 'section_id', 'hasMany'],
    'Lesson.course' => ['Lesson', 'course', 'Course', 'lessons', 'course_id', 'hasMany'],
    'LessonAsset.lesson' => ['LessonAsset', 'lesson', 'Lesson', 'assets', 'lesson_id', 'hasMany'],
    'CourseRevision.course' => ['CourseRevision', 'course', 'Course', 'revisions', 'course_id', 'hasMany'],
    'CourseRevision.category' => ['CourseRevision', 'category', 'Category', 'revisions', 'category_id', 'hasMany'],
    'CourseRevision.creator' => ['CourseRevision', 'creator', 'User', 'createdRevisions', 'created_by', 'hasMany'],
    'CourseSubmission.course' => ['CourseSubmission', 'course', 'Course', 'submissions', 'course_id', 'hasMany'],
    'CourseSubmission.revision' => ['CourseSubmission', 'revision', 'CourseRevision', 'submission', 'revision_id', 'hasOne'],
    'CourseSubmission.submitter' => ['CourseSubmission', 'submitter', 'User', 'submittedCourseSubmissions', 'submitted_by', 'hasMany'],
    'CourseSubmission.reviewer' => ['CourseSubmission', 'reviewer', 'User', 'reviewedCourseSubmissions', 'reviewed_by', 'hasMany'],
    'Order.buyer' => ['Order', 'buyer', 'User', 'orders', 'user_id', 'hasMany'],
    'Order.course' => ['Order', 'course', 'Course', 'orders', 'course_id', 'hasMany'],
    'Order.instructor' => ['Order', 'instructor', 'User', 'soldOrders', 'instructor_id', 'hasMany'],
    'Order.purchasedRevision' => ['Order', 'purchasedRevision', 'CourseRevision', 'orders', 'purchased_revision_id', 'hasMany'],
    'Order.settledPayment' => ['Order', 'settledPayment', 'Payment', 'settledOrder', 'settled_payment_id', 'hasOne'],
    'Payment.order' => ['Payment', 'order', 'Order', 'payments', 'order_id', 'hasMany'],
    'Payment.reconciler' => ['Payment', 'reconciler', 'User', 'reconciledPayments', 'reconciled_by', 'hasMany'],
    'PaymentNotification.payment' => ['PaymentNotification', 'payment', 'Payment', 'notifications', 'payment_id', 'hasMany'],
    'Enrollment.learner' => ['Enrollment', 'learner', 'User', 'enrollments', 'user_id', 'hasMany'],
    'Enrollment.course' => ['Enrollment', 'course', 'Course', 'enrollments', 'course_id', 'hasMany'],
    'EnrollmentGrant.enrollment' => ['EnrollmentGrant', 'enrollment', 'Enrollment', 'grant', 'enrollment_id', 'hasOne'],
    'EnrollmentGrant.payment' => ['EnrollmentGrant', 'payment', 'Payment', 'grant', 'payment_id', 'hasOne'],
    'EnrollmentGrant.grantedRevision' => ['EnrollmentGrant', 'grantedRevision', 'CourseRevision', 'grants', 'granted_revision_id', 'hasMany'],
    'EnrollmentGrant.revoker' => ['EnrollmentGrant', 'revoker', 'User', 'revokedGrants', 'revoked_by', 'hasMany'],
    'LessonProgress.enrollment' => ['LessonProgress', 'enrollment', 'Enrollment', 'progress', 'enrollment_id', 'hasMany'],
    'LessonProgress.lesson' => ['LessonProgress', 'lesson', 'Lesson', 'progress', 'lesson_id', 'hasMany'],
    'LessonProgress.lastRevision' => ['LessonProgress', 'lastRevision', 'CourseRevision', 'lastSeenProgress', 'last_revision_id', 'hasMany'],
    'LessonProgress.completedRevision' => ['LessonProgress', 'completedRevision', 'CourseRevision', 'completedProgress', 'completed_revision_id', 'hasMany'],
    'Review.enrollment' => ['Review', 'enrollment', 'Enrollment', 'review', 'enrollment_id', 'hasOne'],
    'ReviewReport.review' => ['ReviewReport', 'review', 'Review', 'reports', 'review_id', 'hasMany'],
    'ReviewReport.reporter' => ['ReviewReport', 'reporter', 'User', 'reviewReports', 'user_id', 'hasMany'],
    'ReviewReport.resolver' => ['ReviewReport', 'resolver', 'User', 'resolvedReviewReports', 'resolved_by', 'hasMany'],
    'RevenuePolicy.approver' => ['RevenuePolicy', 'approver', 'User', 'approvedRevenuePolicies', 'approved_by', 'hasMany'],
    'RevenueAllocation.payment' => ['RevenueAllocation', 'payment', 'Payment', 'allocation', 'payment_id', 'hasOne'],
    'RevenueAllocation.instructor' => ['RevenueAllocation', 'instructor', 'User', 'revenueAllocations', 'instructor_id', 'hasMany'],
    'RevenueAllocation.policy' => ['RevenueAllocation', 'policy', 'RevenuePolicy', 'allocations', 'policy_id', 'hasMany'],
    'FinancialAdjustment.allocation' => ['FinancialAdjustment', 'allocation', 'RevenueAllocation', 'adjustments', 'allocation_id', 'hasMany'],
    'FinancialAdjustment.reversedAdjustment' => ['FinancialAdjustment', 'reversedAdjustment', 'FinancialAdjustment', 'reversal', 'reverses_id', 'hasOne'],
    'FinancialAdjustment.approver' => ['FinancialAdjustment', 'approver', 'User', 'approvedAdjustments', 'approved_by', 'hasMany'],
    'Payout.instructor' => ['Payout', 'instructor', 'User', 'payouts', 'instructor_id', 'hasMany'],
    'Payout.creator' => ['Payout', 'creator', 'User', 'createdPayouts', 'created_by', 'hasMany'],
    'Payout.confirmer' => ['Payout', 'confirmer', 'User', 'confirmedPayouts', 'confirmed_by', 'hasMany'],
    'PayoutItem.payout' => ['PayoutItem', 'payout', 'Payout', 'items', 'payout_id', 'hasMany'],
    'PayoutItem.allocation' => ['PayoutItem', 'allocation', 'RevenueAllocation', 'payoutItems', 'allocation_id', 'hasMany'],
    'AuditLog.actor' => ['AuditLog', 'actor', 'User', 'performedAuditLogs', 'actor_id', 'hasMany'],
    'AuditLog.subjectUser' => ['AuditLog', 'subjectUser', 'User', 'subjectAuditLogs', 'subject_user_id', 'hasMany'],
    'AuditLog.category' => ['AuditLog', 'category', 'Category', 'auditLogs', 'category_id', 'hasMany'],
    'AuditLog.course' => ['AuditLog', 'course', 'Course', 'auditLogs', 'course_id', 'hasMany'],
    'AuditLog.revision' => ['AuditLog', 'revision', 'CourseRevision', 'auditLogs', 'revision_id', 'hasMany'],
    'AuditLog.submission' => ['AuditLog', 'submission', 'CourseSubmission', 'auditLogs', 'submission_id', 'hasMany'],
    'AuditLog.order' => ['AuditLog', 'order', 'Order', 'auditLogs', 'order_id', 'hasMany'],
    'AuditLog.payment' => ['AuditLog', 'payment', 'Payment', 'auditLogs', 'payment_id', 'hasMany'],
    'AuditLog.notification' => ['AuditLog', 'notification', 'PaymentNotification', 'auditLogs', 'notification_id', 'hasMany'],
    'AuditLog.enrollment' => ['AuditLog', 'enrollment', 'Enrollment', 'auditLogs', 'enrollment_id', 'hasMany'],
    'AuditLog.grant' => ['AuditLog', 'grant', 'EnrollmentGrant', 'auditLogs', 'grant_id', 'hasMany'],
    'AuditLog.lesson' => ['AuditLog', 'lesson', 'Lesson', 'auditLogs', 'lesson_id', 'hasMany'],
    'AuditLog.review' => ['AuditLog', 'review', 'Review', 'auditLogs', 'review_id', 'hasMany'],
    'AuditLog.report' => ['AuditLog', 'report', 'ReviewReport', 'auditLogs', 'report_id', 'hasMany'],
    'AuditLog.policy' => ['AuditLog', 'policy', 'RevenuePolicy', 'auditLogs', 'policy_id', 'hasMany'],
    'AuditLog.allocation' => ['AuditLog', 'allocation', 'RevenueAllocation', 'auditLogs', 'allocation_id', 'hasMany'],
    'AuditLog.adjustment' => ['AuditLog', 'adjustment', 'FinancialAdjustment', 'auditLogs', 'adjustment_id', 'hasMany'],
    'AuditLog.payout' => ['AuditLog', 'payout', 'Payout', 'auditLogs', 'payout_id', 'hasMany'],
]);
```

Để kiểm một FK sau khi đủ model đích: `php artisan test --compact tests/Feature/LearnovaModelGuideTest.php --filter='foreign key.*Category.parent'`. Chấm trong regex có thể khớp bất kỳ ký tự; tên dataset ở đây duy nhất. Nên dùng `--list-tests` để thấy tên chính xác khi lọc các model tên gần nhau. Sau G4 chạy toàn bộ file để kiểm các inverse trước đó chưa có class đích.

### 7.5 Các test đặc thù — nối vào cùng file khi tới bài

Imports sử dụng tên class đầy đủ để chép mỗi test không cần đoán import. Các test sau dùng helper đã nêu. Không chạy lúc chưa có các model mà fixture cần.

```php
test('User normalizes email and protects password serialization', function (): void {
    $user = learnovaGuideFixture('User')['root'];
    $user->email = '  MIXED@EXAMPLE.TEST  ';
    $user->saveOrFail();
    $user->refresh();

    expect($user->email)->toBe('mixed@example.test');
    expect(\Illuminate\Support\Facades\Hash::check('test-password-only', $user->password))->toBeTrue();
    expect(array_key_exists('password', $user->toArray()))->toBeFalse();
    expect(array_key_exists('remember_token', $user->toArray()))->toBeFalse();
});

test('Course reads its public revision without replacing draft metadata', function (): void {
    $fixture = learnovaGuideFixture('CourseRevision');
    $revision = $fixture['root'];
    $course = $fixture['models']['Course'];
    $course->title = 'Draft mới chưa duyệt';
    $course->published_revision_id = $revision->id;
    $course->status = 'published';
    $course->published_at = '2026-11-18 00:00:00';
    $course->saveOrFail();
    $course = $course->fresh(['publishedRevision']);

    expect($course->title)->toBe('Draft mới chưa duyệt');
    expect($course->publishedRevision->title)->toBe('PHP căn bản');
    expect($revision->fresh(['publishedCourse'])->publishedCourse->is($course))->toBeTrue();
    expect($revision->content_snapshot)->toBe(['fixture' => true]);
});

test('Course effective price is an exact decimal string', function (): void {
    $course = learnovaGuideFixture('Course')['root'];
    expect($course->effective_price)->toBe('0.00');
    $course->price = '100000.00';
    $course->sale_price = '80000.00';
    $course->saveOrFail();

    expect($course->fresh()->effective_price)->toBe('80000.00');
});

test('Lesson cannot be associated with a section from a different course', function (): void {
    $lesson = learnovaGuideFixture('Lesson')['root'];
    $otherSection = learnovaGuideFixture('Section')['root'];
    $lesson->section()->associate($otherSection);

    expect(fn () => $lesson->saveOrFail())->toThrow(\Illuminate\Database\QueryException::class);
});

test('EnrollmentGrant restores the same identity and retains existing progress', function (): void {
    $fixture = learnovaGuideFixture('LessonProgress');
    $progress = $fixture['root'];
    $grant = $fixture['models']['EnrollmentGrant'];
    $admin = learnovaGuideFixture('Admin')['root'];
    $id = $grant->id;
    $grant->revoked_at = '2026-11-18 01:00:00';
    $grant->revoked_by = $admin->id;
    $grant->revocation_reason = 'Test revoke';
    $grant->saveOrFail();
    expect($grant->fresh(['revoker'])->revoker->is($admin))->toBeTrue();

    $grant->revoked_at = null;
    $grant->revoked_by = null;
    $grant->revocation_reason = null;
    $grant->saveOrFail();

    expect($grant->fresh()->id)->toBe($id);
    expect($progress->fresh()->is_completed)->toBeTrue();
    expect($progress->fresh(['completedRevision'])->completedRevision->id)
        ->toBe($fixture['models']['CourseRevision']->id);
});

test('Review published scope preserves moderation when the author edits content', function (): void {
    $review = learnovaGuideFixture('Review')['root'];
    $review->status = 'hidden';
    $review->saveOrFail();
    $review->update(['rating' => 4, 'comment' => 'Nội dung sửa']);

    expect($review->fresh()->status)->toBe('hidden');
    expect(\App\Models\Review::published()->whereKey($review->id)->exists())->toBeFalse();
});

test('Payment has one selected settlement distinct from its source order', function (): void {
    $fixture = learnovaGuideFixture('RevenueAllocation');
    $payment = $fixture['models']['Payment']->fresh(['order', 'settledOrder']);

    expect($payment->settledOrder->is($payment->order))->toBeTrue();
    expect($payment->order->settledPayment->is($payment))->toBeTrue();
    expect($fixture['root']->gateway_fee_amount)->toBeNull();
    expect($fixture['root']->instructor_amount)->toBe('4.00');
    expect($fixture['root']->platform_amount)->toBe('1.00');
    expect($fixture['root']->rounding_delta)->toBe('0.500000');
});

test('PaymentNotification can match a payment without applying its payload', function (): void {
    $notification = learnovaGuideFixture('PaymentNotification')['root'];
    $payment = learnovaGuideFixture('Payment')['root'];
    $notification->payment()->associate($payment);
    $notification->saveOrFail();

    expect($notification->fresh(['payment'])->payment->is($payment))->toBeTrue();
    expect($notification->processing_status)->toBe('pending');
    expect($notification->payload)->toBe(['fixture' => true]);
    expect(array_key_exists('payload', $notification->toArray()))->toBeFalse();
});

test('FinancialAdjustment links a reversal to the original fact', function (): void {
    $original = learnovaGuideFixture('FinancialAdjustment')['root'];
    $reversal = new \App\Models\FinancialAdjustment;
    $reversal->allocation_id = $original->allocation_id;
    $reversal->reverses_id = $original->id;
    $reversal->idempotency_key = (string) \Illuminate\Support\Str::uuid();
    $reversal->kind = 'reversal';
    $reversal->instructor_delta = '0.00';
    $reversal->platform_delta = '0.00';
    $reversal->basis_delta = '0.00';
    $reversal->gateway_fee_delta = '0.00';
    $reversal->reason = 'Reverse test zero-fee fact';
    $reversal->approved_by = $original->approved_by;
    $reversal->approved_at = '2026-11-18 01:00:00';
    $reversal->effective_at = '2026-11-18 01:00:00';
    $reversal->evidence_key = 'test/reversal';
    $reversal->evidence_hash = str_repeat('e', 64);
    $reversal->saveOrFail();

    expect($reversal->fresh(['reversedAdjustment'])->reversedAdjustment->is($original))->toBeTrue();
    expect($original->fresh(['reversal'])->reversal->is($reversal))->toBeTrue();
});

test('Payout encrypts its destination and hides it from serialization', function (): void {
    $payout = learnovaGuideFixture('Payout')['root'];

    expect($payout->destination_snapshot)->toBe(['fixture' => true]);
    expect($payout->getRawOriginal('destination_snapshot'))->not->toBe('{"fixture":true}');
    expect(array_key_exists('destination_snapshot', $payout->toArray()))->toBeFalse();
});

test('PayoutItem allows two partial payouts without losing the allocation relation', function (): void {
    $fixture = learnovaGuideFixture('PayoutItem');
    $first = $fixture['root'];
    $secondPayout = learnovaGuideFixture('Payout')['root'];
    $secondPayout->instructor_id = $fixture['models']['Instructor']->id;
    $secondPayout->saveOrFail();
    $second = new \App\Models\PayoutItem;
    $second->payout_id = $secondPayout->id;
    $second->allocation_id = $first->allocation_id;
    $second->amount = '2.00';
    $second->saveOrFail();
    $allocation = $fixture['models']['RevenueAllocation']->fresh(['payoutItems']);

    expect($allocation->payoutItems->pluck('id')->sort()->values()->all())
        ->toBe(collect([$first->id, $second->id])->sort()->values()->all());
    expect($second->fresh(['payout'])->payout->is($secondPayout))->toBeTrue();
});
```

Các test ghi trực tiếp nhằm kiểm persistence/mapping; ví dụ revoke không ghi audit, payout không lock balance nên **không thay thế integration tests service**. Chưa test đầy đủ moderation Review OPEN, payment signature, stale player, transaction concurrency, all nullable actor branches hoặc bank proof. Checklist chưa được đánh dấu xong chỉ vì smoke test pass.

### 7.6 Eager loading, N+1, mass assignment và lỗi thường gặp

Sau G0, thêm test sau vào CategoryRelationshipsTest.php nếu muốn quan sát query thực tế:

```php
test('CategoryRelationships uses bounded queries when loading children', function (): void {
    $ids = [];
    foreach (range(1, 3) as $number) {
        $root = \App\Models\Category::create(['name' => 'Root '.$number, 'slug' => (string) \Illuminate\Support\Str::uuid()]);
        $root->children()->create(['name' => 'Child', 'slug' => (string) \Illuminate\Support\Str::uuid()]);
        $ids[] = $root->id;
    }
    $connection = \Illuminate\Support\Facades\DB::connection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();

    try {
        $roots = \App\Models\Category::with('children')->whereKey($ids)->get();
        foreach ($roots as $root) {
            expect($root->children)->toHaveCount(1);
        }
        expect($connection->getQueryLog())->toHaveCount(2);
    } finally {
        $connection->disableQueryLog();
        $connection->flushQueryLog();
    }
});
```

Ba root: nếu bỏ with thì một SELECT roots + ba SELECT children = N+1. Với with có hai SELECT; query log chỉ bật sau fixture nên không đếm setup/transaction. Không bật query log toàn production vì giữ bindings/dữ liệu nhạy cảm trong bộ nhớ. Có thể dùng preventLazyLoading trong test riêng và khôi phục setting, nhưng không đổi AppServiceProvider trong task tài liệu.

| Lỗi | Nguyên nhân thường gặp | Cách xử lý đúng |
| --- | --- | --- |
| Class Database\Factories\CategoryFactory not found | Chưa mapping/factory hoàn chỉnh | P0 OPEN; không tạo autoload trùng; bài này chưa gọi factory() |
| Unknown column course_revision_id | Eloquent suy FK theo tên class | Truyền revision_id/granted_revision_id/purchased_revision_id đúng method |
| Table lesson_progresses missing | Tên bảng không đúng | Khai báo table lesson_progress ở LessonProgress |
| Unknown column updated_at | Bảng chỉ có created_at | UPDATED_AT=null; không thêm migration để chiều model |
| MassAssignmentException | Model guarded hoặc strict discard bật | Chỉ fill safe fields; actor/status gán có kiểm quyền; không guarded=[] |
| FK constraint fails | Parent thiếu, composite mismatch hoặc đang xóa history | Kiểm ID/ownership ở fixture; không tắt FK checks |
| CHECK constraint fails | Group trạng thái/time không cùng cập nhật | Đọc CHECK nguyên văn; sửa thao tác/fixture, không nới constraint tùy tiện |
| MAC invalid/decrypt fail | Payout chứa plaintext fixture cũ hoặc key khác | Không disable encryption; tạo ciphertext đúng qua cast ở DB test; điều tra dữ liệu thật riêng |
| Root parent null | Đây là trạng thái hợp lệ | Dùng ?-> hoặc kiểm null, không withDefault che dữ liệu |
| Relation User/Course null dù FK tồn tại | SoftDeletes scope loại parent | Dùng withTrashed trong truy vấn lịch sử được cấp quyền; không mở public content |
| could not find driver/connection refused | PHP chưa driver hoặc DB test chưa sẵn | Kiểm môi trường chạy; không sửa .env/migrate/reset để chữa tùy tiện |
| effective_price lỗi kiểu khi select id | Giá không được load | Select đủ price/sale_price trước accessor; không fallback 0 làm sai tiền |

## 8. Audit migration chi tiết (tham chiếu, không thực thi)

Mục B từng model đã liệt kê toàn bộ cột/type/null/default/cast. Dưới đây là **nguyên văn phương thức up() của 27 migration** để tra tất cả PK/FK/UNIQUE/index/CHECK/trigger và default/length/collation, kể cả bảng hạ tầng. Không copy các đoạn này vào Tinker; chúng là bằng chứng khảo sát, không lệnh được phép chạy.

Đọc `$table->unique` là uniqueness DB (hasOne cần nó khi FK đơn); `$table->index` chỉ tối ưu lookup, không bảo đảm uniqueness. Foreign key tự tạo index hỗ trợ nếu MySQL cần, không thêm index đơn trùng máy móc. RESTRICT cấm xóa/cập nhật khóa được tham chiếu; nó không chặn soft-delete vì soft-delete là UPDATE deleted_at. Parent_id NULL cho root; nhiều NULL trong unique nullable MySQL không bị coi là trùng.

Migration 120021 ngoài orders còn thêm ck_courses_currency cho courses. Các composite FK có local key id đơn trong Eloquent, DB bảo vệ tuple. Không có cột trạng thái category, không có updated_at ở revisions/policies/allocations/adjustments/items/audit. Không có ON DELETE cascade trên tiền/quyền; sessions.user_id là ngoại lệ duy nhất được khai báo.

### 2026_11_10_100450_create_user_table.php

```php
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique('uq_users_email');
            $table->string('password');
            $table->string('avatar', 1024)->nullable();
            $table->string('phone', 32)->nullable();
            $table->text('bio')->nullable();
            $table->text('experience')->nullable();
            $table->string('role', 20)->default('student');
            $table->string('status', 20)->default('active');
            $table->boolean('payouts_blocked')->default(false);
            $table->rememberToken();
            $table->dateTime('email_verified_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);

            $table->index(
                ['role', 'status', 'created_at'],
                'ix_users_role_status_created'
            );
        });

        DB::statement(<<<'SQL'
                ALTER TABLE users
                    ADD CONSTRAINT ck_users_role
                        CHECK (role IN ('student', 'instructor', 'admin')),
                    ADD CONSTRAINT ck_users_status
                        CHECK (status IN ('active', 'locked')),
                    ADD CONSTRAINT ck_users_payout_block
                        CHECK (payouts_blocked IN (0, 1))
            SQL);
    }
```

### 2026_11_10_101439_create_categories_table.php

```php
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
    }
```

### 2026_11_10_102000_create_courses_table.php

```php
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instructor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('slug')->unique('uq_courses_slug');
            $table->text('short_description')->nullable();
            $table->longText('description')->nullable();
            $table->text('objectives')->nullable();
            $table->text('prerequisites')->nullable();
            $table->string('level', 30)->nullable();
            $table->decimal('price', 19, 2)->default(0);
            $table->decimal('sale_price', 19, 2)->nullable();
            $table->char('currency', 3)->default('VND');
            $table->string('thumbnail', 1024)->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('content_version')->default(1);
            $table->dateTime('published_at', 6)->nullable();
            $table->unsignedBigInteger('published_revision_id')->nullable();
            $table->dateTime('blocked_at', 6)->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('block_reason')->nullable();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['instructor_id', 'status'], 'ix_courses_instructor_status');
            $table->index(['category_id', 'status', 'price'], 'ix_courses_category_status_price');
            $table->index(['status', 'published_at'], 'ix_courses_status_published');
            $table->index(['id', 'published_revision_id'], 'ix_courses_id_published_rev');
        });
        DB::statement("ALTER TABLE courses ADD CONSTRAINT ck_courses_status CHECK (status IN ('draft', 'published', 'unpublished')), ADD CONSTRAINT ck_courses_level CHECK (level IS NULL OR level IN ('beginner', 'intermediate', 'advanced')), ADD CONSTRAINT ck_courses_price CHECK (price >= 0 AND MOD(price, 1) = 0), ADD CONSTRAINT ck_courses_sale_price CHECK (sale_price IS NULL OR (sale_price > 0 AND sale_price < price AND MOD(sale_price, 1) = 0)), ADD CONSTRAINT ck_courses_content_version CHECK (content_version >= 1), ADD CONSTRAINT ck_courses_published_pointer CHECK (status <> 'published' OR published_revision_id IS NOT NULL), ADD CONSTRAINT ck_courses_block_group CHECK ((blocked_at IS NULL AND blocked_by IS NULL AND block_reason IS NULL) OR (blocked_at IS NOT NULL AND blocked_by IS NOT NULL AND block_reason IS NOT NULL AND CHAR_LENGTH(TRIM(block_reason)) > 0))");
    }
```

### 2026_11_10_103000_create_course_revisions_table.php

```php
    public function up(): void
    {
        Schema::create('course_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->unsignedInteger('source_edit_version');
            $table->string('title');
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('level', 30)->nullable();
            $table->string('thumbnail', 1024)->nullable();
            $table->json('content_snapshot');
            $table->char('snapshot_hash', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at', 6);
            $table->unique(['course_id', 'version_no'], 'uq_course_revisions_course_version');
            $table->unique(['course_id', 'id'], 'uq_course_revisions_course_id');
            $table->index(['category_id', 'level'], 'ix_course_revisions_category_level');
        });
        DB::statement("ALTER TABLE course_revisions ADD CONSTRAINT ck_course_revisions_version_no CHECK (version_no >= 1), ADD CONSTRAINT ck_course_revisions_source_edit_version CHECK (source_edit_version >= 1), ADD CONSTRAINT ck_course_revisions_level CHECK (level IS NULL OR level IN ('beginner', 'intermediate', 'advanced'))");
    }
```

### 2026_11_10_103601_add_published_revision_fk_to_courses.php

```php
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->foreign(['id', 'published_revision_id'], 'fk_courses_published_revision')
                ->references(['course_id', 'id'])->on('course_revisions')
                ->restrictOnDelete()->restrictOnUpdate();
        });
    }
```

### 2026_11_15_074819_complete_categories_table.php

```php
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete()->restrictOnUpdate();
            $table->string('name');
            $table->string('slug')->unique('uq_categories_slug');
            $table->text('description')->nullable();
            $table->dateTime('created_at', 6)->change();
            $table->dateTime('updated_at', 6)->change();
        });

        DB::unprepared("CREATE TRIGGER categories_no_self_parent_insert AFTER INSERT ON categories FOR EACH ROW BEGIN IF NEW.parent_id = NEW.id THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A category cannot be its own parent'; END IF; END");
        DB::unprepared("CREATE TRIGGER categories_no_self_parent_update BEFORE UPDATE ON categories FOR EACH ROW BEGIN IF NEW.parent_id = NEW.id THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A category cannot be its own parent'; END IF; END");
    }
```

### 2026_11_17_120001_create_password_reset_tokens_table.php

```php
    public function up(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->string('email', 255)->primary();
            $table->string('token', 255);
            $table->dateTime('created_at', 6)->nullable();
        });
    }
```

### 2026_11_17_120002_create_sessions_table.php

```php
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->string('id', 255)->collation('utf8mb4_0900_bin')->primary();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->unsignedInteger('last_activity');
            $table->index(['last_activity'], 'ix_sessions_1');
            $table->foreign(['user_id'], 'fk_sessions_1')->references(['id'])->on('users')->onDelete('cascade')->restrictOnUpdate();
        });
    }
```

### 2026_11_17_120003_create_sections_table.php

```php
    public function up(): void
    {
        Schema::create('sections', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->unsignedInteger('order_index');
            $table->dateTime('archived_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['course_id', 'order_index'], 'uq_sections_1');
            $table->unique(['id', 'course_id'], 'uq_sections_2');
            $table->foreign(['course_id'], 'fk_sections_1')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
        });
    }
```

### 2026_11_17_120004_create_lessons_table.php

```php
    public function up(): void
    {
        Schema::create('lessons', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('section_id');
            $table->unsignedBigInteger('course_id');
            $table->string('title', 255);
            $table->longText('content')->nullable();
            $table->string('media_type', 24);
            $table->unsignedInteger('duration')->default(0);
            $table->unsignedInteger('order_index');
            $table->dateTime('archived_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['section_id', 'order_index'], 'uq_lessons_1');
            $table->foreign(['section_id'], 'fk_lessons_1')->references(['id'])->on('sections')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id'], 'fk_lessons_2')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['section_id', 'course_id'], 'fk_lessons_3')->references(['id', 'course_id'])->on('sections')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE lessons ADD CONSTRAINT ck_lessons_1 CHECK (media_type IN (\'video\',\'text\'))');
    }
```

### 2026_11_17_120005_create_lesson_assets_table.php

```php
    public function up(): void
    {
        Schema::create('lesson_assets', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('lesson_id');
            $table->string('kind', 24);
            $table->string('storage_disk', 50);
            $table->string('object_key', 1024)->collation('utf8mb4_0900_bin');
            $table->string('object_version', 255)->collation('utf8mb4_0900_bin')->nullable();
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64)->collation('utf8mb4_0900_bin');
            $table->unsignedInteger('order_index');
            $table->dateTime('archived_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['lesson_id', 'order_index'], 'uq_lesson_assets_1');
            $table->foreign(['lesson_id'], 'fk_lesson_assets_1')->references(['id'])->on('lessons')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE lesson_assets ADD CONSTRAINT ck_lesson_assets_1 CHECK (kind IN (\'video\',\'document\'))');
    }
```

### 2026_11_17_120006_create_course_submissions_table.php

```php
    public function up(): void
    {
        Schema::create('course_submissions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('revision_id');
            $table->unsignedBigInteger('submitted_by');
            $table->string('status', 24)->default('pending');
            $table->dateTime('submitted_at', 6);
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->text('reason')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['revision_id'], 'uq_course_submissions_1');
            $table->index(['status', 'submitted_at'], 'ix_course_submissions_2');
            $table->foreign(['course_id'], 'fk_course_submissions_1')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['revision_id'], 'fk_course_submissions_2')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['submitted_by'], 'fk_course_submissions_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['reviewed_by'], 'fk_course_submissions_4')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id', 'revision_id'], 'fk_course_submissions_5')->references(['course_id', 'id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE course_submissions ADD CONSTRAINT ck_course_submissions_1 CHECK (status IN (\'pending\',\'approved\',\'rejected\')), ADD CONSTRAINT ck_course_submissions_2 CHECK ((status = \'pending\' AND reviewed_by IS NULL AND reviewed_at IS NULL AND reason IS NULL) OR (status IN (\'approved\',\'rejected\') AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)), ADD CONSTRAINT ck_course_submissions_3 CHECK (status <> \'rejected\' OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason)) > 0))');
    }
```

### 2026_11_17_120007_create_orders_table.php

```php
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('instructor_id');
            $table->string('order_number', 50)->collation('utf8mb4_0900_bin');
            $table->string('checkout_key', 100)->collation('utf8mb4_0900_bin');
            $table->string('course_title', 255);
            $table->decimal('list_price', 19, 2);
            $table->decimal('discount_amount', 19, 2);
            $table->decimal('amount', 19, 2);
            $table->char('currency', 3)->default('VND');
            $table->string('status', 24)->default('pending');
            $table->dateTime('expires_at', 6);
            $table->unsignedBigInteger('settled_payment_id')->nullable();
            $table->dateTime('paid_at', 6)->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->dateTime('expired_at', 6)->nullable();
            $table->unsignedBigInteger('purchased_revision_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['order_number'], 'uq_orders_1');
            $table->unique(['user_id', 'checkout_key'], 'uq_orders_2');
            $table->unique(['settled_payment_id'], 'uq_orders_3');
            $table->index(['user_id', 'created_at'], 'ix_orders_4');
            $table->index(['course_id', 'created_at'], 'ix_orders_5');
            $table->index(['status', 'expires_at'], 'ix_orders_6');
            $table->foreign(['user_id'], 'fk_orders_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id'], 'fk_orders_2')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['instructor_id'], 'fk_orders_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['purchased_revision_id'], 'fk_orders_4')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id', 'purchased_revision_id'], 'fk_orders_5')->references(['course_id', 'id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE orders ADD CONSTRAINT ck_orders_1 CHECK (MOD(list_price, 1) = 0 AND list_price > 0), ADD CONSTRAINT ck_orders_2 CHECK (MOD(discount_amount, 1) = 0 AND discount_amount >= 0), ADD CONSTRAINT ck_orders_3 CHECK (MOD(amount, 1) = 0 AND amount > 0), ADD CONSTRAINT ck_orders_4 CHECK (BINARY currency = BINARY \'VND\'), ADD CONSTRAINT ck_orders_5 CHECK (status IN (\'pending\',\'paid\',\'cancelled\',\'expired\')), ADD CONSTRAINT ck_orders_6 CHECK (amount = list_price - discount_amount AND discount_amount < list_price), ADD CONSTRAINT ck_orders_7 CHECK ((status = \'paid\' AND settled_payment_id IS NOT NULL AND paid_at IS NOT NULL) OR (status <> \'paid\' AND settled_payment_id IS NULL AND paid_at IS NULL)), ADD CONSTRAINT ck_orders_8 CHECK (expires_at = DATE_ADD(created_at, INTERVAL 30 MINUTE)), ADD CONSTRAINT ck_orders_9 CHECK ((status <> \'cancelled\' OR cancelled_at IS NOT NULL) AND (status <> \'expired\' OR expired_at IS NOT NULL)), ADD CONSTRAINT ck_orders_10 CHECK (user_id <> instructor_id)');
    }
```

### 2026_11_17_120008_create_payments_table.php

```php
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('provider', 24)->default('momo');
            $table->string('environment', 24);
            $table->string('merchant_account', 64)->collation('utf8mb4_0900_bin');
            $table->string('request_id', 100)->collation('utf8mb4_0900_bin');
            $table->string('provider_order_id', 200)->collation('utf8mb4_0900_bin');
            $table->string('provider_transaction_id', 100)->collation('utf8mb4_0900_bin')->nullable();
            $table->decimal('amount', 19, 2);
            $table->char('currency', 3)->default('VND');
            $table->string('status', 24)->default('pending');
            $table->string('result_code', 30)->nullable();
            $table->dateTime('verified_at', 6)->nullable();
            $table->dateTime('succeeded_at', 6)->nullable();
            $table->dateTime('provider_paid_at', 6)->nullable();
            $table->string('verification_source', 24)->nullable();
            $table->string('reconciliation_status', 24)->default('none');
            $table->dateTime('next_reconcile_at', 6)->nullable();
            $table->unsignedBigInteger('reconciled_by')->nullable();
            $table->dateTime('reconciled_at', 6)->nullable();
            $table->string('reconciliation_outcome', 40)->nullable();
            $table->string('reconciliation_reference', 200)->collation('utf8mb4_0900_bin')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['provider', 'environment', 'merchant_account', 'request_id'], 'uq_payments_1');
            $table->unique(['provider', 'environment', 'merchant_account', 'provider_order_id'], 'uq_payments_2');
            $table->unique(['provider', 'environment', 'merchant_account', 'provider_transaction_id'], 'uq_payments_3');
            $table->unique(['order_id', 'id'], 'uq_payments_4');
            $table->index(['order_id', 'status'], 'ix_payments_5');
            $table->index(['environment', 'status', 'succeeded_at'], 'ix_payments_6');
            $table->index(['reconciliation_status', 'next_reconcile_at'], 'ix_payments_7');
            $table->foreign(['order_id'], 'fk_payments_1')->references(['id'])->on('orders')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['reconciled_by'], 'fk_payments_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT ck_payments_1 CHECK (provider IN (\'momo\')), ADD CONSTRAINT ck_payments_2 CHECK (environment IN (\'sandbox\',\'production\')), ADD CONSTRAINT ck_payments_3 CHECK (MOD(amount, 1) = 0 AND amount > 0), ADD CONSTRAINT ck_payments_4 CHECK (BINARY currency = BINARY \'VND\'), ADD CONSTRAINT ck_payments_5 CHECK (status IN (\'pending\',\'processing\',\'unknown\',\'succeeded\',\'failed\')), ADD CONSTRAINT ck_payments_6 CHECK (verification_source IS NULL OR verification_source IN (\'ipn\',\'query\',\'reconciliation\')), ADD CONSTRAINT ck_payments_7 CHECK (reconciliation_status IN (\'none\',\'required\',\'resolved\')), ADD CONSTRAINT ck_payments_8 CHECK (status <> \'succeeded\' OR (verified_at IS NOT NULL AND succeeded_at IS NOT NULL AND provider_transaction_id IS NOT NULL AND verification_source IS NOT NULL)), ADD CONSTRAINT ck_payments_9 CHECK ((reconciliation_status = \'resolved\' AND reconciled_by IS NOT NULL AND reconciled_at IS NOT NULL AND reconciliation_outcome IS NOT NULL AND reconciliation_reference IS NOT NULL) OR (reconciliation_status <> \'resolved\' AND reconciled_by IS NULL AND reconciled_at IS NULL AND reconciliation_outcome IS NULL AND reconciliation_reference IS NULL)), ADD CONSTRAINT ck_payments_10 CHECK (reconciliation_outcome IS NULL OR reconciliation_outcome IN (\'settled\',\'confirmed_failed\',\'duplicate_resolved_external\',\'reversal_resolved_external\',\'no_change\'))');
    }
```

### 2026_11_17_120009_create_payment_notifications_table.php

```php
    public function up(): void
    {
        Schema::create('payment_notifications', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('provider', 24)->collation('utf8mb4_0900_bin');
            $table->string('environment', 24);
            $table->string('merchant_account', 64)->collation('utf8mb4_0900_bin');
            $table->char('delivery_key', 64)->collation('utf8mb4_0900_bin');
            $table->string('source', 24);
            $table->json('payload');
            $table->char('payload_hash', 64)->collation('utf8mb4_0900_bin');
            $table->string('verification_status', 24)->default('received');
            $table->string('processing_status', 24)->default('pending');
            $table->dateTime('received_at', 6);
            $table->dateTime('processed_at', 6)->nullable();
            $table->text('error_reason')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['provider', 'environment', 'merchant_account', 'delivery_key'], 'uq_payment_notifications_1');
            $table->index(['processing_status', 'received_at'], 'ix_payment_notifications_2');
            $table->index(['payment_id', 'received_at'], 'ix_payment_notifications_3');
            $table->foreign(['payment_id'], 'fk_payment_notifications_1')->references(['id'])->on('payments')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE payment_notifications ADD CONSTRAINT ck_payment_notifications_1 CHECK (environment IN (\'sandbox\',\'production\')), ADD CONSTRAINT ck_payment_notifications_2 CHECK (source IN (\'ipn\',\'query\',\'reconciliation\')), ADD CONSTRAINT ck_payment_notifications_3 CHECK (verification_status IN (\'received\',\'valid\',\'invalid\')), ADD CONSTRAINT ck_payment_notifications_4 CHECK (processing_status IN (\'pending\',\'applied\',\'rejected\')), ADD CONSTRAINT ck_payment_notifications_5 CHECK (processing_status <> \'applied\' OR (verification_status = \'valid\' AND payment_id IS NOT NULL AND processed_at IS NOT NULL)), ADD CONSTRAINT ck_payment_notifications_6 CHECK ((processing_status = \'pending\' AND processed_at IS NULL) OR (processing_status IN (\'applied\',\'rejected\') AND processed_at IS NOT NULL)), ADD CONSTRAINT ck_payment_notifications_7 CHECK (processing_status <> \'rejected\' OR (error_reason IS NOT NULL AND CHAR_LENGTH(TRIM(error_reason)) > 0))');
    }
```

### 2026_11_17_120010_create_enrollments_table.php

```php
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('course_id');
            $table->dateTime('enrolled_at', 6);
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['user_id', 'course_id'], 'uq_enrollments_1');
            $table->index(['course_id', 'enrolled_at'], 'ix_enrollments_2');
            $table->foreign(['user_id'], 'fk_enrollments_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id'], 'fk_enrollments_2')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
        });
    }
```

### 2026_11_17_120011_create_enrollment_grants_table.php

```php
    public function up(): void
    {
        Schema::create('enrollment_grants', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('source', 24);
            $table->string('source_key', 100)->collation('utf8mb4_0900_bin');
            $table->dateTime('granted_at', 6);
            $table->unsignedBigInteger('granted_revision_id');
            $table->dateTime('revoked_at', 6)->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['enrollment_id'], 'uq_enrollment_grants_1');
            $table->unique(['payment_id'], 'uq_enrollment_grants_2');
            $table->unique(['source', 'source_key'], 'uq_enrollment_grants_3');
            $table->foreign(['enrollment_id'], 'fk_enrollment_grants_1')->references(['id'])->on('enrollments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['payment_id'], 'fk_enrollment_grants_2')->references(['id'])->on('payments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['granted_revision_id'], 'fk_enrollment_grants_3')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['revoked_by'], 'fk_enrollment_grants_4')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE enrollment_grants ADD CONSTRAINT ck_enrollment_grants_1 CHECK (source IN (\'paid\',\'free\')), ADD CONSTRAINT ck_enrollment_grants_2 CHECK ((source = \'paid\' AND payment_id IS NOT NULL) OR (source = \'free\' AND payment_id IS NULL)), ADD CONSTRAINT ck_enrollment_grants_3 CHECK ((revoked_at IS NULL AND revoked_by IS NULL AND revocation_reason IS NULL) OR (revoked_at IS NOT NULL AND revoked_by IS NOT NULL AND revocation_reason IS NOT NULL)), ADD CONSTRAINT ck_enrollment_grants_4 CHECK (revocation_reason IS NULL OR CHAR_LENGTH(TRIM(revocation_reason)) > 0)');
    }
```

### 2026_11_17_120012_create_lesson_progress_table.php

```php
    public function up(): void
    {
        Schema::create('lesson_progress', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('lesson_id');
            $table->boolean('is_completed')->default(0);
            $table->dateTime('completed_at', 6)->nullable();
            $table->string('completion_method', 24)->nullable();
            $table->dateTime('last_accessed_at', 6)->nullable();
            $table->unsignedInteger('last_position_seconds')->default(0);
            $table->unsignedBigInteger('last_revision_id')->nullable();
            $table->unsignedBigInteger('completed_revision_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['enrollment_id', 'lesson_id'], 'uq_lesson_progress_1');
            $table->index(['enrollment_id', 'last_accessed_at'], 'ix_lesson_progress_2');
            $table->foreign(['enrollment_id'], 'fk_lesson_progress_1')->references(['id'])->on('enrollments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['lesson_id'], 'fk_lesson_progress_2')->references(['id'])->on('lessons')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['last_revision_id'], 'fk_lesson_progress_3')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['completed_revision_id'], 'fk_lesson_progress_4')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE lesson_progress ADD CONSTRAINT ck_lesson_progress_1 CHECK ((is_completed = 0 AND completed_at IS NULL AND completion_method IS NULL AND completed_revision_id IS NULL) OR (is_completed = 1 AND completed_at IS NOT NULL AND completion_method IS NOT NULL AND completion_method = \'manual\' AND completed_revision_id IS NOT NULL))');
    }
```

### 2026_11_17_120013_create_reviews_table.php

```php
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->string('status', 24)->default('published');
            $table->dateTime('deleted_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['enrollment_id'], 'uq_reviews_1');
            $table->index(['status', 'created_at'], 'ix_reviews_2');
            $table->foreign(['enrollment_id'], 'fk_reviews_1')->references(['id'])->on('enrollments')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT ck_reviews_1 CHECK (status IN (\'published\',\'hidden\',\'deleted\')), ADD CONSTRAINT ck_reviews_2 CHECK (rating BETWEEN 1 AND 5), ADD CONSTRAINT ck_reviews_3 CHECK ((status = \'deleted\' AND deleted_at IS NOT NULL) OR (status <> \'deleted\' AND deleted_at IS NULL))');
    }
```

### 2026_11_17_120014_create_review_reports_table.php

```php
    public function up(): void
    {
        Schema::create('review_reports', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('review_id');
            $table->unsignedBigInteger('user_id');
            $table->text('reason');
            $table->string('status', 24)->default('pending');
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->dateTime('resolved_at', 6)->nullable();
            $table->text('resolution')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['status', 'created_at'], 'ix_review_reports_1');
            $table->foreign(['review_id'], 'fk_review_reports_1')->references(['id'])->on('reviews')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['user_id'], 'fk_review_reports_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['resolved_by'], 'fk_review_reports_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE review_reports ADD CONSTRAINT ck_review_reports_1 CHECK (status IN (\'pending\',\'resolved\',\'dismissed\')), ADD CONSTRAINT ck_review_reports_2 CHECK (CHAR_LENGTH(TRIM(reason)) > 0), ADD CONSTRAINT ck_review_reports_3 CHECK ((status = \'pending\' AND resolved_by IS NULL AND resolved_at IS NULL AND resolution IS NULL) OR (status IN (\'resolved\',\'dismissed\') AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL AND resolution IS NOT NULL AND CHAR_LENGTH(TRIM(resolution)) > 0))');
    }
```

### 2026_11_17_120015_create_revenue_policies_table.php

```php
    public function up(): void
    {
        Schema::create('revenue_policies', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedInteger('version');
            $table->dateTime('effective_from', 6);
            $table->dateTime('effective_to', 6)->nullable();
            $table->decimal('instructor_rate', 9, 6);
            $table->string('basis_rule', 50);
            $table->string('fee_bearer', 24);
            $table->string('fee_rule', 50);
            $table->string('rounding_rule', 50);
            $table->unsignedInteger('waiting_period_days');
            $table->string('eligibility_basis', 24);
            $table->unsignedBigInteger('approved_by');
            $table->dateTime('approved_at', 6);
            $table->dateTime('created_at', 6);
            $table->unique(['version'], 'uq_revenue_policies_1');
            $table->index(['effective_from', 'effective_to'], 'ix_revenue_policies_2');
            $table->foreign(['approved_by'], 'fk_revenue_policies_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE revenue_policies ADD CONSTRAINT ck_revenue_policies_1 CHECK (basis_rule IN (\'net_paid_before_gateway_fee\')), ADD CONSTRAINT ck_revenue_policies_2 CHECK (fee_bearer IN (\'platform\')), ADD CONSTRAINT ck_revenue_policies_3 CHECK (fee_rule IN (\'platform_absorbs_gateway_fee\')), ADD CONSTRAINT ck_revenue_policies_4 CHECK (rounding_rule IN (\'half_up_instructor_remainder_platform\')), ADD CONSTRAINT ck_revenue_policies_5 CHECK (eligibility_basis IN (\'payment_verified_at\')), ADD CONSTRAINT ck_revenue_policies_6 CHECK (version >= 1), ADD CONSTRAINT ck_revenue_policies_7 CHECK (instructor_rate BETWEEN 0 AND 1), ADD CONSTRAINT ck_revenue_policies_8 CHECK (effective_to IS NULL OR effective_to > effective_from)');
    }
```

### 2026_11_17_120016_create_revenue_allocations_table.php

```php
    public function up(): void
    {
        Schema::create('revenue_allocations', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('instructor_id');
            $table->unsignedBigInteger('policy_id');
            $table->decimal('basis_amount', 19, 2);
            $table->decimal('gateway_fee_amount', 19, 2)->nullable();
            $table->decimal('instructor_rate', 9, 6);
            $table->decimal('instructor_amount', 19, 2);
            $table->decimal('platform_amount', 19, 2);
            $table->decimal('rounding_delta', 19, 6);
            $table->char('currency', 3)->default('VND');
            $table->dateTime('recognized_at', 6);
            $table->dateTime('eligible_at', 6);
            $table->dateTime('created_at', 6);
            $table->unique(['payment_id'], 'uq_revenue_allocations_1');
            $table->index(['instructor_id', 'currency', 'eligible_at'], 'ix_revenue_allocations_2');
            $table->foreign(['payment_id'], 'fk_revenue_allocations_1')->references(['id'])->on('payments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['instructor_id'], 'fk_revenue_allocations_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['policy_id'], 'fk_revenue_allocations_3')->references(['id'])->on('revenue_policies')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE revenue_allocations ADD CONSTRAINT ck_revenue_allocations_1 CHECK (MOD(basis_amount, 1) = 0 AND basis_amount > 0), ADD CONSTRAINT ck_revenue_allocations_2 CHECK (gateway_fee_amount IS NULL OR (MOD(gateway_fee_amount, 1) = 0 AND gateway_fee_amount >= 0)), ADD CONSTRAINT ck_revenue_allocations_3 CHECK (MOD(instructor_amount, 1) = 0 AND instructor_amount >= 0), ADD CONSTRAINT ck_revenue_allocations_4 CHECK (MOD(platform_amount, 1) = 0 AND platform_amount >= 0), ADD CONSTRAINT ck_revenue_allocations_5 CHECK (BINARY currency = BINARY \'VND\'), ADD CONSTRAINT ck_revenue_allocations_6 CHECK (instructor_rate BETWEEN 0 AND 1), ADD CONSTRAINT ck_revenue_allocations_7 CHECK (instructor_amount + platform_amount = basis_amount), ADD CONSTRAINT ck_revenue_allocations_8 CHECK (instructor_amount = ROUND(basis_amount * instructor_rate, 0)), ADD CONSTRAINT ck_revenue_allocations_9 CHECK (rounding_delta = instructor_amount - basis_amount * instructor_rate)');
    }
```

### 2026_11_17_120017_create_financial_adjustments_table.php

```php
    public function up(): void
    {
        Schema::create('financial_adjustments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('allocation_id');
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->string('idempotency_key', 100)->collation('utf8mb4_0900_bin');
            $table->string('kind', 24);
            $table->decimal('instructor_delta', 19, 2);
            $table->decimal('platform_delta', 19, 2);
            $table->decimal('basis_delta', 19, 2);
            $table->decimal('gateway_fee_delta', 19, 2);
            $table->text('reason');
            $table->unsignedBigInteger('approved_by');
            $table->dateTime('approved_at', 6);
            $table->dateTime('effective_at', 6);
            $table->string('evidence_key', 1024)->collation('utf8mb4_0900_bin');
            $table->char('evidence_hash', 64)->collation('utf8mb4_0900_bin');
            $table->dateTime('created_at', 6);
            $table->unique(['reverses_id'], 'uq_financial_adjustments_1');
            $table->unique(['idempotency_key'], 'uq_financial_adjustments_2');
            $table->index(['allocation_id', 'effective_at'], 'ix_financial_adjustments_3');
            $table->foreign(['allocation_id'], 'fk_financial_adjustments_1')->references(['id'])->on('revenue_allocations')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['reverses_id'], 'fk_financial_adjustments_2')->references(['id'])->on('financial_adjustments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['approved_by'], 'fk_financial_adjustments_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE financial_adjustments ADD CONSTRAINT ck_financial_adjustments_1 CHECK (kind IN (\'manual\',\'reversal\',\'gateway_fee_confirmation\')), ADD CONSTRAINT ck_financial_adjustments_2 CHECK (MOD(instructor_delta, 1) = 0), ADD CONSTRAINT ck_financial_adjustments_3 CHECK (MOD(platform_delta, 1) = 0), ADD CONSTRAINT ck_financial_adjustments_4 CHECK (MOD(basis_delta, 1) = 0), ADD CONSTRAINT ck_financial_adjustments_5 CHECK (MOD(gateway_fee_delta, 1) = 0), ADD CONSTRAINT ck_financial_adjustments_6 CHECK (instructor_delta + platform_delta = basis_delta), ADD CONSTRAINT ck_financial_adjustments_7 CHECK ((kind = \'reversal\' AND reverses_id IS NOT NULL) OR (kind <> \'reversal\' AND reverses_id IS NULL)), ADD CONSTRAINT ck_financial_adjustments_8 CHECK (CHAR_LENGTH(TRIM(reason)) > 0), ADD CONSTRAINT ck_financial_adjustments_9 CHECK (kind <> \'gateway_fee_confirmation\' OR (instructor_delta = 0 AND platform_delta = 0 AND basis_delta = 0 AND gateway_fee_delta >= 0))');
        DB::unprepared('CREATE TRIGGER adjustments_no_self_insert AFTER INSERT ON financial_adjustments FOR EACH ROW BEGIN IF NEW.reverses_id = NEW.id THEN SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'An adjustment cannot reverse itself\'; END IF; END');
        DB::unprepared('CREATE TRIGGER adjustments_no_self_update BEFORE UPDATE ON financial_adjustments FOR EACH ROW BEGIN IF NEW.reverses_id = NEW.id THEN SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'An adjustment cannot reverse itself\'; END IF; END');
    }
```

### 2026_11_17_120018_create_payouts_table.php

```php
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('instructor_id');
            $table->char('currency', 3)->default('VND');
            $table->string('environment', 24);
            $table->string('payout_number', 50)->collation('utf8mb4_0900_bin');
            $table->string('idempotency_key', 100)->collation('utf8mb4_0900_bin');
            $table->decimal('amount', 19, 2);
            $table->string('method', 40)->default('manual_bank_transfer');
            $table->string('channel_account', 100)->collation('utf8mb4_0900_bin');
            $table->string('external_reference', 200)->collation('utf8mb4_0900_bin')->nullable();
            $table->text('destination_snapshot');
            $table->string('status', 24)->default('requested');
            $table->unsignedBigInteger('created_by');
            $table->dateTime('approved_at', 6)->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->dateTime('confirmed_at', 6)->nullable();
            $table->dateTime('paid_at', 6)->nullable();
            $table->string('evidence_key', 1024)->collation('utf8mb4_0900_bin')->nullable();
            $table->char('evidence_hash', 64)->collation('utf8mb4_0900_bin')->nullable();
            $table->text('failure_reason')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['payout_number'], 'uq_payouts_1');
            $table->unique(['idempotency_key'], 'uq_payouts_2');
            $table->unique(['environment', 'method', 'channel_account', 'external_reference'], 'uq_payouts_3');
            $table->index(['instructor_id', 'environment', 'currency', 'status', 'created_at'], 'ix_payouts_4');
            $table->foreign(['instructor_id'], 'fk_payouts_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['created_by'], 'fk_payouts_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['confirmed_by'], 'fk_payouts_3')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE payouts ADD CONSTRAINT ck_payouts_1 CHECK (BINARY currency = BINARY \'VND\'), ADD CONSTRAINT ck_payouts_2 CHECK (environment IN (\'sandbox\',\'production\')), ADD CONSTRAINT ck_payouts_3 CHECK (MOD(amount, 1) = 0 AND amount > 0), ADD CONSTRAINT ck_payouts_4 CHECK (method IN (\'manual_bank_transfer\')), ADD CONSTRAINT ck_payouts_5 CHECK (status IN (\'requested\',\'processing\',\'unknown\',\'succeeded\',\'failed\',\'cancelled\')), ADD CONSTRAINT ck_payouts_6 CHECK (confirmed_by IS NULL OR confirmed_by = created_by), ADD CONSTRAINT ck_payouts_7 CHECK (status NOT IN (\'processing\',\'unknown\',\'succeeded\') OR approved_at IS NOT NULL), ADD CONSTRAINT ck_payouts_8 CHECK ((confirmed_by IS NULL AND confirmed_at IS NULL) OR (confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL)), ADD CONSTRAINT ck_payouts_9 CHECK (status <> \'succeeded\' OR (confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL AND paid_at IS NOT NULL AND external_reference IS NOT NULL AND CHAR_LENGTH(TRIM(external_reference)) > 0 AND evidence_key IS NOT NULL AND evidence_hash IS NOT NULL)), ADD CONSTRAINT ck_payouts_10 CHECK (status = \'succeeded\' OR paid_at IS NULL), ADD CONSTRAINT ck_payouts_11 CHECK (status NOT IN (\'failed\',\'cancelled\') OR (failure_reason IS NOT NULL AND CHAR_LENGTH(TRIM(failure_reason)) > 0))');
    }
```

### 2026_11_17_120019_create_payout_items_table.php

```php
    public function up(): void
    {
        Schema::create('payout_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('payout_id');
            $table->unsignedBigInteger('allocation_id');
            $table->decimal('amount', 19, 2);
            $table->dateTime('created_at', 6);
            $table->unique(['payout_id', 'allocation_id'], 'uq_payout_items_1');
            $table->foreign(['payout_id'], 'fk_payout_items_1')->references(['id'])->on('payouts')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['allocation_id'], 'fk_payout_items_2')->references(['id'])->on('revenue_allocations')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE payout_items ADD CONSTRAINT ck_payout_items_1 CHECK (MOD(amount, 1) = 0 AND amount > 0)');
    }
```

### 2026_11_17_120020_create_audit_logs_table.php

```php
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 80);
            $table->string('idempotency_key', 100)->collation('utf8mb4_0900_bin');
            $table->string('correlation_key', 100)->collation('utf8mb4_0900_bin')->nullable();
            $table->unsignedBigInteger('subject_user_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->unsignedBigInteger('revision_id')->nullable();
            $table->unsignedBigInteger('submission_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('notification_id')->nullable();
            $table->unsignedBigInteger('enrollment_id')->nullable();
            $table->unsignedBigInteger('grant_id')->nullable();
            $table->unsignedBigInteger('lesson_id')->nullable();
            $table->unsignedBigInteger('review_id')->nullable();
            $table->unsignedBigInteger('report_id')->nullable();
            $table->unsignedBigInteger('policy_id')->nullable();
            $table->unsignedBigInteger('allocation_id')->nullable();
            $table->unsignedBigInteger('adjustment_id')->nullable();
            $table->unsignedBigInteger('payout_id')->nullable();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('reason')->nullable();
            $table->string('evidence_key', 1024)->collation('utf8mb4_0900_bin')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->dateTime('occurred_at', 6);
            $table->dateTime('created_at', 6);
            $table->unique(['idempotency_key'], 'uq_audit_logs_1');
            $table->index(['action', 'occurred_at'], 'ix_audit_logs_2');
            $table->index(['course_id', 'occurred_at'], 'ix_audit_logs_3');
            $table->index(['actor_id', 'occurred_at'], 'ix_audit_logs_4');
            $table->index(['correlation_key'], 'ix_audit_logs_5');
            $table->foreign(['actor_id'], 'fk_audit_logs_1')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['subject_user_id'], 'fk_audit_logs_2')->references(['id'])->on('users')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['category_id'], 'fk_audit_logs_3')->references(['id'])->on('categories')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['course_id'], 'fk_audit_logs_4')->references(['id'])->on('courses')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['revision_id'], 'fk_audit_logs_5')->references(['id'])->on('course_revisions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['submission_id'], 'fk_audit_logs_6')->references(['id'])->on('course_submissions')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['order_id'], 'fk_audit_logs_7')->references(['id'])->on('orders')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['payment_id'], 'fk_audit_logs_8')->references(['id'])->on('payments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['notification_id'], 'fk_audit_logs_9')->references(['id'])->on('payment_notifications')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['enrollment_id'], 'fk_audit_logs_10')->references(['id'])->on('enrollments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['grant_id'], 'fk_audit_logs_11')->references(['id'])->on('enrollment_grants')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['lesson_id'], 'fk_audit_logs_12')->references(['id'])->on('lessons')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['review_id'], 'fk_audit_logs_13')->references(['id'])->on('reviews')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['report_id'], 'fk_audit_logs_14')->references(['id'])->on('review_reports')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['policy_id'], 'fk_audit_logs_15')->references(['id'])->on('revenue_policies')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['allocation_id'], 'fk_audit_logs_16')->references(['id'])->on('revenue_allocations')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['adjustment_id'], 'fk_audit_logs_17')->references(['id'])->on('financial_adjustments')->onDelete('restrict')->restrictOnUpdate();
            $table->foreign(['payout_id'], 'fk_audit_logs_18')->references(['id'])->on('payouts')->onDelete('restrict')->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE audit_logs ADD CONSTRAINT ck_audit_logs_1 CHECK (CHAR_LENGTH(TRIM(action)) > 0), ADD CONSTRAINT ck_audit_logs_2 CHECK (subject_user_id IS NOT NULL OR category_id IS NOT NULL OR course_id IS NOT NULL OR revision_id IS NOT NULL OR submission_id IS NOT NULL OR order_id IS NOT NULL OR payment_id IS NOT NULL OR notification_id IS NOT NULL OR enrollment_id IS NOT NULL OR grant_id IS NOT NULL OR lesson_id IS NOT NULL OR review_id IS NOT NULL OR report_id IS NOT NULL OR policy_id IS NOT NULL OR allocation_id IS NOT NULL OR adjustment_id IS NOT NULL OR payout_id IS NOT NULL)');
    }
```

### 2026_11_17_120021_add_settlement_and_currency_constraints.php

```php
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreign(['id', 'settled_payment_id'], 'fk_orders_settled_payment')->references(['order_id', 'id'])->on('payments')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE courses ADD CONSTRAINT ck_courses_currency CHECK (BINARY currency = BINARY 'VND')");
    }
```

## 9. Tiêu chí hoàn tất và giới hạn xác minh

- [ ] Thực hành từng bài theo thứ tự G0→G4, không chép toàn bộ trước khi hiểu.
- [ ] Từng FK có test đọc child→parent và parent→child; các optional FK có cả NULL/non-NULL, không chỉ happy path.
- [ ] Composite membership, timestamp-only, encrypted/decimal/JSON/date/bool casts có bằng chứng test thật.
- [ ] Quan hệ tới model học sau đã được quay lại kiểm; không còn class missing khi eager loading.
- [ ] Factory autoload được chủ dự án chọn nếu dùng factories; không sửa trùng.
- [ ] Review lifecycle T02 được quyết định và test riêng; chưa quyết định thì không gọi delete/restore.
- [ ] Không coi model relationships là authorization, payment verification, balance lock hay audit transaction.
- [ ] Có diff code tự viết, lint output và Pest output để mentor review trước chuyển nhóm.

Tài liệu đã khảo sát migrations, source/model hiện hữu, Composer và nghiệp vụ. Code trong sách chưa được ghi vào app và chưa chạy Eloquent trên MySQL. Không khẳng định schema đang chạy không drift, không khẳng định tất cả test pass hoặc full nghiệp vụ đã triển khai. Các kiểm tra tĩnh/lint nếu được ghi nhận ở bàn giao chỉ chứng minh cú pháp và đối chiếu khai báo, không chứng minh truy vấn hoặc transaction concurrency.

Không thay đổi Model, Migration, database, composer/config, factory/seeder, diagram, tài liệu nghiệp vụ hoặc kế hoạch cũ trong nhiệm vụ này. **Điểm bắt đầu: P0 đọc môi trường → bài 01 Category**, tự gõ, chạy test hẹp được phép và gửi kết quả trước khi sang User.

### Bằng chứng kiểm tra tài liệu

- Đã chạy `php -l` qua stdin cho 28 khối file PHP/test hoàn chỉnh: không lỗi cú pháp; không ghi file PHP vào repository và không chạy test.
- Đối chiếu tĩnh tất cả cột fillable/hidden/casts trong 22 class với khai báo migration: không có tên cột ngoài schema.
- 136 methods ứng với 68 liên kết FK domain hai chiều đều có căn cứ migration, kể cả 2 pointer composite. FK sessions.user_id được phân loại hạ tầng, cố ý không có model riêng.
- Đây không phải bằng chứng encryption, query hay MySQL constraints đã chạy thành công qua model; cần kiểm thử thực hành mới nghiệm thu các phần đó.
