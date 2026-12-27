# 001 — Hạn thanh toán đơn hàng

**Đã chốt ngày 01/12/2026** cho [FR-20, BR01](../use-cases/FR-20.md) và [FR-22](../use-cases/FR-22.md).

Hạn thanh toán của mỗi đơn là `expires_at = created_at + 60 phút`. Áp dụng cho đơn mới và đơn đã lưu, giữ nguyên phần microsecond. Quyết định này thay mốc 30 phút tại mục 4 và 10 của [nghiệp vụ MVP ngày 17/11/2026](../NGHIEP_VU_LEARNOVA_MVP.md).

[CreateOrder](../../app/Services/CreateOrder.php) tính hạn cho đơn mới. [Migration đổi thời hạn](../../database/migrations/2026_12_01_050836_extend_order_payment_deadline_to_sixty_minutes.php) cập nhật các đơn cũ và ràng buộc `ck_orders_8`.

Hết hạn đơn chưa đủ để kết luận giao dịch đã thất bại. Khi sửa luồng này, đối chiếu [test tạo đơn](../../tests/Feature/OrderControllerTest.php) và [test thanh toán](../../tests/Feature/OrderPaymentControllerTest.php).
