# Quy tắc dữ liệu Learnova

Các giá trị lưu trong MySQL và các điều kiện dưới đây được đối chiếu với [migrations](../../database/migrations). [Schema](schema.md) ghi kiểu, giá trị mặc định và nullability. [Relationships](relationships.md) ghi các khóa ngoại. Mã FR xác định yêu cầu nghiệp vụ cho luồng xử lý.

## Tài khoản, khóa học và kiểm duyệt

| Trường | Giá trị lưu và ý nghĩa | Nơi kiểm soát |
|---|---|---|
| `users.role` | `student` (học viên), `instructor` (giảng viên), `admin` (quản trị viên) | `ck_users_role` |
| `users.status` | `active` (hoạt động), `locked` (bị khóa) | `ck_users_status` |
| `courses.status` | `draft` (nháp), `published` (công khai), `unpublished` (đã ngừng công khai) | `ck_courses_status` |
| `courses.level` và `course_revisions.level` | Có thể để NULL. Các giá trị có tên là `beginner`, `intermediate`, `advanced`. | `ck_courses_level`, `ck_course_revisions_level` |
| `course_submissions.status` | `pending`, `approved`, `rejected`. Bản gửi đang chờ có các trường duyệt để NULL. Khi ra quyết định phải ghi người duyệt và thời điểm duyệt. Từ chối phải có lý do. | `ck_course_submissions_1` đến `_3` |
| `lessons.media_type` | `video`, `text` | `ck_lessons_1` |
| `lesson_assets.kind` | `video`, `document` | `ck_lesson_assets_1` |

Giá khóa học là số nguyên VND từ 0 trở lên. Nếu có giá ưu đãi, giá này phải dương, nguyên và nhỏ hơn giá niêm yết. Bản công khai cần `published_revision_id` thuộc chính khóa học. Thông tin chặn gồm `blocked_at`, `blocked_by`, `block_reason` và phải được ghi đủ cùng nhau. Quyết định duyệt nằm ở bản gửi. Trong luồng duyệt hiện tại, service ghi bản gửi `approved` và công khai revision tương ứng trong cùng giao dịch. [Migration khóa học](../../database/migrations/2026_11_10_102000_create_courses_table.php) · [CourseGovernance](../../app/Services/CourseGovernance.php)

## Đơn hàng, hạn thanh toán và xác minh

| Quy tắc | Hành vi | Nơi kiểm soát |
|---|---|---|
| FR-20/BR01 | Đơn mới có trạng thái mặc định `pending`. Hạn thanh toán bằng chính xác `created_at + 60 phút`, giữ cả phần microsecond. Quyết định ngày 01/12/2026 áp dụng cả cho đơn đã lưu. | Default của `orders.status` và `ck_orders_8`. [FR-20](../use-cases/FR-20.md) · [Migration thời hạn](../../database/migrations/2026_12_01_050836_extend_order_payment_deadline_to_sixty_minutes.php) |
| FR-20/BR02 | Chốt giá lúc đặt hàng. Khi mua lại cùng khóa học, chỉ hủy đơn cũ của cùng người mua khi xác định rõ là chưa thanh toán. Kiểm tra lần thanh toán đang xử lý hoặc chưa xác định trước khi hủy đơn còn `pending`. | Luồng mua hàng theo [FR-20](../use-cases/FR-20.md) |
| Trạng thái đơn | `pending`, `paid`, `cancelled`, `expired`. Đơn đã trả phải có `settled_payment_id` và `paid_at`. Đơn đã hủy hoặc hết hạn phải ghi mốc sự kiện tương ứng. | `ck_orders_5`, `ck_orders_7`, `ck_orders_9` và FK chốt thanh toán |
| Giá trị đơn | `amount = list_price − discount_amount`. Giá gốc và số phải trả dương, giảm giá từ 0 đến dưới giá gốc, các giá trị là số nguyên VND. Người mua phải khác giảng viên. | `ck_orders_1` đến `_4`, `ck_orders_6`, `ck_orders_10` |
| Yêu cầu tạo đơn | `checkout_key` duy nhất trong phạm vi `user_id`. | `uq_orders_2` |
| FR-22 | Hết hạn đơn và kết quả của giao dịch là hai sự kiện riêng. Thành công đến muộn cần đối soát trước khi ghi nhận thêm quyền học hoặc doanh thu. | Luồng nghiệp vụ [FR-22](../use-cases/FR-22.md) |

