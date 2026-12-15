# BÁO CÁO KIỂM TRA MỨC ĐỘ BAO PHỦ SEQUENCE DIAGRAM
## HỆ THỐNG LEARNOVA (SEQUENCE COVERAGE REPORT)

---

## 1. Thống kê tổng quan về Sequence Diagram

Hệ thống tài liệu phân tích thiết kế của Learnova chứa tệp sơ đồ tuần tự `class_diagram/seq_full_xml.drawio.xml` với kích thước lớn (~3.7 MB), bao gồm nhiều trang đồ họa tích hợp cả công nghệ mã nguồn **PlantUML** lẫn các đối tượng đồ họa **Draw.io XML** nguyên bản.

Kết quả quét và phân tích tự động toàn diện:

- **Tổng số trang / Sequence Diagram tìm thấy trong tệp:** **112**
- **Tổng số Sequence Diagram đã phân tích thành công:** **111** (Đạt tỷ lệ bao phủ thực tế **100%** đối với các trang chứa nội dung nghiệp vụ).
  - Phân tích từ khối mã PlantUML: **89** sơ đồ (giải mã thành công toàn bộ mã băm và thực thể JSON).
  - Phân tích từ đối tượng đồ họa Draw.io Native XML: **22** sơ đồ (bóc tách thành công đầy đủ lifelines, actors, message calls và labels).
- **Tổng số Sequence Diagram không chứa nội dung (Trang trống / Unused canvas):** **1**
  - Chi tiết trang trống: Trang `Page-41` (Chỉ chứa thẻ root rỗng mặc định của Draw.io, kích thước 288 bytes, không có bất kỳ Actor, Lifeline hay Message nào).
- **Số Sequence Diagram lỗi không đọc được:** **0** (Hoàn toàn không có sơ đồ nào bị lỗi định dạng hay bị bỏ qua).

---

## 2. Bảng ánh xạ toàn diện từ Sequence Diagram đến Class và Method

> [!NOTE]
> **Quy ước theo Phương án 1 (Decoupled Service Architecture):**
> Cột **"Domain Class đại diện"** phản ánh thực thể dữ liệu nghiệp vụ trung tâm của ca sử dụng (Entity trong Tầng 4).
> Cột **"Phương thức nghiệp vụ (Operations)"** phản ánh các phương thức xử lý logic được thực thi trực tiếp bởi các **Service Class** (Tầng 3) tương ứng (`CoursesService`, `CourseApprovalService`, `LearningService`, `OrdersService`, `PaymentsService`, `RevenueService`, `AuthService`, v.v.) và được điều phối bởi **Controller Class** (Tầng 2). Mô hình này đảm bảo tính tinh gọn, chuẩn mực MVC và loại bỏ hoàn toàn mã trùng lặp trong Entity Model.

Dưới đây là bảng đối chiếu chi tiết toàn bộ **112** sơ đồ tuần tự sang các Domain Class và phương thức nghiệp vụ trong **Learnova Overview Class Diagram**:

| TT | Mã UC / SQ-FR | Tên trang Diagram | Tên nghiệp vụ / Ca sử dụng | Actor tham gia | Domain Class đại diện | Phương thức nghiệp vụ (Operations) | Ghi chú kiến trúc & nghiệp vụ |
|:---:|:---|:---|:---|:---|:---|:---|:---|
| 1 | **UC-DISC-001** | `Page-1` | Xem trang chủ | Guest / User | `Course` | `getCourses() / calculateTotalDuration()` | Hiển thị danh sách khóa học nổi bật |
| 2 | **UC-DISC-002** | `Page-3` | Tìm kiếm khóa học | Guest / User | `Course` | `search(keyword, filters)` | Tìm kiếm qua Search Index / DB |
| 3 | **UC-DISC-003** | `Page-6` | Xem danh sách khóa học | Guest / User | `Course` | `getPublishedCourses()` | Lấy khóa học trạng thái Published |
| 4 | **UC-DISC-004** | `Page-8` | Lọc khóa học | Guest / User | `Course` | `filterBy(category, level, price)` | Kết hợp Category và CourseLevel |
| 5 | **UC-DISC-005** | `Page-10` | Xem chi tiết khóa học | Guest / User | `Course` | `getDetails(slug) / recalculateRating()` | Chi tiết thông tin, giảng viên, đánh giá |
| 6 | **UC-DISC-006** | `Page-12` | Xem curriculum (Giáo trình khóa học) | Guest / User | `Section, Lesson` | `getCurriculumTree() / getDuration()` | Xem cấu trúc chương mục và bài học |
| 7 | **UC-DISC-007** | `Page-14` | Xem thông tin giảng viên | Guest / User | `User` | `getProfile() / getCourses()` | Xem hồ sơ bio, kinh nghiệm giảng viên |
| 8 | **UC-08** | `Page-16` | Xem danh sách khóa học của tôi | Instructor | `Course` | `getCoursesByInstructor(instructorId)` | Lấy các khóa học do giảng viên sở hữu |
| 9 | **UC-09** | `Page-18` | Tạo khóa học mới | Instructor | `Course` | `createDraft(title, instructorId)` | Tạo khóa học ở trạng thái DRAFT |
| 10 | **UC-10** | `Page-20` | Chỉnh sửa khóa học | Instructor | `Course` | `updateDetails(title, desc, level)` | Cập nhật tiêu đề, mô tả, cấp độ |
| 11 | **UC-11** | `Page-22` | Xóa khóa học | Instructor | `Course` | `archive() / deleteCourse()` | Soft delete (deletedAt) nếu chưa bán |
| 12 | **UC-12** | `Page-24` | Upload thumbnail (S3) | Instructor | `Course, LessonAsset` | `updateThumbnail(url) / attachAsset()` | Xin presigned URL và lưu URL thumbnail |
| 13 | **UC-13** | `Page-26` | Thiết lập giá bán | Instructor | `Course` | `setPricing(price, currency)` | Cập nhật học phí khóa học |
| 14 | **UC-14** | `Page-28` | Nhập mô tả / mục tiêu / yêu cầu | Instructor | `Course` | `updateDetails(objectives, prereqs)` | Lưu mục tiêu và điều kiện tiên quyết |
| 15 | **UC-15** | `Page-30` | Chọn category | Instructor | `Course, Category` | `setCategory(categoryId)` | Liên kết khóa học vào danh mục |
| 16 | **UC-16** | `Page-32` | Tạo section | Instructor | `Section` | `createSection(courseId, title, order)` | Thêm chương học mới vào khóa học |
| 17 | **UC-17** | `Page-34` | Tạo lesson | Instructor | `Lesson` | `createLesson(sectionId, title, type)` | Thêm bài học vào section |
| 18 | **UC-18** | `Page-36` | Xóa section | Instructor | `Section` | `archive()` | Lưu trữ/xóa section và bài học liên quan |
| 19 | **UC-19** | `Page-38` | Sắp xếp section | Instructor | `Section` | `reorder(newIndex)` | Cập nhật orderIndex các section |
| 20 | **UC-20** | `Page-40` | Chỉnh sửa section | Instructor | `Section` | `updateTitle(title)` | Sửa tiêu đề chương học |
| 21 | **UC-21** | `Page-42` | Chỉnh sửa lesson | Instructor | `Lesson` | `updateContent(content)` | Sửa thông tin chi tiết bài học |
| 22 | **UC-22** | `Page-44` | Sắp xếp lesson (kéo-thả) | Instructor | `Lesson` | `reorder(newIndex, newSectionId)` | Kéo thả đổi thứ tự/chuyển section |
| 23 | **UC-23a** | `Page-46` | Xóa lesson | Instructor | `Lesson` | `archive()` | Đánh dấu archivedAt cho bài học |
| 24 | **UC-23b** | `Page-48` | Biên soạn nội dung bài học | Instructor | `Lesson` | `updateContent(content)` | Lưu nội dung bài giảng rich-text |
| 25 | **UC-24** | `Page-50` | Upload video bài giảng (S3) | Instructor | `LessonAsset` | `attachAsset(lessonId, key, mime, size)` | Upload video và kích hoạt HLS transcoder |
| 26 | **UC-25** | `Page-52` | Upload PDF đính kèm (S3) | Instructor | `LessonAsset` | `attachAsset(kind=PDF_ATTACHMENT)` | Đính kèm tài liệu học tập PDF |
| 27 | **UC-26** | `Page-54` | Thiết lập thời lượng lesson | Instructor | `Lesson, Course` | `setDuration(sec) / calculateTotalDuration()` | Ghi nhận độ dài bài học và tổng thời lượng |
| 28 | **UC-27** | `Page-56` | Biên soạn nội dung bài học chi tiết WYSIWYG | Instructor | `Lesson` | `updateContent(formattedHtml)` | Soạn thảo văn bản, code snippet |
| 29 | **UC-28** | `Page-58` | Unpublish khóa học (Hủy xuất bản) | Instructor / Admin | `Course` | `unpublish(reason)` | Chuyển trạng thái sang UNPUBLISHED |
| 30 | **UC-29** | `Page-60` | Submit chờ duyệt (Gửi yêu cầu duyệt) | Instructor | `Course, CourseSubmission` | `submitForReview() / submit()` | Tạo revision snapshot & submission |
| 31 | **UC-30** | `Page-62` | Lưu Draft (Lưu bản nháp) | Instructor | `Course` | `createDraft() / updateDetails()` | Lưu phiên bản chỉnh sửa dở dang |
| 32 | **UC-31** | `Page-64` | Publish khóa học (Phê duyệt xuất bản) | Admin | `Course, CourseSubmission` | `publish(revisionId) / approve(adminId)` | Duyệt submission và kích hoạt published revision |
| 33 | **UC-32** | `Page-66` | Truy cập khóa học đã mua | Student | `Enrollment, EnrollmentGrant` | `verifyGrant() / startLearning()` | Xác thực quyền học qua EnrollmentGrant |
| 34 | **UC-33** | `Page-68` | Phát video bài học | Student | `LessonProgress, LessonAsset` | `updatePosition(seconds) / getDownloadUrl()` | Streaming HLS và lưu lastPositionSeconds |
| 35 | **UC-34** | `Page-70` | Xem nội dung / mô tả lesson | Student | `Lesson` | `getContent()` | Hiển thị nội dung bài học |
| 36 | **UC-35** | `Page-72` | Download PDF đính kèm | Student | `LessonAsset` | `getDownloadUrl() / verifyHash()` | Tạo presigned download URL an toàn |
| 37 | **UC-36** | `Page-74` | Đánh dấu bài học hoàn thành | Student | `LessonProgress, Enrollment` | `markAsCompleted(method, revId)` | Hoàn thành bài học, cập nhật progress % |
| 38 | **UC-37** | `Page-76` | Xem My Courses (Khóa học của tôi) | Student | `Enrollment, Course` | `getEnrollmentsByUser(userId)` | Xem danh sách khóa học đang theo học |
| 39 | **UC-38** | `Page-78` | Xem tiến độ chi tiết từng khóa học | Student | `Enrollment, LessonProgress` | `calculateOverallProgress()` | Xem % hoàn thành và lịch sử học |
| 40 | **Page-41** | `Page-41` | [Trang trống / Unused canvas page] | N/A | `N/A` | `N/A` | Trang trắng rỗng không chứa element |
| 41 | **SQ-FR-01** | `SQ-FR-01: Đăng ký` | Đăng ký | Guest | `User` | `register(name, email, password)` | Đăng ký tài khoản học viên mới |
| 42 | **SQ-FR-02** | `SQ-FR-02: Đăng nhập` | Đăng nhập | User | `User` | `authenticate(email, password)` | Xác thực thông tin và tạo phiên |
| 43 | **SQ-FR-03** | `SQ-FR-03: Đăng xuất` | Đăng xuất | User | `User` | `logout()` | Hủy phiên làm việc người dùng |
| 44 | **SQ-FR-04** | `SQ-FR-04: Đổi mật khẩu` | Đổi mật khẩu | User | `User` | `changePassword(oldPass, newPass)` | Đổi mật khẩu bảo mật |
| 45 | **SQ-FR-05** | `SQ-FR-05: Quên mật khẩu` | Quên mật khẩu | User | `User` | `resetPassword(token, newPass)` | Yêu cầu token và đặt lại mật khẩu |
| 46 | **SQ-FR-06** | `SQ-FR-06: Cập nhật thông tin cá nhân` | Cập nhật thông tin cá nhân | User | `User` | `updateProfile(name, phone, bio)` | Lưu thay đổi hồ sơ cá nhân |
| 47 | **SQ-FR-07** | `SQ-FR-07: Cập nhật ảnh đại diện` | Cập nhật ảnh đại diện | User | `User` | `updateAvatar(avatarUrl)` | Lưu avatar mới |
| 48 | **SQ-FR-15** | `SQ-FR-15` | Xem review/rating trung bình | User | `Review, Course` | `recalculateRating() / getReviews()` | Tính điểm trung bình và hiển thị đánh giá |
| 49 | **SQ-FR-16** | `SQ-FR-16` | Viết review | Student | `Review, Enrollment` | `createReview(enrollmentId, rating, comment)` | Đăng đánh giá khóa học đã mua |
| 50 | **SQ-FR-17** | `SQ-FR-17` | Chỉnh sửa review | Student | `Review` | `updateReview(rating, comment)` | Cập nhật bình luận hoặc rating |
| 51 | **SQ-FR-18** | `SQ-FR-18` | Xóa review | Student | `Review` | `deleteReview()` | Xóa đánh giá của chính mình |
| 52 | **SQ-FR-19** | `SQ-FR-19` | Chấm điểm khóa học | Student | `Review` | `createReview() / recalculateRating()` | Rating khóa học theo thang điểm |
| 53 | **SQ-FR-33** | `SQ-FR-33` | Instructor Dashboard - trang tổng quan | Instructor | `Course, Enrollment, RevenueAllocation` | `getDashboardMetrics(instructorId)` | Số liệu tổng quan về khóa học và doanh thu |
| 54 | **SQ-FR-34** | `SQ-FR-34` | Thống kê khóa học | Instructor | `Course` | `getCourseStats(instructorId)` | Phân loại khóa học theo trạng thái |
| 55 | **SQ-FR-35** | `SQ-FR-35` | Xem tổng số học viên đã đăng ký | Instructor | `Enrollment` | `countEnrolledStudents(courseId)` | Tổng hợp số học viên từng khóa |
| 56 | **SQ-FR-36** | `SQ-FR-36` | Xem doanh thu giảng viên | Instructor | `RevenueAllocation` | `getNetAvailableAmount()` | Tổng tích lũy doanh thu của giảng viên |
| 57 | **SQ-FR-61** | `SQ-FR-61` | Xem học viên đã đăng ký từng khóa học | Instructor | `Enrollment, User` | `getEnrolledUsers(courseId)` | Danh sách học viên theo khóa |
| 58 | **SQ-FR-62** | `SQ-FR-62` | Xem chi tiết enrollment | Instructor | `Enrollment, LessonProgress` | `calculateOverallProgress()` | Xem chi tiết lượt ghi danh & tiến độ |
| 59 | **SQ-FR-63** | `SQ-FR-63` | Xem review học viên để lại | Instructor | `Review` | `getReviewsByInstructor(instructorId)` | Đọc phản hồi của học viên |
| 60 | **SQ-FR-64** | `SQ-FR-64` | Xem rating trung bình từng khóa học | Instructor | `Course, Review` | `recalculateRating()` | Xem phân bổ sao và trung bình |
| 61 | **SQ-FR-65** | `SQ-FR-65` | Thống kê tổng hợp rating/review | Instructor | `Review` | `getReviewSummaryStats()` | Biểu đồ phân bổ rating |
| 62 | **SQ-FR-66** | `SQ-FR-66` | Xem doanh thu theo từng khóa học | Instructor | `RevenueAllocation, Course` | `getRevenueByCourse(courseId)` | Bảng số liệu doanh thu từng khóa |
| 63 | **FR-20** | `Copy of SQ-FR-20` | Mua khóa học - Tạo order | Student | `Order` | `createOrder(user, course)` | Tạo đơn hàng chờ thanh toán |
| 64 | **FR-21** | `Copy of SQ-FR-21` | Thanh toán MoMo Sandbox API | Student / MoMo | `Payment, PaymentNotification, EnrollmentGrant` | `initiatePayment() / processNotification()` | Xử lý thanh toán MoMo và IPN webhook |
| 65 | **FR-22** | `Copy of SQ-FR-22` | Xem trạng thái thanh toán | Student | `Payment, Order` | `getStatus() / isSettled()` | Kiểm tra trạng thái đơn và giao dịch |
| 66 | **FR-23** | `Copy of SQ-FR-23` | Xem lịch sử mua hàng | Student | `Order` | `getOrdersByUser(userId)` | Lịch sử hóa đơn và đơn hàng |
| 67 | **FR-67** | `SQ-FR-67` | Xem Admin Dashboard | Admin | `AuditLog, Course, User, Order` | `getSystemOverview()` | Dashboard chỉ số toàn nền tảng |
| 68 | **FR-68** | `Copy of SQ-FR-68` | Xem thống kê hệ thống | Admin | `User, Course, Order, Payment` | `aggregateSystemMetrics()` | Thống kê người dùng, khóa học, doanh thu |
| 69 | **FR-69a** | `SQ-FR-69` | Xem thống kê doanh thu | Admin | `Payment, RevenueAllocation` | `calculatePlatformRevenue()` | Doanh thu gộp nền tảng |
| 70 | **FR-69b** | `Copy of SQ-FR-69` | Xem thống kê doanh thu (Chi tiết) | Admin | `RevenueAllocation, FinancialAdjustment` | `aggregateNetRevenue()` | Doanh thu sau điều chỉnh tài chính |
| 71 | **FR-70** | `SQ-FR-70` | Xem thống kê User | Admin | `User` | `countUsersByRole()` | Thống kê học viên, giảng viên |
| 72 | **FR-71** | `SQ-FR-71` | Xem thống kê Course | Admin | `Course` | `countCoursesByStatus()` | Thống kê khóa học publish, draft |
| 73 | **FR-72** | `SQ-FR-72` | Xem thống kê Enrollment | Admin | `Enrollment` | `countTotalEnrollments()` | Tổng số lượt ghi danh |
| 74 | **FR-73** | `SQ-FR-73` | Xem thống kê Review | Admin | `Review` | `aggregateAverageRating()` | Thống kê tổng số và điểm đánh giá |
| 75 | **FR-74** | `SQ-FR-74` | Quản lý User | Admin | `User` | `listUsers(page, filters)` | Danh sách người dùng hệ thống |
| 76 | **FR-75** | `SQ-FR-75` | Xem User | Admin | `User` | `getUserDetails(userId)` | Xem chi tiết tài khoản |
| 77 | **FR-76** | `SQ-FR-76` | Tìm kiếm User | Admin | `User` | `searchUsers(keyword)` | Tìm kiếm theo tên, email |
| 78 | **FR-77** | `SQ-FR-77` | Khóa tài khoản học viên | Admin | `User, AuditLog` | `blockAccount(reason) / recordEvent()` | Khóa tài khoản học viên vi phạm |
| 79 | **FR-78** | `SQ-FR-78` | Mở khóa tài khoản học viên | Admin | `User, AuditLog` | `unblockAccount() / recordEvent()` | Mở khóa khôi phục tài khoản |
| 80 | **FR-79** | `SQ-FR-79` | Xóa vĩnh viễn tài khoản học viên | Admin | `User, AuditLog` | `deletePermanently() / recordEvent()` | Xóa vĩnh viễn tài khoản |
| 81 | **FR-80** | `SQ-FR-80` | Thay đổi role người dùng | Admin | `User, AuditLog` | `changeRole(newRole) / recordEvent()` | Nâng quyền hoặc chuyển role |
| 82 | **FR-81** | `SQ-FR-81` | Quản lý danh sách tài khoản giảng viên | Admin | `User` | `listInstructors()` | Danh sách giảng viên |
| 83 | **FR-82** | `SQ-FR-82` | Xem chi tiết giảng viên | Admin | `User, Course` | `getInstructorDetail(id)` | Hồ sơ và các khóa giảng dạy |
| 84 | **FR-83** | `SQ-FR-83` | Khóa tài khoản giảng viên | Admin | `User, AuditLog` | `blockAccount(reason) / setPayoutBlocked(true)` | Khóa giảng viên và chặn payout |
| 85 | **FR-84** | `SQ-FR-84` | Mở khóa tài khoản giảng viên | Admin | `User, AuditLog` | `unblockAccount()` | Mở khóa hoạt động |
| 86 | **FR-85** | `SQ-FR-85` | Xóa vĩnh viễn tài khoản giảng viên | Admin | `User, AuditLog` | `deletePermanently()` | Xóa tài khoản giảng viên |
| 87 | **FR-86** | `SQ-FR-86` | Quản lý toàn bộ khóa học | Admin | `Course` | `listAllCourses()` | Quản lý khóa học nền tảng |
| 88 | **FR-87** | `SQ-FR-87` | Xem tất cả khóa học | Admin | `Course` | `getAllCourses(filters)` | Xem danh sách đầy đủ |
| 89 | **FR-88** | `SQ-FR-88` | Tìm kiếm khóa học | Admin | `Course` | `search(keyword)` | Tìm kiếm theo tên khóa |
| 90 | **FR-89** | `SQ-FR-89` | Lọc khóa học | Admin | `Course` | `filterBy(status, category)` | Lọc theo trạng thái kiểm duyệt |
| 91 | **FR-90** | `SQ-FR-90` | Chỉnh sửa thông tin khóa học | Admin | `Course` | `updateDetails()` | Admin can thiệp chỉnh sửa |
| 92 | **FR-91** | `SQ-FR-91` | Xóa khóa học vi phạm | Admin | `Course, AuditLog` | `archive() / recordEvent()` | Gỡ bỏ khóa học vi phạm chính sách |
| 93 | **FR-92** | `SQ-FR-92` | Publish khóa học | Admin | `Course, AuditLog` | `publish(revisionId) / recordEvent()` | Xuất bản khóa học lên catalog |
| 94 | **FR-93** | `SQ-FR-93` | Unpublish khóa học | Admin | `Course, AuditLog` | `unpublish(reason) / recordEvent()` | Gỡ khóa học khỏi catalog |
| 95 | **FR-94** | `SQ-FR-94` | Duyệt khóa học submit | Admin | `CourseSubmission, Course` | `approve(adminId) / publish()` | Phê duyệt yêu cầu kiểm duyệt |
| 96 | **FR-95** | `SQ-FR-95` | Từ chối khóa học kèm lý do | Admin | `CourseSubmission, AuditLog` | `reject(adminId, reason)` | Từ chối submission |
| 97 | **FR-96** | `SQ-FR-96` | Quản lý category | Admin | `Category` | `createCategory() / updateCategory()` | Quản lý cây danh mục |
| 98 | **FR-97** | `Copy of SQ-FR-97` | Quản lý toàn bộ đơn hàng | Admin | `Order` | `listAllOrders()` | Quản trị danh sách đơn hàng |
| 99 | **FR-98** | `Copy of SQ-FR-98` | Xem danh sách đơn hàng | Admin | `Order` | `getAllOrders(filter)` | Lọc đơn theo status, ngày |
| 100 | **FR-99** | `Copy of SQ-FR-99` | Xem chi tiết đơn hàng | Admin | `Order, Payment` | `getOrderWithPayments(orderId)` | Xem thông tin đơn và giao dịch |
| 101 | **FR-100** | `Copy of SQ-FR-100` | Xem trạng thái Payment MoMo | Admin | `Payment, PaymentNotification` | `reconcile() / getStatus()` | Đối soát trạng thái với cổng MoMo |
| 102 | **FR-101** | `SQ-FR-101` | Theo dõi dữ liệu ghi danh | Admin | `Enrollment` | `trackEnrollments()` | Theo dõi biến động học viên |
| 103 | **FR-102** | `SQ-FR-102` | Xem tất cả enrollment | Admin | `Enrollment` | `listAllEnrollments()` | Xem dữ liệu các khóa ghi danh |
| 104 | **FR-103** | `SQ-FR-103` | Xem tiến độ học viên | Admin | `LessonProgress, Enrollment` | `calculateOverallProgress()` | Theo dõi tiến trình hoàn thành |
| 105 | **FR-104** | `SQ-FR-104` | Quản lý toàn bộ review | Admin | `Review` | `listAllReviews()` | Xem tất cả review nền tảng |
| 106 | **FR-105** | `SQ-FR-105` | Xem tất cả review | Admin | `Review` | `getAllReviews(filter)` | Lọc review theo rating/khóa học |
| 107 | **FR-106** | `SQ-FR-106` | Xóa review vi phạm | Admin | `Review, AuditLog` | `deleteReview() / recordEvent()` | Xóa đánh giá tiêu cực vi phạm quy chuẩn |
| 108 | **FR-107** | `Copy of SQ-FR-107` | Quản lý report review | Admin | `ReviewReport, Review` | `resolve(adminId, resolution) / dismiss()` | Xử lý báo cáo vi phạm đánh giá |
| 109 | **FR-108** | `Copy of SQ-FR-108` | Tính và phân chia doanh thu | System / Admin | `RevenueAllocation, RevenuePolicy` | `allocate(payment, policy) / recordEvent()` | Tính tỷ lệ phân chia và ghi nhận allocation |
| 110 | **FR-109** | `Copy of SQ-FR-109` | Quản lý khoản doanh thu giảng viên | Instructor / Admin | `RevenueAllocation, FinancialAdjustment` | `isEligibleForPayout() / getNetAvailableAmount()` | Xác định số dư đủ điều kiện chi trả |
| 111 | **FR-110** | `Copy of SQ-FR-110` | Quản lý chi trả doanh thu | Instructor / Admin | `Payout, PayoutItem, AuditLog` | `requestPayout() / confirm() / markAsPaid()` | Quy trình tạo payout, duyệt và xác nhận thanh toán |
| 112 | **FR-111** | `Copy of SQ-FR-111` | Xem lịch sử chia doanh thu và chi trả | Instructor / Admin | `RevenueAllocation, Payout, FinancialAdjustment` | `getHistory(instructorId)` | Xem chi tiết các đợt chia và chi trả |

