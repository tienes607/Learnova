# Learnova — Bản đồ tính năng

Tìm theo mã FR, tên chức năng hoặc tên lớp. Mã FR dẫn tới đặc tả. Cột **Module** chỉ các nhánh xử lý và phụ thuộc dùng chung. Cột **Test** là nơi bắt đầu kiểm tra, chưa khẳng định mọi yêu cầu đã được triển khai.

## Chức năng có đặc tả

| Đặc tả | Chức năng | Module | Điểm vào | Test |
|---|---|---|---|---|
| [FR-20](use-cases/FR-20.md) | Mua khóa học | [Đơn hàng](features/payment/README.md) | [OrderController](../app/Http/Controllers/OrderController.php) `store` | [OrderControllerTest](../tests/Feature/OrderControllerTest.php) |
| [FR-21](use-cases/FR-21.md) | Thanh toán VNPAY và IPN | [Đơn hàng](features/payment/README.md) | [OrderPaymentController](../app/Http/Controllers/OrderPaymentController.php) `store, receiveNotification` | [OrderPaymentControllerTest](../tests/Feature/OrderPaymentControllerTest.php) |
| [FR-22](use-cases/FR-22.md) | Xem trạng thái thanh toán | [Đơn hàng](features/payment/README.md) | [OrderPaymentController](../app/Http/Controllers/OrderPaymentController.php) `show, check` | [OrderPaymentControllerTest](../tests/Feature/OrderPaymentControllerTest.php) |
| [FR-23](use-cases/FR-23.md) | Lịch sử mua hàng | [Đơn hàng](features/payment/README.md) | [PurchaseHistoryController](../app/Http/Controllers/PurchaseHistoryController.php) `index` | [PurchaseHistoryTest](../tests/Feature/PurchaseHistoryTest.php) |
| [FR-97](use-cases/FR-97.md) | Quản lý đơn hàng | [Đơn hàng](features/payment/README.md) | [OrderResource](../app/Filament/Resources/Orders/OrderResource.php) | [OrderFilamentTest](../tests/Feature/OrderFilamentTest.php) |
| [FR-98](use-cases/FR-98.md) | Tìm, lọc và xem tất cả đơn | [Đơn hàng](features/payment/README.md) | [OrdersTable](../app/Filament/Resources/Orders/Tables/OrdersTable.php) | [OrderFilamentTest](../tests/Feature/OrderFilamentTest.php) |
| [FR-99](use-cases/FR-99.md) | Xem chi tiết đơn hàng | [Đơn hàng](features/payment/README.md) | [ViewOrder](../app/Filament/Resources/Orders/Pages/ViewOrder.php) | [OrderFilamentTest](../tests/Feature/OrderFilamentTest.php) |
| [FR-100](use-cases/FR-100.md) | Tra cứu giao dịch VNPAY | [Đơn hàng](features/payment/README.md) | [VnpayPayments](../app/Filament/Pages/VnpayPayments.php) | [OrderFilamentTest](../tests/Feature/OrderFilamentTest.php) |
| [FR-67](use-cases/FR-67.md) | Dashboard quản trị | [Thống kê](features/statistics/README.md) | [AdminDashboard](../app/Filament/Pages/AdminDashboard.php) | [AdminDashboardTest](../tests/Feature/AdminDashboardTest.php) |
| [FR-68](use-cases/FR-68.md) | Thống kê hệ thống | [Thống kê](features/statistics/README.md) | [SystemStats](../app/Filament/Pages/SystemStats.php) | [SystemStatsTest](../tests/Feature/SystemStatsTest.php) |
| [FR-69](use-cases/FR-69.md) | Tổng quan doanh thu | [Thống kê](features/statistics/README.md) | [RevenueStats](../app/Filament/Pages/RevenueStats.php), [RevenueReportDateRange](../app/Filament/Support/RevenueReportDateRange.php) | [RevenueStatsTest](../tests/Feature/RevenueStatsTest.php) |
| [FR-70](use-cases/FR-70.md) | Thống kê người dùng | [Thống kê](features/statistics/README.md) | [UserStats](../app/Filament/Pages/UserStats.php) | [UserStatsTest](../tests/Feature/UserStatsTest.php) |
| [FR-71](use-cases/FR-71.md) | Thống kê khóa học theo trạng thái và danh mục | [Thống kê](features/statistics/README.md) | [CourseStats](../app/Filament/Pages/CourseStats.php) | [CourseStatsTest](../tests/Feature/CourseStatsTest.php) |
| [FR-72](use-cases/FR-72.md) | Thống kê ghi danh | [Thống kê](features/statistics/README.md) | [EnrollmentManagement](../app/Filament/Pages/EnrollmentManagement.php) | [EnrollmentStatsTest](../tests/Feature/EnrollmentStatsTest.php) |
| [FR-73](use-cases/FR-73.md) | Thống kê đánh giá | [Thống kê](features/statistics/README.md) | [ReviewStats](../app/Filament/Pages/ReviewStats.php) | [ReviewStatsTest](../tests/Feature/ReviewStatsTest.php) |
| [FR-101](use-cases/FR-101.md) | Biểu đồ và báo cáo doanh thu | [Thống kê](features/statistics/README.md) | [RevenueStats](../app/Filament/Pages/RevenueStats.php) | [RevenueStatsTest](../tests/Feature/RevenueStatsTest.php) |
| [FR-102](use-cases/FR-102.md) | Học viên mới và đang hoạt động | [Thống kê](features/statistics/README.md) | [UserStatsOverview](../app/Filament/Widgets/UserStatsOverview.php) | [UserStatsTest](../tests/Feature/UserStatsTest.php) |
| [FR-103](use-cases/FR-103.md) | Xếp hạng giảng viên theo đánh giá | [Thống kê](features/statistics/README.md) | [InstructorQuality](../app/Filament/Pages/InstructorQuality.php) | [InstructorQualityTest](../tests/Feature/InstructorQualityTest.php) |
| [FR-74](use-cases/FR-74.md) | Quản lý học viên | [Tài khoản](features/accounts/README.md) | [UserResource](../app/Filament/Resources/Users/UserResource.php) | [UserFilamentTest](../tests/Feature/UserFilamentTest.php) |
| [FR-75](use-cases/FR-75.md) | Hồ sơ và lịch sử ghi danh | [Tài khoản](features/accounts/README.md) | [ViewUser](../app/Filament/Resources/Users/Pages/ViewUser.php) | [UserFilamentTest](../tests/Feature/UserFilamentTest.php) |
| [FR-76](use-cases/FR-76.md) | Tìm kiếm học viên | [Tài khoản](features/accounts/README.md) | [UsersTable](../app/Filament/Resources/Users/Tables/UsersTable.php) | [UserFilamentTest](../tests/Feature/UserFilamentTest.php) |
| [FR-77](use-cases/FR-77.md) | Khóa học viên | [Tài khoản](features/accounts/README.md) | [UserAccountActions](../app/Filament/Support/UserAccountActions.php) `lockAction` | [UserFilamentTest](../tests/Feature/UserFilamentTest.php) |
| [FR-78](use-cases/FR-78.md) | Mở khóa học viên | [Tài khoản](features/accounts/README.md) | [UserAccountActions](../app/Filament/Support/UserAccountActions.php) `unlockAction` | [UserFilamentTest](../tests/Feature/UserFilamentTest.php) |
| [FR-79](use-cases/FR-79.md) | Xóa học viên | [Tài khoản](features/accounts/README.md) | [UserAccountActions](../app/Filament/Support/UserAccountActions.php) `deleteStudentAction`, [UsersTable](../app/Filament/Resources/Users/Tables/UsersTable.php) | [UserFilamentTest](../tests/Feature/UserFilamentTest.php) |
| [FR-80](use-cases/FR-80.md) | Đổi vai trò | [Tài khoản](features/accounts/README.md) | [UserAccountActions](../app/Filament/Support/UserAccountActions.php) `changeRoleAction`, [UserAccountGovernance](../app/Services/UserAccountGovernance.php) | [UserFilamentTest](../tests/Feature/UserFilamentTest.php), [RolePermissionsTest](../tests/Feature/RolePermissionsTest.php) |
| [FR-81](use-cases/FR-81.md) | Quản lý giảng viên | [Tài khoản](features/accounts/README.md) | [InstructorResource](../app/Filament/Resources/Instructors/InstructorResource.php) | [InstructorFilamentTest](../tests/Feature/InstructorFilamentTest.php) |
| [FR-82](use-cases/FR-82.md) | Hồ sơ và khóa học của giảng viên | [Tài khoản](features/accounts/README.md) | [ViewInstructor](../app/Filament/Resources/Instructors/Pages/ViewInstructor.php), [InstructorInfolist](../app/Filament/Resources/Instructors/Schemas/InstructorInfolist.php) | [InstructorFilamentTest](../tests/Feature/InstructorFilamentTest.php) |
| [FR-83](use-cases/FR-83.md) | Khóa giảng viên | [Tài khoản](features/accounts/README.md) | [UserAccountActions](../app/Filament/Support/UserAccountActions.php) `lockAction` | [InstructorFilamentTest](../tests/Feature/InstructorFilamentTest.php) |
| [FR-84](use-cases/FR-84.md) | Mở khóa giảng viên | [Tài khoản](features/accounts/README.md) | [UserAccountActions](../app/Filament/Support/UserAccountActions.php) `unlockAction` | [InstructorFilamentTest](../tests/Feature/InstructorFilamentTest.php) |
| [FR-85](use-cases/FR-85.md) | Xóa giảng viên | [Tài khoản](features/accounts/README.md) | [UserAccountActions](../app/Filament/Support/UserAccountActions.php) `deleteInstructorAction` | [InstructorFilamentTest](../tests/Feature/InstructorFilamentTest.php) |
| [FR-86](use-cases/FR-86.md) | Quản trị khóa học | [Khóa học](features/course/README.md) | [CourseResource](../app/Filament/Resources/Courses/CourseResource.php) | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php) |
| [FR-87](use-cases/FR-87.md) | Danh sách khóa học | [Khóa học](features/course/README.md) | [ListCourses](../app/Filament/Resources/Courses/Pages/ListCourses.php) | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php) |
| [FR-88](use-cases/FR-88.md) | Tìm khóa học | [Khóa học](features/course/README.md) | [CoursesTable](../app/Filament/Resources/Courses/Tables/CoursesTable.php) | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php) |
| [FR-89](use-cases/FR-89.md) | Lọc khóa học | [Khóa học](features/course/README.md) | [CoursesTable](../app/Filament/Resources/Courses/Tables/CoursesTable.php) | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php) |
| [FR-90](use-cases/FR-90.md) | Sửa thông tin khóa học | [Khóa học](features/course/README.md) | [EditCourse](../app/Filament/Resources/Courses/Pages/EditCourse.php) | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php) |
| [FR-91](use-cases/FR-91.md) | Xóa khóa học | [Khóa học](features/course/README.md) | [CourseManagementActions](../app/Filament/Support/CourseManagementActions.php) `deleteAction` | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php) |
| [FR-92](use-cases/FR-92.md) | Công khai lại bản đã duyệt | [Khóa học](features/course/README.md) | [CourseManagementActions](../app/Filament/Support/CourseManagementActions.php) `publishAction` | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php) |
| [FR-93](use-cases/FR-93.md) | Ngừng công khai | [Khóa học](features/course/README.md) | [CourseManagementActions](../app/Filament/Support/CourseManagementActions.php) `unpublishAction` | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php) |
| [FR-94](use-cases/FR-94.md) | Duyệt bản gửi | [Khóa học](features/course/README.md) | [CourseManagementActions](../app/Filament/Support/CourseManagementActions.php) `approveAction` | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php) |
| [FR-95](use-cases/FR-95.md) | Từ chối và gửi duyệt lại | [Khóa học](features/course/README.md) | [CourseManagementActions](../app/Filament/Support/CourseManagementActions.php) `rejectAction`, [CoursePublicationService](../app/Services/CoursePublicationService.php) | [CourseFilamentTest](../tests/Feature/CourseFilamentTest.php), [CoursePublicationTest](../tests/Feature/CoursePublicationTest.php) |
| [FR-96](use-cases/FR-96.md) | Quản lý danh mục | [Khóa học](features/course/README.md) | [CategoryResource](../app/Filament/Resources/Categories/CategoryResource.php) | [CategoryFilamentTest](../tests/Feature/CategoryFilamentTest.php) |
| [FR-104](use-cases/FR-104.md) | Quản lý đánh giá | [Đánh giá](features/review/README.md) | [ReviewResource](../app/Filament/Resources/Reviews/ReviewResource.php) | [ReviewFilamentTest](../tests/Feature/ReviewFilamentTest.php) |
| [FR-105](use-cases/FR-105.md) | Danh sách và bộ lọc đánh giá | [Đánh giá](features/review/README.md) | [ReviewsTable](../app/Filament/Resources/Reviews/Tables/ReviewsTable.php) | [ReviewFilamentTest](../tests/Feature/ReviewFilamentTest.php) |
| [FR-106](use-cases/FR-106.md) | Gỡ đánh giá vi phạm | [Đánh giá](features/review/README.md) | [ReviewActions](../app/Filament/Support/ReviewActions.php) `deleteAction` | [ReviewFilamentTest](../tests/Feature/ReviewFilamentTest.php) |
| [FR-107](use-cases/FR-107.md) | Quản lý báo cáo vi phạm | [Đánh giá](features/review/README.md) | [ReviewReportResource](../app/Filament/Resources/ReviewReports/ReviewReportResource.php) | [ReviewFilamentTest](../tests/Feature/ReviewFilamentTest.php) |
| [FR-108](use-cases/FR-108.md) | Chính sách và phân chia doanh thu | [Chi trả](features/revenue/README.md) | [RevenuePolicyResource](../app/Filament/Resources/Revenue/RevenuePolicyResource.php) | [RevenuePolicyTest](../tests/Feature/RevenuePolicyTest.php) |
| [FR-109](use-cases/FR-109.md) | Số dư và điều kiện chi trả | [Chi trả](features/revenue/README.md) | [InstructorBalanceResource](../app/Filament/Resources/Revenue/InstructorBalanceResource.php), [InstructorRevenueSummary](../app/Services/InstructorRevenueSummary.php) | [InstructorPayoutTest](../tests/Feature/InstructorPayoutTest.php) |
| [FR-110](use-cases/FR-110.md) | Quản lý chi trả cho giảng viên | [Chi trả](features/revenue/README.md) | [PayoutResource](../app/Filament/Resources/Revenue/PayoutResource.php), [ManageInstructorPayouts](../app/Services/ManageInstructorPayouts.php) | [InstructorPayoutTest](../tests/Feature/InstructorPayoutTest.php) |
| [FR-111](use-cases/FR-111.md) | Lịch sử chia doanh thu và chi trả | [Chi trả](features/revenue/README.md) | [CashFlowHistory](../app/Filament/Pages/CashFlowHistory.php), [RevenueHistoryController](../app/Http/Controllers/Instructor/RevenueHistoryController.php) | [CashFlowHistoryTest](../tests/Feature/CashFlowHistoryTest.php), [InstructorPayoutTest](../tests/Feature/InstructorPayoutTest.php) |

