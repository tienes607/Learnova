# Course Basic — Hướng dẫn tự triển khai Learnova

Ngày khảo sát: **21/11/2026**. Tài liệu dành cho người đã biết PHP cơ bản. Đây là thiết kế và mã nguồn để bạn tự triển khai, **chưa phải chức năng đã chạy hoặc đã nghiệm thu**. Không có code ứng dụng nào được áp dụng trong lần viết tài liệu này.

## 1. Cách dùng và nguồn có thẩm quyền

Đọc phần 1–5 trước, rồi làm từng bước ở phần 6. Mỗi code block có tên file là toàn bộ nội dung file đó, không có `...` thay phần cần triển khai. Code minh họa đọc dữ liệu được đánh dấu riêng. Khi một bước phụ thuộc OPEN, bạn có thể học/review code, nhưng chưa bật tính năng thực tế trước khi chốt quyết định.

Nguồn theo thứ tự:

1. [Learnova MVP — Nghiệp vụ chính thức](../NGHIEP_VU_LEARNOVA_MVP.md), APPROVED 17/11/2026, đặc biệt §5–8, §15, §17.
2. Migration thực tế trong `database/migrations/`, Model hiện tại và cấu hình hiện tại.
3. [Database Final](../database/FINAL_DATABASE_SCHEMA.md), [kế hoạch Model/Relationship](models-relationships-plan.md), [hướng dẫn Model/Relationship](models-relationships-guide.md), dùng để đối chiếu kỹ thuật.
4. Jira: **chưa tìm thấy `Jira.csv` hoặc file `.csv` trong repository, kể cả tìm file ẩn (trừ vendor/node_modules/.git)**. Mapping dưới đây lấy từ yêu cầu của bạn, chưa xác minh description/acceptance criteria/dependency của Jira. Không lấy diagram/archive cũ làm nghiệp vụ.

Các tuyên bố “chỉ có Category”, “thiếu autoload Factory” trong kế hoạch Model cũ đã lỗi thời: hiện có 22 Model và mapping `Database\\Factories\\` trong Composer. Không tạo lại Model/Factory theo kế hoạch cũ.