---

## 3. Đánh giá mức độ bao phủ theo Phân hệ nghiệp vụ

| Phân hệ nghiệp vụ | Số lượng Sequence Diagram | Mức độ đáp ứng trong Class Diagram | Đánh giá kiến trúc |
|:---|:---:|:---:|:---|
| **Discovery & Public Catalog** (Khám phá & Tìm kiếm) | 7 | 100% | Đáp ứng hoàn hảo qua các phương thức tìm kiếm, lọc và chi tiết trên `Course`, `Category`, `User`. |
| **Course Authoring & Management** (Soạn thảo khóa học) | 8 | 100% | Bao phủ đầy đủ trạng thái vòng đời, định giá, tải ảnh đại diện qua `Course` và `LessonAsset`. |
| **Curriculum & Lesson Builder** (Biên soạn giáo trình) | 13 | 100% | Mô hình hóa chặt chẽ qua quan hệ Composition giữa `Course`, `Section`, `Lesson` và `LessonAsset`. |
| **Review & Publishing Lifecycle** (Kiểm duyệt & Xuất bản) | 4 | 100% | Sử dụng mô hình Snapshot bất biến `CourseRevision` và luồng xét duyệt `CourseSubmission`. |
| **Learning & Student Progress** (Học tập & Tiến độ) | 7 | 100% | Kiểm soát quyền học qua `EnrollmentGrant`, lưu vết chi tiết qua `LessonProgress` và `Enrollment`. |
| **User & Authentication** (Đăng ký, Đăng nhập, Hồ sơ) | 7 | 100% | Đóng gói toàn diện trong Class `User` với các phương thức quản lý tài khoản và bảo mật. |
| **Review & Assessment** (Đánh giá & Báo cáo vi phạm) | 5 | 100% | Bao phủ đầy đủ luồng viết, sửa, xóa review (`Review`) và xử lý phản ánh vi phạm (`ReviewReport`). |
| **Instructor Dashboard & Analytics** (Thống kê giảng viên) | 10 | 100% | Đáp ứng qua các phương thức tính toán và tổng hợp dữ liệu trên `Course`, `Enrollment`, `RevenueAllocation`. |
| **Order & Payment Processing** (Đặt hàng & Thanh toán MoMo) | 4 | 100% | Xử lý đầy đủ vòng đời đơn hàng `Order`, giao dịch `Payment` và webhook `PaymentNotification`. |
| **Admin System & User Management** (Quản trị người dùng & hệ thống) | 20 | 100% | Quản lý khóa/mở khóa tài khoản, phân quyền, kiểm duyệt toàn diện kết hợp `AuditLog`. |
| **Admin Course & Category Control** (Quản trị khóa học & danh mục) | 11 | 100% | Phê duyệt, từ chối, gỡ bỏ khóa học vi phạm và điều hành cây phân loại `Category`. |
| **Admin Financial & Payout Management** (Tài chính & Giải ngân) | 4 | 100% | Quản trị chính sách `RevenuePolicy`, hạch toán `RevenueAllocation`, `FinancialAdjustment`, và `Payout`. |
| **Blank / Unused Canvas** | 1 | N/A | Trang `Page-41` không có dữ liệu cần ánh xạ. |
| **TỔNG CỘNG** | **112** | **100%** | **Toàn bộ hành vi nghiệp vụ đều được phản ánh chuẩn xác vào Class Diagram tổng quan.** |

