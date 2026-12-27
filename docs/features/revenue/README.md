# Phân chia doanh thu và chi trả

## Chính sách và phân bổ

> **Cần đối chiếu khi đổi cách chia.** [MVP mục 4](../../NGHIEP_VU_LEARNOVA_MVP.md) chỉ nêu cách nền tảng chịu phí. FR-108 và [migration về phí](../../../database/migrations/2026_12_14_140845_configure_gateway_fees_on_revenue_policies.php) còn có cách trừ phí trước khi chia. Xác nhận với người phụ trách trước khi thay đổi chính sách.

[FR-108](../../use-cases/FR-108.md) có hai thời điểm xử lý.

- Khi quản trị viên tạo chính sách, xem [RevenuePolicyForm](../../../app/Filament/Resources/Revenue/Schemas/RevenuePolicyForm.php), [PublishRevenuePolicy](../../../app/Services/PublishRevenuePolicy.php) và [RevenuePolicyTest](../../../tests/Feature/RevenuePolicyTest.php). Với hai lần tạo đồng thời, tra [RevenuePolicyConcurrencyTest](../../../tests/Feature/RevenuePolicyConcurrencyTest.php).
- Khi [thanh toán](../payment/README.md) được ghi nhận, [SettlePurchase](../../../app/Services/SettlePurchase.php) chuyển việc phân bổ cho [AllocatePaymentRevenue](../../../app/Services/AllocatePaymentRevenue.php). Xem [RevenueSplit](../../../app/Services/RevenueSplit.php) và [công thức dữ liệu](../../database/data-rules.md) nếu sửa phí hoặc làm tròn. Kiểm tra [PaymentIntegrationTest](../../../tests/Feature/PaymentIntegrationTest.php) cho luồng xuyên suốt.

## Số dư và chi trả

- [FR-109](../../use-cases/FR-109.md) dùng [InstructorRevenueSummary](../../../app/Services/InstructorRevenueSummary.php). Tìm `eligibleAllocations()` khi sửa điều kiện khả dụng, `withBalances()` khi sửa danh sách. Tra [ManageRevenueDisputes](../../../app/Services/ManageRevenueDisputes.php) nếu khoản thu đang bị giữ.
- [FR-110](../../use-cases/FR-110.md) bắt đầu tạo lệnh ở [ViewInstructorBalance](../../../app/Filament/Resources/Revenue/Pages/ViewInstructorBalance.php). Xem [ViewPayout](../../../app/Filament/Resources/Revenue/Pages/ViewPayout.php) cho thao tác trên lệnh đã tạo và [ManageInstructorPayouts](../../../app/Services/ManageInstructorPayouts.php) cho xử lý nghiệp vụ. Thông tin nhận tiền của giảng viên đi qua [InstructorPayoutAccount](../../../app/Services/InstructorPayoutAccount.php).
- Tách luồng chuyển khoản trong [InstructorPayoutTest](../../../tests/Feature/InstructorPayoutTest.php) với luồng thử nghiệm VNPAY trong [VnpayPayoutTest](../../../tests/Feature/VnpayPayoutTest.php). Kiểm tra môi trường, người nhận và quyền trong [PayoutPolicy](../../../app/Policies/PayoutPolicy.php) khi sửa xác nhận hoặc hủy.

Đối chiếu `fromBalances()` và `withPayoutStatus()` với công thức ở [mục 14 của MVP](../../NGHIEP_VU_LEARNOVA_MVP.md). `ensurePayoutIsPayable()` kiểm tra lại số dư chung và từng khoản đã giữ trước khi chuyển hoặc xác nhận. Lịch sử thu nhập trên web dùng `remaining` để hiển thị cả số dư âm.

## Lịch sử

[FR-111](../../use-cases/FR-111.md) có trang [CashFlowHistory](../../../app/Filament/Pages/CashFlowHistory.php) của quản trị viên và [InstructorCashFlowHistory](../../../app/Filament/Instructor/Pages/InstructorCashFlowHistory.php) của giảng viên. Cả hai kế thừa [CashFlowHistoryPage](../../../app/Filament/Pages/CashFlowHistoryPage.php). Khi sửa bộ lọc dùng chung, kiểm tra [CashFlowHistoryFilters](../../../app/Filament/Support/CashFlowHistoryFilters.php) và [CashFlowHistoryTest](../../../tests/Feature/CashFlowHistoryTest.php) để chắc chắn giảng viên chỉ thấy dữ liệu của mình. Luồng web phía giảng viên còn có [RevenueHistoryController](../../../app/Http/Controllers/Instructor/RevenueHistoryController.php).
