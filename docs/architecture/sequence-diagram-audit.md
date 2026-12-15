# Báo cáo Audit & Tái cấu trúc Sequence Diagram — Learnova MVP (MVC + Service Layer)

- **Ngày thực hiện:** 27/11/2026
- **File sơ đồ gốc đã chỉnh sửa trực tiếp:** `/home/tungnguyen/Documents/hk1-Nam4/chuyen_de_tong_hop/img/sq+ac.drawio`
- **Nguồn đối chiếu nghiệp vụ duy nhất có hiệu lực:** [`docs/NGHIEP_VU_LEARNOVA_MVP.md`](../NGHIEP_VU_LEARNOVA_MVP.md) (APPROVED, 17/11/2026, OD-01 đến OD-13) & [`docs/database/mvp-approved-sequences.md`](../database/mvp-approved-sequences.md)
- **Nguồn đối chiếu schema & kiến trúc thực tế:** [`docs/database/FINAL_DATABASE_SCHEMA.md`](../database/FINAL_DATABASE_SCHEMA.md), [`docs/architecture/technology-stack-and-architecture.md`](./technology-stack-and-architecture.md), [`docs/implementation/instructor-course-list-guide.md`](../implementation/instructor-course-list-guide.md), toàn bộ `routes/web.php`, `app/Http/`, `app/Policies/`, `app/Services/`, `app/Models/`, `database/migrations/`
- **Cam kết phạm vi:** Chỉ chỉnh sửa trực tiếp file sơ đồ gốc `sq+ac.drawio` và tạo báo cáo audit này. **Không** chỉnh sửa bất kỳ source code ứng dụng hay database migration nào.

---

## 1. Tổng quan hiện trạng

### 1.1 Cấu trúc file sơ đồ gốc (`sq+ac.drawio`)

Trước khi tái cấu trúc, file `sq+ac.drawio` (định dạng draw.io `<mxfile>` XML không nén, dung lượng ~2,1 MB) gồm **78 trang (`<diagram>`)**:

- **39 trang Sequence Diagram (`SEQ`)**: bao phủ 3 nhóm chức năng — Catalog & Discovery (`FR-08`–`FR-14`), Quản lý & Biên soạn/Xuất bản khóa học của Giảng viên (`FR-37`–`FR-60` + `Page-48`), và Học tập & Tiến độ (`FR-24`–`FR-32`). Tất cả 39 sơ đồ cũ đều có thuộc tính `plantUmlData` nhúng kèm hình vẽ draw.io.
- **39 trang Activity Diagram (`ACT`)**: đi cặp tương ứng với các chức năng trên (`Page-2`, `Page-4`, `Page-5`, `Page-7`, ..., `Page-77`).
- **Thiếu hoàn toàn Sequence Diagram cho 5 phân hệ lõi còn lại của MVP:** Authentication & Session (đã triển khai một phần trong code!), Free Enrollment, Paid Checkout / MoMo IPN & Đối soát muộn (`OD-04B`), Revoke/Restore Grant (`OD-01A`), Phân chia doanh thu 70/30 & Xác nhận phí cổng (`OD-03A`), Chi trả thủ công cho Giảng viên (`OD-05A/06A`), và Đánh giá & Kiểm duyệt Review (§12).

### 1.2 Thực trạng triển khai trong Laravel 12 codebase (tại thời điểm 27/11/2026)

| Thành phần | Trạng thái trong repository | Class thực tế đã xác minh |
| --- | --- | --- |
| **Eloquent Models & Migrations** | **Đã triển khai đầy đủ (22 Models, 27 migrations, 24 bảng)** | `AuditLog`, `Category`, `Course`, `CourseRevision`, `CourseSubmission`, `Enrollment`, `EnrollmentGrant`, `FinancialAdjustment`, `Lesson`, `LessonAsset`, `LessonProgress`, `Order`, `Payment`, `PaymentNotification`, `Payout`, `PayoutItem`, `RevenueAllocation`, `RevenuePolicy`, `Review`, `ReviewReport`, `Section`, `User` |
| **Routes** | **Triển khai một phần** (`routes/web.php`) | `GET /` (`home` scaffold), `GET/POST /login`, `POST /logout`, `/instructor/courses/{create,store,edit,update,thumbnail}` + placeholder cho `/instructor/{dashboard,courses,students,reviews,revenue,payouts,profile}` |
| **Middleware** | **Triển khai cho Course Basic** | `App\Http\Middleware\EnsureCourseInstructor` |
| **Controllers** | **Triển khai cho Auth Session & Course Basic** | `App\Http\Controllers\Auth\SessionController`, `App\Http\Controllers\Instructor\CourseController`, `App\Http\Controllers\Instructor\PlaceholderSectionController` |
| **FormRequests** | **Triển khai cho Login & Course Basic** | `App\Http\Requests\LoginRequest`, `App\Http\Requests\SaveCourseDraftRequest` |
| **Policies** | **Triển khai cho Course Basic** | `App\Policies\CoursePolicy` (`create`, `update`) |
| **Services** | **Triển khai cho Course Basic** | `App\Services\CourseBasicService`, `App\Services\CourseThumbnailStorage` |
| **Livewire Components** | **Đã cài package (`livewire/volt`, `livewire/flux`, `daisyui` 5.0.0), chưa có domain component** | `app/Livewire/` và `resources/views/livewire/` chưa có component nghiệp vụ |
| **Laravel Fortify** | **Chưa cài trong `composer.json`** | Đang dùng `Auth\SessionController` cho web session login/logout |

### 1.3 Kết quả tổng hợp sau tái cấu trúc

| Hạng mục | Số lượng |
| --- | ---: |
| Tổng số trang trước chỉnh sửa | **78** (39 SEQ + 39 ACT) |
| Sequence Diagram cũ đạt `Correct` (không cần sửa) | **0 / 39** |
| Sequence Diagram cũ `Needs Update` → **Đã tái cấu trúc trực tiếp** | **39 / 39** (giữ nguyên toàn bộ `diagram id`) |
| Activity Diagram được **giữ nguyên 100%** | **39 / 39** (đã đối chiếu hash cấu trúc) |
| Sequence Diagram mới **bổ sung** hoàn thiện 8 phân hệ MVP | **7** (`AUTH-01`, `ENROLL-01`, `PAY-01`, `ACCESS-01`, `REV-01`, `PAYOUT-01`, `REVIEW-01`) |
| **Tổng số trang sau chỉnh sửa** | **85** (46 SEQ + 39 ACT) |

