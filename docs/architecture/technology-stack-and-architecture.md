# Learnova — Technology Stack & Architecture

**Ngày audit:** 22/11/2026, múi giờ báo cáo Asia/Ho_Chi_Minh.  
**Trạng thái kiến trúc mục tiêu:** APPROVED theo đặc tả chính thức do chủ dự án cung cấp trong phiên làm việc này.  
**Trạng thái triển khai:** một phần; không đồng nghĩa hệ thống đã hoàn thiện hoặc đã nghiệm thu.  
**Phạm vi lần bàn giao:** kiểm tra repository và viết tài liệu này; không triển khai ứng dụng.

## 1. Tổng quan dự án và thứ tự nguồn quyết định

Learnova là nền tảng bán khóa học video quay sẵn. Tài khoản có đúng một role tại một thời điểm: `student`, `instructor` hoặc `admin`. Quyền học được quản lý bằng enrollment/grant, không chỉ dựa vào role hiện tại.

Nguồn nghiệp vụ duy nhất có thẩm quyền là [Learnova MVP — Nghiệp vụ chính thức](../NGHIEP_VU_LEARNOVA_MVP.md), trạng thái APPROVED, hợp nhất ngày 17/11/2026. Đặc tả stack ngày 22/11/2026 bổ sung hướng triển khai kỹ thuật; không thay đổi các OD đã duyệt.

Thứ tự ưu tiên khi thiết kế:

1. Nghiệp vụ đã phê duyệt.
2. Database design và migrations đã duyệt.
3. Technology stack chính thức trong tài liệu này.
4. Quy ước code hiện hữu.
5. Khả năng bảo trì và sự đơn giản.
6. Giải thích rõ và bằng chứng kiểm chứng.

Nếu schema và nghiệp vụ khác nhau, phải ghi chênh lệch để chủ dự án quyết định, không tự sửa schema hoặc suy nghiệp vụ từ code. Diagram, demo seeder và hướng dẫn cũ không được ghi đè nghiệp vụ chính thức.

### 1.1 Cách đọc trạng thái

| Nhãn | Ý nghĩa trong audit |
|---|---|
| `IMPLEMENTED` | Có thành phần được cài/cấu hình và có bằng chứng sử dụng trong source hoặc runtime; phạm vi sử dụng được ghi cụ thể, không mặc định mọi feature đã chạy |
| `INSTALLED BUT NOT USED` | Package/API có sẵn nhưng chưa thấy sử dụng vào chức năng ứng dụng đang đăng ký; có thể còn scaffold mẫu |
| `PLANNED` | Thành phần kiến trúc đã duyệt nhưng phần code nghiệp vụ chưa được xây dựng |
| `MISSING` | Dependency hoặc cấu hình bắt buộc đang vắng mặt tại thời điểm audit |
| `NEEDS VERIFICATION` | Không đủ bằng chứng về runtime, tích hợp, môi trường bên ngoài hoặc kết quả test |

Một hàng có thể mô tả cả trạng thái source và giới hạn runtime. Ví dụ Eloquent Models đã có nhưng không chứng minh checkout đã triển khai; server Up không chứng minh request ứng dụng hoạt động end-to-end.

### 1.2 Phương pháp và giới hạn audit

Đã đọc manifest/lockfile, dependency cài thực tế, cấu hình Laravel, Models, Controller/provider/routes, cấu trúc frontend, migrations/factories/seeders, cấu hình tests, Compose/Dockerfile/Nginx và `.env.example`. Không đọc hoặc in secret từ `.env`; các giá trị mật khẩu mẫu cũng không chép vào báo cáo.

Đã sử dụng `composer show`, kiểm package JSON trong `node_modules`, `php artisan route:list`, `class_exists` qua Composer autoload, `docker compose ps` và các lệnh đọc version runtime. Không gọi database, không chạy migrate/seed/test/build hoặc khởi động lại container. Không xóa cache để kiểm thử vì đó là thay đổi môi trường ngoài mục tiêu audit.

`.ai/rules` không tồn tại trong snapshot hiện tại. Đã áp dụng hướng dẫn Laravel, Tailwind và ponytail liên quan việc phân tích. Boost 2.7.0 có trong dependencies nhưng không có MCP `search-docs`/`database-schema` được expose trong phiên này; không tuyên bố đã kiểm live schema bằng Boost.

## 2. Technology stack chính thức

| Tầng | Công nghệ đã duyệt | Vai trò |
|---|---|---|
| Backend | PHP + Laravel 12 | HTTP lifecycle, nghiệp vụ, persistence, response |
| Kiến trúc | MVC + Service Layer | Tách UI, điều phối request, nghiệp vụ phức tạp và dữ liệu |
| ORM | Eloquent | Model, relationships, casts và truy vấn |
| Authentication | Laravel Fortify | Backend xác thực theo Laravel web session |
| Validation | FormRequest; Livewire validation khi phù hợp | Kiểm input tại đầu vào |
| Authorization | Policy, Gate, Middleware | Kiểm role, ownership, trạng thái và điều kiện nghiệp vụ |
| Routing | Laravel Web Routes | Session/CSRF, không cần REST API hoặc SPA riêng |
| View/UI | Blade + Livewire | Render server-side và tương tác động |
| Styling/components | Tailwind CSS + daisyUI | Responsive layout và component UI |
| Database | MySQL 8.4, InnoDB, utf8mb4 | Dữ liệu quan hệ và constraints |
| Web server | Nginx | Nhận HTTP/HTTPS, static assets, FastCGI/reverse proxy |
| PHP runtime | PHP-FPM | Thực thi Laravel qua FastCGI |
| Hạ tầng | Docker + Docker Compose | Container ứng dụng, web server và database |

