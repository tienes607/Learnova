# Dashboard và báo cáo quản trị

Tra lớp trang trong [bản đồ](../../FEATURE_MAP.md) nếu thay bộ lọc hoặc thứ tự widget. Nếu sai số liệu, bắt đầu từ phép tính bên dưới. Với khoảng ngày dùng chung, xem [HasQuickReportPeriods](../../../app/Filament/Support/HasQuickReportPeriods.php) và [QuickReportPeriodsTest](../../../tests/Feature/QuickReportPeriodsTest.php).

| Báo cáo | Nơi tính hoặc hiển thị |
|---|---|
| [FR-67](../../use-cases/FR-67.md) · Tổng quan | [AdminDashboardMetrics](../../../app/Services/AdminDashboardMetrics.php) tổng hợp số liệu của dashboard. Với cảnh báo, xem [AlertsWidget](../../../app/Filament/Widgets/AlertsWidget.php) và [AdminAlertsMenuTest](../../../tests/Feature/AdminAlertsMenuTest.php). |
| [FR-68](../../use-cases/FR-68.md) · Hệ thống | [SystemStatsOverview](../../../app/Filament/Widgets/SystemStatsOverview.php) và [AdminSystemStatsMetrics](../../../app/Services/AdminSystemStatsMetrics.php). |
| [FR-69](../../use-cases/FR-69.md), [FR-101](../../use-cases/FR-101.md) · Doanh thu | [RevenueReportDateRange](../../../app/Filament/Support/RevenueReportDateRange.php) kiểm tra ngày từ URL, phiên và biểu mẫu trước khi trang áp dụng bộ lọc. Xem [RevenueReportMetrics](../../../app/Filament/Support/RevenueReportMetrics.php), [RevenueReportChartWidget](../../../app/Filament/Widgets/RevenueReportChartWidget.php) và [RevenueReportDetails](../../../app/Filament/Pages/RevenueReportDetails.php). Đối chiếu [RevenueReconciliationTest](../../../tests/Feature/RevenueReconciliationTest.php) nếu thay giao dịch hoặc điều chỉnh được tính. |
| [FR-70](../../use-cases/FR-70.md), [FR-102](../../use-cases/FR-102.md) · Tài khoản | [UserReportMetrics](../../../app/Filament/Support/UserReportMetrics.php) và [UserStatsOverview](../../../app/Filament/Widgets/UserStatsOverview.php). Tách học viên mới trong kỳ với tổng học viên đang hoạt động. |
| [FR-71](../../use-cases/FR-71.md) · Khóa học | [CourseStats](../../../app/Filament/Pages/CourseStats.php) đặt bộ lọc và đăng ký widget qua `getWidgets()`. [CourseReportMetrics](../../../app/Filament/Support/CourseReportMetrics.php) tính số liệu dùng chung. |
| [FR-72](../../use-cases/FR-72.md) · Ghi danh | [EnrollmentManagement](../../../app/Filament/Pages/EnrollmentManagement.php) là báo cáo. [EnrollmentStats](../../../app/Filament/Pages/EnrollmentStats.php) là danh sách chi tiết có [EnrollmentListTest](../../../tests/Feature/EnrollmentListTest.php) riêng. Khi đếm, phân biệt lượt ghi danh và số học viên. |
| [FR-73](../../use-cases/FR-73.md) · Đánh giá | [ReviewStatsMetrics](../../../app/Services/ReviewStatsMetrics.php) và [ReviewStatsWidget](../../../app/Filament/Widgets/ReviewStatsWidget.php). Khi thay đổi phạm vi đánh giá công khai, kiểm tra [kiểm duyệt](../review/README.md). |
| [FR-103](../../use-cases/FR-103.md) · Chất lượng giảng viên | [InstructorQuality](../../../app/Filament/Pages/InstructorQuality.php) dùng [InstructorQualityReportMetrics](../../../app/Services/InstructorQualityReportMetrics.php) cho bảng xếp hạng. |

## Ghi danh và vận hành

