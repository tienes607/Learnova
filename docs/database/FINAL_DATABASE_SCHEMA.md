# Learnova MVP — Thiết kế Database Final

Ngày17/11/2026. **Thiết kế kỹ thuật và migrations đã triển khai theo nghiệp vụ được chốt**, không phải chứng nhận hoàn tất ứng dụng. Nguồn nghiệp vụ duy nhất: [NGHIEP_VU_LEARNOVA_MVP.md](../NGHIEP_VU_LEARNOVA_MVP.md). Không sử dụng diagram làm nguồn nghiệp vụ và không thay đổi diagram.

## 1. Phạm vi và hiện trạng

24 bảng ứng dụng, 322 cột; bảng migrations do Laravel quản lý không tính vào24. MySQL8.4/InnoDB; đã kiểm DDL trên MySQL8.4.13. Laravel12.69.1, PHP manifest ^8.2; không thêm dependencies. Sáu migration cũ đã được áp dụng được giữ nguyên; thêm21migration, trong đó20tạo bảng và1thêm FK vòng settlement/CHECK currency.

Các bảng không nằm trong MVP (certificates, applications, refunds, token/Sanctum, discussion, HLS/transcoding) không được tạo. Không seed người dùng/Admin hoặc policy giả: policy70/30,7ngày phải được tạo có approved_by/approved_at thật trong bước khởi tạo nghiệp vụ tương ứng.

## 2. Quy ước

- PK BIGINT UNSIGNED tự tăng, trừ reset token email và session ID chuỗi. Eloquent dùng PK đơn; composite FK là bảo vệ membership, không cần composite model PK.
- Timestamps nghiệp vụ DATETIME(6), UTC, ứng dụng ghi; immutable facts không updated_at. Nullable NULL có nghĩa chưa biết/chưa xảy ra; không đánh đồng với0. Email normalize trim/lowercase ở application; UQ kể cả soft-deleted.
- Tiền DECIMAL(19,2) kèm CHECK nguyên đồng; rate DECIMAL(9,6), delta DECIMAL(19,6). Currency kiểm BINARY VND. Phép tính dùng BCMath/decimal; casts decimal trả string, không float.
- Văn bản utf8mb4_unicode_ci; opaque identifiers/keys dùng utf8mb4_0900_bin khi được chỉ định. Những cột của migration cũ giữ collation hiện hữu; không âm thầm rewrite dữ liệu cũ.
- FK RESTRICT cho lịch sử; sessions.user_id DELETE CASCADE. Soft delete users/courses/reviews; archive sections/lessons/assets. Không automatic purge.
- Các CHECK ở dưới là expression thực từ MySQL; SQL UNKNOWN không thay cho required fields nên nhóm có IS NOT NULL rõ. Không đặt CHECK tham chiếu AUTO_INCREMENT; self-adjustment/category dùng trigger.
- Giá trị default “NULL” ở bảng cột: nếu Nullable=Không và không AUTO_INCREMENT thì không có default, writer phải cung cấp. Nullable=Có thì mặc định NULL. Bảng cột và constraints được đối chiếu với metadata sau migration.

## 3. Danh mục

| Bảng | Cột | Mục đích |
| --- | ---: | --- |
| users | 16 | Tài khoản single role, trạng thái và profile; mutex Instructor khi chi trả |
| password_reset_tokens | 3 | Reset mật khẩu web, token hash và TTL do Laravel broker kiểm |
| sessions | 6 | Phiên Laravel khi dùng database session; payload serialized/base64, không tự mã hóa |
| categories | 7 | Danh mục phân cấp; slug duy nhất, self-parent triggers |
| courses | 24 | Draft nội dung, giá thương mại và pointer revision public |
| sections | 8 | Chương trong draft, archive giữ identity lịch sử |
| lessons | 11 | Bài học có identity bền vững; nội dung public trong revision |
| lesson_assets | 14 | Private object identity/version; không HLS/transcoding/preview |
| course_revisions | 12 | Snapshot nội dung bất biến, metadata public và hash |
| course_submissions | 11 | Review immutable revision, không withdrawal |
| orders | 20 | Một course/order, snapshot giá và revision; TTL30phút |
| payments | 24 | Attempts, verify và kết luận Admin; success muộn không tự grant |
| payment_notifications | 16 | Inbox chống lặp; giữ facts và kết quả xử lý |
| enrollments | 7 | Identity user/course, không lưu lifecycle thu hồi |
| enrollment_grants | 12 | Một grant/enrollment; revoke và restore cùng row, provenance giữ nguyên |
| lesson_progress | 12 | Manual completion theo lesson identity, không cache phần trăm |
| reviews | 8 | Một rating/review mỗi enrollment; soft-delete và moderation |
| review_reports | 10 | Báo cáo review, kết luận moderation |
| revenue_policies | 14 | Global policy có version; không seed Admin giả |
| revenue_allocations | 14 | Immutable recognized split, unique payment, eligibility snapshot |
| financial_adjustments | 16 | Append-only corrections/fee confirmation/reversal |
| payouts | 22 | Manual bank transfer cùng Admin, encrypted destination snapshot |
| payout_items | 5 | Partial payouts; reservation derived từ payout state |
| audit_logs | 30 | Một audit trail có typed context; không nguồn số dư |


## 4.1. `users`

Tài khoản single role, trạng thái và profile; mutex Instructor khi chi trả
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `name` | `varchar(255)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `email` | `varchar(255)` | Không | UQ | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `password` | `varchar(255)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `avatar` | `varchar(1024)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `phone` | `varchar(32)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `bio` | `text` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `experience` | `text` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `role` | `varchar(20)` | Không | IX | `student`  | Theo tên trường và các ràng buộc bên dưới |
| `status` | `varchar(20)` | Không | IX | `active`  | Theo tên trường và các ràng buộc bên dưới |
| `payouts_blocked` | `tinyint(1)` | Không | — | `0`  | Theo tên trường và các ràng buộc bên dưới |
| `remember_token` | `varchar(100)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `email_verified_at` | `datetime(6)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `deleted_at` | `datetime(6)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `created_at` | `datetime(6)` | Không | IX | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_users_email` (`email`)
KEY `ix_users_role_status_created` (`role`,`status`,`created_at`)
CONSTRAINT `ck_users_payout_block` CHECK ((`payouts_blocked` in (0,1)))
CONSTRAINT `ck_users_role` CHECK ((`role` in (_utf8mb4'student',_utf8mb4'instructor',_utf8mb4'admin')))
CONSTRAINT `ck_users_status` CHECK ((`status` in (_utf8mb4'active',_utf8mb4'locked')))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.2. `password_reset_tokens`

Reset mật khẩu web, token hash và TTL do Laravel broker kiểm
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `email` | `varchar(255)` | Không | PK | `NULL`  | email |
| `token` | `varchar(255)` | Không | — | `NULL`  | token |
| `created_at` | `datetime(6)` | Có | — | `NULL`  | created_at |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`email`)
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.3. `sessions`

Phiên Laravel khi dùng database session; payload serialized/base64, không tự mã hóa
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `varchar(255)` | Không | PK | `NULL`  | PK; BIGINT tự tăng hoặc session opaque string; collation utf8mb4_0900_bin |
| `user_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu users.id |
| `ip_address` | `varchar(45)` | Có | — | `NULL`  | ip_address |
| `user_agent` | `text` | Có | — | `NULL`  | user_agent |
| `payload` | `longtext` | Không | — | `NULL`  | payload |
| `last_activity` | `int unsigned` | Không | IX | `NULL`  | last_activity |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
KEY `ix_sessions_1` (`last_activity`)
KEY `fk_sessions_1` (`user_id`)
CONSTRAINT `fk_sessions_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.4. `categories`

Danh mục phân cấp; slug duy nhất, self-parent triggers
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `parent_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `name` | `varchar(255)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `slug` | `varchar(255)` | Không | UQ | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `description` | `text` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_categories_slug` (`slug`)
KEY `categories_parent_id_foreign` (`parent_id`)
CONSTRAINT `categories_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.
Triggers categories_no_self_parent_insert AFTER INSERT và categories_no_self_parent_update BEFORE UPDATE từ migration cũ từ chối parent_id=id. Chu trình nhiều node phải kiểm dưới taxonomy mutex tại service.

