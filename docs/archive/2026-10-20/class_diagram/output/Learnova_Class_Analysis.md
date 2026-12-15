# BÁO CÁO PHÂN TÍCH THIẾT KẾ UML CLASS DIAGRAM TỔNG QUAN
## HỆ THỐNG LEARNOVA – NỀN TẢNG HỌC TRỰC TUYẾN (E-LEARNING)
### (Kiến trúc phân tầng chuẩn 4 tầng: Enums – Controllers – Services – Entities theo Phương án 1)

---

## 1. Giới thiệu tổng quan & Quyết định thiết kế kiến trúc

Hệ thống **Learnova** là nền tảng đào tạo trực tuyến quy mô lớn hỗ trợ đa vai trò người dùng (Học viên - Student, Giảng viên - Instructor, Quản trị viên - Admin). Hệ thống bao quát toàn diện chu trình sống của khóa học: từ khâu biên soạn bài giảng đa phương tiện (Video HLS, PDF, Thumbnail qua Amazon S3), kiểm duyệt và xuất bản thông qua mô hình phiên bản bất biến (**CourseRevision**), đến đặt hàng, thanh toán qua cổng điện tử MoMo Sandbox, cấp chứng thư học tập (**EnrollmentGrant**), theo dõi tiến trình chi tiết (**LessonProgress**), đánh giá & báo cáo vi phạm (**Review & ReviewReport**), và hạch toán chia sẻ doanh thu khắt khe (**Revenue Allocation, Financial Adjustment & Payout**) đi kèm hệ thống nhật ký kiểm toán bất biến (**Audit Trail**).

### Quyết định thiết kế kiến trúc (Phương án 1 - Decoupled Service Architecture):
Theo yêu cầu thiết kế theo **Phương án 1** kết hợp đặc thù kiến trúc Laravel MVC / Eloquent ORM:
1. **Phân tách trách nhiệm triệt để (Separation of Concerns):**
   - **Tầng Entity (Model Layer):** Chứa toàn bộ định nghĩa cấu trúc dữ liệu, các thuộc tính, kiểu dữ liệu, ràng buộc khóa chính/khóa ngoại và các mối quan hệ liên kết dữ liệu giữa các thực thể. Các Entity **không chứa phương thức nghiệp vụ** (Anemic Domain Model pattern phổ biến trong hệ sinh thái Laravel/ActiveRecord), loại bỏ hoàn toàn sự trùng lặp phương thức giữa Model và Service.
   - **Tầng Service (Business Logic Layer):** Nắm giữ toàn bộ các phương thức xử lý logic nghiệp vụ, tính toán thời lượng, kiểm duyệt, thay đổi trạng thái vòng đời, hạch toán doanh thu, xác thực chữ ký số thanh toán và ghi nhật ký kiểm toán.
   - **Tầng Controller (Presentation / API Layer):** Tiếp nhận yêu cầu HTTP/gRPC, xử lý ủy quyền và điều phối luồng gọi sang các Service tương ứng.
2. **Hình thức trực quan của Package / Khung phân tầng:**
   - Các khung Package / Phân tầng được thiết lập chế độ **trong suốt hoàn toàn (`fillColor=none`)** với đường viền nét đứt tinh tế (`strokeColor=#A0AEC0`, `stroke-dasharray=6,4`), không sử dụng màu nền để tránh gây rối mắt và làm chìm các thẻ Class.
   - Các Class bên trong giữ nguyên hệ màu sắc trực quan chuẩn mực:
     - **Tầng 1 - Enums & Supporting Types:** Xanh dương nhạt (`#B1DDF0`, viền `#10739E`).
     - **Tầng 2 - Controller Layer:** Tím nhạt (`#E1D5E7`, viền `#9673A6`).
     - **Tầng 3 - Service Layer:** Xanh lá nhạt (`#D5E8D4`, viền `#82B366`).
     - **Tầng 4 - Domain Entity Model:** Vàng nhạt (`#FFF2CC`, viền `#D6B656`).

---

## 2. Danh mục đầy đủ các lớp theo 4 tầng kiến trúc

### 2.1. Tầng 1: Enums & Supporting Types (15 Enums)