[Thẻ tổng quan](../../../app/Filament/Widgets/AdminKpiOverview.php) đếm học viên phân biệt và số lượt ghi danh trong cùng phạm vi. Thẻ mở bán chỉ tính khóa công khai có phiên bản đã xuất bản và chưa bị chặn. [Việc cần xử lý hôm nay](../../../app/Filament/Widgets/TodayTasksWidget.php) dẫn đến các hàng chờ đang mở và [trạng thái đối soát tự động](../payment/README.md#trung-tâm-đối-soát), độc lập với bộ lọc báo cáo.

- [EnrollmentStats](../../../app/Filament/Pages/EnrollmentStats.php) dùng [EnrollmentProgress](../../../app/Services/EnrollmentProgress.php) để tính tiến độ theo mã bài của bản công khai hiện hành. Nếu hai phiên bản khác nhau, phần chi tiết còn giữ số liệu của bản được cấp. Xem [CourseRevisionControllerTest](../../../tests/Feature/CourseRevisionControllerTest.php). [ManageLearningAccess](../../../app/Services/ManageLearningAccess.php) thu hồi hoặc khôi phục quyền kèm lý do, giữ tiến độ và lưu nhật ký. Kiểm tra [ManageLearningAccessTest](../../../tests/Feature/ManageLearningAccessTest.php).
- [Theo dõi vận hành](../../../app/Filament/Pages/OperationsMonitor.php) lọc các hàng chờ duyệt khóa, xử lý báo cáo và chi trả theo quyền. Mốc chờ mặc định 24 giờ, có thể chọn 12, 48 hoặc 72 giờ. Đây là bộ lọc hiển thị, không tự thay đổi trạng thái nghiệp vụ.
- [OperationsReport](../../../app/Services/OperationsReport.php) đánh dấu đơn thất bại đã xác minh từ 3 lần liên tiếp trong một giờ. Doanh số so sánh hai kỳ 7 ngày trọn vẹn theo giờ Việt Nam và cảnh báo biến động từ 50% khi kỳ trước có doanh thu. Giao dịch trùng dùng chung tiêu chí với [trung tâm đối soát](../payment/README.md#trung-tâm-đối-soát).
- Khóa cần xem xét khi điểm trung bình giảm từ 1 sao giữa hai kỳ 30 ngày, có từ 3 báo cáo đang chờ hoặc tỷ lệ hoàn thành dưới 30% trong nhóm ít nhất 5 người đã bắt đầu tối thiểu 30 ngày và còn quyền học. Xem [OperationsTest](../../../tests/Feature/OperationsTest.php).

## Hiệu quả kinh doanh

[Hành trình thanh toán](../../../app/Filament/Widgets/CheckoutFunnelWidget.php) theo dõi các đơn tạo trong kỳ từ lúc tạo đơn, khởi tạo phiên VNPAY, thanh toán đã chốt đến khi cấp quyền từ chính giao dịch đó. Khởi tạo phiên chỉ ghi nhận hệ thống đã tạo lần thanh toán. Số lần thử lại không làm tăng số đơn. Quyền bị thu hồi sau đó vẫn tính là đã từng cấp.

[BusinessPerformanceOverview](../../../app/Filament/Widgets/BusinessPerformanceOverview.php) dùng bộ lọc ngày của trang doanh thu. [RevenueReportMetrics](../../../app/Filament/Support/RevenueReportMetrics.php) tính các chỉ số sau.

- So sánh tổng thanh toán xác minh với số ngày tương ứng liền trước. Kỳ trước bằng 0 thì không tính phần trăm tăng trưởng.
- Phần nền tảng thực nhận của các giao dịch trong kỳ đã trừ phần giảng viên và phí cổng một lần, có tính điều chỉnh liên quan đến cuối kỳ. Nếu thiếu phân bổ hoặc chưa biết phí, giao diện hiển thị số giao dịch cần kiểm tra.
- Tỷ lệ thành công tính trên các đơn tạo trong kỳ đã có lần thanh toán VNPAY, mỗi đơn tính một lần theo kết quả hiện tại. Tỷ lệ bỏ thanh toán tính trên các đơn tạo trong kỳ, chỉ tính là bỏ khi đơn đã hết hạn mà chưa có lần thanh toán.

[TopRevenueCoursesWidget](../../../app/Filament/Widgets/TopRevenueCoursesWidget.php) lấy 10 khóa học dẫn đầu theo tổng thanh toán trong kỳ trước khi lọc điểm trung bình dưới 3 sao. Điểm dựa trên mọi đánh giá đang công khai. Kiểm tra [RevenueStatsTest](../../../tests/Feature/RevenueStatsTest.php) khi đổi cách tính.

## Cảnh báo trên thanh quản trị

[AdminDashboardNavigationMetrics](../../../app/Services/AdminDashboardNavigationMetrics.php) cung cấp số lượng và danh sách cho [menu thông báo](../../../resources/views/livewire/admin-alert-list.blade.php). [Thanh toán VNPAY](../payment/README.md) chờ quá hạn tra cứu tự động và thanh toán cần đối soát có dấu đã đọc riêng. Cảnh báo [chi trả](../revenue/README.md) mở lại khi lệnh đã đóng nhận kết quả thành công muộn.

## Chọn widget khi sửa FR-71

Trạng thái `pending` trên báo cáo đến từ bản gửi chờ duyệt trong `course_submissions`. Xem cách tính `report_status` trong `CourseReportMetrics` trước khi lọc theo `courses.status`.

- Thẻ tổng quan và phân bố trạng thái dùng [CourseStatsOverview](../../../app/Filament/Widgets/CourseStatsOverview.php) và [CourseStatsWidget](../../../app/Filament/Widgets/CourseStatsWidget.php).
- Cơ cấu danh mục và trạng thái theo danh mục dùng [CourseCategoryDistributionWidget](../../../app/Filament/Widgets/CourseCategoryDistributionWidget.php) và [CourseCategoryStatusChartWidget](../../../app/Filament/Widgets/CourseCategoryStatusChartWidget.php). Cả hai gọi `categoryStatusBreakdown()`.
- Xu hướng tạo khóa học dùng [CourseCreationChartWidget](../../../app/Filament/Widgets/CourseCreationChartWidget.php) và `monthlyCreations()`.

Kiểm tra quyền `reports.view` trong trang và chạy [CourseStatsTest](../../../tests/Feature/CourseStatsTest.php) khi thay đổi báo cáo này.