Không tự thêm React/Vue/Angular/Next/Inertia/Bootstrap; không đổi MySQL, Nginx hoặc PHP-FPM. Không Repository Pattern khi chưa có lý do kỹ thuật rõ và phê duyệt. Không coi phê duyệt stack là lệnh cài package ngay: mỗi thay đổi dependency phải giải thích mục đích và nhận phép thực hiện.

Fortify và web session không mâu thuẫn: lựa chọn Fortify là cơ chế triển khai xác thực theo OD-09, không phải chuyển sang token/Sanctum. Không bật tất cả tính năng tùy chọn của package chỉ vì chúng có sẵn.

## 3. Phiên bản thực tế và mức độ sử dụng

### 3.1 Backend và công cụ PHP

Nguồn: [composer.json](../../composer.json), [composer.lock](../../composer.lock), `composer show --direct`, `composer show livewire/livewire`.

| Thành phần | Manifest/đích | Phiên bản cài xác minh | Trạng thái và bằng chứng |
|---|---|---|---|
| PHP host CLI | Composer `^8.2` | 8.5.13 | `IMPLEMENTED` cho CLI host; không phải runtime web |
| PHP container CLI | Dockerfile `php:8.3-fpm` | 8.3.36 | `IMPLEMENTED`, đọc trong service app |
| PHP-FPM | Dockerfile CMD php-fpm | 8.3.36 fpm-fcgi | `IMPLEMENTED`, runtime web container |
| Laravel | `^12.0` | 12.69.1 | `IMPLEMENTED`, bootstrap và route home |
| Eloquent | thuộc Laravel framework | 12.69.1 | `IMPLEMENTED`, 22 Models, factories/seeders/tests |
| Blade | thuộc Laravel framework | 12.69.1 | `IMPLEMENTED`, route home render welcome |
| Livewire | dependency qua Volt/Flux | 4.4.3 | `INSTALLED BUT NOT USED` cho feature domain; có wire:navigate/@this trong component mẫu nhưng chưa thấy page Livewire đang route |
| Volt | `^1.6.7` | 1.11.2 | `INSTALLED BUT NOT USED` cho page nghiệp vụ; provider mount thư mục nhưng không có file page |
| Flux | `^2.0` | 2.18.0 | `IMPLEMENTED` ở mức tích hợp CSS/template mẫu; chưa xác minh component đó được trang runtime sử dụng |
| Fortify | bắt buộc theo stack mới | Không có trong manifest/lock/autoload | `MISSING`; phần tích hợp Auth là `PLANNED` |
| Tinker | `^2.10.1` | 2.11.1 | `IMPLEMENTED` như công cụ CLI; không chạy Tinker trong audit |
| Boost | `^2.2` | 2.7.0 | `NEEDS VERIFICATION` về kết nối MCP; package đã cài |
| Pint | `^1.18` | 1.30.4 | `IMPLEMENTED` như formatter chuẩn dự án; chưa chạy trong audit tài liệu |
| Pest | `^3.8` | 3.8.7 | `IMPLEMENTED`, có test source |
| pest-plugin-laravel | `^3.2` | 3.2.0 | `IMPLEMENTED`, tích hợp Tests\TestCase |
| Mockery / Faker | dev dependencies | 1.6.15 / 1.24.1 | Có cài; Faker `IMPLEMENTED` trong factories, Mockery chưa có bằng chứng usage cần cho domain hiện tại |
| Sail | `^1.41` | 1.67.0 | `INSTALLED BUT NOT USED` làm hạ tầng chính; Compose hiện tại là cấu hình riêng |
| Pail / Collision | dev dependencies | 1.2.7 / 8.9.5 | Đã cài; usage runtime cụ thể `NEEDS VERIFICATION` |
| Laravel Folio | không thuộc stack bắt buộc | Không có package hoặc app provider class | Không phải dependency cần bổ sung; có tham chiếu provider thừa cần xử lý |

Không suy phiên bản thực từ `^12.0` hoặc `^4.0.7`. Host PHP 8.5.13 khác PHP web 8.3.36: code mới phải tương thích runtime container; tránh sử dụng syntax chỉ chạy trên host mới hơn. Chưa có kiểm chứng tương thích toàn bộ package bằng full suite.

### 3.2 Frontend

Nguồn: [package.json](../../package.json), [package-lock.json](../../package-lock.json), `node_modules/<package>/package.json`.

| Package | Constraint | Lockfile và cài thực tế | Trạng thái |
|---|---|---|---|
| tailwindcss | `^4.0.7` | 4.0.8 | `IMPLEMENTED`: CSS import và Vite plugin |
| @tailwindcss/vite | `^4.0.7` | 4.0.8 | `IMPLEMENTED`: vite.config.js |
| vite | `^6.0` | 6.1.1 | `IMPLEMENTED` ở cấu hình pipeline; build chưa chạy lại |
| laravel-vite-plugin | `^1.0` | 1.2.0 | `IMPLEMENTED`: input CSS/JS và Blade @vite trong partial |
| daisyUI | chưa khai báo | Không có trong lock/node_modules | `MISSING`; đã được phê duyệt làm UI component stack |
| axios | `^1.7.4` | 1.7.9 | `INSTALLED BUT NOT USED`: resources/js/app.js rỗng, chưa thấy caller |
| concurrently | `^9.0.1` | 9.1.2 | `IMPLEMENTED` ở composer dev script, nhưng script còn lệch kiến trúc chính thức |