Boost đã cài nhưng các MCP `search-docs`, `database-schema`, `get-absolute-url` không được cung cấp trong phiên khảo sát. Đã đối chiếu API với source `vendor/laravel/framework` đang cài và tài liệu Laravel 12: [Form Request/validation](https://laravel.com/docs/12.x/validation), [Policy](https://laravel.com/docs/12.x/authorization), [Storage](https://laravel.com/docs/12.x/filesystem), [HTTP testing](https://laravel.com/docs/12.x/http-tests). Đây là tài liệu API, không phải nguồn quyết định nghiệp vụ.

### 1.1 Hiện trạng đã xác minh

| Thành phần | Kết quả |
|---|---|
| PHP | Composer `^8.2`; host CLI 8.5.13; Dockerfile `php:8.3-fpm`, chưa đọc patch version runtime |
| Laravel | `composer show --direct`: 12.69.1 |
| Livewire | lockfile 4.4.3; Volt 1.11.2; Flux 2.18.0 |
| Testing | Pest 3.8.7, pest-plugin-laravel 3.2.0; Pint 1.30.4 |
| Frontend | package.json Tailwind `^4.0.7`, Vite `^6.0`; CSS dùng `@import 'tailwindcss'`; không có daisyUI |
| MVC/Service | Có Controller nền rỗng; chưa có Controller domain, Form Request, Policy, Service hoặc Livewire Course |
| Routes | `php artisan route:list --except-vendor` chỉ có GET `/`, tên `home` |
| Auth | `config/auth.php`: default guard/passwords null; guards/providers/passwords rỗng; chưa có login/logout UI |
| Storage | Có disk local/private, public và cấu hình mẫu s3; chưa thấy S3 adapter được cài hoặc quy ước thumbnail S3 đã duyệt |
| Database | MySQL 8.4 trong Compose; host port 3308 → container 3306; chưa truy vấn DB để kiểm schema runtime |
| Docker | `app`, `db`, `webserver` đang Up; app working_dir `/var/www`; source bind-mount `.:/var/www`; Nginx port host 8080 |
| Test DB | phpunit.xml force mysql/learnova_test; không được dùng SQLite vì có CHECK/trigger/FK riêng MySQL |
| Quy tắc dự án | `.ai/rules` không tồn tại; đã đọc skill Laravel/testing/Tailwind/ponytail và quy tắc liên quan |

Không suy “có package Livewire” thành “Course phải dùng Livewire”. Không thêm daisyUI, S3 adapter hoặc dependency khác.

### 1.2 Phạm vi Jira

| Jira | FR | Phần triển khai trong tài liệu |
|---|---|---|
| SCRUM-46 | FR-38 | Form tạo, POST store, chủ sở hữu lấy từ session |
| SCRUM-66 | FR-57 | Tạo/lưu vùng soạn thảo với status `draft`, không revision/submission |
| SCRUM-47 | FR-39 | GET edit, PUT update, ownership, trạng thái, chống ghi đè tab cũ |
| SCRUM-51 | FR-43 | Category select, exists và FK; không quản trị cây |
| SCRUM-50 | FR-42 | price/sale_price VND nguyên đồng, audit; không checkout |
| SCRUM-52 | FR-44 | short_description, description, objectives, prerequisites và level |
| SCRUM-49 | FR-41 | Upload thumbnail, xem private, thay tham chiếu, bù trừ lỗi |

Không có Section/Lesson CRUD/sort, video/PDF, submit/review/publish/unpublish/delete Course, thanh toán hay cấp grant. Không có trang danh sách/quản trị Course bổ sung; sau save chuyển thẳng về edit.

## 2. Sổ quyết định: APPROVED, TECHNICAL và OPEN

**Không có OPEN nào ở đây mở lại OD-01–13.** OPEN là chi tiết chưa được chốt hoặc dependency chưa có. Bộ code dưới đây là **phương án hoàn chỉnh có điều kiện**; các giá trị đề xuất không tự trở thành nghiệp vụ chính thức.

| Mã | Trạng thái | Nội dung và ảnh hưởng |
|---|---|---|
| A01 | APPROVED | Chỉ Instructor quản lý khóa của mình; account locked không dùng session cũ để bypass (§5) |
| A02 | APPROVED/schema | Course mới `draft`; course status chỉ draft/published/unpublished. pending/approved/rejected thuộc submission |
| A03 | APPROVED | Public lấy revision đã duyệt; lưu draft không tạo revision. Không ghi public pointer từ form |
| A04 | APPROVED/schema | VND nguyên đồng, DECIMAL(19,2); free price=0 và sale_price=NULL; paid 0<sale_price<price hoặc NULL |
| A05 | APPROVED/schema | Category tồn tại, không có cột active/status; không tự yêu cầu leaf category |
| A06 | APPROVED | Giá thay trực tiếp có audit; giữ order snapshot; không gọi storage trong transaction có retry |
| A07 | APPROVED | Giữ lịch sử/object được revision tham chiếu; không auto-GC/retention tự đặt (§8, §15) |
| O01 | OPEN — Jira | Cần vị trí/nội dung Jira.csv để xác nhận acceptance criteria chính xác |
| O02 | OPEN — Draft tối thiểu | Schema bắt buộc title/category; chưa chốt UX có cho draft trống không. Đề xuất yêu cầu title/category/price, giá mặc định trên form là 0; các nội dung khác nullable. Nếu muốn draft thiếu title/category, cần thiết kế/schema riêng, không tự đổi migration |
| O03 | OPEN — Ma trận sửa | §7 cho phép soạn draft mới trên khóa từng public, nhưng chi tiết khóa bị block/pending chưa đầy đủ. Đề xuất Course Basic giai đoạn này chỉ nhận khóa draft chưa có revision, chưa public, chưa block. Đây là giới hạn rollout cần duyệt, **không phải quy tắc toàn MVP cấm sửa published** |
| O04 | OPEN — Thumbnail | Đề xuất JPEG/PNG/WebP, tối đa 512 KiB, không ép tỷ lệ/kích thước pixel; disk local private hiện hữu, chỉ owner xem qua controller. Chưa duyệt format/size/storage chính thức; nếu chọn S3 phải giải quyết adapter/config ở nhiệm vụ riêng |
| O05 | OPEN — Xóa ảnh | Thay thumbnail đổi key, giữ ảnh cũ đã commit theo A07. Không cung cấp nút xóa ảnh/auto-delete. Xóa vật lý ảnh cũ cần chính sách được duyệt và kiểm cả revision/lịch sử; chỉ rollback file mới chưa được tham chiếu trong code này |
| O06 | DEPENDENCY | Session login/logout chưa triển khai. Có code cấu hình guard tối thiểu để tích hợp/test, nhưng không tự triển khai phân hệ Auth. Browser end-to-end cần Auth hoàn thành |
| O07 | OPEN — Giới hạn vận hành | Chưa có giới hạn giá merchant, tổng request, quota ảnh và rate limit upload được duyệt. 17 chữ số là giới hạn schema, không phải hạn mức kinh doanh. Kiểm Nginx/PHP trước rollout |
| T01 | TECHNICAL | Controller + Blade; một service, một request dùng chung create/update; không Repository/DTO/enum mới |
| T02 | TECHNICAL | UUID slug bất biến; tăng content_version mỗi lần update có thay đổi để phát hiện form cũ; giá-only cũng tăng (token kỹ thuật), không tạo revision |
| T03 | TECHNICAL | Plain text cho các trường TEXT/LONGTEXT; escape Blade. Không thêm rich text/editor hoặc JSON objectives |

`config/course-basic.php` đặt `enabled=false`. Chỉ đổi sang true sau khi chủ dự án chốt O02–O05/O07 và dependency phù hợp. Tests bật cấu hình trong bộ nhớ để kiểm **phương án đề xuất**, không xác nhận các quyết định đó đã duyệt.

## 3. Phân tích nghiệp vụ theo từng chức năng

Quy ước lỗi: chưa có session → 401 (chưa có trang login để redirect); sai role/locked/trạng thái → 403; Course người khác/không tồn tại/soft-deleted → 404; validation → redirect về form kèm errors (JSON 422); phiên form cũ → 409; lỗi storage/DB không dự kiến → 500, không trả secret. 503 khi feature chưa bật. Khi Auth hoàn thiện, UX redirect login là công việc tích hợp riêng, phải cập nhật test tương ứng.

### 3.1 SCRUM-46 — Tạo khóa

1. **Mục đích:** tạo identity Course và vùng soạn thảo, chưa bán/public.
2. **Người dùng:** Instructor active có web session.
3. **Điều kiện:** gate cấu hình bật, có Category, schema hiện hành; O02 được chốt.
4. **Input:** title, category_id, price; sale_price, short_description, description, objectives, prerequisites, level, thumbnail tùy chọn.
5. **Validation:** theo bảng §4; không nhận owner/instructor/status/public pointer.
6. **Xử lý:** middleware → request authorize/validate → upload mới nếu có → transaction lock user → authorize lại → kiểm category → gán allowlist → save Course/audit giá → commit → redirect edit.
7. **DB:** courses, audit_logs cho giá khởi tạo; không sections/revisions/submissions/orders.
8. **Kết quả:** Course có UUID slug, owner từ server, draft/VND/version1; thông báo “Đã lưu bản nháp.”
9. **Lỗi:** dữ liệu sai, account bị khóa giữa request, category biến mất, disk fail, DB/audit fail; không báo thành công giả.
10. **Quyền:** không Admin override; không self-selected owner.
11. **Tests:** create thành công/free, role/locked/guest, injected fields, storage fail, audit rollback.

### 3.2 SCRUM-66 — Lưu Draft

1. **Mục đích:** lưu tiến độ nhập form, không đòi curriculum hoàn chỉnh.
2. **Người dùng:** Instructor active sở hữu Course.
3. **Điều kiện:** create hoặc update thuộc ma trận O03 đã duyệt.
4. **Input:** cùng form; update thêm content_version lấy từ server lúc mở form.
5. **Validation:** schema tối thiểu/O02; không dùng preflight submit. Thiếu video/lesson/thumbnail không tự làm draft thất bại.
6. **Xử lý:** cùng store/update; không cần endpoint `save-draft` trùng chức năng.
7. **DB:** chỉ vùng draft và giá; không tự đổi status khi update; không tạo snapshot sau từng lần gõ.
8. **Kết quả:** redirect edit, version hiện hành; đây là lưu chủ động, không autosave.
9. **Lỗi:** stale form 409 yêu cầu tải lại; không tự ghi đè dữ liệu tab khác.
10. **Quyền:** policy + kiểm lại user/course dưới lock.
11. **Tests:** draft tối thiểu, optional null, không tạo revision/submission; stale version không đổi DB.

### 3.3 SCRUM-47 — Chỉnh sửa

1. **Mục đích:** cập nhật Course của mình an toàn.
2. **Người dùng:** Instructor active.
3. **Điều kiện:** ID tồn tại, chưa soft-delete; O03 ở phương án này: draft, không block/public pointer/revision.
4. **Input:** toàn bộ form, không PATCH field đơn; field optional bỏ trống thành NULL.
5. **Validation:** như create, version bắt buộc; slug/owner/status không nhập.
6. **Xử lý:** binding Course → authorize → validate → upload → lock user rồi course → authorize/version lại → save/audit atomically.
7. **DB:** nội dung/giá/category/thumbnail, version và updated_at; giữ identity và created_at.
8. **Kết quả:** redirect edit; slug không đổi khi title đổi.
9. **Lỗi:** 404 khác owner/đã xóa, 403 trạng thái, 409 stale, 422 input, 500 persistence.
10. **Quyền:** ID hoặc hidden field không chứng minh quyền; role đúng cũng phải đúng owner.
11. **Tests:** đổi nội dung/category/giá, người khác sửa/xem ảnh, trạng thái cấm, version cũ, không đổi sensitive fields.

### 3.4 SCRUM-51 — Category

1. **Mục đích:** gán một Category cho Course.
2. **Người dùng:** Instructor qua form Course.
3. **Điều kiện:** bảng Category có dữ liệu quản trị hợp lệ.
4. **Input:** category_id dạng ID.
5. **Validation:** required/integer/exists; không dùng `where active=1`, không ép category lá.
6. **Xử lý:** load danh sách có order name/id; server kiểm exists, service đọc lại với shared lock; FK là lớp bảo vệ cuối.
7. **DB:** courses.category_id; không tạo Category hoặc pivot.
8. **Kết quả:** lựa chọn được giữ trên form edit.
9. **Lỗi:** ID không tồn tại hoặc category bị xóa sau validation → lỗi field.
10. **Quyền:** quyền cập nhật Course; không trao quyền sửa cây danh mục.
11. **Tests:** Category hợp lệ (cha/con đều được chọn theo schema), ID giả, đổi Category, không có Category trong UI.

### 3.5 SCRUM-50 — Giá

1. **Mục đích:** thiết lập price và sale_price trực tiếp, không phần trăm/khuyến mại lịch.
2. **Người dùng:** Instructor có quyền Course.
3. **Điều kiện:** O03; quy tắc VND đã duyệt.
4. **Input:** chuỗi số nguyên đồng (ví dụ `499000`), sale để trống là NULL.
5. **Validation:** 0–99999999999999999; sale NULL hoặc 0<sale<price. Không dấu phân cách, float, khoa học `1e3`, số âm, `.5` hoặc `100.00` trên form.
6. **Xử lý:** giữ chuỗi; so độ dài và strcmp giữa hai chuỗi canonical; không ép float. Cast decimal:2 lưu/đọc `.00`.
7. **DB:** courses.price/sale_price/currency; audit before/after cùng transaction; không sửa order.
8. **Kết quả:** form hiển thị nguyên đồng, DB có thể hiển thị `499000.00` đúng thiết kế.
9. **Lỗi:** sale>=price, sale0, free có sale, quá 17 chữ số; audit lỗi rollback cả giá.
10. **Quyền:** currency/owner không do client chọn; audit actor từ server.
11. **Tests:** free, paid/sale, max schema chính xác, giá sai theo dataset, audit trước/sau.

### 3.6 SCRUM-52 — Nội dung

1. **Mục đích:** diễn đạt khóa học và đối tượng phù hợp.
2. **Người dùng:** Instructor của Course.
3. **Điều kiện:** quyền edit/create; O02 cho phép bỏ trống nội dung draft.
4. **Input:** short_description, description, objectives, prerequisites, level; title ở cùng form.
5. **Validation:** title string≤255 ký tự; TEXT≤65535 byte UTF-8; description string (LONGTEXT); level null/beginner/intermediate/advanced.
6. **Xử lý:** TrimStrings/ConvertEmptyStringsToNull của Laravel; gán trường trong allowlist; output escape.
7. **DB:** plain text đúng tên cột; không array/JSON objectives/prerequisites.
8. **Kết quả:** text xuống dòng giữ trong textarea; chưa render rich HTML.
9. **Lỗi:** array thay string, TEXT vượt byte capacity, level sai; title `<script>` vẫn là text được escape khi hiển thị.
10. **Quyền:** không ảnh hưởng public revision trước duyệt.
11. **Tests:** lưu Unicode/multiline, optional null, invalid level/type/length, XSS escaping.

### 3.7 SCRUM-49 — Thumbnail

1. **Mục đích:** gắn ảnh cho draft; không binary MySQL.
2. **Người dùng:** Instructor của Course.
3. **Điều kiện:** O04/O05; storage private ghi/đọc được; HTTP body limits đủ.
4. **Input:** UploadedFile qua multipart, không nhập key/path/url.
5. **Validation đề xuất:** image + MIME JPEG/PNG/WebP + max512 KiB; không SVG/GIF/PDF/ảnh giả. `accept` HTML chỉ hỗ trợ UX.
6. **Xử lý:** file mới tên hash, prefix cố định; lưu trước transaction; commit key; giữ ảnh cũ. Nếu DB thất bại, kiểm không có Course/revision tham chiếu mới rồi mới bù trừ xóa file mới.
7. **DB:** courses.thumbnail string key; revisions không sửa.
8. **Kết quả:** ảnh xem qua route có policy, private/no-store/nosniff; không storage:link.
9. **Lỗi:** invalid file/too large, disk trả false hoặc ném exception, DB fail, cleanup fail; DB fail không làm mất ảnh cũ. Không chắc commit có thành công khi mất kết nối → giữ file, không xóa liều.
10. **Quyền:** route ảnh kiểm owner; path lấy DB và kiểm prefix/filename, không nhận path từ URL.
11. **Tests:** ảnh hợp lệ, giả MIME, quá dung lượng, replacement giữ file cũ, rollback chỉ file mới, storage fail giữ DB; route ảnh không cho người khác/guest.

## 4. Mapping schema, bảo mật và kiến trúc

### 4.1 Các file migration liên quan

- `2026_11_10_100450_create_user_table.php`: role/status/soft-delete.
- `2026_11_10_101439_create_categories_table.php` và `2026_11_15_074819_complete_categories_table.php`: category cây, không active.
- `2026_11_10_102000_create_courses_table.php`: 24 cột, unique slug, CHECK giá/status/level/block/version.
- `2026_11_10_103000_create_course_revisions_table.php` và `2026_11_10_103601_add_published_revision_fk_to_courses.php`: snapshot và pointer cùng Course.
- `2026_11_17_120003_create_sections_table.php`, `120004_create_lessons_table.php`, `120005_create_lesson_assets_table.php`, `120006_create_course_submissions_table.php`: ranh giới mở rộng, không ghi trong Basic.
- `2026_11_17_120020_create_audit_logs_table.php`: actor/course, before_data/after_data JSON, occurred_at, idempotency_key unique; không updated_at.
- `2026_11_17_120021_add_settlement_and_currency_constraints.php`: currency đúng `VND` phân biệt hoa thường.

Không cần migration mới. Danh sách cột client được ghi:

| Input | Cột/kiểu | Quy tắc |
|---|---|---|
| title | VARCHAR(255), NOT NULL | required/string/max255 |
| category_id | BIGINT UNSIGNED FK, NOT NULL | required/integer/exists |
| short_description/objectives/prerequisites | TEXT nullable | string; byte length≤65535 |
| description | LONGTEXT nullable | string; tổng HTTP request còn chịu giới hạn hạ tầng |
| level | VARCHAR(30) nullable | enum-string theo CHECK, không enum PHP mới |
| price/sale_price | DECIMAL(19,2) | chuỗi nguyên 17 chữ số tối đa; sale quan hệ với price |
| thumbnail | VARCHAR(1024) nullable | server-generated key; file không phải text key do client gửi |
| content_version | UINT NOT NULL | client gửi token để so sánh khi sửa; server quyết định giá trị lưu |

Server tự quản lý instructor_id, slug, currency, status, published_at/published_revision_id, blocked_at/by/reason, deleted_at, timestamps. Request từ chối các trường này; service vẫn chỉ gán allowlist. `$fillable` không phải authorization, gán trực tiếp thuộc tính vẫn ghi được trường guarded nếu service tin dữ liệu sai.

### 4.2 Vì sao chọn từng lớp

```mermaid
flowchart LR
    R[Web routes / CSRF] --> M[Session middleware]
    M --> F[Form Request + Policy]
    F --> C[Controller]
    C --> S[CourseBasicService]
    S --> U[Upload private ngoài transaction]
    S --> T[Transaction + locks + audit]
    T --> E[Eloquent / MySQL]
    C --> V[Blade form / redirect]
```

Controller + Blade phù hợp form multipart submit chủ động và Form Request. Chưa có Livewire Course để tái sử dụng; chọn Livewire sẽ cần giải thích thêm lifecycle validation/upload, không tăng giá trị cho bảy task này. Không viết Volt/Flux component mới. Tái sử dụng CSS/Vite đã có; dùng HTML/Tailwind, không tự cài daisyUI.

Service có lý do cụ thể: phối hợp file ngoài DB, transaction hai bảng, khóa và kiểm quyền lại, bù trừ khi thất bại. Một service đủ; không BaseService/Repository. Request dùng chung vì draft create/update có cùng dữ liệu, chỉ khác ability và token version. Policy giữ ma trận quyền; Model chỉ mapping/casts/relationships. Controller xử lý HTTP, không chứa save/audit/upload orchestration. Laravel container tự inject class, Policy tự discover `App\Policies\CoursePolicy`; không cần sửa provider.

Middleware riêng giới hạn cho nhóm route Course vì chưa có auth flow. Nó chọn guard web, trả 401 khi thiếu session, kiểm role/status. Policy vẫn cần cho từng bản ghi và service kiểm lại dưới lock user→course. Các writer Auth/Submit sau này phải cùng thứ tự lock để kiểm lại có ý nghĩa.

### 4.3 Thumbnail và tính nhất quán

Storage và MySQL không chung transaction. Chuỗi an toàn: validate/authorize → tạo file key mới → DB transaction → thành công giữ key. Khi lỗi DB: không xóa ảnh cũ; chỉ xóa key mới nếu đọc DB chứng minh nó chưa được Course (kể cả soft-deleted) hoặc revision tham chiếu. Cleanup thất bại được report, không che exception gốc. Crash giữa upload và save vẫn có thể để file mồ côi; không có GC tự động trong phạm vi này. Cần xử lý vận hành được duyệt sau, không hứa “không bao giờ còn orphan”.

**Không xóa ảnh cũ đã commit sau replacement.** Yêu cầu hướng dẫn xóa được phân biệt rõ: code có xóa file tạm thất bại; việc xóa asset lịch sử chưa có quyền chính sách. Chỉ kiểm `old != new` rồi `Storage::delete(old)` là sai vì revision/audit có thể còn cần ảnh. Kể cả `revisions()->exists()` false tại một thời điểm cũng không cấp phép retention. Nếu chủ dự án chốt O05 cho xóa ảnh draft chưa từng dùng, cần thiết kế kiểm tham chiếu và đồng bộ với Submit trước khi thêm code ấy.

### 4.4 Các ranh giới bảo mật

- **Authentication:** Laravel session web; không Sanctum/token, không route đăng nhập giả bằng ID.
- **Authorization:** role active + owner; người khác nhận 404; không Admin bypass. Query binding không thay policy.
- **Mass assignment:** validated/safe input + gán thuộc tính explicit + model fillable hiện hữu. Sensitive input dùng `missing` để ngay cả khóa present-null cũng bị từ chối.
- **CSRF:** routes/web có middleware web mặc định; form có @csrf và @method('PUT'); không thêm exception CSRF.
- **Upload:** kiểm nội dung, size, key hash; local private, không dùng original filename/path hoặc binary DB.
- **Đọc ảnh:** controller authorize trước Storage, key strict prefix, nosniff/no-store; không signed URL TTL tự đặt, không public link draft.
- **XSS/SQL:** Blade `{{ }}`, Eloquent parameter bindings; không render raw HTML hoặc raw SQL nối input.
- **Race:** re-read user/course trong transaction; content_version chống lost update; category shared lock + FK; audit lỗi rollback domain. Không retry transaction có file side effect.

## 5. Danh sách file và dependency

Các dòng “tạo/sửa” dưới đây là **bạn thực hiện sau**, không phải file đã được tác giả tạo trong repository.

| File | Hành động | Trách nhiệm/Bước |
|---|---|---|
| config/course-basic.php | Mới, có điều kiện | feature gate và đề xuất upload, B1 |
| config/auth.php | Sửa có điều kiện dependency | session guard tối thiểu, B2; không thay nếu Auth đã bổ sung sau khảo sát |
| app/Http/Middleware/EnsureCourseInstructor.php | Mới | session/active/instructor, B3 |
| app/Policies/CoursePolicy.php | Mới | ownership và rollout trạng thái O03, B4 |
| app/Http/Requests/SaveCourseDraftRequest.php | Mới | validation create/update, B5 |
| app/Services/CourseBasicService.php | Mới | upload/transaction/price audit/cleanup, B6 |
| app/Http/Controllers/Instructor/CourseController.php | Mới | create/store/edit/update/thumbnail, B7 |
| routes/web.php | Sửa | giữ home, thêm năm endpoint, B8 |
| resources/views/instructor/courses/form.blade.php | Mới | một form create/edit, B9 |
| tests/Feature/CourseBasicTest.php | Mới | Pest integration của phương án, B10 |
| app/Models/Course.php | Chỉ kiểm tra | giữ nguyên đầy đủ, B0 |
| app/Models/User.php, Category.php, AuditLog.php, CourseRevision.php | Chỉ kiểm tra | guards/casts/relations có sẵn |
| database/factories/UserFactory.php, CategoryFactory.php, CourseFactory.php, CourseRevisionFactory.php | Chỉ kiểm tra | dùng lại states/relations cho tests |
| bootstrap/app.php, app/Providers/AppServiceProvider.php | Chỉ kiểm tra | middleware class dùng trực tiếp; policy auto-discovery |
| config/filesystems.php, config/session.php, config/database.php | Chỉ kiểm tra | không đổi disk/schema/session TTL |
| phpunit.xml, tests/Pest.php, tests/TestCase.php | Chỉ kiểm tra | test DB riêng, không RefreshDatabase |
| resources/css/app.css, resources/js/app.js, composer.json, package.json | Chỉ kiểm tra | tái sử dụng Vite/Tailwind/autoload |
| docker-compose.yml, Dockerfile, docker/nginx/conf.d/app.conf | Chỉ kiểm tra | container và upload body limits |

Dependency còn thiếu: login/logout an toàn từ phân hệ Auth; Category có sẵn; database test riêng với schema đã provision; O02–O05/O07 được quyết định. Basic không phụ thuộc Section/Lesson hoặc cổng thanh toán. Khi mở rộng Submit: lấy snapshot từ draft, lock course, không ghi đè key ảnh, không đổi public pointer ở service Basic.

## 6. Các bước tự triển khai


### Quy ước dùng terminal trong các bước bên dưới

Mở terminal **trên máy host**, chuyển vào thư mục gốc repository (nơi có `docker-compose.yml`):

```bash
cd /home/tungnguyen/Documents/hk1-Nam4/chuyen_de_tong_hop/code/Learnova-main
docker compose ps
```

- Lệnh `docker compose exec -T app php artisan make:...` tạo khung PHP bên trong container. Do source được bind-mount, file cũng xuất hiện ngay trong repository trên host. Service key là `app`, không phải tên container `learnova-app-service`.
- Lệnh `mkdir`, `touch`, `nvim` bên dưới chạy trên host. `mkdir -p` tạo thư mục còn thiếu; `touch` tạo file trống mà không xóa nội dung file đã có. Kiểm tra file hiện có trước khi thay nội dung.
- `nvim <đường dẫn>` mở file để bạn nhập/copy code. Có thể thay bằng editor bạn đang dùng. Trong Neovim: nhấn `i` để nhập, `Esc` rồi `:wq` để lưu và thoát.
- Thực hiện theo thứ tự: **tạo khung → mở file → chép code đầy đủ của bước đó → lưu → chạy lệnh kiểm tra cuối bước**. Các lệnh `make:` không tự sinh business logic trong hướng dẫn.
- Nếu file đã tồn tại, bỏ qua lệnh tạo, mở và đọc trước; không dùng `--force` để ghi đè. Với `config/auth.php` và `routes/web.php`, chỉ mở file hiện có, không tạo lại.
- Chỉ thực hiện bước có code phụ thuộc OPEN sau khi điều kiện của bước đó đã được chốt. Các lệnh tạo file không tự cài package, không migrate và không thay thế dependency Auth.

### Bước 0 — Kiểm tra môi trường và giữ nguyên Course Model

**Mục tiêu:** xác nhận đúng nền tảng trước khi thêm lớp xử lý.

**Kiến thức cần hiểu:** migration quyết định schema; Model không tự tạo cột. Relationship trả query, không cấp quyền. Cast decimal trả chuỗi để giữ tiền chính xác.

**File cần tạo hoặc chỉnh sửa:** không có; đọc Course/User/Category và migration ở §4.

**Code:** dưới đây là toàn bộ `app/Models/Course.php` hiện tại để học và đối chiếu, **không cần ghi lại**.

```php
<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'title',
        'slug',
        'short_description',
        'description',
        'objectives',
        'prerequisites',
        'level',
        'thumbnail',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'content_version' => 'integer',
            'published_at' => 'immutable_datetime',
            'blocked_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function effectivePrice(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->sale_price ?? $this->price,
        );
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function blockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by', 'id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'published_revision_id', 'id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'course_id', 'id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'course_id', 'id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CourseRevision::class, 'course_id', 'id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class, 'course_id', 'id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'course_id', 'id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'course_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'course_id', 'id');
    }
}
```

**Giải thích:**

- `HasFactory` dùng factory hiện có; `SoftDeletes` tự loại Course đã xóa mềm khỏi route binding. Không gọi delete trong Basic.
- `$fillable` chứa metadata, không chứa owner/status/giá/category. Service gán các giá trị được phép có kiểm soát, không mở rộng fillable để “cho chạy”. Thumbnail và slug tuy fillable nhưng vẫn không nhận trực tiếp từ form.
- `casts()` dùng decimal:2 cho tiền, integer cho version, immutable_datetime cho ngày; không thêm array cast vào objectives/prerequisites vì cột TEXT.
- `$dateFormat` giữ microseconds phù hợp DATETIME(6).
- `effectivePrice` trả sale_price nếu có, ngược lại price, vẫn là chuỗi. Nó không validate quy tắc sale.
- instructor/category/blockedBy/publishedRevision là belongsTo do FK nằm ở courses. Các hasMany dùng FK course_id ở bảng con. `lessons()` là hasMany trực tiếp vì lessons có course_id, không cần tự đổi hasManyThrough.
- publishedRevision là nội dung public; sections/lessons là vùng soạn thảo. Composite FK trong DB đảm bảo published revision thuộc đúng course, không phải riêng belongsTo làm việc đó.
- Không cần scope/accessor mới; không gọi relation trong Blade để tránh query ẩn.

**Thao tác của tôi:** đối chiếu file hiện có, không chạy make:model; đọc sổ OPEN và xác nhận trước khi bật feature. Gửi các khác biệt so với snapshot này để review.

**Lệnh cần chạy (chỉ đọc):**

```bash
docker compose ps
docker compose exec -T app php -v
docker compose exec -T app composer show --direct
docker compose exec -T app php artisan route:list --except-vendor
docker compose exec -T app php artisan make:class --help
docker compose exec -T app php artisan make:request --help
docker compose exec -T app php artisan make:policy --help
docker compose exec -T app php artisan make:controller --help
docker compose exec -T app php artisan make:middleware --help
docker compose exec -T app php artisan make:test --help
```

**Kết quả mong đợi:** đúng service `app`, Laravel12, Model/Factory tồn tại. Nếu service dừng, xử lý môi trường với chủ dự án; không cần tự rebuild Docker để viết code.

**Lỗi thường gặp:** chạy Artisan host với DB_HOST=db sẽ không resolve hostname; dùng container. Model plan cũ thiếu Factory không còn đúng; không thêm autoload trùng.

**Checklist:** [ ] đúng version; [ ] schema đã tồn tại; [ ] không migration mới; [ ] biết OPEN/dependency nào đang chặn rollout.

### Bước 1 — Khóa rollout cho các quyết định chưa duyệt

**Mục tiêu:** đặt tham số đề xuất ở một chỗ và không vô tình bật code chưa được chốt.

**Kiến thức cần hiểu:** config PHP không phải migration; `enabled` là công tắc kỹ thuật, không trạng thái Course.

**File cần tạo hoặc chỉnh sửa:** mới `config/course-basic.php`.

**Lệnh tạo khung và mở file — chạy trước khi chép code:**

```bash
mkdir -p config
touch config/course-basic.php
nvim config/course-basic.php
```

**Code — ĐỀ XUẤT CÓ ĐIỀU KIỆN O02–O05/O07:**

```php
<?php

return [
    'enabled' => false,
    'thumbnail_disk' => 'local',
    'thumbnail_max_kb' => 512,
];
```

**Giải thích:** dùng disk local đã có, root private. 512 là tham số đề xuất chờ duyệt, không phải suy từ Jira. MIME whitelist ở Request phải sửa cùng UI/tests nếu quyết định thay đổi. Giữ enabled=false khi đang xây bài; bật true sau gate quyết định. Không âm thầm dùng public vì dễ setup.

**Thao tác của tôi:** chạy lệnh tạo/mở file ở đầu bước sau khi chấp nhận phương án; không copy vào `.env`. Nếu cấu hình cached, clear sau khi bạn đã viết code.

**Lệnh cần chạy:**

```bash
docker compose exec -T app php -l config/course-basic.php
docker compose exec -T app php artisan config:clear --no-interaction
```

**Kết quả mong đợi:** cú pháp hợp lệ, feature vẫn tắt. **Lỗi thường gặp:** sửa config nhưng cache cũ vẫn enabled=false; `config:clear` giải quyết, không sửa bootstrap cache bằng tay.

**Checklist:** [ ] biết đây là đề xuất; [ ] disk private; [ ] chưa bật trước chốt OPEN.

### Bước 2 — Nối session guard tối thiểu, ghi nhận dependency Auth

**Mục tiêu:** để Policy/request/test có User từ guard `web`.

**Kiến thức cần hiểu:** guard đọc danh tính từ session; provider tải User từ Eloquent. Có guard không tự tạo login UI hay tài khoản.

**File cần tạo hoặc chỉnh sửa:** `config/auth.php`, chỉ áp dụng nếu vẫn rỗng như lúc khảo sát. Nếu phân hệ Auth đã làm, dùng cấu hình của nó và đối chiếu `web`/User, không ghi đè.

**Lệnh mở file hiện có — không tạo lại:**

```bash
nvim config/auth.php
```

**Code — cấu hình tích hợp đầy đủ cho file hiện tại:**

```php
<?php

return [
    'defaults' => [
        'guard' => 'web',
        'passwords' => null,
    ],
    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],
    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => App\Models\User::class,
        ],
    ],
    'passwords' => [],
];
```

**Giải thích:** giữ phần password broker chưa triển khai, không tự thêm reset-token TTL. Route Course không dùng redirect `login` đang không tồn tại. Middleware ở bước sau trả 401 cho guest. Test `actingAs($user, 'web')` tạo session test, không phải cách đăng nhập browser. O06 chỉ hoàn thành khi phân hệ Auth cung cấp session thật, session regeneration và logout; không dùng Tinker `Auth::login` để cố đăng nhập browser vì đó là process khác.

**Thao tác của tôi:** kiểm tra diff config chỉ đúng phần guard/provider; không tạo login endpoint hoặc package mới trong bài Course.

**Lệnh cần chạy:**

```bash
docker compose exec -T app php -l config/auth.php
docker compose exec -T app php artisan config:clear --no-interaction
```

**Kết quả mong đợi:** tests dùng được guard web; browser guest vẫn không thể tạo Course.

**Lỗi thường gặp:** `Auth guard [] is not defined` là config thiếu/cached; 401 không phải lỗi ownership. Không thêm middleware `auth` mặc định rồi để nó redirect vào route login chưa có.

**Checklist:** [ ] web session/User provider đúng; [ ] không triển khai Auth ngoài phạm vi; [ ] browser test chờ login thật.

### Bước 3 — Middleware chặn tài khoản không hợp lệ

**Mục tiêu:** kiểm session và account trước mọi route Course.

**Kiến thức cần hiểu:** middleware là kiểm tra chung mỗi request; Policy ở bước sau xử lý bản ghi cụ thể.

**File cần tạo hoặc chỉnh sửa:** mới `app/Http/Middleware/EnsureCourseInstructor.php`.

**Lệnh tạo khung và mở file — chạy trước khi chép code:**

```bash
docker compose exec -T app php artisan make:middleware EnsureCourseInstructor --no-interaction
nvim app/Http/Middleware/EnsureCourseInstructor.php
```

**Code:**

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureCourseInstructor
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('course-basic.enabled') === true, 503, 'Course Basic chưa được bật.');

        Auth::shouldUse('web');
        $user = $request->user('web');
        abort_if($user === null, 401, 'Bạn cần đăng nhập.');
        abort_unless(
            $user->role === 'instructor' && $user->status === 'active' && ! $user->trashed(),
            403,
            'Tài khoản không có quyền quản lý khóa học.'
        );

        return $next($request);
    }
}
```

**Giải thích:** `Auth::shouldUse` thống nhất `$request->user()` ở các lớp sau. SoftDeletes provider không tải user deleted, kiểm explicit vẫn rõ hợp đồng. Không dùng payouts_blocked để cấm soạn khóa: đó là kiểm soát chi trả độc lập.

**Thao tác của tôi:** tạo khung rồi thay toàn bộ nội dung. Đăng ký bằng class trực tiếp ở route B8, không sửa Kernel.php/bootstrap.

**Lệnh cần chạy:**

```bash
docker compose exec -T app php -l app/Http/Middleware/EnsureCourseInstructor.php
```

**Kết quả mong đợi:** class lint được; sau B8, guest401/role403/gate503. **Lỗi thường gặp:** chỉ kiểm role không kiểm status cho phép session cũ của locked user tiếp tục; không bỏ phần status.

**Checklist:** [ ] mỗi route Course có middleware; [ ] không Admin bypass; [ ] kiểm lại service dưới lock ở B6.

### Bước 4 — Policy ownership và trạng thái

**Mục tiêu:** không để Instructor sửa/xem ảnh Course khác.

**Kiến thức cần hiểu:** Response::denyAsNotFound che sự tồn tại bản ghi; policy không sửa DB.

**File cần tạo hoặc chỉnh sửa:** mới `app/Policies/CoursePolicy.php`.

**Lệnh tạo khung và mở file — chạy trước khi chép code:**

```bash
docker compose exec -T app php artisan make:policy CoursePolicy --model=Course --no-interaction
nvim app/Policies/CoursePolicy.php
```

**Code — phần giới hạn edit phụ thuộc O03:**

```php
<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CoursePolicy
{
    public function create(User $user): bool
    {
        return $user->role === 'instructor'
            && $user->status === 'active'
            && ! $user->trashed();
    }

    public function update(User $user, Course $course): Response
    {
        if (! $this->create($user)) {
            return Response::deny('Tài khoản không có quyền quản lý khóa học.');
        }

        if ((string) $course->instructor_id !== (string) $user->id || $course->trashed()) {
            return Response::denyAsNotFound();
        }

        if ($course->status !== 'draft'
            || $course->blocked_at !== null
            || $course->published_revision_id !== null
            || $course->revisions()->exists()) {
            return Response::deny('Khóa học nằm ngoài phạm vi sửa của Course Basic hiện tại.');
        }

        return Response::allow();
    }
}
```

**Giải thích:** create chỉ role/status; update thêm owner và giới hạn rollout. Dùng update ability cho edit và ảnh private trong Basic vì cùng phạm vi. Khi mở rộng lịch sử/public cần ability view riêng phù hợp, không bỏ authorization để ảnh “hiện được”. Không thêm `before` cho admin. Revisions exists là chặn toàn bộ khóa từng submit trong phương án O03, không gọi rejected là Course status.

**Thao tác của tôi:** đọc O03 trước chép; nếu chủ dự án muốn edit published/pending ngay trong Basic, phải sửa policy và tests theo quyết định đó trước bật feature. Service giữ draft/public separation nên không phải viết lại toàn bộ, nhưng không chỉ bỏ một if để coi đã hoàn tất.

**Lệnh cần chạy:**

```bash
docker compose exec -T app php -l app/Policies/CoursePolicy.php
```

**Kết quả mong đợi:** Laravel tự discover policy đúng namespace. **Lỗi thường gặp:** gọi `$this->authorize()` trên Controller nền hiện tại không có trait; hướng dẫn dùng `Gate::authorize()`.

**Checklist:** [ ] owner404; [ ] locked403; [ ] đúng ba Course statuses; [ ] O03 chưa biến thành luật MVP.

### Bước 5 — Form Request cho create/update Draft

**Mục tiêu:** một bộ validation cho cùng form, không lặp ở Controller.

**Kiến thức cần hiểu:** authorize chạy trước rules; after kiểm quan hệ giữa các field sau validation đơn; safe chỉ trả các field đã khai báo.

**File cần tạo hoặc chỉnh sửa:** mới `app/Http/Requests/SaveCourseDraftRequest.php`.

**Lệnh tạo khung và mở file — chạy trước khi chép code:**

```bash
docker compose exec -T app php artisan make:request SaveCourseDraftRequest --no-interaction
nvim app/Http/Requests/SaveCourseDraftRequest.php
```

**Code — yêu cầu field và thumbnail có điều kiện O02/O04:**

```php
<?php

