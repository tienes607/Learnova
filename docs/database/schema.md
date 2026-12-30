# Database Schema — Learnova

Tra theo tên bảng. Tài liệu tổng hợp [migrations](../../database/migrations) đến `2026_12_14_140845_configure_gateway_fees_on_revenue_policies`, gồm 32 bảng ngoài sổ lịch sử `migrations`. [Thiết kế MVP](FINAL_DATABASE_SCHEMA.md) và [SQL từ ERD](../../database/learnnova.sql) mô tả giai đoạn 24 bảng.
Tra [quan hệ](relationships.md) để biết khóa ngoại và hành vi xóa, hoặc [quy tắc dữ liệu](data-rules.md) để biết các ràng buộc và điều kiện nghiệp vụ.

## Danh sách bảng

| # | Bảng | Nội dung |
|---|---|---|
| 1 | [users](#1-users) | Tài khoản người dùng (học viên, giảng viên, admin) |
| 2 | [password_reset_tokens](#2-password_reset_tokens) | Token đặt lại mật khẩu |
| 3 | [sessions](#3-sessions) | Phiên đăng nhập của người dùng |
| 4 | [categories](#4-categories) | Danh mục khóa học (có thể lồng nhau) |
| 5 | [courses](#5-courses) | Khóa học |
| 6 | [sections](#6-sections) | Chương / phần trong khóa học |
| 7 | [lessons](#7-lessons) | Bài học trong từng chương |
| 8 | [lesson_assets](#8-lesson_assets) | File/tài nguyên đính kèm bài học |
| 9 | [course_submissions](#9-course_submissions) | Yêu cầu duyệt khóa học |
| 10 | [course_revisions](#10-course_revisions) | Phiên bản (snapshot) nội dung khóa học |
| 11 | [enrollments](#11-enrollments) | Ghi danh học viên vào khóa học |
| 12 | [enrollment_grants](#12-enrollment_grants) | Nguồn cấp quyền truy cập khóa học |
| 13 | [lesson_progress](#13-lesson_progress) | Tiến độ học bài học |
| 14 | [reviews](#14-reviews) | Đánh giá khóa học |
| 15 | [review_reports](#15-review_reports) | Báo cáo đánh giá vi phạm |
| 16 | [orders](#16-orders) | Đơn hàng mua khóa học |
| 17 | [payments](#17-payments) | Giao dịch thanh toán |
| 18 | [payment_notifications](#18-payment_notifications) | Thông báo từ cổng thanh toán và kết quả đối soát |
| 19 | [revenue_policies](#19-revenue_policies) | Chính sách phân chia doanh thu |
| 20 | [revenue_allocations](#20-revenue_allocations) | Phân bổ doanh thu theo từng giao dịch |
| 21 | [financial_adjustments](#21-financial_adjustments) | Điều chỉnh tài chính (hoàn tiền, hoàn phí) |
| 22 | [payouts](#22-payouts) | Thanh toán cho giảng viên |
| 23 | [payout_items](#23-payout_items) | Chi tiết từng khoản trong payout |
| 24 | [audit_logs](#24-audit_logs) | Nhật ký hành động toàn hệ thống |
| 25 | [cache](#25-cache) | Bộ nhớ đệm Laravel |
| 26 | [cache_locks](#26-cache_locks) | Khóa của bộ nhớ đệm |
| 27 | [notifications](#27-notifications) | Thông báo trong ứng dụng |
| 28 | [admin_alert_reads](#28-admin_alert_reads) | Cảnh báo quản trị đã đọc |
| 29 | [roles](#29-roles) | Vai trò |
| 30 | [permissions](#30-permissions) | Quyền |
| 31 | [role_permissions](#31-role_permissions) | Quyền của vai trò |
| 32 | [demo_wallets](#32-demo_wallets) | Ví thử nghiệm |

Dấu — ở cột mặc định nghĩa là cần cung cấp giá trị hoặc để cơ sở dữ liệu tự tăng khóa chính.

### 1. `users`

Tài khoản người dùng — dùng chung cho học viên, giảng viên và admin.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `name` | VARCHAR(255) | Không | — | Họ tên |
| `email` | VARCHAR(255) | Không | — |  |
| `password` | VARCHAR(255) | Không | — | Hash mật khẩu |
| `avatar` | VARCHAR(1024) | Có | NULL | Đường dẫn ảnh đại diện |
| `phone` | VARCHAR(32) | Có | NULL | Số điện thoại |
| `bio` | TEXT | Có | NULL | Giới thiệu bản thân |
| `experience` | TEXT | Có | NULL | Kinh nghiệm (dành cho giảng viên) |
| `role` | VARCHAR(20) | Không | `student` | FK → `roles.code` |
| `status` | VARCHAR(20) | Không | `active` | Trạng thái tài khoản. |
| `payouts_blocked` | TINYINT(1) | Không | `0` | Chặn thanh toán (0 = không, 1 = có) |
| `payout_contact_email` | VARCHAR(255) | Có | NULL | Email liên hệ chi trả |
| `payout_account` | TEXT | Có | NULL | Tài khoản nhận tiền |
| `pending_payout_account` | TEXT | Có | NULL | Tài khoản chờ xác nhận |
| `remember_token` | VARCHAR(100) | Có | NULL | Laravel remember token |
| `email_verified_at` | DATETIME(6) | Có | NULL | Thời điểm xác thực email |
| `deleted_at` | DATETIME(6) | Có | NULL | Soft delete |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `email`

Nguồn migration — [create_user_table](../../database/migrations/2026_11_10_100450_create_user_table.php) · [add_payout_account_to_users_table](../../database/migrations/2026_12_08_064335_add_payout_account_to_users_table.php) · [create_role_permission_tables](../../database/migrations/2026_12_11_092125_create_role_permission_tables.php).

### 2. `password_reset_tokens`

Lưu token dùng để đặt lại mật khẩu.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `email` | VARCHAR(255) | Không | — | PK · Địa chỉ nhận yêu cầu đặt lại mật khẩu. |
| `token` | VARCHAR(255) | Không | — | Token đặt lại mật khẩu |
| `created_at` | DATETIME(6) | Có | NULL |  |

Nguồn migration — [create_password_reset_tokens_table](../../database/migrations/2026_11_17_120001_create_password_reset_tokens_table.php).

### 3. `sessions`

Quản lý phiên đăng nhập (Laravel session driver: database).

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | VARCHAR(255) | Không | — | PK |
| `user_id` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` |
| `ip_address` | VARCHAR(45) | Có | NULL |  |
| `user_agent` | TEXT | Có | NULL |  |
| `payload` | LONGTEXT | Không | — | Dữ liệu session đã serialize |
| `last_activity` | INT UNSIGNED | Không | — | Unix timestamp |

Nguồn migration — [create_sessions_table](../../database/migrations/2026_11_17_120002_create_sessions_table.php).

### 4. `categories`

Danh mục khóa học, hỗ trợ cây phân cấp (parent → child).

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |
| `parent_id` | BIGINT UNSIGNED | Có | NULL | FK → `categories.id` |
| `name` | VARCHAR(255) | Không | — |  |
| `slug` | VARCHAR(255) | Không | — | UNIQUE, dùng cho URL |
| `description` | TEXT | Có | NULL |  |

**Khóa duy nhất**  `slug`

Nguồn migration — [create_categories_table](../../database/migrations/2026_11_10_101439_create_categories_table.php) · [complete_categories_table](../../database/migrations/2026_11_15_074819_complete_categories_table.php).

### 5. `courses`

Bảng trung tâm chứa thông tin khóa học.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `instructor_id` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `category_id` | BIGINT UNSIGNED | Không | — | FK → `categories.id` |
| `title` | VARCHAR(255) | Không | — |  |
| `slug` | VARCHAR(255) | Không | — |  |
| `short_description` | TEXT | Có | NULL | Mô tả ngắn |
| `description` | LONGTEXT | Có | NULL | Mô tả đầy đủ |
| `objectives` | TEXT | Có | NULL | Mục tiêu khóa học |
| `prerequisites` | TEXT | Có | NULL | Yêu cầu đầu vào |
| `level` | VARCHAR(30) | Có | NULL | Cấp độ |
| `price` | DECIMAL(19,2) | Không | `0.00` | Giá niêm yết, số nguyên VND. |
| `sale_price` | DECIMAL(19,2) | Có | NULL | Giá ưu đãi nếu áp dụng. |
| `currency` | CHAR(3) | Không | `VND` | VND. |
| `thumbnail` | VARCHAR(1024) | Có | NULL | Đường dẫn ảnh bìa |
| `status` | VARCHAR(24) | Không | `draft` | Trạng thái |
| `content_version` | INT UNSIGNED | Không | `1` | Version nội dung hiện tại |
| `published_at` | DATETIME(6) | Có | NULL | Thời điểm xuất bản được ghi nhận. |
| `published_revision_id` | BIGINT UNSIGNED | Có | NULL |  |
| `blocked_at` | DATETIME(6) | Có | NULL | Thời điểm chặn khóa học. |
| `blocked_by` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` · Người thực hiện chặn. |
| `block_reason` | TEXT | Có | NULL | Lý do chặn. |
| `deleted_at` | DATETIME(6) | Có | NULL | Soft delete |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `slug`

**Khóa ngoại ghép**  `id, published_revision_id` → `course_revisions(course_id, id)`

Nguồn migration — [create_courses_table](../../database/migrations/2026_11_10_102000_create_courses_table.php) · [add_published_revision_fk_to_courses](../../database/migrations/2026_11_10_103601_add_published_revision_fk_to_courses.php) · [add_settlement_and_currency_constraints](../../database/migrations/2026_11_17_120021_add_settlement_and_currency_constraints.php).

### 6. `sections`

Chương/phần trong khóa học.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `course_id` | BIGINT UNSIGNED | Không | — | FK → `courses.id` |
| `title` | VARCHAR(255) | Không | — |  |
| `description` | TEXT | Có | NULL |  |
| `order_index` | INT UNSIGNED | Không | — | Thứ tự hiển thị |
| `archived_at` | DATETIME(6) | Có | NULL | Thời điểm lưu trữ (ẩn) |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `course_id, order_index` · `id, course_id`

Nguồn migration — [create_sections_table](../../database/migrations/2026_11_17_120003_create_sections_table.php).

### 7. `lessons`

Bài học trong một chương.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `section_id` | BIGINT UNSIGNED | Không | — | FK → `sections.id` |
| `course_id` | BIGINT UNSIGNED | Không | — | FK → `courses.id` |
| `title` | VARCHAR(255) | Không | — |  |
| `content` | LONGTEXT | Có | NULL | Nội dung văn bản/HTML |
| `media_type` | VARCHAR(24) | Không | — | Loại media |
| `duration` | INT UNSIGNED | Không | `0` | Thời lượng (giây) |
| `order_index` | INT UNSIGNED | Không | — | Thứ tự hiển thị |
| `archived_at` | DATETIME(6) | Có | NULL |  |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `section_id, order_index`

**Khóa ngoại ghép**  `section_id, course_id` → `sections(id, course_id)`

Nguồn migration — [create_lessons_table](../../database/migrations/2026_11_17_120004_create_lessons_table.php).

### 8. `lesson_assets`

File tài nguyên đính kèm bài học (video, PDF, file tải về…).

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `lesson_id` | BIGINT UNSIGNED | Không | — | FK → `lessons.id` |
| `kind` | VARCHAR(24) | Không | — | Video hoặc tài liệu. |
| `storage_disk` | VARCHAR(50) | Không | — | Tên disk (Laravel Filesystem) |
| `object_key` | VARCHAR(1024) | Không | — | Đường dẫn trong storage |
| `object_version` | VARCHAR(255) | Có | NULL | Phiên bản file (S3 versioning) |
| `original_name` | VARCHAR(255) | Không | — | Tên file gốc |
| `mime_type` | VARCHAR(100) | Không | — | MIME type |
| `size_bytes` | BIGINT UNSIGNED | Không | — | Kích thước file (byte) |
| `sha256` | CHAR(64) | Không | — | Checksum SHA-256 |
| `order_index` | INT UNSIGNED | Không | — | Thứ tự hiển thị |
| `archived_at` | DATETIME(6) | Có | NULL |  |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `lesson_id, order_index`

Nguồn migration — [create_lesson_assets_table](../../database/migrations/2026_11_17_120005_create_lesson_assets_table.php).

### 9. `course_submissions`

Yêu cầu duyệt/phê duyệt nội dung khóa học.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `course_id` | BIGINT UNSIGNED | Không | — | FK → `courses.id` |
| `revision_id` | BIGINT UNSIGNED | Không | — | FK → `course_revisions.id` |
| `submitted_by` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `status` | VARCHAR(24) | Không | `pending` | Trạng thái duyệt |
| `submitted_at` | DATETIME(6) | Không | — |  |
| `reviewed_by` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` |
| `reviewed_at` | DATETIME(6) | Có | NULL |  |
| `reason` | TEXT | Có | NULL | Lý do từ chối |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `revision_id`

**Khóa ngoại ghép**  `course_id, revision_id` → `course_revisions(course_id, id)`

Nguồn migration — [create_course_submissions_table](../../database/migrations/2026_11_17_120006_create_course_submissions_table.php).

### 10. `course_revisions`

Snapshot (bản chụp) nội dung khóa học tại một thời điểm, dùng cho versioning.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `course_id` | BIGINT UNSIGNED | Không | — | FK → `courses.id` |
| `version_no` | INT UNSIGNED | Không | — | Số thứ tự revision |
| `source_edit_version` | INT UNSIGNED | Không | — | content_version của course tại thời điểm snapshot |
| `title` | VARCHAR(255) | Không | — | Snapshot tiêu đề |
| `category_id` | BIGINT UNSIGNED | Không | — | FK → `categories.id` |
| `level` | VARCHAR(30) | Có | NULL | Snapshot cấp độ |
| `thumbnail` | VARCHAR(1024) | Có | NULL | Snapshot thumbnail |
| `content_snapshot` | JSON | Không | — | Toàn bộ nội dung dạng JSON |
| `snapshot_hash` | CHAR(64) | Không | — | SHA-256 hash để kiểm tra trùng |
| `created_by` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `created_at` | DATETIME(6) | Không | — | Không có updated_at |

**Khóa duy nhất**  `course_id, id` · `course_id, version_no`

Nguồn migration — [create_course_revisions_table](../../database/migrations/2026_11_10_103000_create_course_revisions_table.php).

### 11. `enrollments`

Ghi danh cho mỗi cặp học viên và khóa học. Quyền học và việc thu hồi được lưu ở bảng cấp quyền.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `user_id` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `course_id` | BIGINT UNSIGNED | Không | — | FK → `courses.id` |
| `enrolled_at` | DATETIME(6) | Không | — | Thời điểm ghi danh |
| `started_at` | DATETIME(6) | Có | NULL | Lần đầu truy cập khóa học |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `user_id, course_id`

Nguồn migration — [create_enrollments_table](../../database/migrations/2026_11_17_120010_create_enrollments_table.php).

### 12. `enrollment_grants`

Cấp quyền học theo nguồn mua có thanh toán hoặc khóa học miễn phí.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `enrollment_id` | BIGINT UNSIGNED | Không | — | FK → `enrollments.id` |
| `payment_id` | BIGINT UNSIGNED | Có | NULL | FK → `payments.id` |
| `source` | VARCHAR(24) | Không | — | Nguồn cấp |
| `source_key` | VARCHAR(100) | Không | — | Khóa định danh nguồn |
| `granted_at` | DATETIME(6) | Không | — |  |
| `granted_revision_id` | BIGINT UNSIGNED | Không | — | FK → `course_revisions.id` |
| `revoked_at` | DATETIME(6) | Có | NULL | Thời điểm thu hồi quyền học. |
| `revoked_by` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` · Người thu hồi quyền. |
| `revocation_reason` | TEXT | Có | NULL | Lý do thu hồi. |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `enrollment_id` · `payment_id` · `source, source_key`

Nguồn migration — [create_enrollment_grants_table](../../database/migrations/2026_11_17_120011_create_enrollment_grants_table.php).

### 13. `lesson_progress`

Theo dõi tiến độ học bài của học viên theo enrollment.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `enrollment_id` | BIGINT UNSIGNED | Không | — | FK → `enrollments.id` |
| `lesson_id` | BIGINT UNSIGNED | Không | — | FK → `lessons.id` |
| `is_completed` | TINYINT(1) | Không | `0` | 1 = đã hoàn thành |
| `completed_at` | DATETIME(6) | Có | NULL |  |
| `completion_method` | VARCHAR(24) | Có | NULL | Cách hoàn thành |
| `last_accessed_at` | DATETIME(6) | Có | NULL | Lần truy cập cuối |
| `last_position_seconds` | INT UNSIGNED | Không | `0` | Vị trí phát lại cuối, tính bằng giây. |
| `last_revision_id` | BIGINT UNSIGNED | Có | NULL | FK → `course_revisions.id` |
| `completed_revision_id` | BIGINT UNSIGNED | Có | NULL | FK → `course_revisions.id` |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `enrollment_id, lesson_id`

Nguồn migration — [create_lesson_progress_table](../../database/migrations/2026_11_17_120012_create_lesson_progress_table.php).

### 14. `reviews`

Đánh giá khóa học — mỗi enrollment chỉ có 1 review.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `enrollment_id` | BIGINT UNSIGNED | Không | — | FK → `enrollments.id` |
| `rating` | TINYINT UNSIGNED | Không | — | Điểm đánh giá |
| `comment` | TEXT | Có | NULL | Nhận xét |
| `status` | VARCHAR(24) | Không | `published` | Trạng thái |
| `deleted_at` | DATETIME(6) | Có | NULL | Soft delete |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `enrollment_id`

Nguồn migration — [create_reviews_table](../../database/migrations/2026_11_17_120013_create_reviews_table.php).

### 15. `review_reports`

Báo cáo đánh giá vi phạm từ người dùng.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `review_id` | BIGINT UNSIGNED | Không | — | FK → `reviews.id` |
| `user_id` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `reason` | TEXT | Không | — | Lý do báo cáo |
| `status` | VARCHAR(24) | Không | `pending` | Trạng thái xử lý |
| `resolved_by` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` |
| `resolved_at` | DATETIME(6) | Có | NULL |  |
| `resolution` | TEXT | Có | NULL | Kết quả xử lý |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

Nguồn migration — [create_review_reports_table](../../database/migrations/2026_11_17_120014_create_review_reports_table.php).

### 16. `orders`

Đơn hàng mua khóa học — giá snapshot tại thời điểm tạo đơn.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `user_id` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `course_id` | BIGINT UNSIGNED | Không | — | FK → `courses.id` |
| `instructor_id` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `order_number` | VARCHAR(50) | Không | — | UNIQUE, mã đơn hàng |
| `checkout_key` | VARCHAR(100) | Không | — | Khóa nhận diện yêu cầu tạo đơn trong phạm vi một người mua. |
| `course_title` | VARCHAR(255) | Không | — | **Snapshot** tiêu đề khóa học |
| `list_price` | DECIMAL(19,2) | Không | — | **Snapshot** giá niêm yết |
| `discount_amount` | DECIMAL(19,2) | Không | — | Số tiền giảm giá |
| `amount` | DECIMAL(19,2) | Không | — | Số tiền thực tế phải trả |
| `currency` | CHAR(3) | Không | `VND` | VND. |
| `status` | VARCHAR(24) | Không | `pending` | Trạng thái đơn |
| `expires_at` | DATETIME(6) | Không | — | Hết hạn đúng 60 phút sau created_at (FR-20/BR01). |
| `settled_payment_id` | BIGINT UNSIGNED | Có | NULL | Giao dịch đã chốt của chính đơn này. |
| `paid_at` | DATETIME(6) | Có | NULL | Thời điểm thanh toán thành công |
| `cancelled_at` | DATETIME(6) | Có | NULL |  |
| `expired_at` | DATETIME(6) | Có | NULL | Thời điểm ghi nhận đơn đã hết hạn. |
| `purchased_revision_id` | BIGINT UNSIGNED | Không | — | FK → `course_revisions.id` · Phiên bản thuộc khóa học được mua. |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `order_number` · `user_id, checkout_key` · `settled_payment_id`

**Khóa ngoại ghép**  `course_id, purchased_revision_id` → `course_revisions(course_id, id)` · `id, settled_payment_id` → `payments(order_id, id)`

Nguồn migration — [create_orders_table](../../database/migrations/2026_11_17_120007_create_orders_table.php) · [add_settlement_and_currency_constraints](../../database/migrations/2026_11_17_120021_add_settlement_and_currency_constraints.php) · [extend_order_payment_deadline_to_sixty_minutes](../../database/migrations/2026_12_01_050836_extend_order_payment_deadline_to_sixty_minutes.php).

### 17. `payments`

Giao dịch thanh toán qua cổng thanh toán (VNPAY…).

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `order_id` | BIGINT UNSIGNED | Không | — | FK → `orders.id` |
| `provider` | VARCHAR(24) | Không | `vnpay` | Giao dịch lịch sử giữ nguyên giá trị cổng đã xử lý. |
| `environment` | VARCHAR(24) | Không | — | `sandbox` hoặc `production` |
| `merchant_account` | VARCHAR(64) | Không | — | ID tài khoản merchant |
| `request_id` | VARCHAR(100) | Không | — | ID yêu cầu gửi đến provider |
| `provider_order_id` | VARCHAR(200) | Không | — | ID đơn hàng phía provider |
| `provider_transaction_id` | VARCHAR(100) | Có | NULL | Mã giao dịch phía provider |
| `amount` | DECIMAL(19,2) | Không | — |  |
| `currency` | CHAR(3) | Không | `VND` |  |
| `status` | VARCHAR(24) | Không | `pending` | Trạng thái |
| `result_code` | VARCHAR(30) | Có | NULL | Mã kết quả từ provider |
| `verified_at` | DATETIME(6) | Có | NULL | Thời điểm xác minh |
| `succeeded_at` | DATETIME(6) | Có | NULL | Thời điểm thành công |
| `provider_paid_at` | DATETIME(6) | Có | NULL | Thời điểm provider xác nhận trả |
| `verification_source` | VARCHAR(24) | Có | NULL | Nguồn xác minh theo CHECK của payments. |
| `reconciliation_status` | VARCHAR(24) | Không | `none` | Trạng thái đối soát |
| `next_reconcile_at` | DATETIME(6) | Có | NULL | Lần đối soát tiếp theo |
| `last_vnpay_check_at` | DATETIME(6) | Có | NULL | Lần tra cứu VNPAY gần nhất |
| `vnpay_check_issue` | VARCHAR(255) | Có | NULL | Lý do chưa xác minh được |
| `assigned_admin_id` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` · Người tiếp nhận đối soát |
| `reconciled_by` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` · Người hoàn tất đối soát. |
| `reconciled_at` | DATETIME(6) | Có | NULL | Thời điểm hoàn tất đối soát. |
| `reconciliation_outcome` | VARCHAR(40) | Có | NULL | Kết quả đối soát. |
| `reconciliation_reference` | VARCHAR(200) | Có | NULL | Tham chiếu đối soát. |
| `pay_url` | TEXT | Có | NULL | URL thanh toán |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `provider, environment, merchant_account, request_id` · `provider, environment, merchant_account, provider_order_id` · `provider, environment, merchant_account, provider_transaction_id` · `order_id, id`

Nguồn migration — [create_payments_table](../../database/migrations/2026_11_17_120008_create_payments_table.php) · [add_pay_url_to_payments_table](../../database/migrations/2026_12_01_065758_add_pay_url_to_payments_table.php) · [enable_vnpay_payments](../../database/migrations/2026_12_11_104926_enable_vnpay_payments.php) · [theo dõi đối soát](../../database/migrations/2026_12_30_053714_add_reconciliation_tracking_to_payments_and_payouts.php).

### 18. `payment_notifications`

IPN (Instant Payment Notification) / Webhook từ cổng thanh toán.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `payment_id` | BIGINT UNSIGNED | Có | NULL | FK → `payments.id` |
| `payout_id` | BIGINT UNSIGNED | Có | NULL | FK → `payouts.id` |
| `provider` | VARCHAR(24) | Không | — |  |
| `environment` | VARCHAR(24) | Không | — |  |
| `merchant_account` | VARCHAR(64) | Không | — |  |
| `delivery_key` | CHAR(64) | Không | — | Định danh lần gửi trong phạm vi cổng, môi trường và tài khoản merchant. |
| `source` | VARCHAR(24) | Không | — | ipn, query hoặc reconciliation. |
| `payload` | JSON | Không | — | Toàn bộ dữ liệu nhận từ provider |
| `payload_hash` | CHAR(64) | Không | — | SHA-256 hash payload |
| `verification_status` | VARCHAR(24) | Không | `received` | Trạng thái xác minh chữ ký |
| `processing_status` | VARCHAR(24) | Không | `pending` | Trạng thái xử lý |
| `received_at` | DATETIME(6) | Không | — |  |
| `processed_at` | DATETIME(6) | Có | NULL |  |
| `error_reason` | TEXT | Có | NULL | Lỗi nếu xử lý thất bại |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `provider, environment, merchant_account, delivery_key`

Nguồn migration — [create_payment_notifications_table](../../database/migrations/2026_11_17_120009_create_payment_notifications_table.php) · [enable_vnpay_sandbox_payouts](../../database/migrations/2026_12_11_144811_enable_vnpay_sandbox_payouts.php).

### 19. `revenue_policies`

Chính sách phân chia doanh thu giữa giảng viên và nền tảng.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `version` | INT UNSIGNED | Không | — | Số phiên bản nguyên dương. |
| `effective_from` | DATETIME(6) | Không | — | Ngày có hiệu lực |
| `effective_to` | DATETIME(6) | Có | NULL | Ngày hết hiệu lực (NULL = vẫn còn) |
| `instructor_rate` | DECIMAL(9,6) | Không | — | Tỉ lệ phần giảng viên (0–1) |
| `basis_rule` | VARCHAR(50) | Không | — | Quy tắc tính cơ sở |
| `fee_bearer` | VARCHAR(24) | Không | — | Bên chịu phí cổng thanh toán. |
| `fee_rule` | VARCHAR(50) | Không | — | Quy tắc tính phí |
| `gateway_fee_rate` | DECIMAL(9,6) | Không | 0 | Tỷ lệ phí cổng từ 0 đến 1 |
| `rounding_rule` | VARCHAR(50) | Không | — | Quy tắc làm tròn |
| `waiting_period_days` | INT UNSIGNED | Không | — | Số ngày chờ trước khi eligible payout |
| `eligibility_basis` | VARCHAR(24) | Không | — | Cơ sở xác định đủ điều kiện payout |
| `approved_by` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `approved_at` | DATETIME(6) | Không | — |  |
| `created_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `version`

Nguồn migration — [create_revenue_policies_table](../../database/migrations/2026_11_17_120015_create_revenue_policies_table.php) · [configure_gateway_fees_on_revenue_policies](../../database/migrations/2026_12_14_140845_configure_gateway_fees_on_revenue_policies.php).

### 20. `revenue_allocations`

Phân bổ doanh thu cho mỗi giao dịch thanh toán thành công.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `payment_id` | BIGINT UNSIGNED | Không | — | FK → `payments.id` |
| `instructor_id` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `policy_id` | BIGINT UNSIGNED | Không | — | FK → `revenue_policies.id` |
| `basis_amount` | DECIMAL(19,2) | Không | — | Số tiền cơ sở tính chia |
| `gateway_fee_amount` | DECIMAL(19,2) | Có | NULL | Phí cổng thanh toán |
| `fee_before_split` | DECIMAL(19,2) | Không | 0 | Phí trừ trước khi chia |
| `disputed_at` | DATETIME(6) | Có | NULL | Mốc giữ khoản phân bổ do tranh chấp |
| `instructor_rate` | DECIMAL(9,6) | Không | — | Snapshot tỉ lệ tại thời điểm tạo |
| `instructor_amount` | DECIMAL(19,2) | Không | — | Phần giảng viên nhận |
| `platform_amount` | DECIMAL(19,2) | Không | — | Phần nền tảng giữ |
| `rounding_delta` | DECIMAL(19,6) | Không | — | Phần giảng viên đã làm tròn trừ phần tính theo tỷ lệ. |
| `currency` | CHAR(3) | Không | `VND` |  |
| `recognized_at` | DATETIME(6) | Không | — | Thời điểm ghi nhận |
| `eligible_at` | DATETIME(6) | Không | — | Thời điểm đủ điều kiện payout |
| `created_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `payment_id`

Nguồn migration — [create_revenue_allocations_table](../../database/migrations/2026_11_17_120016_create_revenue_allocations_table.php) · [add_dispute_hold_to_revenue_allocations](../../database/migrations/2026_12_14_140843_add_dispute_hold_to_revenue_allocations.php) · [configure_gateway_fees_on_revenue_policies](../../database/migrations/2026_12_14_140845_configure_gateway_fees_on_revenue_policies.php).

### 21. `financial_adjustments`

Điều chỉnh tài chính sau phân bổ (hoàn tiền, điều chỉnh phí, đảo ngược…).

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `allocation_id` | BIGINT UNSIGNED | Không | — | FK → `revenue_allocations.id` |
| `reverses_id` | BIGINT UNSIGNED | Có | NULL | FK → `financial_adjustments.id` |
| `idempotency_key` | VARCHAR(100) | Không | — | UNIQUE, ngăn chặn xử lý trùng |
| `kind` | VARCHAR(24) | Không | — | Loại điều chỉnh |
| `instructor_delta` | DECIMAL(19,2) | Không | — | Thay đổi phần giảng viên |
| `platform_delta` | DECIMAL(19,2) | Không | — | Thay đổi phần nền tảng |
| `basis_delta` | DECIMAL(19,2) | Không | — | Thay đổi số tiền cơ sở |
| `gateway_fee_delta` | DECIMAL(19,2) | Không | — | Thay đổi phí cổng |
| `reason` | TEXT | Không | — | Lý do điều chỉnh |
| `approved_by` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `approved_at` | DATETIME(6) | Không | — |  |
| `effective_at` | DATETIME(6) | Không | — | Thời điểm có hiệu lực |
| `evidence_key` | VARCHAR(1024) | Không | — | Đường dẫn bằng chứng |
| `evidence_hash` | CHAR(64) | Không | — | SHA-256 bằng chứng |
| `created_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `reverses_id` · `idempotency_key`

Nguồn migration — [create_financial_adjustments_table](../../database/migrations/2026_11_17_120017_create_financial_adjustments_table.php).

### 22. `payouts`

Thanh toán doanh thu cho giảng viên.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `instructor_id` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `currency` | CHAR(3) | Không | `VND` |  |
| `environment` | VARCHAR(24) | Không | — |  |
| `payout_number` | VARCHAR(50) | Không | — |  |
| `idempotency_key` | VARCHAR(100) | Không | — |  |
| `amount` | DECIMAL(19,2) | Không | — |  |
| `method` | VARCHAR(40) | Không | `manual_bank_transfer` | Phương thức chi trả |
| `vnpay_checkout_url` | TEXT | Có | NULL | URL chi trả VNPAY Sandbox |
| `last_vnpay_check_at` | DATETIME(6) | Có | NULL | Lần tra cứu VNPAY gần nhất |
| `vnpay_check_issue` | VARCHAR(255) | Có | NULL | Lý do chưa xác minh được |
| `channel_account` | VARCHAR(100) | Không | — | Tài khoản phía kênh thực hiện chi trả. |
| `external_reference` | VARCHAR(200) | Có | NULL | Mã tham chiếu bên ngoài |
| `destination_snapshot` | TEXT | Không | — | Snapshot thông tin tài khoản nhận |
| `status` | VARCHAR(24) | Không | `requested` | Trạng thái payout |
| `created_by` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `approved_at` | DATETIME(6) | Có | NULL | Thời điểm duyệt chi trả. |
| `assigned_admin_id` | BIGINT UNSIGNED | Có | NULL | FK → `users.id`, người tiếp nhận lệnh. |
| `confirmed_by` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` |
| `confirmed_at` | DATETIME(6) | Có | NULL |  |
| `paid_at` | DATETIME(6) | Có | NULL |  |
| `evidence_key` | VARCHAR(1024) | Có | NULL |  |
| `evidence_hash` | CHAR(64) | Có | NULL |  |
| `failure_reason` | TEXT | Có | NULL | Lý do thất bại |
| `created_at` | DATETIME(6) | Không | — |  |
| `updated_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `payout_number` · `idempotency_key` · `environment, method, channel_account, external_reference`

Nguồn migration — [create_payouts_table](../../database/migrations/2026_11_17_120018_create_payouts_table.php) · [create_demo_wallets_table](../../database/migrations/2026_12_11_120035_create_demo_wallets_table.php) · [enable_vnpay_sandbox_payouts](../../database/migrations/2026_12_11_144811_enable_vnpay_sandbox_payouts.php) · [add_assigned_admin](../../database/migrations/2026_12_27_154211_add_assigned_admin_to_payouts_table.php) · [theo dõi đối soát](../../database/migrations/2026_12_30_053714_add_reconciliation_tracking_to_payments_and_payouts.php).

### 23. `payout_items`

Chi tiết từng khoản revenue_allocation được thanh toán trong một payout.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `payout_id` | BIGINT UNSIGNED | Không | — | FK → `payouts.id` |
| `allocation_id` | BIGINT UNSIGNED | Không | — | FK → `revenue_allocations.id` |
| `amount` | DECIMAL(19,2) | Không | — | Số tiền thực chi |
| `created_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `payout_id, allocation_id`

Nguồn migration — [create_payout_items_table](../../database/migrations/2026_11_17_120019_create_payout_items_table.php).

### 24. `audit_logs`

Nhật ký toàn hệ thống — ghi lại mọi hành động quan trọng.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | Không | — | PK · AUTO_INCREMENT |
| `actor_id` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` |
| `action` | VARCHAR(80) | Không | — | Hành động cụ thể |
| `idempotency_key` | VARCHAR(100) | Không | — | UNIQUE (nullable) |
| `correlation_key` | VARCHAR(100) | Có | NULL | Nhóm các sự kiện liên quan |
| `subject_user_id` | BIGINT UNSIGNED | Có | NULL | FK → `users.id` · Tài khoản chịu tác động. |
| `category_id` | BIGINT UNSIGNED | Có | NULL | FK → `categories.id` |
| `course_id` | BIGINT UNSIGNED | Có | NULL | FK → `courses.id` |
| `revision_id` | BIGINT UNSIGNED | Có | NULL | FK → `course_revisions.id` |
| `submission_id` | BIGINT UNSIGNED | Có | NULL | FK → `course_submissions.id` |
| `order_id` | BIGINT UNSIGNED | Có | NULL | FK → `orders.id` |
| `payment_id` | BIGINT UNSIGNED | Có | NULL | FK → `payments.id` |
| `notification_id` | BIGINT UNSIGNED | Có | NULL | FK → `payment_notifications.id` |
| `enrollment_id` | BIGINT UNSIGNED | Có | NULL | FK → `enrollments.id` |
| `grant_id` | BIGINT UNSIGNED | Có | NULL | FK → `enrollment_grants.id` |
| `lesson_id` | BIGINT UNSIGNED | Có | NULL | FK → `lessons.id` |
| `review_id` | BIGINT UNSIGNED | Có | NULL | FK → `reviews.id` |
| `report_id` | BIGINT UNSIGNED | Có | NULL | FK → `review_reports.id` · Báo cáo đánh giá liên quan. |
| `policy_id` | BIGINT UNSIGNED | Có | NULL | FK → `revenue_policies.id` · Chính sách chia doanh thu liên quan. |
| `allocation_id` | BIGINT UNSIGNED | Có | NULL | FK → `revenue_allocations.id` |
| `adjustment_id` | BIGINT UNSIGNED | Có | NULL | FK → `financial_adjustments.id` |
| `payout_id` | BIGINT UNSIGNED | Có | NULL | FK → `payouts.id` |
| `from_status` | VARCHAR(24) | Có | NULL | Trạng thái trước |
| `to_status` | VARCHAR(24) | Có | NULL | Trạng thái sau |
| `reason` | TEXT | Có | NULL | Lý do hành động |
| `evidence_key` | VARCHAR(1024) | Có | NULL |  |
| `before_data` | JSON | Có | NULL | Dữ liệu trước khi thay đổi |
| `after_data` | JSON | Có | NULL | Dữ liệu sau khi thay đổi |
| `occurred_at` | DATETIME(6) | Không | — | Thời điểm xảy ra |
| `created_at` | DATETIME(6) | Không | — |  |

**Khóa duy nhất**  `idempotency_key`

Nguồn migration — [create_audit_logs_table](../../database/migrations/2026_11_17_120020_create_audit_logs_table.php).

### 25. `cache`

Các giá trị cache của Laravel khi sử dụng database cache store.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `key` | VARCHAR(255) | Không | — | PK |
| `value` | MEDIUMTEXT | Không | — |  |
| `expiration` | BIGINT | Không | — | Thời điểm hết hạn dạng Unix timestamp. |

Nguồn migration — [create_cache_table](../../database/migrations/2026_10_31_161404_create_cache_table.php).

### 26. `cache_locks`

Chủ sở hữu và thời điểm hết hạn của các khóa cache.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `key` | VARCHAR(255) | Không | — | PK |
| `owner` | VARCHAR(255) | Không | — |  |
| `expiration` | BIGINT | Không | — | Thời điểm khóa hết hạn dạng Unix timestamp. |

Nguồn migration — [create_cache_table](../../database/migrations/2026_10_31_161404_create_cache_table.php).

### 27. `notifications`

Thông báo trong ứng dụng. Người nhận được định danh bằng cặp đa hình notifiable_type và notifiable_id.

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `id` | CHAR(36) | Không | — | PK |
| `type` | VARCHAR(255) | Không | — |  |
| `notifiable_type` | VARCHAR(255) | Không | — |  |
| `notifiable_id` | BIGINT UNSIGNED | Không | — |  |
| `data` | TEXT | Không | — | Nội dung thông báo được Laravel tuần tự hóa. |
| `read_at` | DATETIME | Có | NULL | Thời điểm người nhận đã đọc. |
| `created_at` | DATETIME | Có | NULL |  |
| `updated_at` | DATETIME | Có | NULL |  |

Nguồn migration — [create_notifications_table](../../database/migrations/2026_11_30_113743_create_notifications_table.php) · [extend_notification_dates](../../database/migrations/2026_12_27_155115_extend_notification_dates_on_notifications_table.php).

### 28. `admin_alert_reads`

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `user_id` | BIGINT UNSIGNED | Không | — | FK → `users.id` |
| `kind` | VARCHAR(16) | Không | — | Loại cảnh báo |
| `alert_id` | BIGINT UNSIGNED | Không | — | Mã cảnh báo |
| `read_at` | TIMESTAMP | Không | CURRENT_TIMESTAMP | Thời điểm đã đọc |

[Khóa chính ghép](../../database/migrations/2026_12_01_161735_create_admin_alert_reads_table.php) gồm `user_id, kind, alert_id`.

### 29. `roles`

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `code` | VARCHAR(20) | Không | — | PK |

### 30. `permissions`

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `code` | VARCHAR(64) | Không | — | PK |

### 31. `role_permissions`

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `role` | VARCHAR(20) | Không | — | FK → `roles.code` |
| `permission` | VARCHAR(64) | Không | — | FK → `permissions.code` |

[Migration phân quyền](../../database/migrations/2026_12_11_092125_create_role_permission_tables.php) tạo cả ba bảng, nạp quyền và đặt khóa chính ghép `role, permission`.

### 32. `demo_wallets`

| Cột | Kiểu MySQL | Cho phép NULL | Mặc định | Ghi chú |
|---|---|---|---|---|
| `code` | VARCHAR(40) | Không | — | PK |
| `instructor_id` | BIGINT UNSIGNED | Có | NULL | UNIQUE · FK → `users.id` |

[Migration ví thử nghiệm](../../database/migrations/2026_12_11_120035_create_demo_wallets_table.php) khởi tạo ví nền tảng.