`expires_at` là hạn theo chính sách. `expired_at` là thời điểm đã ghi nhận đơn hết hạn. Migration cập nhật hạn đã lưu và bảo toàn trạng thái cùng các mốc thanh toán, hủy và hết hạn đã xảy ra.

| Trường | Giá trị lưu | Nơi kiểm soát |
|---|---|---|
| `payments.provider` và `environment` | Cổng mặc định `vnpay`. Dữ liệu lịch sử giữ giá trị `momo`. Môi trường `sandbox` hoặc `production`. | `ck_payments_provider`, `ck_payments_2` |
| `payments.status` | `pending`, `processing`, `unknown`, `succeeded`, `failed` | `ck_payments_5` |
| `payments.verification_source` | NULL trước xác minh, hoặc `ipn`, `query`, `reconciliation` | `ck_payments_6` |
| `payments.reconciliation_status` | `none`, `required`, `resolved` | `ck_payments_7` |
| `payments.reconciliation_outcome` | NULL hoặc `settled`, `confirmed_failed`, `duplicate_resolved_external`, `reversal_resolved_external`, `no_change` | `ck_payments_10` |
| `payment_notifications.source` | `ipn`, `query`, `reconciliation` | `ck_payment_notifications_2` |
| `payment_notifications.verification_status` | `received`, `valid`, `invalid` | `ck_payment_notifications_3` |
| `payment_notifications.processing_status` | `pending`, `applied`, `rejected` | `ck_payment_notifications_4` |

Payment thành công cần thời điểm xác minh, thời điểm thành công, mã giao dịch của cổng và nguồn xác minh. Đối soát `resolved` cần người xử lý, thời điểm, kết quả và tham chiếu. [Migration payments](../../database/migrations/2026_11_17_120008_create_payments_table.php)

### IPN gửi lặp

1. Nhận diện lần gửi bằng khóa duy nhất `(provider, environment, merchant_account, delivery_key)`. `payload_hash` là checksum của nội dung nhận được.
2. Khi gặp lại cùng khóa, đọc bản ghi đã lưu. Nếu đã `applied`, dùng kết quả đã ghi. Nếu còn `pending`, tiếp tục xử lý trên cùng bản ghi và kiểm soát các lần xử lý đồng thời. Bản ghi `rejected` lưu lý do từ chối.
3. Chỉ chuyển sang `applied` sau khi xác minh `valid`, ghi `processed_at` và khớp đúng một trong hai cột `payment_id` hoặc `payout_id` theo [ràng buộc đích nhận](../../database/migrations/2026_12_11_144811_enable_vnpay_sandbox_payouts.php). Khi mua khóa học, kiểm tra mã đơn và số tiền theo FR-21. Callback phía trình duyệt chỉ phục vụ hiển thị.
4. Luồng ghi nhận phải cấp quyền và phân bổ doanh thu một lần cho mỗi payment đủ điều kiện. Khóa duy nhất trên `enrollment_grants.payment_id` và `revenue_allocations.payment_id` bảo vệ dữ liệu khi có nhiều thông báo cho cùng giao dịch.

Yêu cầu luồng nằm ở [FR-21](../use-cases/FR-21.md) và [FR-100](../use-cases/FR-100.md). Các trạng thái lưu, khóa nhận diện và điều kiện ghi dữ liệu nằm ở [migration thông báo](../../database/migrations/2026_11_17_120009_create_payment_notifications_table.php).

## Ghi danh, tiến độ và đánh giá

| Quy tắc | Điều kiện | Nơi kiểm soát |
|---|---|---|
| Một ghi danh cho mỗi học viên và khóa học | Duy nhất `(user_id, course_id)`. Trạng thái thu hồi quyền thuộc grant. | `uq_enrollments_1` |
| Nguồn cấp quyền | `paid` cần `payment_id`. `free` yêu cầu `payment_id` bằng NULL. Mỗi enrollment có tối đa một grant. Mỗi cặp `(source, source_key)` chỉ xuất hiện một lần. | `ck_enrollment_grants_1`, `_2` và các khóa duy nhất của bảng |
| Thu hồi quyền | Ghi cùng nhau `revoked_at`, `revoked_by` và lý do khác rỗng. | `ck_enrollment_grants_3`, `_4` |
| Hoàn thành bài học | Với `is_completed = 1`, ghi `completed_at`, `completion_method = manual` và `completed_revision_id`. Khi chưa hoàn thành, cả ba trường để NULL. | `ck_lesson_progress_1` |
| Trạng thái đánh giá | `published`, `hidden`, `deleted`. Chỉ `deleted` có `deleted_at` khác NULL. Mỗi enrollment có tối đa một review. | `ck_reviews_1`, `ck_reviews_3`, `uq_reviews_1` |
| Điểm đánh giá | Số nguyên từ 1 đến 5. Form có thể báo lỗi sớm trước khi ghi. | `ck_reviews_2` |
| Báo cáo đánh giá | `pending`, `resolved`, `dismissed`. Khi đóng báo cáo, ghi người xử lý, thời điểm và kết luận khác rỗng. | `ck_review_reports_1` đến `_3` |

