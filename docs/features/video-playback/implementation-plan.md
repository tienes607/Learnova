# Kế hoạch phân tích, thiết kế và triển khai: Tính năng Xem Video Bài Học & Tiến Độ Học Tập — Learnova

- **Trạng thái:** `COMPLETED — ĐÃ PHÊ DUYỆT, TRIỂN KHAI & KIỂM CHỨNG ĐẦY ĐỦ` (`733 passed / 4997 assertions`, live S3 Range `206` verified)
- **Nhánh Git hiện tại:** `feat/merge-student-into-admin-dashboard`
- **Nguồn nghiệp vụ tối cao:** [`docs/NGHIEP_VU_LEARNOVA_MVP.md`](../../NGHIEP_VU_LEARNOVA_MVP.md) (APPROVED, 17/11/2026 — `OD-01` đến `OD-13`, `TD-07`, `TD-08`)
- **Tài liệu kiến trúc & thiết kế đối chiếu:**
  - [`docs/architecture/technology-stack-and-architecture.md`](../../architecture/technology-stack-and-architecture.md)
  - [`docs/architecture/sequence-diagram-audit.md`](../../architecture/sequence-diagram-audit.md)
  - [`docs/database/mvp-approved-sequences.md`](../../database/mvp-approved-sequences.md) (`SQ-MVP-02`, `SQ-MVP-06`)
  - [`docs/implementation/frontend-implementation-plan.md`](../../implementation/frontend-implementation-plan.md) (`Task 2.6`)
  - Mockup Figma nội bộ: `student-04-hoc-tap.png`, `student-09-mobile-hoc-tap.png`, `student-05-khoa-hoc-cua-toi.png`

---

## 0. Kiểm kê Skills và Báo cáo áp dụng theo giai đoạn

### 0.1. Danh sách Skills thực tế đã cài đặt trong môi trường

Đã kiểm tra thư mục `.agents/skills/` trong repository:

| Skill thực tế | Phạm vi áp dụng cho tác vụ này | Trạng thái đọc & kích hoạt |
|---|---|---|
| `laravel-best-practices` | Kiến trúc MVC + Service Layer, Policy/Gate/Middleware, Eloquent chống N+1, validation, bảo mật (IDOR, mass assignment, file/storage), migrations (`rules/architecture.md`, `rules/security.md`, `rules/migrations.md`, `rules/db-performance.md`) | **Đã đọc đầy đủ & kích hoạt** |
| `testing-best-practices` | Chiến lược kiểm thử Pest, HTTP/auth boundaries, security negative tests, dependency isolation (`Storage::fake()`), tách AWS smoke test (`rules/endpoint-tests.md`, `rules/security.md`) | **Đã đọc đầy đủ & kích hoạt** |
| `tailwindcss-development` | Tailwind CSS v4 CSS-first (`@theme`), responsive layout desktop/tablet/mobile, đồng bộ daisyUI 5 `[data-theme="learnova"]` | **Đã đọc đầy đủ & kích hoạt** |
| `infer-conventions` | Đối chiếu coding conventions thực tế của Learnova (Service pattern, Policy `Response::denyAsNotFound()`, class-based Livewire 4, Pest feature tests) | **Đã đọc đầy đủ & kích hoạt** |
| `fluxui-development` | Chỉ dùng cho `<flux:*>` — **không áp dụng** cho không gian Student/Learning (Learnova dùng Blade + daisyUI 5 + Tailwind v4 theo `frontend-implementation-plan.md`) | Đã kiểm kê — Không áp dụng |
| `volt-development` | Chỉ dùng cho Livewire Volt — **không áp dụng** (Learnova dùng class-based Livewire 4 trong `app/Livewire/{Instructor,Student}/`) | Đã kiểm kê — Không áp dụng |

### 0.2. Thông báo rõ các nhóm Skill không tồn tại độc lập

Các tên nhóm năng lực tham khảo sau **không tồn tại dưới dạng Skill độc lập** trong `.agents/skills/`:
- `project-discovery`, `brainstorming`, `requirements-analysis`, `software-architecture`, `implementation-planning`, `aws-s3-integration`, `security-review`, `test-driven-development`, `systematic-debugging`, `code-review`, `verification-before-completion`.

**Biện pháp bù đắp minh bạch:** Các nguyên tắc kỹ thuật tương ứng được thực thi trực tiếp thông qua các rules chuyên sâu đã đọc của `laravel-best-practices`, `testing-best-practices`, `tailwindcss-development`, `infer-conventions` kết hợp chuẩn `AGENTS.md` và đặc tả `docs/NGHIEP_VU_LEARNOVA_MVP.md`.

---

## 1. Giai đoạn 1 — Khảo sát dự án (Project Discovery)

### Báo cáo sử dụng Skills (Giai đoạn 1)
1. **Skills sử dụng:** `infer-conventions`, `laravel-best-practices`.
2. **Mục đích:** Thu thập bằng chứng trực tiếp từ codebase, migrations, cấu hình AWS/Docker và tài liệu nghiệp vụ để tái sử dụng đúng các thành phần đã có, phát hiện xung đột đặc tả trước khi thiết kế.
3. **Kết quả thu được:** Xác minh đủ 22 Models, 27 migrations (đã có sẵn `lesson_progress`, `lesson_assets`, `enrollments`, `enrollment_grants`, `course_revisions`), hệ thống AWS SSO Profile `learnova-dev` + 2 S3 bucket private độc lập, và phát hiện **7 điểm không khớp quan trọng** giữa phạm vi đề xuất ban đầu / Figma / code hiện tại với nghiệp vụ APPROVED.
4. **Cách áp dụng:** Không tạo mới bảng `lesson_progress`/`lesson_assets` hay model trùng lặp; tuân thủ tuyệt đối các ràng buộc `CHECK`/FK hiện có trong MySQL 8.4; đưa các điểm xung đột nghiệp vụ thành **OPEN Decisions** rõ ràng để chủ dự án quyết định.

### 1.1. Trạng thái Git Working Tree trước khi lập kế hoạch

Trên nhánh `feat/merge-student-into-admin-dashboard`, đang có các thay đổi chưa commit từ đợt chuẩn hóa **AWS SSO Local Profile & upload video 500MB** (bộ test hiện tại đã xác minh `706 passed / 4810 assertions`):
- Modified: `.env.example`, `.gitignore`, `Dockerfile`, `app/Services/CourseThumbnailStorage.php`, `app/Services/LessonAssetStorage.php`, `config/filesystems.php`, `docker-compose.yml`, `docker/nginx/conf.d/app.conf`.
- Untracked: `config/livewire.php`, `docker-compose.override.example.yml`, `docker/php/uploads.ini`, `tests/Feature/AwsS3ConfigurationTest.php`.
- **Cam kết:** Không ghi đè, không hoàn tác và không tự ý commit/push các thay đổi trên.

### 1.2. Hiện trạng triển khai trong Repository (có dẫn chứng thực tế)

| Nhóm | Đã triển khai (Có thể tái sử dụng ngay) | Chưa triển khai (Cần xây dựng trong kế hoạch này) |
|---|---|---|
| **Database & Models** | - `enrollments` (`2026_11_17_120010_create_enrollments_table.php`, `App\Models\Enrollment`: `started_at`, `enrolled_at`, `learner()`, `grant()`, `progress()`).<br>- `enrollment_grants` (`2026_11_17_120011_create_enrollment_grants_table.php`, `App\Models\EnrollmentGrant`: `source` `free\|paid`, `revoked_at`, `granted_revision_id`).<br>- `lesson_progress` (`2026_11_17_120012_create_lesson_progress_table.php`, `App\Models\LessonProgress`: `is_completed`, `completed_at`, `completion_method`, `last_accessed_at`, `last_position_seconds`, `last_revision_id`, `completed_revision_id`, `uq_lesson_progress_1`, `ix_lesson_progress_2`, `ck_lesson_progress_1`).<br>- `course_revisions` (`2026_11_10_103000_create_course_revisions_table.php`, `App\Models\CourseRevision`: `content_snapshot` JSON có đầy đủ `sections -> lessons -> assets`).<br>- `lessons`, `lesson_assets`, `audit_logs`. | - Cột `watched_seconds` (nếu chủ dự án duyệt mở rộng schema theo `OD-VP-03`; hiện tại MVP chỉ có `last_position_seconds`). |
| **Auth & Middleware** | - Custom Web Session Auth (`routes/auth.php`, `App\Services\AuthService`, `App\Http\Controllers\Auth\{Login,Register,ForgotPassword,ResetPassword}Controller`).<br>- `App\Http\Middleware\EnsureUserIsActive` đã đăng ký global trong `bootstrap/app.php` (chặn tài khoản bị khóa trên mọi web request, trả JSON `403` khi `expectsJson()`).<br>- `App\Http\Middleware\EnsureCourseInstructor` cho khu vực giảng viên. | - `App\Policies\EnrollmentPolicy` (hoặc Policy chuyên trách quyền học `learn` cho `Course`/`Enrollment`) — hiện `app/Policies/` chỉ có `CategoryPolicy`, `CoursePolicy`, `OrderPolicy`, `PayoutPolicy`, `RevenuePolicyPolicy`, `ReviewPolicy`, `ReviewReportPolicy`, `UserPolicy`. |
| **AWS S3 & Storage** | - `config/filesystems.php`: disk `lesson_assets_s3` (bucket riêng `learnova-dev-lesson-assets`, `ap-southeast-1`, Default Credential Provider Chain + AWS SSO profile `learnova-dev`, không fallback sang `AWS_BUCKET`).<br>- `aws/aws-sdk-php` `3.413.2` + `league/flysystem-aws-s3-v3` đã cài và xác minh hoạt động.<br>- `App\Services\LessonAssetStorage`: `store()`, `isManagedPath()`, `deleteNewUpload()`, `stream()`, allowlist MIME `video/mp4`, `video/webm`, `application/pdf`, giới hạn video `500MB` (`config/course-basic.php`, `docker/php/uploads.ini`, `docker/nginx/conf.d/app.conf`). | - Sinh **S3 Presigned GET URL** có thời hạn cấu hình được (`temporaryUrl` + hỗ trợ `VersionId` khi `object_version != null`).<br>- **HTTP Range (`206 Partial Content`)** khi phát video trên disk `local` (fallback dev/test/demo) vì `LessonAssetStorage::stream()` hiện dùng `$disk->response()` chỉ trả `200 OK` toàn tệp.<br>- Ghi nhận `object_version` khi upload lên S3 (tùy chọn nâng cấp nhỏ). |
| **Snapshot & Catalog** | - `App\Services\CourseGovernance::buildContentSnapshot()` tạo JSON chuẩn `schema_version = 1` chứa đủ `section_id`, `lesson_id`, `title`, `content`, `media_type`, `duration`, `assets[]` (`asset_id`, `kind`, `storage_disk`, `object_key`, `object_version`, `original_name`, `mime_type`, `size_bytes`, `sha256`).<br>- `App\Services\PublicCourseDetailService` kiểm tra entitlement để xác định `$ctaState` (`enrolled`, `revoked`, `owner`, `guest`, `can_enroll_free`, `can_buy`). | - `App\Services\LearningService` (đọc snapshot từ `published_revision_id`, kiểm tra entitlement + membership, cập nhật `enrollments.started_at`, lưu heartbeat tiến độ, đánh dấu hoàn thành manual, chống stale revision `409`, tính `%` suy diễn, ghi `AuditLog`).<br>- `App\Services\LessonMediaAccessService` (cấp quyền phát video / tải PDF private theo snapshot). |
| **Routes & Controllers** | - `routes/web.php`: `/`, `/courses`, `/courses/{course:slug}`, `/courses/{course:slug}/thumbnail`, `/orders`, `/instructor/...`.<br>- `Instructor\CourseController::previewLesson()` & `lessonAsset()` đã hoạt động cho giảng viên xem trước bản nháp. | - Các route học tập cho học viên: `/my-courses`, `/learn/{course:slug}`, `/learn/{course:slug}/lessons/{lesson}`, `/learn/{course:slug}/lessons/{lesson}/media-url`, `/learn/{course:slug}/lessons/{lesson}/stream/{asset}`, `/learn/{course:slug}/lessons/{lesson}/documents/{asset}`, `/learn/{course:slug}/lessons/{lesson}/progress`, `/learn/{course:slug}/lessons/{lesson}/complete`. |
| **Frontend & UI/UX** | - `resources/views/layouts/student.blade.php` (Tailwind v4 + daisyUI 5 `[data-theme="learnova"]`, nút **"Khóa học của tôi"** đang là placeholder `aria-disabled="true"` chờ Task 2.6).<br>- `resources/views/student/courses/show.blade.php` (nút **"Vào học ngay"** khi `$ctaState === 'enrolled'` đang `disabled` chờ mở không gian học tập).<br>- `resources/js/app.js` hiện rỗng (`0 bytes`), Vite 6.1.1 đã cấu hình. | - `resources/views/student/learning/index.blade.php` ("Khóa học của tôi").<br>- `resources/views/student/learning/show.blade.php` (Không gian học tập + trình phát video + danh sách bài học + tài liệu).<br>- `app/Livewire/Student/LearningWorkspace.php` (hoặc kết hợp Controller + Livewire chỉ cho phần tương tác syllabus/hoàn thành, tách biệt `<video>` bằng `wire:ignore`).<br>- `resources/js/video-player.js` (controller trình phát HTML5: resume, phím tắt, tốc độ phát, buffering/error/retry, heartbeat tiết kiệm request, tự làm mới Presigned URL trước/khi hết hạn). |

### 1.3. Các điểm KHÔNG KHỚP quan trọng giữa Tài liệu, Code và Yêu cầu đề xuất

| # | Hạng mục | Yêu cầu đề xuất / Figma / Tài liệu cũ | Sự thật trong Codebase & Đặc tả APPROVED | Tác động & Hướng xử lý |
|---|---|---|---|---|
| **D1** | **Bài học xem thử (Video Preview)** | Đề xuất §4.3: *"Hỗ trợ bài học xem thử nếu đặc tả cho phép"* | `NGHIEP_VU_LEARNOVA_MVP.md` (`OD-08`, §8, §16) & `sequence-diagram-audit.md`: **CẤM tuyệt đối** video preview / học thử / cờ `is_preview` trong MVP. | **Không triển khai** bài học xem thử công khai. Chỉ người có `EnrollmentGrant` active mới xem được bài học; giảng viên xem trước bản nháp qua route `/instructor/.../preview` tách biệt. |
| **D2** | **Hoàn thành bài học (Manual vs Auto)** | Đề xuất §4.2: *"Theo dõi phần trăm video đã xem / Đánh dấu bài học đã hoàn thành"* | `NGHIEP_VU_LEARNOVA_MVP.md` (§4, §11) & DB constraint `ck_lesson_progress_1`: **CHỈ cho phép `completion_method = 'manual'`**. Cấm tuyệt đối auto-complete ở 80%/90% video; heartbeat không được tự ghi `is_completed = 1`. | Người học **chủ động bấm "Hoàn thành bài học"**; tiến độ video (`last_position_seconds`) và trạng thái hoàn thành tách bạch hoàn toàn. |
| **D3** | **Cột `watched_seconds` trong `lesson_progress`** | Đề xuất §4.2: *"Phân biệt vị trí phát video, thời lượng thực tế đã xem và trạng thái hoàn thành"* | Bảng `lesson_progress` hiện tại chỉ có `last_position_seconds` (vị trí phát), **chưa có** `watched_seconds` hay `video_duration_seconds`. | Đưa thành **OPEN Decision (`OD-VP-03`)**: giữ nguyên schema MVP (`0 migration`) hay thêm migration bổ sung không phá hủy `watched_seconds` + `video_duration_seconds`. |
| **D4** | **HLS / Adaptive Streaming** | Đề xuất §6 đưa Phương án D (HLS + MediaConvert + CloudFront) để so sánh | `NGHIEP_VU_LEARNOVA_MVP.md` (`OD-08`, §8, §16): **Loại trừ HLS và transcoding khỏi MVP**. | Phân tích đầy đủ Phương án D trong §2 để so sánh minh bạch, xếp vào **lộ trình nâng cấp dài hạn**, không triển khai trong MVP. |
| **D5** | **Authentication Stack** | Đề xuất §3 ghi *"Laravel Fortify"* | `composer.json` không cài `laravel/fortify`; dự án đang vận hành hoàn chỉnh với custom Web Session Auth (`AuthService` + `Auth\*Controller` + `routes/auth.php` + `EnsureUserIsActive`). | Tái sử dụng 100% Web Session Auth hiện hữu, không cài thêm Fortify ngoài phạm vi tính năng xem video. |
| **D6** | **Đơn vị `lessons.duration`** | `sequence-diagram-audit.md` mục 27 ghi chú `lessons.duration` là giây | Thực tế `LessonEditor.php` (dòng 138, 330) & `PublicCourseDetailService.php` (dòng 30, 199) nhập và hiển thị `lessons.duration` bằng **phút** (`0..1440`), còn `lesson_progress.last_position_seconds` lưu bằng **giây**. | Hiển thị thời lượng bài học trong syllabus giữ đúng quy ước phút từ `content_snapshot`, trong khi player đọc thời lượng chính xác theo giây từ `video.duration` (metadata thực của file MP4/WebM). Không đổi ngữ nghĩa cột `lessons.duration`. |
| **D7** | **Mockup Figma vs Phạm vi MVP** | `student-04-hoc-tap.png` có tab *Ghi chú*, *Hỏi đáp* và nhãn `HD` / `CC` | `NGHIEP_VU_LEARNOVA_MVP.md` §16 & `frontend-implementation-plan.md` §B: **Loại bỏ Q&A (Hỏi đáp)**, **tạm hoãn Ghi chú**, không có multi-bitrate (`HD`) hay phụ đề (`CC`). | Giao diện học tập giữ đúng bố cục 2 cột, bảng màu và typography Figma nhưng chỉ hiển thị 2 tab đúng nghiệp vụ: **Tổng quan** và **Tài liệu (N)**; ẩn các control ngoài phạm vi. |
| **D8** | **Tài liệu mẫu trong `LearnovaDemoSeeder`** | `LessonAssetStorage::isManagedPath()` chỉ chấp nhận `lesson-assets/{courseId}/(video\|document)/{40char}.(mp4\|webm\|pdf)` | `LearnovaDemoSeeder.php` (dòng 462) tạo asset demo dạng `text/markdown` ở path riêng. | `LessonMediaAccessService` cần validate theo `LessonAssetStorage::isManagedPath()` cho tệp thật (`mp4`, `webm`, `pdf`) và trả lỗi sạch (không crash 500) nếu gặp asset không hợp lệ hoặc bị thiếu trên storage. |

