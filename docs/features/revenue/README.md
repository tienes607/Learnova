# Phân chia doanh thu và chi trả

## Chính sách và phân bổ

> **Cần đối chiếu khi đổi cách chia.** [MVP mục 4](../../NGHIEP_VU_LEARNOVA_MVP.md) chỉ nêu cách nền tảng chịu phí. FR-108 và [migration về phí](../../../database/migrations/2026_12_14_140845_configure_gateway_fees_on_revenue_policies.php) còn có cách trừ phí trước khi chia. Xác nhận với người phụ trách trước khi thay đổi chính sách.

[FR-108](../../use-cases/FR-108.md) có hai thời điểm xử lý.

- Khi quản trị viên tạo chính sách, xem [RevenuePolicyForm](../../../app/Filament/Resources/Revenue/Schemas/RevenuePolicyForm.php), [PublishRevenuePolicy](../../../app/Services/PublishRevenuePolicy.php) và [RevenuePolicyTest](../../../tests/Feature/RevenuePolicyTest.php). Với hai lần tạo đồng thời, tra [RevenuePolicyConcurrencyTest](../../../tests/Feature/RevenuePolicyConcurrencyTest.php).
- Khi [thanh toán](../payment/README.md) được ghi nhận, [SettlePurchase](../../../app/Services/SettlePurchase.php) chuyển việc phân bổ cho [AllocatePaymentRevenue](../../../app/Services/AllocatePaymentRevenue.php). Xem [RevenueSplit](../../../app/Services/RevenueSplit.php) và [công thức dữ liệu](../../database/data-rules.md) nếu sửa phí hoặc làm tròn. Kiểm tra [PaymentIntegrationTest](../../../tests/Feature/PaymentIntegrationTest.php) cho luồng xuyên suốt.

[RevenuePolicyPreview](../../../app/Filament/Support/RevenuePolicyPreview.php) dùng cùng phép chia và cách chọn chính sách theo thời điểm với luồng phân bổ. [Bảng mô phỏng](../../../resources/views/filament/components/revenue-policy-preview.blade.php) so bản đang soạn với chính sách có hiệu lực lúc xem, hiển thị phần nền tảng sau phí và cảnh báo nếu khoản này âm. Số tiền thử chỉ dùng để hiển thị.

## Số dư và chi trả