## Chức năng chưa có FR riêng trong bộ tài liệu này

Số mục trỏ tới [nghiệp vụ MVP](NGHIEP_VU_LEARNOVA_MVP.md). Kiểm tra đúng vai trò và đường đi của yêu cầu trước khi sửa. Các đường dẫn phía trên chủ yếu phục vụ học viên mua khóa học và quản trị viên.

| Chức năng | Mục MVP | Điểm vào | Test |
|---|---|---|---|
| Đăng nhập | §5 | [routes/auth.php](../routes/auth.php) | [AuthenticationTest](../tests/Feature/Auth/AuthenticationTest.php) |
| Đăng ký | §5 | [RegisterController](../app/Http/Controllers/Auth/RegisterController.php) | [RegistrationTest](../tests/Feature/Auth/RegistrationTest.php) |
| Quên và đặt lại mật khẩu | §5 | [ForgotPasswordController](../app/Http/Controllers/Auth/ForgotPasswordController.php), [ResetPasswordController](../app/Http/Controllers/Auth/ResetPasswordController.php) | [PasswordResetTest](../tests/Feature/Auth/PasswordResetTest.php) |
| Quyền theo vai trò | §5 | [User](../app/Models/User.php) | [RolePermissionsTest](../tests/Feature/RolePermissionsTest.php) |
| Tìm khóa học công khai | §6 | [CatalogController](../app/Http/Controllers/Student/CatalogController.php) | [StudentCatalogTest](../tests/Feature/StudentCatalogTest.php) |
| Danh sách khóa học của giảng viên | §7 | [CourseController](../app/Http/Controllers/Instructor/CourseController.php) | [InstructorCourseListTest](../tests/Feature/InstructorCourseListTest.php) |
| Soạn và chỉnh sửa khóa học | §7 | [CourseBasicService](../app/Services/CourseBasicService.php) | [CourseBasicTest](../tests/Feature/CourseBasicTest.php) |
| Gửi khóa học để duyệt | §7 | [CoursePublicationService](../app/Services/CoursePublicationService.php) | [CoursePublicationTest](../tests/Feature/CoursePublicationTest.php) |
| Giáo trình, chương và bài học | §8 | [Curriculum](../app/Livewire/Instructor/Curriculum.php) | [CurriculumTest](../tests/Feature/CurriculumTest.php) |
| Soạn bài và tệp đính kèm | §8 | [LessonEditor](../app/Livewire/Instructor/LessonEditor.php) | [LessonEditorTest](../tests/Feature/LessonEditorTest.php) |
| Ghi danh miễn phí | §9 | [FreeEnrollmentController](../app/Http/Controllers/FreeEnrollmentController.php) | [FreeEnrollmentTest](../tests/Feature/FreeEnrollmentTest.php) |
| Khóa học của tôi và tiến độ | §11 | [LearningController](../app/Http/Controllers/Student/LearningController.php) | [LearningProgressAndMyCoursesTest](../tests/Feature/LearningProgressAndMyCoursesTest.php) |
| Phát video, truy cập tệp | §11 | [LessonMediaAccessService](../app/Services/LessonMediaAccessService.php) | [LearningVideoPlaybackAndMediaTest](../tests/Feature/LearningVideoPlaybackAndMediaTest.php) |
| Học viên viết đánh giá | §12 | [ReviewController](../app/Http/Controllers/ReviewController.php) | [CourseReviewTest](../tests/Feature/CourseReviewTest.php) |
| Báo cáo của giảng viên | §13 | [InstructorReportController](../app/Http/Controllers/Instructor/InstructorReportController.php) | [InstructorReportsTest](../tests/Feature/InstructorReportsTest.php) |
| Tài khoản nhận tiền | §14 | [PayoutAccountController](../app/Http/Controllers/Instructor/PayoutAccountController.php) | [InstructorPayoutTest](../tests/Feature/InstructorPayoutTest.php) |
| Nhật ký quản trị | §15 | [SystemAuditLog](../app/Filament/Pages/SystemAuditLog.php) | [SystemAuditLogTest](../tests/Feature/SystemAuditLogTest.php) |

## Tra cứu theo công việc

- [Hướng dẫn chung và cách bàn giao](../AGENTS.md) · [Kiểm thử](../README.md#kiểm-thử) · [CI/CD](../README.md#cicd)
- [Kiến trúc mục tiêu](architecture/technology-stack-and-architecture.md) · [Cấu trúc bảng](database/schema.md) · [Quan hệ](database/relationships.md) · [Điều kiện dữ liệu](database/data-rules.md)
- [Quyết định về hạn đơn hàng](decisions/001-payment-timeout.md) · [Đặc tả IPN](vnpay.openapi.json) · [Triển khai và vận hành](devops/)