namespace App\Http\Requests;

use App\Models\Course;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveCourseDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');
        Gate::authorize($course instanceof Course ? 'update' : 'create', $course ?? Course::class);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $textBytes = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && strlen($value) > 65535) {
                $fail('Nội dung vượt giới hạn 65535 byte của cột TEXT.');
            }
        };

        $rules = [
            'title' => ['bail', 'required', 'string', 'max:255'],
            'category_id' => ['bail', 'required', 'integer', Rule::exists('categories', 'id')],
            'short_description' => ['bail', 'nullable', 'string', $textBytes],
            'description' => ['bail', 'nullable', 'string'],
            'objectives' => ['bail', 'nullable', 'string', $textBytes],
            'prerequisites' => ['bail', 'nullable', 'string', $textBytes],
            'level' => ['nullable', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'price' => ['bail', 'required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,16})\z/'],
            'sale_price' => ['bail', 'nullable', 'string', 'regex:/\A[1-9][0-9]{0,16}\z/'],
            'thumbnail' => [
                'bail', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp',
                'max:'.config('course-basic.thumbnail_max_kb'),
            ],
            'content_version' => $this->route('course') instanceof Course
                ? ['required', 'integer', 'min:1', 'max:4294967295']
                : ['missing'],
        ];

        foreach ([
            'id', 'owner_id', 'instructor_id', 'slug', 'currency', 'status',
            'published_at', 'published_revision_id', 'blocked_at', 'blocked_by',
            'block_reason', 'deleted_at', 'created_at', 'updated_at',
            'thumbnail_path', 'thumbnail_disk',
        ] as $field) {
            $rules[$field] = ['missing'];
        }

        return $rules;
    }

    /** @return array<int, Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('price') || $validator->errors()->has('sale_price')) {
                return;
            }

            $price = $this->input('price');
            $sale = $this->input('sale_price');
            if ($sale === null) {
                return;
            }

            if (strlen($sale) > strlen($price)
                || (strlen($sale) === strlen($price) && strcmp($sale, $price) >= 0)) {
                $validator->errors()->add('sale_price', 'Giá sale phải lớn hơn 0 và nhỏ hơn giá gốc.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập tiêu đề khóa học.',
            'title.max' => 'Tiêu đề tối đa 255 ký tự.',
            'category_id.required' => 'Vui lòng chọn danh mục.',
            'category_id.exists' => 'Danh mục không tồn tại.',
            'price.required' => 'Vui lòng nhập giá VND.',
            'price.regex' => 'Giá phải là số nguyên đồng từ 0 đến 99999999999999999.',
            'sale_price.regex' => 'Giá sale phải là số nguyên đồng lớn hơn 0, tối đa 17 chữ số.',
            'level.in' => 'Cấp độ không hợp lệ.',
            'thumbnail.image' => 'Thumbnail phải là ảnh hợp lệ.',
            'thumbnail.mimes' => 'Chỉ chấp nhận JPEG, PNG hoặc WebP.',
            'thumbnail.max' => 'Thumbnail vượt dung lượng cho phép.',
            'content_version.required' => 'Thiếu phiên bản bản nháp; hãy tải lại trang.',
            '*.missing' => 'Không được gửi trường do hệ thống quản lý.',
        ];
    }
}
```

**Giải thích:**

- TEXT giới hạn theo **byte**, `max:65535` của string lại đếm ký tự; closure tránh tiếng Việt vượt capacity. LONGTEXT không tự đặt giới hạn nghiệp vụ thấp hơn; HTTP body vẫn cần O07.
- Regex canonical không có số 0 đầu, dấu chấm/phẩy/khoa học; tất cả input tiền là string. Form HTTP tự gửi string; client JSON cũng phải gửi string để không mất precision.
- 19,2 nghĩa 17 chữ số phần nguyên; số VND lớn nhất hợp schema là `99999999999999999.00`. So sánh độ dài rồi từ điển chính xác vì đã canonical; không dùng `(float)`, `number_format` hoặc JavaScript Number.
- `missing` chặt hơn prohibited: từ chối cả key có giá trị NULL. Trường không biết khác sẽ bị safe loại; service không dùng `$request->all()`.
- Sau authorize có khả năng trạng thái đổi; service B6 kiểm lại. Đây không phải kiểm lặp vô ích.
- Không bắt buộc thumbnail/curriculum khi lưu draft theo đề xuất O02; submit preflight là tính năng khác chưa chốt tiêu chí định lượng.

**Thao tác của tôi:** tạo class, dán toàn bộ; kiểm hiểu các trường sensitive. Không đưa price/category vào Course::$fillable cho tiện.

**Lệnh cần chạy:**

```bash
docker compose exec -T app php -l app/Http/Requests/SaveCourseDraftRequest.php
```

**Kết quả mong đợi:** B10 dataset invalid bị từ chối trước lưu. **Lỗi thường gặp:** money JSON numeric bị string rule từ chối là chủ ý; gửi `"499000"`. HTML accept không thay MIME server.

**Checklist:** [ ] đúng nullable/schema; [ ] tiền không float; [ ] không sensitive input; [ ] không nhầm content_version token thành quyền set version.

### Bước 6 — Service lưu draft, audit giá và upload

**Mục tiêu:** một nơi chịu trách nhiệm tính nhất quán của Course Basic.

**Kiến thức cần hiểu:** transaction rollback chỉ DB; lockForUpdate phải nằm trong transaction; file cần xử lý bù trừ riêng. Guarded không ngăn gán thuộc tính trực tiếp từ nguồn tin cậy.

**File cần tạo hoặc chỉnh sửa:** mới `app/Services/CourseBasicService.php`.

**Lệnh tạo khung và mở file — chạy trước khi chép code:**

```bash
docker compose exec -T app php artisan make:class Services/CourseBasicService --no-interaction
nvim app/Services/CourseBasicService.php
```

**Code — áp dụng phương án O02–O05 đã mô tả:**

```php
<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CourseBasicService
{
    /**
     * Dữ liệu đã qua SaveCourseDraftRequest; đây không phải API nhận input thô.
     *
     * @param array{title: string, category_id: int|string, price: string,
     *     sale_price?: ?string, short_description?: ?string, description?: ?string,
     *     objectives?: ?string, prerequisites?: ?string, level?: ?string,
     *     content_version?: int|string} $data
     */
    public function save(User $actor, array $data, ?UploadedFile $thumbnail, ?Course $course = null): Course
    {
        Gate::forUser($actor)->authorize($course === null ? 'create' : 'update', $course ?? Course::class);
        $disk = (string) config('course-basic.thumbnail_disk');
        $newPath = null;

        try {
            if ($thumbnail !== null) {
                $stored = Storage::disk($disk)->putFile('course-thumbnails/'.$actor->id, $thumbnail);
                if ($stored === false) {
                    throw new RuntimeException('Không thể lưu thumbnail.');
                }
                $newPath = $stored;
            }

            return DB::transaction(function () use ($actor, $data, $newPath, $course): Course {
                $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->id);
                $editing = $course !== null;
                $draft = $editing
                    ? Course::query()->lockForUpdate()->findOrFail($course->id)
                    : new Course;

                Gate::forUser($lockedActor)->authorize($editing ? 'update' : 'create', $editing ? $draft : Course::class);

                if ($editing && (string) $draft->content_version !== (string) $data['content_version']) {
                    abort(409, 'Bản nháp đã thay đổi. Hãy tải lại trang trước khi lưu.');
                }

                $category = Category::query()->sharedLock()->find($data['category_id']);
                if ($category === null) {
                    throw ValidationException::withMessages(['category_id' => 'Danh mục không tồn tại.']);
                }

                $beforePrice = $editing ? $draft->only(['price', 'sale_price', 'currency']) : null;
                $draft->title = $data['title'];
                $draft->category()->associate($category);
                $draft->short_description = $data['short_description'] ?? null;
                $draft->description = $data['description'] ?? null;
                $draft->objectives = $data['objectives'] ?? null;
                $draft->prerequisites = $data['prerequisites'] ?? null;
                $draft->level = $data['level'] ?? null;
                $draft->price = $data['price'];
                $draft->sale_price = $data['sale_price'] ?? null;

                if ($newPath !== null) {
                    $draft->thumbnail = $newPath;
                }

                if (! $editing) {
                    $draft->instructor()->associate($lockedActor);
                    $draft->slug = (string) Str::uuid();
                    $draft->status = 'draft';
                    $draft->currency = 'VND';
                    $draft->content_version = 1;
                } elseif ($draft->isDirty()) {
                    abort_if($draft->content_version >= 4294967295, 409, 'Phiên bản đã đạt giới hạn lưu trữ.');
                    $draft->content_version++;
                }

                $priceChanged = ! $editing || $draft->isDirty(['price', 'sale_price']);
                $draft->saveOrFail();

                if ($priceChanged) {
                    $audit = new AuditLog;
                    $audit->actor_id = $lockedActor->id;
                    $audit->course_id = $draft->id;
                    $audit->action = $editing ? 'course.price_updated' : 'course.price_initialized';
                    $audit->idempotency_key = 'course-price:'.Str::uuid();
                    $audit->before_data = $beforePrice;
                    $audit->after_data = $draft->only(['price', 'sale_price', 'currency']);
                    $audit->occurred_at = now();
                    $audit->saveOrFail();
                }

                return $draft;
            }, 1);
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                $this->discardUnreferencedUpload($disk, $newPath);
            }

            throw $exception;
        }
    }

    public static function isManagedThumbnail(string $path): bool
    {
        return preg_match('/\Acourse-thumbnails\/[1-9][0-9]*\/[A-Za-z0-9]{40}\.(?:jpg|jpeg|png|webp)\z/', $path) === 1;
    }

    private function discardUnreferencedUpload(string $disk, string $path): void
    {
        try {
            if (! self::isManagedThumbnail($path)
                || Course::withTrashed()->where('thumbnail', $path)->exists()
                || CourseRevision::query()->where('thumbnail', $path)->exists()) {
                return;
            }

            if (! Storage::disk($disk)->delete($path)) {
                report(new RuntimeException('Không thể dọn thumbnail mới sau lỗi lưu Course.'));
            }
        } catch (Throwable $cleanupException) {
            report($cleanupException);
        }
    }
}
```

**Giải thích theo khối:**

1. `save()` nhận actor, allowlisted data, UploadedFile và Course optional. Không cần create/update services riêng có 90% code trùng. Đây là boundary nội bộ chỉ gọi sau Request; nếu sau này có CLI/import phải validate tương đương, không gọi với input thô.
2. Pre-authorize trước upload tránh ghi file cho request bị cấm; authorize lại sau lock để bắt account bị khóa/đổi role hoặc Course đổi state giữa chừng.
3. `putFile` tạo tên hash và extension từ nội dung. Không dùng original name. Disk `throw=false` có thể trả false; phải kiểm rõ, không lưu false vào DB. Exception storage được framework report/render500.
4. Lock user→course đúng hướng dẫn sổ tiền hiện có; Basic không khóa order/settlement vì không xử lý chúng. Category shared lock tránh bị xóa giữa kiểm lại và save. Writer category/revision sau này cần thống nhất lock và xử lý deadlock.
5. Token version do request gửi chỉ dùng so sánh. Version lưu do service tăng. Giá-only cũng tăng là quyết định kỹ thuật chống mất cập nhật, không buộc review giá. Nếu version max thì từ chối, không tràn UINT.
6. Gán mỗi field rõ ràng nên extra key không lọt vào model. Chỉ create đặt status/currency/owner/slug. Update không đặt draft để lén unpublish.
7. Giá/audit cùng DB transaction; trước/sau là decimal string, ghi actor/time/action/course. UUID audit phân biệt mỗi thao tác, **không phải idempotency HTTP create**. Double-click tạo có thể sinh hai Course riêng; chưa có quyết định nghiệp vụ chống trùng Course theo title. Không dùng unique title tự chế.
8. Không có external call trong callback DB, attempts=1. Lỗi audit làm rollback Course. Cleanup chỉ key mới của request, không thumbnail cũ. Nếu commit outcome không chắc và query DB cũng lỗi, giữ file để không phá dữ liệu có thể đã commit.
9. Không thêm `$guarded=[]` cho AuditLog; gán explicit theo schema hiện có. Không có `updated_at` vì AuditLog dùng UPDATED_AT=null.

**Thao tác của tôi:** tạo service, đọc lần lượt ba đường đi: create thành công, update thành công, upload thành công nhưng DB/audit thất bại. Kiểm bạn có thể giải thích ảnh cũ nằm đâu ở mỗi đường đi.

**Lệnh cần chạy:**

```bash
docker compose exec -T app php -l app/Services/CourseBasicService.php
```

**Kết quả mong đợi:** chỉ courses/audit_logs thay đổi qua route; file nằm private. **Lỗi thường gặp:** gọi save trong một outer transaction rồi rollback sau khi service trả về sẽ không kích hoạt bù trừ của service; chỉ dùng service làm transaction boundary cho route này. Test dùng outer rollback để cô lập DB và Storage::fake riêng; không áp dụng kiểu outer transaction ấy vào production caller.

**Checklist:** [ ] không storage trong transaction; [ ] audit atomic; [ ] owner recheck; [ ] file cũ giữ nguyên; [ ] cleanup không che lỗi gốc; [ ] không observer/queue phụ.

### Bước 7 — Controller mỏng và đọc ảnh có quyền

**Mục tiêu:** nối HTTP với Request/Service và trả Blade/redirect/stream ảnh.

**Kiến thức cần hiểu:** type-hint Course kích hoạt route binding; constructor injection do container thực hiện. Controller nền dự án không có authorize trait.

**File cần tạo hoặc chỉnh sửa:** mới `app/Http/Controllers/Instructor/CourseController.php`.

**Lệnh tạo khung và mở file — chạy trước khi chép code:**

```bash
docker compose exec -T app php artisan make:controller Instructor/CourseController --no-interaction
nvim app/Http/Controllers/Instructor/CourseController.php
```

**Code:**

```php
<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveCourseDraftRequest;
use App\Models\Category;
use App\Models\Course;
use App\Services\CourseBasicService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseController extends Controller
{
    public function __construct(private CourseBasicService $service) {}

    public function create(): View
    {
        Gate::authorize('create', Course::class);

        return $this->form(new Course);
    }

    public function store(SaveCourseDraftRequest $request): RedirectResponse
    {
        $course = $this->service->save(
            $request->user(),
            $request->safe()->except(['thumbnail']),
            $request->file('thumbnail'),
        );

        return redirect()->route('instructor.courses.edit', $course)
            ->with('status', 'Đã lưu bản nháp.');
    }

    public function edit(Course $course): View
    {
        Gate::authorize('update', $course);

        return $this->form($course);
    }

    public function update(SaveCourseDraftRequest $request, Course $course): RedirectResponse
    {
        $saved = $this->service->save(
            $request->user(),
            $request->safe()->except(['thumbnail']),
            $request->file('thumbnail'),
            $course,
        );

        return redirect()->route('instructor.courses.edit', $saved)
            ->with('status', 'Đã lưu bản nháp.');
    }

    public function thumbnail(Course $course): StreamedResponse
    {
        Gate::authorize('update', $course);
        $path = $course->thumbnail;
        abort_unless(is_string($path) && CourseBasicService::isManagedThumbnail($path), 404);
        $disk = Storage::disk((string) config('course-basic.thumbnail_disk'));
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function form(Course $course): View
    {
        return view('instructor.courses.form', [
            'course' => $course,
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
        ]);
    }
}
```

**Giải thích:** create/edit có Gate riêng vì không qua Form Request; store/update đã authorize tại Request. `safe()->except` không gửi UploadedFile cho gán model. Thumbnail route không nhận `?path=...` và không `Storage::url` cho private key. Legacy/demo thumbnail có URL ngoài hoặc prefix khác sẽ 404 theo chủ ý; không tải URL tùy ý (tránh SSRF), chọn upload lại để có key do Basic quản lý. Không sửa dữ liệu demo tự động.

**Thao tác của tôi:** tạo Controller, không thêm index/show/destroy/submit theo resource boilerplate. Form được query categories ở Controller, không ở Blade.

**Lệnh cần chạy:**

```bash
docker compose exec -T app php -l app/Http/Controllers/Instructor/CourseController.php
```

**Kết quả mong đợi:** liên kết class đúng, sau B8/B9 GET có view và image stream. **Lỗi thường gặp:** namespace nhầm Instructor; missing view là B9 chưa xong, không cần rewrite Controller.

**Checklist:** [ ] không query trong view; [ ] tất cả GET private có Gate; [ ] không route xóa/public ngoài scope.

### Bước 8 — Routes giữ nguyên trang chủ

**Mục tiêu:** thêm đúng endpoint cần cho Basic.

**Kiến thức cần hiểu:** `web.php` được bootstrap gắn web middleware (session/CSRF); named routes tránh hardcode domain.

**File cần tạo hoặc chỉnh sửa:** `routes/web.php`.

**Lệnh mở file hiện có — không tạo lại:**

```bash
nvim routes/web.php
```

**Code — toàn bộ file theo snapshot hiện tại:**

```php
<?php

use App\Http\Controllers\Instructor\CourseController;
use App\Http\Middleware\EnsureCourseInstructor;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::prefix('instructor')->name('instructor.')
    ->middleware(EnsureCourseInstructor::class)
    ->group(function (): void {
        Route::resource('courses', CourseController::class)->only(['create', 'store', 'edit', 'update']);
        Route::get('courses/{course}/thumbnail', [CourseController::class, 'thumbnail'])
            ->name('courses.thumbnail');
    });
```

**Giải thích:** resource only không đăng ký destroy/index/show. Update resource nhận PUT/PATCH nhưng service coi payload là full form, không partial update; chưa có API PATCH riêng. URL resource dùng ID theo default model binding, slug chỉ lưu identity phục vụ catalog sau. Nếu routes đã có thêm code sau snapshot, merge nhóm Course vào, không xóa route mới của bạn.

**Thao tác của tôi:** thêm imports và nhóm route, giữ home. Chưa bật feature khi OPEN chưa chốt.

**Lệnh cần chạy:**

```bash
docker compose exec -T app php -l routes/web.php
docker compose exec -T app php artisan route:list --name=instructor.courses
```

**Kết quả mong đợi:** create GET, store POST, edit GET, update PUT|PATCH, thumbnail GET; không DELETE. Feature tắt trả503 là đúng.

**Lỗi thường gặp:** thêm `Route::resource` không only sẽ mở route method chưa có; không dùng wildcard `{course}` show bắt `/create`.

**Checklist:** [ ] năm endpoint; [ ] home còn; [ ] middleware gắn toàn nhóm; [ ] không tắt CSRF.

### Bước 9 — Form Blade tạo/sửa dùng chung

**Mục tiêu:** form đầy đủ, giữ dữ liệu khi validation fail và xem thumbnail private.

**Kiến thức cần hiểu:** multipart gửi file; @method giả lập PUT; old() ưu tiên input sau lỗi; Blade escape text; `accept` không là validation.

**File cần tạo hoặc chỉnh sửa:** mới `resources/views/instructor/courses/form.blade.php`.

**Lệnh tạo khung và mở file — chạy trước khi chép code:**

```bash
mkdir -p resources/views/instructor/courses
touch resources/views/instructor/courses/form.blade.php
nvim resources/views/instructor/courses/form.blade.php
```

**Code — toàn bộ template:**

```blade
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $course->exists ? 'Sửa bản nháp' : 'Tạo khóa học' }} — Learnova</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white text-zinc-900 dark:bg-zinc-900 dark:text-zinc-100">
<main class="mx-auto max-w-3xl p-6">
    <h1 class="text-2xl font-semibold">{{ $course->exists ? 'Sửa bản nháp' : 'Tạo khóa học' }}</h1>
    <p class="py-3">Lưu bản nháp chưa công khai khóa học. Giá nhập bằng số nguyên đồng VND.</p>

    @if (session('status'))
        <p role="status" class="rounded border border-green-600 p-3">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div role="alert" class="my-4 rounded border border-red-600 p-3">
            <p class="font-semibold">Chưa lưu được. Vui lòng kiểm tra:</p>
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
            <p>Nếu có ảnh mới, bạn cần chọn lại file sau khi sửa lỗi.</p>
        </div>
    @endif
    @if ($categories->isEmpty())
        <p role="alert" class="py-3">Chưa có danh mục. Liên hệ người quản trị danh mục trước khi tạo khóa.</p>
    @endif

    <form method="POST" enctype="multipart/form-data" class="grid gap-5"
          action="{{ $course->exists ? route('instructor.courses.update', $course) : route('instructor.courses.store') }}">
        @csrf
        @if ($course->exists)
            @method('PUT')
            <input type="hidden" name="content_version" value="{{ old('content_version', $course->content_version) }}">
        @endif

        <div class="grid gap-2">
            <label for="title">Tiêu đề (bắt buộc)</label>
            <input id="title" name="title" type="text" required maxlength="255"
                   class="w-full rounded border bg-transparent p-2"
                   value="{{ old('title', $course->title) }}" aria-describedby="title-error">
            @error('title')<p id="title-error" class="text-red-600">{{ $message }}</p>@enderror
        </div>

        <div class="grid gap-2">
            <label for="category_id">Danh mục (bắt buộc)</label>
            <select id="category_id" name="category_id" required class="w-full rounded border bg-white p-2 text-zinc-900"
                    aria-describedby="category-error">
                <option value="">Chọn danh mục</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $course->category_id) === (string) $category->id)>
                        {{ $category->name }} (#{{ $category->id }})
                    </option>
                @endforeach
            </select>
            @error('category_id')<p id="category-error" class="text-red-600">{{ $message }}</p>@enderror
        </div>

        <div class="grid gap-2">
            <label for="level">Cấp độ</label>
            <select id="level" name="level" class="w-full rounded border bg-white p-2 text-zinc-900">
                <option value="">Chưa chọn</option>
                @foreach (['beginner' => 'Cơ bản', 'intermediate' => 'Trung cấp', 'advanced' => 'Nâng cao'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('level', $course->level) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('level')<p class="text-red-600">{{ $message }}</p>@enderror
        </div>

        @foreach (['short_description' => 'Mô tả ngắn', 'description' => 'Mô tả chi tiết', 'objectives' => 'Mục tiêu', 'prerequisites' => 'Yêu cầu đầu vào'] as $field => $label)
            <div class="grid gap-2">
                <label for="{{ $field }}">{{ $label }}</label>
                <textarea id="{{ $field }}" name="{{ $field }}" rows="4"
                          class="w-full rounded border bg-transparent p-2"
                          aria-describedby="{{ $field }}-error">{{ old($field, $course->{$field}) }}</textarea>
                @error($field)<p id="{{ $field }}-error" class="text-red-600">{{ $message }}</p>@enderror
            </div>
        @endforeach

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <label for="price">Giá gốc VND (bắt buộc, 0 = miễn phí)</label>
                <input id="price" name="price" type="text" inputmode="numeric" required
                       pattern="0|[1-9][0-9]{0,16}" maxlength="17"
                       class="w-full rounded border bg-transparent p-2"
                       value="{{ old('price', $course->exists ? explode('.', $course->price)[0] : '0') }}">
                @error('price')<p class="text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-2">
                <label for="sale_price">Giá sale VND (để trống nếu không giảm)</label>
                <input id="sale_price" name="sale_price" type="text" inputmode="numeric"
                       pattern="[1-9][0-9]{0,16}" maxlength="17"
                       class="w-full rounded border bg-transparent p-2"
                       value="{{ old('sale_price', $course->sale_price === null ? '' : explode('.', $course->sale_price)[0]) }}">
                @error('sale_price')<p class="text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="grid gap-2">
            <label for="thumbnail">Thumbnail</label>
            <p id="thumbnail-help">JPEG/PNG/WebP, tối đa {{ config('course-basic.thumbnail_max_kb') }} KiB. Không chọn file mới thì giữ ảnh hiện tại.</p>
            @if ($course->exists && $course->thumbnail)
                <img src="{{ route('instructor.courses.thumbnail', $course) }}" alt="Thumbnail hiện tại của bản nháp"
                     class="max-h-56 max-w-full rounded object-contain">
            @endif
            <input id="thumbnail" name="thumbnail" type="file" accept="image/jpeg,image/png,image/webp"
                   class="w-full rounded border p-2" aria-describedby="thumbnail-help thumbnail-error">
            @error('thumbnail')<p id="thumbnail-error" class="text-red-600">{{ $message }}</p>@enderror
        </div>

        <button type="submit" @disabled($categories->isEmpty())
                class="rounded bg-zinc-900 px-4 py-3 font-semibold text-white disabled:opacity-50 dark:bg-white dark:text-zinc-900">
            Lưu bản nháp
        </button>
        @if ($course->exists)
            <a class="underline" href="{{ route('instructor.courses.create') }}">Tạo khóa học khác</a>
        @endif
    </form>
</main>
</body>
</html>
```

**Giải thích:**

- Dùng một template vì các field giống nhau; không layout Course có sidebar mới. Dùng Vite hiện hữu; không gọi component app-logo có thể phụ thuộc route khác chưa có.
- Money type text/inputmode numeric giữ 17 chữ số, tránh browser/JS làm tròn Number. `explode` chỉ bỏ phần `.00` để hiển thị giá đã được DB CHECK đảm bảo nguyên đồng, không làm phép tính tiền.
- Hidden version dùng old để không “nâng token” của nội dung cũ sau validation fail; stale phải tải lại/đối chiếu. Khi gặp409, copy nội dung cần giữ sang nơi tạm trước reload.
- File input không thể tự repopulate sau lỗi; thông báo yêu cầu chọn lại. Chọn ảnh mới và bấm save là replacement; không chọn giữ ảnh, không có xóa ảnh ngoài scope.
- Plain text objectives có thể mỗi dòng một mục; DB vẫn TEXT, không encode JSON. Blade escape cả title/textarea/category name để chống XSS.
- Toàn bộ lỗi có summary và lỗi gần field; label/for cho keyboard/screen reader. Category có ID phụ trợ để phân biệt tên trùng; chưa dựng tree browser.

**Thao tác của tôi:** chạy mkdir/touch và mở file theo lệnh ở đầu bước, chép template, chạy build sau khi đã có dependencies hiện tại. Không chạy npm install để tự thêm package.

**Lệnh cần chạy:**

```bash
docker compose exec -T app npm run build
```

**Kết quả mong đợi:** asset Vite build xong; sau khi Auth và gate sẵn sàng, form responsive, không có nút submit review/publish.

**Lỗi thường gặp:** Vite manifest thiếu → build/dev; ảnh404 → kiểm prefix/disk/file và policy, không storage:link để chữa private; 413 do Nginx/PHP xảy ra trước Request. Không tăng body limit Docker trong bài này, ghi dependency vận hành cần giải quyết.

**Checklist:** [ ] multipart; [ ] CSRF/PUT; [ ] title/category/price; [ ] optional text/level; [ ] tiền không Number; [ ] không raw HTML.

### Bước 10 — Viết Pest tests trên database riêng

**Mục tiêu:** chứng minh hành vi của phương án đã chọn, kể cả lỗi; không chỉ test status HTTP.

**Kiến thức cần hiểu:** `DatabaseTransactions` rollback dữ liệu test, không migrate/truncate. Factory bypass mass-assignment để dựng fixture, không phải cách nhận input production. `Storage::fake` cô lập file; Mockery chỉ dùng mô phỏng biên I/O lỗi.

**File cần tạo hoặc chỉnh sửa:** mới `tests/Feature/CourseBasicTest.php`.

**Điều kiện trước test:** database **learnova_test đã được provision schema** và không chứa dữ liệu cần giữ. Nếu chưa có, dừng ở đây, phối hợp người quản trị môi trường test; bài này không cung cấp lệnh tạo/migrate/reset DB. Không đổi DB_DATABASE thành database đang dùng để “test nhanh”. `DB_URL` hoặc config cache có thể override kết nối, phải kiểm database thực tế trước factory chạy.

**Lệnh tạo khung và mở file — chạy trước khi chép code:**

```bash
docker compose exec -T app php artisan make:test --pest CourseBasicTest --no-interaction
nvim tests/Feature/CourseBasicTest.php
```

**Code — toàn bộ file, tests cho phương án O02–O05:**

```php
<?php

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    expect(app()->environment())->toBe('testing');
    expect(DB::connection()->getDatabaseName())->toBe('learnova_test');
    config(['course-basic.enabled' => true, 'course-basic.thumbnail_disk' => 'local', 'course-basic.thumbnail_max_kb' => 512]);
    $this->withoutVite();
});

/** @return array{title: string, category_id: string, price: string} */
function courseBasicPayload(Category $category): array
{
    return ['title' => 'Laravel thực hành', 'category_id' => (string) $category->id, 'price' => '499000'];
}

test('feature remains unavailable until enabled', function (): void {
    config(['course-basic.enabled' => false]);

    $this->get(route('instructor.courses.create'))->assertServiceUnavailable();
});

test('guest cannot create or open a course form', function (): void {
    $this->get(route('instructor.courses.create'))->assertUnauthorized();
    $this->post(route('instructor.courses.store'), [])->assertUnauthorized();
});

test('student admin and locked instructor cannot create courses', function (string $role, string $status): void {
    $user = User::factory()->create(['role' => $role, 'status' => $status]);
    $count = Course::count();

    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [])->assertForbidden();

    expect(Course::count())->toBe($count);
})->with([
    'student' => ['student', 'active'],
    'admin' => ['admin', 'active'],
    'locked instructor' => ['instructor', 'locked'],
]);