## Chia doanh thu, điều chỉnh và chi trả

| Quy tắc | Giá trị hoặc cách tính | Nơi kiểm soát |
|---|---|---|
| Chính sách | Nền tảng chịu phí dùng `net_paid_before_gateway_fee`, `platform`, `platform_absorbs_gateway_fee`. Trừ phí trước khi chia dùng `net_paid_after_gateway_fee`, `shared`, `deduct_before_split`. Tỷ lệ phí nằm trong [0, 1]. | `ck_policy_gateway_terms`, `ck_policy_gateway_rate` và [FR-108](../use-cases/FR-108.md) |
| Làm tròn và thời gian chờ | `rounding_rule = half_up_instructor_remainder_platform`, `eligibility_basis = payment_verified_at`. `waiting_period_days` là số ngày chờ của chính sách. | `ck_revenue_policies_4`, `_5` và cột `waiting_period_days` |
| Phiên bản và hiệu lực | `version` là số nguyên dương. `instructor_rate` nằm trong [0, 1]. Nếu có ngày kết thúc, nó phải sau ngày bắt đầu. | `ck_revenue_policies_6` đến `_8` |
| Phân bổ | Một bản ghi cho mỗi payment. Lưu tỷ lệ áp dụng, số tiền cơ sở, hai phần được chia, `recognized_at` và `eligible_at`. | `uq_revenue_allocations_1` và các CHECK của bảng |
| Điều chỉnh | `kind` nhận `manual`, `reversal`, `gateway_fee_confirmation`. Đảo ngược phải chỉ ra khoản điều chỉnh gốc. | `ck_financial_adjustments_1`, `_7`, `uq_financial_adjustments_1` |
| Trạng thái chi trả | `requested`, `processing`, `unknown`, `succeeded`, `failed`, `cancelled`. Ngoài `manual_bank_transfer`, môi trường sandbox cho phép `demo_wallet` với tài khoản `LEARNOVA-DEMO` và `vnpay_sandbox`. | `ck_payouts_method_vnpay`, `ck_payouts_5` |
| Người xác nhận | `confirmed_by` nếu có phải bằng `COALESCE(assigned_admin_id, created_by)`. Điều kiện tiếp nhận lệnh theo [FR-110](../use-cases/FR-110.md). | `ck_payouts_assignee` |
| Chặn chi trả | `users.payouts_blocked` nhận 0 hoặc 1. Luồng chi trả phải kiểm tra cờ và số dư khả dụng trước khi tạo payout. | `ck_users_payout_block` kiểm tra cờ. Quy tắc liên bảng thuộc [FR-109](../use-cases/FR-109.md) và [FR-110](../use-cases/FR-110.md). |

### Công thức phân bổ VND

~~~text
net               = basis_amount − fee_before_split
instructor_amount = ROUND(net × instructor_rate, 0)
platform_amount   = net − instructor_amount
rounding_delta    = instructor_amount − net × instructor_rate
~~~

`net` là giá trị trung gian. Khi `basis_amount` là 5 VND, `fee_before_split` bằng 0 và tỷ lệ là 70%, phần trước làm tròn là 3,5 VND. Giảng viên nhận 4 VND, nền tảng nhận 1 VND. `rounding_delta` ghi 0,500000. [Migration phí và phân bổ](../../database/migrations/2026_12_14_140845_configure_gateway_fees_on_revenue_policies.php) · [Ví dụ trong test](../../tests/Feature/MvpDatabaseIntegrityTest.php)

### Snapshot và lịch sử

Đơn hàng lưu tên khóa học, giá, số tiền giảm, tiền thực trả và revision đã mua. Revision lưu nội dung, hash, số phiên bản và người tạo. Phân bổ lưu tỷ lệ tại thời điểm ghi nhận. Payout lưu thông tin đích tại thời điểm chi trả. Các trường này phục vụ tra cứu lịch sử ngay cả khi dữ liệu danh mục hoặc chính sách đã thay đổi.