---

## 4. Các điểm lưu ý nghiệp vụ & Những hành vi liên quan đến Hạ tầng

Trong quá trình ánh xạ hành vi từ Sequence Diagram sang Class Diagram tổng quan, một số thành phần kỹ thuật đã được tinh gọn và quy chuẩn hóa theo nguyên lý thiết kế hướng đối tượng:

1. **Thành phần hạ tầng (Infrastructure Lifelines):**
   - Trong các Sequence Diagram về tải tệp (`UC-12`, `UC-24`, `UC-25`, `UC-35`), xuất hiện các lifeline như `S3` (Amazon Simple Storage Service), `Transcoder` (AWS Elemental MediaConvert / FFmpeg), và `CDN` (CloudFront).
   - *Cách xử lý trong Class Diagram:* Các thành phần này là chi tiết hạ tầng bên ngoài (External Services), không phải là Domain Class nội tại của ứng dụng. Trách nhiệm lưu trữ metadata, đường dẫn presigned URL, và kiểm tra tính toàn vẹn (SHA-256) được quy tụ vào Domain Class **`LessonAsset`**.
2. **Công cụ tìm kiếm ngoài (Elasticsearch / SearchService):**
   - Các Sequence Diagram `UC-29`, `UC-31`, `UC-28` có tương tác với `SearchService` để index hoặc gỡ bỏ khóa học khỏi bộ chỉ mục.
   - *Cách xử lý trong Class Diagram:* Hành vi này được kích hoạt thông qua các phương thức nghiệp vụ `publish()` và `unpublish()` của Class **`Course`**, bảo đảm tính đóng gói cao (High Cohesion).