### 1.4. Rủi ro tích hợp chính
1. **Livewire DOM morphing reset `<video>`:** Nếu `<video>` nằm trong vùng Livewire re-render, khi học viên bấm "Hoàn thành bài học" hoặc mở/đóng chương, trình phát sẽ bị load lại từ `00:00` và đăng ký trùng event listener.
2. **Presigned URL hết hạn giữa buổi học:** Học viên dừng video đọc tài liệu quá TTL của S3 Presigned URL rồi bấm Play hoặc tua -> S3 trả `403 Forbidden` (ExpiredToken/Request has expired).
3. **Stale Revision (Nội dung khóa học được Admin duyệt bản mới khi học viên đang mở tab cũ):** Nếu client vẫn gửi `revision_id` cũ, tiến độ/hoàn thành phải bị từ chối bằng `409 Conflict` để học viên tải lại snapshot mới nhất.
4. **Cạnh tranh đa tab / đa thiết bị (Concurrent updates):** Học viên mở cùng 1 bài học ở 2 tab gây race condition `INSERT ... ON DUPLICATE KEY` hoặc ghi đè `last_position_seconds` / `completed_at`.
5. **AWS SSO Token hết hạn ở môi trường Local Docker (`:ro` mount):** Khi SSO cache gần hết hạn, SDK có thể ném lỗi không thể refresh ghi vào thư mục `:ro` -> cần bắt exception S3/Credentials rõ ràng và hiển thị trạng thái lỗi thân thiện thay vì lộ stack trace.

---

## 2. Giai đoạn 2 — Phân tích & So sánh giải pháp phát video

### Báo cáo sử dụng Skills (Giai đoạn 2)
1. **Skills sử dụng:** `laravel-best-practices` (architecture, security, KISS), `infer-conventions`.
2. **Mục đích:** Đánh giá khách quan 4 phương án kỹ thuật phát video theo 11 tiêu chí, đối chiếu trực tiếp với quy mô hiện tại, ngân sách AWS, hạ tầng Docker và ràng buộc `OD-08` của Learnova.
3. **Kết quả thu được:** Lập bảng so sánh 4 phương án và chứng minh **Phương án A (HTML5 Video Player + Custom Accessible JS Wrapper + AWS S3 Presigned URL, kèm Local Range Streaming fallback)** là lựa chọn tối ưu nhất cho MVP, không over-engineering.
4. **Cách áp dụng:** Chọn Phương án A cho triển khai hiện tại và thiết kế sẵn lớp trừu tượng gọn (`LessonMediaAccessService`) để nâng cấp lên CloudFront (Phương án C) hoặc HLS (Phương án D) về sau mà không sửa Controller/UI.

### 2.1. Bảng so sánh 4 phương án

| Tiêu chí | Phương án A: HTML5 `<video>` + Custom JS Wrapper + S3 Presigned URL | Phương án B: Plyr / Video.js + S3 Presigned URL | Phương án C: S3 + CloudFront + Signed URL / Signed Cookie | Phương án D: HLS + AWS MediaConvert + CloudFront |
|---|---|---|---|---|
| **Độ phức tạp triển khai** | **Thấp.** Tận dụng `<video>` chuẩn trình duyệt + ~250 dòng Vanilla ES module (`resources/js/video-player.js`), không thêm npm dependency. | **Trung bình.** Phải cài thêm npm package (`plyr` hoặc `video.js`), đồng bộ CSS với Tailwind v4/daisyUI 5, xử lý lifecycle với Livewire. | **Cao.** Cần tạo CloudFront Distribution, Origin Access Control (OAC), cặp khóa RSA Key Group, quản lý private key trên server/CI. | **Rất cao.** Pipeline bất đồng bộ: Upload -> S3 Event/Queue -> MediaConvert Job -> Webhook/EventBridge -> lưu manifest `.m3u8` -> CloudFront Signed Cookie + `hls.js`. |
| **Chi phí AWS** | **Thấp nhất** (chỉ S3 storage + S3 GET/egress theo dung lượng thật, không phát sinh dịch vụ mới). | **Thấp nhất** (tương đương A về AWS). | **Trung bình** (S3 + CloudFront egress; tiết kiệm nếu traffic lớn, nhưng tăng chi phí vận hành/cấu hình). | **Cao nhất** (phí transcoding MediaConvert theo phút video × số độ phân giải + lưu trữ nhiều bản sao `.ts` + CloudFront). |
| **Bảo mật** | **Tốt cho MVP.** Bucket private tuyệt đối, Presigned URL ngắn hạn (vd. 15 phút) chỉ cấp sau khi qua Backend Policy, không lộ AWS credentials. | **Tương đương A.** | **Rất tốt.** Ẩn endpoint S3 sau OAC, Signed Cookie hỗ trợ tốt cho nhiều segment/tài nguyên, tích hợp WAF. | **Cao nhất trong 4 phương án** (chia nhỏ segment + Signed Cookie; vẫn không chống được quay màn hình nếu không có DRM trả phí). |
| **Hiệu năng** | **Rất tốt cho quy mô MVP.** Video truyền thẳng từ S3 (ap-southeast-1) tới Browser, **giải phóng 100% băng thông & worker PHP-FPM/Nginx**. | **Tương đương A** (nhưng tải thêm ~40–250KB JS/CSS cho player). | **Xuất sắc.** Edge caching gần người dùng, giảm latency và TTFB toàn cầu. | **Xuất sắc cho mạng không ổn định.** Tự động hạ/tăng chất lượng (ABR 480p/720p/1080p). |
| **Khả năng tua video (Seeking)** | **Tốt.** S3 hỗ trợ chuẩn HTTP `Range` (`206 Partial Content`) cho MP4 (`faststart`/moov atom) và WebM. | **Tốt** (dựa trên cùng cơ chế Range của trình duyệt/S3). | **Rất tốt** (CloudFront cache theo byte-range). | **Xuất sắc** (nhảy trực tiếp tới segment `.ts` mục tiêu). |
| **Trải nghiệm người dùng** | **Tốt & nhất quán.** Hỗ trợ đầy đủ play/pause, seek, âm lượng/mute, tốc độ (0.5x–2x), fullscreen, phím tắt, buffering/retry, khớp theme daisyUI Learnova. | **Rất tốt** (giao diện sẵn đẹp, nhưng khó giữ 100% phong cách đồng nhất hoặc dễ xung đột CSS Tailwind v4). | **Tốt** (tải nhanh hơn ở khu vực xa region S3). | **Tốt nhất** (mượt trên 4G yếu, nhưng **vi phạm `OD-08` MVP**). |
| **Khả năng mở rộng** | **Khá.** Dễ dàng thay lớp ký URL bằng CloudFront mà không đổi giao diện/DB. | **Khá.** | **Cao** (phục vụ hàng chục nghìn học viên đồng thời). | **Rất cao** (quy mô nền tảng EdTech lớn). |
| **Tương thích Laravel + Blade + Livewire** | **Tuyệt đối.** Không xung đột build Vite, dễ bọc `wire:ignore` và giao tiếp bằng `fetch` + CSRF hoặc Livewire events. | **Trung bình.** Video.js tự biến đổi DOM mạnh dễ xung đột nếu không cách ly kỹ với Livewire. | **Cao** (chỉ thay đổi Service sinh signed URL/cookie ở backend). | **Trung bình** (cần thêm Queue Worker, AWS SDK MediaConvert, trạng thái xử lý video trên DB). |
| **Tương thích Docker Local** | **Tuyệt đối.** Đã xác minh chạy trực tiếp với AWS SSO profile `learnova-dev` + hỗ trợ fallback Range streaming trên `local` disk khi offline/test. | **Tốt.** | **Phức tạp hơn** (cần mount private key CloudFront giả lập hoặc nhánh fallback ở local). | **Phức tạp** (không có MediaConvert local, cần mock pipeline). |
| **Tương thích CI/CD** | **Tuyệt đối.** Không tăng bước build, không cần secret RSA CloudFront; Pest dùng `Storage::fake()`. | **Tốt** (chỉ tăng nhẹ thời gian `npm run build`). | **Trung bình** (cần quản lý CloudFront Private Key qua Secrets Manager/SSM). | **Thấp hơn** (phụ thuộc hạ tầng IaC nhiều dịch vụ AWS). |
| **Mức độ phù hợp với Learnova hiện tại** | **PHÙ HỢP NHẤT (100% khớp `OD-08`, `frontend-implementation-plan.md` §C, zero extra AWS cost).** | Phù hợp nếu muốn UI player có sẵn (nhưng cần xin duyệt thêm npm dependency). | Chưa cần thiết ở MVP (chưa có hạ tầng CloudFront & key management). | **Không phù hợp MVP** (bị loại trừ tường minh bởi `OD-08` & §16). |

### 2.2. Khuyến nghị & Lộ trình nâng cấp

- **Lựa chọn cho phiên bản hiện tại (MVP): Phương án A — HTML5 `<video>` + Custom Accessible JS Controller (`resources/js/video-player.js`) + AWS S3 Presigned GET URL** (tự động fallback sang Signed Local Range Streaming route khi `storage_disk = 'local'` trong môi trường dev/test/demo).
  - Lý do: Khớp 100% `OD-08` & `frontend-implementation-plan.md`, không cài thêm package nào, không phát sinh dịch vụ AWS mới, giải phóng PHP-FPM/Nginx khỏi tải streaming 500MB, và hỗ trợ tua video (`HTTP 206 Partial Content`) gốc từ AWS S3.
- **Lộ trình nâng cấp tương lai (không thay đổi UI hay schema học tập):**
  1. **Giai đoạn tăng trưởng (Scale Phase 1 → Phương án C):** Bổ sung CloudFront + OAC phía trước bucket `learnova-*-lesson-assets`, chỉ cần thêm driver `cloudfront` trong `LessonMediaAccessService` sinh CloudFront Signed URL/Cookie.
  2. **Giai đoạn doanh nghiệp (Scale Phase 2 → Phương án D):** Khi lưu lượng mobile lớn và có nhu cầu ABR, bổ sung Queue Worker + AWS MediaConvert chuyển đổi MP4 sang HLS (`.m3u8`/`.ts`), bổ sung bảng/cột trạng thái transcoding và tích hợp `hls.js`.

---

## 3. Giai đoạn 3 — Thiết kế kiến trúc

### Báo cáo sử dụng Skills (Giai đoạn 3)
1. **Skills sử dụng:** `laravel-best-practices` (`rules/architecture.md`, `rules/security.md`), `infer-conventions`.
2. **Mục đích:** Định nghĩa ranh giới rõ ràng giữa Controller, Livewire Component, Policy, Service Layer, Storage và JS Player; mô hình hóa trọn vẹn 10 kịch bản sequence bắt buộc.
3. **Kết quả thu được:** Kiến trúc tách biệt hoàn toàn giữa **Media Delivery** (`LessonMediaAccessService`), **Learning Business Logic** (`LearningService`), **Authorization** (`EnrollmentPolicy`), và **Browser Player State** (`video-player.js` được bảo vệ bởi `wire:ignore`).
4. **Cách áp dụng:** Controller giữ mỏng (chỉ nhận request, gọi Policy/FormRequest, ủy thác Service); không đưa business logic vào Blade hoặc JS; không để Livewire re-render chạm vào DOM của `<video>`.

### 3.1. Phân tách trách nhiệm từng thành phần

| Thành phần | Trách nhiệm cụ thể | Không được làm |
|---|---|---|
| **Browser** | Gửi session cookie + CSRF token; quản lý kết nối mạng, phím tắt, fullscreen, lưu tạm vị trí local khi mất mạng để thử gửi lại. | Không tự quyết định quyền truy cập, không tự đánh dấu hoàn thành khóa học, không gửi `object_key` tùy ý. |
| **Video Player (`video-player.js` + `<video>`)** | Phát MP4/WebM từ URL ngắn hạn; điều khiển play/pause/seek/volume/mute/speed/fullscreen/keyboard; phát heartbeat định kỳ (`15s` + `pause` + `seeked` + `pagehide`); tự gọi endpoint làm mới URL trước hạn hoặc khi gặp lỗi `403`. | Không giữ Presigned URL lâu dài trong `localStorage`; không tự gửi request `complete` khi tua đến cuối. |
| **Web Routes (`routes/web.php`)** | Khai báo các named routes học tập (`learning.*`) thuộc nhóm middleware `web` + `auth` (cộng `EnsureUserIsActive` đã gắn sẵn ở `web`) và `throttle` cho các endpoint JSON heartbeat/media-url. | Không tạo REST API/Sanctum tách rời hoặc route public bỏ qua auth. |
| **Middleware (`auth`, `EnsureUserIsActive`, `throttle`)** | Chặn Guest (redirect `/login` hoặc `401` JSON); chặn tài khoản bị khóa/soft-deleted (`EnsureUserIsActive` tự logout + `403` JSON); chống spam request heartbeat/media-url. | Không chứa logic kiểm tra `EnrollmentGrant` chi tiết theo từng khóa học. |
| **Controller (`Student\LearningController`)** | Xử lý trang My Courses (`index`), trang học bài (`show`), cấp/làm mới media URL (`mediaUrl`), stream Range fallback cho disk `local` (`streamLocalAsset`), tải PDF (`downloadDocument`), cập nhật heartbeat JSON (`saveProgress`), đánh dấu hoàn thành (`completeLesson`). | Không viết query phức tạp, không thao tác trực tiếp S3 SDK, không tự xử lý transaction. |
| **FormRequest (`SaveLessonProgressRequest`, `CompleteLessonRequest`)** | Validate đầu vào chặt chẽ: `revision_id` (int >= 1), `position_seconds` (int >= 0, <= 86400), `watched_delta_seconds` (nếu `OD-VP-03` được duyệt); từ chối mass assignment field lạ. | Không tin `course_id`/`object_key` từ payload client. |
| **Policy (`EnrollmentPolicy` / `CoursePolicy::learn`)** | Kiểm tra quyền học tập theo **OD-11**: user `active` & chưa xóa mềm; khóa học tồn tại, chưa xóa mềm, `blocked_at IS NULL`, `published_revision_id IS NOT NULL` (lưu ý: `status = 'unpublished'` **vẫn được học**); tồn tại `Enrollment` + `EnrollmentGrant` có `revoked_at IS NULL`. | Không cấp quyền học dựa theo `user.role`; không mở cửa cho khóa `blocked_at != NULL` hoặc grant đã revoke. |
| **Service Layer (`LearningService`, `LessonMediaAccessService`)** | - `LearningService`: nạp danh sách khóa đã đăng ký, đọc curriculum từ `publishedRevision->content_snapshot`, kiểm tra membership của `lesson_id` & `asset_id` trong snapshot, ghi `enrollments.started_at` ở lần truy cập đầu, kiểm tra `revision_id` chống stale (`409 Conflict`), `DB::transaction` + `lockForUpdate()` lưu `lesson_progress` & đánh dấu `manual` completion + `AuditLog`, tính `%` hoàn thành suy diễn.<br>- `LessonMediaAccessService`: kiểm tra `isManagedPath()` + MIME allowlist, tạo S3 Presigned GET URL (`temporaryUrl` + `VersionId` nếu có) với TTL từ config, hoặc trả Signed Local Range Stream (`206 Partial Content`) khi `storage_disk = 'local'`; chuẩn hóa lỗi S3 (`403`/`404`/connection error) và không log URL có chữ ký. | Không gọi S3 I/O bên trong `DB::transaction`; không trả URL public vĩnh viễn; không lưu Presigned URL vào DB. |
| **Eloquent Models** | `Course`, `CourseRevision`, `Enrollment`, `EnrollmentGrant`, `LessonProgress`, `LessonAsset`, `AuditLog` đảm nhiệm quan hệ, casts (`DATETIME(6)` UTC), và lưu trữ dữ liệu. | Không chứa logic ký S3 URL hoặc xử lý HTTP request. |
| **MySQL 8.4** | Thực thi toàn vẹn dữ liệu mức DDL: `uq_lesson_progress_1`, `ck_lesson_progress_1` (chỉ `completion_method='manual'`), `fk_* ON DELETE RESTRICT`, row-level locks (`InnoDB`). | Không dùng `migrate:fresh`, không vô hiệu hóa foreign key/check constraints. |
| **AWS S3 (`learnova-dev-lesson-assets`)** | Lưu private object (`lesson-assets/{courseId}/video/*.mp4|webm`, `document/*.pdf`), xác thực chữ ký SigV4 trên từng request, phục vụ HTTP `Range` (`206 Partial Content`) trực tiếp về Browser. | Không bật public access, không dùng ACL public. |
| **CloudFront *(Tương lai)*** | Chưa sử dụng ở MVP; sẽ đóng vai trò CDN + OAC + Signed URL/Cookie ở Phase mở rộng sau này. | Không triển khai trong MVP. |

### 3.2. Architecture Diagram

