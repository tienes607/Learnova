# Tài khoản học viên và giảng viên

Cả hai danh sách quản trị cùng dùng [User](../../../app/Models/User.php). Kiểm tra truy vấn theo vai trò trong resource và quyền ở [UserPolicy](../../../app/Policies/UserPolicy.php) nếu một tài khoản xuất hiện sai danh sách.

| Phạm vi | Thành phần cần đọc |
|---|---|
| [FR-74](../../use-cases/FR-74.md), [FR-75](../../use-cases/FR-75.md), [FR-76](../../use-cases/FR-76.md) | [UserResource](../../../app/Filament/Resources/Users/UserResource.php), [UsersTable](../../../app/Filament/Resources/Users/Tables/UsersTable.php) và [UserInfolist](../../../app/Filament/Resources/Users/Schemas/UserInfolist.php). Kiểm tra cả xem nhanh và lịch sử ghi danh trên trang chi tiết. |
| [FR-81](../../use-cases/FR-81.md), [FR-82](../../use-cases/FR-82.md) | [InstructorResource](../../../app/Filament/Resources/Instructors/InstructorResource.php), [InstructorsTable](../../../app/Filament/Resources/Instructors/Tables/InstructorsTable.php) và [TaughtCoursesRelationManager](../../../app/Filament/Resources/Instructors/RelationManagers/TaughtCoursesRelationManager.php) cho khóa học đã dạy. [InstructorInfolist](../../../app/Filament/Resources/Instructors/Schemas/InstructorInfolist.php) lấy doanh thu đã điều chỉnh từ [InstructorRevenueSummary](../../../app/Services/InstructorRevenueSummary.php). |
| [FR-77](../../use-cases/FR-77.md), [FR-78](../../use-cases/FR-78.md), [FR-83](../../use-cases/FR-83.md), [FR-84](../../use-cases/FR-84.md) | Từ [UserAccountActions](../../../app/Filament/Support/UserAccountActions.php) đi tới `lock()`, `unlock()` trong [UserAccountGovernance](../../../app/Services/UserAccountGovernance.php). Với phiên đã đăng nhập, xem [EnsureUserIsActive](../../../app/Http/Middleware/EnsureUserIsActive.php). |
| [FR-79](../../use-cases/FR-79.md) | Xóa từng tài khoản và xóa hàng loạt trong `UsersTable` dùng chung `studentDeletionConfirmation()`. `hasStudentDeletionConstraints()` kiểm tra đơn hàng, ghi danh và báo cáo đánh giá của học viên. |
| [FR-85](../../use-cases/FR-85.md) | `hasInstructorDeletionConstraints()` kiểm tra các khóa chưa xóa của giảng viên. Một khóa đang công khai hoặc đã có ghi danh sẽ chặn thao tác xóa. |
| [FR-80](../../use-cases/FR-80.md) | `updateProfile()` gọi `changeRole()` khi đổi vai trò. `financialObligation()` trả về nguyên nhân đầu tiên chặn đổi vai trò theo BR02. BR03 còn được kiểm tra khi đổi giá hoặc duyệt khóa ở [CourseGovernance](../../../app/Services/CourseGovernance.php). Chi tiết đơn hàng và số dư phụ thuộc quyền của người thao tác. Xem [RolePermissionsTest](../../../tests/Feature/RolePermissionsTest.php). |

[Trung tâm hỗ trợ học viên](../../../app/Filament/Pages/StudentSupport.php) yêu cầu quyền xem học viên, đơn hàng và ghi danh. Tra cứu theo tên, email, mã đơn hoặc mã giao dịch. Cửa sổ chi tiết hiển thị tối đa 10 đơn và 10 ghi danh mới nhất, kèm liên kết tới danh sách đầy đủ và thao tác quản lý quyền học. Xem [OperationsTest](../../../tests/Feature/OperationsTest.php).

Chuông trên giao diện học viên và giảng viên mở [hộp thông báo](../../../resources/views/notifications.blade.php). [NotificationController](../../../app/Http/Controllers/NotificationController.php) giới hạn cả xem và đánh dấu đã đọc theo tài khoản đăng nhập. Kiểm tra [NotificationInboxTest](../../../tests/Feature/NotificationInboxTest.php).

Khi sửa thao tác dùng chung, chạy cả [UserFilamentTest](../../../tests/Feature/UserFilamentTest.php) và [InstructorFilamentTest](../../../tests/Feature/InstructorFilamentTest.php). Với đăng nhập hoặc khôi phục mật khẩu, bắt đầu từ [routes/auth.php](../../../routes/auth.php).