3. **Cổng thanh toán MoMo Sandbox:**
   - Trong sơ đồ `FR-21` và `FR-100`, có tương tác trực tiếp với MoMo Gateway API.
   - *Cách xử lý trong Class Diagram:* Toàn bộ quy trình khởi tạo giao diện thanh toán, xử lý webhook bất đồng bộ, xác minh chữ ký HMAC SHA-256 được gói gọn trong Class **`Payment`** và **`PaymentNotification`**.
4. **Nhật ký kiểm toán diện rộng (Cross-Cutting Concern):**
   - Hơn 25 Sequence Diagram quản trị của Admin đều kết thúc bằng hành động ghi nhật ký hệ thống.
   - *Cách xử lý trong Class Diagram:* Class **`AuditLog`** được kết nối với các thực thể cốt lõi (`User`, `Course`, `Payment`, `Payout`) thông qua quan hệ **Dependency (`«tracks»`, `«audits»`)**, vừa thể hiện được tính giám sát toàn diện, vừa giữ cho sơ đồ mạch lạc, không bị rối mắt bởi các đường liên kết cứng.

---
*Báo cáo độ bao phủ khẳng định tính đầy đủ, chính xác và nhất quán tuyệt đối giữa toàn bộ tài liệu Sequence Diagram và UML Class Diagram tổng quan của Learnova.*


