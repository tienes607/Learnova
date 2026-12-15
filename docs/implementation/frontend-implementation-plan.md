# Kế hoạch triển khai frontend Learnova

Ngày kiểm tra: 25/11/2026. Trạng thái: **DRAFT — chờ chủ dự án chọn bản thiết kế và duyệt từng task**.
Chỉ tạo tài liệu; không triển khai UI, không sửa backend, không cài package.
Nguồn quyết định: [Nghiệp vụ APPROVED](../NGHIEP_VU_LEARNOVA_MVP.md). Tham khảo [kiến trúc](../architecture/technology-stack-and-architecture.md) và [Course Basic](course-basic-guide.md); khi khác nhau, nghiệp vụ APPROVED ưu tiên.

## A. Current State Analysis

### Phạm vi kiểm tra và bằng chứng

Đã kiểm kê app, routes, resources, migrations, models/relationships, tests, docs, public; đọc Course Basic, cấu hình auth/bootstrap/frontend, nghiệp vụ và cấu hình Docker Compose. Đã chạy composer show, đọc package cài trong node_modules và artisan route:list. Không truy cập DB sống, chạy migration/seed, build, test hoặc browser runtime. Đây là audit source, không chứng nhận hệ thống chạy đúng.
Không có .ai/rules trong snapshot. Boost có dependency nhưng không có search-docs/database-schema expose trong phiên; các hướng dẫn API chi tiết phải xác minh trước từng task. Không thay đổi các file đang modified/untracked của người dùng.

| Thành phần | Xác minh | Tác động |
|---|---|---|
| Laravel | 12.69.1 | Dùng cấu trúc bootstrap/app.php |
| Livewire / Volt / Flux | 4.4.3 / 1.11.2 / 2.18.0 | Không dùng ví dụ Livewire 3 theo thói quen; chưa có page nghiệp vụ Livewire |
| Tailwind / plugin Vite | 4.0.8 / 4.0.8 | CSS-first; không cần tạo tailwind.config.js |
| Vite | 6.1.1 | Hai entry app.css/app.js đã cấu hình |
| daisyUI | Không có package | Chờ task cài và chọn phiên bản tương thích; không tự cài |
| Fortify | Không có dependency trực tiếp | Tài liệu kiến trúc định hướng Fortify; auth chưa hoàn chỉnh |
| Pest / plugin Laravel | 3.8.7 / 3.2.0 | Có test data layer, chưa thấy test Course Basic riêng |
| Compose | app, nginx, mysql:8.4 | Chưa xác minh container/DB runtime trong lần này |
| Storage | Course Basic dùng local | AWS S3 là dự kiến, không ghi UI như đã tích hợp |

### Frontend hiện tại

- routes/web.php: home trả welcome; instructor.courses.create/store/edit/update/thumbnail. Tổng 6 route ứng dụng qua --except-vendor; chưa có index, dashboard, auth, checkout, admin.
- resources/views/welcome.blade.php là scaffold; partials/head.blade.php dùng Instrument Sans, @vite và @fluxAppearance.
- Components có app-logo, app-logo-icon, action-message, placeholder-pattern, text-link; flux có icon và navlist override. Cần đánh giá từng cái trước tái dùng, không mặc định logo scaffold đúng Learnova.
- resources/css/app.css import Tailwind và Flux, zinc/accent scaffold; chưa phải token Learnova. resources/js/app.js và vite.config.js đã tồn tại.
- Chưa có resources/views/instructor/courses/form.blade.php dù controller trả view này. Chưa có role layout hay page nghiệp vụ.
- VoltServiceProvider mount views/livewire và views/pages không chứng minh đã có component trong các thư mục.
- Không tìm thấy export UI SVG/PNG/JPG/FIG/HTML trong resources/public/docs; PNG tìm được là class diagram archive, không phải UI asset. Có SVG inline trong Blade scaffold; chưa có bộ asset Learnova sẵn để tái sử dụng.

### Backend Course Basic: có thể nối sau khi mở các điều kiện chặn

| Lớp | Hợp đồng hiện tại | Frontend phải làm |
|---|---|---|
| EnsureCourseInstructor | enabled=false mặc định =>503; guest401; sai role/locked/deleted403 | Không tự bật config; cần auth thật trước nghiệm thu browser |
| CoursePolicy | create: active instructor; update: chủ sở hữu, draft, chưa revision/public pointer, không blocked | Không coi mọi course của instructor đều sửa được; khác chủ404 |
| SaveCourseDraftRequest | title/category/price bắt buộc; description/objectives nullable; level allowlist | Required label theo request, giữ old input và lỗi từng trường |
| Upload | JPEG/PNG/WebP, tối đa512KB | accept chỉ gợi ý; server quyết định; multipart; không gửi path/disk |
| Giá | chuỗi nguyên VND tối đa17 chữ số; sale>0 và <price; free sale=null | Không dùng float JS, không gửi dấu phân cách hoặc .00 |
| Concurrency | edit cần content_version; create cấm field này | Hidden version ở edit; xử lý409, không retry ghi đè |
| Service | transaction, kiểm lại policy, audit giá, version, lưu ảnh | Không viết Eloquent trong Blade; không tạo revision khi lưu draft |
| Controller | form(course,categories), POST/PUT redirect edit + flash status | Một form dùng chung create/edit; thumbnail qua route có quyền |

Rủi ro cụ thể: Course.price cast decimal:2 có thể trả "499000.00" nhưng request chỉ nhận chuỗi nguyên. Khi triển khai cần phép chuyển biểu diễn chính xác bằng chuỗi ở boundary, không float, không sửa schema. Danh mục hiện query id/name không có parent_id nên chưa thể render cây chính xác từ hợp đồng này.

### Các nhóm dữ liệu đã tồn tại, nhưng chưa phải backend hoàn chỉnh

- Course → instructor/category/publishedRevision/sections/lessons/revisions/submissions; Section → lessons; Lesson → assets/progress. Migration có draft, revision, submission và references lịch sử.
- User → enrollments; Enrollment → grant/progress/review; grant → payment/grantedRevision. Quyền học không suy từ role.
- Order → payments/settledPayment/purchasedRevision; Payment → notifications/grant/allocation.
- RevenueAllocation → policy/adjustments/payoutItems; Payout → items/creator/confirmer; AuditLog liên kết các đối tượng.
- Category → parent/children; Review → reports, scopePublished. Có soft-delete/archive và ràng buộc giữ lịch sử trong schema.
- Chưa thấy controller/service nghiệp vụ ngoài Course Basic: catalog, curriculum, settlement, quyền học, learning, reviews, payout, admin đều cần backend được duyệt riêng. Model/relationship tồn tại không đủ để bật nút thao tác.
- Chưa audit đầy đủ mọi invariant migration/model hoặc schema thực tế; không kết luận compliance toàn hệ thống.

## B. Figma Design Analysis

File: [Untitled](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled).
Đã đọc metadata cả ba page: 0:1 Foundations, 4:4 Desktop, 4:5 Mobile & States.
Đã xem ảnh render Foundations 5:2 và Course Information 32:52503. Các màn hình khác mới kiểm kê cấu trúc/tên/kích thước, chưa kiểm tra pixel/interaction từng màn hình.
Đã đọc variable definitions tại 5:2. Không sửa Figma.

Có các bộ 14:*, 21:*, 32:* và bản lặp 33:*; page Mobile & States chứa cả desktop, không suy breakpoint từ tên page. Dùng bộ 32:* làm **tham chiếu tạm cho kế hoạch**, chưa khẳng định là bản cuối. Các frame 40:* bổ sung tab detail/player cần đối chiếu riêng.

### Tokens đã xác minh

| Token | Giá trị Figma |
|---|---|
| primary / tint | #4338ca / #eeecff |
| text / secondary | #17213b / #59647a |
| background / surface / border | #f7f8fc / #ffffff / #dfe4ef |
| success / payment / warning | #116749 / #a50064 / #8a4b0c |
| Display | Plus Jakarta Sans 700, 56/66px |
| H1 / H2 / H3 | Plus Jakarta Sans 700 40/50, 700 28/38, 600 20/30 |
| BodyLg / Body / Label / Caption | Inter 400 18/28, 400 16/26, 600 14/22, 500 12/18 |
| Spacing thấy trong variables | 0,8,12,16,32,48px |
| Radius thấy trong variables | 0,12,24,999px |