---

## 2. Danh sách sơ đồ đã kiểm tra

Toàn bộ **78 trang gốc** trong `sq+ac.drawio` đã được rà soát tự động lẫn thủ công từng message, lifeline, frame và ghi chú:

- **39 Sequence Diagrams:** Page 01, 03, 06, 08, 10, 12, 14, 16, 18, 20, 22, 24, 26, 28, 30, 32, 34, 36, 38, 40, 42, 44, 46, 48, 50, 52, 54, 56, 58, 60, 62, 64, 66, 68, 70, 72, 74, 76, 78.
- **39 Activity Diagrams:** Page 02, 04, 05, 07, 09, 11, 13, 15, 17, 19, 21, 23, 25, 27, 29, 31, 33, 35, 37, 39, 41, 43, 45, 47, 49, 51, 53, 55, 57, 59, 61, 63, 65, 67, 69, 71, 73, 75, 77.

Mọi Sequence Diagram sau chỉnh sửa đều gắn nhãn trạng thái rõ ràng ngay tiêu đề để phân biệt luồng thực tế với luồng thiết kế mục tiêu:
- **`[Đã triển khai — Course Basic]`** / **`[Đã triển khai một phần — Course Basic]`** / **`[Đã triển khai — Web Session Auth]`** (7 sơ đồ: `FR-38`, `FR-39`, `FR-41`, `FR-42`, `FR-43`, `FR-44`, `FR-57` và `AUTH-01` mới — tổng 8 sơ đồ phản ánh code thật).
- **`[Luồng mục tiêu — Chưa triển khai]`** (38 sơ đồ: dùng đúng 22 Model thật trong `app/Models/` và đánh dấu `(dự kiến)` rõ ràng cho Controller / Livewire Component / FormRequest / Policy / Service chưa có file trong `app/`).

---

## 3. Danh sách sơ đồ đã chỉnh sửa (39 / 39 Sequence Diagrams)

