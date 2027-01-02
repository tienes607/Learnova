# Database Relationships — Learnova

Tra các khóa ngoại của MySQL 8.4 theo [migrations](../../database/migrations). Mỗi dòng mô tả một ràng buộc vật lý, kể cả khi một cột tham gia cả khóa đơn lẫn khóa ghép.
Cột cho phép NULL liệt kê các thành phần có thể bỏ trống ở bảng con. ON DELETE và ON UPDATE mô tả hành vi khi xóa hoặc đổi khóa ở bảng cha.

## Tài khoản và danh mục

| Bảng con | Cột khóa ngoại | Bảng cha và cột đích | Cột con cho phép NULL | ON DELETE | ON UPDATE |
|---|---|---|---|---|---|
| `sessions` | `user_id` | `users(id)` | `user_id` | CASCADE | RESTRICT |
| `admin_alert_reads` | `user_id` | `users(id)` | — | CASCADE | RESTRICT |
| `users` | `role` | `roles(code)` | — | RESTRICT | RESTRICT |
| `role_permissions` | `role` | `roles(code)` | — | RESTRICT | RESTRICT |
| `role_permissions` | `permission` | `permissions(code)` | — | RESTRICT | RESTRICT |
| `categories` | `parent_id` | `categories(id)` | `parent_id` | RESTRICT | RESTRICT |

## Khóa học, nội dung và kiểm duyệt

| Bảng con | Cột khóa ngoại | Bảng cha và cột đích | Cột con cho phép NULL | ON DELETE | ON UPDATE |
|---|---|---|---|---|---|
| `courses` | `blocked_by` | `users(id)` | `blocked_by` | RESTRICT | NO ACTION |
| `courses` | `category_id` | `categories(id)` | — | RESTRICT | NO ACTION |
| `courses` | `instructor_id` | `users(id)` | — | RESTRICT | NO ACTION |
| `courses` | `id, published_revision_id` | `course_revisions(course_id, id)` | `published_revision_id` | RESTRICT | RESTRICT |
| `sections` | `course_id` | `courses(id)` | — | RESTRICT | RESTRICT |
| `lessons` | `section_id` | `sections(id)` | — | RESTRICT | RESTRICT |
| `lessons` | `course_id` | `courses(id)` | — | RESTRICT | RESTRICT |
| `lessons` | `section_id, course_id` | `sections(id, course_id)` | — | RESTRICT | RESTRICT |
| `lesson_assets` | `lesson_id` | `lessons(id)` | — | RESTRICT | RESTRICT |
| `course_revisions` | `category_id` | `categories(id)` | — | RESTRICT | NO ACTION |
| `course_revisions` | `course_id` | `courses(id)` | — | RESTRICT | NO ACTION |
| `course_revisions` | `created_by` | `users(id)` | — | RESTRICT | NO ACTION |
| `course_submissions` | `course_id` | `courses(id)` | — | RESTRICT | RESTRICT |
| `course_submissions` | `revision_id` | `course_revisions(id)` | — | RESTRICT | RESTRICT |
| `course_submissions` | `submitted_by` | `users(id)` | — | RESTRICT | RESTRICT |
| `course_submissions` | `reviewed_by` | `users(id)` | `reviewed_by` | RESTRICT | RESTRICT |
| `course_submissions` | `course_id, revision_id` | `course_revisions(course_id, id)` | — | RESTRICT | RESTRICT |

## Ghi danh, học tập và đánh giá

