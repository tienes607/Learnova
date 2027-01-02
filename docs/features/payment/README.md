# Đơn hàng và thanh toán

## Học viên

| Luồng trong [routes/web.php](../../../routes/web.php) | Tìm tiếp ở đâu |
|---|---|
| [FR-20](../../use-cases/FR-20.md) · `orders.store` | [StoreOrderRequest](../../../app/Http/Requests/StoreOrderRequest.php) kiểm tra người mua và khóa chống lặp. [OrderController](../../../app/Http/Controllers/OrderController.php) gọi [CreateOrder](../../../app/Services/CreateOrder.php) để chốt giá và tạo hoặc tìm lại đơn. |
| [FR-21](../../use-cases/FR-21.md) · `orders.payment.vnpay` | [OrderPaymentController](../../../app/Http/Controllers/OrderPaymentController.php) gọi [VnpayCheckout](../../../app/Services/VnpayCheckout.php). Tra [VnpayGateway](../../../app/Services/VnpayGateway.php) khi sửa dữ liệu gửi đến cổng. |
| [FR-21](../../use-cases/FR-21.md) · `payments.vnpay.ipn` | [ReceiveVnpayNotificationRequest](../../../app/Http/Requests/ReceiveVnpayNotificationRequest.php) → [ApplyVnpayNotification](../../../app/Services/ApplyVnpayNotification.php). Nhánh mua hàng vào [SettlePurchase](../../../app/Services/SettlePurchase.php), nhánh chi trả vào [ApplyVnpayPayout](../../../app/Services/ApplyVnpayPayout.php). Xem [đặc tả IPN](../../vnpay.openapi.json). |
| [FR-22](../../use-cases/FR-22.md) · `orders.payment.show`, `orders.payment.check` | Phân biệt trạng thái đã lưu trên trang quay về với thao tác kiểm tra qua [ReconcileVnpayPayments](../../../app/Services/ReconcileVnpayPayments.php). Tra [OrderPolicy](../../../app/Policies/OrderPolicy.php) khi lỗi quyền xem. |
| [FR-23](../../use-cases/FR-23.md) · `orders.index` | [PurchaseHistoryController](../../../app/Http/Controllers/PurchaseHistoryController.php) và quyền `viewPurchaseHistory` trong policy. |

[Hạn thanh toán](../../decisions/001-payment-timeout.md) và kết quả giao dịch là hai việc riêng. Khi sửa xử lý thông báo trùng hoặc đến muộn, kiểm tra cả [PaymentIntegrationTest](../../../tests/Feature/PaymentIntegrationTest.php), [ReconcileVnpayPaymentsTest](../../../tests/Feature/ReconcileVnpayPaymentsTest.php) và [phân bổ doanh thu](../revenue/README.md).

[Sơ đồ FR-20](../../diagrams/FR-20.md) là bản thiết kế. Mã hiện tại lưu `checkout.course_id` và `url.intended` rồi chuyển khách tới đăng nhập. [OrderControllerTest](../../../tests/Feature/OrderControllerTest.php) kiểm tra học viên phải xác nhận lại. Điểm còn mở về yêu cầu nằm trong FR-20.

Khi sửa luồng từ đăng nhập đến lúc quản trị viên thấy đơn đã thanh toán, xem [CheckoutTest](../../../tests/Feature/EndToEnd/CheckoutTest.php).