test('active instructor creates a draft and price audit without a revision', function (): void {
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    $response = $this->actingAs($user, 'web')->post(route('instructor.courses.store'), courseBasicPayload($category));

    $course = $user->taughtCourses()->sole();
    $response->assertRedirect(route('instructor.courses.edit', $course))->assertSessionHas('status', 'Đã lưu bản nháp.');
    expect($course->status)->toBe('draft');
    expect($course->price)->toBe('499000.00');
    expect($course->currency)->toBe('VND');
    expect($course->content_version)->toBe(1);
    expect($course->category_id)->toBe($category->id);
    expect($course->published_revision_id)->toBeNull();
    expect($course->revisions()->count())->toBe(0);
    expect($course->submissions()->count())->toBe(0);
    $audit = $course->auditLogs()->sole();
    expect($audit->actor_id)->toBe($user->id);
    expect($audit->action)->toBe('course.price_initialized');
    expect($audit->after_data)->toBe(['price' => '499000.00', 'sale_price' => null, 'currency' => 'VND']);
});

test('minimal free draft accepts empty optional content', function (): void {
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [
        ...courseBasicPayload($category), 'price' => '0', 'sale_price' => '', 'objectives' => '',
    ])->assertSessionHasNoErrors();

    $course = $user->taughtCourses()->sole();
    expect($course->price)->toBe('0.00');
    expect($course->sale_price)->toBeNull();
    expect($course->objectives)->toBeNull();
    expect($course->thumbnail)->toBeNull();
});