```mermaid
flowchart LR
    subgraph Client["Trình duyệt học viên (Browser)"]
        UI["Blade + Livewire UI\n(Syllabus, Progress, Complete Button)"]
        VP["HTML5 Video Player\n(wire:ignore + video-player.js)"]
    end

    subgraph Edge["Docker / Web Edge"]
        NGX["Nginx\n(FastCGI + Static Assets)"]
    end

    subgraph App["Laravel 12 (PHP-FPM)"]
        MW["Middleware\n(web, auth, EnsureUserIsActive, throttle)"]
        CTRL["Student LearningController\n& FormRequests"]
        POL["EnrollmentPolicy\n(Active Grant + Non-Blocked Course)"]
        LS["LearningService\n(Snapshot, Progress, Manual Complete, Stale 409)"]
        MS["LessonMediaAccessService\n(Presigned URL / Local Range 206)"]
        MDL["Eloquent Models\n(CourseRevision, Enrollment, LessonProgress, AuditLog)"]
    end

    subgraph Data["Data & Private Storage"]
        DB[("MySQL 8.4\n(InnoDB, Constraints, Locks)")]
        S3[("AWS S3 Private Bucket\nlearnova-dev-lesson-assets")]
        LOC[("Local Private Disk\n(Fallback Dev/Test)")]
    end

    UI -->|"HTTP GET / POST (Session + CSRF)"| NGX
    VP -->|"JSON fetch: media-url / progress"| NGX
    NGX -->|"FastCGI :9000"| MW
    MW --> CTRL
    CTRL --> POL
    CTRL --> LS
    CTRL --> MS
    LS --> MDL
    MDL --> DB
    MS -->|"SigV4 Temporary URL\n(Default Credential Chain)"| S3
    MS -.->|"Local Disk Fallback\n(HTTP 206 Range)"| LOC
    VP -->|"Direct HTTPS Stream\n(HTTP 206 Range Requests)"| S3
```

### 3.3. Sequence Diagrams (Bao phủ đầy đủ 10 kịch bản bắt buộc)

#### Sơ đồ A — Kịch bản 1, 2, 3, 4, 7 & 10: Truy cập bài học, Phân quyền, Cấp URL, Phát video, Tiếp tục xem & Từ chối trái phép

```mermaid
sequenceDiagram
    autonumber
    actor Learner as Học viên / Guest
    participant Browser as Browser + video-player.js
    participant MW as Route & Middleware (auth, EnsureUserIsActive)
    participant Ctrl as Student\LearningController
    participant Pol as EnrollmentPolicy
    participant LS as LearningService
    participant MS as LessonMediaAccessService
    participant DB as MySQL 8.4
    participant S3 as AWS S3 (Private Bucket)

    Note over Learner,S3: Kịch bản 1 & 2: Truy cập trang bài học + Xác thực & Phân quyền
    Learner->>Browser: Mở GET /learn/{course:slug}/lessons/{lessonId}
    Browser->>MW: HTTP GET + Session Cookie
    alt Guest chưa đăng nhập hoặc User bị khóa (status != active)
        Note over MW,Browser: Kịch bản 10a: Từ chối truy cập trái phép (Guest / Locked)
        MW-->>Browser: 302 Redirect /login (hoặc 403 JSON nếu fetch)
    else User đang đăng nhập & active
        MW->>Ctrl: Forward Request
        Ctrl->>Pol: authorize('learn', course)
        Pol->>DB: Kiểm tra Course (not trashed, blocked_at IS NULL, published_revision_id != NULL) & Active EnrollmentGrant (revoked_at IS NULL)
        alt Không có Grant / Grant bị revoke / Course bị block / IDOR sai course
            Note over Pol,Browser: Kịch bản 10b: Chặn IDOR, chưa mua, bị thu hồi quyền
            Pol-->>Ctrl: Deny (403 hoặc 404)
            Ctrl-->>Browser: 403 Forbidden / 404 Not Found
        else Hợp lệ (Active Grant)
            Ctrl->>LS: loadLessonView(user, course, lessonId)
            LS->>DB: Đọc publishedRevision.content_snapshot & Enrollment
            alt lessonId không thuộc publishedRevision.content_snapshot
                Note over LS,Browser: Kịch bản 10c: Chặn đổi lessonId sang khóa khác / bản nháp chưa duyệt
                LS-->>Ctrl: NotFoundHttpException (404)
                Ctrl-->>Browser: 404 Not Found
            else Bài học hợp lệ trong snapshot
                LS->>DB: Cập nhật enrollments.started_at (nếu NULL) + Đọc lesson_progress (last_position_seconds, is_completed)
                Note over LS,S3: Kịch bản 3: Cấp quyền truy cập video ngắn hạn (ngoài DB TX)
                LS->>MS: issueVideoPlaybackSource(course, revision, lessonSnapshot)
                alt storage_disk là s3 (lesson_assets_s3)
                    MS->>S3: Tạo SigV4 Presigned GET URL (object_key, object_version, TTL config)
                    S3-->>MS: Signed URL + expires_at
                else storage_disk là local (dev/test)
                    MS-->>LS: Signed Route URL (temporarySignedRoute, Range 206)
                end
                Ctrl-->>Browser: Render Blade + video URL, expires_at, revision_id, last_position_seconds
                Note over Browser,S3: Kịch bản 4 & 7: Phát video & Tiếp tục từ vị trí đã lưu
                Browser->>S3: GET Presigned URL (Header: Range: bytes=0-...)
                S3-->>Browser: 206 Partial Content (Content-Type: video/mp4, Accept-Ranges: bytes)
                Browser->>Browser: loadedmetadata -> Seek tới last_position_seconds (nếu > 0 và < duration - 5s)
                Browser-->>Learner: Phát video từ vị trí đã lưu trước đó
            end
        end
    end
```

#### Sơ đồ B — Kịch bản 5, 6, 8 & 9: Tua/Tạm dừng, Lưu tiến độ, Gia hạn URL hết hạn & Hoàn thành bài học

```mermaid
sequenceDiagram
    autonumber
    actor Learner as Học viên
    participant VP as Browser + video-player.js
    participant Ctrl as Student\LearningController
    participant Pol as EnrollmentPolicy
    participant LS as LearningService
    participant MS as LessonMediaAccessService
    participant DB as MySQL 8.4
    participant S3 as AWS S3 (Private Bucket)

    Note over Learner,S3: Kịch bản 5 & 6: Tua video / Tạm dừng & Lưu tiến độ tiết kiệm request
    Learner->>VP: Tua tới 08:24 hoặc bấm Tạm dừng (hoặc đủ chu kỳ 15s đang phát)
    VP->>S3: GET Presigned URL (Header: Range: bytes=offset-...)
    S3-->>VP: 206 Partial Content (khung hình tại 08:24)
    VP->>Ctrl: POST /learn/{course}/lessons/{lessonId}/progress {revision_id, position_seconds}
    Ctrl->>Pol: authorize('learn', course)
    Ctrl->>LS: saveProgress(user, course, lessonId, revisionId, positionSeconds)
    LS->>DB: BEGIN TX -> Lock Enrollment + LessonProgress (FOR UPDATE)
    alt revision_id != course.published_revision_id (Stale Revision)
        LS-->>Ctrl: StaleRevisionException (409 Conflict)
        Ctrl-->>VP: 409 Conflict (yêu cầu tải lại khóa học phiên bản mới)
    else Revision hợp lệ
        LS->>DB: UPSERT lesson_progress (last_position_seconds, last_accessed_at, last_revision_id) — KHÔNG thay đổi is_completed
        DB-->>LS: COMMIT
        LS-->>Ctrl: 200 OK {saved_position_seconds, last_accessed_at}
        Ctrl-->>VP: 200 OK (hiển thị trạng thái đồng bộ)
    end

    Note over Learner,S3: Kịch bản 8: Xử lý Presigned URL sắp/đã hết hạn
    alt Trước khi hết hạn 2 phút HOẶC S3 trả 403 khi tua/phát tiếp
        VP->>Ctrl: POST /learn/{course}/lessons/{lessonId}/media-url {revision_id}
        Ctrl->>Pol: authorize('learn', course)
        alt Quyền đã bị Admin thu hồi trong lúc đang xem
            Pol-->>Ctrl: 403 Forbidden
            Ctrl-->>VP: 403 Forbidden -> Dừng phát & báo quyền học đã thay đổi
        else Quyền vẫn còn hiệu lực
            Ctrl->>LS: verifyLessonInCurrentRevision(...)
            Ctrl->>MS: issueVideoPlaybackSource(...)
            MS-->>Ctrl: Presigned URL mới + expires_at mới
            Ctrl-->>VP: 200 OK {url, expires_at}
            VP->>VP: Lưu currentTime & playingState -> nạp URL mới -> seek lại đúng currentTime -> tiếp tục phát
        end
    end

    Note over Learner,DB: Kịch bản 9: Học viên chủ động đánh dấu hoàn thành bài học
    Learner->>VP: Bấm nút "Hoàn thành bài học"
    VP->>Ctrl: POST /learn/{course}/lessons/{lessonId}/complete {revision_id}
    Ctrl->>Pol: authorize('learn', course)
    Ctrl->>LS: markLessonCompleted(user, course, lessonId, revisionId)
    LS->>DB: BEGIN TX -> Lock Enrollment & LessonProgress (FOR UPDATE)
    alt revision_id != course.published_revision_id
        LS-->>Ctrl: 409 Conflict (Stale Revision)
        Ctrl-->>VP: 409 Conflict -> Hiện banner tải lại trang
    else Hợp lệ
        LS->>DB: Nếu chưa completed -> SET is_completed=1, completed_at=NOW(6), completion_method='manual', completed_revision_id=revision_id + INSERT AuditLog
        Note over LS,DB: Nếu đã completed trước đó -> Giữ nguyên completed_at ban đầu (idempotent)
        LS->>DB: Đếm số bài hoàn thành thuộc current snapshot / tổng số bài snapshot (tránh chia 0)
        DB-->>LS: COMMIT
        LS-->>Ctrl: {is_completed: true, completed_lessons, total_lessons, progress_percent}
        Ctrl-->>VP: Cập nhật thanh tiến độ & dấu tick sidebar (KHÔNG reset thẻ video)
    end
```

### 3.4. Activity Diagram (Luồng tổng hợp vòng đời xem video & tiến độ)

```mermaid
flowchart TD
    Start(["Học viên mở bài học"]) --> Auth{"Đã đăng nhập &\nuser.status = active?"}
    Auth -- "Không" --> DenyAuth["Chuyển /login hoặc 403"]
    Auth -- "Có" --> Grant{"Có EnrollmentGrant active &\ncourse.blocked_at IS NULL?"}
    Grant -- "Không" --> DenyGrant["Trả 403 / 404\n(Chặn IDOR & Revoked)"]
    Grant -- "Có" --> Member{"lesson_id thuộc\npublished_revision snapshot?"}
    Member -- "Không" --> Deny404["Trả 404 Not Found"]
    Member -- "Có" --> Init["Ghi started_at nếu NULL\nĐọc last_position_seconds\nCấp Presigned URL ngắn hạn"]
    Init --> HasVideo{"Bài học có video asset\nhợp lệ trên storage?"}
    HasVideo -- "Không (bài text hoặc thiếu file)" --> TextOrErr["Hiển thị nội dung văn bản\nhoặc Error State thân thiện"]
    HasVideo -- "Có" --> Play["Tải metadata & Seek tới\nlast_position_seconds"]
    Play --> Loop{"Sự kiện trong lúc xem"}
    Loop -- "Đang phát (mỗi 15s) / Pause / Seek / Rời trang" --> Heartbeat["Gửi POST /progress\n(revision_id, position_seconds)"]
    Heartbeat --> HBRes{"Phản hồi Server"}
    HBRes -- "200 OK" --> Loop
    HBRes -- "409 Stale Revision" --> ReloadBanner["Hiện thông báo khóa học đã cập nhật\nYêu cầu tải lại trang"]
    HBRes -- "403 / Mất mạng" --> ErrRecover["Hiển thị lỗi quyền học hoặc\ngiữ vị trí thử gửi lại khi có mạng"]
    Loop -- "URL gần hết hạn / Lỗi 403 từ S3" --> Refresh["Gọi POST /media-url"]
    Refresh --> RefRes{"Cấp URL mới thành công?"}
    RefRes -- "Có" --> SwapSrc["Nạp URL mới & seek lại\nđúng currentTime"] --> Loop
    RefRes -- "Không (403/503)" --> ErrState["Dừng player & hiện nút Thử lại / Báo lỗi"]
    Loop -- "Bấm 'Hoàn thành bài học'" --> Complete["Gửi POST /complete\n(completion_method = 'manual')"]
    Complete --> CompRes{"Hợp lệ & không stale?"}
    CompRes -- "409 Stale" --> ReloadBanner
    CompRes -- "200 OK" --> UpdateUI["Cập nhật % khóa học & dấu tick\n(Không reset video)"] --> Loop
    Loop -- "Bấm 'Bài tiếp theo'" --> Next(["Chuyển sang bài kế tiếp trong snapshot"])
```

### 3.5. ER Diagram (Schema hiện có & đề xuất mở rộng tùy chọn)

```mermaid
erDiagram
    users ||--o{ enrollments : "enrolls"
    courses ||--o{ enrollments : "has"
    courses ||--o{ course_revisions : "versions"
    courses |o--o| course_revisions : "published_revision_id"
    courses ||--o{ sections : "contains"
    sections ||--o{ lessons : "contains"
    lessons ||--o{ lesson_assets : "attaches"
    enrollments ||--o| enrollment_grants : "authorized_by"
    course_revisions ||--o{ enrollment_grants : "granted_revision_id"
    enrollments ||--o{ lesson_progress : "tracks"
    lessons ||--o{ lesson_progress : "tracked_in"
    course_revisions ||--o{ lesson_progress : "last_revision_id / completed_revision_id"
    users ||--o{ audit_logs : "actor_id"

    enrollments {
        bigint id PK
        bigint user_id FK
        bigint course_id FK
        datetime6 enrolled_at
        datetime6 started_at "Set on first learning access"
    }

    enrollment_grants {
        bigint id PK
        bigint enrollment_id UK_FK
        bigint payment_id UK_FK
        string source "paid | free"
        bigint granted_revision_id FK
        datetime6 revoked_at "NULL = active"
    }

    course_revisions {
        bigint id PK
        bigint course_id FK
        int version_no
        json content_snapshot "sections -> lessons -> assets"
        char64 snapshot_hash
    }

    lessons {
        bigint id PK
        bigint section_id FK
        bigint course_id FK
        string title
        string media_type "video | text"
        int duration "minutes"
        datetime6 archived_at
    }

    lesson_assets {
        bigint id PK
        bigint lesson_id FK
        string kind "video | document"
        string storage_disk "lesson_assets_s3 | local"
        string object_key
        string object_version "S3 VersionId (nullable)"
        string mime_type
        bigint size_bytes
        char64 sha256
    }

    lesson_progress {
        bigint id PK
        bigint enrollment_id FK "UQ(enrollment_id, lesson_id)"
        bigint lesson_id FK
        boolean is_completed "Default 0"
        datetime6 completed_at "Immutable once set"
        string completion_method "ONLY 'manual' (ck_lesson_progress_1)"
        datetime6 last_accessed_at "IX(enrollment_id, last_accessed_at)"
        int last_position_seconds "Playback resume position"
        int watched_seconds "OPTIONAL - OD-VP-03"
        bigint last_revision_id FK
        bigint completed_revision_id FK
    }
```

---

## 4. Giai đoạn 4 — AWS S3 & Thiết kế bảo mật

### Báo cáo sử dụng Skills (Giai đoạn 4)
1. **Skills sử dụng:** `laravel-best-practices` (`rules/security.md`), `testing-best-practices` (`rules/security.md`).
2. **Mục đích:** Bảo đảm kiến trúc phát video kế thừa trọn vẹn cấu hình AWS S3 SSO hiện có, đáp ứng nguyên tắc *Least Privilege*, chống IDOR/rò rỉ credentials, và làm rõ giới hạn thực tế của Presigned URL.
3. **Kết quả thu được:** Chuẩn hóa quy trình cấp Presigned URL, fallback Range streaming trên `local`, lọc log không in query chữ ký, và ma trận cấu hình 4 môi trường (Local / Docker / CI / Production).
4. **Cách áp dụng:** Tái sử dụng `lesson_assets_s3` (`learnova-dev-lesson-assets`); không tạo/sửa/xóa tài nguyên AWS nào; thêm cấu hình `lesson_video_url_ttl_seconds` & `lesson_document_url_ttl_seconds` vào `config/course-basic.php` sau khi chốt `OD-VP-02`.

### 4.1. Khảo sát & Tái sử dụng cấu hình AWS hiện tại
- Disk video/tài liệu hiện có trong `config/filesystems.php`: `lesson_assets_s3` (bucket độc lập `AWS_LESSON_ASSETS_BUCKET=learnova-dev-lesson-assets`, region `ap-southeast-1`, `visibility => 'private'`, không fallback sang `AWS_BUCKET`).
- Bucket `learnova-dev-lesson-assets` đã bật **Block Public Access**, **Bucket Versioning = Enabled**, **TLS-only Bucket Policy**.
- Xác thực local dùng **AWS SDK Default Credential Provider Chain** + `AWS_PROFILE=learnova-dev` (AWS IAM Identity Center SSO), tuyệt đối không dùng IAM User/Access Key tĩnh và không ghi temporary credentials vào `.env`.

### 4.2. Các kiểm soát bảo mật bắt buộc