Chưa xác minh toàn bộ shadow, error color, icon stroke và token riêng từng screen. Không đoán từ screenshot.
Foundation ghi grid8px, button>=44px; desktop1440, mobile390. Tablet frame1024 có dashboard/editor/revenue và My Learning. Nút component 5:48 cao46; Search6:20 có48; Course card6:51 rộng304. Không ép mọi control cùng chiều cao.
Font scaffold khác Figma; cần thay có kiểm dấu tiếng Việt và layout shift. Không bật dark theme tự động khi chưa có thiết kế được duyệt.

### Component và trạng thái

Foundation có Button default/hover/focus/disabled/loading/secondary/payment, Search default/focus/error, Course card.
Bộ Instructor có shared-controls, success, empty, error, loading, upload-error, delete section/lesson/course, section-edit và auth-error. Đây là trạng thái/overlay có thể dùng chung, không nhất thiết route riêng.
Course Info có header, sidebar, ba bước editor, form trái/thumbnail phải. Các tab curriculum/publish chưa có backend; không tạo link hỏng hoặc giả thao tác thành công.

### Thiết kế thiếu hoặc không phù hợp

- Chưa thấy Admin frame trong inventory cả ba page: phải cung cấp hoặc duyệt thiết kế trước Phase3 UI.
- Chưa tìm thấy Student order history, register/profile riêng; Instructor mobile chưa rõ. Không tự coi dùng tablet là đủ.
- Figma thumbnail5MB/16:9/AWS S3; backend512KB/local, không có rule tỷ lệ16:9. Giữ giới hạn server; xin duyệt sửa copy hoặc backend task riêng.
- Description/objectives có dấu bắt buộc trong screenshot nhưng backend nullable.
- Course Info chưa thể hiện rõ sale_price, level, short_description trong screenshot; cần thống nhất vị trí, không bỏ dữ liệu nghiệp vụ.
- Frame40:6301 hỏi đáp ngoài MVP; frame40:5479 ghi chú chưa có phê duyệt nghiệp vụ. Không triển khai hai phần này.
- Preview file trong editor không được suy thành public video preview; OD-08 loại trừ video preview. Chờ làm rõ phạm vi xem trước của tác giả.
- Không triển khai giỏ nhiều khóa, withdrawal, certificate, favorites, dynamic recommendation dù có biểu tượng/copy gợi ý.
- approved/rejected thuộc submission, không phải course.status. Unpublish là kiểm soát quản trị có audit; không cấp quyền mới từ nút Instructor.
- Dữ liệu tên/giá/rating trong Figma là minh họa, không đưa vào production làm fallback.

## C. Frontend Architecture

Đề xuất mở rộng thư mục hiện có, chỉ tạo khi task được duyệt:

```text
resources/views/
  layouts/{guest,student,instructor,admin,learning}.blade.php
  components/ui/               # button, field, input, select, modal...
  components/navigation/       # header, sidebar, footer, breadcrumbs
  components/course/           # card, status, editor-tabs, thumbnail
  components/learning/         # curriculum, progress
  instructor/courses/{index,form}.blade.php
  instructor/{dashboard,students,reviews,revenue,payouts}/
  student/{catalog,courses,checkout,orders,learning,profile}/
  admin/{users,courses,submissions,orders,payments,grants,categories,reviews,revenue,payouts,audit}/
  auth/
  livewire/{instructor,student,admin}/
app/Livewire/{Instructor,Student,Admin}/  # chỉ khi cần tương tác server
resources/css/app.css
resources/js/app.js
```

Blade thuần: shell, public detail, auth form, Course Basic create/edit, order detail. Course Basic giữ controller + FormRequest để không nhân validation; POST/redirect/GET phù hợp học từng bước.
Livewire đề xuất cho filter/pagination, curriculum reorder, bảng quản trị và state polling cần thiết; component gọi policy + service, không chứa toàn bộ nghiệp vụ. Chọn class-based app/Livewire để tách logic dễ học; không chuyển toàn bộ sang Volt chỉ vì đã cài. Nếu chọn Volt sau này phải đọc skill và kiểm tương thích version.
Player dùng HTML video + JS tối thiểu cho playback; completion là action chủ động tới backend. Không tự triển khai HLS.
daisyUI là primitive được theme bằng token Figma, không dùng theme mặc định thay thiết kế. Không bỏ Flux ngay; rà usage rồi tách styling theo task, tránh hai hệ theme cạnh tranh.
Không React/Vue/Inertia/API riêng; links dùng named routes; view chỉ nhận dữ liệu, không query. Auth và policy phải kiểm server kể cả khi UI ẩn nút.

## D. Screen Implementation Matrix

Figma references dưới đây là node trong file đã liên kết. Metadata-confirmed không có nghĩa đã nghiệm thu visual. P0 nền tảng, P1 Instructor, P2 Student, P3 Admin. “Chờ backend” nghĩa có thể có model nhưng chưa có endpoint/service sẵn.