Welcome có CSS inline với banner Tailwind v4.0.7; đây là CSS được đóng sẵn trong template, **không phải bằng chứng package hiện tại là 4.0.7**. Package đang cài là 4.0.8. Chưa kiểm Node/npm runtime; Dockerfile dự kiến Node 20 qua NodeSource nhưng không suy patch version từ Dockerfile.

### 3.3 Hạ tầng runtime

| Thành phần | Image/config dự kiến | Phiên bản được đọc thành công |
|---|---|---|
| Nginx | nginx:alpine | 1.31.8 |
| MySQL server binary | mysql:8.4 | mysqld 8.4.13 |
| Docker CLI | host | 29.10.0, build fdd4b8e5da |
| Docker Compose | host | 5.8.0 |
| Git | host | 2.56.1 |

MySQL version đọc từ `mysqld --version` trong container, không phải `SELECT VERSION()` trên một SQL connection. Chưa xác minh schema/database engine/timezone thực tế qua SQL. Docker version ở đây là CLI; không coi là đã kiểm riêng daemon version. Các image tag không pin digest nên patch có thể đổi sau lần pull/rebuild; báo cáo chỉ phản ánh lần audit này.

## 4. Backend architecture: mục tiêu và hiện trạng

**Mục tiêu:** Laravel 12 làm application backend; Controller hoặc Livewire Component nhận thao tác, validation/authorization ở boundary, Service xử lý nghiệp vụ nhiều bước, Eloquent quản lý persistence.

**Source hiện tại:**

- [bootstrap/app.php](../../bootstrap/app.php) khai báo web routes, console routes, health `/up`; callback middleware/exceptions chưa có tùy biến domain.
- [routes/web.php](../../routes/web.php) chỉ đăng ký GET `/` → closure trả `view('welcome')`, tên `home`.
- [app/Http/Controllers/Controller.php](../../app/Http/Controllers/Controller.php) là abstract class rỗng; chưa có Controller nghiệp vụ.
- `app/Services`, `app/Http/Requests`, `app/Policies`, `app/Http/Middleware` chưa tồn tại.
- [AppServiceProvider](../../app/Providers/AppServiceProvider.php) chưa có binding/boot logic domain.
- `app/Livewire` tồn tại nhưng không có file component.

Các API framework về validation/gate/middleware đã có, nhưng lớp triển khai nghiệp vụ là `PLANNED`. Không đánh dấu MVC/Service Layer hoàn chỉnh chỉ vì dùng Laravel starter kit.

### 4.1 Luồng tham chiếu đã duyệt

```mermaid
flowchart LR
    B[Browser] --> N[Nginx]
    N -->|FastCGI| P[PHP-FPM]
    P --> L[Laravel web middleware]
    L --> E[Controller hoặc Livewire Component]
    E --> V[Validation và Authorization]
    V --> S[Service]
    S --> M[Eloquent Models]
    M --> D[(MySQL 8.4)]
    E --> R[Blade hoặc Livewire response]
    R --> B
```

Đây là phân chia trách nhiệm, không ép thứ tự chạy API: FormRequest có thể authorize/validate trước Controller; middleware có thể chặn trước đó; Policy phải kiểm lại tại nơi cần bảo vệ thao tác. Một GET đơn giản không cần Service giả chỉ để đủ số lớp. Static asset có thể được Nginx trả trực tiếp, không cần đi qua PHP-FPM.

## 5. Frontend architecture

**Mục tiêu:** Blade + Livewire + Tailwind CSS + daisyUI; không frontend SPA tách riêng.

- **Blade:** layout và template; render kết quả đã được chuẩn bị, không chứa quy trình transaction hoặc query phức tạp.
- **Livewire:** search/filter/pagination/dynamic form khi có tương tác; Component có thể thay Controller làm entry point, nhưng vẫn gọi cùng Service/Policy.
- **Tailwind:** styling và responsive layout.
- **daisyUI:** UI components trên nền Tailwind; phải tích hợp sau khi phê duyệt cài package và kiểm version phù hợp.

**Hiện trạng:** [resources/css/app.css](../../resources/css/app.css) dùng Tailwind v4 CSS-first (`@import`, `@source`, `@theme`), dark variant và Flux CSS. [vite.config.js](../../vite.config.js) nối Laravel/Tailwind plugins, input app.css/app.js. [resources/js/app.js](../../resources/js/app.js) rỗng. Có Blade component mẫu, icon/navlist Flux và partial head; không thấy daisyUI plugin/config hoặc UI nghiệp vụ.

[VoltServiceProvider](../../app/Providers/VoltServiceProvider.php) mount `resources/views/livewire` và `resources/views/pages`; thư mục đầu hiện không có file, thư mục sau chưa tồn tại. Có scaffolding Livewire không đồng nghĩa đã có chức năng tương tác chạy được.

**Flux và daisyUI:** Flux là dấu vết đang tích hợp từ starter kit, không phải lựa chọn thay thế daisyUI đã được chủ dự án phê duyệt. Cần kiểm kê component thực sự dùng, rồi lập thay đổi chuyển UI có giới hạn. Không tự uninstall Flux/Volt hoặc sửa composer trong audit. Nếu muốn giữ Flux song song lâu dài, cần chốt lý do và ranh giới để tránh hai bộ UI cạnh tranh.

Không bắt buộc mọi trang phải là Livewire Component. Trang tĩnh/form submit đơn giản có thể dùng Controller + Blade; những nơi chọn Livewire phải giải thích giá trị tương tác, dùng validation phù hợp và tránh sao chép business logic giữa Controller và Component.