| # | Trang | Diagram ID (giữ nguyên) | Tên tab sau cập nhật | Phân loại Audit | Trạng thái Code | Các sai lệch chính đã sửa |
|---:|---:|---|---|---|---|---|
| 1 | 01 | `OP1xroMfFJ3TxUVxkbHR` | `FR-08: Trang chủ` | `Needs Update` | Mục tiêu | Gỡ dynamic banner & ranking bán chạy (OD-10/§6); thêm Route → `HomeController (dự kiến)` → `CatalogService (dự kiến)` → `Course/CourseRevision/Category` → `MySQL 8.4`; chỉ đọc `publishedRevision`. |
| 2 | 03 | `O2hhYir51uwEScnRh_iK` | `FR-10: Tìm kiếm theo từ khóa` | `Needs Update` | Mục tiêu | Sửa phạm vi tìm kiếm từ (tên, mô tả, giảng viên) sang chỉ tiêu đề public trên `course_revisions.title` (OD-10/§6) kèm escape LIKE; chuẩn hóa Livewire `CourseCatalogComponent (dự kiến)` → `CatalogService (dự kiến)`. |
| 3 | 06 | `lyYg4jss_iLdwC0NKCWn` | `FR-09: Danh sách khóa học đã publish, phân trang` | `Needs Update` | Mục tiêu | Thêm Route, `ListCatalogCoursesRequest (dự kiến)` (allowlist sort/page), `CatalogService (dự kiến)`, `CourseRevision` & `MySQL 8.4`; hiển thị giá hiệu lực VND nguyên đồng. |
| 4 | 08 | `y2WRRDyjpeSIKpjA9mhr` | `FR-11: Lọc theo danh mục, giá, rating, trình độ` | `Needs Update` | Mục tiêu | Chuyển "Async Request" chung chung sang Livewire `CourseCatalogComponent (dự kiến)` + validation allowlist + `CatalogService (dự kiến)`; lọc theo cây `Category`, `COALESCE(sale_price, price)`, `Review(published)` & `CourseRevision.level`. |
| 5 | 10 | `bNUVF0Vgc_QIHrl9CIA0` | `FR-12: Trang chi tiết khóa học` | `Needs Update` | Mục tiêu | **Gỡ "video demo"** (cấm theo OD-08A/§16); đọc metadata từ `publishedRevision`; kiểm tra `EnrollmentGrant (revoked_at IS NULL)` để quyết định CTA; trả 404 với khóa draft/unpublished/blocked. |
| 6 | 12 | `Sp6wghMqw4vLx1puTMtJ` | `FR-13: Xem curriculum (section/lesson + thời lượng)` | `Needs Update` | Mục tiêu | **Gỡ nhãn Preview / Học thử & phát video xem trước** (cấm theo OD-08A); thay model giả `Module & Lesson` bằng đọc `CourseRevision.content_snapshot` qua `CatalogService (dự kiến)`. |
| 7 | 14 | `EJD7fBB0j8prs6-dTOri` | `FR-14: Xem thông tin giảng viên` | `Needs Update` | Mục tiêu | **Gỡ liên kết mạng xã hội** (LinkedIn/Website/YouTube, OD-10/§16); thay `Instructor` bằng `User (role='instructor', status='active')`, không lộ email/phone/ngân hàng; tổng hợp rating từ `Review(published)` & học viên từ active `EnrollmentGrant`. |
| 8 | 16 | `H-xU7JLAmCLcryPjjagY` | `FR-37: Danh sách khóa học của giảng viên` | `Needs Update` | Mục tiêu (Route placeholder có sẵn) | Sửa gộp sai trạng thái `Pending` vào `courses.status`; tách bạch `courses.status` (`draft/published/unpublished`), `blocked_at`, `latestSubmission.status`; thêm `EnsureCourseInstructor`, `ListInstructorCoursesRequest (dự kiến)`, `CoursePolicy::viewAny (dự kiến)`, `InstructorCourseListService (dự kiến)`; đếm học viên theo active `EnrollmentGrant`. |
| 9 | 18 | `CNhLbsTPgHlYNczR3qs5` | `FR-38: Tạo khóa học mới` | `Needs Update` | **Đã triển khai** | Đồng bộ 100% theo code thật: `EnsureCourseInstructor` → `SaveCourseDraftRequest` → `Instructor\CourseController::create/store` → `CoursePolicy::create` → `CourseBasicService::save` → `CourseThumbnailStorage` (ngoài TX) → `DB::transaction` (`lockForUpdate`, `sharedLock`, `AuditLog` `course.price_initialized`, dọn file mồ côi khi rollback). |
| 10 | 20 | `2hvpiZggUdMWqEzc3A3T` | `FR-39: Chỉnh sửa khóa học` | `Needs Update` | **Đã triển khai một phần** | Đồng bộ theo `CourseController::edit/update`, `CoursePolicy::update` (404 sai chủ, 403 ngoài phạm vi draft chưa revision), `SaveCourseDraftRequest`, `CourseBasicService::save`, optimistic lock `content_version` (HTTP 409), `AuditLog` `course.price_updated`; ghi chú rõ phạm vi mở rộng MVP §7 cho sửa sau publish. |
| 11 | 22 | `7hIEVwDzRHMQgqmnjiTU` | `FR-40: Xóa khóa học` | `Needs Update` | Mục tiêu | Gỡ `is_deleted = true` & "giải phóng tài nguyên"; chuẩn hóa Laravel `SoftDeletes` (`deleted_at`), bảo toàn lịch sử theo OD-13/TD-07 (chặn khi có Enrollment/Order/published/pending submission), thêm `CoursePolicy::delete (dự kiến)`, `CourseLifecycleService (dự kiến)` & `AuditLog`. |
| 12 | 24 | `WF3pVIzgXMlDsBZEPo84` | `FR-41: Upload thumbnail` | `Needs Update` | **Đã triển khai** | Thay hoàn toàn `Media Service` + S3 Presigned PUT + 5MB + CDN bằng luồng thực tế: multipart qua `SaveCourseDraftRequest` (`<= 512KB`, jpg/png/webp) → `CourseBasicService` → `CourseThumbnailStorage::store()` (disk `local`/S3 cấu hình, ngoài TX) + `discardUnreferencedUpload()` khi rollback + xem ảnh phân quyền qua `GET /instructor/courses/{course}/thumbnail` (`CourseThumbnailStorage::stream()`). |
| 13 | 26 | `9ZMriR1y-CHPPFjnbo8W` | `FR-42: Thiết lập giá bán` | `Needs Update` | **Đã triển khai** | **Gỡ `is_free`, USD và giá sàn 99.000 VND**; đồng bộ `SaveCourseDraftRequest` + `CourseBasicService` (chỉ VND nguyên đồng tối đa 17 chữ số bằng chuỗi, free `price=0, sale_price=NULL`, paid `0 < sale_price < price`, cấm giảm về 0, ghi `AuditLog`, không sửa `Order` cũ). |
| 14 | 28 | `NoJ-pzYcOYo95vC6Up6u` | `FR-44: Nhập mô tả/mục tiêu/yêu cầu đầu vào` | `Needs Update` | **Đã triển khai** | Xóa rác `[cite: 13]` & **gỡ ngưỡng giả "ít nhất 3 mục tiêu / >= 100 từ"** (§17); đồng bộ `SaveCourseDraftRequest` (nullable, TEXT <= 65535 byte) + `CourseBasicService` + `content_version` (409). |
| 15 | 30 | `zNPFQOUlMrk4eZzBvc_g` | `FR-43: Chọn category` | `Needs Update` | **Đã triển khai** | Xóa rác `[cite: 14]`, **gỡ trạng thái `category Active` và cột giả `subCategoryId`** (MVP §6); đồng bộ `CourseController::form()` + `SaveCourseDraftRequest` (`exists:categories,id`) + `Category::sharedLock()` trong `CourseBasicService`. |
| 16 | 32 | `ZuhoeZXt1FJYnPTxI3J_` | `FR-45: Tạo section` | `Needs Update` | Mục tiêu | Xóa `[cite: 15]`; chuẩn hóa Livewire `CurriculumBuilderComponent (dự kiến)` → `CoursePolicy::manageCurriculum (dự kiến)` → `CurriculumService (dự kiến)` → `DB::transaction` khóa `Course`, `uq_sections_1`, tăng `content_version`. |
| 17 | 34 | `4k5DMPBLZhnpwy7P5RFL` | `FR-49: Tạo lesson` | `Needs Update` | Mục tiêu | Xóa `[cite: 16]`, **gỡ loại "Bài tập" & trạng thái `Draft` trên lesson** (DB `ck_lessons_1`: chỉ `media_type IN ('video','text')`, composite FK `(section_id, course_id)`). |
| 18 | 36 | `5QosbZcVhE4ZV6SOJ0N-` | `FR-47: Xóa section` | `Needs Update` | Mục tiêu | **Thay Cascade Delete / xóa vật lý bằng ARCHIVE (`archived_at`)** theo OD-13/TD-07 trên `Section`, `Lesson`, `LessonAsset`; bảo toàn lịch sử `CourseRevision`, `LessonProgress` & tệp storage; ghi `AuditLog`. |
| 19 | 38 | `vrCUuso2C80pats3_Hbj` | `FR-48: Sắp xếp section (kéo-thả)` | `Needs Update` | Mục tiêu | **Gỡ "đồng bộ ngay với giao diện học viên"** (vi phạm OD-07A); dùng Livewire + `CurriculumService (dự kiến)` + cập nhật 2 pha tránh đụng `uq_sections_1` trong `DB::transaction` + tăng `content_version`. |
| 20 | 40 | `dx7zlwduj7v8UDuypZXY` | `FR-46: Chỉnh sửa section` | `Needs Update` | Mục tiêu | Bổ sung Livewire `CurriculumBuilderComponent (dự kiến)`, `CoursePolicy`, `CurriculumService (dự kiến)`, khóa `Course`, `content_version` (409) & xử lý lỗi 404. |
| 21 | 42 | `NBMpvIF90lbsluMGpozy` | `FR-50: Chỉnh sửa lesson` | `Needs Update` | Mục tiêu | **Gỡ cờ `is_preview`** (OD-08A); bổ sung phân nhánh **TD-08** (sửa nhỏ giữ `lesson.id` & `LessonProgress`; thay bản chất thì archive bài cũ & tạo `Lesson` ID mới + `AuditLog`). |
| 22 | 44 | `GOXh17qI_tH2E2PbBFC7` | `FR-52: Sắp xếp lesson (kéo-thả)` | `Needs Update` | Mục tiêu | Bổ sung Livewire + `CoursePolicy` + `CurriculumService (dự kiến)` + xác minh composite FK `fk_lessons_3(section_id, course_id)` không di chuyển nhầm khóa + cập nhật 2 pha `uq_lessons_1` + rollback hoàn nguyên UI. |
| 23 | 46 | `89jcBmEk04FupY1BiOD1` | `FR-51: Xóa lesson` | `Needs Update` | Mục tiêu | **Thay xóa bản ghi / `is_deleted` & xóa tài nguyên bằng ARCHIVE (`archived_at`)** theo OD-13/TD-07; giữ nguyên `LessonProgress` & object storage của các revision lịch sử; ghi `AuditLog`. |
| 24 | 48 | `tn-C-HO1fVFwBN8RGLvB` | `FR-53~56: Biên soạn nội dung bài học` *(đổi từ `Page-48`)* | `Needs Update` | Mục tiêu | Đặt tên tab rõ nghĩa; gỡ `videoUrl`/`pdfUrl` trên bảng `lessons` và auto-save 60s; liên kết `ref` tới `FR-53`, `FR-54`, `FR-55`, `FR-56` qua `LessonAsset` & `CurriculumService (dự kiến)`. |
| 25 | 50 | `3H5l81ZCHiiiXr18Ic6d` | `FR-53: Upload video bài giảng` | `Needs Update` | Mục tiêu | **Loại bỏ hoàn toàn `Transcoding Service` & HLS Streaming** (OD-08A/§16); lưu private object vào `LessonAsset` (`kind='video'`, `storage_disk`, `object_key`, `object_version`, `sha256`) ngoài DB transaction; archive asset cũ, không ghi đè file revision lịch sử. |
| 26 | 52 | `DTMtp7KNJRpRR-EOHLeM` | `FR-54: Upload PDF đính kèm` | `Needs Update` | Mục tiêu | **Thay model giả `Lesson Attachment` bằng `LessonAsset` (`kind='document'`)**; **gỡ quy tắc "bài học mở Preview"** (OD-08A); upload ngoài TX + rollback cleanup. |
| 27 | 54 | `GXfLk2Qc0mangvsImXVi` | `FR-56: Thiết lập thời lượng lesson` | `Needs Update` | Mục tiêu | Gỡ ghi `total_duration` vào bảng `courses`/`sections` (không tồn tại cột này; thời lượng tổng được suy diễn) và gỡ ngưỡng giả "tối thiểu 1 phút cho text"; dùng `CurriculumService (dự kiến)` + `lessons.duration` (int unsigned giây). |
| 28 | 56 | `-YYyzHEYU6ZmqO2oHZUx` | `FR-55: Nhập nội dung văn bản lesson` | `Needs Update` | Mục tiêu | Gỡ cột giả `subTitle`; chuyển HTML Sanitization thành bước trong `CurriculumService (dự kiến)`; lưu vào `lessons.content` trong `DB::transaction` kèm `content_version++`. |
| 29 | 58 | `ywmT3-74eKu2gOY1Dn06` | `FR-60: Unpublish khóa học` | `Needs Update` | Mục tiêu | **Loại bỏ `Search Index Service` và cột giả `is_published = false`**; chuyển `courses.status = 'unpublished'` (giữ `published_revision_id` & mọi `EnrollmentGrant`), ghi `AuditLog` trong `DB::transaction`. |
| 30 | 60 | `1a75fI4xxBh7VwQs5tnA` | `FR-58: Submit chờ duyệt` | `Needs Update` | Mục tiêu (`SQ-MVP-03`) | **Gỡ `courses.status = 'Pending'`** & ngưỡng preflight tự suy đoán ("5 bài, 30 phút" — §17); đồng bộ `SQ-MVP-03`: `CoursePublicationService (dự kiến)` tạo immutable `CourseRevision` (`content_snapshot`, `snapshot_hash`) + `CourseSubmission (status='pending')` + `AuditLog`; không withdrawal; giữ nguyên `published_revision_id` cũ. |
| 31 | 62 | `mB3WkgYzkgWxpZoIUwti` | `FR-57: Lưu Draft` | `Needs Update` | **Đã triển khai** | **Gỡ auto-save 60s / LocalStorage / cho phép thiếu trường bắt buộc**; đồng bộ code thật `CourseController::store/update` → `SaveCourseDraftRequest` → `CourseBasicService::save` (optimistic lock `content_version` 409, không tạo `CourseRevision`). |
| 32 | 64 | `JSTuzx5VL8ptiT0fabGG` | `FR-59: Publish khóa học` | `Needs Update` | Mục tiêu (`SQ-MVP-03`) | **Loại bỏ `Search Index Service` (Elasticsearch), `is_published=true`, `status='active'` và `courses.status='Rejected'`**; đồng bộ `SQ-MVP-03`: Approve cập nhật `CourseSubmission='approved'` + `courses.published_revision_id` + `status='published'` + `AuditLog`; Reject cập nhật `CourseSubmission='rejected'` + `reason` bắt buộc + **giữ nguyên bản public cũ** + `AuditLog`. |
| 33 | 66 | `ZGWOyqA1pJs7_0Cztwiz` | `FR-24: Truy cập khóa học đã mua` | `Needs Update` | Mục tiêu (`SQ-MVP-06`) | Đổi Actor sang `Người có quyền học (bất kể role)` (OD-11A); gỡ `Enrollment.status='active'`; kiểm User active + `EnrollmentGrant (revoked_at IS NULL)` + `course.blocked_at IS NULL` (khóa `unpublished` vẫn học được); đọc từ `published_revision_id` & ghi `enrollments.started_at`. |
| 34 | 68 | `3SIiUIsrwdlsafF0Xxep` | `FR-25: Phát video bài học (streaming từ S3)` | `Needs Update` | Mục tiêu (`SQ-MVP-06`) | **Loại bỏ hoàn toàn `Cloudfront/CDN`, `HLS (.m3u8/.ts)`, đổi độ phân giải, giới hạn 1 thiết bị & kích hoạt hoàn thành ở 80% video** (OD-08A, §4, §11); kiểm `EnrollmentPolicy` + membership trong `CourseRevision` → Private Signed URL cho `(object_key, object_version)`; heartbeat chỉ cập nhật `last_position_seconds`/`last_accessed_at` & từ chối stale revision. |
| 35 | 70 | `-1iW9EYswoMDNRc0AKsA` | `FR-26: Xem nội dung/mô tả chi tiết bài học` | `Needs Update` | Mục tiêu | Bổ sung `Auth & ActiveUser Middleware`, `EnrollmentPolicy::learn (dự kiến)`, `LearningService (dự kiến)`; đọc từ `CourseRevision.content_snapshot` thay vì draft `Lesson`. |
| 36 | 72 | `aqi77TIJP4pIZ4ED7pJk` | `FR-27: Download PDF đính kèm` | `Needs Update` | Mục tiêu | Thay `Lesson Attachment` bằng `LessonAsset (kind='document')`; gỡ hardcode `60 giây` (§17: TTL theo cấu hình được duyệt); bổ sung kiểm `EnrollmentGrant`, `course.blocked_at`, membership trong `CourseRevision` & `(object_key, object_version)`. |
| 37 | 74 | `Z3_ihlxWPhU3m0hvRfIN` | `FR-28: Đánh dấu bài học hoàn thành` | `Needs Update` | Mục tiêu (`SQ-MVP-06`) | **Loại bỏ hoàn toàn tự hoàn thành 90% video, cột giả `course_progress` trên enrollment & `Certificate Service`** (OD-12A, §4, §11); chuẩn hóa Livewire `LessonProgressComponent (dự kiến)` → `LearningService (dự kiến)`: chỉ `completion_method='manual'`, từ chối stale revision (409), giữ `completed_at` ban đầu, tính % suy diễn & ghi `AuditLog`. |
| 38 | 76 | `qIGmPPKSJ596gXgXVg30` | `FR-31: Xem My Courses` | `Needs Update` | Mục tiêu | **Sửa lọc sai `Payment Status = 'Paid'`** sang lọc `EnrollmentGrant (revoked_at IS NULL)` bao gồm cả `source='free'` và `source='paid'`; đọc metadata từ `publishedRevision`; tính % suy diễn (xử lý 0 bài không chia 0). |
| 39 | 78 | `Wq19ex7ZuePuYoCZHgKS` | `FR-32: Xem tiến độ chi tiết từng khóa học` | `Needs Update` | Mục tiêu | **Loại bỏ hoàn toàn `Certificate` & tải chứng chỉ tốt nghiệp** (OD-12A/§16); đọc tập bài từ `CourseRevision.content_snapshot` thay vì draft `Section & Lesson`; đối chiếu `LessonProgress` (`is_completed`, `completed_at`, `completion_method`, `last_position_seconds`), tính % tổng & từng section suy diễn. |

