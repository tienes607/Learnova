# Báo cáo Tích hợp Toàn hệ thống & Ổn định nhánh — Learnova (`integration/learnova-complete`)

- **Ngày thực hiện / cập nhật:** 14/12/2026 (Asia/Ho_Chi_Minh)
- **Nhánh tích hợp:** `integration/learnova-complete`
- **Nguồn căn cứ nghiệp vụ:** Yêu cầu được người dùng phê duyệt mới nhất (ưu tiên #1: điều kiện xem ≥ 90% video để ấn hoàn thành / tự động hoàn thành khi xem hết video) + [`docs/NGHIEP_VU_LEARNOVA_MVP.md`](../NGHIEP_VU_LEARNOVA_MVP.md) (APPROVED, 17/11/2026 — `OD-01` đến `OD-13`, `TD-07`, `TD-08`)
- **Trạng thái hệ thống:** **STABILIZED & VERIFIED** (`777/777 Pest tests passed` · `16/16 Node unit tests passed` · `Pint passed` · `Composer strict validate passed` · `Vite build passed` · `Live HTTP smoke verified`)

---

## A. Executive Summary

- **Mục tiêu tích hợp:** Hợp nhất hoàn chỉnh toàn bộ tính năng giữa nhánh phát triển Student/Instructor/AWS (`feat/merge-student-into-admin-dashboard` + phần mở rộng Video Playback, My Courses, Task 1.7 Course Publication, AWS SSO S3 Profile, 500MB video uploads + cập nhật điều kiện hoàn thành bài học video 90% / tự động hoàn thành khi xem hết video) với phiên bản mới nhất của nhánh `origin/AdminDashboard` (`1ce9579`, xác minh qua `git fetch --all` & `git ls-remote origin`: 0 commit mới chưa tích hợp) trên nhánh tích hợp độc lập `integration/learnova-complete`, không chạm vào hai nhánh gốc.
- **Phạm vi thực hiện:** Git discovery & backup, xử lý conflict, tích hợp Backend/Database/Frontend/Business Logic/AWS S3/Docker/CI/CD, Security Audit, tích hợp quy tắc hoàn thành video 90% / auto-complete, chạy toàn bộ kiểm thử tự động & thực tế, tạo chuỗi commit rõ ràng và cập nhật báo cáo bàn giao.
- **Kết quả tổng quan:** Toàn bộ chức năng của cả 3 vai trò (**Admin**, **Instructor**, **Student**) hoạt động đồng bộ, nhất quán trên cùng một codebase Laravel 12 + Blade + Livewire 4 + Filament + Tailwind CSS v4 + daisyUI 5 + MySQL 8.4 + AWS S3 (SSO / IAM Role). Không phát hiện regression, không có conflict markers, không có secret leakage.

---

## B. Git Integration Summary

| Thông tin Git | Giá trị xác minh |
|---|---|
| **Source Branch (gốc)** | `feat/merge-student-into-admin-dashboard` (`786745ace74ff291c478c6e7a84b9c6be43564cc`) + checkpoint WIP (`4cff48558b7c00eecd5cdfbb20cba90e915acd63`) |
| **Base Branch (`AdminDashboard`)** | `origin/AdminDashboard` (`1ce957951d8ab3b7001a672445201b2540a79237`) — đã xác minh live bằng `git ls-remote origin`, `0` commit mới chưa tích hợp |
| **Integration Branch** | `integration/learnova-complete` |
| **Merge Base giữa `786745a` và `1ce9579`** | `786745a` (vì `origin/AdminDashboard` đã merge `origin/feat/merge-student-into-admin-dashboard` tại `bd0bf68` trước khi thêm `1ce9579`) |
| **Nhánh remote khác (`origin/KieuTien`)** | `8214674` (`Add Register and Log In Features`) — đã được port vào `AdminDashboard` tại `9468a80` và refactor thống nhất tại `1ce9579`, không còn code bị bỏ sót |
| **Backup References (được bảo toàn)** | - `backup/admin-before-integration-20261214` → `1ce9579`<br>- `backup/source-before-integration-20261214` → `786745a`<br>- `backup/source-wip-20261214` → `4cff485`<br>- `backup/integration-before-90pct-update-20261214` → `2949db6`<br>- `stash@{0}` → `4cff485` |
| **Integration Commits trên `integration/learnova-complete`** | 1. `2eb8cf3` — `feat(infra): integrate AWS S3 SSO credential chain, 500MB uploads, and release checks`<br>2. `77cc00b` — `feat(integration): integrate student video playback, learning progress, and instructor publication workflow`<br>3. `9c0d1ef` — `test(integration): add cross-role end-to-end integration tests across Admin, Instructor, and Student`<br>4. `2949db6` — `docs(integration): add Learnova branch integration report and video playback plan`<br>5. `259e60c` — `feat(learning): require 90% video playback for manual completion and auto-complete on video end`<br>6. Commit cập nhật báo cáo tích hợp này (`docs(integration): update Learnova integration report after 90% video completion and full verification`) |
| **Số lượng Git Conflict** | **1** (`resources/views/layouts/student.blade.php` — đã giải quyết bằng kết hợp cả 2 nhóm điều hướng) |
| **Bảo toàn nhánh gốc** | **ĐÃ XÁC MINH:** `feat/merge-student-into-admin-dashboard` giữ nguyên `786745a`; `origin/AdminDashboard` giữ nguyên `1ce9579`; toàn bộ nhánh backup giữ nguyên; **không push lên remote**. |

---

## C. Skills & Tools Usage

| Skill / Tool / Agent | Mục đích sử dụng | Kết quả thực tế |
|---|---|---|
| `laravel-best-practices` | Kiểm soát kiến trúc MVC + Service Layer, FormRequest validation, Blade component conventions, Policy/Gate/Middleware, migration an toàn & bảo mật | Áp dụng xuyên suốt Phase 4–10; giữ nguyên DB integrity `ck_lesson_progress_1`, không phát sinh N+1 hay logic rò rỉ ra Controller/Blade |
| `testing-best-practices` | Thiết kế và kiểm chứng `CourseIntegrationTest.php`, `LearningProgressAndMyCoursesTest.php`, `LearningVideoPlayer.test.js`, cô lập `Storage::fake()` | Bổ sung đầy đủ test cho ngưỡng 90% & auto-complete; đạt **777/777 Pest tests passed** và **16/16 Node unit tests passed** |
| `tailwindcss-development` | Kiểm tra hợp nhất layout Tailwind v4 + daisyUI 5 (`layouts/student.blade.php`, `publication.blade.php`, `learning/*`) | `npm run build` pass sạch (`1.15s`), 0 lỗi cú pháp CSS |
| `infer-conventions` | Đối chiếu quy ước giữa `AdminDashboard` (`1ce9579`) và nhánh nguồn (`CoursePolicy`, Filament navigation, AuthService) | Giữ nguyên convention song song giữa Admin Filament và Student/Instructor Blade+Livewire |
| `git`, `docker compose`, `pest`, `pint`, `node --test`, `vite`, `curl` | Khảo sát nhánh live (`git fetch`/`ls-remote`), kiểm tra migration, lint, build, chạy toàn bộ automated & live HTTP smoke tests | Tất cả kiểm tra chạy thực tế với bằng chứng đầu ra xác minh |

*(Các skill `fluxui-development` và `volt-development` có cài đặt nhưng không áp dụng cho phạm vi tích hợp này.)*

---

## D. Feature Integration Matrix

| Module / Feature | Source Branch (`feat/merge-student-into-admin-dashboard` + WIP) | `origin/AdminDashboard` (`1ce9579`) | Final Implementation (`integration/learnova-complete`) | Status |
|---|---|---|---|---|
| **Authentication & Active Guard** | Custom Web Session Auth + `EnsureUserIsActive` | Refactor `Auth\LoginRequest` kế thừa `BaseLoginRequest`, thống nhất `/admin/login` & `/instructor/login` → `/login`, cấu hình throttle từ `config('auth.login_attempts_per_minute')` | Giữ bản refactor thống nhất từ `1ce9579`, bảo toàn CSRF & `EnsureUserIsActive` | **PASS** |
| **Admin Dashboard & Governance** | Merge từ `AdminDashboard` cũ (`9468a80`) | Bổ sung `HasTableWidthToggle`, `panel-history.js`, `SystemAuditLog` filters, `ApplyVnpayPayout`, VNPAY Sandbox Payouts, `CourseGovernance` approve/reject/unpublish | Giữ nguyên 100% tính năng mới của `AdminDashboard` (`1ce9579`), xác minh tương thích với submission mới của Giảng viên | **PASS** |
| **Instructor Finance Panel ↔ Course Studio** | Figma Course Studio (`/instructor/courses`, `curriculum`, `lessons`, `publication`) | Filament Instructor Panel (`/instructor`, `/instructor/finance/history`) + link chéo 2 chiều giữa Finance Panel và Course Studio | Hợp nhất trơn tru cả 2 không gian; giảng viên chuyển đổi tự do giữa **Khóa học của tôi** (Figma) và **Báo cáo doanh thu / Số dư & chi trả** (Filament) | **PASS** |
| **Instructor Course Publication (Task 1.7)** | `CoursePublicationService`, `publication.blade.php`, preflight checklist, immutable `CourseRevision` + `CourseSubmission (pending)` + `AuditLog` | `CourseGovernance::approve()` / `reject()` phía Admin | Kết nối end-to-end: Giảng viên gửi duyệt v1/v2 → Admin duyệt/từ chối → cập nhật trạng thái & lịch sử | **PASS** |
| **Instructor Lesson Editor UX** | Tự đọc thời lượng video metadata trên trình duyệt + redirect về `curriculum` sau khi lưu bài học + Range `206` / S3 Presigned preview | `LessonEditor` cơ bản (Task 1.6) | Tích hợp đầy đủ, `LessonEditorTest` pass 100% | **PASS** |
| **Student Catalog, Detail & Purchase History** | Trang chủ, Khám phá, Chi tiết khóa học + nút **Vào học ngay** | Bổ sung liên kết **Lịch sử mua hàng** (`orders.index`) trong `layouts/student.blade.php` + VNPAY checkout | Hợp nhất đủ **Khám phá**, **Khóa học của tôi**, **Lịch sử mua hàng**, **Không gian giảng viên** (desktop & mobile) | **PASS** |
| **Student Video Playback, My Courses & Progress** | `EnrollmentPolicy::learn`, `LearningService`, `LessonMediaAccessService`, `LearningController`, `video-player.js`, S3 Presigned URL + Local Range `206`, stale `409` | Chưa có | Tích hợp đầy đủ + áp dụng quy tắc phê duyệt mới: bài học video phải đạt ≥ 90% (tính theo vị trí xa nhất, cho phép tua) mới mở khóa nút **Hoàn thành bài học**, hoặc xem hết (`ended`) sẽ tự động đánh dấu hoàn thành; bài học văn bản hoàn thành ngay; kiểm chứng bằng Pest + 13 Node player tests | **PASS** |
| **AWS S3 SSO & 500MB Uploads** | Default Credential Provider Chain (`AWS_PROFILE=learnova-dev`), 2 bucket private độc lập, `uploads.ini` (`512M`/`520M`), `Dockerfile.release` & `test-release.sh` | Cấu hình S3 mặc định cũ | Tích hợp đầy đủ cấu hình SSO local + tương thích EC2 IAM Role & GitHub Actions OIDC | **PASS** |

---

## E. Conflict Resolution Report

| File / Module | Conflict Type | Root Cause | Resolution | Reason | Status |
|---|---|---|---|---|---|
| `resources/views/layouts/student.blade.php` | **Git Conflict (`UU`) + UI Conflict** | Nhánh nguồn thay placeholder **Khóa học của tôi** bằng link `route('learning.index')`; nhánh `1ce9579` chèn link **Lịch sử mua hàng** (`route('orders.index')`) ngay cạnh trên cả desktop và mobile nav | Giữ **cả hai** liên kết (`Khóa học của tôi` → `learning.index` + `Lịch sử mua hàng` → `orders.index` có kiểm `@if ($canViewPurchaseHistory)`) trên cả desktop và mobile | Bảo toàn 100% chức năng hợp lệ của cả hai nhánh; xác minh bởi `CourseIntegrationTest` | **Resolved & Verified** |
| `app/Services/LearningService.php` & `resources/js/video-player.js` | **Business Logic Evolution (Approved Override)** | Đặc tả MVP cũ (17/11/2026) không yêu cầu ngưỡng 90% và không tự hoàn thành khi xem hết video; chủ dự án phê duyệt thay đổi mới yêu cầu ≥ 90% mới ấn được hoàn thành hoặc xem hết video sẽ tự đánh dấu hoàn thành | Thực thi ngưỡng 90% + auto-complete trên cả Frontend và Backend (`CompleteLessonRequest`, `LearningService::markLessonCompleted`) trong khi vẫn giữ `completion_method = 'manual'` để không phá vỡ `ck_lesson_progress_1` & `MvpDatabaseIntegrityTest` | Tuân thủ thứ tự ưu tiên #1 (quyết định mới nhất đã được người dùng phê duyệt) và giữ nguyên tính toàn vẹn dữ liệu | **Resolved & Verified** |
| `app/Policies/CoursePolicy.php` | **Semantic / Authorization** | Admin Filament dùng `viewAny/update/approve/reject/publish/unpublish`; Instructor Studio dùng `*AsInstructor` (`updateAsInstructor` giữ phạm vi Course Basic) | Giữ nguyên toàn bộ Admin abilities & `updateAsInstructor`, bổ sung riêng `viewPublicationAsInstructor` & `submitForReviewAsInstructor` | Không phá vỡ `CourseBasicTest` hay `CourseFilamentTest` | **Resolved & Verified** |
| `docker/Dockerfile.release` & `.github/scripts/test-release.sh` | **Infrastructure / Configuration** | Nhánh nguồn nâng giới hạn upload video lên `512M`/`520M` qua `docker/php/uploads.ini` cho dev Compose nhưng chưa copy vào release image | Copy `uploads.ini` vào `docker/Dockerfile.release` và thêm assertion kiểm tra `upload_max_filesize=512M`, `post_max_size=520M` trong `test-release.sh` | Đảm bảo CI/CD release image khớp cấu hình dev & không bị cắt upload video 500MB trên production | **Resolved & Verified** |
| `app/Filament/Resources/Courses/{Pages/ViewCourse,Schemas/CourseForm}.php` | **Semantic / Storage (Medium)** | Filament Admin đọc/ghi thumbnail khóa học trên disk `public`, trong khi Instructor Course Basic dùng `CourseThumbnailStorage` (`local` / `course_thumbnails_s3` private) | Ghi nhận rõ trong §I (Technical Debt), không sửa tùy tiện để tránh phá vỡ `CourseFilamentTest` hiện tại khi chưa có quyết định thống nhất disk thumbnail giữa Admin & Instructor | Bảo toàn tính ổn định của nhánh `AdminDashboard` và tránh thay đổi hành vi chưa được chốt | **Documented** |

---

## F. Database Changes

- **Migrations mới từ nhánh `origin/AdminDashboard` (`c10e99c`):**
  - `database/migrations/2026_12_11_144811_enable_vnpay_sandbox_payouts.php` — bổ sung cột nullable `payouts.vnpay_checkout_url`, `payment_notifications.payout_id` (FK `payouts.id`), và mở rộng CHECK constraints cho phương thức `vnpay_sandbox`.
- **Migrations từ nhánh nguồn (Video Playback, 90% Watch Gate & Publication):** **0 migration mới** (tái sử dụng 100% bảng `lesson_progress`, `course_revisions`, `course_submissions`, `enrollments`, `enrollment_grants`, `lesson_assets`, `audit_logs` hiện có; giữ nguyên 348 cột & 77 khóa ngoại và constraint `ck_lesson_progress_1`).
- **Kết quả kiểm tra tương thích & an toàn dữ liệu:**
  - `php artisan migrate:status` xác nhận toàn bộ migrations (bao gồm `2026_12_11_144811_enable_vnpay_sandbox_payouts`) đã ở trạng thái `Ran` trên cả **database phát triển `learnova`** (batch 5) và **database kiểm thử `learnova_test`** (batch 2), không sử dụng `migrate:fresh` hay `db:wipe`.
  - `LearnovaSchemaMigrationTest` và `MvpDatabaseIntegrityTest` đều pass trong bộ 777 Pest tests.

---

## G. Security Review

| Issue / Area | Severity | Affected Module | Resolution | Status |
|---|---|---|---|---|
| **IDOR & Cross-course Asset Access** | Critical (Checked) | `LearningController`, `LearningService`, `LessonMediaAccessService` | Mọi `lessonId` & `assetId` bắt buộc xác minh membership trong `publishedRevision.content_snapshot`; `CoursePolicy` trả `404` khi sai chủ sở hữu | **PASS** |
| **Unauthorized Video / PDF Access & Revoked Grant** | Critical (Checked) | `EnrollmentPolicy::learn`, `EnsureUserIsActive`, signed local stream | Kiểm tra active user + active grant (`revoked_at IS NULL`) + `course.blocked_at IS NULL` + chữ ký route; không có video preview công khai (`OD-08`) | **PASS** |
| **Client-side Disabled Button Bypass (90% Watch Gate)** | High (Checked) | `CompleteLessonRequest`, `LearningService::markLessonCompleted` | Kiểm tra ngưỡng 90% / `video_ended` đồng thời ở phía server dưới transaction lock; từ chối `422` khi chưa đạt 90% và không ghi `LessonProgress`/`AuditLog` | **PASS** |
| **Credential & Presigned URL Leakage** | High (Checked) | `LessonAssetStorage`, `LessonMediaAccessService`, `.env.example`, Git diff | Secret scan `0` phát hiện thực (chỉ có giá trị giả lập `example-oidc-secret-value` trong test); không dùng static AWS Access Key; `Log::spy()` xác minh không ghi `X-Amz-Signature` hay signed URL vào log | **PASS** |
| **Stale Revision & Completion Integrity** | High (Checked) | `LearningService`, `CoursePublicationService`, `ck_lesson_progress_1` | Stale `revision_id` / `content_version` trả `409 Conflict`; heartbeat không bao giờ tự hoàn thành; `completed_at` bất biến; `AuditLog` có `idempotency_key` | **PASS** |
| **Livewire Temp Upload Directory Permissions** | Medium (Fixed) | `storage/app/private/livewire-tmp`, `docker-compose.override.yml` | Container chạy đúng `uid=1000:1000` qua `docker-compose.override.yml` + quyền `775` cho `livewire-tmp` & `lesson-assets` | **Fixed & Verified** |
| **AWS SSO Cache `:ro` Refresh Warning** | Low (Operational) | `docker-compose.override.yml` (`~/.aws/sso/cache:ro`) | Chấp nhận theo quyết định bảo mật `:ro`; khi SSO hết hạn chạy `aws sso login --profile learnova-dev` trên host | **Accepted / Documented** |

---

## H. Testing Report

| Test / Check | Command / Method | Result | Evidence | Notes |
|---|---|---|---|---|
| **Git Conflict Markers** | `git grep -n "<<<<<<<\|=======\|>>>>>>>" -- ':!*.puml'` | **PASS** | 0 conflict markers trong toàn bộ source code | Chỉ xuất hiện dòng mô tả lệnh kiểm tra trong file báo cáo này |
| **PHP Syntax Lint** | `php -l` trên toàn bộ file PHP thay đổi từ `1ce9579` | **PASS** | `PHP_LINT_OK` (exit code `0`) | Không lỗi cú pháp PHP 8.3 |
| **Composer Validate (Strict)** | `docker compose exec -T app composer validate --strict --no-check-publish` | **PASS** | `./composer.json is valid` | Khớp chính xác lệnh CI `quality` |
| **Docker Compose Validate** | `docker compose config --quiet` | **PASS** | `DOCKER_COMPOSE_OK` (exit code `0`) | Hợp lệ cả `docker-compose.yml` + `override` |
| **Laravel Routes Check** | `docker compose exec -T app php artisan route:list --except-vendor` | **PASS** | 97 dòng route nạp sạch, 0 lỗi binding/controller | Không trùng tên route hoặc thiếu controller |
| **Laravel Pint** | `docker compose exec -T app vendor/bin/pint --dirty --format agent` | **PASS** | `{"tool":"pint","result":"passed"}` | 0 lỗi code style |
| **Frontend Vite Build** | `npm run build` | **PASS** | Built in `1.15s` (`app-Dv6dKNF3.js` `6.89 kB` gzip) | Tailwind v4 + daisyUI 5 sạch lỗi |
| **Node JS Unit Tests** | `docker compose exec -T app node --test tests/Unit/PanelHistory.test.js tests/Unit/LearningVideoPlayer.test.js` | **PASS** | **16 passed, 0 failed** (`111.81ms`) | Bao phủ Panel History (3) + Video Player URL renewal/keepalive/resume/90% gate/auto-complete (13) |
| **Full Pest Suite (MySQL 8.4)** | `docker compose exec -T app php -d memory_limit=1G vendor/bin/pest --compact` | **PASS** | **777 passed, 0 failed, 0 skipped (5,466 assertions, 61.08s)** | Bao gồm toàn bộ Admin, VNPAY, Auth, Instructor, Student, Video Playback, 90% Watch Gate, Publication, E2E Integration |
| **Live HTTP Smoke (Nginx → PHP-FPM)** | `curl` vào `http://localhost:8080` (`/`, `/courses`, `/login`, `/admin/login`, `/instructor/login`, `/my-courses`, `/instructor/courses`) | **PASS** | `/` `200`, `/courses` `200`, `/login` `200`, `/admin/login` `302`, `/instructor/login` `302`, `/my-courses` `302`, `/instructor/courses` `401` | Xác nhận routing + auth guard thực tế |
| **Live AWS S3 Smoke Test** | Đã xác minh ở lượt tích hợp `2949db6` trên `learnova-dev-lesson-assets` (`Range: bytes=0-63`); không thay đổi cấu hình AWS ở `259e60c` | **PASS (Prior) / NOT RE-RUN** | `HTTP 206 Partial Content`, `Content-Range: bytes 0-63/1024` (lần chạy 14/12/2026); `AwsS3ConfigurationTest` & `LessonAssetStorageMediaDeliveryTest` pass trong bộ 777 Pest tests | Không sửa code S3 trong `259e60c` |
| **Release Docker Image CI Script** | `.github/scripts/test-release.sh` | **NOT VERIFIED LOCALLY** | Đã kiểm tra `Dockerfile.release`, `ci.yml` và `uploads.ini` | Chạy đầy đủ trên GitHub Actions CI khi push PR |

- **Lỗi tồn tại trước merge:** 0 lỗi trong bộ test cơ sở.
- **Regression phát sinh và đã xử lý:** 1 lỗi test-only ở `CourseIntegrationTest.php` (`Range` header rò rỉ sang request PDF kế tiếp ở lượt tích hợp đầu) — đã sửa và pass 100%; cập nhật test completion payload sau khi bật quy tắc 90% video watch.

---

## I. Remaining Issues & Technical Debt

1. **Blockers:** **Không có (0 blockers).**
2. **Known Technical Debt (ngoài phạm vi merge hiện tại):**
   - **Admin vs Instructor Thumbnail Disk:** Filament Admin `CourseForm`/`ViewCourse` đang dùng disk `public`, trong khi Instructor `CourseThumbnailStorage` dùng disk private `local` / `course_thumbnails_s3`. Nên thống nhất trong một task riêng có phê duyệt sau khi nghiệm thu tích hợp.
   - **Instructor Course Edit sau khi đã có Revision (`CoursePolicy::updateAsInstructor`):** Hiện giữ đúng phạm vi Course Basic (chặn sửa nháp khi đã có revision, để bảo toàn `CourseBasicTest`). Nếu muốn cho giảng viên chỉnh sửa lại nội dung khóa sau khi bị Admin từ chối rồi gửi v2, cần mở rộng `CoursePolicy::updateAsInstructor` ở task kế tiếp.
   - **Free Enrollment & Paid Checkout UI trên `/courses/{slug}`:** Nút "Đăng ký học miễn phí" / "Mua khóa học" trên trang chi tiết khóa học vẫn đang là bước tiếp theo (`Task 2.3` / `Task 2.4`), chưa thuộc phạm vi merge này.
3. **Unverified Items:**
   - Chưa chạy script `.github/scripts/test-release.sh` đóng gói Docker release image cục bộ (chỉ xác minh `Dockerfile.release`, `ci.yml` & `uploads.ini`).
   - Chưa thực hiện kiểm thử tự động trên trình duyệt thật (Playwright/Dusk không cài sẵn trong repo); kiểm thử browser thủ công được hướng dẫn chi tiết ở mục J.

---

## J. How to Run (Hướng dẫn chạy thử trên nhánh `integration/learnova-complete`)

```bash
# 1. Xác nhận đang ở nhánh tích hợp
git checkout integration/learnova-complete

# 2. (Nếu sử dụng AWS S3 local với SSO) Đăng nhập AWS SSO trên host
aws sso login --profile learnova-dev

# 3. Khởi động toàn bộ Docker services (tự động nạp docker-compose.override.yml với UID 1000)
docker compose up -d

# 4. Chạy migration an toàn (KHÔNG dùng migrate:fresh)
docker compose exec -T app php artisan migrate --no-interaction
docker compose exec -T -e DB_DATABASE=learnova_test app php artisan migrate --no-interaction

# 5. Build frontend assets
npm run build

# 6. Chạy toàn bộ automated tests (Pint + Node unit tests + Pest)
docker compose exec -T app vendor/bin/pint --dirty --format agent
docker compose exec -T app node --test tests/Unit/PanelHistory.test.js tests/Unit/LearningVideoPlayer.test.js
docker compose exec -T app php -d memory_limit=1G vendor/bin/pest --compact
```

- **Truy cập ứng dụng:** `http://localhost:8080`
- **Cổng đăng nhập thống nhất:** `http://localhost:8080/login` (cả `/admin/login` và `/instructor/login` đều tự chuyển về `/login` và điều hướng đúng theo vai trò sau đăng nhập):
  - **Admin:** `admintest@gmail.com` / `12345` (hoặc `admin@learnova.test` / `LearnovaDemo!2026`) → `/admin`
  - **Giảng viên:** `giangvientest@gmail.com` / `12345` (hoặc `minh@learnova.test` / `LearnovaDemo!2026`) → `/instructor` (Tài chính) & `/instructor/courses` (Course Studio chuẩn Figma)
  - **Học viên:** `sinhvientest@gmail.com` / `12345` (hoặc `student1@learnova.test` / `LearnovaDemo!2026`) → `/my-courses`, `/learn/{slug}`, `/orders`

---

## K. Deployment Readiness

| Hạng mục | Trạng thái | Căn cứ đánh giá |
|---|---|---|
| **Backend** | **READY** | 777/777 Pest tests pass, 0 lỗi PHP lint/Pint, Service Layer + FormRequest + Policy nhất quán |
| **Frontend** | **READY** | `npm run build` pass, 16/16 Node JS unit tests pass, navigation & layouts đồng bộ, 90% video watch gate & auto-complete hoạt động in-place |
| **Database** | **READY** | Migration ở trạng thái `Ran` trên cả `learnova` & `learnova_test`, 0 phá dữ liệu, constraints MySQL 8.4 pass |
| **Business Logic** | **READY** | Khớp yêu cầu phê duyệt mới nhất (90% / auto-complete video) & `NGHIEP_VU_LEARNOVA_MVP.md` (`OD-08`, `OD-11`, `SQ-MVP-03`, `SQ-MVP-06`) |
| **Authentication** | **READY** | Web Session Auth thống nhất tại `/login`, rate limit & `EnsureUserIsActive` kiểm chứng pass |
| **Authorization** | **READY** | `CoursePolicy`, `EnrollmentPolicy`, `RolePermissionsTest`, `LearningAuthorizationTest` pass 100% |
| **Security** | **READY** | 0 secret leakage, chống IDOR/XSS/CSRF/stale 409, server-side 90% gate, signed media & safe error logging pass |
| **AWS Integration** | **READY WITH CONDITIONS** | Hoạt động với AWS SSO local & Default Credential Provider Chain (Live S3 Range `206` verified ở `2949db6`); Production cần gắn EC2/ECS IAM Role & cấu hình `AWS_BUCKET` / `AWS_LESSON_ASSETS_BUCKET` riêng |
| **Docker** | **READY WITH CONDITIONS** | Dev Compose hoạt động ổn định (`uid=1000`, Nginx `520M`, PHP `512M`); `Dockerfile.release` đã bổ sung `uploads.ini` và cần chạy xác minh trên CI |
| **Testing** | **READY** | 777 Pest tests + 16 Node unit tests xanh 100%, tách biệt khỏi AWS thật bằng `Storage::fake()` |
| **CI/CD Readiness** | **READY WITH CONDITIONS** | `composer validate --strict --no-check-publish` & Pint pass; sẵn sàng mở PR để GitHub Actions chạy full pipeline (`quality`, `ci`, `test-release.sh`) |