## 6. Database architecture

**Chuẩn đã duyệt:** MySQL 8.4, InnoDB, utf8mb4; PK domain BIGINT UNSIGNED; money DECIMAL(19,2), VND nguyên đồng; rate DECIMAL(9,6); timestamps DATETIME(6), UTC.

**Source đã kiểm:** 27 migration tạo 24 bảng ứng dụng (22 domain, 2 hạ tầng sessions/password_reset_tokens); bảng theo dõi migrations của Laravel là hạ tầng riêng. Có 22 Model, 8 Factory, 2 Seeder. Các bảng hạ tầng có khóa theo đặc thù framework, không đổi session ID/password-reset email sang BIGINT chỉ để máy móc áp dụng quy tắc PK domain.

| Nhóm | Model/bảng tiêu biểu | Ý nghĩa kiến trúc |
|---|---|---|
| Identity/catalog | User, Category | Một role/account; category cha/con |
| Course | Course, CourseRevision, CourseSubmission | Draft khác snapshot public đã duyệt |
| Curriculum | Section, Lesson, LessonAsset | Membership, thứ tự và object references |
| Order/payment | Order, Payment, PaymentNotification | Một khóa/đơn, nhiều attempts, backend verification |
| Access/learning | Enrollment, EnrollmentGrant, LessonProgress | Entitlement riêng role; tiến độ theo lesson identity |
| Review | Review, ReviewReport | Moderation và lịch sử |
| Finance | RevenuePolicy, RevenueAllocation, FinancialAdjustment, Payout, PayoutItem | Decimal exact, lịch sử, reserve/partial payout |
| Audit | AuditLog | actor/time/action, context typed và dữ liệu trước/sau |

[config/database.php](../../config/database.php) mặc định mysql, utf8mb4/utf8mb4_unicode_ci, strict=true; `engine=null` nghĩa không ép engine qua connection config. Nhiều migration khai báo InnoDB rõ ràng, một số migration ban đầu dựa vào server default. Vì chưa query live schema, **engine tất cả bảng thực tế là NEEDS VERIFICATION**, không khẳng định chỉ từ image.

[config/app.php](../../config/app.php) đặt timezone UTC; Models dùng dateFormat `Y-m-d H:i:s.u`, casts ngày immutable và decimal string. DATETIME không tự kèm timezone; UTC là hợp đồng của writer/reader. Chưa kiểm timezone DB connection/server/container hoặc dữ liệu đã ghi.

Migration có FK RESTRICT, composite membership/pointer, unique/index, CHECK và trigger. Ví dụ courses kiểm giá nguyên đồng, sale hợp lệ và status draft/published/unpublished; constraint cuối kiểm currency VND. `course_revisions` có JSON content_snapshot, nhưng objectives/prerequisites trên courses là TEXT. Không chuyển cấu trúc dữ liệu chỉ để tiện form.

**Khuyến nghị:** giữ migrations và relationships hiện có; kiểm schema runtime bằng công cụ read-only trước thay đổi có phụ thuộc database. Không thêm bảng/column dư hoặc đổi DB sang SQLite cho test các constraint MySQL.

## 7. Authentication và Authorization

### 7.1 Authentication

**Mục tiêu:** Laravel Fortify + web session theo OD-09. Blade/Livewire chịu phần UI; không Sanctum/token API hoặc multi-role.

**Thực tế:** Fortify vắng ở composer manifest/lock/autoload; không config/Provider/Actions Fortify. [config/auth.php](../../config/auth.php) có default guard/passwords=null và guards/providers/passwords rỗng. Không có route login/logout/register/reset từ ứng dụng trong kết quả route inspection.

[User](../../app/Models/User.php) đã extends Authenticatable, hash password, normalize email, hidden password/remember_token, SoftDeletes. Những thứ này là nền tảng Model, **chưa làm đăng nhập hoạt động**. Session config mặc định file; `.env.example` cũng ghi file. Bảng sessions tồn tại không chứng minh ứng dụng đang dùng database session driver.

**Cần triển khai sau:** giải thích dependency Fortify và xin phép cài; cấu hình guard/provider/broker đúng schema; nối UI; kiểm normalization khi tìm/validate/login, email unique cả soft-deleted, password hash và session lifecycle. Không bật tính năng Auth ngoài nghiệp vụ chỉ vì package hỗ trợ. TTL/session/reset-token cần theo cấu hình/định hướng được chốt, không tự tạo hạn nghiệp vụ mới.

### 7.2 Authorization

**Mục tiêu:** middleware kiểm authentication/account status; Policy/Gate kiểm quyền thao tác cụ thể, ownership và state. Service kiểm lại điều kiện nhạy cảm dưới lock khi cần.

**Thực tế:** chưa có domain middleware/Policy/Gate registration/call trong app. `$fillable`, `hidden`, FK hoặc route binding không thay authorization. Chưa có bằng chứng session của locked user bị chặn ở mọi request.

Các test phải chứng minh: student không tự thành instructor/admin; Instructor không sửa Course khác; account locked không bypass bằng session cũ; quyền học dựa grant; đổi role không mất lịch sử hoặc bỏ qua nghĩa vụ tiền. Không tạo bảng role pivot khi hệ thống chỉ một role/account.

## 8. Nginx và PHP-FPM

Nginx và PHP-FPM là **thành phần bắt buộc**, không thay bằng Apache hoặc Artisan Serve.

[app.conf](../../docker/nginx/conf.d/app.conf) hiện cấu hình:

- Listen 80; document root `/var/www/public`.
- Static/path matching qua `try_files`; request không khớp chuyển `index.php`.
- PHP chuyển tới `fastcgi_pass app:9000`, SCRIPT_FILENAME dựa document root.
- Có chặn `.ht`; không có TLS listener trong file repository này.

[Dockerfile](../../Dockerfile) dùng php:8.3-fpm, EXPOSE9000, CMD php-fpm. Nginx không chạy PHP trực tiếp; Laravel vẫn được PHP-FPM thực thi qua public/index.php. Static assets có thể trả từ Nginx.

Không có file PHP-FPM pool/php.ini riêng được version trong repository. Runtime dựa image/default nếu không có override ngoài repo. Phiên bản FPM đã đọc, nhưng pool parameters, upload limits, user chạy process, quyền ghi storage và cấu hình TLS/proxy bên ngoài **NEEDS VERIFICATION**. Không kết luận không có TLS ở toàn môi trường chỉ vì repo không có listener443.

**Chênh lệch cụ thể:** composer script `dev` vẫn chạy `php artisan serve`, `queue:listen`, `npm run dev` qua concurrently. Theo stack hiện tại, không dùng `composer run dev` đó làm đường HTTP chính thức. Cần task chỉnh developer workflow sau; giữ Nginx/FPM làm web entry point, Vite chỉ phục vụ/build assets. Audit không sửa script hoặc chạy server thay thế.

## 9. Docker infrastructure

Nguồn: [docker-compose.yml](../../docker-compose.yml), [Dockerfile](../../Dockerfile), runtime `docker compose ps`.

| Compose service key | container_name | Trách nhiệm | Kết nối/lưu trữ |
|---|---|---|---|
| app | learnova-app-service | Laravel + PHP-FPM | Working dir /var/www; bind mount `.:/var/www`; port nội bộ9000 |
| db | learnova-db | MySQL8.4 | hostname db:3306; host3308; volume dbdata:/var/lib/mysql |
| webserver | learnova-webserver | Nginx | host8080→80; source bind mount; Nginx conf mount |

**Phân biệt tên container và service key:** `docker compose exec app ...` dùng `app`, không dùng `learnova-app-service`. Nginx FastCGI dùng `app:9000`. DBeaver trên host dùng cổng3308; Laravel trong app dùng db:3306. Không mặc định Artisan host resolve được hostname db.

Cả ba service được quan sát Up. Điều này chưa xác nhận DB ready, schema sẵn sàng hoặc HTTP end-to-end. Compose chưa khai báo healthcheck/depends_on; cần thiết kế readiness phù hợp trước môi trường triển khai ổn định, không tự thay Compose trong audit.

Dockerfile cài pdo_mysql, mbstring, exif, pcntl, bcmath, zip, gd, xml; chưa kiểm từng extension runtime. Image có Composer và dự kiến Node20. Chưa thấy service Redis/queue worker riêng; `.env.example` dự kiến queue sync, cache/session file. Không tự thêm Redis/queue vì “Laravel thường dùng”; chỉ bổ sung khi task thực tế cần và được duyệt.

`.env.example` là template local, không bằng chứng giá trị `.env` đang áp dụng: DB_HOST=db/DB_PORT=3306 phù hợp mạng nội bộ, APP_URL mẫu không ghi host port8080. Cần xác minh origin/cookie/asset URL khi cấu hình Auth; không chép template nguyên xi thành production config. Không in credential vào báo cáo.

## 10. MVC implementation hiện có

| Thành phần | Trạng thái thực tế | Giới hạn |
|---|---|---|
| Model | `IMPLEMENTED` | 22 Models/relationships/casts; không chứng minh toàn bộ nghiệp vụ đã xử lý |
| View | `IMPLEMENTED` cho scaffold | welcome và reusable templates; chưa có LMS feature UI |
| Controller | `PLANNED` cho domain | Base Controller rỗng; route home dùng closure |
| Livewire entry point | `PLANNED` | Thư mục component rỗng; chưa có feature route/component |
| Route | `IMPLEMENTED` ở mức home | Web route đúng định hướng, chức năng LMS chưa expose |

Base Controller hiện không có trait `AuthorizesRequests`; khi viết Controller tương lai cần dùng Gate trực tiếp hoặc tích hợp trait theo quyết định nhất quán, không mặc định `$this->authorize()` có sẵn.

Seeder có logic dựng dữ liệu đủ nhiều bảng, nhưng đó là fixture/demo, không phải Controller hay Service production. Không copy quy trình giả thanh toán/phê duyệt trong seeder thành endpoint thực.

## 11. Service Layer implementation

**Trạng thái:** `PLANNED`; chưa có `app/Services` hoặc Service domain để gọi từ web.

Service tương lai cần tập trung vào thao tác nghiệp vụ rõ ràng: tạo/lưu draft, submit revision, xác minh payment, cấp grant hoặc reserve payout. Tên và phạm vi nên theo từng use case; không tạo một Service khổng lồ xử lý mọi phân hệ.

Service nhận dữ liệu đã validate, actor/context cần thiết; phối hợp Models, kiểm invariants, transaction và audit. Controller/Component chỉ điều phối và trả response. Không gắn external gateway/S3 vào observer saved để tự phát sinh nghiệp vụ khó kiểm soát; không gọi external I/O trong transaction có retry rồi nhân side effects.

Model giữ casts/relations/persistence; các quan hệ có sẵn như Course→instructor/category/revisions và User→taughtCourses cần tái sử dụng. Eloquent đã cung cấp abstraction truy cập dữ liệu nên chưa có lý do kỹ thuật để thêm Repository Pattern.