| Kiểm soát | Cơ chế triển khai cụ thể |
|---|---|
| **Bucket private & Block Public Access** | Duy trì 100% cấu hình private hiện tại; không bao giờ gọi `Storage::url()` công khai hay bật ACL `public-read`. |
| **Không gửi credentials xuống frontend** | AWS SDK chỉ chạy trong PHP-FPM; trình duyệt chỉ nhận Presigned GET URL có chữ ký cho đúng 1 object duy nhất trong khoảng TTL ngắn. |
| **IAM Least Privilege** | Role/Profile phục vụ phát video chỉ cần quyền đọc tối thiểu trên bucket bài học: `s3:GetObject`, `s3:GetObjectVersion` (và `s3:HeadObject` nếu kiểm tồn tại). |
| **Authorization trước khi ký URL** | Mọi request GET/POST lấy URL phát video hoặc tải PDF đều bắt buộc qua `auth` -> `EnsureUserIsActive` -> `EnrollmentPolicy::learn` -> xác minh `lesson_id` & `asset_id` thuộc `publishedRevision->content_snapshot` -> xác minh `LessonAssetStorage::isManagedPath($objectKey)`. |
| **Chống IDOR & Object Key Injection** | Client **không bao giờ** gửi `object_key`, `storage_disk`, hay `bucket`. Backend tự lấy `storage_disk`, `object_key`, `object_version` từ bản ghi `course_revisions.content_snapshot` của đúng khóa học & bài học đã được kiểm quyền. |
| **Không lưu Presigned URL vào DB** | DB chỉ lưu `storage_disk`, `object_key`, `object_version` bất biến. Presigned URL được sinh động *on-demand* mỗi khi mở bài học hoặc gọi `POST /media-url`. |
| **Xử lý URL hết hạn** | Phản hồi cấp URL trả kèm `expires_at` (ISO-8601 UTC). `video-player.js` tự động gọi `POST /media-url` làm mới URL khi còn `<= 120s` trước hạn **hoặc** khi `<video>` phát sự kiện `error` (ví dụ S3 trả `403` do người dùng tạm dừng lâu rồi bấm Play), sau đó khôi phục lại đúng `currentTime`. |
| **HTTP Range Requests (`206 Partial Content`)** | - Trên S3 (`lesson_assets_s3`): AWS S3 hỗ trợ chuẩn `Accept-Ranges: bytes` và `206 Partial Content` trên Presigned GET URL (đã kiểm chứng thực tế trả `HTTP 206`).<br>- Trên `local` disk (dev/test/demo): Bổ sung `LessonAssetStorage::streamRange()` hỗ trợ phân tích header `Range: bytes=start-end`, trả `206 Partial Content` + `Content-Range` + `Accept-Ranges: bytes` + `Cache-Control: private, no-store` để tua video hoạt động ổn định trên cả Chrome, Firefox và Safari. |
| **Content-Type & Response Headers** | Khi ký S3 Presigned URL, truyền `ResponseContentType` chuẩn hóa (`video/mp4`, `video/webm`, `application/pdf`) và `ResponseContentDisposition` (`inline` cho video; `attachment; filename="..."` cho tải PDF) để ngăn trình duyệt hiểu nhầm MIME (XSS/sniffing). |
| **CORS trên S3** | Thẻ `<video src="presigned-url">` (không gắn `crossorigin`) **không yêu cầu cấu hình CORS** trên S3 bucket. Chỉ cần bổ sung CORS rule (`AllowedMethods: ["GET", "HEAD"]`, `AllowedOrigins: [APP_URL]`) về sau nếu dự án thêm phụ đề `<track>` WebVTT hoặc tải chunk bằng `fetch()` trực tiếp lên S3. |
| **Chống rò rỉ Signed URL vào Log** | Khi catch `AwsException`/`S3Exception`/`CredentialsException`, chỉ log `course_id`, `lesson_id`, `asset_id`, `storage_disk`, `error_code` và `http_status`; **không log toàn bộ Presigned URL hay query string (`X-Amz-Signature`, `X-Amz-Security-Token`)**. |
| **Xử lý lỗi `403`, `404`, mất kết nối AWS** | Bắt lỗi từ AWS SDK ở `LessonMediaAccessService`: `404`/`NoSuchKey` -> báo "Video bài học hiện chưa sẵn sàng hoặc không tồn tại"; `403`/Credentials expired/Network timeout -> trả lỗi có mã rõ ràng (`503 Service Unavailable`) và hiển thị Error State kèm nút "Thử tải lại", không làm crash trang bài học (học viên vẫn đọc được mô tả và danh sách bài). |

### 4.3. So sánh cơ chế AWS theo 4 môi trường

| Môi trường | Disk mặc định | Cơ chế xác thực AWS | Lưu ý vận hành |
|---|---|---|---|
| **Local Development (Host)** | `lesson_assets_s3` (hoặc `local`) | `AWS_PROFILE=learnova-dev` (IAM Identity Center SSO) | Khi phiên SSO hết hạn, chạy `aws sso login --profile learnova-dev`; không sửa `.env`. |
| **Docker Development (`learnova-app-service`)** | `lesson_assets_s3` (hoặc `local`) | Mount `:ro` `~/.aws/config` & `~/.aws/sso/cache` trong `docker-compose.override.yml`, UID `1000:1000`, Default Credential Provider Chain | Không lưu access key vào `.env`; giữ `:ro` mount; nếu SSO cache vào cửa sổ refresh 5 phút trước hạn, đăng nhập lại trên host. |
| **CI/CD (GitHub Actions)** | `local` + `Storage::fake()` trong Pest | **Không cần AWS credentials** cho automated test suite; nếu có job deploy/smoke test riêng trên AWS thì dùng **GitHub Actions OIDC + IAM Role** (`aws-actions/configure-aws-credentials`) | Không bao giờ tạo `AWS_ACCESS_KEY_ID` tĩnh trong GitHub Secrets. |
| **Production (AWS EC2 / ECS)** | `lesson_assets_s3` (bucket prod riêng) | **EC2 Instance Profile / ECS Task IAM Role** (IMDSv2) qua Default Credential Provider Chain (để trống `AWS_PROFILE`) | Tự động xoay vòng credentials ngắn hạn bởi AWS; cấp đúng quyền tối thiểu trên bucket production. |

### 4.4. Giới hạn bảo mật thực tế của Presigned URL (Minh bạch)
- Presigned URL **ngăn hiệu quả** truy cập công khai trái phép, chia sẻ link lâu dài và truy cập sau khi bị thu hồi quyền (sau khi hết TTL, mọi yêu cầu gia hạn đều bị `EnrollmentPolicy` chặn).
- Tuy nhiên, Presigned URL **KHÔNG thể ngăn chặn tuyệt đối** việc học viên có quyền hợp lệ sao chép/tải video về máy trong thời gian URL còn hiệu lực (qua DevTools Network, `curl`, extension trình duyệt) hoặc quay màn hình.
- Thuộc tính HTML `controlsList="nodownload"` và `oncontextmenu="return false"` chỉ là rào cản UX nhẹ, không phải cơ chế DRM. Nếu doanh nghiệp yêu cầu chống tải xuống ở mức cao hơn trong tương lai, cần chuyển sang giải pháp DRM thương mại (Widevine/FairPlay) + watermarking + HLS, vượt xa chi phí và phạm vi MVP.

---

## 5. Giai đoạn 5 — Thiết kế Database

### Báo cáo sử dụng Skills (Giai đoạn 5)
1. **Skills sử dụng:** `laravel-best-practices` (`rules/migrations.md`, `rules/db-performance.md`).
2. **Mục đích:** Tái sử dụng tối đa schema đã duyệt, bảo đảm tính toàn vẹn dữ liệu, chống race condition khi mở nhiều tab/thiết bị và tuyệt đối không làm mất dữ liệu hiện có.
3. **Kết quả thu được:** Xác nhận bảng `lesson_progress` hiện tại đã đáp ứng 100% nghiệp vụ MVP APPROVED (`last_position_seconds`, `last_accessed_at`, `is_completed`, `completed_at`, `completion_method='manual'`, `last_revision_id`, `completed_revision_id`, unique & index đầy đủ). Đề xuất phương án migration bổ sung không phá hủy nếu chủ dự án muốn lưu thêm `watched_seconds` (`OD-VP-03`).
4. **Cách áp dụng:** Không dùng `migrate:fresh`; dùng `DB::transaction` + `lockForUpdate()` trên bản ghi `enrollments` / `lesson_progress` để xử lý đồng thời đa tab; đảm bảo `completed_at` bất biến sau khi đã hoàn thành.

### 5.1. Đối chiếu nhu cầu lưu trữ với Schema hiện có

| Nhu cầu dữ liệu | Bảng / Cột hiện có trong MySQL 8.4 | Đánh giá |
|---|---|---|
| **Video storage key & version** | `lesson_assets` (`storage_disk`, `object_key`, `object_version`, `mime_type`, `size_bytes`, `sha256`) & snapshot bản sao bất biến trong `course_revisions.content_snapshot` | **Đủ.** Không cần bảng mới. |
| **Video duration** | `lessons.duration` (số nguyên **phút** nhập bởi giảng viên, copy vào `content_snapshot`) | **Đủ cho hiển thị syllabus.** Player dùng `video.duration` (giây) để render thanh tua; nếu muốn lưu thời lượng thực theo giây để tính `% watched`, xem `OD-VP-03`. |
| **Video processing status** | Không có | **Không cần trong MVP** vì không có transcoding/HLS (`OD-08`). |
| **Playback position (vị trí đang xem)** | `lesson_progress.last_position_seconds` (`INT UNSIGNED DEFAULT 0`) | **Đã có sẵn.** Dùng để resume khi học viên quay lại. |
| **Watched duration (thời lượng thực tế đã xem)** | **Chưa có cột riêng** | Xem **OPEN Decision `OD-VP-03`**: Option A giữ nguyên schema MVP (`0 migration`); Option B thêm migration bổ sung `watched_seconds INT UNSIGNED DEFAULT 0` + `video_duration_seconds INT UNSIGNED NULL` (additive, không phá dữ liệu, không đổi `ck_lesson_progress_1`). |
| **Completion status** | `lesson_progress.is_completed` (`TINYINT(1) DEFAULT 0`), `completed_at` (`DATETIME(6) NULL`), `completion_method` (`'manual'`), `completed_revision_id` (`FK course_revisions`) | **Đã có sẵn** kèm `CHECK constraint ck_lesson_progress_1` cấm mọi giá trị khác `'manual'`. |
| **Last watched timestamp** | `lesson_progress.last_accessed_at` (`DATETIME(6) NULL`) + index `ix_lesson_progress_2(enrollment_id, last_accessed_at)` | **Đã có sẵn.** Dùng để tìm bài học gần nhất ("Tiếp tục học"). |
| **First learning access** | `enrollments.started_at` (`DATETIME(6) NULL`) | **Đã có sẵn.** Bắt buộc cập nhật lần đầu học viên mở bài học (điều kiện để viết Review theo MVP §12). |
| **Course progress %** | **Không lưu cột tĩnh** (suy diễn theo `published_revision_id`) | Đúng theo MVP §11: `completed_in_current_revision / total_in_current_revision * 100` (tránh chia 0 khi `total = 0`). |

### 5.2. Xử lý đồng thời (Concurrent Updates) & Đa tab / Đa thiết bị
1. **Chống lỗi trùng lặp `uq_lesson_progress_1(enrollment_id, lesson_id)`:**
   - Trong `LearningService`, khóa bản ghi `enrollments` tương ứng bằng `lockForUpdate()` trước khi `firstOrNew(['enrollment_id' => ..., 'lesson_id' => ...])`, tránh race condition 2 tab cùng gửi heartbeat đầu tiên tạo 2 dòng cùng lúc (gây `SQLSTATE[23000]` duplicate entry).
2. **Bảo vệ tính bất biến của `completed_at`:**
   - Khi 2 tab cùng bấm "Hoàn thành bài học" hoặc Tab B gửi heartbeat sau khi Tab A đã bấm hoàn thành:
     - Heartbeat (`saveProgress`) **chỉ cập nhật** `last_position_seconds`, `last_accessed_at`, `last_revision_id` (và `watched_seconds` nếu `OD-VP-03` chọn Option B); **không bao giờ chạm vào** `is_completed`, `completed_at`, `completion_method`, `completed_revision_id`.
     - Hành động `markLessonCompleted` kiểm tra `if ($progress->is_completed)` thì trả thành công (idempotent) và **giữ nguyên `completed_at` & `completed_revision_id` ban đầu**, không ghi đè mốc thời gian cũ và không ghi trùng `AuditLog`.
3. **Đồng bộ vị trí giữa nhiều tab / thiết bị:**
   - Gửi kèm `position_seconds` hợp lệ (`0 <= position_seconds <= maxAllowed`) và luôn cập nhật `last_accessed_at = now()` theo UTC (`DATETIME(6)`).
   - Nếu học viên tua đến cuối video (`position_seconds >= duration - 2`), lưu vị trí gần cuối (hoặc `0` khi xem lại từ đầu tùy UX), **tuyệt đối không** tự đặt `is_completed = 1`.
   - Nếu `OD-VP-03` chọn thêm `watched_seconds`: client chỉ gửi `watched_delta_seconds` là khoảng thời gian **thực tế phát liên tục** giữa 2 lần heartbeat (bị chặn trên ở server ví dụ `<= 30s` mỗi request và chỉ tăng đơn điệu, `watched_seconds = min(video_duration_seconds, watched_seconds + delta)`). Nhờ đó **tua thẳng tới cuối video không làm tăng `watched_seconds` giả tạo**.
4. **Chống Stale Revision (`409 Conflict`):**
   - Mọi request `saveProgress`, `markLessonCompleted`, `mediaUrl` gửi kèm `revision_id` mà trang đang render. Nếu `(int) $revisionId !== (int) $course->published_revision_id`, backend từ chối ngay với `HTTP 409 Conflict` để tránh ghi tiến độ vào bản cũ.

---

## 6. Giai đoạn 6 — Thiết kế UI/UX

### Báo cáo sử dụng Skills (Giai đoạn 6)
1. **Skills sử dụng:** `tailwindcss-development`, `infer-conventions`.
2. **Mục đích:** Thiết kế giao diện xem video và trang "Khóa học của tôi" bám sát thiết kế Figma của Learnova (`student-04-hoc-tap.png`, `student-09-mobile-hoc-tap.png`, `student-05-khoa-hoc-cua-toi.png`), tái sử dụng `layouts/student.blade.php`, Tailwind v4 + daisyUI 5 và giải quyết triệt để vấn đề lifecycle Livewire vs HTML5 `<video>`.
3. **Kết quả thu được:** Bản thiết kế chi tiết bố cục Desktop/Tablet/Mobile, đầy đủ states (Loading, Buffering, Error, Empty, Stale Revision, Completed), keyboard accessibility, và kiến trúc cách ly DOM `wire:ignore` + ES module `video-player.js`.
4. **Cách áp dụng:** Tuân thủ design tokens hiện hữu (`bg-canvas`, `bg-surface`, `text-ink`, `text-muted`, `border-line`, `bg-brand`, `bg-tint`, `text-success`, `rounded-xl`, `min-h-11` / `46px`); không tạo file CSS mới ngoài `resources/css/app.css`.

### 6.1. Thành phần giao diện trang Học Tập (`/learn/{course:slug}`)

Bám sát trực tiếp mockup `student-04-hoc-tap.png` (Desktop) và `student-09-mobile-hoc-tap.png` (Mobile), tái sử dụng `resources/views/layouts/student.blade.php` (`activeNav = 'learning'`):

1. **Course Header & Breadcrumb:**
   - Breadcrumb: `Khóa học của tôi / {Tên khóa học} / {Tên chương hiện tại}` (dùng named routes `learning.index`, `learning.show`).
   - Thông báo banner mềm khi khóa học đang ở trạng thái `unpublished` ("Khóa học này không còn nhận đăng ký mới, nhưng bạn vẫn có toàn quyền tiếp tục học trọn đời").
   - Cảnh báo `role="alert"` khi phát hiện **Stale Revision (409)**: "Khóa học vừa có phiên bản nội dung mới. Vui lòng tải lại trang để đồng bộ bài học và tiếp tục lưu tiến độ." kèm nút **Tải lại trang**.
2. **Cột trái — Khu vực chính (Desktop ~8/12 cột, Mobile 100%):**
   - **Khung Video Player (`aspect-video`, nền tối `#151C38`, bo góc `rounded-2xl`, bọc `wire:ignore`):**
     - Thẻ `<video>` chuẩn HTML5 (`playsinline`, `preload="metadata"`, `controlsList="nodownload"`).
     - Thanh điều khiển tùy chỉnh accessible (hoặc kết hợp native fallback khi tắt JS):
       - Play / Pause (`Space` / `K`).
       - Thanh tua tiến trình + vùng buffered + hiển thị `MM:SS / MM:SS` (`ArrowLeft`/`ArrowRight` ±5s, `J`/`L` ±10s).
       - Điều chỉnh âm lượng + nút Tắt/Bật tiếng (`M`, `ArrowUp`/`ArrowDown`).
       - Chọn tốc độ phát (`0.5x`, `0.75x`, `1x`, `1.25x`, `1.5x`, `2x`).
       - Toàn màn hình (`F`).
       - Chỉ báo **Loading / Buffering spinner** (`aria-live="polite"`).
       - **Resume toast nhẹ** ("Tiếp tục từ 08:24 · Bắt đầu lại từ đầu") khi mở lại bài đang xem dở.
       - **Error overlay**: hiển thị thông báo lỗi rõ ràng (mất mạng, URL hết hạn không làm mới được, tệp chưa sẵn sàng, mất quyền truy cập) + nút **Thử lại**.
     - Với bài học `media_type = 'text'`: hiển thị khung nội dung bài đọc sạch đẹp thay vì player rỗng.
   - **Thanh tiêu đề bài học & Hành động:**
     - Tiêu đề bài học (`{Thứ tự chương}.{Thứ tự bài} · {Tên bài}`) + tên khóa học.
     - Nút **Hoàn thành bài học** (chính, `bg-brand`) -> sau khi hoàn thành chuyển sang trạng thái **Đã hoàn thành** (`bg-success-bg text-success`, có icon tick, vẫn giữ trạng thái ổn định).
     - Nhóm điều hướng **Bài trước** / **Bài tiếp theo** (theo đúng thứ tự phẳng của `publishedRevision.content_snapshot`; disabled khi ở bài đầu/bài cuối).
   - **Tab nội dung bài học (đúng phạm vi MVP — bỏ Q&A & Ghi chú):**
     - **Tab "Tổng quan":** hiển thị nội dung/mô tả bài học đã được sanitize an toàn (`content`).
     - **Tab "Tài liệu (N)":** liệt kê danh sách `assets` có `kind = 'document'` trong snapshot kèm tên tệp, dung lượng và nút **Tải xuống / Mở PDF** qua route phân quyền `learning.lessons.documents.show`.