| Bảng con | Cột khóa ngoại | Bảng cha và cột đích | Cột con cho phép NULL | ON DELETE | ON UPDATE |
|---|---|---|---|---|---|
| `enrollments` | `user_id` | `users(id)` | — | RESTRICT | RESTRICT |
| `enrollments` | `course_id` | `courses(id)` | — | RESTRICT | RESTRICT |
| `enrollment_grants` | `enrollment_id` | `enrollments(id)` | — | RESTRICT | RESTRICT |
| `enrollment_grants` | `payment_id` | `payments(id)` | `payment_id` | RESTRICT | RESTRICT |
| `enrollment_grants` | `granted_revision_id` | `course_revisions(id)` | — | RESTRICT | RESTRICT |
| `enrollment_grants` | `revoked_by` | `users(id)` | `revoked_by` | RESTRICT | RESTRICT |
| `lesson_progress` | `enrollment_id` | `enrollments(id)` | — | RESTRICT | RESTRICT |
| `lesson_progress` | `lesson_id` | `lessons(id)` | — | RESTRICT | RESTRICT |
| `lesson_progress` | `last_revision_id` | `course_revisions(id)` | `last_revision_id` | RESTRICT | RESTRICT |
| `lesson_progress` | `completed_revision_id` | `course_revisions(id)` | `completed_revision_id` | RESTRICT | RESTRICT |
| `reviews` | `enrollment_id` | `enrollments(id)` | — | RESTRICT | RESTRICT |
| `review_reports` | `review_id` | `reviews(id)` | — | RESTRICT | RESTRICT |
| `review_reports` | `user_id` | `users(id)` | — | RESTRICT | RESTRICT |
| `review_reports` | `resolved_by` | `users(id)` | `resolved_by` | RESTRICT | RESTRICT |

## Đơn hàng và thanh toán

| Bảng con | Cột khóa ngoại | Bảng cha và cột đích | Cột con cho phép NULL | ON DELETE | ON UPDATE |
|---|---|---|---|---|---|
| `orders` | `user_id` | `users(id)` | — | RESTRICT | RESTRICT |
| `orders` | `course_id` | `courses(id)` | — | RESTRICT | RESTRICT |
| `orders` | `instructor_id` | `users(id)` | — | RESTRICT | RESTRICT |
| `orders` | `purchased_revision_id` | `course_revisions(id)` | — | RESTRICT | RESTRICT |
| `orders` | `course_id, purchased_revision_id` | `course_revisions(course_id, id)` | — | RESTRICT | RESTRICT |
| `orders` | `id, settled_payment_id` | `payments(order_id, id)` | `settled_payment_id` | RESTRICT | RESTRICT |
| `payments` | `order_id` | `orders(id)` | — | RESTRICT | RESTRICT |
| `payments` | `reconciled_by` | `users(id)` | `reconciled_by` | RESTRICT | RESTRICT |
| `payments` | `assigned_admin_id` | `users(id)` | `assigned_admin_id` | RESTRICT | RESTRICT |
| `payment_notifications` | `payment_id` | `payments(id)` | `payment_id` | RESTRICT | RESTRICT |
| `payment_notifications` | `payout_id` | `payouts(id)` | `payout_id` | RESTRICT | RESTRICT |

Một đơn có thể có nhiều lần thanh toán. Khóa ghép trên `orders(id, settled_payment_id)` bảo đảm giao dịch được chốt thuộc chính đơn đó. Khi tạo đơn, `settled_payment_id` có thể để NULL. Khóa ghép trên `course_id, purchased_revision_id` buộc phiên bản đã mua thuộc đúng khóa học.

## Chia doanh thu và chi trả

| Bảng con | Cột khóa ngoại | Bảng cha và cột đích | Cột con cho phép NULL | ON DELETE | ON UPDATE |
|---|---|---|---|---|---|
| `revenue_policies` | `approved_by` | `users(id)` | — | RESTRICT | RESTRICT |
| `revenue_allocations` | `payment_id` | `payments(id)` | — | RESTRICT | RESTRICT |
| `revenue_allocations` | `instructor_id` | `users(id)` | — | RESTRICT | RESTRICT |
| `revenue_allocations` | `policy_id` | `revenue_policies(id)` | — | RESTRICT | RESTRICT |
| `financial_adjustments` | `allocation_id` | `revenue_allocations(id)` | — | RESTRICT | RESTRICT |
| `financial_adjustments` | `reverses_id` | `financial_adjustments(id)` | `reverses_id` | RESTRICT | RESTRICT |
| `financial_adjustments` | `approved_by` | `users(id)` | — | RESTRICT | RESTRICT |
| `payouts` | `instructor_id` | `users(id)` | — | RESTRICT | RESTRICT |
| `demo_wallets` | `instructor_id` | `users(id)` | `instructor_id` | RESTRICT | RESTRICT |
| `payouts` | `created_by` | `users(id)` | — | RESTRICT | RESTRICT |
| `payouts` | `assigned_admin_id` | `users(id)` | `assigned_admin_id` | RESTRICT | RESTRICT |
| `payouts` | `confirmed_by` | `users(id)` | `confirmed_by` | RESTRICT | RESTRICT |
| `payout_items` | `payout_id` | `payouts(id)` | — | RESTRICT | RESTRICT |
| `payout_items` | `allocation_id` | `revenue_allocations(id)` | — | RESTRICT | RESTRICT |