Transaction có dùng trong LearnovaDemoSeeder và DatabaseTransactions tests, nhưng đó **không phải** bằng chứng Service Layer production đã triển khai. Test nghiệp vụ phải chứng minh domain update + audit nhất quán và failure modes, không chỉ assert model tồn tại.

## 12. FormRequest và Policy implementation

**Framework:** APIs FormRequest/Policy/Gate nằm trong Laravel12 đã cài.  
**Code dự án:** Request/Policy nghiệp vụ `PLANNED`; chưa có file trong các thư mục tương ứng.

FormRequest phù hợp HTTP form truyền thống: kiểm field types/limits/foreign references, lựa chọn input được phép và authorization theo use case. Livewire có thể dùng validation của Component phù hợp lifecycle; không tự ép mọi Livewire action phải khởi tạo HTTP FormRequest. Khi cùng một use case có nhiều entry point, chia sẻ quy tắc thật sự chung và gọi cùng Service, không sao chép nghiệp vụ.

Policy giữ quyền theo tài nguyên; Gate dùng gọi ability hoặc hành động không phù hợp một Model cụ thể. Middleware kiểm điều kiện chung mỗi request. Kiểm quyền phải diễn ra server-side dù UI đã ẩn nút.

Các ranh giới cần test sau này: authentication, role/status, ownership, sensitive input, CSRF, invalid data, FK/state race, lỗi persistence/storage. Không dùng fillable như validation; không dùng hidden như quyền xem dữ liệu. Không sửa các cột nhạy cảm từ `$request->all()`.

## 13. Công cụ phát triển, tài liệu và kiểm thử

| Công cụ | Mục đích | Bằng chứng/trạng thái |
|---|---|---|
| Git | Version control | `IMPLEMENTED`: repository có .git, git status chạy được; CLI2.56.1 |
| GitHub | Hosting/collaboration | Công cụ đã duyệt; remote, CI, quyền truy cập chưa xác minh |
| Jira | Task management | Công cụ đã duyệt; không tìm thấy Jira.csv trong repo; board/AC cần xác minh |
| DBeaver | DB inspection | Công cụ đã duyệt; desktop installation/connection chưa audit |
| MySQL Workbench | ERD/database design | Công cụ đã duyệt; usage hiện tại cần xác minh |
| Figma | Thiết kế UI/UX | Công cụ đã duyệt; không có evidence phiên bản/design được chọn trong audit |
| Draw.io / PlantUML | UML/sequence | Có tài liệu/diagram trong cây docs/class_diagram; tính cập nhật và công cụ cài thực tế cần xác minh |
| Pest + Laravel plugin | Tests | Có test source và phpunit.xml; chưa chạy trong audit |
| Pint | PHP formatting | Có cài; chỉ chạy khi triển khai PHP ở task sau |

Đây là công cụ phát triển, không phải tất cả đều là runtime dependency LMS. Vite/Node phục vụ asset pipeline; không biến ứng dụng thành Node SPA.

[phpunit.xml](../../phpunit.xml) ép mysql/learnova_test; [tests/Pest.php](../../tests/Pest.php) nối Feature tests với Tests\TestCase. Có tests model relationships, category integrity/schema, database integrity, demo seeder và data layer. Nhiều test dùng DatabaseTransactions; CategorySchemaTest dùng LazilyRefreshDatabase. Vì test có thể thay đổi database test/schema, **không chạy suite trong audit chỉ đọc này**. Sự tồn tại test không đồng nghĩa pass.

[Hướng dẫn Course Basic](../implementation/course-basic-guide.md) là tài liệu code có điều kiện, chưa phải code ứng dụng. Với đặc tả mới, cần điều chỉnh hướng dẫn đó ở task riêng: dependency Auth phải là Fortify, UI component phải theo daisyUI; phần cấu hình guard tối thiểu/guest401 và lựa chọn chỉ Tailwind trước đây không được coi là chuẩn Auth/UI cuối cùng. Không sửa hướng dẫn cũ trong lần tạo tài liệu này; các OPEN nghiệp vụ của nó vẫn giữ nguyên, stack mới không tự giải quyết chúng.

## 14. So sánh kiến trúc dự kiến và thực tế

| Nội dung | Đã duyệt | Thực tế | Kết luận |
|---|---|---|---|
| Backend | Laravel12/PHP | Laravel12.69.1, FPM8.3.36 | Phù hợp; host CLI khác version |
| ORM/schema | Eloquent + MySQL8.4 | Models/migrations có; mysqld8.4.13 | Phù hợp source/runtime binary; live schema chưa kiểm |
| MVC | Model/View/Controller hoặc Component | Models + scaffold views; chưa domain entry point | Triển khai một phần |
| Service Layer | Complex logic trong Service | Chưa có Services | PLANNED |
| Validation | FormRequest/Livewire | APIs cài, chưa domain requests/components | PLANNED |
| Authorization | Middleware/Policy/Gate | Chưa domain implementation | PLANNED, dependency cho feature protected |
| Authentication | Fortify/session | Fortify thiếu, auth config rỗng | MISSING, ưu tiên cao |
| UI | Blade/Livewire/Tailwind/daisyUI | Blade/Tailwind có; Livewire scaffold; daisyUI thiếu; Flux hiện diện | Chưa phù hợp đầy đủ |
| Web runtime | Nginx→PHP-FPM | Compose/FastCGI phù hợp, runtime Up | Phù hợp hạ tầng; chưa test request thực |
| Dev workflow | Giữ Nginx làm web server | composer dev chạy artisan serve | Script cần cập nhật ở task riêng |
| UTC/InnoDB | Bắt buộc | UTC config; InnoDB nhiều migration, engine connection null | Live DB/session timezone cần kiểm |
| Storage | Private video/tài liệu theo nghiệp vụ | Disk local/private/public/s3 template | Delivery authorization/version/retention chưa có |

