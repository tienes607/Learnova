# Learnova — Tổng quan hệ thống cho AI agent và thành viên nhóm

Đọc file này trước khi sửa code. Nó cho biết hệ thống đang chạy thế nào, file nằm ở đâu và quy tắc nào không được phá. Khi code thay đổi làm file này sai, hãy sửa file này trong cùng pull request.

## 1. Learnova là gì

Learnova là nền tảng thương mại điện tử bán khóa học video quay sẵn, thanh toán bằng VND qua VNPAY. Giao diện và thông báo lỗi viết bằng **tiếng Việt**.

Ba vai trò, **mỗi tài khoản chỉ có một role** (`users.role`): `student`, `instructor`, `admin`. **Quyền học không phụ thuộc role.** Người dùng học được một khóa khi có `EnrollmentGrant` còn hiệu lực, kể cả khi họ là instructor.

## 2. Thứ tự nguồn sự thật

1. [`docs/NGHIEP_VU_LEARNOVA_MVP.md`](NGHIEP_VU_LEARNOVA_MVP.md) là nghiệp vụ đã được chủ dự án duyệt, gồm các quyết định OD-01 đến OD-13. Đây là nguồn có thẩm quyền cao nhất.
2. Schema trong `database/migrations` (có CHECK, trigger, FK RESTRICT).
3. Code và test hiện tại.
4. Các tài liệu khác trong `docs/` (database, devops). Tài liệu devops có ghi trạng thái `PROPOSED` và nhắc tới nhánh `integration/learnova-complete` là tài liệu lập kế hoạch cũ. Việc deploy đã xong, nên code và CI hiện tại mới là căn cứ đúng.

Nếu code khác nghiệp vụ, **ghi lại chênh lệch và hỏi trước**, không tự sửa cho khớp. Những chênh lệch đã biết nằm ở mục 9.

## 3. Stack thực tế

| Tầng | Công nghệ |
| --- | --- |
| Backend | PHP 8.3 (container), Laravel 12, Eloquent |
| Kiến trúc | Controller / Livewire / Filament → FormRequest + Policy → **Service class** (`app/Services`) → Model |
| Admin UI | **Filament 5**, panel `admin` tại `/admin` |
| Instructor UI | Hai phần cùng nằm dưới `/instructor`: route Blade riêng (`routes/web.php`, khóa học, báo cáo, payout) và Filament panel `instructor` (trang doanh thu) |
| Student / public UI | Blade + Livewire (`app/Livewire`), Tailwind CSS v4 + daisyUI 5, có Flux CSS |
| Auth | Controller tự viết (`app/Http/Controllers/Auth`) + `AuthService`, dùng Laravel web session. **Không dùng Sanctum hay token API, cũng không có Fortify.** |
| Phân quyền | Bảng `roles`, `permissions`, `role_permissions`. Kiểm bằng `User::hasPermission()`, Policy (`app/Policies`), middleware `EnsureUserIsActive` và `EnsureCourseInstructor` |
| Database | MySQL 8.4 (test cũng chạy MySQL, **không dùng SQLite**) |
| File | Disk `local` hoặc S3 (`league/flysystem-aws-s3-v3`), cấu hình trong `config/course-basic.php` |
| Tiền | `brick/math` (`BigDecimal`, `BigInteger`). **Không dùng float.** |
| Test | Pest 3, cộng thêm Node test (`tests/Unit/*.test.js`), Newman và k6 (`tests/api`) |
| Hạ tầng | Docker Compose (app PHP-FPM, Nginx ở cổng 8080, MySQL ở cổng 3308). Production chạy trên Railway (`Dockerfile.railway`, supervisord gồm php-fpm, nginx và `schedule:work`) |

## 4. Bản đồ thư mục

