# Kế hoạch Models & Relationships — Learnova MVP

**Trạng thái: kế hoạch để chủ dự án duyệt; chưa triển khai Model.** Khảo sát dựa trên code hiện tại, không lấy diagram cũ làm căn cứ. Nguồn nghiệp vụ duy nhất: [nghiệp vụ chính thức 17/11/2026](../NGHIEP_VU_LEARNOVA_MVP.md). [Database Final](../database/FINAL_DATABASE_SCHEMA.md) là tài liệu kỹ thuật đối chiếu; FK/nullable/unique trong kế hoạch được kiểm từ 27 migration thực tế.

## 1. Hiện trạng và giới hạn bằng chứng

- 27 migrations: 24 bảng ứng dụng/322 cột, gồm 22 bảng domain và 2 bảng hạ tầng; migrations là bảng framework thứ 25 khi chạy. Không có bảng pivot role, order_items, certificates, refunds, Sanctum.
- `app/Models/Category.php:7` là model duy nhất, class chưa có thuộc tính/quan hệ. `database/factories/CategoryFactory.php:18` trả array rỗng. Không có User hoặc các domain models còn lại.
- `app/` gồm model khung, controller nền và App/Volt providers. Chưa có service/Policy/Enum domain. `bootstrap/app.php` dùng cấu trúc Laravel mới, middleware/exceptions chưa tùy biến. Không tạo thêm architecture layer trong giai đoạn này.
- Laravel đã cài **12.69.1**, PHP CLI **8.5.12**, composer yêu cầu **^8.2**. Dockerfile nhắm **PHP 8.3-fpm**, không khẳng định patch version container hiện tại. Pest 3.8.7, plugin-laravel 3.2.0, Pint 1.30.4, Faker 1.24.1. Phiên bản lấy từ `composer show --direct` và `php -r`, không suy từ constraint.
- Cấu hình MySQL strict/utf8mb4; `phpunit.xml` force mysql/learnova_test. Session config mặc định file; auth guards/providers/password brokers đều rỗng (`config/auth.php:4–11`). User model riêng không tự làm đăng nhập hoạt động.
- `composer.json:29–38` thiếu PSR-4 `Database\Factories\`; read-only `class_exists(Database\Factories\CategoryFactory::class)` trả false. Cần bổ sung mapping trước test factory, chỉ sửa khi được duyệt.
- Test hiện có chủ yếu kiểm DB bằng query builder. MvpDatabaseIntegrityTest dùng DatabaseTransactions; CategorySchemaTest dùng LazilyRefreshDatabase. **Không chạy test hoặc query database trong khảo sát này**; không lặp kết quả lần trước thành chứng nhận models mới. Không khẳng định tối ưu query nếu chưa đo bằng quan hệ thực.
- `.ai/rules` không tồn tại khi khảo sát. Các file nguồn/diagram/nghiệp vụ giữ nguyên; chỉ tạo tài liệu này. Model implementation và acceptance test chưa hoàn thành.

### Đối chiếu nghiệp vụ chính thức với phạm vi model

| Căn cứ nghiệp vụ | Cột/bảng đã kiểm trong migration | Hệ quả khi viết model và giới hạn |
| --- | --- | --- |
| OD-11, §5: role đơn, học độc lập role | users.role; enrollments(user_id,course_id) unique; grants | Không belongsToMany roles; không scope learner loại Instructor có quyền học. Cấm tự mua và kiểm nghĩa vụ tài chính thuộc Policy/service. |
| §4, §10: một khóa/đơn, hạn 30 phút | orders.course_id, list_price, discount_amount, amount, expires_at; payments.order_id | Order.belongsTo(Course), Order.hasMany(Payment); không OrderItem. Model không tự gia hạn đơn khi save. |
| OD-01, §9: free, trọn đời, cùng grant khi restore | grant source/payment nullable, revoked_at/by/reason; audit_logs | Enrollment.hasOne(Grant); free không tạo order/payment giả; không expiry grant, không xóa progress khi revoke. |
| OD-02/04, §10: thành công muộn phải đối soát | payment reconciliation fields; order settled_payment_id; notifications | Tách attempts/winner; quan hệ không tự cấp grant/allocation. Không tạo observer auto-settle. |
| OD-07, §7: duyệt phiên bản public | revisions.content_snapshot; submissions; course public pointer | Revision snapshot bất biến; draft relations không đại diện nội dung đang công khai. |
| TD-08, §11: học revision hiện hành, giữ lịch sử mua | course public pointer; grant.granted_revision_id; order.purchased_revision_id; progress revision FKs | Không dùng revision mua làm bản học mặc định; progress theo lesson identity, chỉ manual completion; phần trăm tính từ tập bài trong snapshot hiện hành. |
| OD-03, §13: tỷ lệ chung 70/30, half-up, phí unknown | policies; allocations instructor_rate, rounding_delta, gateway_fee_amount nullable; adjustments.kind | Decimal string, không float; unknown khác 0; gateway_fee_confirmation là fact điều chỉnh, không ghi đè allocation. |
| OD-05/06, §14: cùng Admin, chờ 7 ngày, partial payout | allocation.eligible_at; payouts created_by/confirmed_by CHECK cùng người, approved_at, destination_snapshot, evidence; items.amount | PayoutItem là model riêng; snapshot mã hóa; số dư và reserve đồng thời cần transaction/locking ở service, không chỉ sum relation. |
| OD-08: private media | lesson_assets object_key/object_version; revision snapshot | Ẩn object references khi serialize; relationship không thay kiểm quyền hoặc signed URL. Không thêm preview/HLS model. |
| OD-09/10/12 | sessions/reset tokens; categories.parent_id; reviews/reports | Không Sanctum/Role pivot/Certificate/Favorites/InstructorApplication; category self relation; không threaded comments. |
| OD-13: giữ lịch sử | soft delete users/courses/reviews; archived_at nội dung; các FK lịch sử RESTRICT | Không cascade-delete bằng model events; truy vấn lịch sử có withTrashed khi cần, không mở quyền nội dung vì có dữ liệu lịch sử. |

Các số 30 phút, 7 ngày và 70/30 lấy từ §4 tài liệu chính thức, không từ diagram. Các chi tiết còn mở ở §17 (signed URL/session TTL, giới hạn cây, bàn giao Admin, nghĩa vụ tài chính...) không cần tự chốt để khai báo relationships; phải làm rõ trước service tương ứng.

## 2. Skills và phương pháp học

| Skill | Đã đọc/áp dụng | Cách dùng |
| --- | --- | --- |
| laravel-best-practices | SKILL và rules eloquent/security/architecture | Kiểu quan hệ chính xác, casts(), explicit FK, mass assignment, giữ model gọn |
| testing-best-practices | SKILL và rules isolation/test-data/naming/assertions/review | Pest, factories, test observable relations, test DB tách biệt, không mock query builder |
| tutor | SKILL | Plan→Explain→Code→Implement→Test→Review; bạn tự viết, xác minh từng nhóm trước đi tiếp |
| ponytail | SKILL | Không BaseModel/Repository/package/Service giả để chứa relationship; scope nhỏ nhưng đủ |
| infer-conventions | Có trong catalog, chưa áp dụng | Không cần tạo quy ước dự án mới cho nhiệm vụ này |
| Volt/Flux/Tailwind/UI và các plugin khác | Có trong catalog, không áp dụng | Không thuộc model phase |

Không cài skill/package hay thay cấu hình. User yêu cầu tạo kế hoạch và cung cấp code đầy đủ trong hướng dẫn nên ưu tiên yêu cầu đó so với mặc định tutor hạn chế code. Chỉ code mẫu nằm trong tài liệu; không ghi vào app. Boost search-docs không được expose, dù package Boost 2.7 đã cài: đã kiểm API trực tiếp trong framework installed (`HasRelationships`, `HasAttributes`, `HasTimestamps`, `SoftDeletes`, `HasFactory`).

## 3. Phase 1 — Database-to-Model mapping

Tất cả domain model dùng id BIGINT UNSIGNED auto-increment, `$primaryKey='id'`, `$keyType='int'`, `$incrementing=true` theo mặc định. Không khai báo lại nếu không cần. Bảng lesson_progress cần `$table = 'lesson_progress'` tường minh. Bảng audit không phải polymorphic: có FK typed riêng.


| Bảng | Model | Vai trò | PK | FK thực tế | Model liên quan | Lưu ý |
| --- | --- | --- | --- | --- | --- | --- |
| users | User | Danh tính, role đơn, profile và trạng thái | id | Không |  | Timestamps created_at/updated_at; SoftDeletes |
| categories | Category | Cây danh mục | id | (parent_id)→categories(id) | Category | Timestamps created_at/updated_at |
| courses | Course | Draft và giá thương mại, pointer public | id | (instructor_id)→users(id); (category_id)→categories(id); (blocked_by)→users(id); (id,published_revision_id)→course_revisions(course_id,id) | Category, CourseRevision, User | Timestamps created_at/updated_at; SoftDeletes |
| sections | Section | Chương trong draft | id | (course_id)→courses(id) | Course | Timestamps created_at/updated_at; archived_at, không SoftDeletes |
| lessons | Lesson | Bài học có identity ổn định | id | (section_id)→sections(id); (course_id)→courses(id); (section_id,course_id)→sections(id,course_id) | Course, Section | Timestamps created_at/updated_at; archived_at, không SoftDeletes |
| lesson_assets | LessonAsset | Tham chiếu private object/version | id | (lesson_id)→lessons(id) | Lesson | Timestamps created_at/updated_at; archived_at, không SoftDeletes |
| course_revisions | CourseRevision | Snapshot public bất biến | id | (course_id)→courses(id); (category_id)→categories(id); (created_by)→users(id) | Category, Course, User | Chỉ created_at; public const UPDATED_AT = null |
| course_submissions | CourseSubmission | Gửi và quyết định duyệt revision | id | (course_id)→courses(id); (revision_id)→course_revisions(id); (submitted_by)→users(id); (reviewed_by)→users(id); (course_id,revision_id)→course_revisions(course_id,id) | Course, CourseRevision, User | Timestamps created_at/updated_at |
| orders | Order | Một course/đơn, snapshot giá | id | (user_id)→users(id); (course_id)→courses(id); (instructor_id)→users(id); (purchased_revision_id)→course_revisions(id); (course_id,purchased_revision_id)→course_revisions(course_id,id); (id,settled_payment_id)→payments(order_id,id) | Course, CourseRevision, Payment, User | Timestamps created_at/updated_at |
| payments | Payment | Nhiều attempts và đối soát | id | (order_id)→orders(id); (reconciled_by)→users(id) | Order, User | Timestamps created_at/updated_at |
| payment_notifications | PaymentNotification | Inbox webhook/query | id | (payment_id)→payments(id) | Payment | Timestamps created_at/updated_at |
| enrollments | Enrollment | Identity user/course, started_at | id | (user_id)→users(id); (course_id)→courses(id) | Course, User | Timestamps created_at/updated_at |
| enrollment_grants | EnrollmentGrant | Quyền paid/free và revoke trên cùng grant | id | (enrollment_id)→enrollments(id); (payment_id)→payments(id); (granted_revision_id)→course_revisions(id); (revoked_by)→users(id) | CourseRevision, Enrollment, Payment, User | Timestamps created_at/updated_at |
| lesson_progress | LessonProgress | Manual completion theo bài | id | (enrollment_id)→enrollments(id); (lesson_id)→lessons(id); (last_revision_id)→course_revisions(id); (completed_revision_id)→course_revisions(id) | CourseRevision, Enrollment, Lesson | Timestamps created_at/updated_at; table tên số ít; completion manual |
| reviews | Review | Rating/comment và moderation | id | (enrollment_id)→enrollments(id) | Enrollment | Timestamps created_at/updated_at; SoftDeletes có gate Review ở §11 |
| review_reports | ReviewReport | Báo cáo review và kết luận | id | (review_id)→reviews(id); (user_id)→users(id); (resolved_by)→users(id) | Review, User | Timestamps created_at/updated_at |
| revenue_policies | RevenuePolicy | Policy global theo version | id | (approved_by)→users(id) | User | Chỉ created_at; public const UPDATED_AT = null |
| revenue_allocations | RevenueAllocation | Phân chia exact và eligibility lịch sử | id | (payment_id)→payments(id); (instructor_id)→users(id); (policy_id)→revenue_policies(id) | Payment, RevenuePolicy, User | Chỉ created_at; public const UPDATED_AT = null |
| financial_adjustments | FinancialAdjustment | Corrections/fee confirmation/reversal | id | (allocation_id)→revenue_allocations(id); (reverses_id)→financial_adjustments(id); (approved_by)→users(id) | FinancialAdjustment, RevenueAllocation, User | Chỉ created_at; public const UPDATED_AT = null |
| payouts | Payout | Chuyển khoản thủ công cùng Admin | id | (instructor_id)→users(id); (created_by)→users(id); (confirmed_by)→users(id) | User | Timestamps created_at/updated_at |
| payout_items | PayoutItem | Khoản partial payout thuộc allocation | id | (payout_id)→payouts(id); (allocation_id)→revenue_allocations(id) | Payout, RevenueAllocation | Chỉ created_at; public const UPDATED_AT = null |
| audit_logs | AuditLog | Lịch sử typed context, không sổ tiền | id | (actor_id)→users(id); (subject_user_id)→users(id); (category_id)→categories(id); (course_id)→courses(id); (revision_id)→course_revisions(id); (submission_id)→course_submissions(id); (order_id)→orders(id); (payment_id)→payments(id); (notification_id)→payment_notifications(id); (enrollment_id)→enrollments(id); (grant_id)→enrollment_grants(id); (lesson_id)→lessons(id); (review_id)→reviews(id); (report_id)→review_reports(id); (policy_id)→revenue_policies(id); (allocation_id)→revenue_allocations(id); (adjustment_id)→financial_adjustments(id); (payout_id)→payouts(id) | Category, Course, CourseRevision, CourseSubmission, Enrollment, EnrollmentGrant, FinancialAdjustment, Lesson, Order, Payment, PaymentNotification, Payout, RevenueAllocation, RevenuePolicy, Review, ReviewReport, User | Chỉ created_at; public const UPDATED_AT = null |

### Bảng hạ tầng không cần model riêng

| Bảng | PK/FK | Xử lý |
| --- | --- | --- |
| password_reset_tokens | email VARCHAR255 PK, token VARCHAR255, created_at nullable; không FK email | Laravel password broker dùng database token repository; không PasswordResetToken model |
| sessions | id VARCHAR255 PK, user_id nullable FK users DELETE CASCADE; payload, last_activity integer | Laravel session handler; không Session model ở scope này, không User::sessions bắt buộc |
| migrations | Framework tạo id/migration/batch | Migration repository; không Migration domain model |

Không thêm model OrderItem/InstructorProfile/Certificate/Role vì không có bảng tương ứng và không nằm nghiệp vụ đã chốt.

## 4. Phase 2 — Cấu trúc model và thuộc tính

Tất cả trong `app/Models`, namespace App\Models. User extends `Illuminate\Foundation\Auth\User as Authenticatable`; các model khác extends Eloquent Model. Return type quan hệ dùng BelongsTo/HasOne/HasMany cụ thể; không array/Collection giả. HasFactory thêm khi factory của nhóm được tạo và autoload đã sửa.

Quy ước đề xuất: `$dateFormat = 'Y-m-d H:i:s.u'`; mọi datetime được khai báo `immutable_datetime` trong casts() (gồm created_at/updated_at nếu có). DB luôn UTC; casts không tự đổi timezone nghiệp vụ. `$fillable` chỉ chứa đầu vào chỉnh sửa an toàn; IDs actor/owner, trạng thái tài chính, giá trị xác minh và lifecycle không mở cho request mass assignment. Model có `$guarded=['*']` được gán từng thuộc tính từ nguồn tin cậy ở tầng nghiệp vụ tương lai; không dùng `forceFill($request->all())`. Factory test được Laravel unguard có chủ đích, không lấy điều đó làm chuẩn production.

Không khai báo simultaneously fillable và guarded để “bảo vệ hai lớp”. Fillable không là validation/Policy/immutable guard; gán trực tiếp và Query Builder có thể bypass. Không thêm saved observer cấp grant/ghi tiền vì sẽ làm mất transaction boundary. Không tự tính balance hoặc authorize từ role trong model.


| Model | Mass assignment đề xuất | Casts đầy đủ theo cột hiện có | Hidden/serialization |
| --- | --- | --- | --- |
| User | fillable=[name,email,password,avatar,phone,bio,experience] | payouts_blocked: boolean; email_verified_at: immutable_datetime; deleted_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime; password: hashed | password,remember_token |
| Category | fillable=[name,slug,description] | created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| Course | fillable=[title,slug,short_description,description,objectives,prerequisites,level,thumbnail] | price: decimal:2; sale_price: decimal:2; content_version: integer; published_at: immutable_datetime; blocked_at: immutable_datetime; deleted_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| Section | fillable=[title,description] | order_index: integer; archived_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| Lesson | fillable=[title,content,media_type,duration] | duration: integer; order_index: integer; archived_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| LessonAsset | guarded=['*'] | size_bytes: integer; order_index: integer; archived_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | object_key,object_version |
| CourseRevision | guarded=['*'] | version_no: integer; source_edit_version: integer; content_snapshot: array; created_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| CourseSubmission | guarded=['*'] | submitted_at: immutable_datetime; reviewed_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| Order | guarded=['*'] | list_price: decimal:2; discount_amount: decimal:2; amount: decimal:2; expires_at: immutable_datetime; paid_at: immutable_datetime; cancelled_at: immutable_datetime; expired_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| Payment | guarded=['*'] | amount: decimal:2; verified_at: immutable_datetime; succeeded_at: immutable_datetime; provider_paid_at: immutable_datetime; next_reconcile_at: immutable_datetime; reconciled_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| PaymentNotification | guarded=['*'] | payload: array; received_at: immutable_datetime; processed_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | payload |
| Enrollment | guarded=['*'] | enrolled_at: immutable_datetime; started_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| EnrollmentGrant | guarded=['*'] | granted_at: immutable_datetime; revoked_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| LessonProgress | guarded=['*'] | is_completed: boolean; completed_at: immutable_datetime; last_accessed_at: immutable_datetime; last_position_seconds: integer; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| Review | fillable=[rating,comment] | rating: integer; deleted_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| ReviewReport | fillable=[reason] | resolved_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| RevenuePolicy | guarded=['*'] | version: integer; effective_from: immutable_datetime; effective_to: immutable_datetime; instructor_rate: decimal:6; waiting_period_days: integer; approved_at: immutable_datetime; created_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| RevenueAllocation | guarded=['*'] | basis_amount: decimal:2; gateway_fee_amount: decimal:2; instructor_rate: decimal:6; instructor_amount: decimal:2; platform_amount: decimal:2; rounding_delta: decimal:6; recognized_at: immutable_datetime; eligible_at: immutable_datetime; created_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| FinancialAdjustment | guarded=['*'] | instructor_delta: decimal:2; platform_delta: decimal:2; basis_delta: decimal:2; gateway_fee_delta: decimal:2; approved_at: immutable_datetime; effective_at: immutable_datetime; created_at: immutable_datetime | evidence_key,evidence_hash |
| Payout | guarded=['*'] | amount: decimal:2; approved_at: immutable_datetime; confirmed_at: immutable_datetime; paid_at: immutable_datetime; created_at: immutable_datetime; updated_at: immutable_datetime; destination_snapshot: encrypted:array | destination_snapshot,evidence_key,evidence_hash |
| PayoutItem | guarded=['*'] | amount: decimal:2; created_at: immutable_datetime | Không mặc định; API Resource sau này phải allowlist output |
| AuditLog | guarded=['*'] | before_data: array; after_data: array; occurred_at: immutable_datetime; created_at: immutable_datetime | before_data,after_data,evidence_key |

Statuses/role/media_type/kind tạm dùng string theo CHECK khi học model để tránh tạo thêm nhiều enum trước khi hiểu quan hệ; không tự thêm trạng thái. Khi triển khai nhóm tương ứng có thể duyệt PHP backed enums trùng allowlist CHECK, không tạo bảng enum động. Nullable cast giữ NULL, đặc biệt gateway_fee_amount=NULL phải giữ unknown.

Không bắt buộc custom methods cho mọi model. Category chỉ quan hệ; User có email mutator trim+lowercase và password hashed; nếu sau này thêm Course::effectivePrice() thì trả decimal string từ sale_price??price, không float. Grant::isRevoked() chỉ mô tả trạng thái, không thay toàn bộ access policy. Không thêm revoke()/settle()/payout() ghi nhiều bảng vào model phase.

## 5. Phase 3 — Ma trận relationships

### Quy tắc đọc ma trận và cách Laravel suy FK

Mỗi dòng dưới mô tả cả hai phía của **một FK có thật**. Child có FK → belongsTo; parent có nhiều child → hasMany; FK child unique đơn → hasOne. Với nullable FK, belongsTo có thể null; hasOne luôn có thể null trước khi row con được tạo. Không `withDefault()` cho grant/payment/revision vì model giả sẽ che việc chưa có dữ liệu.

Laravel belongsTo mặc định lấy snake_case tên method + `_id`; hasMany/hasOne lấy snake_case tên parent model + `_id`. Dùng FK tường minh trong mọi method của kế hoạch để tránh các tên như creator/reconciler/learner, và vì `CourseRevision` thường được tham chiếu bằng revision_id thay vì course_revision_id. Owner/local key là id. `$model->relation` lazy-load/cache kết quả; `$model->relation()` trả relation builder để where/count/get; with() eager-load theo tập khóa.

Mẫu áp dụng cho từng dòng: Child::belongsTo(Parent::class, FK, 'id') và Parent::hasMany/hasOne(Child::class, FK, 'id'). Child query SQL `SELECT * FROM parent WHERE id = child.FK LIMIT 1`; inverse query `SELECT * FROM child WHERE FK = parent.id` (LIMIT1 với hasOne). Eager loading thay dấu= bằng IN theo tập parent/child keys; không tự JOIN tất cả bảng. Với User/Course/Review soft-deleted dùng withTrashed trên **truy vấn lịch sử đã được authorize**, không tự mở truy cập public.


| Model A.method | Relationship hai phía | Model B.inverse | Foreign Key nằm tại | Vì sao/cardinality | Truy xuất hai phía |
| --- | --- | --- | --- | --- | --- |
| Category.parent() | belongsTo → / ← hasMany | Category.children() | categories.parent_id | nullable; FK không unique đơn → nhiều row con | $category->parent; $category->children |
| Course.instructor() | belongsTo → / ← hasMany | User.taughtCourses() | courses.instructor_id | NOT NULL; FK không unique đơn → nhiều row con | $course->instructor; $user->taughtCourses |
| Course.category() | belongsTo → / ← hasMany | Category.courses() | courses.category_id | NOT NULL; FK không unique đơn → nhiều row con | $course->category; $category->courses |
| Course.blockedBy() | belongsTo → / ← hasMany | User.blockedCourses() | courses.blocked_by | nullable; FK không unique đơn → nhiều row con | $course->blockedBy; $user->blockedCourses |
| Course.publishedRevision() | belongsTo → / ← hasOne | CourseRevision.publishedCourse() | courses.published_revision_id | nullable; FK ghép same-course đảm bảo mỗi revision chỉ được course của nó trỏ public | $course->publishedRevision; $courseRevision->publishedCourse |
| Section.course() | belongsTo → / ← hasMany | Course.sections() | sections.course_id | NOT NULL; FK không unique đơn → nhiều row con | $section->course; $course->sections |
| Lesson.section() | belongsTo → / ← hasMany | Section.lessons() | lessons.section_id | NOT NULL; FK không unique đơn → nhiều row con | $lesson->section; $section->lessons |
| Lesson.course() | belongsTo → / ← hasMany | Course.lessons() | lessons.course_id | NOT NULL; FK không unique đơn → nhiều row con | $lesson->course; $course->lessons |
| LessonAsset.lesson() | belongsTo → / ← hasMany | Lesson.assets() | lesson_assets.lesson_id | NOT NULL; FK không unique đơn → nhiều row con | $lessonAsset->lesson; $lesson->assets |
| CourseRevision.course() | belongsTo → / ← hasMany | Course.revisions() | course_revisions.course_id | NOT NULL; FK không unique đơn → nhiều row con | $courseRevision->course; $course->revisions |
| CourseRevision.category() | belongsTo → / ← hasMany | Category.revisions() | course_revisions.category_id | NOT NULL; FK không unique đơn → nhiều row con | $courseRevision->category; $category->revisions |
| CourseRevision.creator() | belongsTo → / ← hasMany | User.createdRevisions() | course_revisions.created_by | NOT NULL; FK không unique đơn → nhiều row con | $courseRevision->creator; $user->createdRevisions |
| CourseSubmission.course() | belongsTo → / ← hasMany | Course.submissions() | course_submissions.course_id | NOT NULL; FK không unique đơn → nhiều row con | $courseSubmission->course; $course->submissions |
| CourseSubmission.revision() | belongsTo → / ← hasOne | CourseRevision.submission() | course_submissions.revision_id | NOT NULL; FK unique → tối đa một row con | $courseSubmission->revision; $courseRevision->submission |
| CourseSubmission.submitter() | belongsTo → / ← hasMany | User.submittedCourseSubmissions() | course_submissions.submitted_by | NOT NULL; FK không unique đơn → nhiều row con | $courseSubmission->submitter; $user->submittedCourseSubmissions |
| CourseSubmission.reviewer() | belongsTo → / ← hasMany | User.reviewedCourseSubmissions() | course_submissions.reviewed_by | nullable; FK không unique đơn → nhiều row con | $courseSubmission->reviewer; $user->reviewedCourseSubmissions |
| Order.buyer() | belongsTo → / ← hasMany | User.orders() | orders.user_id | NOT NULL; FK không unique đơn → nhiều row con | $order->buyer; $user->orders |
| Order.course() | belongsTo → / ← hasMany | Course.orders() | orders.course_id | NOT NULL; FK không unique đơn → nhiều row con | $order->course; $course->orders |
| Order.instructor() | belongsTo → / ← hasMany | User.soldOrders() | orders.instructor_id | NOT NULL; FK không unique đơn → nhiều row con | $order->instructor; $user->soldOrders |
| Order.purchasedRevision() | belongsTo → / ← hasMany | CourseRevision.orders() | orders.purchased_revision_id | NOT NULL; FK không unique đơn → nhiều row con | $order->purchasedRevision; $courseRevision->orders |
| Order.settledPayment() | belongsTo → / ← hasOne | Payment.settledOrder() | orders.settled_payment_id | nullable; FK unique → tối đa một row con | $order->settledPayment; $payment->settledOrder |
| Payment.order() | belongsTo → / ← hasMany | Order.payments() | payments.order_id | NOT NULL; FK không unique đơn → nhiều row con | $payment->order; $order->payments |
| Payment.reconciler() | belongsTo → / ← hasMany | User.reconciledPayments() | payments.reconciled_by | nullable; FK không unique đơn → nhiều row con | $payment->reconciler; $user->reconciledPayments |
| PaymentNotification.payment() | belongsTo → / ← hasMany | Payment.notifications() | payment_notifications.payment_id | nullable; FK không unique đơn → nhiều row con | $paymentNotification->payment; $payment->notifications |
| Enrollment.learner() | belongsTo → / ← hasMany | User.enrollments() | enrollments.user_id | NOT NULL; FK không unique đơn → nhiều row con | $enrollment->learner; $user->enrollments |
| Enrollment.course() | belongsTo → / ← hasMany | Course.enrollments() | enrollments.course_id | NOT NULL; FK không unique đơn → nhiều row con | $enrollment->course; $course->enrollments |
| EnrollmentGrant.enrollment() | belongsTo → / ← hasOne | Enrollment.grant() | enrollment_grants.enrollment_id | NOT NULL; FK unique → tối đa một row con | $enrollmentGrant->enrollment; $enrollment->grant |
| EnrollmentGrant.payment() | belongsTo → / ← hasOne | Payment.grant() | enrollment_grants.payment_id | nullable; FK unique → tối đa một row con | $enrollmentGrant->payment; $payment->grant |
| EnrollmentGrant.grantedRevision() | belongsTo → / ← hasMany | CourseRevision.grants() | enrollment_grants.granted_revision_id | NOT NULL; FK không unique đơn → nhiều row con | $enrollmentGrant->grantedRevision; $courseRevision->grants |
| EnrollmentGrant.revoker() | belongsTo → / ← hasMany | User.revokedGrants() | enrollment_grants.revoked_by | nullable; FK không unique đơn → nhiều row con | $enrollmentGrant->revoker; $user->revokedGrants |
| LessonProgress.enrollment() | belongsTo → / ← hasMany | Enrollment.progress() | lesson_progress.enrollment_id | NOT NULL; FK không unique đơn → nhiều row con | $lessonProgress->enrollment; $enrollment->progress |
| LessonProgress.lesson() | belongsTo → / ← hasMany | Lesson.progress() | lesson_progress.lesson_id | NOT NULL; FK không unique đơn → nhiều row con | $lessonProgress->lesson; $lesson->progress |
| LessonProgress.lastRevision() | belongsTo → / ← hasMany | CourseRevision.lastSeenProgress() | lesson_progress.last_revision_id | nullable; FK không unique đơn → nhiều row con | $lessonProgress->lastRevision; $courseRevision->lastSeenProgress |
| LessonProgress.completedRevision() | belongsTo → / ← hasMany | CourseRevision.completedProgress() | lesson_progress.completed_revision_id | nullable; FK không unique đơn → nhiều row con | $lessonProgress->completedRevision; $courseRevision->completedProgress |
| Review.enrollment() | belongsTo → / ← hasOne | Enrollment.review() | reviews.enrollment_id | NOT NULL; FK unique → tối đa một row con | $review->enrollment; $enrollment->review |
| ReviewReport.review() | belongsTo → / ← hasMany | Review.reports() | review_reports.review_id | NOT NULL; FK không unique đơn → nhiều row con | $reviewReport->review; $review->reports |
| ReviewReport.reporter() | belongsTo → / ← hasMany | User.reviewReports() | review_reports.user_id | NOT NULL; FK không unique đơn → nhiều row con | $reviewReport->reporter; $user->reviewReports |
| ReviewReport.resolver() | belongsTo → / ← hasMany | User.resolvedReviewReports() | review_reports.resolved_by | nullable; FK không unique đơn → nhiều row con | $reviewReport->resolver; $user->resolvedReviewReports |
| RevenuePolicy.approver() | belongsTo → / ← hasMany | User.approvedRevenuePolicies() | revenue_policies.approved_by | NOT NULL; FK không unique đơn → nhiều row con | $revenuePolicy->approver; $user->approvedRevenuePolicies |
| RevenueAllocation.payment() | belongsTo → / ← hasOne | Payment.allocation() | revenue_allocations.payment_id | NOT NULL; FK unique → tối đa một row con | $revenueAllocation->payment; $payment->allocation |
| RevenueAllocation.instructor() | belongsTo → / ← hasMany | User.revenueAllocations() | revenue_allocations.instructor_id | NOT NULL; FK không unique đơn → nhiều row con | $revenueAllocation->instructor; $user->revenueAllocations |
| RevenueAllocation.policy() | belongsTo → / ← hasMany | RevenuePolicy.allocations() | revenue_allocations.policy_id | NOT NULL; FK không unique đơn → nhiều row con | $revenueAllocation->policy; $revenuePolicy->allocations |
| FinancialAdjustment.allocation() | belongsTo → / ← hasMany | RevenueAllocation.adjustments() | financial_adjustments.allocation_id | NOT NULL; FK không unique đơn → nhiều row con | $financialAdjustment->allocation; $revenueAllocation->adjustments |
| FinancialAdjustment.reversedAdjustment() | belongsTo → / ← hasOne | FinancialAdjustment.reversal() | financial_adjustments.reverses_id | nullable; FK unique → tối đa một row con | $financialAdjustment->reversedAdjustment; $financialAdjustment->reversal |
| FinancialAdjustment.approver() | belongsTo → / ← hasMany | User.approvedAdjustments() | financial_adjustments.approved_by | NOT NULL; FK không unique đơn → nhiều row con | $financialAdjustment->approver; $user->approvedAdjustments |
| Payout.instructor() | belongsTo → / ← hasMany | User.payouts() | payouts.instructor_id | NOT NULL; FK không unique đơn → nhiều row con | $payout->instructor; $user->payouts |
| Payout.creator() | belongsTo → / ← hasMany | User.createdPayouts() | payouts.created_by | NOT NULL; FK không unique đơn → nhiều row con | $payout->creator; $user->createdPayouts |
| Payout.confirmer() | belongsTo → / ← hasMany | User.confirmedPayouts() | payouts.confirmed_by | nullable; FK không unique đơn → nhiều row con | $payout->confirmer; $user->confirmedPayouts |
| PayoutItem.payout() | belongsTo → / ← hasMany | Payout.items() | payout_items.payout_id | NOT NULL; FK không unique đơn → nhiều row con | $payoutItem->payout; $payout->items |
| PayoutItem.allocation() | belongsTo → / ← hasMany | RevenueAllocation.payoutItems() | payout_items.allocation_id | NOT NULL; FK không unique đơn → nhiều row con | $payoutItem->allocation; $revenueAllocation->payoutItems |
| AuditLog.actor() | belongsTo → / ← hasMany | User.performedAuditLogs() | audit_logs.actor_id | nullable; FK không unique đơn → nhiều row con | $auditLog->actor; $user->performedAuditLogs |
| AuditLog.subjectUser() | belongsTo → / ← hasMany | User.subjectAuditLogs() | audit_logs.subject_user_id | nullable; FK không unique đơn → nhiều row con | $auditLog->subjectUser; $user->subjectAuditLogs |
| AuditLog.category() | belongsTo → / ← hasMany | Category.auditLogs() | audit_logs.category_id | nullable; FK không unique đơn → nhiều row con | $auditLog->category; $category->auditLogs |
| AuditLog.course() | belongsTo → / ← hasMany | Course.auditLogs() | audit_logs.course_id | nullable; FK không unique đơn → nhiều row con | $auditLog->course; $course->auditLogs |
| AuditLog.revision() | belongsTo → / ← hasMany | CourseRevision.auditLogs() | audit_logs.revision_id | nullable; FK không unique đơn → nhiều row con | $auditLog->revision; $courseRevision->auditLogs |
| AuditLog.submission() | belongsTo → / ← hasMany | CourseSubmission.auditLogs() | audit_logs.submission_id | nullable; FK không unique đơn → nhiều row con | $auditLog->submission; $courseSubmission->auditLogs |
| AuditLog.order() | belongsTo → / ← hasMany | Order.auditLogs() | audit_logs.order_id | nullable; FK không unique đơn → nhiều row con | $auditLog->order; $order->auditLogs |
| AuditLog.payment() | belongsTo → / ← hasMany | Payment.auditLogs() | audit_logs.payment_id | nullable; FK không unique đơn → nhiều row con | $auditLog->payment; $payment->auditLogs |
| AuditLog.notification() | belongsTo → / ← hasMany | PaymentNotification.auditLogs() | audit_logs.notification_id | nullable; FK không unique đơn → nhiều row con | $auditLog->notification; $paymentNotification->auditLogs |
| AuditLog.enrollment() | belongsTo → / ← hasMany | Enrollment.auditLogs() | audit_logs.enrollment_id | nullable; FK không unique đơn → nhiều row con | $auditLog->enrollment; $enrollment->auditLogs |
| AuditLog.grant() | belongsTo → / ← hasMany | EnrollmentGrant.auditLogs() | audit_logs.grant_id | nullable; FK không unique đơn → nhiều row con | $auditLog->grant; $enrollmentGrant->auditLogs |
| AuditLog.lesson() | belongsTo → / ← hasMany | Lesson.auditLogs() | audit_logs.lesson_id | nullable; FK không unique đơn → nhiều row con | $auditLog->lesson; $lesson->auditLogs |
| AuditLog.review() | belongsTo → / ← hasMany | Review.auditLogs() | audit_logs.review_id | nullable; FK không unique đơn → nhiều row con | $auditLog->review; $review->auditLogs |
| AuditLog.report() | belongsTo → / ← hasMany | ReviewReport.auditLogs() | audit_logs.report_id | nullable; FK không unique đơn → nhiều row con | $auditLog->report; $reviewReport->auditLogs |
| AuditLog.policy() | belongsTo → / ← hasMany | RevenuePolicy.auditLogs() | audit_logs.policy_id | nullable; FK không unique đơn → nhiều row con | $auditLog->policy; $revenuePolicy->auditLogs |
| AuditLog.allocation() | belongsTo → / ← hasMany | RevenueAllocation.auditLogs() | audit_logs.allocation_id | nullable; FK không unique đơn → nhiều row con | $auditLog->allocation; $revenueAllocation->auditLogs |
| AuditLog.adjustment() | belongsTo → / ← hasMany | FinancialAdjustment.auditLogs() | audit_logs.adjustment_id | nullable; FK không unique đơn → nhiều row con | $auditLog->adjustment; $financialAdjustment->auditLogs |
| AuditLog.payout() | belongsTo → / ← hasMany | Payout.auditLogs() | audit_logs.payout_id | nullable; FK không unique đơn → nhiều row con | $auditLog->payout; $payout->auditLogs |

### FK kép và các quan hệ cần chú ý

| Constraint migration | Eloquent | Điều không được làm |
| --- | --- | --- |
| courses(id,published_revision_id)→course_revisions(course_id,id), migration 103601 | Course::publishedRevision belongsTo id qua published_revision_id; CourseRevision::publishedCourse hasOne Course qua published_revision_id | Không primaryKey array; không where course_id=$this->id trong relation vì eager loading có model rỗng |
| lessons(section_id,course_id)→sections(id,course_id),120004 | Lesson::section và course là 2 belongsTo bình thường | Không tự chuyển lesson sang course khác bằng associate() mà bỏ guard service |
| submissions(course_id,revision_id)→revisions(course_id,id),120006 | submission.revision + course; revision.submission hasOne do UQ revision_id | Không hasMany submissions trên cùng revision; không cancelled state |
| orders(course_id,purchased_revision_id)→revisions(course_id,id),120007 | purchasedRevision belongsTo; revision.orders hasMany | Không dùng publishedRevision thay purchasedRevision trong lịch sử hóa đơn |
| orders(id,settled_payment_id)→payments(order_id,id),120021 | settledPayment belongsTo; Payment::settledOrder hasOne qua settled_payment_id; Payment::order vẫn belongsTo qua order_id | Không nhầm winning payment với mọi attempts; không tự settle khi attach relation |

Self relations: Category.parent/children; FinancialAdjustment.reversedAdjustment/reversal (reverses_id unique nullable). Reversal là correction fact, không refund. CourseRevision.content_snapshot là JSON, không belongsToMany lessons tự suy; relation Course.sections/lessons trả draft/anchors, không curriculum public.

### Nhiều-nhiều có nghiệp vụ

User↔Course qua enrollments và Payout↔RevenueAllocation qua payout_items đều nhiều-nhiều về mặt dữ liệu. **Dùng Enrollment và PayoutItem như model riêng**, vì có PK/lifecycle hoặc amount/created_at và ràng buộc nghiệp vụ. Truy cập `$user->enrollments()->with('course')->get()` và `$payout->items()->with('allocation')->get()`.

Không cần belongsToMany ở bước đầu. Nếu sau này thật sự cần relation đọc convenience: Payout::belongsToMany(RevenueAllocation::class, 'payout_items', 'payout_id', 'allocation_id')->withPivot(['id','amount','created_at']); inverse đổi hai FK. Không withTimestamps() mặc định vì payout_items không updated_at. Không attach/detach/sync để cấp quyền hay reserve payout: chúng không làm transaction/eligibility/audit. Chưa cần hasManyThrough/morphTo/custom Pivot.

### Ví dụ truy vấn thực tế (chạy sau khi có các model liên quan)

```php
$course = Course::query()->with(['instructor', 'publishedRevision'])->findOrFail($id);
$instructorName = $course->instructor?->name;
$publishedTitle = $course->publishedRevision?->title;
```

Các biến$id là ID request đã được kiểm quyền phù hợp. Query đầu lấy course chưa soft-deleted, sau đó eager-load instructor/revision bằngID. Nullable title hợp lệ ở draft; không fallback sang draft.title để lộ nội dung chưa duyệt. Instructor có thể bị soft-delete nên xử lýnull hoặc dùng query lịch sử withTrashed đã authorize.

```php
$enrollment = Enrollment::query()->with(['grant', 'course.publishedRevision', 'progress'])->findOrFail($id);
$grant = $enrollment->grant;
$isRevoked = $grant !== null && $grant->revoked_at !== null;
```

Đây là đọc dữ liệu, không là kết luận authorization. Grant=null không được học; chưa kiểm user/status/course block/membership thì không cấp URL.

```php
$payout = Payout::query()->with(['instructor', 'creator', 'confirmer', 'items.allocation'])->findOrFail($id);
$amounts = $payout->items->pluck('amount');
```

Amounts là decimal strings; không `$amounts->sum()` để tính tiền production nếu nó dùng số PHP không exact. Snapshot và sum payout cần decimal service và locks ở giai đoạn sau. creator/confirmed_by khác vai trò nghiệp vụ dù đều là User.

## 6. Sơ đồ liên kết model

Sơ đồ mới bên trong kế hoạch này, dựng từ FK migrations; không sửa hoặc lấy quyết định từ các diagram cũ. Mũi tên nhóm actor/admin phụ được liệt kê đầy đủ trong ma trận ở §5.

```mermaid
erDiagram
    User ||--o{ Course : instructor_id
    Category o|--o{ Category : parent_id
    Category ||--o{ Course : category_id
    Course ||--o{ Section : course_id
    Section ||--o{ Lesson : section_id
    Lesson ||--o{ LessonAsset : lesson_id
    Course ||--o{ CourseRevision : course_id
    Course o|--o| CourseRevision : published_revision_id
    CourseRevision ||--o| CourseSubmission : revision_id
    User ||--o{ Order : user_id
    Course ||--o{ Order : course_id
    Order ||--o{ Payment : order_id
    Order o|--o| Payment : settled_payment_id
    Payment o|--o{ PaymentNotification : payment_id
    User ||--o{ Enrollment : user_id
    Course ||--o{ Enrollment : course_id
    Enrollment ||--o| EnrollmentGrant : enrollment_id
    Payment o|--o| EnrollmentGrant : payment_id
    Enrollment ||--o{ LessonProgress : enrollment_id
    Lesson ||--o{ LessonProgress : lesson_id
    Enrollment ||--o| Review : enrollment_id
    Review ||--o{ ReviewReport : review_id
    RevenuePolicy ||--o{ RevenueAllocation : policy_id
    Payment ||--o| RevenueAllocation : payment_id
    RevenueAllocation ||--o{ FinancialAdjustment : allocation_id
    FinancialAdjustment o|--o| FinancialAdjustment : reverses_id
    User ||--o{ Payout : instructor_id
    Payout ||--o{ PayoutItem : payout_id
    RevenueAllocation ||--o{ PayoutItem : allocation_id
    User o|--o{ AuditLog : actor_id
```

## 7. Phase 4 — Thứ tự triển khai theo nhóm nhỏ

Mỗi nhóm đều theo Plan→Explain→Code→Bạn implement→Bạn test→Tôi đọc/review bằng chứng→Bạn đồng ý chuyển nhóm. Không tạo toàn bộ model một lượt. Import tên class chưa tồn tại không chạy query cho đến khi gọi relation; chia substep model core trước, inverse cross-group thêm khi đối tác đã có. Mỗi file code được gửi khi đến nhóm phải đầy đủ cho phiên bản ở bước đó, không placeholder.

| Nhóm | Mục tiêu và model | Thứ tự/quan hệ | File tạo/sửa | Điều kiện qua nhóm |
| --- | --- | --- | --- | --- |
| G0 | Chuẩn bị học/test | Bạn duyệt kế hoạch; chốt autoload factory và cách Review delete. Kiểm learnova_test đã migrate mà không reset | composer.json chỉ sau duyệt; không .env/migration | Factory resolve được; xác minh test dùng DB riêng |
| G1 | Category | parent/children trước, courses/revisions/auditLogs khi đối tác có | Sửa Category.php, CategoryFactory.php; tạo CategoryRelationshipsTest.php | Parent-null, inverse/eager, mass assignment và datetime test pass |
| G2 | User | Authenticatable, hashed password, email normalization, SoftDeletes; chỉ inverse có đối tác hiện hữu | User.php, UserFactory.php, UserModelTest.php | hash/hidden/normalize/guardedRole/soft-delete pass; chưa gọi login |
| G3 a | Course + CourseRevision | Instructor/category; revisions/public pointer; creator | 2 models/2 factories; CourseRelationshipsTest.php | Same-course FK test, null public pointer, draft/public phân biệt, created_at-only revision |
| G3 b | Section + Lesson | course, section, lessons, order_index | 2 models/2 factories; ContentRelationshipsTest.php | Eager graph đúng, archive còn history, không course crossing |
| G3 c | LessonAsset + CourseSubmission | asset.lesson; submission.course/revision/submitter/reviewer | 2 models/2 factories; PublicationRelationshipsTest.php | UQ revision→submission, reviewer nullable, snapshot cast/private keys |
| G4 a | Order + Payment | buyer/instructor/course/purchasedRevision; attempts và settledPayment hai hướng | 2 models/2 factories; PaymentRelationshipsTest.php | FK khác order bị từ chối; null winner; decimal/date; no automatic side effect |
| G4 b | PaymentNotification | payment nullable, JSON payload; inverse Payment.notifications | model/factory; PaymentNotificationModelTest.php | unmatched NULL, payload cast/hidden; không verify gateway trong model |
| G5 a | Enrollment + EnrollmentGrant | learner/course; grant hasOne; payment/grantedRevision/revoker | 2 models/2 factories; AccessRelationshipsTest.php | Free/paymentNULL; cùng grant revoke dữ liệu; role không dùng global scope loại quyền |
| G5 b | LessonProgress | enrollment/lesson/lastRevision/completedRevision | model/factory; LessonProgressModelTest.php | Explicit table, manual cast/completion group, nullable revision |
| G6 | Review + ReviewReport | enrollment.review; reports/reporter/resolver | 2 models/2 factories; ReviewRelationshipsTest.php | Chỉ sau gate Review; delete/history và hidden visibility đúng; không thêm review.course_id |
| G7 a | RevenuePolicy + RevenueAllocation | policy/approver/payment/instructor/allocations | 2 models/2 factories; RevenueRelationshipsTest.php | decimal exact/null fee; timestamps-only; FK và hasOne allocation |
| G7 b | FinancialAdjustment | allocation/approver/reversedAdjustment/reversal | model/factory; AdjustmentRelationshipsTest.php | Unique reversal, NULL, fee 0 không unknown, không updated_at |
| G8 | Payout + PayoutItem | instructor/creator/confirmer/items/allocation | 2 models/2 factories; PayoutRelationshipsTest.php | Encrypted roundtrip/raw ciphertext/hidden, partial rows; no withTimestamps bug |
| G9 | AuditLog và inverse cuối | 18 typed belongsTo; inverse auditLogs không morph | model/factory; AuditLogRelationshipsTest.php; hoàn thiện inverse trên models trước | Nullable actor/context, contexts đúng, không updated_at, không side-effect audit ẩn |
| G10 | Review toàn graph | Eager loading, guarded, casts, history, no N+1 | Chỉ sửa các model/test đã có nếu fail | Test từng nhóm và regression được bạn chạy, review pass mới hoàn tất |

## 8. Danh sách file và trách nhiệm


| Model file | Factory đi cùng khi tới nhóm | Trách nhiệm |
| --- | --- | --- |
| app/Models/User.php | database/factories/UserFactory.php | Danh tính, role đơn, profile và trạng thái |
| app/Models/Category.php | database/factories/CategoryFactory.php | Cây danh mục |
| app/Models/Course.php | database/factories/CourseFactory.php | Draft và giá thương mại, pointer public |
| app/Models/Section.php | database/factories/SectionFactory.php | Chương trong draft |
| app/Models/Lesson.php | database/factories/LessonFactory.php | Bài học có identity ổn định |
| app/Models/LessonAsset.php | database/factories/LessonAssetFactory.php | Tham chiếu private object/version |
| app/Models/CourseRevision.php | database/factories/CourseRevisionFactory.php | Snapshot public bất biến |
| app/Models/CourseSubmission.php | database/factories/CourseSubmissionFactory.php | Gửi và quyết định duyệt revision |
| app/Models/Order.php | database/factories/OrderFactory.php | Một course/đơn, snapshot giá |
| app/Models/Payment.php | database/factories/PaymentFactory.php | Nhiều attempts và đối soát |
| app/Models/PaymentNotification.php | database/factories/PaymentNotificationFactory.php | Inbox webhook/query |
| app/Models/Enrollment.php | database/factories/EnrollmentFactory.php | Identity user/course, started_at |
| app/Models/EnrollmentGrant.php | database/factories/EnrollmentGrantFactory.php | Quyền paid/free và revoke trên cùng grant |
| app/Models/LessonProgress.php | database/factories/LessonProgressFactory.php | Manual completion theo bài |
| app/Models/Review.php | database/factories/ReviewFactory.php | Rating/comment và moderation |
| app/Models/ReviewReport.php | database/factories/ReviewReportFactory.php | Báo cáo review và kết luận |
| app/Models/RevenuePolicy.php | database/factories/RevenuePolicyFactory.php | Policy global theo version |
| app/Models/RevenueAllocation.php | database/factories/RevenueAllocationFactory.php | Phân chia exact và eligibility lịch sử |
| app/Models/FinancialAdjustment.php | database/factories/FinancialAdjustmentFactory.php | Corrections/fee confirmation/reversal |
| app/Models/Payout.php | database/factories/PayoutFactory.php | Chuyển khoản thủ công cùng Admin |
| app/Models/PayoutItem.php | database/factories/PayoutItemFactory.php | Khoản partial payout thuộc allocation |
| app/Models/AuditLog.php | database/factories/AuditLogFactory.php | Lịch sử typed context, không sổ tiền |

Category/CategoryFactory đã có: sửa, không generate đè bằng --force. Các model khác chưa có. Các tên test và thứ tự ở §7 là toàn bộ phạm vi dự kiến; không tạo controller/Repository/Service ở phase này. `config/auth.php` và routes auth chỉ nối ở phase Authentication sau, nếu bạn duyệt riêng; không đổi chúng chỉ để model test chạy. AppServiceProvider preventLazyLoading có thể thêm khi bạn duyệt kiểm soát N+1, hoặc bật/khôi phục trong từng test.

## 9. Code mẫu đại diện hoàn chỉnh — chỉ để review kế hoạch

Theo yêu cầu không đưa quá nhiều file một lượt, phần này chuẩn bị G1 với 3 file đầy đủ. Toàn bộ 22 model đã có cấu trúc/quan hệ/casts ở trên; code hoàn chỉnh của các nhóm còn lại sẽ được cung cấp khi bạn duyệt và hoàn thành nhóm trước. **Không copy hàng loạt, chưa thực thi các lệnh dưới đây ở nhiệm vụ lập kế hoạch.**

### A. app/Models/Category.php

Category ánh xạ cây danh mục; không SoftDeletes vì bảng không deleted_at. Đây là nội dung đầy đủ cho G1, self-relations chạy độc lập. Cross-model methods trả builder nhưng chỉ gọi sau khi model liên quan có mặt.

```php
<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'description'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'category_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CourseRevision::class, 'category_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'category_id');
    }
}
```

- Namespace/autoload App có sẵn; factory namespace còn gate ở §11. Import relation classes để PHP kiểm return type.
- Fillable mở name/slug/description; parent_id được gán qua parent()->associate() từ code đã kiểm quyền/cycle. Associate không tự check chu trình nhiều node và không là Policy.
- Eloquent tự dùng categories/id/timestamps; dateFormat giữ microseconds, immutable cast tránh vô tình mutate Carbon dùng chung. Không thêm status/active vì schema không có.
- parent() thuộc child: SELECT categories WHERE id=parent_id LIMIT1. children() thuộc parent: SELECT categories WHERE parent_id=id. Parent=NULL của root trả null, children không có con trả Collection rỗng.
- courses() đọc draft category, revisions() đọc category snapshot lịch sử: không dùng courses() để suy public taxonomy. auditLogs() liên kết đúng typed FK, không tạo log tự động.
- Không đổi FK thành category_id trong self relation: đó là lỗi phổ biến khiến Laravel hỏi cột không tồn tại. Không dùng $guarded=[] cho tiện.

Ví dụ đọc sau G1:

```php
$category = Category::query()->with(['parent', 'children'])->findOrFail($id);
$parentName = $category->parent?->name;
$childNames = $category->children->pluck('name');
```

Query 1 lấy category; query 2 nếu parent khác NULL lấy parent; query 3 lấy children cùng parent_id. Property đã eager-loaded không phát query mới trong vòng lặp. Không bảo đảm thứ tự nếu chưa orderBy; khi hiển thị có thể children()->orderBy('name')->orderBy('id')->get() nhưng đó là query mới.

### B. database/factories/CategoryFactory.php

Factory chỉ tạo dữ liệu kiểm thử hợp lệ, không seed danh mục vận hành.

```php
<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Category> */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'slug' => fake()->unique()->slug(3),
            'description' => null,
            'parent_id' => null,
        ];
    }
}
```

$model tường minh giúp factory resolve Category; slug unique tránh xung đột UQ, root parent NULL mặc định. Eloquent tự ghi timestamps nên không fake thời gian ngẫu nhiên. Muốn child dùng for($parent, 'parent'); factory hỗ trợ override để tạo dữ liệu test, không cho phép request production vượt fillable.

### C. tests/Feature/CategoryRelationshipsTest.php

Chỉ chạy sau autoload gate, code G1 và xác minh learnova_test đã có schema. Dùng DatabaseTransactions theo test Mvp hiện có để không gọi migrate:fresh. Transaction rollback dữ liệu test, không dùng dữ liệu vận hành. Nếu DB test thiếu schema thì dừng báo lỗi, không tự migrate theo kế hoạch này.

```php
<?php

use App\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

test('category parent and children resolve in both directions with eager loading', function (): void {
    $parent = Category::factory()->create();
    $child = Category::factory()->for($parent, 'parent')->create();

    $loaded = Category::query()->with(['parent', 'children'])->findOrFail($parent->id);
    $loadedChild = Category::query()->with('parent')->findOrFail($child->id);

    expect($loaded->parent)->toBeNull();
    expect($loaded->relationLoaded('children'))->toBeTrue();
    expect($loaded->children->modelKeys())->toBe([$child->id]);
    expect($loadedChild->parent->is($parent))->toBeTrue();
    expect($loaded->created_at)->toBeInstanceOf(CarbonImmutable::class);
});

test('category ownership cannot be mass assigned from an input array', function (): void {
    $category = new Category;
    $category->fill(['name' => 'Programming', 'slug' => 'programming', 'parent_id' => 99]);

    expect($category->name)->toBe('Programming');
    expect($category->getAttribute('parent_id'))->toBeNull();
});
```

Test 1 chứng minh inverse và eager mapping đúng, nullable root đúng và datetime cast, không chỉ assert tên method. Test 2 dùng fill() thường để kiểm mass-assignment; không dùng factory để kiểm vì factory unguard. Khi bật preventSilentlyDiscardingAttributes sau này, cập nhật expectation thành MassAssignmentException thay vì silently ignored. Ví dụ hiện theo AppServiceProvider đang trống. Đã kiểm tra cú pháp PHP của cả 3 file mẫu bằng `php -l` trên bản trích ở `/tmp`: không lỗi cú pháp. Chưa chạy các test mẫu này nên không đánh dấu pass; lint không chứng minh quan hệ hoặc database hoạt động đúng.

### Cách bạn thực hành sau khi duyệt

1. Bổ sung Composer mapping được duyệt ở §11 rồi chạy `composer dump-autoload --no-scripts`: dump-autoload dựng class map, --no-scripts tránh post-dump chạy các script khác. Không composer update/install; không thêm dependency. Kết quả là class_exists factory trả true.
2. Trong Neovim mở `:edit app/Models/Category.php`, thay nội dung theo file A, `:write` lưu; tương tự factory B. Không tạo lại migration bằng make:model -m.
3. `php artisan make:test --pest CategoryRelationshipsTest --no-interaction`: make:test tạo test feature, --pest đúng framework, --no-interaction không hỏi; sau đó bạn chép file C. Không dùng --force nếu file đã tồn tại.
4. `php artisan test --compact tests/Feature/CategoryRelationshipsTest.php`: test chỉ file G1; --compact hiển thị ngắn. Chạy trong container app có DB_HOST=db hoặc dùng môi trường test đã xác minh, không sửa .env. Mong đợi 2 tests pass; bất kỳ lỗi kết nối/missing table thì gửi lỗi, không chạy fresh.
5. `vendor/bin/pint --dirty --format agent`: định dạng PHP đang thay đổi; đọc diff để tránh định dạng file ngoài phần đang làm. Bạn gửi kết quả test và diff, tôi review rồi mới G2.

Đối với model chưa có ở nhóm sau, dùng `php artisan make:model Course --no-interaction` khi đến Course: make:model tạo đúng file model; **không -m/-a** vì migrations đã có. Tên Course là ví dụ cụ thể, không yêu cầu tạo ngay.

## 10. Phase 5 — Kế hoạch kiểm thử toàn giai đoạn

| Phạm vi | Fixture/kiểm tra | Bằng chứng cần có |
| --- | --- | --- |
| Mapping/insert/read | Factory chỉ đủ required fields; created_at-only có UPDATED_AT=null | Save không hỏi updated_at; refresh() trả cùng ID; không trường giả |
| FK 2 phía | Tạo 2 parents và child mỗi bên, eager-load nhiều parents | ID tập kết quả đúng, không rò child của parent khác |
| Nullable | RootCategory, pending reviewer, unmatched inbox, free grant/payment, unknown fee, confirmerNULL | Relation trả null, không default model giả; NULL cast không thành 0 |
| Composite | Hai courses/revisions, section/course, order/payment riêng | Đọc relation đúng; associate sai tuple bị FK từ chối; không FK array trong model |
| Mass assignment | fill input role/status/actor/payment/price/parent, dùng model thường | Không thay trường protected; hash/hidden không bị bypass qua request |
| Casts | Decimal 5→'5.00', rate 0.7→'0.700000', delta; JSON arrays, datetime UTC, độ chính xác 6, bool | assertSame kiểu, dữ liệu raw DB khi cần; không float |
| Encryption | Payout destination array với key testing hiện có; roundtrip raw DB | raw ciphertext khác plaintext; model decrypt đúng; toArray không lộ; key sai cần xử lý migration dữ liệu sau này |
| History | Soft-deleted User/Course/Review có quan hệ lịch sử withTrashed scoped; archive anchors | Không accidentally exclude history khỏi báo cáo; không cấp quyền từ withTrashed |
| Eager/N+1 | Seed nhiều parents trước bật query log; with graph; kiểm relationLoaded và số SELECT có biên cố định theo graph | Query count không tăng tuyến tính số course; flush/disable query log sau test; không count setup/transactions |
| Lazy loading | Truy cập relation chưa load có query; bật preventLazyLoading trong test và restore setting | Chứng minh vì sao with() cần; dùng collection ít nhất 2 models để tránh behavior một record của framework |
| HasOne | enrollment.grant/review, payment.allocation/grant, revision.submission | Không có→null; một row→model; unique chặn thêm row thứ 2 |
| Partial payout | Một allocation có 2 payoutItems thuộc 2 payout | Eager nested amount đúng, không sync/detach hoặc updated_at giả; không coi test này chứng minh balance lock |
| Self reversal | Adjustment original/reversal, null original | Đúng một inverse; không nhầm manual với refund; exact reversal thuộc service test sau |
| Audit | Tất cả 18 typed parent links, actor nullable | Đúng actor khác subject; không morphTo; contexts guarded/hidden |
| Ranh giới nghiệp vụ | User role khác vẫn có enrollment, late-success record có required status, grant revoked giữID | Model không tự trigger grant/settle/payout; authorization và concurrency đợi service tests |

Test hiện tại MvpDatabaseIntegrityTest/CategorySchemaTest bảo vệ schema, không chứng minh relationships chưa viết. Không xóa chúng. Không chạy CategorySchemaTest trong giai đoạn này vì LazilyRefreshDatabase có thể refresh schema trái giới hạn. Sau khi bạn cho phép regression trong phase thực hành cần chọn tests/trait an toàn, không đổi test cũ âm thầm.

Model/factory/test mỗi nhóm pass hẹp mới mở rộng; toàn bộ suite chỉ sau khi xác nhận mọi test dùng learnova_test và không lệnh reset trái yêu cầu. Không viết test gọi API chưa tồn tại. Không mock DB để test Eloquent. Không seed live DB để minh họa.

## 11. Rủi ro và điểm cần bạn quyết định

| ID | Căn cứ/file | Ảnh hưởng | Phương án và trạng thái |
| --- | --- | --- | --- |
| P1 — Factory autoload | composer.json:29–38; CategoryFactory.php namespace; read-only class_exists=false | HasFactory không tìm thấy factory; test G1 không chạy | Đề xuất thêm `Database\\Factories\\`→`database/factories/` trong autoload-dev.psr-4 cạnh Tests rồi dump-autoload --no-scripts. Không package mới. Chờ bạn duyệt sửa composer ở G0 |
| P2 — Review soft delete | `database/migrations/2026_11_17_120013_create_reviews_table.php:28`, ck_reviews_3; framework SoftDeletes::runSoftDelete | Trait delete mặc định chỉ set deleted_at/updated_at, status còn published/hidden nên CHECK từ chối; restore chỉ clear deleted_at cũng chưa đủ | **Tạm dừng phần delete/restore Review.** A khuyến nghị: giữ schema, đường thao tác review được kiểm soát cập nhật status+deleted_at nguyên tử và audit; dùng SoftDeletes cho read scope, không expose delete/restore mặc định. B tùy biến methods trait có test kỹ (bulk delete vẫn cần cấm/kiểm soát). Không chọn bỏ CHECK/migration trong task này. Chờ bạn chọn trước G6; trạng thái restore published/hidden phải bảo toàn moderation, không tự quyết |
| P3 — Auth scaffold trống | config/auth.php:4–11 | User extends Authenticatable không tự bật login/password reset | G2 test model trực tiếp; config/routes auth để phase Auth sau khi duyệt, không tự sửa |
| P4 — Append-only | revisions/policies/allocations/adjustments/items/audit chỉ created_at | UPDATED_AT=null và guarded không ngăn update/delete direct/bulk | Chốt writable surface; model có guard lỗi rõ cho mutation cá thể khi triển khai sau, DB privileges/service bảo vệ bulk. Không tuyên bố bất biến chỉ vì cấu hình timestamp |
| P5 — Snapshot vs Eloquent | courses.published_revision_id, revisions.content_snapshot | course.lessons trả anchors/draft, không public content | Reader snapshot sau authorization; không relationship giả tới JSON; current revision khác revision mua |
| P6 — Chưa kiểm runtime lượt này | Chỉ đọc files/framework, không query DB | Không có bằng chứng chạy models mới hoặc DB chưa drift | Trước G1 bạn xác minh test connection/schema read-only. Không chỉnh migration nếu drift; báo và chờ quyết định |

P2 là vấn đề tương thích cụ thể giữa schema và cách triển khai model thông thường; không tự kết luận cần sửa migration. Ngoài điểm đó, trong phạm vi đối chiếu chưa thấy mâu thuẫn buộc đổi bảng/FK cho việc mapping. Các giới hạn cross-row (payment đủ điều kiện, payout balance, roles, JSON membership) đã được nghiệp vụ giao cho service/Policy; không giả DB hoặc relationships tự bảo vệ.

## 12. Checklist và trạng thái chuyển bước

- [x] Đọc nghiệp vụ chính thức và đối chiếu 27 migration; phân loại 24 bảng + migrations infrastructure.
- [x] Kiểm app/Models, app/bootstrap/config, composer và test conventions.
- [x] Xác minh phiên bản installed và đọc skills phù hợp.
- [x] Lập 22 model mapping, FK/inverse matrix, casts/guarded, file list, Mermaid và groups.
- [x] Chuẩn bị 3 file mẫu G1 đầy đủ trong tài liệu; không tạo PHP ứng dụng.
- [x] Ghi gate Review và factory autoload; không sửa schema/migrations/nghiệp vụ/diagram.
- [ ] Bạn duyệt kế hoạch và hướng xử lý P1/P2.
- [ ] Bạn thực hành G1, chạy test hẹp và gửi kết quả.
- [ ] Tôi xác minh code/test thực tế; chỉ sau pass và bạn đồng ý mới G2.
- [ ] Hoàn tất G2–G10, đủ bằng chứng model relationships/casts/guards/history.

**Đề nghị bắt đầu: G0→G1 Category**, không User trước vì auth scaffold và nhiều inverse chưa có. Code mẫu là chuẩn bị, không phải code đã triển khai hoặc đã test pass. Ngay tại thời điểm lập kế hoạch, giai đoạn Models & Relationships chưa hoàn tất.

## Phụ lục — nguồn migration đã kiểm


| Migration | Bảng bị tác động |
| --- | --- |
| 2026_11_10_100450_create_user_table.php | users |
| 2026_11_10_101439_create_categories_table.php | categories |
| 2026_11_10_102000_create_courses_table.php | courses |
| 2026_11_10_103000_create_course_revisions_table.php | course_revisions |
| 2026_11_10_103601_add_published_revision_fk_to_courses.php | courses |
| 2026_11_15_074819_complete_categories_table.php | categories |
| 2026_11_17_120001_create_password_reset_tokens_table.php | password_reset_tokens |
| 2026_11_17_120002_create_sessions_table.php | sessions |
| 2026_11_17_120003_create_sections_table.php | sections |
| 2026_11_17_120004_create_lessons_table.php | lessons |
| 2026_11_17_120005_create_lesson_assets_table.php | lesson_assets |
| 2026_11_17_120006_create_course_submissions_table.php | course_submissions |
| 2026_11_17_120007_create_orders_table.php | orders |
| 2026_11_17_120008_create_payments_table.php | payments |
| 2026_11_17_120009_create_payment_notifications_table.php | payment_notifications |
| 2026_11_17_120010_create_enrollments_table.php | enrollments |
| 2026_11_17_120011_create_enrollment_grants_table.php | enrollment_grants |
| 2026_11_17_120012_create_lesson_progress_table.php | lesson_progress |
| 2026_11_17_120013_create_reviews_table.php | reviews |
| 2026_11_17_120014_create_review_reports_table.php | review_reports |
| 2026_11_17_120015_create_revenue_policies_table.php | revenue_policies |
| 2026_11_17_120016_create_revenue_allocations_table.php | revenue_allocations |
| 2026_11_17_120017_create_financial_adjustments_table.php | financial_adjustments |
| 2026_11_17_120018_create_payouts_table.php | payouts |
| 2026_11_17_120019_create_payout_items_table.php | payout_items |
| 2026_11_17_120020_create_audit_logs_table.php | audit_logs |
| 2026_11_17_120021_add_settlement_and_currency_constraints.php | orders |