Không có bằng chứng React/Vue/Angular/Next/Inertia/Bootstrap đang được dùng ở frontend dự án; không cần “migrate khỏi SPA” khi chưa có SPA.

## 15. Thành phần thiếu, bất nhất và điểm cần xác minh

| ID | Ưu tiên | Phát hiện và tác động | Hành động tiếp theo, không thực hiện trong audit |
|---|---|---|---|
| G01 | P1 | Fortify thiếu, auth config rỗng, chưa login/session flow | Xin phép cài và triển khai Auth theo Fortify, schema User hiện có |
| G02 | P1 | Middleware/Policy/Gate domain chưa có | Xây role/status/ownership checks cùng use case đầu tiên |
| G03 | P1 | daisyUI thiếu, Flux CSS/templates đang tồn tại | Chốt version tương thích và kế hoạch component; xin phép cài/chuyển từng phần |
| G04 | P0 | composer dev script dùng Artisan Serve | Đánh dấu không phải workflow HTTP chuẩn; lập task chỉnh script sau phê duyệt |
| G05 | P0 | bootstrap/providers.php tham chiếu App\Providers\FolioServiceProvider nhưng class/package Folio không tồn tại | Dọn đăng ký thừa ở task có quyền sửa; không cài Folio chỉ để khớp tham chiếu |
| G06 | P0 | DB schema/engine/timezone runtime, FPM permissions/limits chưa kiểm | Audit read-only có mục tiêu, không migrate/reset để thử |
| G07 | P2 | Chưa có Controller/Livewire/Service/Request domain | Triển khai từng feature sau Auth/UI nền; không sinh hàng loạt class rỗng |
| G08 | P2 | Course Basic guide cũ chưa theo Fortify/daisyUI mới chốt | Cập nhật hướng dẫn riêng trước cho người học copy triển khai |
| G09 | P2 | Review Model cố ý ném LogicException ở delete/restore/forceDelete vì lifecycle chưa chốt | Giữ OPEN moderation; không coi SoftDeletes trait là chức năng xóa đã hoàn thiện |
| G10 | P0/P3 | Không có healthcheck trong Compose; TLS/FPM overrides ngoài repo chưa kiểm | P0 xác minh local; P3 thiết kế readiness/deployment phù hợp, giữ Nginx/FPM |
| G11 | P2 | Jira.csv/AC chính thức và design Figma chưa đối chiếu | Cung cấp nguồn đúng trước đóng task nghiệp vụ/UI |

**Làm rõ G05:** `php artisan route:list --except-vendor` chạy thành công, không có bằng chứng boot crash. Source Laravel12.69.1 tại `Illuminate/Foundation/Bootstrap/RegisterProviders.php` lọc bỏ class provider không tồn tại khi merge bootstrap providers. Vì vậy đây là đăng ký thừa gây hiểu nhầm, không báo sai thành lỗi runtime đã xảy ra hoặc suy là config cache che lỗi (cache config không hiện diện lúc kiểm).

**Storage:** [config/filesystems.php](../../config/filesystems.php) có disk local/private và cấu hình s3 mẫu. Không thấy package S3 adapter trong composer.lock; không có bằng chứng S3 vận hành. Stack hiện tại chưa chốt nhà cung cấp object storage. Không tự biến S3 thành dependency bắt buộc, không công khai video/tài liệu bằng public disk để bỏ qua entitlement.

**Bảo toàn hiện trạng:** git status trước audit có README.md đã xóa, docs/class_diagram chưa track và tests/Feature/DataLayerTest.php chưa track. Đây là thay đổi có sẵn; không hoàn tác hoặc gán chúng cho lần viết tài liệu này.

## 16. Khuyến nghị và roadmap ưu tiên

Roadmap là đề xuất thứ tự thực hiện, **không phải phê duyệt cài package hoặc thay đổi code ngay**. Mỗi hàng được triển khai thành task nhỏ có giải thích/file plan/tests trước khi viết.