3. **Cột phải — Danh sách bài học & Tiến độ khóa học (Desktop sticky sidebar ~4/12 cột; Mobile chuyển thành tab "Nội dung" ngay dưới nút Hoàn thành theo `student-09-mobile-hoc-tap.png`):**
   - Tiêu đề **"Nội dung khóa học"**.
   - Thanh tiến độ khóa học: `{completed} / {total} bài học đã hoàn thành ({percent}%)` (xử lý an toàn khi `total = 0`).
   - Accordion từng chương (`sections`): liệt kê từng bài học (`lessons`) với icon phân biệt:
     - Tick xanh (`text-success`): đã hoàn thành.
     - Highlight tím nhạt (`bg-tint text-brand font-semibold`): bài đang mở.
     - Icon Play (video) hoặc Tài liệu (text) + thời lượng bài học (`X phút`).

### 6.2. Trang "Khóa học của tôi" (`/my-courses`) — Đề xuất đi kèm (`OD-VP-04`)
Bám sát `student-05-khoa-hoc-cua-toi.png` và nối thông 2 điểm đang bị khóa trong UI hiện tại (`layouts/student.blade.php` dòng 65 & `student/courses/show.blade.php` dòng 185):
- Thẻ **"Tiếp tục học"** nổi bật cho khóa học có `last_accessed_at` gần nhất kèm nút **Tiếp tục học** dẫn thẳng tới bài đang học dở.
- Bộ lọc **Đang học / Đã hoàn thành** (dựa trên `%` suy diễn theo `publishedRevision`).
- Lưới thẻ khóa học (đọc từ active `EnrollmentGrant`, gồm cả `free` và `paid`, bao gồm khóa `unpublished` nhưng loại khóa bị `blocked_at != NULL` hoặc hiển thị trạng thái tạm khóa rõ ràng) với nút **Vào khóa học ->**.
- Empty state rõ ràng khi chưa đăng ký khóa học nào kèm nút **Khám phá khóa học**.

### 6.3. Chiến lược chống Livewire reset Video Player
- Toàn bộ khung `<video>` được render qua **Blade thuần + Vanilla ES Module (`resources/js/video-player.js`)** và đặt trong container có thuộc tính `wire:ignore` (nếu có dùng Livewire cho phần sidebar/hoàn thành) **HOẶC** dùng Controller + Blade + `fetch()` nhẹ cho 3 tác vụ động (`POST /progress`, `POST /media-url`, `POST /complete`) cập nhật DOM thanh tiến độ & dấu tick tại chỗ.
- **Khuyến nghị kỹ thuật:** Dùng **Blade + `video-player.js` (ES module, `AbortController` cleanup, `dataset.playerBound` chống gắn listener trùng)** kết hợp `fetch()` JSON có `X-CSRF-TOKEN` cho `progress`, `media-url` và `complete` (hoặc Livewire cho riêng `CourseSyllabusProgress` tách khỏi container `wire:ignore` của player). Cách tách hẳn container `<video>` đảm bảo **0% nguy cơ** mất `currentTime`, reset buffer hay nhân đôi event listener!

---

## 7. Giai đoạn 7 — Kế hoạch triển khai chi tiết (Implementation Plan)

### Báo cáo sử dụng Skills (Giai đoạn 7)
1. **Skills sử dụng:** `laravel-best-practices`, `testing-best-practices`, `tailwindcss-development`, `infer-conventions`.
2. **Mục đích:** Chia nhỏ toàn bộ tính năng thành 9 Milestone và các Task nguyên tử có thể kiểm thử độc lập, có Acceptance Criteria, Test Cases, Rủi ro và phương án Rollback rõ ràng.
3. **Kết quả thu được:** 9 Milestones (20 Tasks từ `VP-1.1` đến `VP-9.2`), bảng Traceability Matrix (`FR ↔ UC ↔ SD ↔ Code ↔ Tests`), và 7 **OPEN Decisions** chờ phê duyệt.
4. **Cách áp dụng:** Sau khi chủ dự án phê duyệt, triển khai tuần tự từng Milestone, chạy Pest + Pint + Vite build sau mỗi Milestone và cập nhật trạng thái ngay trên tài liệu này.

---

### Milestone 1: Project Discovery & Baseline *(Đã hoàn thành — Chờ duyệt)*

#### Task `VP-1.1` — Khảo sát Codebase, Tài liệu, AWS S3, Figma & Chốt OPEN Decisions
- **Mục tiêu:** Xác minh toàn bộ hiện trạng repository, phát hiện sai lệch đặc tả và chốt mọi quyết định ảnh hưởng nghiệp vụ/schema/UI trước khi viết code.
- **Mô tả chi tiết:** Đọc đặc tả MVP, kiến trúc, migrations, models, services, AWS config, Figma mockups và lập tài liệu `docs/features/video-playback/implementation-plan.md`.
- **Functional Requirement liên quan:** `FR-24`, `FR-25`, `FR-26`, `FR-27`, `FR-28`, `FR-31`, `FR-32`.
- **Skills sử dụng:** `infer-conventions`, `laravel-best-practices`.
- **File cần tạo:** `docs/features/video-playback/implementation-plan.md`.
- **File cần sửa:** Không.
- **Class và method liên quan:** Chỉ đọc (`LessonAssetStorage`, `CourseGovernance`, `PublicCourseDetailService`, `LessonProgress`, `Enrollment`, `EnrollmentGrant`).
- **Dependencies:** Không.
- **Thứ tự triển khai:** Bước 1 (Bắt buộc trước mọi thay đổi code).
- **Acceptance Criteria:** Có đầy đủ báo cáo Skills, phân tích 4 phương án video, sơ đồ Mermaid (Architecture, 10 kịch bản Sequence, Activity, ER), phân tích AWS/DB/UI và danh sách OPEN Decisions.
- **Test Cases:** Đối chiếu thủ công 100% file path/class/constraint với repo thật.
- **Rủi ro:** Hiểu sai yêu cầu nghiệp vụ nếu tự ý bỏ qua `OD-08` hoặc `ck_lesson_progress_1`.
- **Phương án rollback:** Chỉ là file tài liệu, xóa file nếu cần.
- **Ước lượng độ phức tạp:** Trung bình (`M`) — **Trạng thái: Đã xong, chờ phê duyệt.**

---

### Milestone 2: Configuration & Media Delivery Foundation (Cấu hình & Ký URL / Range Streaming)

#### Task `VP-2.1` — Cấu hình TTL Presigned URL & Nâng cấp `LessonAssetStorage` hỗ trợ Presigned URL + Local Range Streaming
- **Mục tiêu:** Bổ sung cấu hình TTL ký URL (không hardcode), tạo Presigned GET URL cho S3 (hỗ trợ `VersionId`) và nâng cấp stream `local` disk hỗ trợ HTTP `Range` (`206 Partial Content`).
- **Mô tả chi tiết:**
  - Thêm `lesson_video_url_ttl_seconds`, `lesson_document_url_ttl_seconds`, `lesson_progress_heartbeat_seconds` vào `config/course-basic.php` và `.env.example`.
  - Bổ sung vào `LessonAssetStorage`:
    - `temporaryUrl(string $diskName, string $objectKey, string $kind, string $mimeType, string $originalName, ?string $objectVersion = null, ?int $ttlSeconds = null): array{url: string, expires_at: CarbonImmutable}` (chỉ hoạt động cho driver `s3`, kiểm tra `isManagedPath()` + allowlist MIME, truyền `ResponseContentType`, `ResponseContentDisposition`, `VersionId` khi có).
    - `streamRange(Request $request, string $diskName, string $objectKey, string $kind, string $mimeType, string $originalName): StreamedResponse` (xử lý chuẩn `Range: bytes=start-end` -> `206 Partial Content`, `416 Range Not Satisfiable`, `Accept-Ranges: bytes`, `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`).
    - Cập nhật `stream(LessonAsset $asset, ?Request $request = null)` tái sử dụng `streamRange` cho `local` disk mà vẫn giữ tương thích ngược với caller cũ (`Instructor\CourseController::lessonAsset`).
    - *(Tùy chọn theo `OD-VP-07`)* Lưu `object_version` từ S3 `headObject` khi upload lên S3 nếu bucket bật Versioning.
- **Functional Requirement liên quan:** `FR-25`, `FR-27`.
- **Skills sử dụng:** `laravel-best-practices` (`rules/security.md`), `testing-best-practices`.
- **File cần tạo:** `tests/Unit/LessonAssetStorageMediaDeliveryTest.php`.
- **File cần sửa:** `config/course-basic.php`, `.env.example`, `app/Services/LessonAssetStorage.php`.
- **Class và method liên quan:** `App\Services\LessonAssetStorage::{temporaryUrl, streamRange, stream, isS3Disk}`.
- **Dependencies:** Phê duyệt `OD-VP-01`, `OD-VP-02`.
- **Thứ tự triển khai:** Bước 2.
- **Acceptance Criteria:**
  - S3 disk sinh Presigned URL hợp lệ với TTL từ config, không lưu DB, có `ResponseContentType` chuẩn.
  - Local disk trả `206 Partial Content` với `Content-Range` chính xác khi có header `Range`, trả `416` khi range vượt kích thước file, trả `404` khi path không khớp `isManagedPath()`.
  - Không làm hỏng các test hiện có (`LessonEditorTest`, `AwsS3ConfigurationTest`).
- **Test Cases:**
  - Range request đầu file (`bytes=0-1023`), giữa file (`bytes=1024-2047`), mở cuối (`bytes=1024-`), range không hợp lệ (`416`), không có header Range (`200` + `Accept-Ranges: bytes`).
  - Path traversal / ngoài `isManagedPath()` bị chặn `404`.
  - S3 temporary URL mock/config test xác minh gọi đúng TTL, `ResponseContentType`, `VersionId` và ném lỗi sạch khi thiếu bucket.
- **Rủi ro:** Sai tính toán `Content-Length` trên `206` làm trình duyệt treo player.
- **Phương án rollback:** Hoàn nguyên `LessonAssetStorage.php` và `config/course-basic.php`; không ảnh hưởng DB.
- **Ước lượng độ phức tạp:** Trung bình (`M`).

---

### Milestone 3: Database & Models *(ĐÃ CHỐT BỎ QUA — `D3` / `OD-VP-03 = PA1`: Giữ nguyên schema, 0 migration)*

> **Quyết định đã chốt:** Giữ nguyên 100% bảng `lesson_progress` hiện tại (`last_position_seconds`, `last_accessed_at`, `is_completed`, `completed_at`, `completion_method='manual'`, `last_revision_id`, `completed_revision_id`, `ck_lesson_progress_1`). Không tạo migration mới; bỏ qua Task `VP-3.1`.

---

### Milestone 4: Authorization & Secure Video Access (Phân quyền & Cấp nguồn Media an toàn)

#### Task `VP-4.1` — Xây dựng `EnrollmentPolicy` (hoặc mở rộng Policy) kiểm tra quyền học tập theo OD-11
- **Mục tiêu:** Tập trung hóa 100% logic kiểm tra quyền truy cập khóa học/bài học tại backend Policy.
- **Mô tả chi tiết:**
  - Tạo `App\Policies\EnrollmentPolicy` với ability `learn(User $user, Course $course): Response` (và đăng ký/sử dụng nhất quán qua `Gate`).
  - Quy tắc kiểm tra bắt buộc:
    1. `$user->status === 'active' && ! $user->trashed()` (chặn user khóa/xóa).
    2. `! $course->trashed() && $course->published_revision_id !== null` (chưa từng publish -> `denyAsNotFound()` `404`).
    3. `$course->blocked_at === null` (khóa bị chặn vi phạm -> `deny()` `403` với thông điệp rõ ràng).
    4. Tồn tại `Enrollment` của `$user` với `$course` kèm `EnrollmentGrant` có `revoked_at === null` (nếu có grant nhưng đã bị revoke -> `deny()` `403` báo quyền bị thu hồi; nếu chưa từng có -> `deny()` `403`).
    5. Độc lập hoàn toàn với `$user->role` (`student`, `instructor`, `admin` đều học được nếu có grant active; không có grant thì dù là `admin` hay `instructor` khác cũng không bypass qua cổng học viên).
    6. Khóa có `status === 'unpublished'` nhưng có `published_revision_id !== null && blocked_at === null` và grant active -> **ĐƯỢC PHÉP HỌC** (`Response::allow()`).
- **Functional Requirement liên quan:** `FR-24`, `FR-25`, `FR-26`, `FR-27`, `FR-28`.
- **Skills sử dụng:** `laravel-best-practices` (`rules/security.md`), `testing-best-practices` (`rules/security.md`).
- **File cần tạo:** `app/Policies/EnrollmentPolicy.php`, `tests/Feature/LearningAuthorizationTest.php`.
- **File cần sửa:** `app/Providers/AppServiceProvider.php` (nếu cần đăng ký Gate/Policy tường minh).
- **Class và method liên quan:** `App\Policies\EnrollmentPolicy::learn(User $user, Course $course): Response`.
- **Dependencies:** Milestone 1.
- **Thứ tự triển khai:** Bước 4.
- **Acceptance Criteria:** Mọi trường hợp deny/allow đều pass test tự động; không lộ dữ liệu khóa draft/deleted (`404`).
- **Test Cases:** Guest (`302`/`401`), student chưa đăng ký (`403`), student có grant active (`200`), student có grant revoked (`403`), student tài khoản locked (`403`/logout), khóa học `blocked_at != null` (`403`), khóa `unpublished` còn `published_revision_id` + active grant (`200`), instructor/admin có grant active (`200`), instructor không có grant (`403`).
- **Rủi ro:** Nhầm lẫn giữa quyền `instructor` xem trước draft và quyền `learner` học bản published.
- **Phương án rollback:** Xóa `EnrollmentPolicy.php` và Gate registration tương ứng.
- **Ước lượng độ phức tạp:** Thấp (`S`).

#### Task `VP-4.2` — Xây dựng `LessonMediaAccessService` cấp quyền phát video & tải PDF từ Snapshot
- **Mục tiêu:** Tách lớp chuyên trách chuyển đổi `asset` trong `publishedRevision.content_snapshot` thành nguồn phát an toàn (S3 Presigned URL hoặc Signed Local Range Route) kèm xử lý lỗi AWS gọn gàng, không rò rỉ log.
- **Mô tả chi tiết:**
  - Tạo `App\Services\LessonMediaAccessService`:
    - `issueVideoSource(Course $course, CourseRevision $revision, array $lessonSnapshot): ?array{asset_id: string, url: string, mime_type: string, original_name: string, size_bytes: int, expires_at: ?string, delivery: 'presigned'|'local_range'}`
    - `issueDocumentResponse(Course $course, CourseRevision $revision, array $lessonSnapshot, string $assetId): RedirectResponse|StreamedResponse`
    - `streamSignedLocalAsset(Request $request, Course $course, CourseRevision $revision, array $lessonSnapshot, string $assetId): StreamedResponse`
  - Luôn đối chiếu `asset` từ `content_snapshot` (bảo đảm membership trong revision hiện hành), validate `LessonAssetStorage::isManagedPath($objectKey)` và MIME allowlist.
  - Bắt `AwsException` / `RuntimeException` / `Throwable` từ S3, ghi `Log::warning` chỉ chứa metadata định danh (cấm log URL có query string chữ ký), ném exception nghiệp vụ `MediaDeliveryUnavailableException` để Controller/View hiển thị Error State thân thiện (`503` cho JSON hoặc error state trong trang).
- **Functional Requirement liên quan:** `FR-25`, `FR-27`.
- **Skills sử dụng:** `laravel-best-practices` (`rules/architecture.md`, `rules/security.md`), `testing-best-practices`.
- **File cần tạo:** `app/Services/LessonMediaAccessService.php`, `app/Exceptions/MediaDeliveryUnavailableException.php`, `tests/Feature/LessonMediaAccessTest.php`.
- **File cần sửa:** Không.
- **Class và method liên quan:** `App\Services\LessonMediaAccessService`, `App\Services\LessonAssetStorage`.
- **Dependencies:** `VP-2.1`, `VP-4.1`.
- **Thứ tự triển khai:** Bước 5.
- **Acceptance Criteria:** Không bao giờ nhận `object_key` từ client; trả Presigned URL cho S3 và Signed Route có `Range 206` cho `local`; lỗi S3/404 không lộ stack trace hay credentials; không log signed URL.
- **Test Cases:** Phát video từ `local` disk (206 Range), tạo URL từ S3 disk giả lập, asset không thuộc lesson/revision (`404`), tệp vật lý không tồn tại trên disk (`404`/unavailable), lỗi kết nối S3 trả error state sạch.
- **Rủi ro:** Đường dẫn `LearnovaDemoSeeder` không theo chuẩn `isManagedPath()` — xử lý bằng thông báo thân thiện "Tệp không khả dụng" thay vì 500.
- **Phương án rollback:** Xóa `LessonMediaAccessService.php` và `MediaDeliveryUnavailableException.php`.
- **Ước lượng độ phức tạp:** Trung bình (`M`).

---

### Milestone 5: Learning Service & Progress Engine (Nghiệp vụ học tập & Tiến độ)