```
app/
  Services/          Toàn bộ nghiệp vụ. Mỗi class lo một use case (CreateOrder, SettlePurchase, ...)
  Http/Controllers/  Mỏng: validate bằng FormRequest rồi gọi Service. Gồm Auth/, Instructor/, Student/
  Http/Requests/     FormRequest cho mọi input
  Http/Middleware/   EnsureUserIsActive (chặn tài khoản bị khóa), EnsureCourseInstructor, ...
  Policies/          Phân quyền theo ownership và trạng thái
  Models/            23 model, xem mục 5
  Filament/          Resources/, Pages/, Widgets/ của panel admin. Instructor/ là panel instructor.
                     Support/ chứa trait và helper dùng chung (report date range, actions, ...)
  Livewire/          Instructor/Curriculum, Instructor/LessonEditor, Student/Catalog
  Notifications/     Email duyệt/từ chối khóa, mã xác nhận payout
routes/web.php       Toàn bộ route web: public, learner, đơn hàng/VNPAY, /instructor/*
routes/auth.php      Đăng nhập, đăng ký, quên mật khẩu
routes/console.php   Lệnh và lịch: orders:expire, payments:vnpay-reconcile (mỗi phút)
bootstrap/app.php    Đăng ký middleware và exception (Laravel 12, không có Kernel.php)
database/seeders/    LearnovaDemoSeeder: dữ liệu demo đầy đủ
docs/                Nghiệp vụ, schema, devops, đặc tả webhook VNPAY (vnpay.openapi.json)
tests/Feature        Test chính. EndToEnd/ chứa luồng admin và checkout. Support/ chứa fixture dùng chung
```

## 5. Mô hình dữ liệu cốt lõi

| Nhóm | Model | Ghi chú quan trọng |
| --- | --- | --- |
| Tài khoản | `User`, `DemoWallet`, `AuditLog` | Soft delete. Email được lowercase và unique vĩnh viễn, kể cả với tài khoản đã soft delete |
| Catalog | `Category` | Cây cha/con, không cho tạo chu trình |
| Khóa học | `Course`, `CourseRevision`, `CourseSubmission` | `Course` chứa **draft**. Phần hiển thị công khai đọc từ revision đã duyệt (`published_revision_id`, có `content_snapshot` JSON) |
| Nội dung | `Section`, `Lesson`, `LessonAsset` | Archive, không xóa. Asset là private, chỉ truy cập qua URL có hạn |
| Bán hàng | `Order`, `Payment`, `PaymentNotification` | Một order chỉ có một khóa. Một order có nhiều lần thanh toán (payment). Mọi bản tin IPN đều được lưu |
| Quyền học | `Enrollment`, `EnrollmentGrant`, `LessonProgress` | Revoke và restore làm **trên grant**, giữ nguyên grant ID và progress |
| Review | `Review`, `ReviewReport` | Mỗi enrollment một review, rating từ 1 đến 5 |
| Tài chính | `RevenuePolicy`, `RevenueAllocation`, `FinancialAdjustment`, `Payout`, `PayoutItem` | Append-only, lưu snapshot policy. Không sửa allocation cũ |

Schema chi tiết: `docs/database/FINAL_DATABASE_SCHEMA.md` và `docs/database/v3-erd.mmd`. Muốn xem schema thật thì dùng Boost `database-schema`.

## 6. Các luồng nghiệp vụ chính

**Xuất bản khóa học:** instructor sửa draft (`CourseBasicService`, `CourseSectionService`, `CourseLessonService`) → `CoursePublicationService::submit` tạo revision bất biến kèm submission → admin chạy `CourseGovernance::approve` hoặc `reject` → khóa trỏ sang revision mới. Trong lúc chờ duyệt, bản public cũ vẫn phục vụ người học. Các tính năng soạn khóa học chỉ bật khi `COURSE_BASIC_ENABLED=true`.

**Đăng ký khóa free:** `EnrollFreeCourse` tạo enrollment và grant với `source=free`. Không tạo order 0đ, không tạo revenue allocation.