---

## 4. Danh sách sơ đồ được giữ nguyên (39 Activity Diagrams)

Toàn bộ **39 Activity Diagrams** trong file gốc `sq+ac.drawio` (Page 02, 04, 05, 07, 09, 11, 13, 15, 17, 19, 21, 23, 25, 27, 29, 31, 33, 35, 37, 39, 41, 43, 45, 47, 49, 51, 53, 55, 57, 59, 61, 63, 65, 67, 69, 71, 73, 75, 77) đã được **bảo toàn nguyên vẹn 100%** về cấu trúc, ID, nhãn và hình học (đã xác minh khớp 39/39 hash chuẩn hóa so với bản sao lưu gốc).

> **Lưu ý cho đợt rà soát kế tiếp:** Một số Activity Diagram cũ (ví dụ `Page-67` phát video, `Page-73` đánh dấu hoàn thành 90%) vẫn còn chứa mô tả nghiệp vụ cũ; do phạm vi nhiệm vụ lần này chỉ định rà soát và tái cấu trúc **Sequence Diagram**, 39 Activity Diagram được bảo toàn nguyên trạng theo nguyên tắc *"không làm mất các page hoặc sơ đồ vẫn còn giá trị"*.

---

## 5. Danh sách thành phần / luồng đã loại bỏ hoặc thay thế và lý do