#### Task `VP-5.1` — Xây dựng `LearningService` (Snapshot Curriculum, `started_at`, Heartbeat Progress, Manual Completion, Stale Revision `409`, Derived `%`)
- **Mục tiêu:** Đóng gói toàn bộ nghiệp vụ học tập vào Service Layer chuẩn MVC + Service Layer của Learnova.
- **Mô tả chi tiết:**
  - Tạo `App\Services\LearningService` và `App\Exceptions\StaleCourseRevisionException`:
    - `myCourses(User $user, ?string $filter = null): array` — truy vấn danh sách khóa học từ `Enrollment` có active `EnrollmentGrant` (`revoked_at IS NULL`), eager-load `course.publishedRevision`, `course.instructor`, `progress` (chống N+1), tính `completed_lessons`, `total_lessons`, `progress_percent` (chia 0 an toàn), xác định `resume_lesson_id` từ `last_accessed_at` mới nhất và thẻ "Tiếp tục học".
    - `loadLessonPage(User $user, Course $course, ?int $lessonId = null): array` — đọc `publishedRevision->content_snapshot`, chọn bài học mục tiêu (hoặc bài học gần nhất đang dở, hoặc bài đầu tiên), kiểm tra membership (`404` nếu `lessonId` không nằm trong snapshot), cập nhật `enrollments.started_at = now()` nếu đang `NULL` (trong transaction nhẹ), chuẩn bị dữ liệu syllabus kèm trạng thái hoàn thành, bài trước / bài sau, tiến độ hiện tại (`last_position_seconds`, `is_completed`).
    - `saveProgress(User $user, Course $course, int $lessonId, int $revisionId, int $positionSeconds, ?int $watchedDeltaSeconds = null, ?int $videoDurationSeconds = null): array` — trong `DB::transaction`, `lockForUpdate()` trên `Enrollment`, kiểm tra lại active grant & `course.blocked_at IS NULL` & `$revisionId === (int) $course->published_revision_id` (sai -> `StaleCourseRevisionException` 409) & membership của `$lessonId`; upsert `lesson_progress` (`last_position_seconds`, `last_accessed_at`, `last_revision_id`, và `watched_seconds` nếu `OD-VP-03` chọn Option B). **Tuyệt đối không sửa `is_completed` / `completed_at` / `completion_method`.**
    - `markLessonCompleted(User $user, Course $course, int $lessonId, int $revisionId): array` — trong `DB::transaction`, khóa `Enrollment`, kiểm tra lại quyền + stale revision (`409`) + membership; nếu chưa hoàn thành thì cập nhật `is_completed = true`, `completed_at = now()`, `completion_method = 'manual'`, `completed_revision_id = $revisionId`, `last_accessed_at = now()`, `last_revision_id = $revisionId` + ghi `AuditLog` (`action = 'lesson.completed'`); nếu đã hoàn thành trước đó thì giữ nguyên `completed_at` ban đầu (idempotent); trả lại `{is_completed, completed_at, completed_lessons, total_lessons, progress_percent}`.
- **Functional Requirement liên quan:** `FR-24`, `FR-26`, `FR-28`, `FR-31`, `FR-32`.
- **Skills sử dụng:** `laravel-best-practices` (`rules/architecture.md`, `rules/db-performance.md`, `rules/security.md`), `testing-best-practices`.
- **File cần tạo:** `app/Services/LearningService.php`, `app/Exceptions/StaleCourseRevisionException.php`, `tests/Feature/LearningProgressServiceTest.php`.
- **File cần sửa:** Không.
- **Class và method liên quan:** `App\Services\LearningService::{myCourses, loadLessonPage, saveProgress, markLessonCompleted, parseSnapshotCurriculum}`.
- **Dependencies:** `VP-3.1` (nếu có), `VP-4.1`.
- **Thứ tự triển khai:** Bước 6.
- **Acceptance Criteria:**
  - Chạy tối thiểu số lượng query (không N+1 trên `myCourses` và `loadLessonPage`).
  - `enrollments.started_at` được ghi nhận ở lần học đầu và không bị ghi đè các lần sau.
  - Stale `revision_id` luôn ném `StaleCourseRevisionException` (`409`).
  - Heartbeat không bao giờ đánh dấu hoàn thành; tua đến cuối không làm `is_completed = 1`.
  - Bấm hoàn thành lặp lại nhiều lần giữ nguyên `completed_at` ban đầu và không ghi trùng `AuditLog`.
  - Khóa học 0 bài trả `progress_percent = 0` (không lỗi chia 0).
- **Test Cases:** Lưu vị trí, resume vị trí, heartbeat lặp lại, tua đến cuối không auto-complete, đánh dấu hoàn thành manual + kiểm `AuditLog`, bấm hoàn thành lần 2 giữ `completed_at`, stale revision trả `409`, bài học thuộc khóa khác trả `404`, khóa có 0 bài, khóa bị revoke giữa chừng bị chặn, nhiều request đồng thời cùng `enrollment_id + lesson_id`.
- **Rủi ro:** Snapshot cũ trong dữ liệu seed/test có thể thiếu khóa tùy chọn -> parser phải defensive (`is_array`, default an toàn).
- **Phương án rollback:** Xóa `LearningService.php` và `StaleCourseRevisionException.php`.
- **Ước lượng độ phức tạp:** Cao (`L`).

#### Task `VP-5.2` — FormRequests, Controller & Web Routes cho không gian học tập
- **Mục tiêu:** Expose các web routes học tập và endpoints JSON (session + CSRF + throttle) theo kiến trúc Laravel Web Routes.
- **Mô tả chi tiết:**
  - Tạo FormRequests:
    - `App\Http\Requests\Student\SaveLessonProgressRequest`: validate `revision_id` (`required|integer|min:1`), `position_seconds` (`required|integer|min:0|max:86400`), và tùy chọn `watched_delta_seconds` (`nullable|integer|min:0|max:30`), `video_duration_seconds` (`nullable|integer|min:0|max:86400`).
    - `App\Http\Requests\Student\CompleteLessonRequest`: validate `revision_id` (`required|integer|min:1`).
    - `App\Http\Requests\Student\RefreshLessonMediaUrlRequest`: validate `revision_id` (`required|integer|min:1`).
  - Tạo `App\Http\Controllers\Student\LearningController`:
    - `GET /my-courses` (`learning.index`)
    - `GET /learn/{course:slug}` (`learning.show`)
    - `GET /learn/{course:slug}/lessons/{lessonId}` (`learning.lessons.show`)
    - `POST /learn/{course:slug}/lessons/{lessonId}/media-url` (`learning.lessons.media-url`, `throttle:60,1`)
    - `GET /learn/{course:slug}/lessons/{lessonId}/stream/{assetId}` (`learning.lessons.stream`, `signed` — chỉ dùng khi disk `local`)
    - `GET /learn/{course:slug}/lessons/{lessonId}/documents/{assetId}` (`learning.lessons.documents.show`)
    - `POST /learn/{course:slug}/lessons/{lessonId}/progress` (`learning.lessons.progress`, `throttle:120,1`)
    - `POST /learn/{course:slug}/lessons/{lessonId}/complete` (`learning.lessons.complete`, `throttle:60,1`)
  - Mọi route nằm trong nhóm `middleware(['auth'])` (kế thừa sẵn `web` + `EnsureUserIsActive`).
- **Functional Requirement liên quan:** `FR-24`, `FR-25`, `FR-26`, `FR-27`, `FR-28`, `FR-31`, `FR-32`.
- **Skills sử dụng:** `laravel-best-practices` (`rules/architecture.md`, `rules/security.md`), `testing-best-practices` (`rules/endpoint-tests.md`).
- **File cần tạo:** `app/Http/Controllers/Student/LearningController.php`, `app/Http/Requests/Student/SaveLessonProgressRequest.php`, `app/Http/Requests/Student/CompleteLessonRequest.php`, `app/Http/Requests/Student/RefreshLessonMediaUrlRequest.php`, `tests/Feature/LearningEndpointsTest.php`.
- **File cần sửa:** `routes/web.php`.
- **Class và method liên quan:** `App\Http\Controllers\Student\LearningController::{index, show, showLesson, mediaUrl, streamLocalAsset, downloadDocument, saveProgress, completeLesson}`.
- **Dependencies:** `VP-4.1`, `VP-4.2`, `VP-5.1`.
- **Thứ tự triển khai:** Bước 7.
- **Acceptance Criteria:** Controller mỏng (<= 25 dòng/method), mọi endpoint kiểm tra `EnrollmentPolicy::learn` trước khi gọi Service, bắt `StaleCourseRevisionException` -> HTTP `409` JSON, bắt `MediaDeliveryUnavailableException` -> HTTP `503` JSON.
- **Test Cases:** Full HTTP matrix: Guest, Unauthorized, Revoked, Blocked, IDOR (`courseId` vs `lessonId` vs `assetId`), Invalid payload (`position_seconds = -5`, `revision_id = 'abc'`, thiếu CSRF), Stale revision (`409`), Signed stream URL bị giả mạo chữ ký (`403`).
- **Rủi ro:** Xung đột route param `{lessonId}` với implicit route model binding nếu đặt tên `{lesson}` -> cố ý dùng `{lessonId}` (số nguyên dương `whereNumber('lessonId')`) để kiểm tra trực tiếp trên `publishedRevision->content_snapshot` thay vì lộ bảng `lessons` bản nháp.
- **Phương án rollback:** Gỡ route group trong `routes/web.php` và xóa Controller/FormRequests mới.
- **Ước lượng độ phức tạp:** Trung bình (`M`).

---

### Milestone 6: Video Player Integration (Trình phát video HTML5 + JS Controller)

#### Task `VP-6.1` — Xây dựng `resources/js/video-player.js` & Component Blade `<x-learning.video-player>`
- **Mục tiêu:** Xây dựng trình phát video mượt mà, đầy đủ điều khiển, accessible, tự động resume, lưu tiến độ thông minh và tự gia hạn Presigned URL khi gần/đã hết hạn mà không rò rỉ event listener.
- **Mô tả chi tiết:**
  - Tạo `resources/js/video-player.js` và import trong `resources/js/app.js`:
    - Quản lý lifecycle bằng `AbortController` + guard `element.dataset.playerInitialized = 'true'` (tránh đăng ký trùng event listener).
    - **Controls đầy đủ:** Play/Pause, thanh tiến trình tua + hiển thị buffer bar, thời gian hiện tại / tổng thời lượng (`MM:SS` hoặc `HH:MM:SS`), thanh trượt âm lượng + nút Mute, menu tốc độ phát (`0.5x`, `0.75x`, `1x`, `1.25x`, `1.5x`, `2x`), nút Toàn màn hình (`Fullscreen API` kèm fallback iOS `webkitEnterFullscreen`), trạng thái Loading/Buffering spinner, Error overlay + nút Thử lại.
    - **Phím tắt (khi focus trong player, không chiếm phím khi đang gõ trong input):** `Space`/`K` (Play/Pause), `ArrowLeft`/`ArrowRight` (±5s), `J`/`L` (±10s), `ArrowUp`/`ArrowDown` (âm lượng), `M` (tắt/bật tiếng), `F` (toàn màn hình).
    - **Resume thông minh:** Khi `loadedmetadata`, nếu `initialPosition > 0` và `initialPosition < duration - 5`, tự động seek tới `initialPosition` và hiển thị thông báo nhỏ kèm nút "Xem lại từ đầu".
    - **Heartbeat tiết kiệm request (`OD-VP-06`):**
      - Chỉ gửi `POST /progress` mỗi **15 giây** khi video đang thực sự phát (`!paused && !ended`), VÀ gửi ngay (có debounce `1.5s`) khi `pause` hoặc `seeked`, VÀ dùng `navigator.sendBeacon` / `fetch(..., { keepalive: true })` khi `visibilitychange (hidden)` / `pagehide`.
      - Không gửi request trùng nếu `Math.floor(currentTime)` không đổi so với lần lưu gần nhất.
      - Khi mất mạng (`offline` / `TypeError`), giữ vị trí cuối trong bộ nhớ phiên và tự đồng bộ lại khi sự kiện `online` kích hoạt.
    - **Gia hạn Presigned URL tự động:**
      - Lên lịch `setTimeout` làm mới URL trước `expires_at` 120 giây (nếu trình duyệt đang mở) **và** reactive recovery khi `<video>` phát sự kiện `error` (`MEDIA_ERR_NETWORK` / `MEDIA_ERR_SRC_NOT_SUPPORTED`): gọi `POST /media-url` (tối đa 2 lần retry tránh vòng lặp vô hạn), lưu `currentTime` + `wasPlaying`, gán `src` mới, chờ `loadedmetadata`, seek lại đúng `currentTime` và phát tiếp.
      - Nếu server trả `403` (quyền bị thu hồi) hoặc `409` (stale revision) -> dừng phát, hiển thị banner hành động tương ứng.
  - Tạo Blade component `resources/views/components/learning/video-player.blade.php` (được bọc `wire:ignore` để tương thích tuyệt đối nếu kết hợp Livewire).
- **Functional Requirement liên quan:** `FR-25`, `FR-28`.
- **Skills sử dụng:** `tailwindcss-development`, `infer-conventions`.
- **File cần tạo:** `resources/js/video-player.js`, `resources/views/components/learning/video-player.blade.php`.
- **File cần sửa:** `resources/js/app.js`.
- **Class và method liên quan:** ES Module `initLearnovaVideoPlayers()` / `LearnovaVideoPlayer`.
- **Dependencies:** `VP-5.2`.
- **Thứ tự triển khai:** Bước 8.
- **Acceptance Criteria:**
  - `npm run build` thành công không lỗi.
  - Hoạt động đầy đủ play/pause/seek/volume/mute/speed/fullscreen/keyboard/buffering/error/retry trên Desktop, Tablet, Mobile.
  - Không gửi request liên tục mỗi giây (tối đa 1 request / 15s khi xem bình thường).
  - Không tự động gọi `/complete` khi video chạy tới `ended`.
  - Khi bấm hoàn thành bài học, thẻ `<video>` không bị reload hay mất `currentTime`.
- **Test Cases:** Feature test xác minh Blade render đủ `data-*` attributes an toàn (không chứa AWS keys, không chứa `object_key`), kết hợp kiểm thử thủ công trên trình duyệt (Chrome/Firefox + DevTools Network throttling/offline/403).
- **Rủi ro:** Khác biệt Fullscreen API trên iOS Safari và autoplay policy khi resume -> xử lý có fallback chuẩn và không ép autoplay có tiếng khi chưa có tương tác người dùng.
- **Phương án rollback:** Xóa `video-player.js`, hoàn nguyên `app.js`, dùng tạm `<video controls>` chuẩn HTML5.
- **Ước lượng độ phức tạp:** Cao (`L`).

---

### Milestone 7: UI/UX Integration (Trang Học Tập, My Courses & Kết nối Entry Points)

#### Task `VP-7.1` — Xây dựng giao diện Trang Học Tập (`student/learning/show.blade.php`) & Component Progress/Syllabus
- **Mục tiêu:** Hoàn thiện giao diện phòng học trực tuyến đồng nhất với Figma `student-04-hoc-tap.png` & `student-09-mobile-hoc-tap.png` và design system Learnova.
- **Mô tả chi tiết:**
  - Tạo `resources/views/student/learning/show.blade.php` kế thừa `layouts/student.blade.php`.
  - Tạo `resources/views/components/learning/progress.blade.php` (hiển thị thanh tiến độ `X / Y bài học đã hoàn thành`, chia 0 an toàn).
  - Tích hợp `<x-learning.video-player>`, nút **Hoàn thành bài học** (xử lý qua `fetch()` JSON + cập nhật tức thì dấu tick sidebar & thanh tiến độ mà không reload video, có fallback form POST chuẩn nếu không có JS), nút **Bài trước / Bài tiếp theo**, tab **Tổng quan** & **Tài liệu (N)**, sidebar danh sách chương/bài responsive (cột phải trên Desktop >= 1024px, tab "Nội dung" trên Mobile).
- **Functional Requirement liên quan:** `FR-24`, `FR-25`, `FR-26`, `FR-27`, `FR-28`, `FR-32`.
- **Skills sử dụng:** `tailwindcss-development`, `infer-conventions`.
- **File cần tạo:** `resources/views/student/learning/show.blade.php`, `resources/views/components/learning/progress.blade.php`.
- **File cần sửa:** Không.
- **Class và method liên quan:** `Student\LearningController::{show, showLesson}`.
- **Dependencies:** `VP-5.2`, `VP-6.1`.
- **Thứ tự triển khai:** Bước 9.
- **Acceptance Criteria:**
  - Giao diện khớp palette/typography Learnova trên 1440px, 1024px, 390px; không vỡ layout hay tràn ngang.
  - Không có tab Q&A / Ghi chú / Chứng chỉ ngoài phạm vi MVP.
  - Đầy đủ loading/empty/error/stale-revision states; aria-label & focus-visible đạt chuẩn.
- **Test Cases:** `tests/Feature/LearningPageUiTest.php` kiểm tra render tiêu đề khóa/bài từ `publishedRevision` (không lộ draft mới chưa duyệt), hiển thị đúng tài liệu PDF, nút bài trước/sau, thanh tiến độ, nút hoàn thành, và kiểm tra không lộ `object_key` S3 ra HTML.
- **Rủi ro:** Nội dung `lessons.content` chứa HTML/Markdown thô -> bắt buộc escape/render an toàn chống XSS.
- **Phương án rollback:** Xóa view mới tạo.
- **Ước lượng độ phức tạp:** Trung bình (`M`).

#### Task `VP-7.2` — Xây dựng Trang "Khóa học của tôi" (`student/learning/index.blade.php`) & Mở khóa các nút điều hướng *(Tùy chọn theo `OD-VP-04`)*
- **Mục tiêu:** Giúp học viên truy cập tự nhiên từ Header và trang Chi tiết khóa học vào phòng học video.
- **Mô tả chi tiết:**
  - Tạo `resources/views/student/learning/index.blade.php` theo `student-05-khoa-hoc-cua-toi.png` (thẻ "Tiếp tục học", bộ lọc Đang học / Hoàn thành, danh sách khóa học đã đăng ký, empty state).
  - Cập nhật `resources/views/layouts/student.blade.php`: kích hoạt liên kết **"Khóa học của tôi"** (`route('learning.index')`) trên cả desktop nav và mobile drawer.
  - Cập nhật `resources/views/student/courses/show.blade.php`: thay nút `disabled` **"Vào học ngay"** (khi `$ctaState === 'enrolled'`) thành thẻ `<a href="{{ route('learning.show', $course) }}">Vào học ngay</a>` (cả desktop & mobile sticky bar).