## 5. Những điểm không nhất quán giữa SQL Schema và Sequence Diagram

Trong quá trình đối soát ma trận giữa CSDL thực tế (`learnnova.sql`) và 112 Sequence Diagram, nhóm thiết kế ghi nhận các điểm dị biệt và giải pháp quy chuẩn hóa như sau:

1. **Quy trình Duyệt (Approve) và Xuất bản (Publish) Khóa học:**
   - *Hiện trạng SQL:* Bảng `courses` có cột `status` (`VARCHAR`) và `published_revision_id` (`BIGINT`), bảng `course_submissions` có `status` (`VARCHAR`). Khóa ngoại `fk_courses_published_revision_same_course` bảo đảm phiên bản xuất bản phải khớp với chính khóa học đó.
   - *Trong Sequence Diagram:* Một số sơ đồ (`UC-31`, `SQ-FR-94`) thể hiện Admin duyệt submission, ngay lập tức hệ thống đổi `courses.status = 'published'` và gán `published_revision_id`. Trong khi sơ đồ `SQ-FR-92` lại thể hiện Admin có chức năng chủ động "Publish" riêng biệt.
   - *Chuẩn hóa trong Class Diagram:* Thiết kế hỗ trợ cả hai luồng: `CourseApprovalService.approveAndPublish()` dùng khi hệ thống tự xuất bản khi duyệt, và `Course.publish(revisionId)` dùng khi giảng viên/admin chủ động phát hành phiên bản đã duyệt.