**Mua khóa trả phí (VNPAY):**
1. `POST /courses/{slug}/orders` → `CreateOrder` lưu snapshot giá và revision, đặt `expires_at` sau 60 phút ([quyết định 001](decisions/001-payment-timeout.md)).
2. `POST /orders/{order}/payments/vnpay` → `VnpayCheckout::start` tạo `Payment`, ký URL bằng `VnpayGateway`, chuyển trình duyệt sang VNPAY.
3. VNPAY gọi `GET /payments/vnpay/ipn` → `ApplyVnpayNotification` kiểm chữ ký, merchant, số tiền và chống xử lý trùng, rồi `SettlePurchase::fromVerifiedPayment` cấp grant và gọi `AllocatePaymentRevenue::record`.
4. **Redirect từ trình duyệt không bao giờ cấp quyền học.** Lệnh `payments:vnpay-reconcile` tra cứu lại các giao dịch chưa rõ kết quả. Tiền về sau khi order đã hết hạn được đánh dấu `reconciliation_status=required` để admin tự đối soát (OD-04B).

**Chia doanh thu:** `RevenueSplit::calculate`: phần instructor = `half_up(B × rate)`, platform = `B − instructor`, kèm `rounding_delta`. Tỉ lệ mặc định là 70/30. Phải đảm bảo tổng hai phần luôn đúng bằng B.

**Chi trả cho instructor:** `ManageInstructorPayouts` (tạo lệnh, giữ chỗ allocation, xác nhận) dùng `InstructorRevenueSummary` để tính số dư khả dụng. Có ba phương thức: `manual_bank_transfer`, `demo_wallet` và `vnpay_sandbox` (hai phương thức sau chỉ dùng ở sandbox). IPN cho payout đi qua `ApplyVnpayPayout`. Khoản tiền chỉ đủ điều kiện chi sau 7 ngày kể từ lúc thanh toán được xác minh.

**Tài khoản cá nhân:** `ManageOwnAccount` cho người dùng tự sửa hồ sơ và đổi mật khẩu. Student và admin dùng `/profile`, instructor dùng `/instructor/profile`; cả hai gửi form về cùng route `profile.*`. Email, role và status không sửa được tại đây. Đổi mật khẩu ghi `AuditLog` và xóa các session khác trong bảng `sessions` (chỉ có tác dụng khi `SESSION_DRIVER=database`).

**Học tập:** `LearningService` và `LessonMediaAccessService` (URL video/tài liệu có hạn, có route stream được ký). Người học tự bấm hoàn thành bài (`CompleteLesson`), không tự hoàn thành theo phần trăm video. Request mang revision cũ bị từ chối (`StaleCourseRevisionException`).

## 7. Quy tắc bất biến (không được phá)

- **Tiền:** VND nguyên đồng. DB dùng `DECIMAL(19,2)`, rate dùng `DECIMAL(9,6)`. Model cast decimal sang string. Tính toán bằng `brick/math`, không dùng float.
- **Idempotency:** IPN, retry và double-click không được cấp quyền, ghi doanh thu hay chi tiền hai lần. Mọi writer tiền và quyền đều dùng `DB::transaction` cộng `lockForUpdate()`, đọc lại trạng thái bên trong lock, và dùng `idempotency_key`.
- **Không gọi VNPAY, S3 hay gửi mail bên trong transaction** có thể chạy lại (mỗi lần chạy lại sẽ nhân side effect).
- **Lịch sử:** không hard delete dữ liệu đang được tham chiếu. User, course và review dùng soft delete. Section, lesson và asset dùng archive. Dữ liệu tài chính và audit là append-only. FK để RESTRICT.
- **Audit:** đổi role, khóa/mở khóa tài khoản, duyệt khóa học, cấp/revoke grant, settlement, payout, policy và moderation đều ghi `AuditLog` trong cùng transaction.
- **Bảo mật:** kiểm quyền ở server (Policy hoặc permission), không tin ID gửi từ client. Không log secret, payload ngân hàng hay chữ ký. Media chỉ truy cập qua URL có hạn sau khi kiểm grant.
- **Phạm vi MVP (không làm):** chứng chỉ, giỏ hàng nhiều khóa, multi-role, Sanctum/API token, HLS/preview video, refund request, Q&A hay mạng xã hội, lịch sale tự động. Xem mục 16 của tài liệu nghiệp vụ.