| STT | Tên Enum | Giá trị liệt kê (Values) | Ý nghĩa nghiệp vụ |
|:---:|:---|:---|:---|
| 1 | **Role** | `student`, `instructor`, `admin` | Phân quyền vai trò người dùng hệ thống. |
| 2 | **UserStatus** | `active`, `locked` | Trạng thái hoạt động của tài khoản người dùng. |
| 3 | **CourseStatus** | `draft`, `pending`, `approved`, `published`, `unpublished`, `rejected` | Trạng thái vòng đời khóa học (soạn thảo, chờ duyệt, công khai, gỡ bỏ). |
| 4 | **CourseLevel** | `beginner`, `intermediate`, `advanced`, `all_levels` | Cấp độ độ khó của khóa học. |
| 5 | **MediaType** | `video`, `pdf`, `text` | Định dạng nội dung bài giảng. |
| 6 | **AssetKind** | `video`, `pdf`, `thumbnail`, `attachment` | Phân loại tệp tài nguyên đám mây S3. |
| 7 | **SubmissionStatus** | `pending`, `approved`, `rejected` | Trạng thái hồ sơ gửi duyệt khóa học. |
| 8 | **OrderStatus** | `pending`, `completed`, `cancelled`, `expired` | Trạng thái đơn đặt mua khóa học. |
| 9 | **PaymentStatus** | `pending`, `success`, `failed`, `cancelled` | Trạng thái giao dịch cổng thanh toán. |
| 10 | **PaymentProvider** | `momo`, `vnpay`, `zalopay`, `stripe` | Đơn vị cổng thanh toán số trung gian. |
| 11 | **CompletionMethod** | `manual`, `auto_video` | Phương thức xác nhận hoàn thành bài học (học viên bấm tay hoặc video tự chạy hết). |
| 12 | **PayoutStatus** | `pending`, `processing`, `completed`, `failed`, `cancelled` | Trạng thái lệnh rút/chi trả thu nhập cho giảng viên. |
| 13 | **AdjustmentKind** | `refund`, `chargeback`, `manual_correction` | Phân loại bút toán điều chỉnh tài chính. |
| 14 | **ReviewStatus** | `published`, `hidden`, `deleted` | Trạng thái hiển thị của đánh giá học viên. |
| 15 | **ReportStatus** | `pending`, `resolved`, `dismissed` | Trạng thái xử lý báo cáo vi phạm đánh giá. |

---

### 2.2. Tầng 2 & 3: Controller Layer & Service Layer (14 Cặp Controller - Service)

Toàn bộ các nghiệp vụ phát hiện từ **111 Sequence Diagram** được phân bổ chuẩn hóa vào 14 cặp Controller - Service. Mỗi Controller ở Tầng 2 phụ thuộc trực tiếp vào Service tương ứng ở Tầng 3 thông qua quan hệ **Dependency (`..>` nét đứt với mũi tên mở)**:

| STT | Controller Class (#E1D5E7) | Service Class (#D5E8D4) | Phương thức nghiệp vụ cốt lõi | Trách nhiệm xử lý chi tiết |
|:---:|:---|:---|:---|:---|
| 1 | **AuthController** | **AuthService** | `+ register(): void`<br>`+ login(): void`<br>`+ logout(): void`<br>`+ resetPassword(): void` | Tiếp nhận đăng ký, xác thực đăng nhập, quản lý phiên và xử lý cấp lại mật khẩu an toàn. |
| 2 | **UsersController** | **UsersService** | `+ listUsers(): void`<br>`+ getUser(): void`<br>`+ updateProfile(): void`<br>`+ changePassword(): void`<br>`+ updateStatus(): void` | Quản trị hồ sơ người dùng, cập nhật thông tin cá nhân/avatar, đổi mật khẩu và khóa/mở khóa tài khoản. |
| 3 | **CategoriesController** | **CategoriesService** | `+ list(): void`<br>`+ getById(): void`<br>`+ create(): void`<br>`+ update(): void`<br>`+ delete(): void` | Quản lý cây phân cấp danh mục khóa học, xử lý định tuyến slug và phân loại tìm kiếm. |
| 4 | **CoursesController** | **CoursesService** | `+ list(): void`<br>`+ getDetail(): void`<br>`+ create(): void`<br>`+ update(): void`<br>`+ delete(): void`<br>`+ search(): void` | Khởi tạo bản nháp khóa học, cập nhật thông tin chi tiết, định giá, tìm kiếm toàn văn và lọc đa tiêu chí. |
| 5 | **SectionsController** | **SectionsService** | `+ create(): void`<br>`+ update(): void`<br>`+ delete(): void`<br>`+ reorder(): void` | Biên soạn chương học, đổi tên, xóa mềm và kéo-thả sắp xếp lại thứ tự chương mục (`orderIndex`). |
| 6 | **LessonsController** | **LessonsService** | `+ create(): void`<br>`+ update(): void`<br>`+ delete(): void`<br>`+ reorder(): void`<br>`+ getDetail(): void` | Quản lý bài học, soạn thảo văn bản, thiết lập thời lượng, di chuyển giữa các chương và xem chi tiết bài học. |
| 7 | **MediaController** | **MediaService** | `+ createPresignedUploadUrl(): void`<br>`+ createPresignedDownloadUrl(): void`<br>`+ deleteObject(): void` | Tạo URL tải lên S3 có chữ ký trước, cấp URL phát video trực tiếp/tài liệu PDF và giải phóng tài nguyên lưu trữ. |
| 8 | **CourseApprovalController** | **CourseApprovalService** | `+ submitForReview(): void`<br>`+ listSubmissions(): void`<br>`+ createRevisionSnapshot(): void`<br>`+ approveAndPublish(): void`<br>`+ reject(): void` | Kiểm tra điều kiện tiên quyết (preflight checks), tạo bản chụp bất biến (`CourseRevision`), duyệt xuất bản và từ chối khóa học kèm lý do. |
| 9 | **LearningController** | **LearningService** | `+ getLearningSpace(): void`<br>`+ getLessonContent(): void`<br>`+ recordHeartbeat(): void`<br>`+ updateLessonProgress(): void`<br>`+ calculateCourseProgress(): void` | Không gian học tập của học viên, lấy nội dung bài giảng, lưu vết tiến độ video định kỳ và tính % hoàn thành khóa học. |
| 10 | **ReviewsController** | **ReviewsService** | `+ createReview(): void`<br>`+ listReviews(): void`<br>`+ submitReport(): void`<br>`+ resolveReport(): void` | Cho phép học viên đã hoàn thành viết đánh giá/cho sao, tính điểm trung bình và quản lý quy trình xử lý vi phạm đánh giá. |
| 11 | **OrdersController** | **OrdersService** | `+ createOrder(): void`<br>`+ validatePricing(): void`<br>`+ cancelOrder(): void`<br>`+ expireOrders(): void` | Khởi tạo đơn hàng mua khóa học, kiểm tra giá bán/chiết khấu, hủy đơn và tác vụ nền quét đơn hàng quá hạn thanh toán. |
| 12 | **PaymentsController** | **PaymentsService** | `+ createPayment(): void`<br>`+ verifyWebhookSignature(): void`<br>`+ processPaymentSuccess(): void`<br>`+ grantEnrollment(): void` | Tích hợp cổng MoMo/VNPay, xử lý thanh toán, xác thực chữ ký HMAC Webhook (IPN) và kích hoạt cấp chứng thư ghi danh học tập. |
| 13 | **RevenueController** | **RevenueService** | `+ allocateRevenue(): void`<br>`+ applyPolicy(): void`<br>`+ createAdjustment(): void`<br>`+ generatePayout(): void` | Hạch toán chia sẻ doanh thu giữa nền tảng và giảng viên, áp dụng thời gian chờ đối soát, điều chỉnh hoàn tiền và lập lệnh rút tiền. |
| 14 | **AdminController** | **AdminService** | `+ aggregateDashboard(): void`<br>`+ recordAudit(): void`<br>`+ queryAuditLogs(): void` | Tổng hợp số liệu thống kê quản trị, ghi nhật ký kiểm toán không thể sửa đổi (Audit Trail) và tra cứu lịch sử tác động hệ thống. |

---

### 2.3. Tầng 4: Domain Entity Model (22 Domain Entities - Phương án 1)

Tuân thủ chặt chẽ **Phương án 1**, toàn bộ 22 Entity chỉ chứa **Attributes** định nghĩa trạng thái và cấu trúc dữ liệu, không chứa phương thức trùng lặp với Service Layer:

#### 1. `User` (Người dùng hệ thống)
- **Attributes:**
  - `- id: Long`
  - `- name: String`
  - `- email: String`
  - `- password: String`
  - `- avatar: String`
  - `- phone: String`
  - `- bio: String`
  - `- experience: String`
  - `- role: Role`
  - `- status: UserStatus`
  - `- payoutsBlocked: Boolean`
  - `- emailVerifiedAt: DateTime`
  - `- createdAt: DateTime`
  - `- updatedAt: DateTime`

#### 2. `Category` (Danh mục khóa học)
- **Attributes:**
  - `- id: Long`
  - `- parentId: Long`
  - `- name: String`
  - `- slug: String`
  - `- description: String`
  - `- createdAt: DateTime`

#### 3. `Course` (Khóa học)
- **Attributes:**
  - `- id: Long`
  - `- instructorId: Long`
  - `- categoryId: Long`
  - `- title: String`
  - `- slug: String`
  - `- shortDescription: String`
  - `- description: String`
  - `- objectives: String`
  - `- prerequisites: String`
  - `- level: CourseLevel`
  - `- price: Decimal`
  - `- currency: String`
  - `- thumbnail: String`
  - `- status: CourseStatus`
  - `- contentVersion: Integer`
  - `- publishedRevisionId: Long`
  - `- publishedAt: DateTime`

#### 4. `Section` (Chương học)
- **Attributes:**
  - `- id: Long`
  - `- courseId: Long`
  - `- title: String`
  - `- description: String`
  - `- orderIndex: Integer`
  - `- archivedAt: DateTime`

#### 5. `Lesson` (Bài học)
- **Attributes:**
  - `- id: Long`
  - `- sectionId: Long`
  - `- courseId: Long`
  - `- title: String`
  - `- content: String`
  - `- mediaType: MediaType`
  - `- duration: Integer`
  - `- orderIndex: Integer`
  - `- archivedAt: DateTime`

#### 6. `LessonAsset` (Tài nguyên bài học)
- **Attributes:**
  - `- id: Long`
  - `- lessonId: Long`
  - `- kind: AssetKind`
  - `- storageDisk: String`
  - `- objectKey: String`
  - `- originalName: String`
  - `- mimeType: String`
  - `- sizeBytes: Long`
  - `- sha256: String`
  - `- orderIndex: Integer`

#### 7. `CourseRevision` (Bản chụp phiên bản khóa học bất biến)
- **Attributes:**
  - `- id: Long`
  - `- courseId: Long`
  - `- versionNo: Integer`
  - `- sourceEditVersion: Integer`
  - `- title: String`
  - `- categoryId: Long`
  - `- level: CourseLevel`
  - `- thumbnail: String`
  - `- contentSnapshot: JSON`
  - `- snapshotHash: String`
  - `- createdBy: Long`
  - `- createdAt: DateTime`

#### 8. `CourseSubmission` (Hồ sơ yêu cầu duyệt xuất bản)
- **Attributes:**
  - `- id: Long`
  - `- courseId: Long`
  - `- revisionId: Long`
  - `- submittedBy: Long`
  - `- status: SubmissionStatus`
  - `- submittedAt: DateTime`
  - `- reviewedBy: Long`
  - `- reviewedAt: DateTime`
  - `- reason: String`

#### 9. `Enrollment` (Lượt ghi danh khóa học)
- **Attributes:**
  - `- id: Long`
  - `- userId: Long`
  - `- courseId: Long`
  - `- enrolledAt: DateTime`
  - `- startedAt: DateTime`
  - `- createdAt: DateTime`

#### 10. `EnrollmentGrant` (Chứng thư cấp quyền học)
- **Attributes:**
  - `- id: Long`
  - `- enrollmentId: Long`
  - `- paymentId: Long`
  - `- source: String`
  - `- sourceKey: String`
  - `- grantedRevisionId: Long`
  - `- grantedAt: DateTime`

#### 11. `LessonProgress` (Tiến trình bài học chi tiết)
- **Attributes:**
  - `- id: Long`
  - `- enrollmentId: Long`
  - `- lessonId: Long`
  - `- isCompleted: Boolean`
  - `- completedAt: DateTime`
  - `- completionMethod: CompletionMethod`
  - `- lastAccessedAt: DateTime`
  - `- lastPositionSeconds: Integer`
  - `- lastRevisionId: Long`
  - `- completedRevisionId: Long`

#### 12. `Review` (Đánh giá & Nhận xét khóa học)
- **Attributes:**
  - `- id: Long`
  - `- enrollmentId: Long`
  - `- rating: Integer`
  - `- comment: String`
  - `- status: ReviewStatus`
  - `- deletedAt: DateTime`
  - `- createdAt: DateTime`

#### 13. `ReviewReport` (Báo cáo vi phạm đánh giá)
- **Attributes:**
  - `- id: Long`
  - `- reviewId: Long`
  - `- userId: Long`
  - `- reason: String`
  - `- status: ReportStatus`
  - `- resolvedBy: Long`
  - `- resolvedAt: DateTime`
  - `- resolution: String`

#### 14. `Order` (Đơn đặt hàng)
- **Attributes:**
  - `- id: Long`
  - `- userId: Long`
  - `- courseId: Long`
  - `- instructorId: Long`
  - `- orderNumber: String`
  - `- courseTitle: String`
  - `- listPrice: Decimal`
  - `- discountAmount: Decimal`
  - `- amount: Decimal`
  - `- currency: String`
  - `- status: OrderStatus`
  - `- expiresAt: DateTime`
  - `- settledPaymentId: Long`
  - `- paidAt: DateTime`

#### 15. `Payment` (Giao dịch cổng thanh toán)
- **Attributes:**
  - `- id: Long`
  - `- orderId: Long`
  - `- provider: PaymentProvider`
  - `- environment: String`
  - `- merchantAccount: String`
  - `- requestId: String`
  - `- providerOrderId: String`
  - `- providerTransactionId: String`
  - `- amount: Decimal`
  - `- currency: String`
  - `- status: PaymentStatus`
  - `- resultCode: String`
  - `- verifiedAt: DateTime`
  - `- succeededAt: DateTime`

#### 16. `PaymentNotification` (Nhật ký Webhook / IPN thanh toán)
- **Attributes:**
  - `- id: Long`
  - `- paymentId: Long`
  - `- provider: String`
  - `- environment: String`
  - `- deliveryKey: String`
  - `- payload: JSON`
  - `- payloadHash: String`
  - `- verificationStatus: String`
  - `- processingStatus: String`
  - `- receivedAt: DateTime`
  - `- processedAt: DateTime`

#### 17. `RevenuePolicy` (Chính sách chia sẻ doanh thu)
- **Attributes:**
  - `- id: Long`
  - `- version: String`
  - `- effectiveFrom: DateTime`
  - `- effectiveTo: DateTime`
  - `- instructorRate: Decimal`
  - `- basisRule: String`
  - `- feeRule: String`
  - `- waitingPeriodDays: Integer`
  - `- approvedBy: Long`

#### 18. `RevenueAllocation` (Bút toán hạch toán phân bổ doanh thu)
- **Attributes:**
  - `- id: Long`
  - `- paymentId: Long`
  - `- instructorId: Long`
  - `- policyId: Long`
  - `- basisAmount: Decimal`
  - `- gatewayFeeAmount: Decimal`
  - `- instructorRate: Decimal`
  - `- instructorAmount: Decimal`
  - `- platformAmount: Decimal`
  - `- roundingDelta: Decimal`
  - `- currency: String`
  - `- recognizedAt: DateTime`
  - `- eligibleAt: DateTime`

#### 19. `FinancialAdjustment` (Bút toán điều chỉnh tài chính / Hoàn tiền)
- **Attributes:**
  - `- id: Long`
  - `- allocationId: Long`
  - `- reversesId: Long`
  - `- idempotencyKey: String`
  - `- kind: AdjustmentKind`
  - `- instructorDelta: Decimal`
  - `- platformDelta: Decimal`
  - `- reason: String`
  - `- effectiveAt: DateTime`
  - `- approvedBy: Long`

#### 20. `Payout` (Lệnh rút / Đợt chi trả thu nhập cho giảng viên)
- **Attributes:**
  - `- id: Long`
  - `- instructorId: Long`
  - `- currency: String`
  - `- payoutNumber: String`
  - `- idempotencyKey: String`
  - `- amount: Decimal`
  - `- method: String`
  - `- channelAccount: String`
  - `- status: PayoutStatus`
  - `- createdBy: Long`
  - `- confirmedBy: Long`
  - `- confirmedAt: DateTime`
  - `- paidAt: DateTime`

#### 21. `PayoutItem` (Dòng chi tiết giải ngân của đợt chi trả)
- **Attributes:**
  - `- id: Long`
  - `- payoutId: Long`
  - `- allocationId: Long`
  - `- amount: Decimal`
  - `- createdAt: DateTime`

#### 22. `AuditLog` (Nhật ký kiểm toán hệ thống bất biến)
- **Attributes:**
  - `- id: Long`
  - `- actorId: Long`
  - `- eventKind: String`
  - `- action: String`
  - `- subjectType: String`
  - `- subjectId: String`
  - `- fromStatus: String`
  - `- toStatus: String`
  - `- reason: String`
  - `- beforeData: JSON`
  - `- afterData: JSON`
  - `- idempotencyKey: String`
  - `- occurredAt: DateTime`

---

## 3. Các quan hệ UML, Multiplicity và Ngữ nghĩa nghiệp vụ

Sơ đồ thể hiện chính xác 63 mối quan hệ chuẩn mực UML 2.x giữa các lớp:
1. **Dependency (`..>` nét đứt với mũi tên mở):**
   - 14 Controller phụ thuộc vào 14 Service tương ứng ở tầng bên dưới.
   - 14 Service phụ thuộc vào các Entity mà chúng thao tác và kiểm soát vòng đời (trong đó `AdminService` điều phối `AuditLog`).
2. **Composition (`*--` Hình thoi đen đặc tại lớp cha):**
   - `Course "1" *-- "1..*" Section` (Khóa học sở hữu các chương học; xóa Course sẽ cascade xóa Section).
   - `Section "1" *-- "1..*" Lesson` (Chương học sở hữu các bài học con).
   - `Lesson "1" *-- "0..*" LessonAsset` (Bài học sở hữu các tài nguyên đa phương tiện).
   - `Payout "1" *-- "1..*" PayoutItem` (Đợt chi trả cấu thành từ các dòng chi tiết hạch toán).
3. **Aggregation (`o--` Hình thoi rỗng tại lớp toàn thể):**
   - `Course "1" o-- "1..*" CourseRevision` (Khóa học duy trì lịch sử các phiên bản chụp).
   - `Enrollment "1" o-- "0..*" LessonProgress` (Lượt ghi danh tập hợp tiến trình của từng bài học).
4. **Association (`--` Đường liền kèm Multiplicity hai đầu):**
   - `User "1" -- "0..*" Course` (Giảng viên sở hữu 0..* Khóa học).
   - `Category "1" -- "0..*" Course` (Danh mục phân loại các Khóa học).
   - `Category "0..1" -- "0..*" Category` (Quan hệ tự liên kết: Danh mục cha - Danh mục con).
   - `Course "1" -- "0..*" CourseSubmission` (Khóa học có các lượt gửi duyệt xuất bản).
   - `CourseRevision "1" -- "0..1" CourseSubmission` (Mỗi lượt gửi duyệt gắn với đúng một bản chụp nội dung).
   - `User "1" -- "0..*" Enrollment` (Học viên sở hữu 0..* lượt ghi danh).
   - `Course "1" -- "0..*" Enrollment` (Khóa học có 0..* lượt ghi danh).
   - `Enrollment "1" -- "1" EnrollmentGrant` (Ghi danh gắn liền với 1 chứng thư cấp quyền).
   - `EnrollmentGrant "0..*" -- "1" CourseRevision` (Chứng thư trỏ cố định đến phiên bản nội dung được cấp).
   - `Lesson "1" -- "0..*" LessonProgress` (Bài học liên kết với tiến độ học tập).
   - `Enrollment "1" -- "0..1" Review` (Mỗi lượt ghi danh chỉ được phép gửi tối đa 1 đánh giá).
   - `Review "1" -- "0..*" ReviewReport` (Đánh giá có thể nhận các báo cáo khiếu nại vi phạm).
   - `User "1" -- "0..*" Order` (Người dùng đặt 0..* đơn mua).
   - `Order "0..*" -- "1" Course` (Đơn mua gắn với khóa học được chọn).
   - `Order "1" -- "0..*" Payment` (Đơn hàng kích hoạt các nỗ lực thanh toán).
   - `Payment "1" -- "0..*" PaymentNotification` (Giao dịch nhận các thông báo Webhook/IPN).
   - `Payment "0..1" -- "1" EnrollmentGrant` (Thanh toán thành công là căn cứ cấp chứng thư học).
   - `Payment "1" -- "1" RevenueAllocation` (Mỗi khoản thanh toán thành công tạo ra 1 phân bổ doanh thu).
   - `RevenuePolicy "1" -- "0..*" RevenueAllocation` (Chính sách tỷ lệ áp dụng cho các phân bổ).
   - `RevenueAllocation "1" -- "0..*" FinancialAdjustment` (Phân bổ chịu các khoản bù trừ hoàn tiền/khiếu nại).
   - `FinancialAdjustment "0..1" -- "0..1" FinancialAdjustment` (Tự liên kết: Bút toán đảo điều chỉnh).
   - `RevenueAllocation "1" -- "0..*" PayoutItem` (Khoản thu hợp lệ được thanh toán trong đợt chi trả).
   - `User "1" -- "0..*" Payout` (Giảng viên nhận các đợt thanh toán doanh thu).
   - `User "1" -- "0..*" AuditLog` (Người dùng/Admin là tác nhân `actorId` thực hiện các thao tác được ghi log).
   - `Payout "0..1" -- "0..*" AuditLog` (Lệnh chi trả tiền cho giảng viên được giám sát và lưu vết kiểm toán).
   - `CourseSubmission "0..1" -- "0..*" AuditLog` (Quyết định phê duyệt/từ chối khóa học của Admin được ghi log kiểm toán).

---

## 4. Những thành phần kỹ thuật được lược bỏ & Lý do

Nhằm bảo đảm sơ đồ đạt tiêu chuẩn **Overview Architecture Class Diagram** (tổng quan, súc tích, phản ánh đúng kiến trúc hướng đối tượng):
1. **Bảng `sessions` và `password_reset_tokens`:**
   - *Lý do:* Là các bảng hạ tầng kỹ thuật lưu phiên cookie và token reset tạm thời của framework Laravel. Trách nhiệm này được mô hình hóa thành các phương thức `login()`, `logout()`, `resetPassword()` trong `AuthController` & `AuthService`.
2. **Các hàm Getter/Setter tự động của Eloquent ORM:**
   - *Lý do:* Việc liệt kê hàng loạt các hàm get/set thông thường làm loãng biểu đồ. Trọng tâm biểu đồ được dành cho các phương thức nghiệp vụ thực sự như `approveAndPublish()`, `verifyWebhookSignature()`, `allocateRevenue()`, `recordHeartbeat()`.
3. **Các Client hạ tầng đám mây (AWS S3 Client, AWS Elastic Transcoder):**
   - *Lý do:* Là các thư viện tích hợp bên thứ ba (Third-party SDKs). Nghiệp vụ lưu trữ và băm xác thực được đóng gói hoàn toàn trong `MediaService` và thực thể `LessonAsset`.

---
*Báo cáo được hoàn thiện theo đúng chuẩn UML 2.x và phản ánh chính xác 100% tệp thiết kế `Learnova_Overview_Class_Diagram.drawio` cùng ảnh xuất bản `Learnova_Overview_Class_Diagram.png`.*