| Thứ tự | Công việc | Dependency và file dự kiến cần xem | Tiêu chí ra khỏi bước |
|---|---|---|---|
| **P0.1** | Chốt baseline môi trường và workflow Nginx | Compose/Dockerfile/Nginx, composer dev, bootstrap providers; chỉ sửa sau được giao task | Workflow không dùng Artisan Serve thay Nginx; provider thừa được xử lý có diff; xác nhận HTTP đi Nginx→FPM |
| **P0.2** | Kiểm schema runtime và môi trường test an toàn | config/database.php, migrations, phpunit.xml; read-only SQL khi được thực hiện | Engine/charset/timezone/constraints được đối chiếu; database test riêng đã xác minh; không reset dữ liệu đang dùng |
| **P1.1** | Tích hợp Fortify và session authentication | Phê duyệt cài dependency; composer/config/auth, provider/actions/views theo version chọn | Login/logout/register/reset theo nghiệp vụ; normalize email; không role injection; session lifecycle và locked user tests pass |
| **P1.2** | Nền authorization cho role/account | Sau P1.1; middleware/Policy/Gate theo tài nguyên | Role đơn; active/locked checks; ownership; không Admin override thiếu nghiệp vụ; test deny paths |
| **P1.3** | UI nền Blade/Livewire/Tailwind/daisyUI | Phê duyệt package daisyUI; kiểm inventory Flux; package/CSS/layouts/components | Build pass; component mẫu accessible/responsive; phân định Flux; không thêm frontend framework |
| **P2.1** | Đồng bộ lại hướng dẫn Course Basic | P1.1–P1.3 và quyết định Draft/state/thumbnail còn OPEN; Jira AC | Hướng dẫn cập nhật Fortify/daisyUI, file plan/test rõ; không tự chốt nghiệp vụ hoặc đổi schema |
| **P2.2** | Người học triển khai Course Basic từng bước | P2.1; Controller hoặc Component→Request/Policy→Service→Models | Bảy task Course Basic có tests đúng DB, audit/ownership/upload failures; chưa mở rộng submit/payment |
| **P2.3** | Curriculum và revision/approval | Sau Basic; Section/Lesson/Asset/Revision/Submission | Public snapshot bất biến; draft không lộ; kiểm membership/private media; chốt chi tiết preflight còn thiếu |
| **P3.1** | Enrollment/payment/learning/review | Catalog/revision/Auth ổn định; hợp đồng gateway và OPEN tương ứng | Grant đúng; idempotency; xử lý success muộn; tiến độ/manual completion; review lifecycle đã chốt |
| **P3.2** | Revenue/payout và vận hành triển khai | Payment facts, policy và audit; quy trình Admin | Tiền exact, reserve/partial payout/audit; failure/concurrency tests; readiness, backup, TLS/permissions theo môi trường |

P0 tập trung xác minh và loại bỏ hiểu nhầm nền tảng, không phải cớ rewrite hạ tầng. P1.3 có thể làm song song về thiết kế với P1.1, nhưng code feature protected chỉ nghiệm thu sau Auth/Authorization hoạt động. Chưa cần dựng tất cả Service/Policy cho mọi Model ngay.

### 16.1 Quy trình bắt buộc cho từng task sau audit

1. **Understand:** đọc nghiệp vụ và source liên quan, xác minh version package; không bắt đầu bằng sinh code.
2. **Analyze:** xác định rule, tables, Models/relationships, entry point, validation/authorization, view và dependency.
3. **Plan:** mục tiêu, file mới/sửa/chỉ đọc, bước triển khai, DB operations, test scenarios và acceptance criteria.
4. **Implement:** một task mỗi lần; giải thích tại sao cần lớp này, cách gọi Service/Model, chọn Controller hay Component; không thay đổi không liên quan.
5. **Verify:** test hẹp phù hợp, formatter khi sửa PHP, build/UI checks khi đổi frontend; báo pass/fail từ output thật, giới hạn và phần tiếp theo.

Nếu cần package mới, giải thích vai trò/version compatibility/phạm vi trước và nhận phê duyệt cài. Nếu nghiệp vụ chưa rõ, giữ OPEN và hỏi chủ dự án, không mượn demo/diagram để tự quyết. Tài liệu này không cấp phép thay migrations, database hoặc Docker.

## 17. Bằng chứng kiểm chứng và giới hạn bàn giao

### Đã thực thi thành công

- `composer show --direct`, `composer show livewire/livewire`: versions cài trên workspace.
- Đọc composer.lock, package-lock.json và package.json trong node_modules: phân biệt constraint/lock/installed, xác nhận thiếu Fortify/daisyUI.
- `php -v` trên host và `docker compose exec -T app php -v`: PHP8.5.13 host và8.3.36 container.
- `docker compose exec -T app php-fpm -v`: FPM8.3.36.
- `docker compose exec -T webserver nginx -v`: Nginx1.31.8.
- `docker compose exec -T db mysqld --version`: MySQL binary8.4.13.
- `docker compose ps`, `docker compose version`, `docker --version`, `git --version`: trạng thái/version đã ghi ở trên.
- `php artisan route:list --except-vendor`: chỉ một route ứng dụng GET/HEAD `/` tên home. Filter bỏ vendor nên không dùng kết quả này để kết luận tổng số route package/health là một.
- `class_exists` qua vendor autoload: Fortify, Folio và App\Providers\FolioServiceProvider đều absent.
- Kiểm cấu trúc source và liên kết nội bộ của tài liệu.

Lần đọc version container đầu tiên trong sandbox bị từ chối truy cập Docker socket; đã chạy lại read-only với quyền được duyệt và lấy được kết quả. Không suy lỗi quyền sandbox là lỗi container/Laravel.

### Chưa thực thi hoặc chưa đủ bằng chứng

- Không chạy Pest/full suite, không có kết quả pass/fail chức năng mới.
- Không chạy npm build hoặc kiểm browser/HTTP end-to-end.
- Không SQL/Tinker/live database-schema inspection; chưa chứng minh migrations source đồng bộ DB hiện tại.
- Không đọc effective PHP-FPM/Nginx limits, extensions/pool/permission, runtime DB timezone/engine hoặc cấu hình production bên ngoài repo.
- Không xác minh GitHub/Jira/Figma/desktop DB tools, Node/npm version hoặc S3 credentials/connectivity.
- Không kiểm mọi luật nghiệp vụ qua integration/concurrency tests; Model và Seeder có sẵn không thay thế việc này.

**Bàn giao chỉ tạo `docs/architecture/technology-stack-and-architecture.md`. Không sửa code ứng dụng, tài liệu Course Basic cũ, migration, database, dependencies, Docker hoặc cấu hình. Không cài package, không seed/migrate/reset và không tự chốt OPEN nghiệp vụ.**