## Nhật ký

| Bảng con | Cột khóa ngoại | Bảng cha và cột đích | Cột con cho phép NULL | ON DELETE | ON UPDATE |
|---|---|---|---|---|---|
| `audit_logs` | `actor_id` | `users(id)` | `actor_id` | RESTRICT | RESTRICT |
| `audit_logs` | `enrollment_id` | `enrollments(id)` | `enrollment_id` | RESTRICT | RESTRICT |
| `audit_logs` | `grant_id` | `enrollment_grants(id)` | `grant_id` | RESTRICT | RESTRICT |
| `audit_logs` | `lesson_id` | `lessons(id)` | `lesson_id` | RESTRICT | RESTRICT |
| `audit_logs` | `review_id` | `reviews(id)` | `review_id` | RESTRICT | RESTRICT |
| `audit_logs` | `report_id` | `review_reports(id)` | `report_id` | RESTRICT | RESTRICT |
| `audit_logs` | `policy_id` | `revenue_policies(id)` | `policy_id` | RESTRICT | RESTRICT |
| `audit_logs` | `allocation_id` | `revenue_allocations(id)` | `allocation_id` | RESTRICT | RESTRICT |
| `audit_logs` | `adjustment_id` | `financial_adjustments(id)` | `adjustment_id` | RESTRICT | RESTRICT |
| `audit_logs` | `payout_id` | `payouts(id)` | `payout_id` | RESTRICT | RESTRICT |
| `audit_logs` | `subject_user_id` | `users(id)` | `subject_user_id` | RESTRICT | RESTRICT |
| `audit_logs` | `category_id` | `categories(id)` | `category_id` | RESTRICT | RESTRICT |
| `audit_logs` | `course_id` | `courses(id)` | `course_id` | RESTRICT | RESTRICT |
| `audit_logs` | `revision_id` | `course_revisions(id)` | `revision_id` | RESTRICT | RESTRICT |
| `audit_logs` | `submission_id` | `course_submissions(id)` | `submission_id` | RESTRICT | RESTRICT |
| `audit_logs` | `order_id` | `orders(id)` | `order_id` | RESTRICT | RESTRICT |
| `audit_logs` | `payment_id` | `payments(id)` | `payment_id` | RESTRICT | RESTRICT |
| `audit_logs` | `notification_id` | `payment_notifications(id)` | `notification_id` | RESTRICT | RESTRICT |

Các tham chiếu audit cho phép NULL khi tạo sự kiện. Khi giá trị đã trỏ tới một bản ghi, RESTRICT bảo vệ liên kết đó khi bản ghi cha bị xóa cứng.

## Tính duy nhất và quan hệ logic

- Mỗi cặp học viên và khóa học có tối đa một bản ghi `enrollments`. Một ghi danh có tối đa một grant và một review. Một payment có tối đa một grant có trả phí và một phân bổ doanh thu.
- Một revision có tối đa một submission. Một điều chỉnh có tối đa một điều chỉnh đảo ngược trỏ đến nó. Mỗi cặp payout và allocation được xuất hiện một lần trong `payout_items`.
- `password_reset_tokens.email` là khóa chính. `notifications.notifiable_type` và `notifiable_id` mô tả quan hệ đa hình của Laravel. Các liên kết logic này không có khóa ngoại vật lý.

Tra [schema theo bảng](schema.md) để xem đầy đủ các khóa duy nhất.
