# Sequence nghiệp vụ MVP — đồng bộ17/11/2026

Nguồn: [OD đã phê duyệt](mvp-approved-business-decisions.md). Các diagram dưới đây là luồng mục tiêu cho các nghiệp vụ bị thay đổi; code/service/test là công việc tương lai. Chúng thay thế nhánh mâu thuẫn tương ứng trong Draw.io cũ, chưa chứng nhận toàn bộ112trang Draw.io đã đồng bộ.

## SQ-MVP-01 — Thanh toán, success muộn và đối soát

```mermaid
sequenceDiagram
    actor Learner
    participant S as PaymentService (dự kiến)
    participant G as MoMo
    participant DB as MySQL
    actor Admin
    Learner->>S: Checkout một course, checkout_key
    S->>DB: TX khóa user/course; kiểm quyền, snapshot giá; order TTL30phút
    DB-->>S: COMMIT order pending
    S->>DB: Tạo attempt với scoped request identity
    S->>G: Request ngoài transaction
    G->>S: IPN hoặc query response
    S->>DB: Persist inbox delivery_key/payload_hash/received_at
    S->>S: Verify signature, merchant, environment, amount, identity
    alt Không hợp lệ
        S->>DB: rejected + error_reason; không cấp quyền
    else Hợp lệ
        S->>DB: BEGIN; khóa users theo ID, course, order, payment, grant
        alt Bản tin đã áp dụng
            S->>DB: Đọc kết quả đã commit; không tạo fact mới
        else Success đến muộn hoặc order expired/cancelled
            S->>DB: succeeded + reconciliation required + audit; COMMIT
            Note over S,DB: Không tự settlement/enroll/grant/allocation; provider_paid_at trước hạn không tạo ngoại lệ
            Admin->>S: Kiểm chứng và quyết định đối soát
            S->>DB: BEGIN cùng locks; kiểm lại winner/entitlement; lưu actor/time/outcome/reference
            alt Admin cho settlement hợp lệ, chưa có winner/grant
                S->>DB: Order settled + enrollment/grant + audit; COMMIT
            else Đã có winner/quyền hoặc kết luận khác
                S->>DB: Lưu kết luận và chứng cứ; không cấp/chia trùng; COMMIT
            end
        else Success đúng hạn, đủ điều kiện
            S->>DB: Payment success + order settled + enrollment/grant + audit; COMMIT
        else Failed hoặc chưa xác định
            S->>DB: Lưu trạng thái attempt; unknown chờ đối soát; COMMIT
        end
    end
```

Allocation chỉ từ winning settled payment, unique payment; ghi cùng settlement hoặc job phục hồi từ nguồn có idempotency. Success thật không được xóa khi là tiền dư; việc xử lý ngoài hệ thống phải có chứng cứ, không thêm refund request.

## SQ-MVP-02 — Free grant, revoke và restore

```mermaid
sequenceDiagram
    actor Learner
    actor Admin
    participant S as AccessService (dự kiến)
    participant DB
    Learner->>S: Đăng ký khóa miễn phí
    S->>DB: BEGIN khóa user/course; kiểm giá0, publication, block, grant cũ
    alt Chưa có grant
        S->>DB: Enrollment + grant source free + audit; COMMIT
    else Đã có grant
        S->>DB: Trả trạng thái hiện hành; không restore tự động
    end
    Admin->>S: Revoke grant, lý do
    S->>DB: BEGIN khóa grant; revoked_at/by/revocation_reason + audit; COMMIT
    Note over S,DB: Giữ progress và provenance; không tạo grant thay thế
    Admin->>S: Restore cùng grant ID
    S->>DB: BEGIN khóa grant; clear revoked group + updated_at + audit; COMMIT
    Learner->>S: Học nội dung
    S->>DB: Kiểm current grant, account/course block, snapshot membership
    S-->>Learner: Private signed URL hoặc nội dung được phép
```

## SQ-MVP-03 — Revision và phê duyệt