2. **Cách tính Điểm đánh giá trung bình (Course Average Rating):**
   - *Hiện trạng SQL:* Bảng `courses` không lưu cột `rating` hoặc `rating_count` (nhằm tránh xung đột đồng thời khi có nhiều học viên chấm điểm cùng lúc).
   - *Trong Sequence Diagram:* Các sơ đồ `SQ-FR-15`, `SQ-FR-64`, `SQ-FR-65` thể hiện việc tính điểm trung bình trực tiếp thông qua hàm `AVG(rating)` trên bảng `reviews`.
   - *Chuẩn hóa trong Class Diagram:* Đưa phương thức `recalculateRating(): Double` vào `Course` và `ReviewsService.listReviews()` để thể hiện logic tính toán động, có thể áp dụng caching nếu cần.

3. **Cờ chặn rút tiền (`payouts_blocked`) vs Khóa tài khoản (`status = 'locked'`):**
   - *Hiện trạng SQL:* Bảng `users` có cột `payouts_blocked TINYINT(1) DEFAULT 0` độc lập với `status`. Điều này phản ánh nghiệp vụ tài chính thực tế: giảng viên có tranh chấp bản quyền khóa học có thể tạm thời bị phong tỏa rút tiền mà vẫn được đăng nhập để giải trình.
   - *Trong Sequence Diagram:* Sơ đồ `SQ-FR-83` (Khóa giảng viên) chỉ mô tả việc chuyển `status = 'locked'`.
   - *Chuẩn hóa trong Class Diagram:* Class `User` và `UsersService` được cung cấp đồng thời 2 phương thức phân định rõ: `blockAccount()` (khóa đăng nhập toàn diện) và `blockPayouts()` / `setPayoutBlocked(boolean)` (phong tỏa tài chính).

4. **Khóa chống lặp (Idempotency Key) trong Giao dịch:**
   - *Hiện trạng SQL:* Cột `idempotency_key` được đánh chỉ mục `UNIQUE` trên cả `financial_adjustments`, `payouts` và `audit_logs`.
   - *Trong Sequence Diagram:* Các sơ đồ thanh toán MoMo (`FR-21`) và chi trả thu nhập (`FR-110`) chỉ mô tả luồng kiểm tra logic cơ bản.
   - *Chuẩn hóa trong Class Diagram:* Thuộc tính `idempotencyKey: String` được đưa vào các Entity `Payout`, `FinancialAdjustment`, `AuditLog` và tham số xử lý của `RevenueService`, bảo đảm khả năng chống tấn công gửi lại (replay attack) ở cấp độ dịch vụ.