test('schema maximum VND amount is stored without rounding', function (): void {
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [
        ...courseBasicPayload($category), 'price' => '99999999999999999', 'sale_price' => '99999999999999998',
    ])->assertSessionHasNoErrors();

    $course = $user->taughtCourses()->sole();
    expect($course->price)->toBe('99999999999999999.00');
    expect($course->sale_price)->toBe('99999999999999998.00');
});

test('invalid course data is rejected without a new course', function (string $field, mixed $value): void {
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();
    $count = Course::count();
    $auditCount = AuditLog::count();

    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [
        ...courseBasicPayload($category), $field => $value,
    ])->assertSessionHasErrors($field);

    expect(Course::count())->toBe($count);
    expect(AuditLog::count())->toBe($auditCount);
})->with([
    'empty title' => ['title', ''],
    'long title' => ['title', str_repeat('a', 256)],
    'array title' => ['title', ['not text']],
    'missing category' => ['category_id', ''],
    'category does not exist' => ['category_id', '0'],
    'array description' => ['description', ['not text']],
    'TEXT byte overflow' => ['objectives', str_repeat('á', 32768)],
    'wrong level' => ['level', 'expert'],
    'negative price' => ['price', '-1'],
    'fractional price' => ['price', '1.5'],
    'scientific price' => ['price', '1e3'],
    'formatted price' => ['price', '499,000'],
    'leading zero price' => ['price', '01'],
    'schema overflow' => ['price', '100000000000000000'],
    'numeric instead of string' => ['price', 499000],
    'zero sale' => ['sale_price', '0'],
    'fractional sale' => ['sale_price', '1.1'],
    'equal sale' => ['sale_price', '499000'],
    'sale above price' => ['sale_price', '500000'],
]);