- [FR-109](../../use-cases/FR-109.md) dùng [InstructorRevenueSummary](../../../app/Services/InstructorRevenueSummary.php). Tìm `eligibleAllocations()` khi sửa điều kiện khả dụng, `withBalances()` khi sửa danh sách. Tra [ManageRevenueDisputes](../../../app/Services/ManageRevenueDisputes.php) nếu khoản thu đang bị giữ.
- Từ chi tiết số dư, người có quyền `payouts.manage` chặn hoặc mở lại chi trả qua [UserAccountGovernance](../../../app/Services/UserAccountGovernance.php) `setPayoutRestriction()`. Cả hai thao tác ghi lý do vào nhật ký và giữ nguyên trạng thái đăng nhập, lệnh chi, số dư.
- [FR-110](../../use-cases/FR-110.md) bắt đầu tạo lệnh ở [ViewInstructorBalance](../../../app/Filament/Resources/Revenue/Pages/ViewInstructorBalance.php). Xem [ViewPayout](../../../app/Filament/Resources/Revenue/Pages/ViewPayout.php) cho thao tác trên lệnh đã tạo và [ManageInstructorPayouts](../../../app/Services/ManageInstructorPayouts.php) cho xử lý nghiệp vụ. Thông tin nhận tiền của giảng viên đi qua [InstructorPayoutAccount](../../../app/Services/InstructorPayoutAccount.php).
- [Trung tâm đối soát](../payment/README.md#trung-tâm-đối-soát) liệt kê lệnh chưa rõ kết quả, chuyển khoản thủ công đang xử lý và lệnh VNPAY đang xử lý quá 24 giờ. Người phụ trách hiện tại có thể dùng [CheckVnpayPayoutAction](../../../app/Filament/Support/CheckVnpayPayoutAction.php) tại đây hoặc trên trang chi tiết. Các bước xác nhận chuyển khoản với mã xác nhận và biên nhận vẫn thực hiện tại trang chi tiết lệnh.
- Thao tác tiếp nhận từng lệnh mở theo [FR-110, BR02](../../use-cases/FR-110.md) dùng `takeOver()` và [PayoutHandoverTest](../../../tests/Feature/PayoutHandoverTest.php). Khi hoàn tất lệnh, [DecisionNotification](../../../app/Notifications/DecisionNotification.php) thông báo cho giảng viên sau khi giao dịch đã lưu.
- Tách luồng chuyển khoản trong [InstructorPayoutTest](../../../tests/Feature/InstructorPayoutTest.php) với luồng thử nghiệm VNPAY trong [VnpayPayoutTest](../../../tests/Feature/VnpayPayoutTest.php). Kiểm tra môi trường, người nhận và quyền trong [PayoutPolicy](../../../app/Policies/PayoutPolicy.php) khi sửa xác nhận hoặc hủy.

Đối chiếu `fromBalances()` và `withPayoutStatus()` với công thức ở [mục 14 của MVP](../../NGHIEP_VU_LEARNOVA_MVP.md). `ensurePayoutIsPayable()` kiểm tra lại số dư chung và từng khoản đã giữ trước khi chuyển hoặc xác nhận. Lịch sử thu nhập trên web dùng `remaining` để hiển thị cả số dư âm.

Khi VNPAY Sandbox báo thành công cho lệnh đã thất bại hoặc bị hủy, [ApplyVnpayPayout](../../../app/Services/ApplyVnpayPayout.php) đưa lệnh về `unknown`, giữ lại tiền theo các khoản đã phân bổ và ghi `payout.late_success`. IPN lặp không ghi có vào ví. Chỉ kết quả tra cứu thành công đã xác minh, khớp mã giao dịch và đủ điều kiện chi mới hoàn tất lệnh. Xem [kiểm thử đối soát](../../../tests/Feature/ReconcileVnpayPaymentsTest.php).

## Sao kê tháng

Quản trị viên mở **Xuất sao kê tháng** trong chi tiết số dư hoặc lịch sử doanh thu và chi trả. Trong lịch sử của giảng viên, [ExportInstructorStatementAction](../../../app/Filament/Support/ExportInstructorStatementAction.php) luôn dùng tài khoản đang đăng nhập. [UserPolicy](../../../app/Policies/UserPolicy.php) kiểm tra quyền `viewStatement` khi xuất.

[InstructorMonthlyStatement](../../../app/Services/InstructorMonthlyStatement.php) tổng hợp tất cả khóa học trong tháng theo giờ Việt Nam và môi trường hiện tại. Số dư cuối kỳ bằng số dư đầu kỳ cộng khoản được chia theo ngày ghi nhận, cộng điều chỉnh theo ngày hiệu lực rồi trừ lệnh thành công theo ngày chi. Với tháng hiện tại, mốc cuối kỳ là lúc xuất.

[Tệp Excel](../../../app/Services/InstructorStatementWorkbook.php) có bảng tổng hợp, doanh thu theo khóa học, giao dịch, điều chỉnh, lệnh đã chi và khoản đang giữ. Phần đang giữ phản ánh trạng thái tại lúc xuất, kể cả khi chọn tháng cũ. Tiền đã giữ cho lệnh được tách khỏi phần tranh chấp và chưa đến hạn. Xem [CashFlowHistoryTest](../../../tests/Feature/CashFlowHistoryTest.php).

## Điều chỉnh tại lịch sử dòng tiền

Từ một phân bổ, [AdjustmentActions](../../../app/Filament/Support/AdjustmentActions.php) cho phép người có quyền chi trả ghi điều chỉnh thủ công hoặc xác nhận phí cổng chưa biết. Từ lịch sử điều chỉnh có thể tải chứng từ hoặc đảo toàn bộ một bút toán còn hiệu lực. [AdjustRevenue](../../../app/Services/AdjustRevenue.php) kiểm tra môi trường, khoản thu, lý do và chứng từ riêng trước khi ghi bút toán và nhật ký. Kiểm tra [AdjustRevenueTest](../../../tests/Feature/AdjustRevenueTest.php) cho yêu cầu lặp, xác nhận phí 0 đồng và đảo bút toán.

## Lịch sử

[FR-111](../../use-cases/FR-111.md) có trang [CashFlowHistory](../../../app/Filament/Pages/CashFlowHistory.php) của quản trị viên và [InstructorCashFlowHistory](../../../app/Filament/Instructor/Pages/InstructorCashFlowHistory.php) của giảng viên. Cả hai kế thừa [CashFlowHistoryPage](../../../app/Filament/Pages/CashFlowHistoryPage.php). Khi sửa bộ lọc dùng chung, kiểm tra [CashFlowHistoryFilters](../../../app/Filament/Support/CashFlowHistoryFilters.php) và [CashFlowHistoryTest](../../../tests/Feature/CashFlowHistoryTest.php) để chắc chắn giảng viên chỉ thấy dữ liệu của mình. Luồng web phía giảng viên còn có [RevenueHistoryController](../../../app/Http/Controllers/Instructor/RevenueHistoryController.php).