## 4.5. `courses`

Draft nội dung, giá thương mại và pointer revision public
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK, IX, FK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `instructor_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `category_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `title` | `varchar(255)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `slug` | `varchar(255)` | Không | UQ | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `short_description` | `text` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `description` | `longtext` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `objectives` | `text` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `prerequisites` | `text` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `level` | `varchar(30)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `price` | `decimal(19,2)` | Không | IX | `0.00`  | Theo tên trường và các ràng buộc bên dưới |
| `sale_price` | `decimal(19,2)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `currency` | `char(3)` | Không | — | `VND`  | Theo tên trường và các ràng buộc bên dưới |
| `thumbnail` | `varchar(1024)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `status` | `varchar(24)` | Không | IX | `draft`  | Theo tên trường và các ràng buộc bên dưới |
| `content_version` | `int unsigned` | Không | — | `1`  | Theo tên trường và các ràng buộc bên dưới |
| `published_at` | `datetime(6)` | Có | IX | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `published_revision_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `blocked_at` | `datetime(6)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `blocked_by` | `bigint unsigned` | Có | IX, FK | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `block_reason` | `text` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `deleted_at` | `datetime(6)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_courses_slug` (`slug`)
KEY `courses_blocked_by_foreign` (`blocked_by`)
KEY `ix_courses_instructor_status` (`instructor_id`,`status`)
KEY `ix_courses_category_status_price` (`category_id`,`status`,`price`)
KEY `ix_courses_status_published` (`status`,`published_at`)
KEY `ix_courses_id_published_rev` (`id`,`published_revision_id`)
CONSTRAINT `courses_blocked_by_foreign` FOREIGN KEY (`blocked_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
CONSTRAINT `courses_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT
CONSTRAINT `courses_instructor_id_foreign` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
CONSTRAINT `fk_courses_published_revision` FOREIGN KEY (`id`, `published_revision_id`) REFERENCES `course_revisions` (`course_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_courses_block_group` CHECK ((((`blocked_at` is null) and (`blocked_by` is null) and (`block_reason` is null)) or ((`blocked_at` is not null) and (`blocked_by` is not null) and (`block_reason` is not null) and (char_length(trim(`block_reason`)) > 0))))
CONSTRAINT `ck_courses_content_version` CHECK ((`content_version` >= 1))
CONSTRAINT `ck_courses_currency` CHECK ((cast(`currency` as char charset binary) = cast(_utf8mb4'VND' as char charset binary)))
CONSTRAINT `ck_courses_level` CHECK (((`level` is null) or (`level` in (_utf8mb4'beginner',_utf8mb4'intermediate',_utf8mb4'advanced'))))
CONSTRAINT `ck_courses_price` CHECK (((`price` >= 0) and ((`price` % 1) = 0)))
CONSTRAINT `ck_courses_published_pointer` CHECK (((`status` <> _utf8mb4'published') or (`published_revision_id` is not null)))
CONSTRAINT `ck_courses_sale_price` CHECK (((`sale_price` is null) or ((`sale_price` > 0) and (`sale_price` < `price`) and ((`sale_price` % 1) = 0))))
CONSTRAINT `ck_courses_status` CHECK ((`status` in (_utf8mb4'draft',_utf8mb4'published',_utf8mb4'unpublished')))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.6. `sections`

Chương trong draft, archive giữ identity lịch sử
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK, UQ | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `course_id` | `bigint unsigned` | Không | UQ, FK | `NULL`  | Tham chiếu courses.id |
| `title` | `varchar(255)` | Không | — | `NULL`  | title |
| `description` | `text` | Có | — | `NULL`  | description |
| `order_index` | `int unsigned` | Không | UQ | `NULL`  | order_index |
| `archived_at` | `datetime(6)` | Có | — | `NULL`  | archived_at |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_sections_1` (`course_id`,`order_index`)
UNIQUE KEY `uq_sections_2` (`id`,`course_id`)
CONSTRAINT `fk_sections_1` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.7. `lessons`

Bài học có identity bền vững; nội dung public trong revision
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `section_id` | `bigint unsigned` | Không | UQ, IX, FK | `NULL`  | Tham chiếu sections.id |
| `course_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu courses.id |
| `title` | `varchar(255)` | Không | — | `NULL`  | title |
| `content` | `longtext` | Có | — | `NULL`  | content |
| `media_type` | `varchar(24)` | Không | — | `NULL`  | video / text |
| `duration` | `int unsigned` | Không | — | `0`  | duration |
| `order_index` | `int unsigned` | Không | UQ | `NULL`  | order_index |
| `archived_at` | `datetime(6)` | Có | — | `NULL`  | archived_at |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_lessons_1` (`section_id`,`order_index`)
KEY `fk_lessons_2` (`course_id`)
KEY `fk_lessons_3` (`section_id`,`course_id`)
CONSTRAINT `fk_lessons_1` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_lessons_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_lessons_3` FOREIGN KEY (`section_id`, `course_id`) REFERENCES `sections` (`id`, `course_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_lessons_1` CHECK ((`media_type` in (_utf8mb4'video',_utf8mb4'text')))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.8. `lesson_assets`

Private object identity/version; không HLS/transcoding/preview
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `lesson_id` | `bigint unsigned` | Không | UQ, FK | `NULL`  | Tham chiếu lessons.id |
| `kind` | `varchar(24)` | Không | — | `NULL`  | video / document |
| `storage_disk` | `varchar(50)` | Không | — | `NULL`  | storage_disk |
| `object_key` | `varchar(1024)` | Không | — | `NULL`  | object_key; collation utf8mb4_0900_bin |
| `object_version` | `varchar(255)` | Có | — | `NULL`  | object_version; collation utf8mb4_0900_bin |
| `original_name` | `varchar(255)` | Không | — | `NULL`  | original_name |
| `mime_type` | `varchar(100)` | Không | — | `NULL`  | mime_type |
| `size_bytes` | `bigint unsigned` | Không | — | `NULL`  | size_bytes |
| `sha256` | `char(64)` | Không | — | `NULL`  | sha256; collation utf8mb4_0900_bin |
| `order_index` | `int unsigned` | Không | UQ | `NULL`  | order_index |
| `archived_at` | `datetime(6)` | Có | — | `NULL`  | archived_at |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_lesson_assets_1` (`lesson_id`,`order_index`)
CONSTRAINT `fk_lesson_assets_1` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_lesson_assets_1` CHECK ((`kind` in (_utf8mb4'video',_utf8mb4'document')))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.9. `course_revisions`

Snapshot nội dung bất biến, metadata public và hash
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK, UQ | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `course_id` | `bigint unsigned` | Không | UQ, FK | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `version_no` | `int unsigned` | Không | UQ | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `source_edit_version` | `int unsigned` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `title` | `varchar(255)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `category_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `level` | `varchar(30)` | Có | IX | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `thumbnail` | `varchar(1024)` | Có | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `content_snapshot` | `json` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `snapshot_hash` | `char(64)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `created_by` | `bigint unsigned` | Không | IX, FK | `NULL`  | Theo tên trường và các ràng buộc bên dưới |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | Theo tên trường và các ràng buộc bên dưới |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_course_revisions_course_version` (`course_id`,`version_no`)
UNIQUE KEY `uq_course_revisions_course_id` (`course_id`,`id`)
KEY `course_revisions_created_by_foreign` (`created_by`)
KEY `ix_course_revisions_category_level` (`category_id`,`level`)
CONSTRAINT `course_revisions_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT
CONSTRAINT `course_revisions_course_id_foreign` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT
CONSTRAINT `course_revisions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
CONSTRAINT `ck_course_revisions_level` CHECK (((`level` is null) or (`level` in (_utf8mb4'beginner',_utf8mb4'intermediate',_utf8mb4'advanced'))))
CONSTRAINT `ck_course_revisions_source_edit_version` CHECK ((`source_edit_version` >= 1))
CONSTRAINT `ck_course_revisions_version_no` CHECK ((`version_no` >= 1))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.10. `course_submissions`

Review immutable revision, không withdrawal
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `course_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu courses.id |
| `revision_id` | `bigint unsigned` | Không | UQ, IX, FK | `NULL`  | Tham chiếu course_revisions.id |
| `submitted_by` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu users.id |
| `status` | `varchar(24)` | Không | IX | `pending`  | pending / approved / rejected |
| `submitted_at` | `datetime(6)` | Không | IX | `NULL`  | submitted_at |
| `reviewed_by` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu users.id |
| `reviewed_at` | `datetime(6)` | Có | — | `NULL`  | reviewed_at |
| `reason` | `text` | Có | — | `NULL`  | reason |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_course_submissions_1` (`revision_id`)
KEY `ix_course_submissions_2` (`status`,`submitted_at`)
KEY `fk_course_submissions_3` (`submitted_by`)
KEY `fk_course_submissions_4` (`reviewed_by`)
KEY `fk_course_submissions_5` (`course_id`,`revision_id`)
CONSTRAINT `fk_course_submissions_1` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_course_submissions_2` FOREIGN KEY (`revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_course_submissions_3` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_course_submissions_4` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_course_submissions_5` FOREIGN KEY (`course_id`, `revision_id`) REFERENCES `course_revisions` (`course_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_course_submissions_1` CHECK ((`status` in (_utf8mb4'pending',_utf8mb4'approved',_utf8mb4'rejected')))
CONSTRAINT `ck_course_submissions_2` CHECK ((((`status` = _utf8mb4'pending') and (`reviewed_by` is null) and (`reviewed_at` is null) and (`reason` is null)) or ((`status` in (_utf8mb4'approved',_utf8mb4'rejected')) and (`reviewed_by` is not null) and (`reviewed_at` is not null))))
CONSTRAINT `ck_course_submissions_3` CHECK (((`status` <> _utf8mb4'rejected') or ((`reason` is not null) and (char_length(trim(`reason`)) > 0))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.11. `orders`

Một course/order, snapshot giá và revision; TTL30phút
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK, IX, FK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `user_id` | `bigint unsigned` | Không | UQ, IX, FK | `NULL`  | Tham chiếu users.id |
| `course_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu courses.id |
| `instructor_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu users.id |
| `order_number` | `varchar(50)` | Không | UQ | `NULL`  | order_number; collation utf8mb4_0900_bin |
| `checkout_key` | `varchar(100)` | Không | UQ | `NULL`  | checkout_key; collation utf8mb4_0900_bin |
| `course_title` | `varchar(255)` | Không | — | `NULL`  | course_title |
| `list_price` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng |
| `discount_amount` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng |
| `amount` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng |
| `currency` | `char(3)` | Không | — | `VND`  | currency |
| `status` | `varchar(24)` | Không | IX | `pending`  | pending / paid / cancelled / expired |
| `expires_at` | `datetime(6)` | Không | IX | `NULL`  | expires_at |
| `settled_payment_id` | `bigint unsigned` | Có | UQ, IX, FK | `NULL`  | settled_payment_id |
| `paid_at` | `datetime(6)` | Có | — | `NULL`  | paid_at |
| `cancelled_at` | `datetime(6)` | Có | — | `NULL`  | cancelled_at |
| `expired_at` | `datetime(6)` | Có | — | `NULL`  | expired_at |
| `purchased_revision_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu course_revisions.id |
| `created_at` | `datetime(6)` | Không | IX | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_orders_1` (`order_number`)
UNIQUE KEY `uq_orders_2` (`user_id`,`checkout_key`)
UNIQUE KEY `uq_orders_3` (`settled_payment_id`)
KEY `ix_orders_4` (`user_id`,`created_at`)
KEY `ix_orders_5` (`course_id`,`created_at`)
KEY `ix_orders_6` (`status`,`expires_at`)
KEY `fk_orders_3` (`instructor_id`)
KEY `fk_orders_4` (`purchased_revision_id`)
KEY `fk_orders_5` (`course_id`,`purchased_revision_id`)
KEY `fk_orders_settled_payment` (`id`,`settled_payment_id`)
CONSTRAINT `fk_orders_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_orders_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_orders_3` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_orders_4` FOREIGN KEY (`purchased_revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_orders_5` FOREIGN KEY (`course_id`, `purchased_revision_id`) REFERENCES `course_revisions` (`course_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_orders_settled_payment` FOREIGN KEY (`id`, `settled_payment_id`) REFERENCES `payments` (`order_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_orders_1` CHECK ((((`list_price` % 1) = 0) and (`list_price` > 0)))
CONSTRAINT `ck_orders_10` CHECK ((`user_id` <> `instructor_id`))
CONSTRAINT `ck_orders_2` CHECK ((((`discount_amount` % 1) = 0) and (`discount_amount` >= 0)))
CONSTRAINT `ck_orders_3` CHECK ((((`amount` % 1) = 0) and (`amount` > 0)))
CONSTRAINT `ck_orders_4` CHECK ((cast(`currency` as char charset binary) = cast(_utf8mb4'VND' as char charset binary)))
CONSTRAINT `ck_orders_5` CHECK ((`status` in (_utf8mb4'pending',_utf8mb4'paid',_utf8mb4'cancelled',_utf8mb4'expired')))
CONSTRAINT `ck_orders_6` CHECK (((`amount` = (`list_price` - `discount_amount`)) and (`discount_amount` < `list_price`)))
CONSTRAINT `ck_orders_7` CHECK ((((`status` = _utf8mb4'paid') and (`settled_payment_id` is not null) and (`paid_at` is not null)) or ((`status` <> _utf8mb4'paid') and (`settled_payment_id` is null) and (`paid_at` is null))))
CONSTRAINT `ck_orders_8` CHECK ((`expires_at` = (`created_at` + interval 30 minute)))
CONSTRAINT `ck_orders_9` CHECK ((((`status` <> _utf8mb4'cancelled') or (`cancelled_at` is not null)) and ((`status` <> _utf8mb4'expired') or (`expired_at` is not null))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.12. `payments`

Attempts, verify và kết luận Admin; success muộn không tự grant
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK, UQ | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `order_id` | `bigint unsigned` | Không | UQ, IX, FK | `NULL`  | Tham chiếu orders.id |
| `provider` | `varchar(24)` | Không | UQ | `momo`  | momo |
| `environment` | `varchar(24)` | Không | UQ, IX | `NULL`  | sandbox / production |
| `merchant_account` | `varchar(64)` | Không | UQ | `NULL`  | merchant_account; collation utf8mb4_0900_bin |
| `request_id` | `varchar(100)` | Không | UQ | `NULL`  | request_id; collation utf8mb4_0900_bin |
| `provider_order_id` | `varchar(200)` | Không | UQ | `NULL`  | provider_order_id; collation utf8mb4_0900_bin |
| `provider_transaction_id` | `varchar(100)` | Có | UQ | `NULL`  | provider_transaction_id; collation utf8mb4_0900_bin |
| `amount` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng |
| `currency` | `char(3)` | Không | — | `VND`  | currency |
| `status` | `varchar(24)` | Không | IX | `pending`  | pending / processing / unknown / succeeded / failed |
| `result_code` | `varchar(30)` | Có | — | `NULL`  | result_code |
| `verified_at` | `datetime(6)` | Có | — | `NULL`  | verified_at |
| `succeeded_at` | `datetime(6)` | Có | IX | `NULL`  | succeeded_at |
| `provider_paid_at` | `datetime(6)` | Có | — | `NULL`  | provider_paid_at |
| `verification_source` | `varchar(24)` | Có | — | `NULL`  | verification_source |
| `reconciliation_status` | `varchar(24)` | Không | IX | `none`  | none / required / resolved |
| `next_reconcile_at` | `datetime(6)` | Có | IX | `NULL`  | next_reconcile_at |
| `reconciled_by` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu users.id |
| `reconciled_at` | `datetime(6)` | Có | — | `NULL`  | reconciled_at |
| `reconciliation_outcome` | `varchar(40)` | Có | — | `NULL`  | reconciliation_outcome |
| `reconciliation_reference` | `varchar(200)` | Có | — | `NULL`  | reconciliation_reference; collation utf8mb4_0900_bin |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_payments_1` (`provider`,`environment`,`merchant_account`,`request_id`)
UNIQUE KEY `uq_payments_2` (`provider`,`environment`,`merchant_account`,`provider_order_id`)
UNIQUE KEY `uq_payments_4` (`order_id`,`id`)
UNIQUE KEY `uq_payments_3` (`provider`,`environment`,`merchant_account`,`provider_transaction_id`)
KEY `ix_payments_5` (`order_id`,`status`)
KEY `ix_payments_6` (`environment`,`status`,`succeeded_at`)
KEY `ix_payments_7` (`reconciliation_status`,`next_reconcile_at`)
KEY `fk_payments_2` (`reconciled_by`)
CONSTRAINT `fk_payments_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_payments_2` FOREIGN KEY (`reconciled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_payments_1` CHECK ((`provider` = _utf8mb4'momo'))
CONSTRAINT `ck_payments_10` CHECK (((`reconciliation_outcome` is null) or (`reconciliation_outcome` in (_utf8mb4'settled',_utf8mb4'confirmed_failed',_utf8mb4'duplicate_resolved_external',_utf8mb4'reversal_resolved_external',_utf8mb4'no_change'))))
CONSTRAINT `ck_payments_2` CHECK ((`environment` in (_utf8mb4'sandbox',_utf8mb4'production')))
CONSTRAINT `ck_payments_3` CHECK ((((`amount` % 1) = 0) and (`amount` > 0)))
CONSTRAINT `ck_payments_4` CHECK ((cast(`currency` as char charset binary) = cast(_utf8mb4'VND' as char charset binary)))
CONSTRAINT `ck_payments_5` CHECK ((`status` in (_utf8mb4'pending',_utf8mb4'processing',_utf8mb4'unknown',_utf8mb4'succeeded',_utf8mb4'failed')))
CONSTRAINT `ck_payments_6` CHECK (((`verification_source` is null) or (`verification_source` in (_utf8mb4'ipn',_utf8mb4'query',_utf8mb4'reconciliation'))))
CONSTRAINT `ck_payments_7` CHECK ((`reconciliation_status` in (_utf8mb4'none',_utf8mb4'required',_utf8mb4'resolved')))
CONSTRAINT `ck_payments_8` CHECK (((`status` <> _utf8mb4'succeeded') or ((`verified_at` is not null) and (`succeeded_at` is not null) and (`provider_transaction_id` is not null) and (`verification_source` is not null))))
CONSTRAINT `ck_payments_9` CHECK ((((`reconciliation_status` = _utf8mb4'resolved') and (`reconciled_by` is not null) and (`reconciled_at` is not null) and (`reconciliation_outcome` is not null) and (`reconciliation_reference` is not null)) or ((`reconciliation_status` <> _utf8mb4'resolved') and (`reconciled_by` is null) and (`reconciled_at` is null) and (`reconciliation_outcome` is null) and (`reconciliation_reference` is null))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.13. `payment_notifications`

Inbox chống lặp; giữ facts và kết quả xử lý
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `payment_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu payments.id |
| `provider` | `varchar(24)` | Không | UQ | `NULL`  | provider; collation utf8mb4_0900_bin |
| `environment` | `varchar(24)` | Không | UQ | `NULL`  | sandbox / production |
| `merchant_account` | `varchar(64)` | Không | UQ | `NULL`  | merchant_account; collation utf8mb4_0900_bin |
| `delivery_key` | `char(64)` | Không | UQ | `NULL`  | delivery_key; collation utf8mb4_0900_bin |
| `source` | `varchar(24)` | Không | — | `NULL`  | ipn / query / reconciliation |
| `payload` | `json` | Không | — | `NULL`  | payload |
| `payload_hash` | `char(64)` | Không | — | `NULL`  | payload_hash; collation utf8mb4_0900_bin |
| `verification_status` | `varchar(24)` | Không | — | `received`  | received / valid / invalid |
| `processing_status` | `varchar(24)` | Không | IX | `pending`  | pending / applied / rejected |
| `received_at` | `datetime(6)` | Không | IX | `NULL`  | received_at |
| `processed_at` | `datetime(6)` | Có | — | `NULL`  | processed_at |
| `error_reason` | `text` | Có | — | `NULL`  | error_reason |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_payment_notifications_1` (`provider`,`environment`,`merchant_account`,`delivery_key`)
KEY `ix_payment_notifications_2` (`processing_status`,`received_at`)
KEY `ix_payment_notifications_3` (`payment_id`,`received_at`)
CONSTRAINT `fk_payment_notifications_1` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_payment_notifications_1` CHECK ((`environment` in (_utf8mb4'sandbox',_utf8mb4'production')))
CONSTRAINT `ck_payment_notifications_2` CHECK ((`source` in (_utf8mb4'ipn',_utf8mb4'query',_utf8mb4'reconciliation')))
CONSTRAINT `ck_payment_notifications_3` CHECK ((`verification_status` in (_utf8mb4'received',_utf8mb4'valid',_utf8mb4'invalid')))
CONSTRAINT `ck_payment_notifications_4` CHECK ((`processing_status` in (_utf8mb4'pending',_utf8mb4'applied',_utf8mb4'rejected')))
CONSTRAINT `ck_payment_notifications_5` CHECK (((`processing_status` <> _utf8mb4'applied') or ((`verification_status` = _utf8mb4'valid') and (`payment_id` is not null) and (`processed_at` is not null))))
CONSTRAINT `ck_payment_notifications_6` CHECK ((((`processing_status` = _utf8mb4'pending') and (`processed_at` is null)) or ((`processing_status` in (_utf8mb4'applied',_utf8mb4'rejected')) and (`processed_at` is not null))))
CONSTRAINT `ck_payment_notifications_7` CHECK (((`processing_status` <> _utf8mb4'rejected') or ((`error_reason` is not null) and (char_length(trim(`error_reason`)) > 0))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.14. `enrollments`

Identity user/course, không lưu lifecycle thu hồi
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `user_id` | `bigint unsigned` | Không | UQ, FK | `NULL`  | Tham chiếu users.id |
| `course_id` | `bigint unsigned` | Không | UQ, IX, FK | `NULL`  | Tham chiếu courses.id |
| `enrolled_at` | `datetime(6)` | Không | IX | `NULL`  | enrolled_at |
| `started_at` | `datetime(6)` | Có | — | `NULL`  | started_at |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_enrollments_1` (`user_id`,`course_id`)
KEY `ix_enrollments_2` (`course_id`,`enrolled_at`)
CONSTRAINT `fk_enrollments_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_enrollments_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.15. `enrollment_grants`

Một grant/enrollment; revoke và restore cùng row, provenance giữ nguyên
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `enrollment_id` | `bigint unsigned` | Không | UQ, FK | `NULL`  | Tham chiếu enrollments.id |
| `payment_id` | `bigint unsigned` | Có | UQ, FK | `NULL`  | Tham chiếu payments.id |
| `source` | `varchar(24)` | Không | UQ | `NULL`  | paid / free |
| `source_key` | `varchar(100)` | Không | UQ | `NULL`  | source_key; collation utf8mb4_0900_bin |
| `granted_at` | `datetime(6)` | Không | — | `NULL`  | granted_at |
| `granted_revision_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu course_revisions.id |
| `revoked_at` | `datetime(6)` | Có | — | `NULL`  | revoked_at |
| `revoked_by` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu users.id |
| `revocation_reason` | `text` | Có | — | `NULL`  | revocation_reason |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_enrollment_grants_1` (`enrollment_id`)
UNIQUE KEY `uq_enrollment_grants_3` (`source`,`source_key`)
UNIQUE KEY `uq_enrollment_grants_2` (`payment_id`)
KEY `fk_enrollment_grants_3` (`granted_revision_id`)
KEY `fk_enrollment_grants_4` (`revoked_by`)
CONSTRAINT `fk_enrollment_grants_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_enrollment_grants_2` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_enrollment_grants_3` FOREIGN KEY (`granted_revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_enrollment_grants_4` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_enrollment_grants_1` CHECK ((`source` in (_utf8mb4'paid',_utf8mb4'free')))
CONSTRAINT `ck_enrollment_grants_2` CHECK ((((`source` = _utf8mb4'paid') and (`payment_id` is not null)) or ((`source` = _utf8mb4'free') and (`payment_id` is null))))
CONSTRAINT `ck_enrollment_grants_3` CHECK ((((`revoked_at` is null) and (`revoked_by` is null) and (`revocation_reason` is null)) or ((`revoked_at` is not null) and (`revoked_by` is not null) and (`revocation_reason` is not null))))
CONSTRAINT `ck_enrollment_grants_4` CHECK (((`revocation_reason` is null) or (char_length(trim(`revocation_reason`)) > 0)))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.16. `lesson_progress`

Manual completion theo lesson identity, không cache phần trăm
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `enrollment_id` | `bigint unsigned` | Không | UQ, IX, FK | `NULL`  | Tham chiếu enrollments.id |
| `lesson_id` | `bigint unsigned` | Không | UQ, IX, FK | `NULL`  | Tham chiếu lessons.id |
| `is_completed` | `tinyint(1)` | Không | — | `0`  | is_completed |
| `completed_at` | `datetime(6)` | Có | — | `NULL`  | completed_at |
| `completion_method` | `varchar(24)` | Có | — | `NULL`  | completion_method |
| `last_accessed_at` | `datetime(6)` | Có | IX | `NULL`  | last_accessed_at |
| `last_position_seconds` | `int unsigned` | Không | — | `0`  | last_position_seconds |
| `last_revision_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu course_revisions.id |
| `completed_revision_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu course_revisions.id |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_lesson_progress_1` (`enrollment_id`,`lesson_id`)
KEY `ix_lesson_progress_2` (`enrollment_id`,`last_accessed_at`)
KEY `fk_lesson_progress_2` (`lesson_id`)
KEY `fk_lesson_progress_3` (`last_revision_id`)
KEY `fk_lesson_progress_4` (`completed_revision_id`)
CONSTRAINT `fk_lesson_progress_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_lesson_progress_2` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_lesson_progress_3` FOREIGN KEY (`last_revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_lesson_progress_4` FOREIGN KEY (`completed_revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_lesson_progress_1` CHECK ((((`is_completed` = 0) and (`completed_at` is null) and (`completion_method` is null) and (`completed_revision_id` is null)) or ((`is_completed` = 1) and (`completed_at` is not null) and (`completion_method` is not null) and (`completion_method` = _utf8mb4'manual') and (`completed_revision_id` is not null))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.17. `reviews`

Một rating/review mỗi enrollment; soft-delete và moderation
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `enrollment_id` | `bigint unsigned` | Không | UQ, FK | `NULL`  | Tham chiếu enrollments.id |
| `rating` | `tinyint unsigned` | Không | — | `NULL`  | rating |
| `comment` | `text` | Có | — | `NULL`  | comment |
| `status` | `varchar(24)` | Không | IX | `published`  | published / hidden / deleted |
| `deleted_at` | `datetime(6)` | Có | — | `NULL`  | deleted_at |
| `created_at` | `datetime(6)` | Không | IX | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_reviews_1` (`enrollment_id`)
KEY `ix_reviews_2` (`status`,`created_at`)
CONSTRAINT `fk_reviews_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_reviews_1` CHECK ((`status` in (_utf8mb4'published',_utf8mb4'hidden',_utf8mb4'deleted')))
CONSTRAINT `ck_reviews_2` CHECK ((`rating` between 1 and 5))
CONSTRAINT `ck_reviews_3` CHECK ((((`status` = _utf8mb4'deleted') and (`deleted_at` is not null)) or ((`status` <> _utf8mb4'deleted') and (`deleted_at` is null))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.18. `review_reports`

Báo cáo review, kết luận moderation
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `review_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu reviews.id |
| `user_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu users.id |
| `reason` | `text` | Không | — | `NULL`  | reason |
| `status` | `varchar(24)` | Không | IX | `pending`  | pending / resolved / dismissed |
| `resolved_by` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu users.id |
| `resolved_at` | `datetime(6)` | Có | — | `NULL`  | resolved_at |
| `resolution` | `text` | Có | — | `NULL`  | resolution |
| `created_at` | `datetime(6)` | Không | IX | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
KEY `ix_review_reports_1` (`status`,`created_at`)
KEY `fk_review_reports_1` (`review_id`)
KEY `fk_review_reports_2` (`user_id`)
KEY `fk_review_reports_3` (`resolved_by`)
CONSTRAINT `fk_review_reports_1` FOREIGN KEY (`review_id`) REFERENCES `reviews` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_review_reports_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_review_reports_3` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_review_reports_1` CHECK ((`status` in (_utf8mb4'pending',_utf8mb4'resolved',_utf8mb4'dismissed')))
CONSTRAINT `ck_review_reports_2` CHECK ((char_length(trim(`reason`)) > 0))
CONSTRAINT `ck_review_reports_3` CHECK ((((`status` = _utf8mb4'pending') and (`resolved_by` is null) and (`resolved_at` is null) and (`resolution` is null)) or ((`status` in (_utf8mb4'resolved',_utf8mb4'dismissed')) and (`resolved_by` is not null) and (`resolved_at` is not null) and (`resolution` is not null) and (char_length(trim(`resolution`)) > 0))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.19. `revenue_policies`

Global policy có version; không seed Admin giả
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `version` | `int unsigned` | Không | UQ | `NULL`  | version |
| `effective_from` | `datetime(6)` | Không | IX | `NULL`  | effective_from |
| `effective_to` | `datetime(6)` | Có | IX | `NULL`  | effective_to |
| `instructor_rate` | `decimal(9,6)` | Không | — | `NULL`  | instructor_rate |
| `basis_rule` | `varchar(50)` | Không | — | `NULL`  | net_paid_before_gateway_fee |
| `fee_bearer` | `varchar(24)` | Không | — | `NULL`  | platform |
| `fee_rule` | `varchar(50)` | Không | — | `NULL`  | platform_absorbs_gateway_fee |
| `rounding_rule` | `varchar(50)` | Không | — | `NULL`  | half_up_instructor_remainder_platform |
| `waiting_period_days` | `int unsigned` | Không | — | `NULL`  | waiting_period_days |
| `eligibility_basis` | `varchar(24)` | Không | — | `NULL`  | payment_verified_at |
| `approved_by` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu users.id |
| `approved_at` | `datetime(6)` | Không | — | `NULL`  | approved_at |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_revenue_policies_1` (`version`)
KEY `ix_revenue_policies_2` (`effective_from`,`effective_to`)
KEY `fk_revenue_policies_1` (`approved_by`)
CONSTRAINT `fk_revenue_policies_1` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_revenue_policies_1` CHECK ((`basis_rule` = _utf8mb4'net_paid_before_gateway_fee'))
CONSTRAINT `ck_revenue_policies_2` CHECK ((`fee_bearer` = _utf8mb4'platform'))
CONSTRAINT `ck_revenue_policies_3` CHECK ((`fee_rule` = _utf8mb4'platform_absorbs_gateway_fee'))
CONSTRAINT `ck_revenue_policies_4` CHECK ((`rounding_rule` = _utf8mb4'half_up_instructor_remainder_platform'))
CONSTRAINT `ck_revenue_policies_5` CHECK ((`eligibility_basis` = _utf8mb4'payment_verified_at'))
CONSTRAINT `ck_revenue_policies_6` CHECK ((`version` >= 1))
CONSTRAINT `ck_revenue_policies_7` CHECK ((`instructor_rate` between 0 and 1))
CONSTRAINT `ck_revenue_policies_8` CHECK (((`effective_to` is null) or (`effective_to` > `effective_from`)))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.20. `revenue_allocations`

Immutable recognized split, unique payment, eligibility snapshot
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `payment_id` | `bigint unsigned` | Không | UQ, FK | `NULL`  | Tham chiếu payments.id |
| `instructor_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu users.id |
| `policy_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu revenue_policies.id |
| `basis_amount` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng |
| `gateway_fee_amount` | `decimal(19,2)` | Có | — | `NULL`  | VND nguyên đồng |
| `instructor_rate` | `decimal(9,6)` | Không | — | `NULL`  | instructor_rate |
| `instructor_amount` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng |
| `platform_amount` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng |
| `rounding_delta` | `decimal(19,6)` | Không | — | `NULL`  | rounding_delta |
| `currency` | `char(3)` | Không | IX | `VND`  | currency |
| `recognized_at` | `datetime(6)` | Không | — | `NULL`  | recognized_at |
| `eligible_at` | `datetime(6)` | Không | IX | `NULL`  | eligible_at |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_revenue_allocations_1` (`payment_id`)
KEY `ix_revenue_allocations_2` (`instructor_id`,`currency`,`eligible_at`)
KEY `fk_revenue_allocations_3` (`policy_id`)
CONSTRAINT `fk_revenue_allocations_1` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_revenue_allocations_2` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_revenue_allocations_3` FOREIGN KEY (`policy_id`) REFERENCES `revenue_policies` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_revenue_allocations_1` CHECK ((((`basis_amount` % 1) = 0) and (`basis_amount` > 0)))
CONSTRAINT `ck_revenue_allocations_2` CHECK (((`gateway_fee_amount` is null) or (((`gateway_fee_amount` % 1) = 0) and (`gateway_fee_amount` >= 0))))
CONSTRAINT `ck_revenue_allocations_3` CHECK ((((`instructor_amount` % 1) = 0) and (`instructor_amount` >= 0)))
CONSTRAINT `ck_revenue_allocations_4` CHECK ((((`platform_amount` % 1) = 0) and (`platform_amount` >= 0)))
CONSTRAINT `ck_revenue_allocations_5` CHECK ((cast(`currency` as char charset binary) = cast(_utf8mb4'VND' as char charset binary)))
CONSTRAINT `ck_revenue_allocations_6` CHECK ((`instructor_rate` between 0 and 1))
CONSTRAINT `ck_revenue_allocations_7` CHECK (((`instructor_amount` + `platform_amount`) = `basis_amount`))
CONSTRAINT `ck_revenue_allocations_8` CHECK ((`instructor_amount` = round((`basis_amount` * `instructor_rate`),0)))
CONSTRAINT `ck_revenue_allocations_9` CHECK ((`rounding_delta` = (`instructor_amount` - (`basis_amount` * `instructor_rate`))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.21. `financial_adjustments`

Append-only corrections/fee confirmation/reversal
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `allocation_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu revenue_allocations.id |
| `reverses_id` | `bigint unsigned` | Có | UQ, FK | `NULL`  | Tham chiếu financial_adjustments.id |
| `idempotency_key` | `varchar(100)` | Không | UQ | `NULL`  | idempotency_key; collation utf8mb4_0900_bin |
| `kind` | `varchar(24)` | Không | — | `NULL`  | manual / reversal / gateway_fee_confirmation |
| `instructor_delta` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng có dấu |
| `platform_delta` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng có dấu |
| `basis_delta` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng có dấu |
| `gateway_fee_delta` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng có dấu |
| `reason` | `text` | Không | — | `NULL`  | reason |
| `approved_by` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu users.id |
| `approved_at` | `datetime(6)` | Không | — | `NULL`  | approved_at |
| `effective_at` | `datetime(6)` | Không | IX | `NULL`  | effective_at |
| `evidence_key` | `varchar(1024)` | Không | — | `NULL`  | evidence_key; collation utf8mb4_0900_bin |
| `evidence_hash` | `char(64)` | Không | — | `NULL`  | evidence_hash; collation utf8mb4_0900_bin |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_financial_adjustments_2` (`idempotency_key`)
UNIQUE KEY `uq_financial_adjustments_1` (`reverses_id`)
KEY `ix_financial_adjustments_3` (`allocation_id`,`effective_at`)
KEY `fk_financial_adjustments_3` (`approved_by`)
CONSTRAINT `fk_financial_adjustments_1` FOREIGN KEY (`allocation_id`) REFERENCES `revenue_allocations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_financial_adjustments_2` FOREIGN KEY (`reverses_id`) REFERENCES `financial_adjustments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_financial_adjustments_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_financial_adjustments_1` CHECK ((`kind` in (_utf8mb4'manual',_utf8mb4'reversal',_utf8mb4'gateway_fee_confirmation')))
CONSTRAINT `ck_financial_adjustments_2` CHECK (((`instructor_delta` % 1) = 0))
CONSTRAINT `ck_financial_adjustments_3` CHECK (((`platform_delta` % 1) = 0))
CONSTRAINT `ck_financial_adjustments_4` CHECK (((`basis_delta` % 1) = 0))
CONSTRAINT `ck_financial_adjustments_5` CHECK (((`gateway_fee_delta` % 1) = 0))
CONSTRAINT `ck_financial_adjustments_6` CHECK (((`instructor_delta` + `platform_delta`) = `basis_delta`))
CONSTRAINT `ck_financial_adjustments_7` CHECK ((((`kind` = _utf8mb4'reversal') and (`reverses_id` is not null)) or ((`kind` <> _utf8mb4'reversal') and (`reverses_id` is null))))
CONSTRAINT `ck_financial_adjustments_8` CHECK ((char_length(trim(`reason`)) > 0))
CONSTRAINT `ck_financial_adjustments_9` CHECK (((`kind` <> _utf8mb4'gateway_fee_confirmation') or ((`instructor_delta` = 0) and (`platform_delta` = 0) and (`basis_delta` = 0) and (`gateway_fee_delta` >= 0))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.
Triggers adjustments_no_self_insert AFTER INSERT và adjustments_no_self_update BEFORE UPDATE từ chối reverses_id=id. Exact reversal/cùng allocation và cycle dài do service kiểm.

## 4.22. `payouts`

Manual bank transfer cùng Admin, encrypted destination snapshot
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `instructor_id` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu users.id |
| `currency` | `char(3)` | Không | IX | `VND`  | currency |
| `environment` | `varchar(24)` | Không | UQ, IX | `NULL`  | sandbox / production |
| `payout_number` | `varchar(50)` | Không | UQ | `NULL`  | payout_number; collation utf8mb4_0900_bin |
| `idempotency_key` | `varchar(100)` | Không | UQ | `NULL`  | idempotency_key; collation utf8mb4_0900_bin |
| `amount` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng |
| `method` | `varchar(40)` | Không | UQ | `manual_bank_transfer`  | manual_bank_transfer |
| `channel_account` | `varchar(100)` | Không | UQ | `NULL`  | channel_account; collation utf8mb4_0900_bin |
| `external_reference` | `varchar(200)` | Có | UQ | `NULL`  | external_reference; collation utf8mb4_0900_bin |
| `destination_snapshot` | `text` | Không | — | `NULL`  | destination_snapshot |
| `status` | `varchar(24)` | Không | IX | `requested`  | requested / processing / unknown / succeeded / failed / cancelled |
| `created_by` | `bigint unsigned` | Không | IX, FK | `NULL`  | Tham chiếu users.id |
| `approved_at` | `datetime(6)` | Có | — | `NULL`  | approved_at |
| `confirmed_by` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu users.id |
| `confirmed_at` | `datetime(6)` | Có | — | `NULL`  | confirmed_at |
| `paid_at` | `datetime(6)` | Có | — | `NULL`  | paid_at |
| `evidence_key` | `varchar(1024)` | Có | — | `NULL`  | evidence_key; collation utf8mb4_0900_bin |
| `evidence_hash` | `char(64)` | Có | — | `NULL`  | evidence_hash; collation utf8mb4_0900_bin |
| `failure_reason` | `text` | Có | — | `NULL`  | failure_reason |
| `created_at` | `datetime(6)` | Không | IX | `NULL`  | UTC, ứng dụng ghi |
| `updated_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_payouts_1` (`payout_number`)
UNIQUE KEY `uq_payouts_2` (`idempotency_key`)
UNIQUE KEY `uq_payouts_3` (`environment`,`method`,`channel_account`,`external_reference`)
KEY `ix_payouts_4` (`instructor_id`,`environment`,`currency`,`status`,`created_at`)
KEY `fk_payouts_2` (`created_by`)
KEY `fk_payouts_3` (`confirmed_by`)
CONSTRAINT `fk_payouts_1` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_payouts_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_payouts_3` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_payouts_1` CHECK ((cast(`currency` as char charset binary) = cast(_utf8mb4'VND' as char charset binary)))
CONSTRAINT `ck_payouts_10` CHECK (((`status` = _utf8mb4'succeeded') or (`paid_at` is null)))
CONSTRAINT `ck_payouts_11` CHECK (((`status` not in (_utf8mb4'failed',_utf8mb4'cancelled')) or ((`failure_reason` is not null) and (char_length(trim(`failure_reason`)) > 0))))
CONSTRAINT `ck_payouts_2` CHECK ((`environment` in (_utf8mb4'sandbox',_utf8mb4'production')))
CONSTRAINT `ck_payouts_3` CHECK ((((`amount` % 1) = 0) and (`amount` > 0)))
CONSTRAINT `ck_payouts_4` CHECK ((`method` = _utf8mb4'manual_bank_transfer'))
CONSTRAINT `ck_payouts_5` CHECK ((`status` in (_utf8mb4'requested',_utf8mb4'processing',_utf8mb4'unknown',_utf8mb4'succeeded',_utf8mb4'failed',_utf8mb4'cancelled')))
CONSTRAINT `ck_payouts_6` CHECK (((`confirmed_by` is null) or (`confirmed_by` = `created_by`)))
CONSTRAINT `ck_payouts_7` CHECK (((`status` not in (_utf8mb4'processing',_utf8mb4'unknown',_utf8mb4'succeeded')) or (`approved_at` is not null)))
CONSTRAINT `ck_payouts_8` CHECK ((((`confirmed_by` is null) and (`confirmed_at` is null)) or ((`confirmed_by` is not null) and (`confirmed_at` is not null))))
CONSTRAINT `ck_payouts_9` CHECK (((`status` <> _utf8mb4'succeeded') or ((`confirmed_by` is not null) and (`confirmed_at` is not null) and (`paid_at` is not null) and (`external_reference` is not null) and (char_length(trim(`external_reference`)) > 0) and (`evidence_key` is not null) and (`evidence_hash` is not null))))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.23. `payout_items`

Partial payouts; reservation derived từ payout state
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `payout_id` | `bigint unsigned` | Không | UQ, FK | `NULL`  | Tham chiếu payouts.id |
| `allocation_id` | `bigint unsigned` | Không | UQ, IX, FK | `NULL`  | Tham chiếu revenue_allocations.id |
| `amount` | `decimal(19,2)` | Không | — | `NULL`  | VND nguyên đồng |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_payout_items_1` (`payout_id`,`allocation_id`)
KEY `fk_payout_items_2` (`allocation_id`)
CONSTRAINT `fk_payout_items_1` FOREIGN KEY (`payout_id`) REFERENCES `payouts` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_payout_items_2` FOREIGN KEY (`allocation_id`) REFERENCES `revenue_allocations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_payout_items_1` CHECK ((((`amount` % 1) = 0) and (`amount` > 0)))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 4.24. `audit_logs`

Một audit trail có typed context; không nguồn số dư
| Column | MySQL type | Nullable | Key | Default / Extra | Description |
| --- | --- | --- | --- | --- | --- |
| `id` | `bigint unsigned` | Không | PK | `NULL` auto_increment | PK; BIGINT tự tăng hoặc session opaque string |
| `actor_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu users.id |
| `action` | `varchar(80)` | Không | IX | `NULL`  | action |
| `idempotency_key` | `varchar(100)` | Không | UQ | `NULL`  | idempotency_key; collation utf8mb4_0900_bin |
| `correlation_key` | `varchar(100)` | Có | IX | `NULL`  | correlation_key; collation utf8mb4_0900_bin |
| `subject_user_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu users.id |
| `category_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu categories.id |
| `course_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu courses.id |
| `revision_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu course_revisions.id |
| `submission_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu course_submissions.id |
| `order_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu orders.id |
| `payment_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu payments.id |
| `notification_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu payment_notifications.id |
| `enrollment_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu enrollments.id |
| `grant_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu enrollment_grants.id |
| `lesson_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu lessons.id |
| `review_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu reviews.id |
| `report_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu review_reports.id |
| `policy_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu revenue_policies.id |
| `allocation_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu revenue_allocations.id |
| `adjustment_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu financial_adjustments.id |
| `payout_id` | `bigint unsigned` | Có | IX, FK | `NULL`  | Tham chiếu payouts.id |
| `from_status` | `varchar(24)` | Có | — | `NULL`  | from_status |
| `to_status` | `varchar(24)` | Có | — | `NULL`  | to_status |
| `reason` | `text` | Có | — | `NULL`  | reason |
| `evidence_key` | `varchar(1024)` | Có | — | `NULL`  | evidence_key; collation utf8mb4_0900_bin |
| `before_data` | `json` | Có | — | `NULL`  | before_data |
| `after_data` | `json` | Có | — | `NULL`  | after_data |
| `occurred_at` | `datetime(6)` | Không | IX | `NULL`  | occurred_at |
| `created_at` | `datetime(6)` | Không | — | `NULL`  | UTC, ứng dụng ghi |

**PK / Unique / Index / FK / CHECK (khai báo thực):**

```sql
PRIMARY KEY (`id`)
UNIQUE KEY `uq_audit_logs_1` (`idempotency_key`)
KEY `ix_audit_logs_2` (`action`,`occurred_at`)
KEY `ix_audit_logs_3` (`course_id`,`occurred_at`)
KEY `ix_audit_logs_4` (`actor_id`,`occurred_at`)
KEY `ix_audit_logs_5` (`correlation_key`)
KEY `fk_audit_logs_2` (`subject_user_id`)
KEY `fk_audit_logs_3` (`category_id`)
KEY `fk_audit_logs_5` (`revision_id`)
KEY `fk_audit_logs_6` (`submission_id`)
KEY `fk_audit_logs_7` (`order_id`)
KEY `fk_audit_logs_8` (`payment_id`)
KEY `fk_audit_logs_9` (`notification_id`)
KEY `fk_audit_logs_10` (`enrollment_id`)
KEY `fk_audit_logs_11` (`grant_id`)
KEY `fk_audit_logs_12` (`lesson_id`)
KEY `fk_audit_logs_13` (`review_id`)
KEY `fk_audit_logs_14` (`report_id`)
KEY `fk_audit_logs_15` (`policy_id`)
KEY `fk_audit_logs_16` (`allocation_id`)
KEY `fk_audit_logs_17` (`adjustment_id`)
KEY `fk_audit_logs_18` (`payout_id`)
CONSTRAINT `fk_audit_logs_1` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_10` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_11` FOREIGN KEY (`grant_id`) REFERENCES `enrollment_grants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_12` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_13` FOREIGN KEY (`review_id`) REFERENCES `reviews` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_14` FOREIGN KEY (`report_id`) REFERENCES `review_reports` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_15` FOREIGN KEY (`policy_id`) REFERENCES `revenue_policies` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_16` FOREIGN KEY (`allocation_id`) REFERENCES `revenue_allocations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_17` FOREIGN KEY (`adjustment_id`) REFERENCES `financial_adjustments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_18` FOREIGN KEY (`payout_id`) REFERENCES `payouts` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_2` FOREIGN KEY (`subject_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_3` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_4` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_5` FOREIGN KEY (`revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_6` FOREIGN KEY (`submission_id`) REFERENCES `course_submissions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_7` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_8` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `fk_audit_logs_9` FOREIGN KEY (`notification_id`) REFERENCES `payment_notifications` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
CONSTRAINT `ck_audit_logs_1` CHECK ((char_length(trim(`action`)) > 0))
CONSTRAINT `ck_audit_logs_2` CHECK (((`subject_user_id` is not null) or (`category_id` is not null) or (`course_id` is not null) or (`revision_id` is not null) or (`submission_id` is not null) or (`order_id` is not null) or (`payment_id` is not null) or (`notification_id` is not null) or (`enrollment_id` is not null) or (`grant_id` is not null) or (`lesson_id` is not null) or (`review_id` is not null) or (`report_id` is not null) or (`policy_id` is not null) or (`allocation_id` is not null) or (`adjustment_id` is not null) or (`payout_id` is not null)))
```
FK nullable: child có0..1parent; NOT NULL: đúng1parent. Parent có0..Nchildren, trừ FK child unique thì0..1. Những ràng buộc cross-row/service bổ sung ở phần5.

## 5. Quan hệ và ràng buộc service bắt buộc

| Luồng | DB bảo vệ | Service/transaction phải bảo vệ khi triển khai tiếp |
| --- | --- | --- |
| Course public | Composite FK course/revision cùng course | Pointer chỉ revision đã approved; submit khóa course/version; snapshot immutable; không withdrawal; pending không overwrite public |
| Nội dung | Section/course composite FK; thứ tự unique | Lesson và asset trong JSON snapshot thuộc course; object bytes/version immutable; archive không xóa file đã publish; reorder trong một khóa course |
| Enrollment/grant | UQ user/course, UQ grant/enrollment, paid có payment, free không payment | Cấp enrollment+grant+audit nguyên tử; paid phải winning verified settlement đúng user/course; free phải giá0; role không cắt entitlement |
| Revoke/restore | revoked_at/by/revocation_reason cùng NULL hoặc cùng có giá trị | Cùng grantID; chỉ thay lifecycle; audit actor/reason mỗi lần, provenance không đổi; giữ progress |
| Order/payment | Một course/order, same-order settled FK, scoped unique provider identity, tiền nguyên, TTL30phút | Verify chữ ký/merchant/env/amount; một winner; success muộn luôn required manual reconciliation, kể cả provider_paid_at trước hạn; không grant/allocation tự động |
| Reconciliation | resolved cần actor/time/outcome/reference | Chỉ Admin; kết luận đúng chứng cứ; settled chỉ khi chưa winner/quyền trùng; không refund workflow |
| Revenue | Unique payment, conservation, half-up và delta CHECK | Payment settled đủ điều kiện, basis/instructor đúng order, policy theo first verified-success,7ngày eligibility; policy không overlap |
| Adjustments | Integer/balance checks, unique key/reverses | Cùng allocation, reversal exact negative4delta; không đảo reversal/cycle; một fee confirmation hiệu lực, gồm0; không sửa facts |
| Payout | UQ operation/reference và cặp item; sameAdmin; approval/proof checks | Tổng items=amount, cùng instructor/env/currency, đã đủ hạn, không vượt khả dụng; mọi writer tiền khóa cùng Instructor; unknown giữ reserve |
| Progress/review | Unique enrollment/lesson và review/enrollment; completion manual; rating1–5 | Lesson/revision thuộc course và snapshot hiện hành; stale reject; current grant/started mới viết review; percent derived; hidden không tự gỡ |
| Audit | Typed FKs, unique event key, ít nhất một context | Action allowlist và context phù hợp, actor/role/subject đúng; ghi cùng transaction; redact secrets, không heartbeat log |

**Quan trọng:** FK không thể chứng minh payment đã đủ điều kiện cấp quyền; CHECK không bảo vệ SUM nhiều payout hoặc authorization. Migration hiện tại không triển khai services/Policies nên chưa thể tuyên bố hệ thống đã chặn toàn bộ race, late-grant hoặc mutation lịch sử. Không tạo trigger giả cho các nghiệp vụ này.

Lock order: policy mutex nếu cần → users liên quan theo ID tăng dần (Instructor là mutex sổ tiền) → course → order/payments → enrollment/grant hoặc allocations → payout/items. Tính balance bằng current reads sau mutex, hoặc transaction READ COMMITTED; không snapshot stale. Không HTTP/S3/bank trong transaction có retry. Audit failure rollback cả domain change. Callback delivery và business key đều phải idempotent; unique violation chỉ là retry nếu cùng nội dung.

Balance theo nghiệp vụ: E+D−P=N; R gồm requested/processing/unknown; w_i=earning_i−paid_i−reserved_i; T tổng w đủ hạn; A=max(0,min(N−R,T)) khi không có ngoại lệ âm chặn chi. Âm vẫn hiện trên báo cáo. Items giữ nguyên khi payout thất bại; không xóa để nhả tiền. Query aggregate adjustments và items riêng trước JOIN để không nhân tiền.

## 6. Snapshot nội dung và lịch sử

content_snapshot chứa schema_version=1, short_description/description/objectives/prerequisites nullable, sections[] (section_id/title/description/order_index/lessons[]), lessons[] (lesson_id/title/content/media_type/duration/order_index/assets[]), assets[] (asset_id/kind/storage_disk/object_key/object_version/original_name/mime_type/size_bytes/sha256/order_index). ID lớn serialize chuỗi số; arrays giữ đúng thứ tự; builder kiểm membership/unique IDs. Metadata public title/category/level/thumbnail nằm trên revision để lọc; không dùng draft cho catalog.

Hash canonical UTF-8 envelope gồm revision metadata và snapshot: sort object keys đệ quy, giữ thứ tự arrays, không float; builder/reader dùng cùng thuật toán. Không signed URL hoặc giá order trong snapshot. Publish thay pointer, không overwrite JSON cũ. Minor giữ lessonID, major tạo lessonID mới; progress cũ giữ nhưng phần trăm chỉ đếm tập lesson current. Không certificate.

Facts revisions/allocations/adjustments/items/audit được coi bất biến tại application và quyền DB runtime khi triển khai. Có created_at đơn lẻ không tự ngăn UPDATE/DELETE bằng SQL. Grant chỉ bất biến provenance, lifecycle revoke/restore mutable. Submissions/payments/payouts có lifecycle audit, không gọi toàn row là append-only.

## 7. Migration và Laravel

Sáu migrations cũ đã applied được giữ nguyên. Thứ tự mới: reset tokens → sessions → sections → lessons → assets → submissions → orders → payments → inbox → enrollment → grant → progress → review → report → policy → allocation → adjustment → payout → items → audit → settlementFK/currency. Courses/revisions và vòng public pointer có sẵn. Vòng order/payment chỉ gắn sau hai bảng tồn tại; down tháo FK trước drop parent.

Không dùng migrate:fresh trên database phát triển. Rollback DROP trong down là phá dữ liệu và chỉ kiểm trên test disposable; production dùng forward fix có backup. MySQL DDL nhiều statement không atomic toàn migration: nếu lỗi phải kiểm SHOW CREATE trước retry, không xóa dữ liệu để né lỗi. Category migration cũ thêm required fields có thể cần backfill ở môi trường khác nếu chưa applied và bảng đã có dữ liệu; môi trường hiện tại đã applied, bốn bảng cũ được kiểm không có row trước lần bổ sung này.

Eloquent PK đơn; LessonProgress khai báo table lesson_progress. Course belongsTo publishedRevision, hasMany revisions; revision hasOne submission; Order hasMany payments và belongsTo settledPayment; Enrollment hasOne grant/review, hasMany progress; Payout hasMany items; Allocation hasMany adjustments/items. *_by là belongsTo User với FK tường minh. Decimal casts string; JSON array; datetime immutable UTC6; encrypted destination_snapshot TEXT; SoftDeletes đúng3bảng. Trạng thái backed enums dùng cùng backing strings CHECK. Không tạo models/services ở task migration này.

Session table là hạ tầng sẵn cho database driver; runtime file session vẫn hợp lệ. Không đổi session driver. Không thêm token/jobs/cache tables khi không có nhu cầu. Auth code/User model hiện chưa triển khai trở lại; schema không thay việc đó.

## 8. Kiểm chứng và giới hạn

21 migrations bổ sung đã áp dụng thành công vào learnova sau khi kiểm thử trên learnova_test. Metadata learnova xác nhận24bảng/322cột. Cả21down() mới đã rollback và migrate lại thành công trên database test; không rollback learnova. Pest:21tests/50assertions pass; Pint pass. DDL đã chạy trên learnova_test MySQL8.4; kiểm thử bằng Pest về grant/progress, money/deadline, scoped payment keys, reconciliation metadata, exact rounding, known-zero fee, partial payout/sameAdmin, review/audit và nội dung/submission. Các test schema dùng query builder theo convention hiện có vì domain models chưa có; không dựng model/factory giả chỉ để test DDL. Test không thay thế kiểm thử services/concurrency khi triển khai giai đoạn sau.

CI đã thống nhất database learnova_test với phpunit.xml. Database test tách biệt learnova; không sửa .env. Không seed policy/admin thiếu chứng cứ. Sau migrations vẫn cần models, transaction services, Policies, provider verification và UAT để đáp ứng toàn bộ nghiệp vụ.

Tham chiếu API kỹ thuật: [Laravel12 migrations](https://laravel.com/docs/12.x/migrations), [MySQL8.4 CHECK constraints](https://dev.mysql.com/doc/refman/8.4/en/create-table-check-constraints.html). Các nguồn này chỉ xác minh cách triển khai DDL, không quyết định nghiệp vụ Learnova.