test('free course cannot have a sale price', function (): void {
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [
        ...courseBasicPayload($category), 'price' => '0', 'sale_price' => '1',
    ])->assertSessionHasErrors(['sale_price' => 'Giá sale phải lớn hơn 0 và nhỏ hơn giá gốc.']);

    expect($user->taughtCourses()->count())->toBe(0);
});

test('required draft fields have clear messages', function (): void {
    $user = User::factory()->instructor()->create();

    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [])
        ->assertSessionHasErrors([
            'title' => 'Vui lòng nhập tiêu đề khóa học.',
            'category_id' => 'Vui lòng chọn danh mục.',
            'price' => 'Vui lòng nhập giá VND.',
        ]);
});

test('create refuses server controlled fields even when null', function (string $field): void {
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [
        ...courseBasicPayload($category), $field => null,
    ])->assertSessionHasErrors($field);

    expect($user->taughtCourses()->count())->toBe(0);
})->with(['owner_id', 'instructor_id', 'status', 'published_revision_id', 'currency', 'slug', 'blocked_at', 'deleted_at', 'content_version']);

test('update refuses injected sensitive fields and preserves ownership', function (string $field): void {
    $course = Course::factory()->create()->refresh();
    $before = $course->getAttributes();

    $this->actingAs($course->instructor, 'web')->put(route('instructor.courses.update', $course), [
        ...courseBasicPayload($course->category), 'content_version' => '1', $field => '1',
    ])->assertSessionHasErrors($field);

    expect($course->fresh()->getAttributes())->toBe($before);
})->with(['owner_id', 'instructor_id', 'status', 'published_revision_id', 'currency', 'slug', 'blocked_by', 'deleted_at']);

test('unknown input is excluded from successful persistence', function (): void {
    $course = Course::factory()->create()->refresh();
    $slug = $course->slug;

    $this->actingAs($course->instructor, 'web')->put(route('instructor.courses.update', $course), [
        ...courseBasicPayload($course->category), 'content_version' => '1', 'is_admin' => true,
    ])->assertSessionHasNoErrors();

    expect($course->fresh()->slug)->toBe($slug);
    expect($course->fresh()->status)->toBe('draft');
    expect($course->instructor->fresh()->role)->toBe('instructor');
});

test('another instructor cannot edit update or read thumbnail', function (): void {
    $course = Course::factory()->create()->refresh();
    $other = User::factory()->instructor()->create();
    $before = $course->getAttributes();
    $this->actingAs($other, 'web');

    $this->get(route('instructor.courses.edit', $course))->assertNotFound();
    $this->put(route('instructor.courses.update', $course), [
        ...courseBasicPayload($course->category), 'content_version' => '1',
    ])->assertNotFound();
    $this->get(route('instructor.courses.thumbnail', $course))->assertNotFound();

    expect($course->fresh()->getAttributes())->toBe($before);
});

test('policy rejects courses outside the proposed initial draft rollout', function (string $state): void {
    $course = Course::factory()->create()->refresh();
    if ($state === 'blocked') {
        $course->blocked_at = now();
        $course->blocked_by = User::factory()->admin()->create()->id;
        $course->block_reason = 'Kiểm tra policy';
    } elseif ($state === 'unpublished') {
        $course->status = 'unpublished';
    } else {
        $revision = CourseRevision::factory()->for($course)->create();
        if ($state === 'published') {
            $course->published_revision_id = $revision->id;
            $course->status = 'published';
        }
    }
    $course->saveOrFail();

    expect(Gate::forUser($course->instructor)->denies('update', $course))->toBeTrue();
    $this->actingAs($course->instructor, 'web')->put(route('instructor.courses.update', $course), [
        ...courseBasicPayload($course->category), 'content_version' => '1',
    ])->assertForbidden();
})->with(['blocked', 'unpublished', 'published', 'has revision']);

test('soft deleted courses are not available through binding', function (): void {
    $course = Course::factory()->create()->refresh();
    $user = $course->instructor;
    $course->delete();

    $this->actingAs($user, 'web')->get(route('instructor.courses.edit', $course))->assertNotFound();
});

test('owner updates text category level and price with an atomic audit', function (): void {
    $course = Course::factory()->create()->refresh();
    $category = Category::factory()->create();
    $slug = $course->slug;

    $this->actingAs($course->instructor, 'web')->put(route('instructor.courses.update', $course), [
        ...courseBasicPayload($category), 'title' => 'Khóa cập nhật', 'content_version' => '1',
        'price' => '600000', 'sale_price' => '400000', 'level' => 'advanced',
        'description' => "Dòng một\nDòng hai", 'objectives' => "Hiểu PHP\nViết Laravel", 'prerequisites' => 'PHP cơ bản',
    ])->assertRedirect(route('instructor.courses.edit', $course));

    $saved = $course->fresh();
    expect($saved->title)->toBe('Khóa cập nhật');
    expect($saved->category_id)->toBe($category->id);
    expect($saved->description)->toBe("Dòng một\nDòng hai");
    expect($saved->objectives)->toBe("Hiểu PHP\nViết Laravel");
    expect($saved->prerequisites)->toBe('PHP cơ bản');
    expect($saved->level)->toBe('advanced');
    expect($saved->slug)->toBe($slug);
    expect($saved->content_version)->toBe(2);
    expect($saved->effective_price)->toBe('400000.00');
    $audit = $saved->auditLogs()->sole();
    expect($audit->before_data['price'])->toBe('499000.00');
    expect($audit->after_data['price'])->toBe('600000.00');
    expect($audit->actor_id)->toBe($course->instructor_id);
});

test('missing version token cannot update a draft', function (): void {
    $course = Course::factory()->create()->refresh();
    $before = $course->getAttributes();

    $this->actingAs($course->instructor, 'web')->put(route('instructor.courses.update', $course),
        courseBasicPayload($course->category)
    )->assertSessionHasErrors('content_version');

    expect($course->fresh()->getAttributes())->toBe($before);
});

test('service rechecks the actor after the account is locked', function (): void {
    $actor = User::factory()->instructor()->create();
    $category = Category::factory()->create();
    User::whereKey($actor->id)->update(['status' => 'locked']);

    try {
        app(\App\Services\CourseBasicService::class)->save($actor, courseBasicPayload($category), null);
        $this->fail('Expected authorization to reject the locked actor.');
    } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
        expect($exception->getMessage())->not->toBeEmpty();
    }

    expect($actor->taughtCourses()->count())->toBe(0);
});