## 8. Chạy, test và quy ước code

```sh
docker compose up -d                                   # app, nginx (http://localhost:8080), db
docker compose exec app php artisan migrate --seed     # LearnovaDemoSeeder
docker compose exec -T -e DB_DATABASE=learnova_test app php artisan migrate --no-interaction
docker compose exec -T app php vendor/bin/pest --compact tests/Feature/SomeTest.php
vendor/bin/pint --dirty --format agent                 # bắt buộc sau khi sửa PHP
npm run build                                          # hoặc npm run dev
```

- Tài khoản demo: `admin@learnova.test`, `minh@learnova.test`, `linh@learnova.test` (instructor), `student1@learnova.test`... Mật khẩu xem trong `database/factories/UserFactory.php`.
- Test dùng database MySQL **`learnova_test`** (đã ép trong `phpunit.xml`). Fixture dùng chung nằm ở `tests/Support` (`Checkout`, `VnpayPurchase`, `LearningFixture`, `ModelFixture`). Nhóm `admin-payment` được khai báo trong `tests/Pest.php`.
- Mỗi thay đổi code phải có test thêm mới hoặc cập nhật. CI (`.github/workflows/ci.yml`) chạy Pint, composer/npm audit, gitleaks, Vite build, Pest kèm coverage, Newman và k6.
- Quy ước PHP: luôn có curly braces, khai báo return type, dùng constructor promotion, `casts()` method. Service nhận dependency qua constructor và lỗi nghiệp vụ ném `DomainException` với thông báo tiếng Việt.
- Tạo file bằng `php artisan make:* --no-interaction`. Không thêm dependency khi chưa được duyệt.
- Git: làm trên nhánh riêng rồi mở PR vào `main` (main có ruleset yêu cầu check `quality` và `ci`). Commit message theo kiểu `feat:`, `fix:`, `test:`, `build:`.
- Biến môi trường quan trọng: `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, `VNPAY_CALLBACK_BASE_URL`, `COURSE_BASIC_ENABLED`, `LESSON_ASSET_DISK`, `PAYOUT_*_SOURCE_ACCOUNTS`. Xem `.env.example`. **Không commit `.env`.**

## 9. Chênh lệch đã biết giữa code và nghiệp vụ

| Chủ đề | Nghiệp vụ | Code hiện tại |
| --- | --- | --- |
| Phí cổng thanh toán | Platform chịu toàn bộ | `RevenuePolicy.fee_rule` có thêm tùy chọn `deduct_before_split` (trừ phí trước khi chia) |
| Phương thức payout | Chỉ chuyển khoản thủ công | Có thêm `demo_wallet` và `vnpay_sandbox` cho môi trường demo |

Đừng tự "sửa" các điểm trên. Hỏi chủ dự án trước, rồi cập nhật bảng này.

## 10. Tài liệu sâu hơn

- Tra cứu theo tính năng hoặc mã FR: `docs/FEATURE_MAP.md`
- Nghiệp vụ: `docs/NGHIEP_VU_LEARNOVA_MVP.md`
- Database: `docs/database/`
- Triển khai trên Railway: `docs/devops/LEARNOVA_RAILWAY_RUNBOOK.md`, `LEARNOVA_RAILWAY_ARCHITECTURE.md`
- VNPAY: `README.md`, `docs/vnpay.openapi.json`, `tests/Feature/OrderPaymentControllerTest.php`