- **Functional Requirement liên quan:** `FR-24`, `FR-31`, `FR-32`.
- **Skills sử dụng:** `tailwindcss-development`, `infer-conventions`, `testing-best-practices`.
- **File cần tạo:** `resources/views/student/learning/index.blade.php`, `tests/Feature/MyCoursesPageTest.php`.
- **File cần sửa:** `resources/views/layouts/student.blade.php`, `resources/views/student/courses/show.blade.php`, `tests/Feature/CourseDetailTest.php` (cập nhật assertion nút "Vào học ngay" đã hoạt động).
- **Class và method liên quan:** `Student\LearningController::index`.
- **Dependencies:** `VP-5.2`, `VP-7.1`, Phê duyệt `OD-VP-04`.
- **Thứ tự triển khai:** Bước 10.
- **Acceptance Criteria:**
  - Học viên bấm "Khóa học của tôi" thấy đủ khóa có active grant (`free` & `paid`, kể cả `unpublished`), không thấy khóa đã bị revoke.
  - Bấm "Vào học ngay" trên `/courses/{slug}` mở thẳng phòng học video `/learn/{course:slug}`.
  - Không làm vỡ test `StudentCatalogTest` và `CourseDetailTest`.
- **Test Cases:** Danh sách My Courses lọc đúng active grant, loại grant bị revoke, lọc Đang học / Hoàn thành, empty state, link "Vào học ngay" từ trang chi tiết khóa học.
- **Rủi ro:** Test cũ `CourseDetailTest` có thể đang assert nút "Vào học ngay" bị disabled -> cập nhật test tương ứng đúng hành vi mới.
- **Phương án rollback:** Khôi phục 2 file view `student.blade.php` và `show.blade.php` về trạng thái trước.
- **Ước lượng độ phức tạp:** Trung bình (`M`).

#### Task `VP-7.3` — Nâng cấp Instructor Lesson Preview dùng chung Range Streaming / Presigned URL *(Tùy chọn theo `OD-VP-07`)*
- **Mục tiêu:** Khắc phục lỗi không tua được video ở trang xem trước của giảng viên (`/instructor/courses/{course}/lessons/{lesson}/preview`).
- **Mô tả chi tiết:** Truyền `Request` vào `LessonAssetStorage::stream($asset, $request)` trong `Instructor\CourseController::lessonAsset()` (hoặc trả redirect/Presigned URL cho S3 disk), đảm bảo giảng viên tua video mượt tương tự học viên.
- **Functional Requirement liên quan:** `FR-53`.
- **Skills sử dụng:** `laravel-best-practices`, `testing-best-practices`.
- **File cần tạo:** Không.
- **File cần sửa:** `app/Http/Controllers/Instructor/CourseController.php`, `tests/Feature/LessonEditorTest.php`.
- **Class và method liên quan:** `App\Http\Controllers\Instructor\CourseController::lessonAsset`.
- **Dependencies:** `VP-2.1`, Phê duyệt `OD-VP-07`.
- **Thứ tự triển khai:** Bước 11.
- **Acceptance Criteria:** Giảng viên tua video được (`HTTP 206` trên `local` hoặc S3 Presigned URL); vẫn giữ nguyên `CoursePolicy::updateAsInstructor` và kiểm tra ownership/404.
- **Test Cases:** Kiểm tra `Range` header trên route `instructor.courses.lessons.assets.show` và các negative tests cũ vẫn pass.
- **Rủi ro:** Thay đổi return type từ `StreamedResponse` sang `StreamedResponse|RedirectResponse` -> kiểm tra kỹ các assertion test cũ.
- **Phương án rollback:** Giữ `streamRange` cho `local` và trả nguyên `StreamedResponse`.
- **Ước lượng độ phức tạp:** Thấp (`S`).

---

### Milestone 8: Testing, Security Review & Verification (Kiểm thử toàn diện & Rà soát bảo mật)

#### Task `VP-8.1` — Bộ Automated Tests toàn diện (Unit + Feature + Security + Concurrency) & Tách AWS Live Smoke Test
- **Mục tiêu:** Đạt độ bao phủ đầy đủ cho mọi nhánh nghiệp vụ và failure mode yêu cầu ở §13 mà không làm CI phụ thuộc vào AWS thật.
- **Mô tả chi tiết:**
  - Hợp nhất và bổ sung đầy đủ các bộ test Pest dùng `Storage::fake('local')` và mock/fake S3 disk:
    - `tests/Unit/LessonAssetStorageMediaDeliveryTest.php`
    - `tests/Feature/LearningAuthorizationTest.php`
    - `tests/Feature/LessonMediaAccessTest.php`
    - `tests/Feature/LearningProgressServiceTest.php`
    - `tests/Feature/LearningEndpointsTest.php`
    - `tests/Feature/LearningPageUiTest.php`
    - `tests/Feature/MyCoursesPageTest.php`
  - Tách riêng kịch bản kiểm thử AWS S3 live (Presigned URL + HTTP `Range 206` thực tế lên `learnova-dev-lesson-assets`) dưới dạng Artisan command hoặc nhóm test `--group=aws-live` bỏ qua mặc định trong CI khi thiếu credentials.
- **Functional Requirement liên quan:** Tất cả (`FR-24`–`FR-28`, `FR-31`, `FR-32`).
- **Skills sử dụng:** `testing-best-practices` (`rules/endpoint-tests.md`, `rules/security.md`), `laravel-best-practices`.
- **File cần tạo:** Các file test nêu trên (tạo cuốn chiếu ngay trong từng Milestone 2–7 theo hướng TDD).
- **File cần sửa:** Không xóa hay nới lỏng test cũ.
- **Class và method liên quan:** Toàn bộ lớp mới tạo.
- **Dependencies:** Milestones 2–7.
- **Thứ tự triển khai:** Bước 12 (và song song từng task).
- **Acceptance Criteria:**
  - 100% test mới và toàn bộ 706+ test cũ pass xanh trên `learnova_test` MySQL 8.4.
  - `vendor/bin/pint --dirty --format agent` không còn lỗi style.
  - `npm run build` thành công.
- **Test Cases:** Đủ 25+ kịch bản Authorization, Video Playback, Range 206, URL Expiry/Refresh, Learning Progress, Stale Revision 409, Multi-tab/Concurrency, XSS & IDOR.
- **Rủi ro:** Test phụ thuộc clock thật gây flaky -> dùng `Carbon::setTestNow()` / `travel()`.
- **Phương án rollback:** Không áp dụng (chỉ bổ sung tests).
- **Ước lượng độ phức tạp:** Trung bình (`M`).

#### Task `VP-8.2` — Security Review, Query Performance Audit (N+1) & Verification trước bàn giao
- **Mục tiêu:** Thực hiện toàn bộ checklist §14: rà soát Git diff, IDOR, rò rỉ credentials/signed URL trong logs, N+1 queries, Livewire/JS lifecycle, tương thích Docker & CI/CD.
- **Mô tả chi tiết:**
  - Kiểm tra `DB::enableQueryLog()` / query count trên `/my-courses` và `/learn/{course:slug}` (không N+1).
  - Kiểm tra mã nguồn & log xác nhận không ghi Presigned URL hay AWS keys.
  - Kiểm tra thực tế qua HTTP trên Docker (`http://localhost:8080`, Nginx -> PHP-FPM -> AWS S3 `learnova-dev-lesson-assets`): mở video, tua (`206`), lưu vị trí, tải lại trang kiểm tra resume, bấm hoàn thành, kiểm tra bị thu hồi quyền.
  - Phân loại phát hiện theo Critical / High / Medium / Low và khắc phục triệt để các mục thuộc phạm vi.
- **Functional Requirement liên quan:** Toàn bộ.
- **Skills sử dụng:** `laravel-best-practices`, `testing-best-practices`.
- **File cần tạo:** Không (ghi báo cáo trực tiếp vào tài liệu bàn giao).
- **File cần sửa:** Chỉ sửa lỗi nếu phát hiện trong quá trình audit.
- **Class và method liên quan:** Toàn bộ diff.
- **Dependencies:** `VP-8.1`.
- **Thứ tự triển khai:** Bước 13.
- **Acceptance Criteria:** 0 lỗi Critical/High còn tồn đọng; full test suite pass; smoke test thực tế qua Nginx + PHP-FPM + S3 thành công.
- **Test Cases:** Checklist verification §14.
- **Rủi ro:** Phát hiện edge case trên Safari/Firefox hoặc S3 expired token.
- **Phương án rollback:** Sửa theo từng commit/diff nhỏ có test bảo vệ.
- **Ước lượng độ phức tạp:** Trung bình (`M`).

---

### Milestone 9: CI/CD Readiness & Documentation (Hoàn thiện tài liệu bàn giao)

#### Task `VP-9.1` — Kiểm tra CI/CD Readiness & Cập nhật tài liệu bàn giao
- **Mục tiêu:** Bảo đảm pipeline `.github/workflows/ci.yml` chạy xanh không cần AWS credentials, xác minh tính sẵn sàng triển khai (bao gồm `docker/Dockerfile.release` nếu cần ghi chú `uploads.ini`) và cập nhật bảng tổng kết bàn giao §15.
- **Mô tả chi tiết:**
  - Đối chiếu `.github/workflows/ci.yml`: Pint, `npm run build`, MySQL migrate, Pest + PCOV, Docker image build.
  - Cập nhật trạng thái toàn bộ Task trong `docs/features/video-playback/implementation-plan.md` và điền đầy đủ bảng tổng kết `Requirement | Implementation | Test | Status` chỉ với bằng chứng đã chạy thực tế.
  - Cung cấp hướng dẫn môi trường (`.env.example`), Docker local, hướng dẫn kiểm thử thủ công, báo cáo Security Review, Known Limitations & Future Improvements.
- **Functional Requirement liên quan:** Vận hành & Bàn giao.
- **Skills sử dụng:** `laravel-best-practices`.
- **File cần tạo:** Không.
- **File cần sửa:** `docs/features/video-playback/implementation-plan.md`.
- **Class và method liên quan:** N/A.
- **Dependencies:** `VP-8.2`.
- **Thứ tự triển khai:** Bước 14 (Cuối cùng).
- **Acceptance Criteria:** Tài liệu bàn giao đầy đủ 14 mục theo §15; không có thay đổi nào chưa được kiểm chứng.
- **Test Cases:** Chạy lại `pint`, `npm run build`, và xác nhận kết quả Pest cuối cùng.
- **Rủi ro:** Không.
- **Phương án rollback:** Không.
- **Ước lượng độ phức tạp:** Thấp (`S`).

---

### 7.2. Bảng Traceability Matrix (`FR ↔ Use Case ↔ Sequence Diagram ↔ Source Code ↔ Test Cases`)

| FR ID | Use Case / Yêu cầu | Sequence Diagram tham chiếu | Source Code dự kiến | Test Cases kiểm chứng |
|---|---|---|---|---|
| **FR-24** | Truy cập khóa học đã mua / miễn phí (`OD-11`, `unpublished` vẫn học, `blocked`/revoked bị chặn, ghi `started_at`) | `SQ-MVP-06`, Sơ đồ A (§3.3) | `EnrollmentPolicy::learn`, `LearningService::loadLessonPage`, `LearningController::{show, showLesson}` | `LearningAuthorizationTest`, `LearningProgressServiceTest`, `LearningEndpointsTest` |
| **FR-25** | Phát video bài học private (S3 Presigned URL + HTTP Range 206, local Range fallback, refresh URL hết hạn, xử lý lỗi S3) | `SQ-MVP-06`, Sơ đồ A & B (§3.3) | `LessonAssetStorage::{temporaryUrl, streamRange}`, `LessonMediaAccessService`, `LearningController::{mediaUrl, streamLocalAsset}`, `resources/js/video-player.js`, `components/learning/video-player.blade.php` | `LessonAssetStorageMediaDeliveryTest`, `LessonMediaAccessTest`, `LearningEndpointsTest` + AWS Live Smoke Test |
| **FR-26** | Xem nội dung & mô tả chi tiết bài học từ `publishedRevision.content_snapshot` (không lộ bản nháp mới chưa duyệt) | `FR-26` (`sequence-diagram-audit.md`) | `LearningService::loadLessonPage`, `resources/views/student/learning/show.blade.php` | `LearningPageUiTest` |
| **FR-27** | Tải / mở tài liệu PDF đính kèm có phân quyền theo snapshot & object version | `FR-27` (`sequence-diagram-audit.md`) | `LessonMediaAccessService::issueDocumentResponse`, `LearningController::downloadDocument` | `LessonMediaAccessTest`, `LearningEndpointsTest` |
| **FR-28** | Lưu vị trí đang xem (heartbeat/pause/seek), tiếp tục xem (resume), chủ động đánh dấu hoàn thành (`manual`), chống stale revision `409`, ghi `AuditLog` | `SQ-MVP-06`, Sơ đồ B (§3.3) | `LearningService::{saveProgress, markLessonCompleted}`, `SaveLessonProgressRequest`, `CompleteLessonRequest`, `LearningController::{saveProgress, completeLesson}` | `LearningProgressServiceTest`, `LearningEndpointsTest` |
| **FR-31** | Xem danh sách "Khóa học của tôi" theo active `EnrollmentGrant` (`free` & `paid`) | `FR-31` (`sequence-diagram-audit.md`) | `LearningService::myCourses`, `LearningController::index`, `resources/views/student/learning/index.blade.php` | `MyCoursesPageTest` |
| **FR-32** | Xem tiến độ chi tiết khóa học (`%` suy diễn từ `publishedRevision`, an toàn chia 0, trạng thái hoàn thành từng bài) | `FR-32` (`sequence-diagram-audit.md`) | `LearningService::{myCourses, loadLessonPage}`, `resources/views/components/learning/progress.blade.php` | `LearningProgressServiceTest`, `LearningPageUiTest`, `MyCoursesPageTest` |

---

## 8. Các quyết định cần phê duyệt (OPEN Decisions) — CHECKPOINT BẮT BUỘC

Trước khi chỉnh sửa bất kỳ source code nào, vui lòng xem xét và chốt 7 quyết định sau:

### `OD-VP-01` — Cơ chế truyền phát video cho S3 và Local
- **Phương án 1 *(Khuyến nghị)*:** **S3 Presigned GET URL trực tiếp** cho disk `lesson_assets_s3` + **Signed Local Range Streaming (`206 Partial Content`)** tự động làm fallback khi `storage_disk = 'local'` (dev/test/demo).
  - *Ưu điểm:* Giải phóng 100% băng thông & worker PHP-FPM/Nginx khi phát video 500MB trên S3; tua video chuẩn `206` gốc từ AWS; vẫn chạy mượt offline/test không cần AWS.
  - *Nhược điểm:* Cần có endpoint làm mới URL khi gần hết TTL (đã thiết kế sẵn trong kế hoạch).
- **Phương án 2:** Stream proxy 100% qua PHP-FPM/Nginx (kể cả S3).
  - *Ưu điểm:* Ẩn hoàn toàn domain S3 khỏi trình duyệt.
  - *Nhược điểm:* Tốn băng thông gấp đôi, giữ PHP-FPM worker trong suốt thời gian xem video, dễ sập server khi nhiều học viên xem cùng lúc.

### `OD-VP-02` — Thời hạn sống (TTL) của Signed URL (`NGHIEP_VU_LEARNOVA_MVP.md` §17 yêu cầu chủ dự án chốt)
- **Phương án 1 *(Khuyến nghị)*:** **Video = `900` giây (15 phút)** kèm cơ chế tự làm mới im lặng trước hạn 2 phút; **PDF Document = `300` giây (5 phút)**; cấu hình qua `.env` (`LESSON_VIDEO_URL_TTL_SECONDS`, `LESSON_DOCUMENT_URL_TTL_SECONDS`).
  - *Ưu điểm:* Cân bằng tốt giữa bảo mật (chia sẻ link nhanh chóng vô hiệu) và trải nghiệm xem liên tục không bị gián đoạn.
  - *Nhược điểm:* Học viên dừng video quá 15 phút khi bấm Play lại sẽ cần ~150ms gọi `/media-url` tự động (trình phát tự xử lý mượt).
- **Phương án 2:** Video = `300` giây (5 phút).
  - *Ưu điểm:* Chặt hơn về chia sẻ link.
  - *Nhược điểm:* Gửi request làm mới thường xuyên hơn gấp 3 lần.
- **Phương án 3:** Video = `3600` giây (60 phút).
  - *Ưu điểm:* Ít phải làm mới URL.
  - *Nhược điểm:* Nếu Admin thu hồi quyền học, link cũ vẫn sống tối đa gần 1 giờ.

### `OD-VP-03` — Schema lưu trữ tiến độ học tập (`lesson_progress`)
- **Phương án 1 *(Khuyến nghị cho đúng chuẩn MVP APPROVED)*:** **Giữ nguyên 100% bảng `lesson_progress` hiện tại (`0 migration`)** — dùng `last_position_seconds` để resume, `last_accessed_at` để tiếp tục học, và `is_completed` (`completion_method = 'manual'`) theo đúng `ck_lesson_progress_1` & `NGHIEP_VU_LEARNOVA_MVP.md` §11.
  - *Ưu điểm:* Không thay đổi schema đã duyệt, zero risk cho DB/tests hiện tại, bám sát 100% đặc tả MVP.
  - *Nhược điểm:* Chỉ theo dõi được vị trí phát gần nhất (`last_position_seconds`) và trạng thái hoàn thành bài học; chưa lưu tổng số giây thực sự đã xem (`watched_seconds`) cho từng video.
