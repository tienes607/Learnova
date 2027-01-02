# Đánh giá và báo cáo vi phạm

## Đánh giá

- [FR-104](../../use-cases/FR-104.md) và [FR-105](../../use-cases/FR-105.md) đi qua [ReviewResource](../../../app/Filament/Resources/Reviews/ReviewResource.php). Tra [ListReviews](../../../app/Filament/Resources/Reviews/Pages/ListReviews.php) cho tab trạng thái, [ReviewsTable](../../../app/Filament/Resources/Reviews/Tables/ReviewsTable.php) cho bộ lọc và [ViewReview](../../../app/Filament/Resources/Reviews/Pages/ViewReview.php) cho nội dung chi tiết.
- [FR-106](../../use-cases/FR-106.md) gọi `deleteAction()` trong [ReviewActions](../../../app/Filament/Support/ReviewActions.php), sau đó `removeForViolation()` trong [Review](../../../app/Models/Review.php). Khi kiểm tra kết quả, phân biệt phần còn xem được trong lịch sử quản trị với phần hiển thị công khai.
- Điều kiện viết và sửa đánh giá áp dụng cho cả khóa miễn phí và trả phí theo [MVP mục 12](../../NGHIEP_VU_LEARNOVA_MVP.md). Đối chiếu [ReviewPolicy](../../../app/Policies/ReviewPolicy.php) với giao diện chi tiết khóa học. Nếu lỗi xảy ra khi học viên viết hoặc sửa đánh giá, bắt đầu từ [ReviewController](../../../app/Http/Controllers/ReviewController.php), [SaveCourseReview](../../../app/Services/SaveCourseReview.php) và [CourseReviewTest](../../../tests/Feature/CourseReviewTest.php).

## Báo cáo vi phạm

[FR-107](../../use-cases/FR-107.md) có hai đầu vào theo vai trò.

| Thao tác | Luồng và test |
|---|---|
| Người dùng gửi báo cáo | Route `reviews.reports.store` → [ReviewReportController](../../../app/Http/Controllers/ReviewReportController.php) → [SubmitReviewReport](../../../app/Services/SubmitReviewReport.php). Kiểm tra [ReviewReportControllerTest](../../../tests/Feature/ReviewReportControllerTest.php). |
| Quản trị viên tra cứu | [ReviewReportsTable](../../../app/Filament/Resources/ReviewReports/Tables/ReviewReportsTable.php), [ReviewReportFilters](../../../app/Filament/Support/ReviewReportFilters.php) và [ViewReviewReport](../../../app/Filament/Resources/ReviewReports/Pages/ViewReviewReport.php) hiển thị lý do và đánh giá bị báo cáo. |
| Quản trị viên xử lý | [ReviewReportActions](../../../app/Filament/Support/ReviewReportActions.php) gọi [ResolveReviewReport](../../../app/Services/ResolveReviewReport.php). Kiểm tra [ReviewReportPolicy](../../../app/Policies/ReviewReportPolicy.php) và [ReviewFilamentTest](../../../tests/Feature/ReviewFilamentTest.php) cho quyết định giữ hoặc gỡ, kể cả khi báo cáo đã được xử lý ở phiên khác. |

Khi gỡ đánh giá hoặc đóng báo cáo, kiểm tra nhật ký trong [Review](../../../app/Models/Review.php) và [ReviewReport](../../../app/Models/ReviewReport.php). [DecisionNotification](../../../app/Notifications/DecisionNotification.php) thông báo kết quả cho người báo cáo sau khi giao dịch được lưu, qua cơ sở dữ liệu và email. Lý do nội bộ chỉ lưu cho quản trị.

Nếu thay đổi tập đánh giá được tính điểm, đối chiếu [thống kê đánh giá và giảng viên](../statistics/README.md).