Không xóa bất kỳ trang Sequence Diagram nào của file gốc (toàn bộ 39 trang đều tương ứng chức năng thật trong MVP và được giữ nguyên ID, chỉ đổi tên tab `Page-48` thành `FR-53~56: Biên soạn nội dung bài học`). Các **thành phần kiến trúc và luồng nghiệp vụ lỗi thời/vi phạm** sau đây đã bị loại bỏ hoặc thay thế:

| Thành phần / Luồng cũ | Hành động | Căn cứ nghiệp vụ / Kiến trúc |
| --- | --- | --- |
| `Transcoding Service`, HLS (`.m3u8`, `.ts`), `Cloudfront / CDN`, chọn 720p/1080p | **Loại bỏ** | OD-08A & MVP §8, §16: không HLS, không transcoding; phát video private trực tiếp qua Signed URL / Storage cho đúng `object_key`/`object_version`. |
| `Certificate Service`, `Certificate`, tải chứng chỉ 100% | **Loại bỏ** | OD-12A & MVP §11, §16: không cấp chứng chỉ trong MVP. |
| `Search Index Service`, Elasticsearch | **Loại bỏ** | Kiến trúc thực tế dùng MySQL 8.4 trực tiếp; không có Elasticsearch trong `docker-compose.yml` hay `composer.json`. |
| Cờ `is_preview`, "Học thử", "Video demo" | **Loại bỏ** | OD-08A & MVP §8, §16: không có video preview / học thử. |
| Tự hoàn thành bài học ở 80% / 90% video, cột `course_progress` | **Loại bỏ** | MVP §4 & §11 (`ck_lesson_progress_1`): chỉ `completion_method = 'manual'`; tỷ lệ `%` hoàn toàn suy diễn theo revision hiện hành. |
| Dynamic Banner, Ranking bán chạy động, mạng xã hội Giảng viên | **Loại bỏ** | OD-10A & MVP §6, §16: không banner động, không ranking/social; `users` không có cột mạng xã hội. |
| `courses.status = 'Pending' / 'Rejected' / 'active'`, cột `is_published`, `is_deleted` | **Thay thế** | `ck_courses_status` chỉ có `draft/published/unpublished`; duyệt nằm trên `CourseSubmission` (`pending/approved/rejected`); xóa mềm dùng `deleted_at`; lưu trữ curriculum dùng `archived_at`. |
| Cascade Delete vật lý cho `Section` / `Lesson` | **Thay thế bằng Archive (`archived_at`)** | OD-13A / TD-07: toàn bộ FK lịch sử là `ON DELETE RESTRICT`; không phá hủy `CourseRevision` hay `LessonProgress`. |
| `Media Service`, `Lesson Attachment`, `Module & Lesson`, `Instructor` (entity riêng) | **Thay thế bằng class thật** | Thay bằng `CourseThumbnailStorage` (đã triển khai), `LessonAssetService (dự kiến)`, `LessonAsset`, `Section`, `Lesson`, `User`. |
| Giá USD, giá sàn 99.000 VND, cột `is_free`, trạng thái `category Active`, `subCategoryId`, ngưỡng "3 mục tiêu / 100 từ", TTL 60 phút, ký tự rác `[cite: N]` | **Loại bỏ / Sửa chuẩn** | MVP §4, §6, §17 & `SaveCourseDraftRequest`: chỉ VND nguyên đồng, `categories` không có trạng thái Active, `Order` TTL = 30 phút. |

