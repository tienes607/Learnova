# Quản lý khóa học và danh mục

## Quản trị khóa học

- [FR-86](../../use-cases/FR-86.md), [FR-87](../../use-cases/FR-87.md), [FR-88](../../use-cases/FR-88.md), [FR-89](../../use-cases/FR-89.md) dùng [CourseResource](../../../app/Filament/Resources/Courses/CourseResource.php). Xem [ListCourses](../../../app/Filament/Resources/Courses/Pages/ListCourses.php) khi sửa tab, [CoursesTable](../../../app/Filament/Resources/Courses/Tables/CoursesTable.php) khi sửa tìm kiếm hoặc bộ lọc.
- [FR-90](../../use-cases/FR-90.md) đi qua [EditCourse](../../../app/Filament/Resources/Courses/Pages/EditCourse.php) và [CourseForm](../../../app/Filament/Resources/Courses/Schemas/CourseForm.php). Xem `updateMetadata()` của [CourseGovernance](../../../app/Services/CourseGovernance.php) khi sửa bản công khai. Kiểm tra bản nháp của giảng viên và phiên bản gắn với đơn cũ.
- [FR-91](../../use-cases/FR-91.md) dùng `hasDeletionConstraints()` và `softDelete()`. Kiểm tra ràng buộc ghi danh và đơn hàng trong [CourseFilamentTest](../../../tests/Feature/CourseFilamentTest.php).

## Xét duyệt và công khai

[CourseManagementActions](../../../app/Filament/Support/CourseManagementActions.php) nối thao tác ở danh sách và trang chi tiết với [CourseGovernance](../../../app/Services/CourseGovernance.php). Kiểm tra [CoursePolicy](../../../app/Policies/CoursePolicy.php) cho quyền thao tác và [CoursePublicationValidator](../../../app/Services/CoursePublicationValidator.php) cho điều kiện xuất bản.

Trong hộp thoại duyệt nhanh và [ViewCourse](../../../app/Filament/Resources/Courses/Pages/ViewCourse.php), [CourseRevisionComparison](../../../app/Filament/Support/CourseRevisionComparison.php) đối chiếu bản chờ duyệt với lần gửi đã xử lý gần nhất của giảng viên hoặc bản đã duyệt. [Bảng so sánh](../../../resources/views/filament/components/course-revision-comparison.blade.php) ghép chương và bài theo mã, hiển thị lý do từ chối lần trước và cho phép lọc thay đổi. Xem [CourseFilamentTest](../../../tests/Feature/CourseFilamentTest.php).

| Tình huống | Phương thức trong service |
|---|---|
| [FR-92](../../use-cases/FR-92.md) · Công khai lại | `publish()` kiểm tra bản đã được duyệt. |
| [FR-93](../../use-cases/FR-93.md) · Ngừng công khai | `unpublish()` xử lý lý do và trạng thái hiển thị. Kiểm tra quyền học của học viên đã ghi danh. |
| [FR-94](../../use-cases/FR-94.md) · Duyệt | `approve()` duyệt bản gửi và công khai phiên bản tương ứng trong luồng hiện tại. |
| [FR-95](../../use-cases/FR-95.md) · Từ chối | `reject()` lưu lý do và giữ bản đang công khai. [CoursePublicationService](../../../app/Services/CoursePublicationService.php) dùng `CourseGovernance::snapshotHash()` để so sánh nội dung với bản bị từ chối khi mở trang và khi gửi lại. |

Phân biệt trạng thái [CourseSubmission](../../../app/Models/CourseSubmission.php) với [Course](../../../app/Models/Course.php) và nội dung [CourseRevision](../../../app/Models/CourseRevision.php). Nếu thay đổi cả bước giảng viên nộp duyệt, xem [CourseController](../../../app/Http/Controllers/Instructor/CourseController.php) và [CoursePublicationTest](../../../tests/Feature/CoursePublicationTest.php).

[AccessActions](../../../app/Filament/Support/AccessActions.php) trên danh sách và chi tiết cho phép chặn hoặc mở khóa kèm lý do. [ManageLearningAccess](../../../app/Services/ManageLearningAccess.php) giữ nguyên phiên bản và quyền đã cấp, đồng thời ghi nhật ký. Chặn khóa ngăn học viên truy cập nội dung. Gỡ xuất bản theo FR-93 vẫn cho học viên có quyền tiếp tục học. Xem [ManageLearningAccessTest](../../../tests/Feature/ManageLearningAccessTest.php).

Khi sửa giá trực tiếp hoặc duyệt xuất bản, kiểm tra `assertSellingInstructor()` trong [CourseGovernance](../../../app/Services/CourseGovernance.php) theo [FR-80, BR03](../../use-cases/FR-80.md).

## Danh mục

[FR-96](../../use-cases/FR-96.md) dùng [CategoryResource](../../../app/Filament/Resources/Categories/CategoryResource.php) và [ManageCategories](../../../app/Services/ManageCategories.php). Ngoài test giao diện, tra [CategoryIntegrityTest](../../../tests/Feature/CategoryIntegrityTest.php) khi sửa quan hệ cha con hoặc điều kiện xóa.