```mermaid
sequenceDiagram
    actor Instructor
    actor Admin
    participant S as CoursePublicationService (dự kiến)
    participant DB
    Instructor->>S: Sửa draft, expected content_version
    S->>DB: TX khóa course; lưu draft và tăng version
    Instructor->>S: Submit
    S->>DB: TX course; validate manifest; tạo immutable revision + pending submission + audit
    Note over S,DB: Không withdrawal; public pointer cũ tiếp tục phục vụ
    Admin->>S: Review đúng submission/revision
    S->>DB: BEGIN khóa course và submission
    alt Approve
        S->>DB: submission approved + reviewed_by/at; pointer public mới + audit
    else Reject
        S->>DB: submission rejected + reason/reviewer/time + audit; giữ pointer cũ
    end
    S->>DB: COMMIT
```

Giá thương mại price/sale_price có audit và snapshot order riêng; nội dung public theo phân loại OD-07. Không ghi courses.status=approved/rejected.

## SQ-MVP-04 — Phân chia và xác nhận phí

```mermaid
sequenceDiagram
    participant S as RevenueService (dự kiến)
    actor Admin
    participant DB
    S->>DB: BEGIN policy mutex nếu chọn policy; instructor mutex; payment settled
    S->>S: Policy tại verified-success; Instructor half-up; Platform remainder
    S->>DB: Allocation unique payment, rate/basis/delta snapshot; eligible_at +7ngày; audit
    S->>DB: COMMIT; release mutex
    Admin->>S: Xác nhận gateway fee, kể cả0
    S->>DB: BEGIN instructor mutex; kiểm confirmation chưa tồn tại
    S->>DB: INSERT gateway_fee_confirmation + proof + audit; COMMIT
    Note over S,DB: Không UPDATE allocation; NULL unknown không được coi là0
```

## SQ-MVP-05 — Chi trả một Admin

```mermaid
sequenceDiagram
    actor Admin
    participant S as PayoutService (dự kiến)
    participant DB
    participant Bank as Ngân hàng ngoài hệ thống
    Admin->>S: Tạo payout, nhập/xác minh tài khoản nhận
    S->>DB: BEGIN instructor mutex; current balance, đủ hạn; kiểm idempotency
    S->>DB: requested + encrypted destination snapshot + items + audit; COMMIT
    Admin->>S: Duyệt cùng payout
    S->>DB: TX kiểm actor=created_by; approved_at + processing + audit
    Admin->>Bank: Chuyển khoản thủ công ngoài DB transaction
    Admin->>S: Ghi kết quả/reference/evidence
    S->>DB: BEGIN instructor mutex; actor=created_by; kiểm proof, amount, reference unique
    alt Thành công có chứng cứ
        S->>DB: succeeded + confirmed_by/at + paid_at + audit
    else Chưa xác định
        S->>DB: unknown + audit; giữ reservation
    else Chắc chắn chưa chuyển
        S->>DB: failed/cancelled + reason + audit; giải phóng reservation theo state
    end
    S->>DB: COMMIT; luôn giữ items
```

## SQ-MVP-06 — Học và tiến độ

```mermaid
sequenceDiagram
    actor Learner as Người có grant, bất kể role
    participant S as LearningService (dự kiến)
    participant DB
    participant Storage as Private object storage
    Learner->>S: Mở lesson với revision context
    S->>DB: Kiểm grant/account/course; current snapshot và asset membership
    S->>Storage: Signed URL cho đúng object key/version
    S-->>Learner: Nội dung/URL ngắn hạn
    Learner->>S: Heartbeat vị trí
    S->>DB: Upsert last_position_seconds/last_accessed_at, không completion
    Learner->>S: Chủ động đánh dấu hoàn thành
    S->>DB: TX grant + membership; completed_at/revision/method manual + audit
    S->>DB: Tính % trên lesson IDs của snapshot current
    S-->>Learner: % derived; không certificate
```

Không HLS/transcoding/preview. Stale revision bị từ chối để client tải lại; lesson identity giữ completion cho sửa nhỏ, ID mới khi thay bản chất theo TD-08.