---

## 6. Danh sách sơ đồ bổ sung (7 Sequence Diagrams mới)

Để file `sq+ac.drawio` bao phủ đầy đủ **8 phân hệ MVP** và 10 quy tắc nghiệp vụ bất biến đã phê duyệt, 7 Sequence Diagram mới đã được bổ sung ở cuối file (Trang 79–85):

| Trang | Diagram ID | Tên tab | Trạng thái Code | Nghiệp vụ & Kiến trúc thể hiện |
|---:|---|---|---|---|
| 79 | `SQ_NEW_AUTH_01_SESSION` | `AUTH-01: Đăng nhập & Đăng xuất (Web Session)` | **Đã triển khai** | `routes/web.php` → `throttle:login` → `LoginRequest` (trim/lowercase email, chặn role/status injection) → `Auth\SessionController` → `Auth::guard('web')` (`status='active'`) → `User` → `MySQL 8.4`; regenerate/invalidate session (OD-09A). |
| 80 | `SQ_NEW_ENROLL_01_FREE` | `ENROLL-01: Đăng ký khóa học miễn phí (Free Grant)` | Mục tiêu (`SQ-MVP-02`) | Kiểm giá `0 VND` (`sale_price IS NULL`), tạo `Enrollment` + `EnrollmentGrant (source='free', payment_id=NULL)` + `AuditLog` trong 1 transaction; không tạo Order 0đ / Payment giả / Allocation; không tự restore grant đã revoke. |
| 81 | `SQ_NEW_PAY_01_MOMO` | `PAY-01: Checkout, Thanh toán MoMo & Đối soát (OD-04B)` | Mục tiêu (`SQ-MVP-01`) | 1 Order = 1 Course, cấm tự mua khóa mình (`ck_orders_10`), TTL **30 phút**; gọi MoMo ngoài TX; inbox `PaymentNotification` chống lặp; xác minh chữ ký/merchant/env/amount; đúng hạn → winning settled payment + Grant + `REV-01`; **success muộn sau hạn bắt buộc Admin đối soát thủ công (`OD-04B`)**; không có chức năng refund request. |
| 82 | `SQ_NEW_ACCESS_01_GRANT` | `ACCESS-01: Thu hồi & Khôi phục quyền học (OD-01A)` | Mục tiêu (`SQ-MVP-02`) | Admin revoke trên `EnrollmentGrant` (`revoked_at/by/revocation_reason`) + `AuditLog` (giữ `LessonProgress`); Admin restore **cùng Grant ID** (giữ nguyên `source`, `payment_id`, `granted_at`, progress) + `AuditLog`. |
| 83 | `SQ_NEW_REV_01_SPLIT` | `REV-01: Phân chia doanh thu 70/30 & Xác nhận phí (OD-03A)` | Mục tiêu (`SQ-MVP-04`) | Ghi nhận `RevenueAllocation` bất biến từ winning settled payment theo `RevenuePolicy` toàn cục (Instructor 70% half-up nguyên đồng, Platform remainder, `eligible_at = verified_at + 7 ngày`); Admin xác nhận phí cổng (kể cả 0đ) bằng `FinancialAdjustment` append-only (`kind='gateway_fee_confirmation'`), phân biệt `NULL` unknown với 0. |
| 84 | `SQ_NEW_PAYOUT_01_MANUAL` | `PAYOUT-01: Chi trả Giảng viên thủ công (OD-05A/06A)` | Mục tiêu (`SQ-MVP-05`) | Một Admin duy nhất (`confirmed_by = created_by`): khóa Instructor mutex, tính số dư đủ hạn 7 ngày $A = \max(0, \min(N-R, T))$, tạo `Payout` + mã hóa `destination_snapshot` + `PayoutItem` (cho phép partial) → duyệt (`processing`) → chuyển khoản ngân hàng ngoài hệ thống → xác nhận (`succeeded` / `unknown` giữ reservation / `failed` / `cancelled` giữ `PayoutItem` và nhả reservation theo state) + `AuditLog`. |
| 85 | `SQ_NEW_REVIEW_01_MOD` | `REVIEW-01: Đánh giá khóa học & Kiểm duyệt vi phạm` | Mục tiêu (MVP §12) | Học viên (free/paid) có `started_at != NULL` & active `EnrollmentGrant` tạo/sửa đúng 1 `Review` (1–5 sao) mỗi `Enrollment` (owner sửa không tự gỡ `hidden`); báo cáo vi phạm qua `ReviewReport`; Admin kiểm duyệt + `AuditLog`. |