- **Phương án 2:** **Thêm migration bổ sung không phá hủy** (`watched_seconds INT UNSIGNED DEFAULT 0`, `video_duration_seconds INT UNSIGNED NULL`) trên bảng `lesson_progress`, vẫn giữ nguyên quy tắc **chỉ hoàn thành thủ công (`manual`)** và không tự hoàn thành khi tua đến cuối.
  - *Ưu điểm:* Đáp ứng trọn vẹn yêu cầu §4.2 phân biệt 3 khái niệm (vị trí đang phát, thời lượng thực sự đã xem, trạng thái hoàn thành) và hiển thị `%` thời lượng video đã xem cho từng bài.
  - *Nhược điểm:* Thay đổi schema bảng `lesson_progress` đã duyệt trước đó (cần chủ dự án phê duyệt rõ ràng theo `technology-stack-and-architecture.md` §1).

### `OD-VP-04` — Phạm vi điểm vào (Entry Points) trong đợt triển khai này
- **Phương án 1 *(Khuyến nghị)*:** Triển khai **Trang Học Tập (`/learn/{course:slug}`) + Trang "Khóa học của tôi" (`/my-courses`) + Mở khóa nút "Khóa học của tôi" (Header) và nút "Vào học ngay" (`/courses/{slug}`)**.
  - *Ưu điểm:* Người học có luồng end-to-end hoàn chỉnh từ Trang chủ -> Chi tiết khóa học -> Khóa học của tôi -> Xem video bài học, khớp `Task 2.6`.
  - *Nhược điểm:* Tăng thêm 1 view (`student/learning/index.blade.php`) và 1 bộ test so với chỉ làm trang player.
- **Phương án 2:** Chỉ triển khai trang xem bài học `/learn/{course:slug}` và mở nút "Vào học ngay" trên `/courses/{slug}`; để lại trang `/my-courses` sang đợt sau.
  - *Ưu điểm:* Nhỏ gọn hơn.
  - *Nhược điểm:* Nút "Khóa học của tôi" trên thanh điều hướng vẫn bị vô hiệu hóa.

### `OD-VP-05` — Thư viện Video Player Frontend
- **Phương án 1 *(Khuyến nghị)*:** **HTML5 `<video>` + Custom Accessible Vanilla ES Module (`resources/js/video-player.js`)** — không cài thêm npm package.
  - *Ưu điểm:* Nhẹ, 0 dependency mới, 100% kiểm soát lifecycle chống xung đột Livewire/Tailwind v4/daisyUI 5, tùy biến mượt nút speed/resume/retry/keyboard theo Figma Learnova.
  - *Nhược điểm:* Tự bảo trì ~250 dòng JS player.
- **Phương án 2:** Cài thư viện **Plyr** (`npm install plyr`).
  - *Ưu điểm:* UI player có sẵn đẹp.
  - *Nhược điểm:* Cần phê duyệt thêm dependency mới, phát sinh tùy biến CSS khớp Tailwind v4/daisyUI 5 và vẫn phải viết JS wrapper cho heartbeat + Presigned URL refresh.

### `OD-VP-06` — Tần suất gửi Heartbeat lưu vị trí xem
- **Phương án 1 *(Khuyến nghị)*:** Lưu mỗi **15 giây** khi đang phát + lưu ngay (debounce 1.5s) khi `pause` / `seeked` + `keepalive` khi rời trang (`pagehide`/`visibilitychange`), bỏ qua nếu vị trí không đổi.
  - *Ưu điểm:* Giảm >93% request so với lưu mỗi giây, độ lệch resume tối đa chỉ vài giây nếu trình duyệt bị tắt đột ngột.
  - *Nhược điểm:* Không chính xác tuyệt đối đến từng giây nếu mất điện đột ngột giữa chu kỳ 15s.
- **Phương án 2:** Lưu mỗi **30 giây** (+ `pause`/`seeked`/`pagehide`).
  - *Ưu điểm:* Tải server thấp hơn nữa.
  - *Nhược điểm:* Độ trễ resume tối đa lên tới 30 giây nếu crash trình duyệt.

### `OD-VP-07` — Nâng cấp luôn Instructor Lesson Preview (hỗ trợ Range 206 / Presigned URL)
- **Phương án 1 *(Khuyến nghị)*:** Nâng cấp `Instructor\CourseController::lessonAsset()` dùng chung `LessonAssetStorage::streamRange()` (và/hoặc S3 Presigned URL) để giảng viên cũng tua được video khi xem trước bài giảng.
  - *Ưu điểm:* Sửa dứt điểm lỗi không tua được video ở trang preview của giảng viên mà không thêm code trùng lặp.
  - *Nhược điểm:* Chạm 1 method ngoài khu vực Student (`Instructor\CourseController::lessonAsset()`).
- **Phương án 2:** Giữ nguyên khu vực Instructor không chỉnh sửa; chỉ áp dụng cho phòng học Student.
  - *Ưu điểm:* Thu hẹp tối đa phạm vi diff.
  - *Nhược điểm:* Giảng viên vẫn chưa tua được video ở màn hình preview bản nháp.

---

## 9. Báo cáo Bàn giao & Kết quả Kiểm chứng Sau Triển Khai

### 9.1. Tổng hợp quyết định đã được phê duyệt
- **8 điểm không khớp (`D1`–`D8`):** Đã chốt toàn bộ theo nghiệp vụ MVP APPROVED (`OD-08`, `OD-11`, `ck_lesson_progress_1`): không preview công khai, chỉ hoàn thành thủ công (`manual`), giữ nguyên schema DB (`0 migration`), phát MP4/WebM trực tiếp qua S3 Presigned URL, tái sử dụng Web Session Auth hiện có, giữ nguyên `lessons.duration` (phút) và `last_position_seconds` (giây), chỉ hiển thị 2 tab **Tổng quan** & **Tài liệu**, validate đường dẫn tài nguyên an toàn.
- **7 OPEN Decisions (`OD-VP-01` → `OD-VP-07`):** Đã chốt toàn bộ theo **Phương án 1 (Recommended)**:
  - `OD-VP-01`: S3 Presigned GET URL cho `lesson_assets_s3` + Signed Local Range (`206`) fallback cho `local`.
  - `OD-VP-02`: Video TTL `900s` (15 phút, tự làm mới trước hạn 2 phút) · PDF TTL `300s` (5 phút), cấu hình qua `.env`.
  - `OD-VP-03`: Giữ nguyên schema bảng `lesson_progress` (`0 migration`, bỏ qua Milestone 3).
  - `OD-VP-04`: Làm đủ Trang Học Tập (`/learn/{course:slug}`) + Trang "Khóa học của tôi" (`/my-courses`) + Mở khóa nút Header & "Vào học ngay".
  - `OD-VP-05`: HTML5 `<video>` + Custom Accessible Vanilla ES Module (`resources/js/video-player.js`, 0 npm package mới).
  - `OD-VP-06`: Heartbeat mỗi `15s` khi đang phát + ngay khi `pause`/`seeked` (debounce `1.5s`) + `keepalive` khi rời trang.
  - `OD-VP-07`: Nâng cấp luôn Instructor Lesson Preview dùng chung Range `206` / S3 Presigned URL.

### 9.2. Danh sách File đã tạo & chỉnh sửa (Thuộc phạm vi tính năng Xem Video)

**File tạo mới (15 files):**
- `app/Policies/EnrollmentPolicy.php`
- `app/Exceptions/MediaDeliveryUnavailableException.php`
- `app/Exceptions/StaleCourseRevisionException.php`
- `app/Services/LessonMediaAccessService.php`
- `app/Services/LearningService.php`
- `app/Http/Requests/Student/SaveLessonProgressRequest.php`
- `app/Http/Requests/Student/CompleteLessonRequest.php`
- `app/Http/Requests/Student/RefreshLessonMediaUrlRequest.php`
- `app/Http/Controllers/Student/LearningController.php`
- `resources/js/video-player.js`
- `resources/views/components/learning/video-player.blade.php`
- `resources/views/components/learning/progress.blade.php`
- `resources/views/student/learning/show.blade.php`
- `resources/views/student/learning/index.blade.php`
- `tests/Support/LearningFixture.php`, `tests/Feature/LessonAssetStorageMediaDeliveryTest.php`, `tests/Feature/LearningAuthorizationTest.php`, `tests/Feature/LearningVideoPlaybackAndMediaTest.php`, `tests/Feature/LearningProgressAndMyCoursesTest.php`
- `docs/features/video-playback/implementation-plan.md`

**File chỉnh sửa (9 files):**
- `config/course-basic.php` (thêm `lesson_video_url_ttl_seconds`, `lesson_document_url_ttl_seconds`, `lesson_progress_heartbeat_seconds`)
- `.env.example` (thêm 3 biến cấu hình TTL & heartbeat)
- `app/Services/LessonAssetStorage.php` (bổ sung `isS3Disk()`, `videoUrlTtlSeconds()`, `documentUrlTtlSeconds()`, `exists()`, `temporaryUrl()` kèm `VersionId`, `streamRange()` hỗ trợ HTTP `206`/`416`)
- `app/Providers/AppServiceProvider.php` (đăng ký `Gate::define('learn', [EnrollmentPolicy::class, 'learn'])`)
- `routes/web.php` (nhóm route `learning.*` dưới `auth`, `signed`, `throttle`)
- `app/Http/Controllers/Instructor/CourseController.php` & `resources/views/instructor/courses/lesson-preview.blade.php` (hỗ trợ S3 Presigned URL & HTTP Range `206` cho giảng viên xem trước)
- `resources/js/app.js` (khởi tạo `video-player.js`)
- `resources/views/partials/head.blade.php` (bổ sung `<meta name="csrf-token">`)
- `resources/views/layouts/student.blade.php` & `resources/views/student/courses/show.blade.php` (kích hoạt liên kết "Khóa học của tôi" & "Vào học ngay")

### 9.3. Thay đổi Database
- **0 migration mới** (theo `D3` / `OD-VP-03 = PA1`). Tái sử dụng 100% bảng `enrollments`, `enrollment_grants`, `course_revisions`, `lessons`, `lesson_assets`, `lesson_progress`, `audit_logs` cùng mọi ràng buộc `CHECK` / `FOREIGN KEY` / `UNIQUE` hiện có.

### 9.4. Biến môi trường & Cấu hình AWS
- Các biến mới trong `.env.example` (có giá trị mặc định an toàn trong `config/course-basic.php`):
  - `LESSON_VIDEO_URL_TTL_SECONDS=900`
  - `LESSON_DOCUMENT_URL_TTL_SECONDS=300`
  - `LESSON_PROGRESS_HEARTBEAT_SECONDS=15`
- Vận hành local bằng Docker + AWS SSO:
  1. Trên host: `aws sso login --profile learnova-dev` (khi phiên SSO hết hạn).
  2. Khởi động container: `docker compose up -d`.
  3. Build frontend khi chỉnh JS/CSS: `docker exec learnova-app-service npm run build`.
  4. Truy cập: `http://localhost:8080/my-courses` và `http://localhost:8080/learn/{course:slug}`.

### 9.5. Kết quả Kiểm thử Tự động & Kiểm thử Thực tế
- **Laravel Pint:** `docker exec learnova-app-service vendor/bin/pint --dirty --format agent` → **PASS** (0 lỗi style còn lại).
- **Vite Production Build:** `docker exec learnova-app-service npm run build` → **PASS** (`1.27s`, `app-*.js` chỉ `5.07 kB` gzip).
- **Full Pest Suite (`learnova_test` MySQL 8.4):**
  - `docker exec learnova-app-service php -d memory_limit=1G vendor/bin/pest --compact`
  - **Kết quả:** **`733 passed (4997 assertions)`** trong **`51.49s`** (tăng +27 tests / +187 assertions mới, 0 failed, 0 regression).
- **Live HTTP (Nginx -> PHP-FPM `localhost:8080`):**
  - `GET /my-courses` (guest) → `HTTP 302 -> http://localhost:8080/login`.
- **Live AWS S3 Smoke Test (`learnova-dev-lesson-assets`, `ap-southeast-1`, đã dọn tệp ngay sau test):**
  - `LessonAssetStorage::temporaryUrl()` + `Range: bytes=0-63` → **`HTTP 206 Partial Content`**, `Content-Range: bytes 0-63/1024`, `Content-Type: video/mp4`, `TTL ≈ 900s`, cleanup verified (`exists = false`).

### 9.6. Báo cáo Security Review (Giai đoạn 10)
- **Critical (0):** Không phát hiện lỗ hổng nghiêm trọng.
- **High (0):**
  - Đã chặn hoàn toàn IDOR (đối chiếu `lessonId` & `assetId` trực tiếp trong `publishedRevision.content_snapshot`).
  - Đã chặn Object Key Injection (client không bao giờ truyền `object_key`/`storage_disk`; server luôn kiểm `LessonAssetStorage::isManagedPath()`).
  - Đã bảo vệ tài khoản khóa (`EnsureUserIsActive`), khóa bị chặn (`blocked_at`), grant bị thu hồi (`revoked_at`), và signed local stream (`auth` + `signed` + `EnrollmentPolicy::learn`).
  - Không ghi Presigned URL hay chữ ký `X-Amz-Signature` vào log (đã có test `Log::spy()` xác minh).
- **Medium (0 mở; 1 lưu ý vận hành đã ghi nhận):**
  - Khi container chạy `:ro` mount cho `~/.aws/sso/cache`, AWS SDK có thể ghi cảnh báo PHP warning trong cửa sổ 5 phút trước khi SSO token hết hạn nếu chưa chạy `aws sso login --profile learnova-dev` trên host (đã xử lý bắt lỗi thân thiện tại `LessonMediaAccessService`).
- **Low (0 mở):**
  - Giới hạn bản chất của Presigned URL (không ngăn được quay màn hình hoặc user hợp lệ tự tải bytes trong cửa sổ TTL 15 phút) đã được tài liệu hóa minh bạch ở §4.4.

### 9.7. CI/CD Readiness Checklist
- [x] Toàn bộ automated tests chạy độc lập bằng `Storage::fake()` trên MySQL `learnova_test`, **không cần AWS credentials** trong GitHub Actions CI.
- [x] `vendor/bin/pint` & `npm run build` xanh, tương thích trực tiếp với `.github/workflows/ci.yml`.
- [x] Sử dụng Default Credential Provider Chain (tương thích 100% EC2/ECS IAM Role trên Production và GitHub Actions OIDC).
- [ ] *Lưu ý ngoài phạm vi task hiện tại:* `docker/Dockerfile.release` hiện mới copy `opcache.ini`, chưa copy `docker/php/uploads.ini` (cần bổ sung khi đóng gói release production nếu muốn upload video 500MB trên prod).

### 9.8. Bảng tổng kết Verification (`Requirement | Implementation | Test | Status`)

| Requirement | Implementation | Test | Status |
|---|---|---|---|
| **FR-24**: Truy cập khóa học đã đăng ký (`OD-11`, `unpublished` vẫn học, `blocked`/revoked/locked bị chặn, ghi `started_at`) | `EnrollmentPolicy::learn`, `LearningService::loadLessonPage`, `LearningController::{show, showLesson}` | `LearningAuthorizationTest` (9 tests), `LearningProgressAndMyCoursesTest` | **Completed** |
| **FR-25**: Phát video private (S3 Presigned URL + HTTP `206` Range, Local Range fallback, tự gia hạn URL hết hạn, xử lý lỗi S3, keyboard/speed/fullscreen) | `LessonAssetStorage::{temporaryUrl, streamRange}`, `LessonMediaAccessService`, `LearningController::{mediaUrl, streamLocalAsset}`, `resources/js/video-player.js`, `components/learning/video-player.blade.php` | `LessonAssetStorageMediaDeliveryTest` (6 tests), `LearningVideoPlaybackAndMediaTest` (5 tests), Live S3 Range `206` smoke test | **Completed** |
| **FR-26**: Xem nội dung/mô tả bài học từ `publishedRevision.content_snapshot` (không lộ draft chưa duyệt) | `LearningService::loadLessonPage`, `resources/views/student/learning/show.blade.php` | `LearningProgressAndMyCoursesTest` (snapshot isolation test) | **Completed** |
| **FR-27**: Tải / xem tài liệu PDF đính kèm có phân quyền | `LessonMediaAccessService::deliverDocument`, `LearningController::downloadDocument` | `LearningAuthorizationTest`, `LearningVideoPlaybackAndMediaTest` | **Completed** |
| **FR-28**: Lưu vị trí xem (heartbeat/pause/seek), resume, hoàn thành thủ công (`manual` + `AuditLog`), chống stale revision `409`, không auto-complete | `LearningService::{saveProgress, markLessonCompleted}`, `SaveLessonProgressRequest`, `CompleteLessonRequest`, `LearningController::{saveProgress, completeLesson}` | `LearningProgressAndMyCoursesTest` (7 tests) | **Completed** |
| **FR-31 & FR-32**: Trang "Khóa học của tôi", lọc trạng thái, tiến độ `%` suy diễn an toàn chia 0, chống N+1, mở nút Header & "Vào học ngay" | `LearningService::myCourses`, `LearningController::index`, `student/learning/index.blade.php`, `components/learning/progress.blade.php`, `layouts/student.blade.php`, `student/courses/show.blade.php` | `LearningProgressAndMyCoursesTest` (N+1 query ceiling `<= 12`), `CourseDetailTest` | **Completed** |
| **OD-VP-07**: Instructor Lesson Preview hỗ trợ HTTP Range `206` & S3 Presigned URL | `Instructor\CourseController::{previewLesson, lessonAsset}`, `resources/views/instructor/courses/lesson-preview.blade.php` | `LearningAuthorizationTest` (Range 206), `LessonEditorTest` (toàn bộ pass) | **Completed** |