| ID | Role | Module | Screen | Figma Reference | Backend Dependency | Priority | Status |
|---|---|---|---|---|---|---|---|
| F01 | Instructor | foundations | instructor-00-foundations 1 | [32:35618](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-35618) | Query/policy theo module; chưa có endpoint | P1 | UI/state tham chiếu |
| F02 | Instructor | login | instructor-01-login 1 | [32:32767](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-32767) | Session auth/profile/password broker — thiếu | P1 | Chờ backend |
| F03 | Instructor | email-sent | instructor-02b-email-sent 1 | [32:31187](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-31187) | Session auth/profile/password broker — thiếu | P1 | Chờ backend |
| F04 | Instructor | reset | instructor-02c-reset 1 | [32:33510](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-33510) | Session auth/profile/password broker — thiếu | P1 | Chờ backend |
| F05 | Instructor | forgot | instructor-02-forgot 1 | [32:33022](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-33022) | Session auth/profile/password broker — thiếu | P1 | Chờ backend |
| F06 | Instructor | dashboard | instructor-03-dashboard 1 | [32:55286](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-55286) | Query/policy theo module; chưa có endpoint | P1 | Chờ backend |
| F07 | Instructor | courses | instructor-04-courses 1 | [32:56316](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-56316) | Query/policy theo module; chưa có endpoint | P1 | Chờ backend |
| F08 | Instructor | course-info | instructor-05-course-info 1 | [32:52503](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-52503) | CourseController + CourseBasicService + SaveCourseDraftRequest + CoursePolicy | P1 | Có backend giới hạn; thiếu view/auth |
| F09 | Instructor | reordered | instructor-06b-reordered 1 | [32:42623](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-42623) | Section/Lesson/LessonAsset + ownership/private upload services — thiếu | P1 | Chờ backend |
| F10 | Instructor | curriculum | instructor-06-curriculum 1 | [32:44039](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-44039) | Section/Lesson/LessonAsset + ownership/private upload services — thiếu | P1 | Chờ backend |
| F11 | Instructor | lesson | instructor-07-lesson 1 | [32:44848](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-44848) | Section/Lesson/LessonAsset + ownership/private upload services — thiếu | P1 | Chờ backend |
| F12 | Instructor | upload-preview | instructor-08b-upload-preview 1 | [32:39519](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-39519) | Section/Lesson/LessonAsset + ownership/private upload services — thiếu | P1 | Chờ backend |
| F13 | Instructor | upload-progress | instructor-08-upload-progress 1 | [32:40654](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-40654) | Section/Lesson/LessonAsset + ownership/private upload services — thiếu | P1 | Chờ backend |
| F14 | Instructor | publish-draft | instructor-09-publish-draft 1 | [32:45621](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-45621) | CourseRevision + CourseSubmission; submit/approve services — thiếu | P1 | Chờ backend |
| F15 | Instructor | publish-pending | instructor-10-publish-pending 1 | [32:51686](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-51686) | CourseRevision + CourseSubmission; submit/approve services — thiếu | P1 | Chờ backend |
| F16 | Instructor | publish-approved | instructor-11-publish-approved 1 | [32:46351](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-46351) | CourseRevision + CourseSubmission; submit/approve services — thiếu | P1 | Chờ backend |
| F17 | Instructor | publish-rejected | instructor-12-publish-rejected 1 | [32:47083](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-47083) | CourseRevision + CourseSubmission; submit/approve services — thiếu | P1 | Chờ backend |
| F18 | Instructor | unpublish | instructor-13b-unpublish 1 | [32:31358](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-31358) | CourseRevision + CourseSubmission; submit/approve services — thiếu | P1 | Chờ backend |
| F19 | Instructor | published | instructor-13-published 1 | [32:47842](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-47842) | CourseRevision + CourseSubmission; submit/approve services — thiếu | P1 | Chờ backend |
| F20 | Instructor | students | instructor-14-students 1 | [32:57317](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-57317) | Enrollment/Grant + owner-scoped query — thiếu | P1 | Chờ backend |
| F21 | Instructor | enrollment | instructor-15-enrollment 1 | [32:36132](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-36132) | Enrollment/Grant + owner-scoped query — thiếu | P1 | Chờ backend |
| F22 | Instructor | reviews | instructor-16-reviews 1 | [32:48575](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-48575) | Review/Enrollment + eligibility query — thiếu | P1 | Chờ backend |
| F23 | Instructor | revenue | instructor-17-revenue 1 | [32:62877](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-62877) | RevenueAllocation/FinancialAdjustment/Payout/Payment + scoped queries — thiếu | P1 | Chờ backend |
| F24 | Instructor | payouts | instructor-18-payouts 1 | [32:64150](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-64150) | RevenueAllocation/FinancialAdjustment/Payout/Payment + scoped queries — thiếu | P1 | Chờ backend |
| F25 | Instructor | adjustments | instructor-19b-adjustments 1 | [32:36697](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-36697) | RevenueAllocation/FinancialAdjustment/Payout/Payment + scoped queries — thiếu | P1 | Chờ backend |
| F26 | Instructor | payout-detail | instructor-19c-payout-detail 1 | [32:31550](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-31550) | RevenueAllocation/FinancialAdjustment/Payout/Payment + scoped queries — thiếu | P1 | Chờ backend |
| F27 | Instructor | payout-history | instructor-19-payout-history 1 | [32:49390](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-49390) | RevenueAllocation/FinancialAdjustment/Payout/Payment + scoped queries — thiếu | P1 | Chờ backend |
| F28 | Instructor | transaction | instructor-20-transaction 1 | [32:41295](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-41295) | RevenueAllocation/FinancialAdjustment/Payout/Payment + scoped queries — thiếu | P1 | Chờ backend |
| F29 | Instructor | profile | instructor-21-profile 1 | [32:37373](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-37373) | Session auth/profile/password broker — thiếu | P1 | Chờ backend |
| F30 | Instructor | password | instructor-22-password 1 | [32:30997](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-30997) | Session auth/profile/password broker — thiếu | P1 | Chờ backend |
| F31 | Instructor | success | instructor-24-success 1 | [32:31775](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-31775) | Query/policy theo module; chưa có endpoint | P1 | UI/state tham chiếu |
| F32 | Instructor | delete-lesson | instructor-25b-delete-lesson 1 | [32:31923](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-31923) | Section/Lesson/LessonAsset + ownership/private upload services — thiếu | P1 | Chờ backend |
| F33 | Instructor | delete-course | instructor-25c-delete-course 1 | [32:32081](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-32081) | Query/policy theo module; chưa có endpoint | P1 | Chờ backend |
| F34 | Instructor | delete-section | instructor-25-delete-section 1 | [32:32248](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-32248) | Section/Lesson/LessonAsset + ownership/private upload services — thiếu | P1 | Chờ backend |
| F35 | Instructor | section-edit | instructor-26-section-edit 1 | [32:32425](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-32425) | Section/Lesson/LessonAsset + ownership/private upload services — thiếu | P1 | Chờ backend |
| F36 | Instructor | password-error | instructor-27b-password-error 1 | [32:33267](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-33267) | Session auth/profile/password broker — thiếu | P1 | UI/state tham chiếu |
| F37 | Instructor | login-error | instructor-27-login-error 1 | [32:32580](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-32580) | Session auth/profile/password broker — thiếu | P1 | UI/state tham chiếu |
| F38 | Instructor | empty | instructor-28-empty 1 | [32:34804](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-34804) | Query/policy theo module; chưa có endpoint | P1 | UI/state tham chiếu |
| F39 | Instructor | error | instructor-29-error 1 | [32:35208](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-35208) | Query/policy theo module; chưa có endpoint | P1 | UI/state tham chiếu |
| F40 | Instructor | loading | instructor-30-loading 1 | [32:34435](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-34435) | Query/policy theo module; chưa có endpoint | P1 | UI/state tham chiếu |
| F41 | Instructor | upload-error | instructor-31-upload-error 1 | [32:43384](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-43384) | Section/Lesson/LessonAsset + ownership/private upload services — thiếu | P1 | UI/state tham chiếu |
| F42 | Instructor | tablet-dashboard | instructor-32-tablet-dashboard 1 | [32:53427](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-53427) | Query/policy theo module; chưa có endpoint | P1 | Chờ backend |
| F43 | Instructor | tablet-editor | instructor-33-tablet-editor 1 | [32:41940](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-41940) | CourseController + CourseBasicService + SaveCourseDraftRequest + CoursePolicy | P1 | Chờ backend |
| F44 | Instructor | tablet-revenue | instructor-34-tablet-revenue 1 | [32:54329](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-54329) | RevenueAllocation/FinancialAdjustment/Payout/Payment + scoped queries — thiếu | P1 | Chờ backend |
| F45 | Shared |  | shared-controls 1 | [32:39015](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-39015) | Query/policy theo module; chưa có endpoint | P1 | UI/state tham chiếu |
| F46 | Student | trang-chu | student-01-trang-chu 1 | [32:61601](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-61601) | Query/policy theo module; chưa có endpoint | P2 | Chờ backend |
| F47 | Student | kham-pha | student-02-kham-pha 1 | [32:58367](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-58367) | Query/policy theo module; chưa có endpoint | P2 | Chờ backend |
| F48 | Student | chi-tiet | student-03-chi-tiet 1 | [32:65455](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-65455) | Query/policy theo module; chưa có endpoint | P2 | Chờ backend |
| F49 | Student | hoc-tap | student-04-hoc-tap 1 | [32:50187](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-50187) | EnrollmentGrant/LessonProgress + entitlement/revision services — thiếu | P2 | Chờ backend |
| F50 | Student | khoa-hoc-cua-toi | student-05-khoa-hoc-cua-toi 1 | [32:59572](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-59572) | EnrollmentGrant/LessonProgress + entitlement/revision services — thiếu | P2 | Chờ backend |
| F51 | Student | thanh-toan | student-06-thanh-toan 1 | [32:60654](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-60654) | Order/Payment + settlement service — thiếu | P2 | Chờ backend |
| F52 | Student | mobile-kham-pha | student-07-mobile-kham-pha 1 | [32:37970](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-37970) | Query/policy theo module; chưa có endpoint | P2 | Chờ backend |
| F53 | Student | mobile-chi-tiet | student-08-mobile-chi-tiet 1 | [32:38510](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-38510) | Query/policy theo module; chưa có endpoint | P2 | Chờ backend |
| F54 | Student | mobile-hoc-tap | student-09-mobile-hoc-tap 1 | [32:33777](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-33777) | EnrollmentGrant/LessonProgress + entitlement/revision services — thiếu | P2 | Chờ backend |
| F55 | Student | mobile-thanh-toan | student-10-mobile-thanh-toan 1 | [32:40148](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-40148) | Order/Payment + settlement service — thiếu | P2 | Chờ backend |
| F56 | Student | trang-thai | student-11-trang-thai 1 | [32:50956](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-50956) | Query/policy theo module; chưa có endpoint | P2 | Chờ backend |
| F57 | Student | tablet-my-learning | student-12-tablet-my-learning 1 | [32:34079](https://www.figma.com/design/Kc6vPAO7paSYPmdAmSfMbc/Untitled?node-id=32-34079) | EnrollmentGrant/LessonProgress + entitlement/revision services — thiếu | P2 | Chờ backend |
| M1 | Auth | Đăng ký Student | Đăng ký Student | Chưa tìm thấy | User + session auth — thiếu service/UI | P2 | Chờ thiết kế và backend |
| M2 | Student | Order history/detail | Order history/detail | Chưa tìm thấy | Order snapshots + owner policy — thiếu service/UI | P2 | Chờ thiết kế và backend |
| M3 | Student | Profile/settings | Profile/settings | Chưa tìm thấy | User + profile request — thiếu service/UI | P2 | Chờ thiết kế và backend |
| M4 | Admin | Dashboard | Dashboard | Chưa tìm thấy | Aggregate queries tránh nhân dòng — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M5 | Admin | User management | User management | Chưa tìm thấy | User + role/lock service + audit — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M6 | Admin | Course management | Course management | Chưa tìm thấy | Course + block/unpublish service — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M7 | Admin | Course approval | Course approval | Chưa tìm thấy | CourseSubmission + immutable revision approval — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M8 | Admin | Orders | Orders | Chưa tìm thấy | Order + snapshot query — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M9 | Admin | Payment reconciliation | Payment reconciliation | Chưa tìm thấy | Payment/Notification + manual settlement — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M10 | Admin | Grants revoke/restore | Grants revoke/restore | Chưa tìm thấy | EnrollmentGrant + audit — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M11 | Admin | Categories | Categories | Chưa tìm thấy | Category tree/cycle validation — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M12 | Admin | Reviews/reports | Reviews/reports | Chưa tìm thấy | ReviewReport + moderation — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M13 | Admin | Revenue/policies/adjustments | Revenue/policies/adjustments | Chưa tìm thấy | RevenuePolicy/Allocation/Adjustment — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M14 | Admin | Payout creation/approval/confirmation | Payout creation/approval/confirmation | Chưa tìm thấy | Payout/PayoutItem + reserve transaction — thiếu service/UI | P3 | Chờ thiết kế và backend |
| M15 | Admin | Audit/report detail | Audit/report detail | Chưa tìm thấy | AuditLog + scoped read access — thiếu service/UI | P3 | Chờ thiết kế và backend |

Các tab detail40:97(review),40:1051(instructor),40:2085(curriculum),40:3046(overview) cần query public revision/review hợp lệ. Player40:7179(tài liệu),40:7992(tổng quan) phụ thuộc private asset authorization. Chờ chọn bản chuẩn với32:*; không tự gộp hai phiên bản.40:6301(Q&A) loại khỏi MVP;40:5479(notes) tạm hoãn vì chưa được phê duyệt.

## E. Implementation Roadmap

Mỗi task chỉ thực hiện khi người học yêu cầu. Các backend còn thiếu là dependency/task riêng cần chấp thuận, không được lén xây trong task UI. Không bật module khi chưa đủ auth/policy. Thứ tự: Foundation → Course Basic → Instructor còn lại → Student → Admin → Integration. Auth là dependency sớm của Instructor; không chờ tới Phase2 mới làm auth.

### Task 0.1 — Chốt thiết kế và asset

1. **Mục tiêu:** Chốt thiết kế và asset.
2. **File chính:** docs/implementation/frontend-implementation-plan.md (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** Không. **File chỉnh:** Không.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Figma5:2,32:52503 và bản lặp33:*.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Chọn canonical nodes; xác minh màu/font/control states; lập danh sách asset cần export.
8. **Nghiệm thu:** Có canonical frame và giải quyết512KB/5MB, required labels; chưa code.
9. **Kiểm thử:** So sánh hai bản và ghi node chính xác; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Lấy bản có số ID lớn hơn làm mặc định.

### Task 0.2 — Tích hợp daisyUI và token

1. **Mục tiêu:** Tích hợp daisyUI và token.
2. **File chính:** resources/css/app.css (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** Không. **File chỉnh:** package.json; lockfile hiện hữu; resources/css/app.css.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Token Figma.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Chọn phiên bản tương thích; xin duyệt dependency; cấu hình theme; giữ entry Vite hiện có.
8. **Nghiệm thu:** Build được; token khớp; không rò theme Flux/dark.
9. **Kiểm thử:** npm run build; đối chiếu specimen; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Cài latest không kiểm version; bỏ Flux khi còn usage.

### Task 0.3 — Shell Instructor

1. **Mục tiêu:** Shell Instructor.
2. **File chính:** resources/views/layouts/instructor.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** components/navigation/{header,sidebar,breadcrumbs,footer}.blade.php. **File chỉnh:** partials/head.blade.php.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** User session; route đã tồn tại.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Tách vùng shell; thêm slot/title; dùng named route; menu module chưa có không thành link giả.
8. **Nghiệm thu:** Tab focus đúng; không tràn tại1440/1024; mobile cần duyệt mẫu.
9. **Kiểm thử:** Render test; keyboard; viewport; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Sidebar che form; copy thông tin tài khoản demo.

### Task 0.4 — Form primitives

1. **Mục tiêu:** Form primitives.
2. **File chính:** resources/views/components/ui/input.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** components/ui/{button,field,textarea,select,checkbox,radio}.blade.php. **File chỉnh:** resources/css/app.css.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Error bag/old input.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Làm button/field trước; label-id; slots lỗi; chuyển attributes.
8. **Nghiệm thu:** Đủ focus/disabled/error/loading và nhãn tiếng Việt.
9. **Kiểm thử:** Blade rendering và keyboard; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Nút mặc định submit ngoài ý muốn; mất wire attributes.

### Task 0.5 — Feedback và overlay

1. **Mục tiêu:** Feedback và overlay.
2. **File chính:** resources/views/components/ui/modal.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** components/ui/{alert,toast,badge,empty,error,loading,pagination,table,dropdown,card}.blade.php. **File chỉnh:** Không.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Flash/errors/paginator.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Làm alert+empty trước; modal focus trap/return focus; table caption.
8. **Nghiệm thu:** Escape đóng; lỗi có văn bản; trạng thái async thông báo được.
9. **Kiểm thử:** Keyboard/screen reader; render trạng thái rỗng; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Chỉ dùng màu báo lỗi; toast biến mất trước khi đọc.

### Task 0.6 — Auth prerequisite

1. **Mục tiêu:** Auth prerequisite.
2. **File chính:** resources/views/auth/login.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** auth/{register,forgot-password,reset-password}.blade.php. **File chỉnh:** routes/web.php; config/auth.php sau backend auth riêng.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Fortify định hướng; User/session/password broker.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Chốt backend auth; nối login/logout; tiếp theo register; cuối cùng password reset theo từng task con.
8. **Nghiệm thu:** Active instructor đăng nhập thật; locked không bypass session; không tự cấp role.
9. **Kiểm thử:** HTTP auth/CSRF/session tests; browser login/logout; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Chỉ cài view nhưng không có auth endpoint.

### Task 1.1 — Course Basic create

1. **Mục tiêu:** Course Basic create.
2. **File chính:** resources/views/instructor/courses/form.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** tests/Feature/CourseBasicFormTest.php. **File chỉnh:** Không sửa nghiệp vụ hiện tại.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** CourseController.create/store + request/service/policy.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Render course/categories; CSRF multipart; fields allowlist; submit store; flash redirect.
8. **Nghiệm thu:** Tạo draft thật; không gửi content_version; không public; old input/lỗi giữ đúng.
9. **Kiểm thử:** Feature create; missing title/category; giá sai; role/guest; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Gửi owner/status; ảnh vượt512KB; mất dữ liệu khi validation.

### Task 1.2 — Course Basic edit và conflict

1. **Mục tiêu:** Course Basic edit và conflict.
2. **File chính:** resources/views/instructor/courses/form.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** resources/views/errors/409.blade.php nếu cần sau duyệt UX. **File chỉnh:** form và CourseBasicFormTest.php.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** edit/update; content_version; decimal casts.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Prefill old trước model; chuyển tiền bằng chuỗi; method PUT; version hidden;409 yêu cầu tải lại.
8. **Nghiệm thu:** Không ghi đè tab cũ; draft ngoài phạm vi bị chặn; không mất public snapshot.
9. **Kiểm thử:** Hai tab version; khác owner404; blocked403; giá .00; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Chuyển17 chữ số qua float; tự retry409.

### Task 1.3 — Thumbnail Course Basic

1. **Mục tiêu:** Thumbnail Course Basic.
2. **File chính:** resources/views/components/course/thumbnail.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** Không. **File chỉnh:** instructor/courses/form.blade.php; CourseBasicFormTest.php.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** thumbnail route + disk local.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Hiển thị ảnh được cấp quyền; input accept; hướng dẫn512KB; chọn ảnh mới; xử lý lỗi.
8. **Nghiệm thu:** Upload JPEG/PNG/WebP; ảnh cũ giữ nếu không chọn; không expose path private.
9. **Kiểm thử:** Storage fake; invalid MIME/size; unauthorized thumbnail; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Ghi S3 khi chưa cấu hình; crop16:9 không được yêu cầu.

### Task 1.4 — Course List

1. **Mục tiêu:** Course List.
2. **File chính:** resources/views/instructor/courses/index.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** tests/Feature/InstructorCourseListTest.php. **File chỉnh:** CourseController và routes chỉ sau duyệt backend index.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Owner-scoped Course query + policy.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Backend list trước; render table; filter/paginate; empty.
8. **Nghiệm thu:** Không thấy course người khác; link edit theo policy.
9. **Kiểm thử:** Ownership; pagination/filter; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Lấy tất cả Course rồi ẩn ở view.

### Task 1.5 — Curriculum chương

1. **Mục tiêu:** Curriculum chương.
2. **File chính:** resources/views/livewire/instructor/curriculum.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** app/Livewire/Instructor/Curriculum.php; tests/Feature/CurriculumTest.php. **File chỉnh:** routes sau duyệt.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Section service/policy — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Task con list; create/edit; archive; cuối cùng reorder có keyboard.
8. **Nghiệm thu:** Thứ tự đúng course; archive không phá revision.
9. **Kiểm thử:** Cross-course IDs; reorder stale; archived references; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Hard delete; chỉ drag không có nút sắp xếp.

### Task 1.6 — Lesson và media

1. **Mục tiêu:** Lesson và media.
2. **File chính:** resources/views/livewire/instructor/lesson-editor.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** app/Livewire/Instructor/LessonEditor.php; tests/Feature/LessonEditorTest.php. **File chỉnh:** Curriculum sau duyệt.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Lesson/LessonAsset + upload/private object version services — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Task con text lesson; metadata upload; progress/retry; private document access.
8. **Nghiệm thu:** Không URL public; không overwrite object lịch sử; lỗi upload có retry hợp lệ.
9. **Kiểm thử:** MIME/size/ownership; expired URL; retry; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Tự thêm HLS/transcoding/public preview.

### Task 1.7 — Submission và trạng thái

1. **Mục tiêu:** Submission và trạng thái.
2. **File chính:** resources/views/instructor/courses/publication.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** tests/Feature/CoursePublicationTest.php. **File chỉnh:** routes sau backend.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Immutable revision/submission + Admin approval — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Preflight tiêu chí được duyệt; submit; pending; rejected reason; approved/public rendering.
8. **Nghiệm thu:** Không withdrawal; sửa draft không đổi public; reject giữ bản cũ.
9. **Kiểm thử:** Pending immutable; duplicate submit; wrong owner; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Ghi approved vào course.status; nút publish bypass Admin.

### Task 1.8 — Instructor dashboard/học viên/review

1. **Mục tiêu:** Instructor dashboard/học viên/review.
2. **File chính:** resources/views/instructor/dashboard/index.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** instructor/students/index.blade.php; instructor/reviews/index.blade.php. **File chỉnh:** routes sau backend query.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Enrollment/Review scoped + aggregates — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Từng màn độc lập: dashboard rồi học viên rồi review; filter/read-only trước.
8. **Nghiệm thu:** Số liệu thật; phân biệt enrollment và distinct learner.
9. **Kiểm thử:** Empty; data isolation; aggregate duplicate joins; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Demo metrics; instructor tự cấp grant từ enrollment screen.

### Task 1.9 — Instructor revenue/payout read-only

1. **Mục tiêu:** Instructor revenue/payout read-only.
2. **File chính:** resources/views/instructor/revenue/index.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** instructor/payouts/{index,show}.blade.php. **File chỉnh:** routes sau query backend.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Allocation/Adjustment/Payout/Payment — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Tách revenue, balance, history, detail thành4 task; hiển thị7ngày/reserved/unknown.
8. **Nghiệm thu:** Không withdrawal; không tự tính số dư ở JS; không lộ bank/proof không được phép.
9. **Kiểm thử:** Partial/unknown/negative balances; own scope; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Tổng revenue là available; phí unknown thành0.

### Task 2.1 — Public home/catalog

1. **Mục tiêu:** Public home/catalog.
2. **File chính:** resources/views/student/catalog/index.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** student/home.blade.php; components/course/card.blade.php. **File chỉnh:** routes/web.php.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Public revision query + Category/valid rating — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Home public data trước; catalog GET query/filter; pagination; sau đó cân nhắc Livewire.
8. **Nghiệm thu:** Search title; category/price/rating/level; không lộ draft.
9. **Kiểm thử:** Filter combinations; empty; pending hidden; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Recommendation giả; filter query không allowlist.

### Task 2.2 — Course Detail

1. **Mục tiêu:** Course Detail.
2. **File chính:** resources/views/student/courses/show.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** components/course/curriculum.blade.php. **File chỉnh:** routes sau backend.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** PublishedRevision + valid reviews + effective price — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Tách overview/curriculum/instructor/review tabs; CTA theo entitlement/free/paid.
8. **Nghiệm thu:** Không public video preview; không self-purchase; price server.
9. **Kiểm thử:** Unpublished/blocked; active grant; escaped text; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Render draft metadata; CTA suy role thay grant.

### Task 2.3 — Free enrollment

1. **Mục tiêu:** Free enrollment.
2. **File chính:** resources/views/student/courses/show.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** tests/Feature/FreeEnrollmentUiTest.php. **File chỉnh:** CTA sau backend.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Free enrollment atomic/idempotent service — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** POST CSRF; pending feedback; success link học; lỗi revoked.
8. **Nghiệm thu:** Không order0/payment giả; retry không nhân grant.
9. **Kiểm thử:** Double submit; revoked; price đổi; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Dựa price DOM; restore revoked bằng đăng ký lại.

### Task 2.4 — Checkout và trạng thái

1. **Mục tiêu:** Checkout và trạng thái.
2. **File chính:** resources/views/student/checkout/show.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** student/checkout/status.blade.php. **File chỉnh:** routes sau payment backend.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Order one-course snapshot; Payment attempts/settlement — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Task checkout; task return status/poll; task expiry/unknown UI.
8. **Nghiệm thu:** 30phút từ server; redirect không cấp quyền; late success cần đối soát.
9. **Kiểm thử:** Tampered amount; duplicate; expired; unknown; late success; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Giỏ nhiều khóa; client countdown quyết định settlement.

### Task 2.5 — Order history

1. **Mục tiêu:** Order history.
2. **File chính:** resources/views/student/orders/index.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** student/orders/show.blade.php. **File chỉnh:** routes sau backend.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Order snapshots + payments + owner policy — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Chờ thiết kế; list rồi detail; hiển thị attempts và trạng thái thật.
8. **Nghiệm thu:** Giá/title tại mua; không lấy draft hiện tại.
9. **Kiểm thử:** Wrong owner; nhiều attempts; expired nhưng đã thu; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Gộp expired và failed.

### Task 2.6 — My Courses và player

1. **Mục tiêu:** My Courses và player.
2. **File chính:** resources/views/student/learning/index.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** student/learning/show.blade.php; components/learning/progress.blade.php. **File chỉnh:** resources/js/app.js theo task nhỏ.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Entitlement + current revision + progress/media service — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** My Courses trước; player; documents; resume; manual completion; stale revision reload.
8. **Nghiệm thu:** Grant độc lập role; không auto complete theo % video; zero lessons không chia0.
9. **Kiểm thử:** Revoked/locked/blocked; stale; lesson cross-course; keyboard video; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Dùng revision mua mãi; lộ signed URL lâu dài.

### Task 2.7 — Review/report và profile

1. **Mục tiêu:** Review/report và profile.
2. **File chính:** resources/views/student/courses/review-form.blade.php (tạo nếu chưa có; nếu đã tạo ở task trước thì chỉnh).
3. **File tạo bổ sung:** student/profile/edit.blade.php. **File chỉnh:** routes sau backend.
4. **Component:** dùng inventory F; shell theo role, field/button cho form, table/pagination cho list, alert/empty/error cho trạng thái; chỉ tạo phần thực sự dùng.
5. **Backend:** Review eligibility/report + profile service — thiếu.
6. **Luồng dữ liệu:** browser → web route/Livewire → authorization/validation → service/query → model → view/state; nguồn cụ thể ở mục5. Task nền tảng chỉ nhận props/slots, không query DB.
7. **Các bước:** Review create/edit; report riêng; profile riêng; password dùng auth chung.
8. **Nghiệm thu:** Started+grant active; hidden review không tự hiện; profile không sửa role.
9. **Kiểm thử:** Revoked; duplicate review; rating1–5; mass assignment; responsive và keyboard trên phần thay đổi.
10. **Lỗi thường gặp:** Thêm threaded Q&A; role select trong profile.

### Phase 3 — Admin: chỉ bắt đầu sau khi có thiết kế được duyệt

#### Task 3.1 — User quản trị

1. Mục tiêu: User quản trị theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/users/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminUsersUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: User role/lock + audit; chặn đổi role còn nghĩa vụ tiền.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: List/detail trước; lock/unlock sau; role change cuối. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Session cũ bị chặn; email soft-deleted không tái sử dụng; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.2 — Duyệt khóa

1. Mục tiêu: Duyệt khóa theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/submissions/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminSubmissionsUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: CourseSubmission/Revision + approval transaction.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: List pending; xem snapshot; approve/reject có lý do. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Public pointer đúng; reject không tháo public cũ; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.3 — Quản trị khóa

1. Mục tiêu: Quản trị khóa theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/courses/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminCoursesUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: Course + block/unpublish + audit.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: List; detail; unpublish; block/unblock riêng. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Unpublish giữ quyền; block khác revoke; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.4 — Đơn hàng

1. Mục tiêu: Đơn hàng theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/orders/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminOrdersUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: Order snapshots + payments.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: List filter; detail read-only. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Không cộng tiền theo số attempts; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.5 — Đối soát

1. Mục tiêu: Đối soát theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/payments/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminPaymentsUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: Payment/Notification + reconciliation service.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: List exceptions; bằng chứng; kết luận thủ công. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Success muộn không tự settlement; retry không nhân grant; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.6 — Quyền học

1. Mục tiêu: Quyền học theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/grants/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminGrantsUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: EnrollmentGrant + revoke/restore service.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: Tra cứu; revoke lý do; restore cùng grant. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Giữ grant ID/progress/history; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.7 — Danh mục

1. Mục tiêu: Danh mục theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/categories/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminCategoriesUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: Category parent/children + integrity service.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: List cây; create/edit; bảo vệ referenced category. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Không cycle/self-parent; không xóa category referenced; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.8 — Moderation

1. Mục tiêu: Moderation theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/reviews/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminReviewsUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: Review/ReviewReport + moderation audit.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: Report queue; detail; quyết định hide/restore hợp lệ. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Ẩn review loại khỏi rating; giữ lịch sử; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.9 — Revenue và policy

1. Mục tiêu: Revenue và policy theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/revenue/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminRevenueUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: Allocation/RevenuePolicy/FinancialAdjustment.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: Read report; policy version task riêng; adjustment task riêng. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: 70/30; half-up; unknown fee khác0; append-only; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.10 — Chi trả thủ công

1. Mục tiêu: Chi trả thủ công theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/payouts/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminPayoutsUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: Payout/Item + bank snapshot + reserve service.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: Task list/detail; task create/reserve; task approve; task confirm/proof. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Cùng Admin; partial; unknown giữ reservation; không chi vượt; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

#### Task 3.11 — Audit và dashboard

1. Mục tiêu: Audit và dashboard theo nghiệp vụ §§5–15; thiết kế hiện thiếu.
2. Tạo view `resources/views/admin/audit/index.blade.php`, rồi `show.blade.php`/form trong task con khi cần.
3. Chỉnh `routes/web.php` sau khi backend được duyệt; tạo test `tests/Feature/AdminAuditUiTest.php`; không sửa model/migration trong task UI.
4. Dùng admin layout, table, pagination, badge, field, modal, alert và state components.
5. Dependency chưa có: AuditLog + aggregate query.
6. Data flow: session Admin → route/component → policy/request → service/query có audit → model → view; không tin ID từ DOM.
7. Bước: Audit filter/detail; dashboard sau khi query từng nguồn ổn định. Mỗi bước là một lần triển khai/nghiệm thu riêng, không gom thành một task lớn.
8. Nghiệm thu: Ẩn secret; số liệu không nhân do joins; role khác không truy cập; dữ liệu thật.
9. Test HTTP authorization + validation + failure mode trong mục8; keyboard/responsive; browser flow với database test riêng.
10. Tránh: UI tự quyết định tiền/quyền; hard delete lịch sử; nút confirm không kiểm lại server; hiển thị ngân hàng/proof cho sai người.

### Phase 4 — Integration & Polish

| Task | Mục tiêu/bước | File tạo/chỉnh dự kiến | Component/backend | Data flow và nghiệm thu | Test/lỗi thường gặp |
|---|---|---|---|---|---|
|4.1|Draft→submit→approve→catalog; reject và resubmit|tests/Feature/CourseJourneyTest.php; chỉnh view gây lỗi được phát hiện|Editor/public; revision/submission|Draft không lộ; public cũ giữ khi pending/reject|Feature tích hợp; tránh test chỉ status200|
|4.2|Free/paid→grant→learn→review; revoked và stale|tests/Feature/LearningJourneyTest.php; view liên quan|Checkout/player/review; settlement/grants|Redirect chưa verified không mở khóa; manual completion|Test retry/late/unknown; không gọi cổng thật từ test|
|4.3|Settlement→eligibility→partial payout→unknown/confirm|tests/Feature/PayoutJourneyTest.php; view tiền liên quan|Payout/revenue; ledger/reserve|Không chi vượt; unknown giữ reserve; audit đầy đủ|MySQL test riêng; tránh SQLite thay constraints MySQL|
|4.4|Responsive/accessibility theo từng role|Chỉnh view/CSS phát hiện lỗi; không tạo file nếu không cần|Shell/form/modal/table|1440/1024/390 và320/768/1280 kiểm nội suy; zoom200%; keyboard|Browser thủ công; tránh chỉ xem desktop; mobile thiếu design phải duyệt|
|4.5|Hiệu năng/visual consistency|Chỉnh assets/CSS/view/query nếu task được duyệt|Vite, images, scoped queries|Build không lỗi; không N+1; ảnh kích thước ổn định; không lộ private URL|Network/devtools, screenshot đối chiếu cùng viewport; không lazy-load ảnh hero gây chậm|

Mỗi hàng Phase4 thực hiện độc lập: tái hiện → xác định file → đề xuất fix nhỏ → sửa khi được yêu cầu → chạy test bị ảnh hưởng → kiểm lại. Không thêm dependency browser test trong audit này. Chưa đặt performance budget bằng số khi chưa có baseline/thỏa thuận.

## F. Component Inventory

Tất cả file dưới đây là **đề xuất**, trừ component scaffold đã nêu phần A. Dùng anonymous Blade, props rõ ràng, merge attribute bag; tránh generic CRUD framework.

| File dưới resources/views/components | Props/slots dự kiến | Cách dùng / lưu ý |
|---|---|---|
|ui/button.blade.php|variant,size,type,disabled,loading; slot label|x-ui.button type=submit; link navigation dùng anchor, không button giả link|
|ui/field.blade.php|name,label,hint,required; slot control|Bọc input; id/error aria-describedby nhất quán|
|ui/input.blade.php|name,id,type,value,invalid|old(name,model); password không refill|
|ui/textarea.blade.php|name,id,rows,value|Escape text; không raw HTML|
|ui/select.blade.php|name,id,value; options slot|Category thật; không tạo lựa chọn demo|
|ui/checkbox.blade.php|name,value,checked|Nhãn click được; chú ý unchecked không gửi|
|ui/radio.blade.php|name,value,checked|Nhóm fieldset/legend|
|ui/modal.blade.php|id,title,open; actions slot|Focus trap, Escape, return focus; hành động vẫn có policy|
|ui/dropdown.blade.php|id,label; menu slot|aria-expanded; keyboard; không chỉ hover|
|ui/card.blade.php|title; body/actions slot|Container tái dùng, không tự truy vấn|
|ui/badge.blade.php|tone,label|Tách course/submission/payment status mapping|
|ui/alert.blade.php|tone,title; body slot|role alert cho lỗi quan trọng|
|ui/toast.blade.php|message,tone|Session flash hoặc event đã save thành công|
|ui/pagination.blade.php|paginator|Giữ query filter, reset page khi đổi filter|
|ui/table.blade.php|caption; head/body slot|Responsive scroll có nhãn; không bỏ cột quan trọng tùy tiện|
|ui/loading.blade.php|label|aria-busy; không giả upload% khi chưa có số thật|
|ui/empty.blade.php|title,description; action slot|Phân biệt không dữ liệu và filter không kết quả|
|ui/error.blade.php|title,message; retry slot|Không expose stacktrace; retry chỉ action an toàn|
|navigation/header.blade.php|user,title|User thật; no demo name|
|navigation/sidebar.blade.php|items,active|Chỉ routes được đăng ký và phép hiển thị|
|navigation/footer.blade.php|slot|Bỏ copy dữ liệu minh họa khỏi sản phẩm|
|navigation/breadcrumbs.blade.php|items|Named routes, aria-current|
|course/card.blade.php|publicCourse,price,rating|Public revision + thương mại hiện hành; không draft|
|course/editor-tabs.blade.php|active,availableSteps|Không cho bước chưa có backend hoạt động giả|
|course/thumbnail.blade.php|src,alt,name,error|URL qua authorization, input file|
|learning/progress.blade.php|completed,total|Derived từ revision, total0 an toàn|

Ví dụ hợp đồng sử dụng (minh họa, chưa tạo code): `<x-ui.button type="submit">Lưu bản nháp</x-ui.button>`; `<x-ui.field name="title" label="Tên khóa học">…</x-ui.field>`.
Nếu dùng Livewire, truyền attributes wire:* xuống control và authorize mọi action. Không copy toàn bộ FormRequest sang Livewire cho Course Basic; giữ Blade form đến khi có lý do đổi được duyệt.

## G. Testing Strategy

- **Blade:** feature GET create/edit có đúng field, action, method, version, category; validation redirect giữ old input; label/error association. Không test chỉ tồn tại string class CSS.
- **Livewire:** khi component được tạo, test mount/query/filter reset page, action validation/authorization, dữ liệu sau save và lỗi service. Dùng API đúng Livewire4 sau tra docs; chưa viết test trong audit.
- **Validation:** required title/category, giá0/sale/null/biên17 chữ số, nullable text, ảnh hợp lệ/sai MIME/quá512KB, fields cấm, version thiếu/cũ. Đảm bảo tiền decimal hiển thị roundtrip không float.
- **Authorization:** guest401 theo middleware hiện tại, sai role/locked403, sai owner404, module disabled503; published/revision draft ngoài phạm vi bị chặn; không “sửa” expected status để test xanh.
- **States:** first load/no rows/no matches/validation/server fail/storage fail/409/success, button busy chống click lặp nhưng backend vẫn chống lặp.
- **Responsive/visual:** ảnh Figma cùng viewport1440/1024/390; kiểm320 và zoom200%; không pixel-perfect theo screenshot đã resize; kiểm breakpoint nội suy riêng. Chưa xác minh breakpoint CSS nào là thiết kế chính thức.
- **Accessibility:** label, focus visible/order, headings, contrast, keyboard dropdown/modal, modal return focus, lỗi text, aria-live và reduced-motion. Không dùng màu làm tín hiệu duy nhất.
- **Browser:** manual workflow trên app thật trong Docker sau khi auth/backend sẵn; kiểm console/network, stale tabs, upload và private access. Automation browser là task riêng nếu được yêu cầu, không cài dependency tự động.
- **E2E:** các journey4.1–4.3; verify database outcomes, audit/idempotency ở backend tests; frontend tests không thay test tiền/quyền.
- Tests dùng factories và database test riêng; không migrate/refresh database dev. Kiểm phpunit.xml, tests sibling và MySQL configuration trước chạy. External provider/storage dùng fake tại boundary; fake trong tests được ghi rõ, không thay backend production.
- Mỗi task chạy `php artisan test --compact <test-path>`; PHP thay đổi chạy `vendor/bin/pint --dirty --format agent`; frontend thay đổi chạy `npm run build`. Sau affected tests pass, đề nghị người học chạy suite `php artisan test --compact`.
- Lần audit này chỉ tài liệu: chưa chạy test/build/browser, không ghi PASS cho tính năng.

## H. Risks and Open Questions

### Quyết định cần chủ dự án xác nhận

1. Chọn canonical bộ32:* hay33:* hay21:*; các tab40:* nào là bản cuối? Đề xuất dùng32:* để bắt đầu Course Basic, giữ5:2 làm nguồn token.
2. Chấp thuận task cài daisyUI tương thích Tailwind4 và chuyển styling dần từ scaffold Flux? Chưa gỡ Flux/Volt.
3. Thumbnail giữ512KB/local cho Course Basic và sửa copy UI, hay làm backend task nâng limit/S3 trước? Không tự đổi limit.
4. Description/objectives nullable theo request, và vị trí short_description/level/sale_price chưa rõ: duyệt điều chỉnh form để phản ánh hợp đồng.
5. Cung cấp/chốt design Admin, Student register/order history/profile, Instructor mobile và trạng thái409/503. Có thể thiết kế bổ sung sau, nhưng cần phê duyệt trước viết UI.
6. Auth theo định hướng Fortify trong tài liệu kiến trúc: xác nhận task backend/auth riêng trước nghiệm thu browser Instructor.
7. Các control ngoài phạm vi (Q&A, notes, cart/roadmap/preview nếu có) cần bỏ/ẩn hoặc đổi copy theo nghiệp vụ, không mở rộng MVP.
8. Chốt tiêu chí preflight, upload limits video/doc, TTL private URL, gateway integration và proof ngân hàng khi đến module tương ứng; không chặn Foundation vì các chi tiết này.

### Rủi ro cần quản lý

- Có nhiều thay đổi chưa commit, kể cả Course Basic untracked: lấy source snapshot này làm căn cứ, kiểm lại trước mỗi task, không ghi đè.
- Course Basic enabled=false, form chưa tồn tại, auth broker trống; không hứa có thể đăng nhập và lưu ngay.
- Thiếu query/service phần lớn module; phải tách frontend-ready và backend-ready trong mỗi lần nhận task.
- Figma nhiều text outlines/vector: không lấy toàn màn SVG thay HTML; giữ semantic DOM, export icon/illustration thực sự cần.
- Chưa xem ảnh từng màn, chưa xác minh interactions/prototype, exact constraints/shadows/icons hoặc asset licenses; kế hoạch chưa phải visual sign-off.
- Chưa xác minh schema DB sống, runtime container, S3, gateway/mail, auth hoạt động; không coi model tồn tại là luồng nghiệp vụ hoàn chỉnh.
- Không suy business từ số liệu minh họa, không thêm certificate/refund request/withdrawal/Q&A, không dùng role thay entitlement.

### Kết quả Task 0.1 — 25/11/2026

Người dùng yêu cầu triển khai task vừa đề xuất. Phạm vi thực hiện: đối chiếu thiết kế và đặc tả form, chưa cài dependency hoặc viết UI. Không diễn giải yêu cầu này thành cho phép triển khai toàn bộ roadmap.

**Tham chiếu triển khai Course Basic:** chọn node `32:52503`, token `5:2`. Đã xem thêm ảnh `33:120105` và `21:21385`: bản33 có cùng bố cục nhìn thấy với32 ở ảnh render; bản21 thêm eyebrow, mô tả, mã FR và khối hướng dẫn sidebar, khiến vị trí form khác. Không khẳng định hai bản32/33 giống mọi thuộc tính hay prototype. Dùng32 làm baseline cho task Course Basic; chưa quyết định bản chuẩn toàn bộ sản phẩm.

**Hợp đồng form giữ nguyên backend hiện tại:**

| Field | Hiển thị/giá trị | Gửi lên server |
|---|---|---|
| title | Tên khóa học, bắt buộc, tối đa255 ký tự | Chuỗi; ưu tiên old input |
| category_id | Danh mục, bắt buộc; options từ controller | ID thật; chưa vẽ cây từ dữ liệu chỉ có id/name |
| price | Giá gốc VND, bắt buộc; 0 cho free | Chuỗi nguyên, không dấu phân cách, không .00 |
| sale_price | Giá giảm, tùy chọn | Trống thành null; số nguyên dương nhỏ hơn price |
| level | Cấp độ, tùy chọn | beginner/intermediate/advanced hoặc null |
| short_description | Mô tả ngắn, tùy chọn | Text; giới hạn byte do request kiểm |
| description | Mô tả chi tiết, tùy chọn khi lưu draft | Text; không raw HTML chưa sanitize |
| objectives | Mục tiêu, tùy chọn khi lưu draft | Text; không biến thành array ngoài hợp đồng |
| prerequisites | Yêu cầu đầu vào, tùy chọn | Text |
| thumbnail | JPEG/PNG/WebP, tối đa512KB; không bắt buộc | Uploaded file trong multipart; không path/disk |
| content_version | Không hiển thị như field chỉnh sửa | Chỉ hidden khi edit; create không gửi |

Ảnh lưu local theo config, nên copy dự kiến là “JPG, PNG, WebP · tối đa512KB”, bỏ khẳng định đã lưu AWS S3. Tỷ lệ16:9 chỉ là khuyến nghị thiết kế, không crop/validation bắt buộc. Bỏ dấu bắt buộc ở description/objectives để phản ánh lưu draft; không suy ra tiêu chí submit đã hoàn thiện.

**Bố trí bổ sung cần duyệt trước code form:** short_description sau title; level cạnh category; price/sale_price cùng hàng phía dưới; giữ description/objectives/prerequisites tiếp theo và thumbnail cột phải. Đây là đề xuất cho ba field chưa thể hiện trong baseline, không phải nội dung đã có trong Figma. Không sửa file Figma trong task này.

**Giao tiếp:** create POST instructor.courses.store; edit PUT instructor.courses.update, có CSRF. Hai nút Lưu bản nháp/Lưu thông tin cùng submit một form; không tạo hai nghiệp vụ. Thành công redirect edit + flash. Validation giữ input/lỗi; file phải chọn lại.409 thông báo bản nháp đã đổi, không tự submit lại; giữ dữ liệu người dùng trước khi họ chọn tải lại.403/404/503 không hiển thị thành empty-success.

**Điều kiện mở UI:** auth thật và bật Course Basic phải được triển khai/nghiệm thu ở task riêng. Tabs curriculum/publication không có endpoint sẽ chưa hoạt động; không tự tạo route giả. Không sửa Policy/Request/Service để chạy theo thiết kế.

Task0.1 hoàn tất phần đối chiếu và hợp đồng; bố trí các field bổ sung còn là đề xuất cần duyệt trước Task1.1. Chưa kiểm responsive bản mobile Instructor hoặc prototype. Task tiếp theo trong roadmap là0.2 (daisyUI + token), không bao gồm toàn bộ frontend.

### Kết quả Task 0.2 — 25/11/2026

Đã cài và pin daisyUI5.0.0 vào devDependencies/lockfile, giữ Tailwind4.0.8 và Vite6.1.1. Bản5.8.2 đã thử nhưng sinh selector rỗng khi build với toolchain hiện tại;5.0.0 build không còn cảnh báo cú pháp CSS. Không nâng dependency khác có chủ đích.

resources/css/app.css có plugin daisyUI (tắt built-in themes), custom theme learnova opt-in và token Figma5:2. Layout mới cần data-theme="learnova", font-body; heading dùng font-heading kết hợp text-heading-1/2/3 hoặc text-display. Dùng bg-canvas, bg-surface, text-ink, text-muted, border-line, bg-tint và bg-payment. Spacing Tailwind giữ đơn vị4px hiện hữu: gap-2/3/4/8/12 tương ứng8/12/16/32/48px; không đổi --spacing thành8px.

Font loader chuẩn bị tại resources/views/partials/learnova-fonts.blade.php; Task0.3 include partial này trong head layout Learnova. Scaffold hiện tại vẫn dùng font/style cũ, chưa có màn hình Learnova để kích hoạt theme. Không chuyển dark-mode scaffold thành thiết kế dark Learnova.

Màu secondary của daisyUI ánh xạ nền tint/chữ primary cho control secondary; text-muted ánh xạ màu secondary text Figma. Radius control12px là cấu hình nền tạm, cần đo lại từng component ở0.4; không khẳng định toàn bộ control Figma có cùng radius. Chưa cấu hình info/error semantic colors vì chưa xác minh thiết kế; chưa dùng btn-error/alert-error trước khi hoàn thiện token đó.

Kiểm chứng: npm run build thành công; kiểm compile Tailwind trong bộ nhớ sinh btn-primary, font-heading/body, text-heading-1 và bg-canvas; kiểm token/font/line-height, selector theme và không có selector :is()/:has() rỗng. Không thêm test file cho thay đổi cấu hình có thể đảo ngược này. Build còn cảnh báo Node module.register deprecated và JS entry rỗng hiện hữu. Chưa kiểm browser, tải font qua mạng hoặc visual; không thay đổi PHP/backend.

Tham khảo cấu hình chính thức: https://daisyui.com/docs/themes/ và https://daisyui.com/docs/v5/. Task tiếp theo0.3 là shell Instructor; chưa thực hiện trong0.2.

### Tiến độ Task 0.3 — bị chặn bởi quota Figma

Đã gọi get_design_context cho32:52503; response quá lớn nên chỉ trả sparse metadata, chưa đủ để triển khai theo skill figma-design-to-code. Lấy chi tiết các child nodes được một phần, sau đó server trả “You've reached the Figma MCP tool call limit on the Starter plan”. Chưa viết layout, chưa tạo test và chưa nghiệm thu render/browser.

Đã tải asset gốc vào public, kiểm file không rỗng và parse SVG thành công:

| File | Node Figma | Vị trí dự kiến |
|---|---|---|
|learnova-book-mark.svg|32:52507|Logo trong ô38×38 ở sidebar|
|learnova-payout-icon.svg|32:52634|Icon Số dư & chi trả|
|learnova-notification-icon.svg|32:52759|Icon thông báo trên header|
|learnova-studio-background.svg|32:52518|Nền khối Learnova Studio196×68|

Đây là asset chuẩn bị, chưa có callsite hoặc xác minh rendered geometry. Không dùng URL Figma tạm trong sản phẩm. Các icon tổng quan/khóa học/học viên/đánh giá/doanh thu/cài đặt và chi tiết header còn thiếu high-fidelity context. Để tiếp tục cần quota MCP được khôi phục, hoặc người dùng cung cấp export/spec tương ứng và cho phép dùng nguồn đó thay quy trình get_design_context. Không khẳng định Task0.3 hoàn tất.

### Đề xuất task đầu tiên (lưu lại mốc lập kế hoạch)

**Task0.1: chốt frame Course Basic và hợp đồng giao diện** — dùng32:52503, đối chiếu bản trùng, xác nhận512KB/local, required labels và vị trí sale/level/short_description. Kết quả là cập nhật quyết định trong kế hoạch, chưa viết UI.

Sau khi duyệt0.1: làm0.2 rồi0.3–0.4 đủ cho Course Basic; auth prerequisite có thể học như task riêng trước1.1. Mỗi lần hướng dẫn nêu mục tiêu, giải thích phần cần viết, người học tự thực hiện, rồi kiểm tra phần họ yêu cầu. Chỉ viết code khi được yêu cầu task cụ thể.