---

## 7. Những thay đổi về kiến trúc MVC + Service Layer

Toàn bộ 46 Sequence Diagrams đã được tái cấu trúc thống nhất theo kiến trúc thực tế của Laravel 12 trong Learnova:

1. **Tách rõ ranh giới các tầng xử lý (đồng bộ BCE/MVC):**
   - **Entry Point truyền thống (HTTP Form / Redirect / Stream / Webhook):** `Actor → Browser/View → Route/Middleware → FormRequest → Controller → Policy → Service → Eloquent Model (Entity)` (và `Storage` / `External` khi có tích hợp ngoài). Không tách riêng cột lifeline `MySQL 8.4` dư thừa; toàn bộ thao tác transaction/truy vấn dữ liệu trỏ trực tiếp vào Entity Eloquent Model theo chuẩn BCE/MVC.
   - **Entry Point tương tác (Live Search, Filter, Curriculum Builder kéo-thả/inline edit, Đánh dấu hoàn thành):** `Actor → Browser → Livewire Component (validation tích hợp) → Policy → Service → Eloquent Model (Entity)`. Không ép mọi luồng phải đi qua Controller; không nhân bản business logic giữa Controller và Livewire Component.
2. **Đặt đúng trách nhiệm Service Layer:**
   - Toàn bộ nghiệp vụ nhiều bước, khóa đồng thời (`lockForUpdate`, `sharedLock`, instructor mutex), kiểm tra optimistic lock (`content_version` → HTTP 409), điều phối `DB::transaction` / rollback, ghi `AuditLog` nguyên tử và dọn tệp mồ côi khi lỗi đều thuộc tầng Service (`CourseBasicService`, `CourseThumbnailStorage` đã triển khai; và các Service `(dự kiến)` như `CatalogService`, `InstructorCourseListService`, `CurriculumService`, `LessonAssetService`, `CoursePublicationService`, `LearningService`, `AccessService`, `OrderService`, `PaymentService`, `RevenueService`, `PayoutService`, `ReviewService`).
   - Toàn bộ I/O bên ngoài (ghi `CourseThumbnailStorage`, `Private Object Storage`, gọi MoMo, chuyển khoản ngân hàng) được tách **ngoài `DB::transaction`** để tránh retry nhân đôi side effect.
3. **Không đưa các tầng kiến trúc không tồn tại:** Không dùng Repository Pattern, REST API Controller, Sanctum Token, DTO layer tách biệt, Event Bus hay Microservices.
4. **Chuẩn hóa UML 2.x (đen trắng + ký hiệu BCE nguyên bản):** Toàn bộ 46 sơ đồ giữ đúng phong cách đen trắng thuần túy (`#FFFFFF` / `#181818` / `#000000`), không dùng stereotype `«...»`, không cột `MySQL 8.4` dư thừa, không viết câu SQL thuần trên mũi tên, và dùng đúng 4 ký hiệu UML Robustness/BCE như sơ đồ gốc: **Actor** (`umlActor`), **Boundary** (`umlBoundary` cho View/Browser/Livewire/Route), **Control** (`umlControl` cho Middleware/FormRequest/Controller/Policy/Service), **Entity** (`umlEntity` cho Eloquent Model/Storage/External); đầy đủ activation bars, mũi tên đồng bộ (`->`), trả về (`-->`), bất đồng bộ (`->>`), lỗi (`--x`), và các Combined Fragments (`alt`, `opt`, `loop`, `ref`).

---

## 8. Những điểm khác biệt giữa nghiệp vụ được phê duyệt và implementation hiện tại

| Hạng mục | Nghiệp vụ đã phê duyệt (`NGHIEP_VU_LEARNOVA_MVP.md` / Stack Spec) | Implementation thực tế trong repo (27/11/2026) | Cách thể hiện trong Sequence Diagram |
| --- | --- | --- | --- |
| **Authentication** | Laravel Fortify + web session (đăng ký, đăng nhập, đăng xuất, đổi/quên mật khẩu) | Chưa cài `laravel/fortify`; đã triển khai `Auth\SessionController` + `LoginRequest` + `throttle:login` cho đăng nhập/đăng xuất | `AUTH-01` vẽ chính xác `SessionController` + `LoginRequest` đã triển khai và ghi chú rõ Fortify là hướng mở rộng. |
| **Course Edit (`FR-39`)** | Giảng viên sửa draft khóa học kể cả sau khi publish (không ghi đè `published_revision_id`, phải submit revision mới để Admin duyệt) | `CoursePolicy::update()` hiện giới hạn phạm vi **Course Basic**: chỉ cho sửa khi `status='draft'`, `published_revision_id === null` và `!revisions()->exists()` | `FR-39` vẽ đúng điều kiện `CoursePolicy::update()` hiện hành (`[Đã triển khai một phần]`) và ghi chú phạm vi mở rộng MVP §7. |
| **Instructor Course List (`FR-37`)** | Danh sách khóa học đầy đủ của giảng viên có lọc/tìm/thống kê | `GET /instructor/courses` đang trỏ `PlaceholderSectionController`; thiết kế chi tiết nằm ở `docs/implementation/instructor-course-list-guide.md` | `FR-37` đánh dấu `[Luồng mục tiêu]` theo đúng guide, dùng `EnsureCourseInstructor` (đã triển khai) + các lớp `(dự kiến)`. |
| **Thumbnail Storage (`FR-41`)** | Storage riêng tư (local hoặc S3) + kiểm soát quyền truy cập | Đã triển khai `CourseThumbnailStorage` với disk mặc định `local` (có thể chuyển `s3` qua `league/flysystem-aws-s3-v3`), `max:512KB`, stream qua route `instructor.courses.thumbnail` | `FR-41` vẽ đúng implementation `CourseThumbnailStorage` (`local/S3`, `<= 512KB`, `stream()`). |
| **6 phân hệ còn lại** (Catalog, Curriculum, Publishing, Enrollment/Payment, Learning, Revenue/Payout, Review) | Đã chốt đầy đủ trong OD-01–13 và đã có 22 Eloquent Models + 27 Migrations | Chưa triển khai Controllers, Livewire Components, FormRequests, Policies, Services | Sử dụng đúng tên 22 Eloquent Models thực tế; đánh dấu rõ `[Luồng mục tiêu — Chưa triển khai]` và `(dự kiến)` trên mọi lớp chưa có trong `app/`. |