test('stale form cannot overwrite a newer draft', function (): void {
    $course = Course::factory()->create(['content_version' => 2])->refresh();
    $before = $course->getAttributes();

    $this->actingAs($course->instructor, 'web')->put(route('instructor.courses.update', $course), [
        ...courseBasicPayload($course->category), 'content_version' => '1',
    ])->assertConflict();

    expect($course->fresh()->getAttributes())->toBe($before);
});

test('course form escapes stored user content', function (): void {
    $text = '<script>alert(1)</script>';
    $course = Course::factory()->create(['title' => $text, 'description' => $text])->refresh();

    $this->actingAs($course->instructor, 'web')->get(route('instructor.courses.edit', $course))
        ->assertOk()->assertSee(e($text), false)->assertDontSee($text, false);
});

test('valid thumbnail is private and available to its owner', function (): void {
    Storage::fake('local');
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();

    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [
        ...courseBasicPayload($category), 'thumbnail' => UploadedFile::fake()->image('cover.png'),
    ])->assertSessionHasNoErrors();

    $course = $user->taughtCourses()->sole();
    Storage::disk('local')->assertExists($course->thumbnail);
    expect($course->thumbnail)->toStartWith('course-thumbnails/'.$user->id.'/');
    $this->get(route('instructor.courses.thumbnail', $course))->assertOk()
        ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('invalid or oversized thumbnails never reach storage', function (string $kind): void {
    Storage::fake('local');
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();
    $file = match ($kind) {
        'oversized' => UploadedFile::fake()->image('large.png')->size(513),
        'svg' => UploadedFile::fake()->createWithContent('cover.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
        'fake png' => UploadedFile::fake()->createWithContent('cover.png', '<?php echo "not an image";'),
    };

    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [
        ...courseBasicPayload($category), 'thumbnail' => $file,
    ])->assertSessionHasErrors('thumbnail');

    expect($user->taughtCourses()->count())->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with(['oversized', 'svg', 'fake png']);

test('replacing a thumbnail changes its key and retains the old committed file', function (): void {
    Storage::fake('local');
    $course = Course::factory()->create()->refresh();
    $old = Storage::disk('local')->putFile('course-thumbnails/'.$course->instructor_id, UploadedFile::fake()->image('old.png'));
    $course->thumbnail = $old;
    $course->saveOrFail();

    $this->actingAs($course->instructor, 'web')->put(route('instructor.courses.update', $course), [
        ...courseBasicPayload($course->category), 'content_version' => '1',
        'thumbnail' => UploadedFile::fake()->image('new.png'),
    ])->assertSessionHasNoErrors();

    $new = $course->fresh()->thumbnail;
    expect($new)->not->toBe($old);
    Storage::disk('local')->assertExists([$old, $new]);
});

test('saving without a new file keeps the previous thumbnail', function (): void {
    Storage::fake('local');
    $course = Course::factory()->create()->refresh();
    $old = Storage::disk('local')->putFile('course-thumbnails/'.$course->instructor_id, UploadedFile::fake()->image('old.png'));
    $course->thumbnail = $old;
    $course->saveOrFail();

    $this->actingAs($course->instructor, 'web')->put(route('instructor.courses.update', $course), [
        ...courseBasicPayload($course->category), 'content_version' => '1',
    ])->assertSessionHasNoErrors();

    expect($course->fresh()->thumbnail)->toBe($old);
    Storage::disk('local')->assertExists($old);
});

test('storage failure leaves course unchanged', function (bool $throws): void {
    $course = Course::factory()->create()->refresh();
    $before = $course->getAttributes();
    $adapter = Mockery::mock(FilesystemAdapter::class);
    $expectation = $adapter->shouldReceive('putFile')->once();
    if ($throws) {
        $expectation->andThrow(new RuntimeException('Injected storage failure'));
    } else {
        $expectation->andReturn(false);
    }
    Storage::shouldReceive('disk')->with('local')->once()->andReturn($adapter);

    $this->actingAs($course->instructor, 'web')->put(route('instructor.courses.update', $course), [
        ...courseBasicPayload($course->category), 'content_version' => '1',
        'thumbnail' => UploadedFile::fake()->image('cover.png'),
    ])->assertStatus(500);

    expect($course->fresh()->getAttributes())->toBe($before);
    expect($course->auditLogs()->count())->toBe(0);
})->with(['returns false' => [false], 'throws exception' => [true]]);

test('audit database failure rolls back price and removes only the new unreferenced upload', function (): void {
    Storage::fake('local');
    $user = User::factory()->instructor()->create();
    $category = Category::factory()->create();
    $this->actingAs($user, 'web')->post(route('instructor.courses.store'), [
        ...courseBasicPayload($category), 'thumbnail' => UploadedFile::fake()->image('old.png'),
    ])->assertSessionHasNoErrors();
    $course = $user->taughtCourses()->sole();
    $before = $course->getAttributes();
    $key = $course->auditLogs()->sole()->idempotency_key;
    Event::listen('eloquent.creating: '.AuditLog::class, function (AuditLog $audit) use ($key): void {
        $audit->idempotency_key = $key;
    });

    try {
        $this->put(route('instructor.courses.update', $course), [
            ...courseBasicPayload($category), 'price' => '600000', 'content_version' => '1',
            'thumbnail' => UploadedFile::fake()->image('new.png'),
        ])->assertStatus(500);
    } finally {
        Event::forget('eloquent.creating: '.AuditLog::class);
    }

    expect($course->fresh()->getAttributes())->toBe($before);
    expect($course->auditLogs()->count())->toBe(1);
    Storage::disk('local')->assertExists($course->thumbnail);
    expect(Storage::disk('local')->allFiles())->toBe([$course->thumbnail]);
});
```

**Giải thích:** tests dùng các Factory đã tồn tại, không cần viết Factory/Seeder mới. `beforeEach` chỉ config/guard DB; fixtures tạo trong mỗi test. `withoutVite` chỉ tránh phụ thuộc build khi test response, không chứng minh frontend build đúng. HTTP tests vẫn qua middleware và policy, không `withoutMiddleware`.

Ở test cuối, listener đặt audit idempotency_key thành key đã tồn tại để MySQL thực sự từ chối unique; đây là fault injection trong test, không mock query builder và không code production. Course đã UPDATE nhưng audit INSERT fail phải rollback cả transaction. `finally` gỡ listener; test hiện tại không có listener AuditLog production nào cần giữ. Nếu sau này có observer/listener audit, cần thay cách injection để không gỡ listener ứng dụng.

Hai nhánh storage false/throw kiểm disk hiện tại throw=false và lỗi driver bất ngờ. `Storage::fake` ở các test khác chứng minh file tồn tại/không tồn tại thật trong fake disk. Test replacement **kỳ vọng giữ ảnh cũ** theo A07/O05; không đảo assertion thành assertMissing để chiều theo giải pháp xóa thiếu chính sách.

**Mục đích, kết quả mong đợi và cách chạy từng test:** dùng tên trong cột Filter bên dưới; các dataset chạy tất cả trường hợp cùng tên, mỗi case độc lập. Lệnh mẫu đầy đủ đặt sau bảng.

| Filter (đoạn tên test) | Chứng minh / kết quả mong đợi |
|---|---|
| feature remains | config chưa bật →503 |
| guest cannot | chưa session →401 GET/POST |
| student admin and locked | role/status sai →403, count Course giữ nguyên |
| active instructor creates | draft owner đúng, version1, VND, audit, không revision/submission |
| minimal free | optional rỗng→NULL, price0, saleNULL |
| schema maximum | không làm tròn số 17 chữ số |
| invalid course data | từng validation fail, không Course/audit mới |
| free course cannot | free+sale dương bị từ chối đúng thông báo |
| required draft fields | thông báo thiếu title/category/price rõ ràng |
| create refuses | sensitive field present-null vẫn bị chặn |
| update refuses | sensitive field injected không thay bất kỳ thuộc tính cũ |
| unknown input | extra key không thuộc safe không lưu vào Course/User |
| another instructor | GET/PUT/ảnh của người khác404, DB giữ nguyên |
| policy rejects | draft blocked, unpublished, published, draft có revision đều bị cấm trong O03 |
| soft deleted | soft-delete không route-bind được |
| owner updates | nội dung Unicode/category/level/giá lưu đúng, audit before/after, slug giữ |
| missing version |thiếu token không ghi Course |
| service rechecks |actor cũ còn active trong bộ nhớ nhưng DB đã locked vẫn bị chặn; đây là kiểm re-read, không phải test hai kết nối đồng thời |
| stale form |409 và không overwrite |
| course form escapes | HTML độc hại chỉ là text escaped |
| valid thumbnail | ảnh vào private disk, owner xem đúng MIME/nosniff |
| invalid or oversized | SVG/ảnh giả/>512KiB bị chặn trước storage |
| replacing a thumbnail | key đổi, old và new còn tồn tại |
| saving without | không upload giữ key/file cũ |
| storage failure | cả false/exception →500, DB/audit không đổi |
| audit database failure | unique fail →rollback Course/price/version, xóa đúng file mới |

**Thao tác của tôi:** kiểm DB riêng, tạo test bằng Artisan, chép code. Sau B1–B9 hoàn tất mới chạy integration tests. Không chạy toàn suite mặc định vì một số test cũ dùng LazilyRefreshDatabase có thể migrate/reset database test.

**Lệnh cần chạy:**

```bash
docker compose exec -T app php -l tests/Feature/CourseBasicTest.php
docker compose exec -T -e DB_HOST=db -e DB_PORT=3306 app php artisan test --compact tests/Feature/CourseBasicTest.php --filter='active instructor creates'
docker compose exec -T -e DB_HOST=db -e DB_PORT=3306 app php artisan test --compact tests/Feature/CourseBasicTest.php
```

Để chạy một test, thêm `--filter='audit database failure'` (hoặc filter từ bảng) vào lệnh cuối. Sau mỗi chỉnh test phải chạy lại test đó. Không truyền password trên command line; dùng biến môi trường hiện có của môi trường test. Nếu `DB_URL` override, dừng và sửa cấu hình test có kiểm soát trước, không bypass assert database name.

**Kết quả mong đợi:** mọi case pass trên MySQL test đã có schema; dữ liệu fixture rollback sau test. Đây là kỳ vọng, chưa có log test pass trong tài liệu này.

**Lỗi thường gặp:**

- `Unknown database learnova_test`/`table not found`: môi trường test chưa provision; không đổi sang DB thật.
- `could not find driver`: container thiếu driver hoặc chạy nhầm host; kiểm `php -m`, không tự cài dependency.
- `imagecreate` thiếu: test fake image cần GD; Dockerfile có cài gd, runtime phải xác minh.
- Transaction test không tự tạo schema; đừng đổi sang RefreshDatabase để chữa thiếu schema trong DB chưa rõ.
- 403 khi expected200: role/status/policy O03; demo course có revision nên bị chặn theo phương án này. Tạo fixture mới bằng factory trong test, không sửa dữ liệu demo bằng SQL.
- 500 không mặc định do Service: xem log mới, tìm lỗi guard/config/schema trước. Không trả exception stacktrace cho người dùng production.

**Checklist:** [ ] DB testing/learnova_test; [ ] không migrate/reset; [ ] đủ happy/failure cases; [ ] kết quả pass thật mới đánh dấu; [ ] không coi test fake storage là kiểm S3/Nginx.

### Bước 11 — Format, kiểm tra browser, MySQL và Tinker

**Mục tiêu:** xác minh end-to-end sau khi các quyết định đã được duyệt và Auth đã sẵn sàng.

**Kiến thức cần hiểu:** test HTTP trong PHP không chạy Nginx/browser/CSRF thực; test fake disk không chứng minh permission volume. Tinker chỉ là công cụ quan sát ở đây.

**File cần tạo hoặc chỉnh sửa:** không file mới; xem các file đã tự triển khai. `config/course-basic.php` chỉ đổi enabled=true sau chốt OPEN. Không sửa Docker/database trong bước này.

**Code:** các lệnh PHP/Tinker/SQL bên dưới là **truy vấn minh họa chỉ đọc**, không code cần thêm vào ứng dụng.

**Thao tác của tôi:**

1. Khi hoàn thành code PHP, chạy formatter của dự án và chạy lại test hẹp. Không chạy formatter trước khi bạn tự triển khai vì lúc đó chưa có PHP mới.
2. Xác nhận Auth có session Instructor active thật, không user khác nhập role từ form. Nếu chưa có login, dừng browser tại401, ghi dependency; không tạo route bypass login.
3. Bật feature sau quyết định, clear config cache, build assets nếu cần. Xác minh URL qua Boost `get-absolute-url` khi công cụ có sẵn; phiên khảo sát không có nên tài liệu chỉ ghi **path tương đối**, không khẳng định absolute URL.
4. Mở `/instructor/courses/create` trên origin đang phục vụ ứng dụng. Chọn Category hiện có, title “Laravel cơ bản”, price `499000`, sale trống. Lưu → chuyển `/instructor/courses/{id}/edit`, thông báo draft.
5. Bỏ trống mô tả/mục tiêu/ảnh vẫn lưu theo O02 đã chốt; kiểm status=draft, public pointer NULL, không revision/submission.
6. Thêm mô tả nhiều dòng, mục tiêu, requirements, level, đổi category, sale`399000`; lưu lại. Giá effective đọc399000.00, audit chứa trước/sau. Không đổi order nào.
7. Upload ảnh PNG/JPEG/WebP nhỏ hơn giới hạn đã duyệt; ảnh hiện. Kiểm Network: ảnh lấy qua `/instructor/courses/{id}/thumbnail`, không `/storage/...` và không link S3 public.
8. Chọn ảnh khác, lưu. Key DB đổi; ảnh cũ vẫn ở private disk theo retention. Không chọn file mới rồi sửa title: key giữ nguyên.
9. Nhập sale>=price, price âm/thập phân, level giả/Category giả bằng devtools: errors, DB không đổi; sửa lại và chọn lại ảnh nếu form trước có lỗi file.
10. Mở hai tab edit cùng version; lưu tab1 rồi tab2 →409. Sao lưu nội dung tab2, tải lại và nhập lại có chủ ý; không tự cập nhật hidden version để bypass xung đột.
11. Đăng nhập Instructor khác ở browser profile khác: edit/thumbnail Course trên →404. Student/Admin →403. Guest →401. Account locked phải bị403 ở request tiếp theo; đổi trạng thái account bằng chức năng Admin được duyệt ở phân hệ khác, không sửa DB qua bài này.
12. Kiểm keyboard labels/focus, màn hình hẹp, lỗi summary, ảnh không vượt khung, HTML nhập hiển thị text. Không dùng rich HTML như nội dung thực thi.

**Lệnh cần chạy:**

```bash
docker compose exec -T app vendor/bin/pint --dirty --format agent
docker compose exec -T app php artisan route:list --name=instructor.courses
docker compose exec -T -e DB_HOST=db -e DB_PORT=3306 app php artisan test --compact tests/Feature/CourseBasicTest.php
docker compose exec -T app php -r 'echo "upload_max_filesize=".ini_get("upload_max_filesize").PHP_EOL; echo "post_max_size=".ini_get("post_max_size").PHP_EOL;'
docker compose exec -T app php -m
```

CLI php.ini có thể khác FPM; đối chiếu cấu hình runtime FPM/Nginx trước kết luận upload limit. Nginx config hiện tại chưa khai báo client_max_body_size; không khẳng định đã hỗ trợ 2MB/10MB. Tổng multipart phải nhỏ hơn giới hạn request thấp nhất, không chỉ mỗi file. Nếu cần đổi hạ tầng, đó là dependency riêng cần thực hiện sau, không có lệnh sửa Docker trong hướng dẫn này.

Disk local hiện tại là `storage/app/private`. Volume `.:/var/www` giữ file khi container app restart và cùng source host; app PHP-FPM phải có quyền ghi storage/bootstrap cache. Không `chmod 777`. Không chạy `storage:link`: symlink đó chỉ dành disk public, không giải quyết quyền đọc private. Không đổi default disk/S3 credential để thử thumbnail. Nếu storage runtime khác file config khảo sát, xác minh trước và cập nhật quyết định O04; cột thumbnail không lưu disk nên đổi disk sau khi có dữ liệu cần kế hoạch chuyển tham chiếu/file.

#### Tinker chỉ đọc

Dùng container có DB_HOST=db/DB_PORT=3306:

```bash
docker compose exec -e DB_HOST=db -e DB_PORT=3306 app php artisan tinker
```

Gõ các dòng sau trong Tinker. Đây là đọc dữ liệu để kiểm tra; không create/save/delete/factory trong Tinker:

```php
$course = \App\Models\Course::query()->with(['category', 'instructor'])->latest('id')->first();
$course?->only(['id', 'title', 'instructor_id', 'category_id', 'status', 'price', 'sale_price', 'currency', 'content_version', 'published_revision_id', 'thumbnail']);
$course?->category?->only(['id', 'name', 'parent_id']);
$course?->instructor?->only(['id', 'role', 'status']);
$course?->effective_price;
$course?->revisions()->count();
$course?->submissions()->count();
$course?->auditLogs()->orderByDesc('id')->first()?->only(['action', 'actor_id', 'before_data', 'after_data', 'occurred_at']);
\App\Models\Category::query()->orderBy('name')->get(['id', 'parent_id', 'name']);
```

`latest` chỉ là cách tìm nhanh bản vừa tạo; đối chiếu ID redirect, nếu có nhiều người thao tác hãy dùng `find(ID_thực_tế)` bằng số bạn vừa quan sát. Không dump cả User vì có dữ liệu riêng tư. `only` trên model audit lấy được hidden fields trong nội bộ; hidden chỉ ảnh hưởng serialization mặc định, không quyền truy cập.

Ví dụ quan hệ Eloquent chỉ đọc để hiểu Category:

```php
$category = \App\Models\Category::query()->first();
$category?->courses()->where('status', 'draft')->limit(5)->get(['id', 'title', 'category_id']);
```

Đây là query chẩn đoán, không route catalog public. Catalog tương lai phải lấy metadata từ approved revision, không SELECT draft theo status rồi hiển thị title của courses.

#### MySQL / DBeaver chỉ đọc

DBeaver chạy host kết nối cổng **3308**, container app kết nối **db:3306**. Dùng credential môi trường đã cấp, không copy password vào tài liệu hoặc commit. Chọn đúng database ứng dụng để xem dữ liệu thao tác browser; chọn `learnova_test` khi kiểm test. Không nhấn save/edit row.

```sql
SELECT DATABASE();
SELECT id, instructor_id, category_id, title, status, price, sale_price,
       currency, content_version, thumbnail, published_revision_id
FROM courses
ORDER BY id DESC
LIMIT 10;

SELECT c.id, c.title, cat.name AS category_name
FROM courses AS c
JOIN categories AS cat ON cat.id = c.category_id
ORDER BY c.id DESC
LIMIT 10;

SELECT id, actor_id, course_id, action, before_data, after_data, occurred_at
FROM audit_logs
WHERE action IN ('course.price_initialized', 'course.price_updated')
ORDER BY id DESC
LIMIT 10;
```

**Kết quả mong đợi:** DB decimal có `.00` nhưng đúng nguyên đồng; objectives/prerequisites là text; thumbnail là key string; status không approved/pending; audit đồng bộ.

**Lỗi thường gặp:**

| Triệu chứng | Kiểm tra / xử lý |
|---|---|
|503|feature gate chưa bật hoặc cache cũ; không bật trước quyết định|
|401|chưa có session web; Auth dependency, không lỗi Service|
|403|role/status hoặc policy rollout; không bỏ policy|
|404 ảnh|key demo/legacy khác prefix, file thiếu, course không thuộc mình; kiểm private route|
|409|form cũ; tải lại và đối chiếu, không tự sửa version|
|419|session/CSRF/cookie/origin, form phải có @csrf; không exempt CSRF|
|413|Nginx/PHP body limit; validation Laravel chưa chạy|
|422 hoặc lỗi session|input không đúng rules; money phải string nguyên đồng|
|500 khi lưu|DB/schema/disk/audit lỗi; đọc log mới; không có success flash|
|SQL host db không resolve|đang chạy host; chuyển Artisan vào app container|
|DB giá có .00|đúng decimal:2, không ép float để loại dấu chấm|

**Checklist:** [ ] Auth thật; [ ] OPEN được chốt; [ ] browser/storage/DB đối chiếu; [ ] không public draft; [ ] test hẹp pass sau Pint; [ ] ghi rõ test nào chưa làm.

## 7. Các kiểm tra bổ sung cần nghiệm thu khi tích hợp

Bộ Pest trên kiểm các nhánh chính bằng HTTP/MySQL riêng. Các nội dung sau cần kiểm thêm khi môi trường và phân hệ liên quan sẵn sàng; không ghi “đã pass” chỉ vì có code:

- **Concurrent writer:** hai kết nối thực đồng thời, account khóa hoặc Course bị submit/block giữa validation và lock; xác nhận writer Auth/Submit cùng lock protocol. Test token stale không chứng minh mọi race.
- **CSRF thật:** browser session POST thiếu/sai token phải419; Laravel HTTP test thường bỏ qua CSRF khi testing, không lấy status tests làm bằng chứng CSRF.
- **Storage lỗi cleanup/commit không chắc:** không xóa key có tham chiếu khi DB query lỗi; log đủ để vận hành xử lý file mồ côi. Không chạy thử mất kết nối trên database thật.
- **Container:** quyền ghi PHP-FPM, Nginx body limit, MIME file thực và upload max; fake storage không kiểm volume.
- **Jira.csv:** đối chiếu AC chính thức, không đóng Jira chỉ từ bảng mapping yêu cầu.
- **Auth:** login/session rotation/logout/locked user reload không thuộc bộ code Basic, phải nghiệm thu phân hệ Auth riêng.

Sau test hẹp pass, đề nghị bạn chạy full suite **chỉ trên môi trường test riêng dùng một lần đã được xác nhận an toàn** với `php artisan test --compact` bên trong container. Không chạy full suite này trên database hiện tại cần giữ: một số test có trait refresh/migration. Tài liệu không yêu cầu lệnh reset/migrate/rollback và không coi full suite chưa chạy là pass.

## 8. Checklist nghiệm thu Course Basic

### Nguồn và phạm vi

- [ ] Jira.csv đã đối chiếu hoặc O01 còn được ghi rõ, không giả là đã xác minh.
- [ ] O02/O03/O04/O05/O07 được chủ dự án quyết định trước rollout; không sửa OD đã duyệt.
- [ ] Không tự thêm column/enum/status/category active/giá float/objectives JSON.
- [ ] Không Section/Lesson, submit/review/publish/delete/payment/grant ngoài phạm vi.

### Luồng ứng dụng

- [ ] Instructor active tạo Course owner từ session, draft/VND/version1, slug unique server-side.
- [ ] Draft chưa đủ curriculum vẫn lưu theo quyết định đã chốt.
- [ ] Owner sửa đúng phạm vi trạng thái; người khác404, role/locked403.
- [ ] Sensitive key từ client không đổi owner/status/pointer/currency.
- [ ] Category tồn tại, không tự cấm category cha hoặc yêu cầu active.
- [ ] Tiền exact integer VND, sale đúng quan hệ và audit atomic.
- [ ] TEXT/LONGTEXT và level khớp migration, Unicode không hỏng, output escape.
- [ ] Upload MIME/size đúng quyết định; key private, path do server sinh.
- [ ] Thay ảnh giữ lịch sử; lỗi DB không mất ảnh cũ, file mới bù trừ đúng.
- [ ] Hai tab stale không overwrite; public revision/submission không thay.

### Kiểm thử và vận hành

- [ ] Lint/Pint/test hẹp đã chạy sau khi bạn tự triển khai, giữ log thật.
- [ ] Test DB đúng learnova_test có schema riêng; không migrate/reset DB đang dùng.
- [ ] Browser thực đã kiểm Auth/CSRF/upload/ảnh và MySQL theo ID.
- [ ] Race/storage permission/cleanup limitations được ghi rõ, không lẫn với fake tests.
- [ ] Các dependency chưa xong có owner/đầu việc tiếp theo; chưa đóng task nếu AC bị chặn.

## 9. Cách gửi từng bước để review

Sau mỗi bước, gửi tên bước, nội dung/diff các file bạn tự làm, lệnh đã chạy và output lỗi/pass. Với B0–B5, có thể review cấu trúc/lint trước khi endpoint tồn tại. Sau B6–B9, chạy test có filter phù hợp ở B10. Khi sửa code/test, chạy lại test bị ảnh hưởng. Không gửi `.env`, password, key S3 hoặc cookie session.

Thứ tự dependency: **đối chiếu nguồn/OPEN → Model hiện có → config → session → middleware → policy → request → service → controller → routes → view → tests → browser/DB**. Mỗi file chỉ có một block hoàn chỉnh để tránh các bản code không đồng bộ; các bảng giải thích dẫn về block tương ứng.

## 10. Giới hạn xác minh và bàn giao

Tài liệu cung cấp code hoàn chỉnh cho **phương án có điều kiện**, không chứng nhận triển khai sẵn sàng production. Không thể đồng thời cam kết triển khai end-to-end ngay và tự quyết các OPEN/Auth thiếu. Những chỗ chưa xác minh được đã được giữ rõ để bạn chốt trước khi áp dụng.

Đã khảo sát migration liên quan, 22 Model hiện hữu, routes, Controller/provider, dependencies, storage/auth/testing/Docker, tài liệu nghiệp vụ và phần Course/quan hệ/điểm mở của kế hoạch Model. Không có controller/service/request/policy Course sẵn để tái sử dụng. Đã xác nhận containers đang Up và route ứng dụng chỉ có home. Không có Jira.csv để đọc, không có Boost MCP để inspect live schema hoặc resolve absolute URL.

**Chưa chạy:** Course Basic HTTP/Pest tests, SQL/Tinker DB, migration, build frontend, browser login/upload, runtime PHP-FPM limits/permissions, S3, concurrency. Code chưa nằm trong app nên không thể có kết quả integration pass. Kiểm tra cú pháp Markdown PHP chỉ chứng minh parse được, không chứng minh transaction/authorization/UI chạy đúng.

**Phạm vi ghi file của lần bàn giao này:** chỉ `docs/implementation/course-basic-guide.md`. Không sửa code ứng dụng, Model, Migration, Factory/Seeder, tests, database, composer/package, Docker hoặc cấu hình. Các lệnh tạo/sửa/chạy ở phần hướng dẫn dành cho bạn thực hiện sau; không phải các hành động đã thực thi.


### Bằng chứng kiểm tra tĩnh của bản tài liệu

- 10 khối PHP có `<?php` (gồm Model tham chiếu và file test) đã qua `php -l` bằng stdin: không lỗi cú pháp; không xuất file PHP ra filesystem.
- Template Blade đã được compileString trong bộ nhớ bằng BladeCompiler đang cài, rồi lint PHP qua stdin: không lỗi cú pháp; không render vào ứng dụng hoặc tạo cache view.
- Model Course được trích nguyên văn khớp file hiện tại; các link Markdown nguồn nội bộ đều tồn tại.
- Các kiểm tra này không chạy code lưu Course, không kết nối/ghi database, không chạy Pest hoặc browser. Integration vẫn cần bạn tự triển khai và chạy theo B10–B11.