[Trang thanh toán](../../../resources/views/order-payment.blade.php) đếm ngược theo số giây còn lại do máy chủ tính. [Trình duyệt](../../../resources/js/order-payment.js) đọc trạng thái đã lưu qua GET JSON trong hai phút khi đang chờ xác nhận. Nút kiểm tra thủ công vẫn gọi POST để tra cứu cổng. Hướng dẫn lỗi dùng [mã phản hồi VNPAY](https://sandbox.vnpayment.vn/apis/docs/bang-ma-loi/) sau khi xác minh. Xem [test giao diện](../../../tests/Unit/OrderPayment.test.js).

Sau khi lưu giao dịch thành công, kết luận đối soát hoặc ghi nhận hoàn tiền, [DecisionNotification](../../../app/Notifications/DecisionNotification.php) gửi thông báo vào hộp thư và email của người mua. Nếu dùng hàng đợi bất đồng bộ, cần worker xử lý thông báo.

## Quản trị viên

[Bộ lọc đơn](../../../app/Filament/Resources/Orders/Tables/OrdersTable.php) hỗ trợ giá, ngày tạo và trạng thái thanh toán. [Xuất Excel](../../../app/Services/OrderWorkbook.php) lấy tất cả hàng theo tab, tìm kiếm, bộ lọc và thứ tự đang chọn. Người tải cần cả `orders.manage` và `reports.export`.

- [FR-97](../../use-cases/FR-97.md), [FR-98](../../use-cases/FR-98.md) và [FR-99](../../use-cases/FR-99.md) dùng [OrderResource](../../../app/Filament/Resources/Orders/OrderResource.php), [OrdersTable](../../../app/Filament/Resources/Orders/Tables/OrdersTable.php) và [ViewOrder](../../../app/Filament/Resources/Orders/Pages/ViewOrder.php). Kiểm tra `getPages()` để biết trang nào được đăng ký. [OrderFilamentTest](../../../tests/Feature/OrderFilamentTest.php) kiểm tra quyền chỉ đọc.
- [FR-100](../../use-cases/FR-100.md) dùng [VnpayPayments](../../../app/Filament/Pages/VnpayPayments.php). Khi danh sách đơn và chi tiết hiển thị trạng thái khác nhau, tra [PaymentDisplayStatus](../../../app/Filament/Support/PaymentDisplayStatus.php) và phân biệt lần thử mới nhất với giao dịch đã chốt.
- Bộ lọc chờ quá 24 giờ và [cảnh báo quản trị](../statistics/README.md) dùng chung `overdueVnpay()` trong [Payment](../../../app/Models/Payment.php). Thao tác kiểm tra lại dùng cùng `ReconcileVnpayPayments::check()` với học viên. Giao dịch thành công sau hạn vẫn phải qua đối soát. Xem [ReconcileVnpayPaymentsTest](../../../tests/Feature/ReconcileVnpayPaymentsTest.php).

### Dòng thời gian đơn hàng

[OrderActivityTimeline](../../../app/Filament/Support/OrderActivityTimeline.php) ghép các lần thanh toán, phản hồi đã lưu, kết quả xác minh, quyền học, phân bổ, tranh chấp và kết luận đối soát theo thời gian. [Giao diện chi tiết](../../../resources/views/filament/components/order-activity-timeline.blade.php) dùng giờ Việt Nam. Mốc khởi tạo thanh toán chỉ xác nhận hệ thống đã tạo giao dịch. Mỗi phản hồi đến được phân biệt với kết quả thanh toán đã xác minh. Xem [OrderFilamentTest](../../../tests/Feature/OrderFilamentTest.php).

[SettlePurchase](../../../app/Services/SettlePurchase.php) ghi nhật ký cấp quyền trả phí và tất toán một lần theo mã thanh toán trong cùng giao dịch. Kiểm tra [OrderPaymentControllerTest](../../../tests/Feature/OrderPaymentControllerTest.php) và [PaymentIntegrationTest](../../../tests/Feature/PaymentIntegrationTest.php) khi sửa luồng này. [RevenuePolicyConcurrencyTest](../../../tests/Feature/RevenuePolicyConcurrencyTest.php) đối chiếu cả quyền học lẫn nhật ký khi nhiều IPN đến đồng thời.

## Trung tâm đối soát

Trang ưu tiên hồ sơ chờ lâu, hiển thị lần tra cứu, nguyên nhân và người phụ trách. Khi giao dịch chờ quá 24 giờ, người có cả `orders.manage` và `revenue-policies.manage` có thể [tiếp nhận](../../../app/Services/ReviewOverduePayment.php). Chỉ người đã tiếp nhận được xác nhận chưa thu tiền sau khi đối chiếu chứng từ VNPAY, nhập mã tham chiếu và lý do. Kết luận `confirmed_failed` cho phép thử lại nếu đủ điều kiện. Thời gian chờ tự nó không xác định thất bại. IPN thành công đến sau kết luận sẽ mở lại đối soát và giữ chứng cứ cũ trong nhật ký.

[Giám sát đối soát](../../../app/Services/VnpayReconciliationMonitor.php) ghi kết quả lần chạy `payments:vnpay-reconcile` không kèm mã đơn vào cache, tách theo môi trường và merchant. Dashboard và trang đối soát cảnh báo khi thiếu cấu hình, lệnh lỗi hoặc không có kết quả trong 5 phút. Tra cứu riêng từng đơn không cập nhật mốc này.

Trong mục Tài chính, [ReconciliationCenter](../../../app/Filament/Pages/ReconciliationCenter.php) dùng [ReconciliationCases](../../../app/Filament/Support/ReconciliationCases.php) để đếm và lọc giao dịch theo môi trường hiện tại. Quyền `orders.manage` mở các nhóm thanh toán chưa xác định, muộn, trùng, chưa phân bổ và lịch sử thanh toán. Quyền `payouts.manage` mở riêng phần [chi trả](../revenue/README.md).

Trang này và danh sách VNPAY dùng chung [VnpayPaymentActions](../../../app/Filament/Support/VnpayPaymentActions.php). Ghi nhận hoàn tiền cần mã tham chiếu của giao dịch đã hoàn bên ngoài. [Hộp thoại lịch sử](../../../resources/views/filament/components/reconciliation-evidence.blade.php) hiển thị tối đa 50 phản hồi và 50 nhật ký gần nhất, không đưa nội dung gốc có chữ ký ra trình duyệt. Xem [AdminReconciliationCenterTest](../../../tests/Feature/AdminReconciliationCenterTest.php).