---

## 9. Các vấn đề chưa thể xác minh

1. **Mở hiển thị trực quan bằng ứng dụng desktop draw.io:** Môi trường Linux hiện tại không cài sẵn binary CLI `drawio` (`which drawio` không có kết quả), nên chưa thể xuất ảnh PNG/PDF tự động từ desktop draw.io. File đã được xác minh hợp lệ bằng `xmllint --noout` và bộ kiểm tra cấu trúc XML/JSON/hình học; khuyến nghị người dùng mở trực tiếp `/home/tungnguyen/Documents/hk1-Nam4/chuyen_de_tong_hop/img/sq+ac.drawio` trên draw.io / diagrams.net để kiểm tra trực quan lần cuối.
2. **Các tham số nghiệp vụ còn `OPEN` theo MVP §17:** Thời hạn cụ thể của Signed URL (`thumbnail_url_ttl_seconds`, video/PDF signed URL TTL), tiêu chí định lượng preflight trước khi submit khóa học, giới hạn dung lượng tối đa video/PDF production, hợp đồng chữ ký/merchant thực tế với MoMo, giới hạn độ sâu cây danh mục và quy trình bàn giao khi Admin phụ trách payout không hoạt động đều chưa được chủ dự án chốt — các sơ đồ chủ động tham chiếu theo cấu hình/quy tắc được duyệt thay vì tự gán con số giả định.
3. **Runtime test suite / Live DB:** Không chạy `php artisan test` hay truy vấn MySQL trực tiếp vì nhiệm vụ này không thay đổi code ứng dụng hoặc database.

---

## 10. Kết quả kiểm tra file sau chỉnh sửa

Toàn bộ các kiểm tra tự động đã được thực thi trực tiếp trên file `/home/tungnguyen/Documents/hk1-Nam4/chuyen_de_tong_hop/img/sq+ac.drawio` (kích thước sau lưu: `1,840,297 bytes`):

| Kiểm tra | Công cụ / Phương pháp | Kết quả |
| --- | --- | --- |
| **XML Well-formedness (chuẩn libxml2)** | `xmllint --noout sq+ac.drawio` | **PASS** (exit code 0) |
| **Python ElementTree parse & Root structure** | `xml.etree.ElementTree.parse` | **PASS** (`<mxfile>`, 85 `<diagram>` pages: 46 SEQ + 39 ACT) |
| **Tính duy nhất của Diagram ID & Cell ID** | Quét toàn bộ 85 trang (`2,930` cells, `881` edges, `109` UML fragments trên 46 SEQ) | **PASS** (0 trùng ID, 0 orphan cell, mọi edge có đủ `sourcePoint` & `targetPoint`) |
| **Phong cách đen trắng, BCE & đồng bộ không cột `MySQL 8.4`** | Quét màu, stereotype `«...»`, icon, lifeline `MySQL 8.4` và câu SQL thuần trên 46 SEQ | **PASS** (100% đen trắng `#FFFFFF`/`#181818`/`#000000`, 0 stereotype, 0 lifeline `MySQL 8.4`, 0 mũi tên SQL thuần, đúng 4 ký hiệu `umlActor`/`umlBoundary`/`umlControl`/`umlEntity`) |
| **Bảo toàn 39 Activity Diagrams gốc** | So sánh SHA-256 XML chuẩn hóa với bản backup gốc | **PASS** (39 / 39 khớp 100%) |
| **Giữ nguyên ID của 39 Sequence Diagrams gốc** | Đối chiếu tập `diagram/@id` trước và sau | **PASS** (39 / 39 ID giữ nguyên) |
| **Đồng bộ `plantUmlData` JSON** | `json.loads()` + kiểm tra `@startuml` / `@enduml` trên 46 SEQ | **PASS** (46 / 46 hợp lệ) |
| **Kiểm tra hình học & chống chồng lấn header** | Kiểm tra `x >= 0, y >= 0, w > 0, h > 0` và khoảng cách ngang giữa mọi `_hdr_` | **PASS** (0 lỗi tọa độ, 0 chồng lấn header) |
| **Đối chiếu tên class đã triển khai với codebase** | `os.path.isfile()` cho 30 file class thật trong `app/` | **PASS** (30 / 30 tồn tại trong repository) |
| **Kiểm tra vi phạm nghiệp vụ cũ (Business Lint)** | Regex quét các khái niệm cấm (`HLS`, `Transcoding Service`, `Certificate Service`, `Search Index Service`, `is_preview`, `is_published`, `is_deleted`, `Lesson Attachment`, `99.000 VND`, `USD`, `60 phút`, tự hoàn thành 80%/90%, `[cite: N]`) | **PASS** (0 vi phạm) |
| **Không chỉnh sửa code ứng dụng / migration** | `git status --short` | **PASS** (chỉ bổ sung `docs/architecture/sequence-diagram-audit.md` trong repo và sửa trực tiếp `sq+ac.drawio`) |
