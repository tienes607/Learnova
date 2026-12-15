# Learnova — Hướng Dẫn Triển Khai Railway & CI/CD Từng Bước (A → Z)

> **Mục đích tài liệu:** Cẩm nang thực hành chi tiết từ con số 0 cho sinh viên sử dụng **CachyOS (Arch Linux)** để tự tay triển khai **Learnova (Laravel 12 + Filament 5 + Livewire 4 + MySQL 8.4 + AWS S3)** lên **Railway** và hoàn thiện pipeline **GitHub Actions CI/CD**.
> **Trạng thái:** `PROPOSED` (Hướng dẫn sẵn sàng — chưa tự động chỉnh code hay tạo tài nguyên cloud; bạn tự thực hiện từng bước sau khi phê duyệt kế hoạch).
> **Ngày xác minh tài liệu Railway:** `14/12/2026`.
> **Nhánh làm việc khởi điểm:** `integration/learnova-complete` @ `1e9a446` (PR `#1` → `main`).

---

## Quy ước môi trường thực thi trong toàn bộ tài liệu

Mỗi lệnh trong hướng dẫn đều ghi rõ **chạy ở đâu** để tránh chạy nhầm máy:
- `[Terminal CachyOS]` — Terminal trên laptop cá nhân (thư mục repo `Learnova-main`).
- `[Railway Dashboard]` — Giao diện web `https://railway.com`.
- `[Railway CLI]` — Lệnh `railway ...` chạy từ Terminal CachyOS sau khi đăng nhập.
- `[Railway Container]` — Chạy trực tiếp bên trong container đang chạy trên Railway (qua `railway ssh` hoặc `railway run`).
- `[GitHub UI]` — Giao diện web `https://github.com/tienes607/Learnova`.
- `[GitHub Actions Runner]` — Tự động chạy trên máy ảo Ubuntu của GitHub.
- `[AWS Console / AWS CLI]` — Quản lý S3 & IAM cho tài khoản AWS (`138465306794`, `ap-southeast-1`).

> **Quy tắc vàng:**
> 1. **KHÔNG BAO GIỜ** chạy `migrate:fresh`, `db:wipe` hay commit secrets thật (`.env`, `APP_KEY`, `AWS_SECRET_ACCESS_KEY`, `VNPAY_HASH_SECRET`) vào Git hoặc Docker image.
> 2. **KHÔNG BAO GIỜ** đổi `APP_KEY` sau khi đã có dữ liệu trên Railway (vì `User::$casts['payout_account'] = 'encrypted:array'` trong `app/Models/User.php:58-59`).

---

## PHẦN A — CHUẨN BỊ MÃ NGUỒN CHO RAILWAY (LOCAL CACHYOS — CHI PHÍ `$0`)

### Bước 1 — Xác nhận nhánh tích hợp & đồng bộ mới nhất trước khi sửa

- **Mục đích:** Đảm bảo làm việc từ trạng thái sạch, có nhánh backup an toàn và đồng bộ commit mới nhất của nhóm (nếu đã duyệt).
- **Kiến thức cần hiểu:**
  - *Tại sao?* `origin/AdminDashboard` vừa có thêm 3 commit sau `5503997` (`e1ac693`, `e280927`, `d7636fd`). Không kiểm tra trước dễ gây xung đột hoặc thiếu tính năng khi merge `main`.
  - *Bỏ qua sẽ bị gì?* Có thể triển khai bản cũ hơn bản cuối cùng của nhóm.
- **Điều kiện trước khi thực hiện:** Đang ở thư mục repo Learnova trên CachyOS, Docker local đang chạy.
- **Lệnh thực hiện `[Terminal CachyOS]`:**
  ```bash
  git switch integration/learnova-complete
  git status -sb
  git branch "backup/integration-before-railway-$(date +%Y%m%d-%H%M)"
  git switch -c feat/railway-deployment-prep
  ```
  - `git branch "backup/..."`: tạo mốc khôi phục trước khi thêm cấu hình Railway.
  - `git switch -c feat/railway-deployment-prep`: tách nhánh riêng để giữ `integration/learnova-complete` sạch cho tới khi test pass.
- **Kết quả mong đợi & Xác minh:** `git branch --show-current` in `feat/railway-deployment-prep`; nhánh backup xuất hiện trong `git branch --list 'backup/*'`.
- **Lỗi thường gặp:** Working tree bẩn → `git status` kiểm tra, chỉ giữ `docs/devops/` untracked.
- **Chi phí:** `$0`.
- **Điều kiện dừng:** Nếu muốn đồng bộ 3 commit mới của `origin/AdminDashboard`, thực hiện bước merge kiểm thử trước khi tách nhánh này.
- [ ] Đã tạo nhánh backup và nhánh `feat/railway-deployment-prep`.

---

### Bước 2 — Cấu hình Trusted Proxies & HTTPS cho Laravel sau Railway Edge Proxy

- **Mục đích:** Giúp Laravel hiểu rằng mọi request từ Internet đi qua Railway Edge Proxy đều là `HTTPS` và lấy đúng IP thật của người dùng.
- **Kiến thức cần hiểu:**
  - *Công nghệ giải quyết vấn đề gì?* Railway chấm dứt kết nối SSL/TLS ở tầng Edge, rồi chuyển tiếp HTTP nội bộ kèm header `X-Forwarded-Proto: https` và `X-Real-IP` vào Nginx/PHP-FPM.
  - *Nằm ở đâu & kết nối gì?* Middleware của Laravel (`bootstrap/app.php`) đứng trước mọi Route, Livewire, Filament và VNPay controller.
  - *Điều gì xảy ra nếu bỏ qua?* (1) Video signed route `/learn/.../stream/{assetId}` và Livewire upload trả **403 Invalid Signature** vì Laravel tự dựng URL `http://` thay vì `https://`; (2) Cookie `SESSION_SECURE_COOKIE=true` không gắn được → lỗi **419 Page Expired**; (3) VNPay `vnp_IpAddr` ghi nhầm IP nội bộ của Railway thay vì IP người dùng.
  - *Phương án đơn giản hơn?* Không có — đây là bước bắt buộc với mọi app Laravel đứng sau reverse proxy (Railway, Cloudflare, ALB, Nginx Proxy).
- **Điều kiện trước khi thực hiện:** Đang ở nhánh `feat/railway-deployment-prep`.
- **File liên quan:**
  1. `bootstrap/app.php` (thêm `$middleware->trustProxies(at: '*');` trong `withMiddleware`)
  2. `app/Providers/AppServiceProvider.php` (thêm `if (str_starts_with((string) config('app.url'), 'https://')) { URL::forceScheme('https'); }` trong `boot()`)
  3. *(Tùy chọn)* `bootstrap/providers.php` (xóa dòng `App\Providers\FolioServiceProvider::class` vì file không tồn tại).
- **Lệnh kiểm tra `[Terminal CachyOS]`:**
  ```bash
  docker compose exec -T app vendor/bin/pint --dirty --format agent
  docker compose exec -T app php -d memory_limit=1G vendor/bin/pest --compact
  ```
- **Kết quả mong đợi & Xác minh:** Pint 0 lỗi; toàn bộ `978/978` Pest tests vẫn PASS (do môi trường test dùng `APP_URL=http://localhost` nên `forceScheme('https')` không ảnh hưởng local/CI).
- **Lỗi thường gặp:** Đặt `URL::forceScheme('https')` vô điều kiện → làm hỏng các test local dùng `http://localhost`. Bắt buộc có điều kiện `str_starts_with((string) config('app.url'), 'https://')`.
- **Chi phí:** `$0`.
- **Điều kiện dừng:** Phải PASS 100% Pest trước khi sang Bước 3.
- [ ] `bootstrap/app.php` có `trustProxies(at: '*')` và Pest PASS 100%.

---

### Bước 3 — Tạo bộ cấu hình Docker dành riêng cho Railway (`Dockerfile.railway` + `docker/railway/*`)

- **Mục đích:** Tạo 1 container production tự build trọn gói (Vite + Composer `--no-dev` + Nginx + PHP-FPM 8.3 + `supervisord`) tương thích Railway mà **không phá vỡ** `Dockerfile` dev và `docker/Dockerfile.release` đang chạy trong CI.
- **Kiến thức cần hiểu:**
  - *Tại sao cần file riêng?* `docker/Dockerfile.release` yêu cầu file `release.tar.gz` tạo ngoài Docker và cấu hình `fastcgi_pass app:9000` (tách 2 container). Railway build trực tiếp từ Git repository và cấp 1 cổng động `$PORT` cho mỗi service.
  - *Nằm ở đâu?* `Dockerfile.railway` (ở root), `docker/railway/nginx.conf.template`, `docker/railway/supervisord.conf`, `docker/railway/entrypoint.sh`, và cập nhật `.dockerignore`.
  - *Tại sao gộp Nginx + PHP-FPM + Scheduler bằng `supervisord`?* Dùng chung thư mục `/var/www/public` và volume `/var/www/storage`, giao tiếp FastCGI qua `127.0.0.1:9000` (nhanh, 0 độ trễ mạng), chỉ tốn **1 Web Service** trên Railway thay vì 2–3 service.
  - *Điều gì xảy ra nếu bỏ qua `envsubst` cho `$PORT`?* Railway Healthcheck gọi `GET /up` vào cổng `$PORT` → nếu Nginx chỉ nghe cổng cố định khác `$PORT`, deploy sẽ báo `Application failed to respond`.
  - *Xử lý signal khi dừng container:* `supervisord` chạy ở PID 1 (`exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/learnova.conf`), chuyển tiếp `SIGTERM` sạch tới `nginx`, `php-fpm` và `schedule:work` khi Railway redeploy.
- **Điều kiện trước khi thực hiện:** Bước 2 hoàn tất.
- **File cần tạo (chỉ thực hiện sau khi bạn duyệt kế hoạch):**
  1. `docker/railway/nginx.conf.template`:
     - `listen 0.0.0.0:${PORT};`
     - `root /var/www/public;`, `client_max_body_size 520M;`, `fastcgi_pass 127.0.0.1:9000;`, `fastcgi_read_timeout 300s;`
     - `access_log /dev/stdout; error_log /dev/stderr warn;` (đẩy log thẳng ra Railway Logs).
  2. `docker/railway/supervisord.conf`:
     - `[program:php-fpm]`: `php-fpm -F` (log ra stdout/stderr).
     - `[program:nginx]`: `nginx -g "daemon off;"`.
     - `[program:scheduler]`: `php /var/www/artisan schedule:work` (chạy dưới user `www-data`; chỉ bật khi `ENABLE_SCHEDULER=true` để linh hoạt tách service thứ 3 nếu muốn).
  3. `docker/railway/entrypoint.sh` (`chmod +x`, mode `100755`):
     - Khởi tạo cây thư mục trong volume `/var/www/storage` (`framework/{cache/data,sessions,views}`, `logs`, `app/{public,private}`) và `chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache`.
     - Tạo symlink `/var/www/public/storage → /var/www/storage/app/public` nếu chưa có.
     - Dùng `envsubst '${PORT}' < /etc/nginx/templates/learnova.conf.template > /etc/nginx/sites-enabled/default`.
     - Chạy `su -s /bin/sh www-data -c "php artisan optimize"` **trước khi** khởi động `php-fpm` (để OPcache `validate_timestamps=0` nạp đúng cache mới nhất).
     - `exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/learnova.conf`.
  4. `Dockerfile.railway`:
     - Stage 1 (`node:20-alpine`): `npm ci && npm run build` → tạo `public/build`.
     - Stage 2 (`composer:2` hoặc `php:8.3-cli` + composer): `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`.
     - Stage 3 (`php:8.3-fpm`): cài extensions (`pdo_mysql mbstring exif pcntl bcmath zip gd xml opcache intl`), cài `nginx`, `supervisor`, `gettext-base` (`envsubst`), gỡ sạch `apt` cache, copy `opcache.ini`, `uploads.ini`, `opcache-production.ini` → `zz-opcache-production.ini`, copy source + `vendor` + `public/build`, `php artisan filament:upgrade`, set `ENV APP_ENV=production APP_DEBUG=false PORT=8080`, `ENTRYPOINT ["/usr/local/bin/learnova-entrypoint.sh"]`.
  5. `.dockerignore`: bổ sung `.git`, `node_modules`, `vendor`, `storage/logs/*`, `storage/framework/views/*`, `docs/`, `tests/`.
- **Lệnh kiểm thử build & chạy thử cục bộ `[Terminal CachyOS]`:**
  ```bash
  docker build -f Dockerfile.railway -t learnova-railway:local .
  docker run --rm -p 127.0.0.1:8088:8080 \
    -e PORT=8080 \
    -e APP_KEY="base64:$(openssl rand -base64 32)" \
    -e APP_URL=http://localhost:8088 \
    -e SESSION_DRIVER=array -e CACHE_STORE=array \
    -e ENABLE_SCHEDULER=false \
    learnova-railway:local
  ```
  Ở terminal khác:
  ```bash
  curl -fsS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8088/up
  curl -fsS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8088/login
  ```
- **Kết quả mong đợi & Xác minh:** Cả `/up` và `/login` trả `200`; không có lỗi permission trong stdout; `docker run --rm learnova-railway:local php -r 'echo ini_get("opcache.validate_timestamps");'` in `0`.
- **Lỗi thường gặp:** Nginx báo `bind() to 0.0.0.0:80 failed` → kiểm tra chưa xóa file `/etc/nginx/sites-enabled/default` mặc định của Debian.
- **Chi phí:** `$0`.
- **Điều kiện dừng:** Chỉ commit khi `Dockerfile.railway` build và phục vụ `/up` + `/login` thành công 100% ở local.
- [ ] `Dockerfile.railway` build sạch, `/up` & `/login` trả `200` trên CachyOS.

---

### Bước 4 — Bổ sung Seeder / Command tạo tài khoản Demo an toàn cho Production (không dùng Faker)

- **Mục đích:** Tạo nhanh tài khoản Admin, Instructor, Student và danh mục gốc trên Railway mà không dùng `LearnovaDemoSeeder` (bị chặn trên production và đòi thư viện `fakerphp/faker` thuộc `require-dev`).
- **Kiến thức cần hiểu:**
  - *Tại sao?* Khi deploy lần đầu lên MySQL trống trên Railway, bạn sẽ chưa có tài khoản Admin nào để đăng nhập `/admin`.
  - *Điều gì xảy ra nếu bỏ qua?* Phải gõ tay nhiều dòng PHP trong `php artisan tinker` dễ sai chính tả hoặc quên role/hash password.
  - *Phương án đơn giản hơn?* Chạy lệnh `php artisan tinker` một lần (trình bày sẵn ở Bước 20 bên dưới nếu bạn không muốn thêm file PHP mới vào repo).
- **Điều kiện trước khi thực hiện:** Quyết định chọn dùng `tinker` trực tiếp (0 thay đổi code) hoặc tạo 1 Artisan command `learnova:create-admin`.
- **Kết quả mong đợi:** Có quy trình tạo tài khoản demo rõ ràng, mật khẩu mạnh truyền qua biến hoặc nhập tay (không hardcode mật khẩu trong Git).
- **Chi phí:** `$0`.
- [ ] Đã chốt cách tạo tài khoản Admin/Instructor/Student trên production.

---

## PHẦN B — THIẾT LẬP RAILWAY, MYSQL 8.4 & AWS S3

### Bước 5 — Đăng ký tài khoản Railway & cài Railway CLI trên CachyOS

- **Mục đích:** Có tài khoản Railway liên kết GitHub và công cụ CLI để xem log, chạy lệnh trong container và backup DB.
- **Kiến thức cần hiểu:**
  - *Tại sao liên kết tài khoản GitHub thật?* Railway phân loại tài khoản GitHub đã xác minh lâu năm là **Full Trial** (được phép outbound tới AWS S3 & VNPay); tài khoản mới chưa xác minh có thể bị **Limited Trial** (chặn mạng outbound).
- **Thao tác `[Railway Dashboard]`:**
  1. Truy cập `https://railway.com` → **Login with GitHub** (dùng tài khoản GitHub đang có quyền trên `tienes607/Learnova`).
  2. Vào **Workspace Settings → Billing** kiểm tra trạng thái gói:
     - Gói **Trial** (tặng `$5` / 30 ngày, không cần thẻ, 1 GB RAM/service, always-on) đủ để dựng thử và kiểm chứng toàn bộ bước bên dưới.
     - Trước ngày bảo vệ đồ án hoặc khi hết 30 ngày Trial → nâng **Hobby (`$5/tháng`)** (cần thẻ Visa/Mastercard; bao gồm `$5` usage credit mỗi tháng, tối đa 5 GB Volume, 48 GB RAM, 72h Rollback).
- **Lệnh cài Railway CLI `[Terminal CachyOS]`:**
  ```bash
  # Cách 1: qua npm (đã có Node 20 trên máy)
  npm i -g @railway/cli
  # Hoặc cách 2: binary chính thức từ Railway
  # curl -fsSL https://railway.com/install.sh | sh

  railway --version
  railway login
  railway whoami
  ```
  - `railway login`: mở trình duyệt xác thực OAuth an toàn, lưu session cục bộ.
  - `railway whoami`: xác nhận tài khoản và workspace đang hoạt động.
- **Kết quả mong đợi & Xác minh:** `railway whoami` in đúng email/username của bạn; Billing hiển thị rõ gói Trial hoặc Hobby.
- **Lỗi thường gặp:** Limited Trial không kết nối được AWS S3 → cần nâng lên Hobby (`$5/tháng`).
- **Chi phí:** `$0` (Trial) hoặc `$5/tháng` (Hobby).
- [ ] Đăng nhập Railway Dashboard & `railway whoami` thành công.

---

### Bước 6 — Thiết lập cảnh báo & giới hạn chi phí (Cost Control) trên Railway

- **Mục đích:** Khóa trần chi phí **trước khi** bật bất kỳ service nào để không bao giờ bị tính tiền bất ngờ.
- **Kiến thức cần hiểu:**
  - *Cơ chế Railway Cost Control (`docs.railway.com/pricing/cost-control`):*
    - **Soft Limit (Custom Email Alert):** gửi email cảnh báo khi đạt ngưỡng (ví dụ `$4` hoặc `$5`), không tắt web.
    - **Hard Limit:** tối thiểu `$10`; gửi email cảnh báo tại 75%, 90%, 100%, và **tự động tắt toàn bộ workload** ở 100% (Volume vẫn được giữ nguyên).
  - *Bỏ qua sẽ bị gì?* Nếu MySQL chạy sai cấu hình RAM 1–2 GB cả tháng, hóa đơn có thể vượt `$15–20` mà bạn không hay biết.
- **Thao tác `[Railway Dashboard]` hoặc `[Railway CLI]`:**
  - Trên Dashboard: **Workspace Settings → Usage → Set Usage Limits** → đặt **Custom Email Alert = `$5`** và **Hard Limit = `$10`** (mức thấp nhất Railway cho phép).
  - Hoặc qua CLI `[Railway CLI]`:
    ```bash
    railway usage limit set --target workspace --soft 5 --hard 10
    ```
- **Kết quả mong đợi & Xác minh:** Trang **Usage** hiển thị rõ Soft Alert `$5` và Hard Limit `$10`.
- **Chi phí:** `$0`.
- [ ] Đã bật cảnh báo chi phí và trần cứng trên Railway.

---

### Bước 7 — Tạo Railway Project & Môi trường triển khai

- **Mục đích:** Tạo không gian gom toàn bộ các service của Learnova vào cùng 1 mạng riêng (`Private Network`).
- **Kiến thức cần hiểu:**
  - *Nằm ở đâu?* 1 **Project** = 1 hệ thống (`learnova`); bên trong có **Environment** (`production` mặc định). Các service trong cùng 1 Environment tự nhìn thấy nhau qua `<service>.railway.internal` với giá `$0`.
  - *Có nên tạo thêm Environment `staging` không?* Cho đồ án môn học, **KHÔNG cần tạo `staging` chạy 24/7** vì sẽ nhân đôi tiền RAM MySQL + Web. Thay vào đó, ở lần deploy thủ công đầu tiên (Bước 11), ta có thể nối tạm với nhánh `integration/learnova-complete` (hoặc tạo PR `#1` merge vào `main` trước), tắt Autodeploy trong lúc cấu hình, rồi mới bật Autodeploy + `Wait for CI` trên `main`.
- **Thao tác `[Railway Dashboard]`:**
  1. Bấm **+ New Project** → chọn **Empty Project**.
  2. Đổi tên project thành `learnova`.
  3. Kiểm tra góc trên bên trái đang chọn environment **`production`**.
  4. *(Tùy chọn)* Liên kết thư mục local với project bằng `[Railway CLI]`:
     ```bash
     railway link
     # Chọn workspace -> project "learnova" -> environment "production"
     ```
- **Kết quả mong đợi & Xác minh:** `railway status` in đúng `Project: learnova`, `Environment: production`.
- **Chi phí:** `$0` (chưa có service chạy).
- [ ] Đã tạo project `learnova` (environment `production`).

---

### Bước 8 — Tạo MySQL 8.4 Service, Persistent Volume & Private Networking

- **Mục đích:** Khởi tạo cơ sở dữ liệu MySQL **đúng phiên bản `8.4`**, có ổ đĩa bền vững, tối ưu RAM và **không mở cổng ra Internet**.
- **Kiến thức cần hiểu:**
  - *⚠️ Rủi ro chí mạng nếu dùng mặc định:* Template MySQL chính thức của Railway hiện dùng image **`mysql:9`** và cờ `--innodb-buffer-pool-size=1G`.
    - `mysql:9` đã **xóa toán tử `BINARY expr`**, khiến 3 migration của Learnova (`CHECK (BINARY currency = BINARY 'VND')`) **bị lỗi cú pháp** khi chạy `php artisan migrate`.
    - `--innodb-buffer-pool-size=1G` ngốn >1.1 GB RAM (~`$11/tháng` chỉ riêng MySQL) và gây OOM trên gói Trial/Free!
  - *Private Networking:* Railway tự gán `learnova-mysql.railway.internal:3306` (dual-stack IPv4+IPv6, mã hóa WireGuard, `$0` egress).
  - *Triggers:* Railway MySQL mặc định chạy user `root` và truyền `--disable-log-bin` → 4 MySQL triggers trong migration Learnova hoạt động bình thường không lỗi privilege 1419. (Nếu bạn tạo user không phải root hoặc bật binlog, thêm `--log-bin-trust-function-creators=1`.)
- **Thao tác `[Railway Dashboard]`:**
  1. Trong project `learnova`, bấm **+ Create** → **Database** → **Add MySQL** (chưa bấm Deploy ngay nếu đang ở Staged Changes, hoặc vào Settings chỉnh ngay).
  2. Đổi tên service thành **`learnova-mysql`**.
  3. Vào **Settings → Source → Image**: đổi từ `mysql:9` thành **`mysql:8.4`**.
  4. Vào **Settings → Deploy → Start Command**: đổi thành:
     ```text
     docker-entrypoint.sh mysqld --innodb-use-native-aio=0 --disable-log-bin --performance_schema=0 --innodb-buffer-pool-size=128M --max-connections=60 --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
     ```
  5. Vào **Settings → Deploy → Replica Limits**: đặt giới hạn **RAM = 512 MB** (hoặc `768 MB` trên Hobby), **CPU = 0.5 vCPU** để chống tràn bill.
  6. Vào tab **Variables**:
     - Kiểm tra `MYSQL_DATABASE` (có thể đổi thành `learnova`, mặc định là `railway` đều dùng được).
     - Giữ nguyên `MYSQL_ROOT_PASSWORD` (Railway tự sinh ngẫu nhiên 32 ký tự).
  7. Kiểm tra tab **Settings → Networking**:
     - **Private Networking:** ĐÃ BẬT (`learnova-mysql.railway.internal`).
     - **Public Networking / TCP Proxy:** **KHÔNG BẬT** (giữ tắt để bảo mật DB).
  8. Kiểm tra Volume đã tự gắn vào **`/var/lib/mysql`** (nếu chưa có, bấm **+ Add Volume** → Mount Path: `/var/lib/mysql`).
  9. Bấm **Deploy** / **Apply Changes**.
- **Kết quả mong đợi & Xác minh:**
  - Xem tab **Logs** của `learnova-mysql`: thấy dòng `ready for connections. Version: '8.4.x'` (xác nhận đúng **8.4**, không phải 9.x).
  - Tab **Metrics**: RAM thực dùng dao động khoảng `180–300 MB` (thấp hơn rất nhiều mức `1.1 GB` mặc định).
- **Lỗi thường gặp:**
  - Lỗi `Data Dictionary initialization failed` nếu đổi từ `mysql:9` xuống `mysql:8.4` **sau khi** MySQL 9 đã khởi tạo volume `/var/lib/mysql` → **Cách khắc phục:** xóa Volume cũ (khi chưa có dữ liệu), tạo Volume mới trống rồi deploy lại với `mysql:8.4`.
- **Chi phí:** ~$2.0–$3.0/tháng nếu chạy 24/7 (`~0.25 GB RAM`), hoặc gần `$0` nếu dừng service sau khi demo.
- [ ] `learnova-mysql` chạy đúng **MySQL 8.4**, có Volume `/var/lib/mysql`, không mở cổng Public, RAM ~250 MB.

---

### Bước 9 — Chuẩn bị AWS S3 & IAM User quyền tối thiểu cho Railway (Giai đoạn 5)

- **Mục đích:** Cho phép container Learnova trên Railway đọc/ghi Thumbnail, Video và PDF lên AWS S3 private một cách an toàn nhất trong giới hạn của Railway.
- **Kiến thức cần hiểu:**
  - *Tại sao không dùng AWS SSO token hay EC2 Instance Profile?*
    - SSO token (`learnova-dev`) hết hạn sau vài giờ → website sẽ sập S3 ngay sau khi token hết hạn.
    - EC2 Instance Profile (IMDSv2) chỉ tồn tại trên máy chủ AWS EC2; Railway chạy ngoài AWS nên không có IMDSv2.
    - **Tuyệt đối không dùng Root Access Key.**
  - *Tại sao KHÔNG cần sửa `config/filesystems.php`?* Đã xác minh trực tiếp trong `vendor/aws/aws-sdk-php/src/Credentials/CredentialProvider.php:81-98`: dù disk `course_thumbnails_s3` và `lesson_assets_s3` không khai báo `'key'`/`'secret'`, AWS SDK Default Credential Provider Chain luôn ưu tiên đọc biến môi trường OS `AWS_ACCESS_KEY_ID` và `AWS_SECRET_ACCESS_KEY` đầu tiên (và `php:8.3-fpm` đặt sẵn `clear_env = no`).
  - *Chọn Bucket nào? (Quyết định cần bạn duyệt):*
    - **Phương án 9A (Khuyến nghị — an toàn tuyệt đối):** Tạo 2 S3 bucket riêng cho demo Railway (`learnova-prod-thumbnails-138465306794`, `learnova-prod-lessons-138465306794`) ở `ap-southeast-1`, bật Block Public Access 4/4, `BucketOwnerEnforced`, SSE-S3 (`AES256`, `$0` phí KMS), Versioning, `DenyInsecureTransport` policy, và **Lifecycle rule** (hủy multipart upload lỗi sau 2 ngày, xóa noncurrent versions sau 30 ngày). Chi phí lưu trữ S3 chỉ `$0.025/GB/tháng` (vài trăm MB demo tốn `< $0.05/tháng`).
    - **Phương án 9B (Tạm dùng 2 bucket dev sẵn có `learnova-dev-thumbnails`, `learnova-dev-lesson-assets`):** Không cần tạo bucket mới, NHƯNG có rủi ro trộn lẫn file demo với dữ liệu dev và nếu xóa khóa học trên Railway sẽ xóa luôn object trên bucket dev. Chỉ chọn 9B nếu bạn chấp nhận tách biệt bằng cách không xóa dữ liệu dev và sẽ thêm lifecycle rule sau.
- **Thao tác `[AWS Console / AWS CLI]` (chỉ chạy sau khi bạn phê duyệt — hiện chưa thực thi):**
  1. *(Nếu chọn 9A)* Tạo 2 bucket S3 private ở `ap-southeast-1` + Block Public Access 4/4 + Encryption AES256 + `DenyInsecureTransport` + Lifecycle rule (abort multipart 2 ngày, expire noncurrent 30 ngày).
  2. Tạo **1 IAM User chuyên biệt** không có quyền đăng nhập Console: `learnova-railway-s3-runtime`.
  3. Gắn Inline Policy **quyền tối thiểu** chỉ trên đúng 2 bucket đã chọn (`<THUMB_BUCKET>` và `<LESSON_BUCKET>`):
     ```json
     {
       "Version": "2012-10-17",
       "Statement": [
         {
           "Sid": "LearnovaS3BucketMeta",
           "Effect": "Allow",
           "Action": ["s3:ListBucket", "s3:GetBucketLocation"],
           "Resource": [
             "arn:aws:s3:::<THUMB_BUCKET>",
             "arn:aws:s3:::<LESSON_BUCKET>"
           ]
         },
         {
           "Sid": "LearnovaS3ObjectRW",
           "Effect": "Allow",
           "Action": [
             "s3:GetObject",
             "s3:PutObject",
             "s3:PutObjectAcl",
             "s3:DeleteObject"
           ],
           "Resource": [
             "arn:aws:s3:::<THUMB_BUCKET>/*",
             "arn:aws:s3:::<LESSON_BUCKET>/*"
           ]
         }
       ]
     }
     ```
     *(Lưu ý: cần `s3:PutObjectAcl` vì `config/filesystems.php:69,83` truyền `'ACL' => 'bucket-owner-full-control'`.)*
  4. Tạo **1 Access Key** (Use case: *Application running outside AWS*), sao chép `AWS_ACCESS_KEY_ID` và `AWS_SECRET_ACCESS_KEY` để dán trực tiếp vào Railway Variables ở Bước 12 (**không lưu vào Git hay file dự án**).
  5. Ghi lịch nhắc **thu hồi & xóa IAM User + Access Key** ngay sau khi bảo vệ đồ án xong (xem `LEARNOVA_RAILWAY_RUNBOOK.md`).
- **Kết quả mong đợi & Xác minh:** `aws iam list-attached-user-policies` & `list-user-policies` xác nhận user chỉ có duy nhất 1 policy S3 trên đúng 2 bucket; không có quyền IAM/EC2/Billing/S3 khác.
- **Chi phí:** IAM User = `$0`; SSE-S3 (`AES256`) = `$0` (không dùng KMS nên không tốn `$1/tháng/key`); S3 storage `< 1 GB` ≈ `$0.02–$0.10/tháng`.
- [ ] Đã có 2 S3 bucket private (BPA 4/4, SSE-S3, `DenyInsecureTransport`) và IAM User quyền tối thiểu cho Railway.

---

### Bước 10 — Tạo Learnova Web Service & Kết nối GitHub Repository

- **Mục đích:** Tạo service chạy ứng dụng Laravel (`learnova-web`) nối với GitHub repository và gắn Volume lưu file cục bộ.
- **Thao tác `[Railway Dashboard]`:**
  1. Trong project `learnova`, bấm **+ Create** → **GitHub Repo** → chọn `tienes607/Learnova`.
  2. Đổi tên service thành **`learnova-web`**.
  3. **Tạm tắt Auto-Deploy / chưa Deploy ngay** để cấu hình đủ Build, Volume và Variables trước:
     - **Settings → Source → Branch:** chọn **`main`** *(lưu ý: nếu muốn test thử trên Railway trước khi merge PR `#1`, tạm chọn `integration/learnova-complete`, rồi đổi về `main` sau khi merge PR `#1`!)*.
     - **Settings → Build → Builder:** `Dockerfile` · **Dockerfile Path:** `Dockerfile.railway` (hoặc đặt biến `RAILWAY_DOCKERFILE_PATH=Dockerfile.railway`).
     - **Settings → Deploy → Pre-deploy Command:**
       ```bash
       php artisan migrate --force --no-interaction
       ```
       *(Chạy migration an toàn qua Private Network trước khi chuyển traffic; nếu lỗi → tự hủy deploy, bản cũ vẫn sống.)*
     - **Settings → Deploy → Healthcheck Path:** `/up` · **Healthcheck Timeout:** `180` giây.
     - **Settings → Deploy → Replica Limits:** đặt giới hạn **RAM = 512 MB – 1 GB**, **CPU = 1 vCPU**.
  4. Gắn **Railway Volume** cho `learnova-web`:
     - Bấm **+ Add Volume** → Mount Path: **`/var/www/storage`**.
     - *Tại sao cần Volume này?* Lưu bền vững ảnh biên nhận chuyển khoản (`storage/app/private/payout-evidence/...`), ảnh avatar Filament (`storage/app/public/avatars/...`), và thư mục tạm Livewire (`storage/app/private/livewire-tmp`) không bị mất khi redeploy.
- **Kết quả mong đợi:** Service `learnova-web` đã cấu hình sẵn sàng (chưa deploy cho tới khi điền xong Variables ở Bước 11–12).
- **Chi phí:** Volume `/var/www/storage` tính theo dung lượng **thực dùng** (`$0.15/GB/tháng` → vài chục MB tốn `< $0.02/tháng`).
- [ ] Đã tạo `learnova-web`, trỏ `Dockerfile.railway`, gắn Pre-deploy Command, Healthcheck `/up` và Volume `/var/www/storage`.

---

### Bước 11 — Bảng biến môi trường Production đầy đủ trên Railway (Giai đoạn 6)

Toàn bộ danh sách dưới đây đã được đối chiếu 100% với các file `config/*.php` trong repository. **Tuyệt đối không đặt giá trị thật vào Git.**

| Biến môi trường | Service | Mục đích | Giá trị / Nguồn | Secret? | Bắt buộc? |
|---|---|---|---|---|---|
| `APP_NAME` | `learnova-web` | Tên ứng dụng | `Learnova` | Không | Có |
| `APP_ENV` | `learnova-web` | Chế độ vận hành | `production` | Không | Có |
| `APP_DEBUG` | `learnova-web` | Tắt trang lỗi debug | `false` | Không | Có |
| `APP_KEY` | `learnova-web` | Mã hóa session, cookie & `payout_account` | Sinh 1 lần duy nhất (`base64:...`) bằng `php artisan key:generate --show` — **lưu backup an toàn ngoài Railway** | **CÓ** | **Có** |
| `APP_URL` | `learnova-web` | URL gốc HTTPS (cập nhật sau Bước 14) | `https://<ten-mien>.up.railway.app` | Không | **Có** |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `learnova-web` | Ngôn ngữ mặc định | `en` / `en` | Không | Nên có |
| `LOG_CHANNEL` / `LOG_LEVEL` | `learnova-web` | Đẩy log ra Railway Logs | `stderr` / `warning` *(hoặc `info` lúc debug)* | Không | Có |
| `DB_CONNECTION` | `learnova-web` | Driver CSDL | `mysql` | Không | Có |
| `DB_HOST` | `learnova-web` | Host Private MySQL | `${{learnova-mysql.RAILWAY_PRIVATE_DOMAIN}}` | Không | **Có** |
| `DB_PORT` | `learnova-web` | Cổng MySQL | `${{learnova-mysql.MYSQLPORT}}` (`3306`) | Không | **Có** |
| `DB_DATABASE` | `learnova-web` | Tên database | `${{learnova-mysql.MYSQLDATABASE}}` | Không | **Có** |
| `DB_USERNAME` | `learnova-web` | Tài khoản DB | `${{learnova-mysql.MYSQLUSER}}` | Không | **Có** |
| `DB_PASSWORD` | `learnova-web` | Mật khẩu DB | `${{learnova-mysql.MYSQLPASSWORD}}` | **CÓ** | **Có** |
| `SESSION_DRIVER` | `learnova-web` | Lưu session bền vững trong MySQL | `database` | Không | **Có** |
| `SESSION_LIFETIME` | `learnova-web` | Thời hạn session (phút) | `120` | Không | Có |
| `SESSION_SECURE_COOKIE` | `learnova-web` | Chỉ gửi cookie qua HTTPS | `true` | Không | **Có** |
| `SESSION_SAME_SITE` | `learnova-web` | Bảo vệ CSRF + tương thích redirect VNPay | `lax` | Không | Có |
| `CACHE_STORE` | `learnova-web` | Lưu cache & `withoutOverlapping` lock | `database` | Không | **Có** |
| `QUEUE_CONNECTION` | `learnova-web` | Chạy đồng bộ (0 async job) | `sync` | Không | Có |
| `FILESYSTEM_DISK` | `learnova-web` | Disk mặc định cho payout receipt / temp | `local` | Không | Có |
| `LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK` | `learnova-web` | Thư mục upload tạm Livewire | `local` | Không | Có |
| `AWS_ACCESS_KEY_ID` | `learnova-web` | Key IAM User `learnova-railway-s3-runtime` | Từ Bước 9 | **CÓ** | **Có** |
| `AWS_SECRET_ACCESS_KEY` | `learnova-web` | Secret IAM User `learnova-railway-s3-runtime` | Từ Bước 9 | **CÓ** | **Có** |
| `AWS_DEFAULT_REGION` | `learnova-web` | Region AWS S3 | `ap-southeast-1` | Không | **Có** |
| `AWS_BUCKET` | `learnova-web` | Bucket S3 thumbnail | `<THUMB_BUCKET>` | Không | **Có** |
| `AWS_LESSON_ASSETS_BUCKET` | `learnova-web` | Bucket S3 video/PDF bài học | `<LESSON_BUCKET>` | Không | **Có** |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `learnova-web` | Chuẩn virtual-hosted S3 | `false` | Không | Có |
| `COURSE_BASIC_ENABLED` | `learnova-web` | **Bật tính năng Instructor Course/Lesson** | **`true`** *(mặc định `false` sẽ trả 503!)* | Không | **Có** |
| `COURSE_THUMBNAIL_DISK` | `learnova-web` | Disk lưu thumbnail | `course_thumbnails_s3` | Không | **Có** |
| `COURSE_THUMBNAIL_DELIVERY` | `learnova-web` | Cách phát thumbnail | `stream` | Không | Có |
| `LESSON_ASSET_DISK` | `learnova-web` | Disk lưu video/PDF | `lesson_assets_s3` | Không | **Có** |
| `LESSON_VIDEO_MAX_KB` / `LESSON_DOCUMENT_MAX_KB` | `learnova-web` | Giới hạn dung lượng upload | `512000` / `20480` | Không | Có |
| `LESSON_VIDEO_URL_TTL_SECONDS` / `LESSON_DOCUMENT_URL_TTL_SECONDS` | `learnova-web` | Thời hạn Presigned URL (giây) | `900` / `300` | Không | Có |
| `LESSON_PROGRESS_HEARTBEAT_SECONDS` | `learnova-web` | Chu kỳ gửi tiến độ video (giây) | `15` | Không | Có |
| `VNPAY_TMN_CODE` | `learnova-web` | Mã merchant VNPay Sandbox (8 ký tự) | Tài khoản VNPay Sandbox của nhóm | Không | Nếu demo VNPay |
| `VNPAY_HASH_SECRET` | `learnova-web` | Khóa ký HMAC-SHA512 VNPay Sandbox | Tài khoản VNPay Sandbox của nhóm | **CÓ** | Nếu demo VNPay |
| `VNPAY_CALLBACK_BASE_URL` | `learnova-web` | Base URL HTTPS nhận Return/IPN VNPay | `https://<ten-mien>.up.railway.app` | Không | Nếu demo VNPay |
| `PAYOUT_SANDBOX_SOURCE_ACCOUNTS` | `learnova-web` | Tài khoản nguồn chuyển khoản demo | `demo-bank-source` | Không | Nếu demo Payout |
| `MAIL_MAILER` (+ `MAIL_HOST/PORT/USERNAME/PASSWORD/FROM_ADDRESS`) | `learnova-web` | Gửi email reset password & **mã xác nhận payout** | `smtp` (Resend / Mailtrap / Brevo miễn phí) — *lưu ý: `log` bị chặn khi xác nhận manual payout ở production (`ManageInstructorPayouts:137`)* | **CÓ** (password) | Có nếu demo Payout |
| `ENABLE_SCHEDULER` | `learnova-web` | Bật `php artisan schedule:work` trong `supervisord` | `true` *(đặt `false` nếu tách sang service thứ 3 `learnova-scheduler`)* | Không | Có |
| `RAILWAY_DOCKERFILE_PATH` | `learnova-web` | Đường dẫn Dockerfile | `Dockerfile.railway` | Không | Có |

> **Tuyệt đối KHÔNG đặt:** `AWS_PROFILE`, `AWS_SESSION_TOKEN` (vì sẽ ghi đè hoặc làm hỏng xác thực IAM của Railway).

---

### Bước 12 — Sinh `APP_KEY`, nhập Variables & Generate Public Domain (HTTPS)

- **Mục đích:** Nạp đầy đủ biến môi trường và lấy tên miền HTTPS công khai từ Railway.
- **Lệnh sinh `APP_KEY` cục bộ `[Terminal CachyOS]`:**
  ```bash
  docker compose exec -T app php artisan key:generate --show
  ```
  - Lưu giá trị `base64:...` vào trình quản lý mật khẩu cá nhân (tuyệt đối không lưu trong repo).
- **Thao tác `[Railway Dashboard]`:**
  1. Vào `learnova-web` → **Settings → Networking → Public Networking** → bấm **Generate Domain**.
  2. Railway cấp ngay tên miền HTTPS dạng `https://learnova-web-production-xxxx.up.railway.app` (chứng chỉ Let's Encrypt tự động, gia hạn tự động).
  3. Vào tab **Variables** của `learnova-web` → bấm **Raw Editor** hoặc thêm từng biến theo bảng Bước 11 (nhớ điền đúng domain vừa tạo vào `APP_URL` và `VNPAY_CALLBACK_BASE_URL`).
  4. Kiểm tra các biến tham chiếu `${{learnova-mysql.RAILWAY_PRIVATE_DOMAIN}}` đã hiển thị xem trước hợp lệ (màu tím/xanh của Railway Reference Variable).
- **Kết quả mong đợi:** Đủ biến môi trường, không lỗi Reference Variable, có domain HTTPS.
- **Chi phí:** Domain `*.up.railway.app` + SSL = **`$0`**.
- [ ] Đã sinh `APP_KEY`, cấu hình đủ Variables và cấp domain HTTPS.

---

### Bước 13 — Deploy lần đầu, kiểm tra Build Logs, Pre-deploy Migration & Healthcheck

- **Mục đích:** Build Docker image trên Railway, chạy 37 migrations lên MySQL 8.4 và đưa website online lần đầu.
- **Thao tác `[Railway Dashboard]`:**
  1. Bấm **Deploy** (hoặc **Apply Changes**) trên `learnova-web`.
  2. Mở tab **Deployments** → bấm vào deployment mới nhất và theo dõi lần lượt 3 tab log:
     - **Build Logs:** xác nhận Stage 1 (`npm run build`), Stage 2 (`composer install --no-dev`), Stage 3 (`php-fpm` + `nginx` + `supervisord`) hoàn tất.
     - **Pre-deploy Logs:** xác nhận chạy `php artisan migrate --force --no-interaction` và thấy tất cả **37 migrations** báo `DONE` (bao gồm cả 2 migration có `TRIGGER` và 3 migration có `BINARY currency = BINARY 'VND'`).
     - **Deploy Logs:** xác nhận `php artisan optimize` thành công (config, events, routes, views, blade-icons, filament), `supervisord` khởi chạy `php-fpm`, `nginx`, `scheduler`, và Railway báo **Healthcheck `/up` passed (200 OK)**.
- **Lệnh kiểm tra `[Terminal CachyOS]`:**
  ```bash
  URL="https://<ten-mien>.up.railway.app"
  curl -fsS -I "$URL/up"
  curl -fsS -o /dev/null -w '/login HTTP=%{http_code}\n' "$URL/login"
  curl -fsS -o /dev/null -w '/ HTTP=%{http_code}\n' "$URL/"
  ```
- **Kết quả mong đợi & Xác minh:** `/up` trả `200`, `/` trả `200`, `/login` trả `200`, có header HTTPS hợp lệ; mở bằng trình duyệt không lỗi CSS/JS trên DevTools Console.
- **Lỗi thường gặp:**
  - Pre-deploy lỗi `BINARY` → quên đổi MySQL về `8.4` (quay lại Bước 8).
  - Healthcheck fail 502 → xem Deploy Logs (kiểm tra Nginx có lắng nghe đúng `$PORT` không).
  - `/login` trả 500 `No application encryption key` → kiểm tra lại `APP_KEY`.
- **Chi phí:** Build trên Railway = `$0`; compute bắt đầu tính theo phút từ khi container chạy.
- [ ] Build, 37 migrations, `optimize`, Healthcheck `/up` và trang `/login` đều PASS.

---

### Bước 14 — Tạo tài khoản Demo an toàn cho 3 vai trò (Admin, Instructor, Student)

- **Mục đích:** Tạo dữ liệu tài khoản thật (mật khẩu mạnh) trên MySQL production mà **không chạy `LearnovaDemoSeeder`**.
- **Kiến thức cần hiểu:**
  - *Tại sao không dùng mật khẩu yếu (`password`, `123456`)?* Website đang mở công khai trên Internet cho giảng viên truy cập; mật khẩu yếu trên tài khoản Admin dễ bị dò quét tự động.
  - *Tại sao dùng `railway ssh`?* Chạy trực tiếp bên trong container đang chạy trên Railway, có sẵn Private Network tới MySQL.
- **Lệnh thực hiện `[Railway CLI]` → `[Railway Container]`:**
  ```bash
  railway ssh --service learnova-web
  ```
  Bên trong container (`[Railway Container]`):
  ```bash
  php artisan tinker --execute '
    $admin = App\Models\User::firstOrCreate(
      ["email" => "admin@learnova.demo"],
      ["name" => "Learnova Admin", "password" => Illuminate\Support\Facades\Hash::make("<STRONG_ADMIN_PASSWORD>")]
    );
    $admin->forceFill(["role" => "admin", "status" => "active", "email_verified_at" => now()])->save();

    $inst = App\Models\User::firstOrCreate(
      ["email" => "instructor@learnova.demo"],
      ["name" => "Giang vien Demo", "password" => Illuminate\Support\Facades\Hash::make("<STRONG_INST_PASSWORD>")]
    );
    $inst->forceFill(["role" => "instructor", "status" => "active", "email_verified_at" => now()])->save();

    $stud = App\Models\User::firstOrCreate(
      ["email" => "student@learnova.demo"],
      ["name" => "Hoc vien Demo", "password" => Illuminate\Support\Facades\Hash::make("<STRONG_STUD_PASSWORD>")]
    );
    $stud->forceFill(["role" => "student", "status" => "active", "email_verified_at" => now()])->save();

    App\Models\Category::firstOrCreate(["slug" => "lap-trinh-web"], ["name" => "Lap trinh Web", "is_active" => true]);
    echo "Seeded 3 accounts + 1 category OK\n";
  '
  ```
- **Kết quả mong đợi & Xác minh:** Đăng nhập thành công trên trình duyệt vào `/admin` (tài khoản Admin), `/instructor` (tài khoản Instructor) và `/` (tài khoản Student).
- **Chi phí:** `$0`.
- [ ] Đã tạo đủ 3 tài khoản vai trò + danh mục gốc và đăng nhập thành công qua HTTPS.

---

### Bước 15 — Xác minh Laravel Scheduler (`orders:expire`) hoạt động đúng mỗi phút

- **Mục đích:** Đảm bảo đơn hàng quá hạn 60 phút tự động chuyển sang `expired` theo đúng nghiệp vụ `routes/console.php:11-15`.
- **Kiến thức cần hiểu:**
  - *Tại sao không dùng Railway Cron Jobs?* Tài liệu chính thức Railway (`docs.railway.com/cron-jobs`) giới hạn chu kỳ tối thiểu **5 phút** (`*/5 * * * *`), không thể chạy mỗi phút.
  - *Cách hoạt động:* `supervisord` chạy `php artisan schedule:work` (nếu gộp trong `learnova-web`, `ENABLE_SCHEDULER=true`) hoặc service thứ 3 `learnova-scheduler` chạy Start Command `php artisan schedule:work`. Cờ `->withoutOverlapping()` khóa bằng bảng `cache_locks` trong MySQL (`CACHE_STORE=database`) nên không bao giờ chạy trùng.
- **Lệnh kiểm tra `[Railway Container]`:**
  ```bash
  php artisan schedule:list
  supervisorctl status
  ```
- **Kết quả mong đợi & Xác minh:**
  - `php artisan schedule:list` hiện `orders:expire` với chu kỳ `* * * * *` (Next Due: trong vòng 60 giây).
  - `supervisorctl status` hiện cả `php-fpm`, `nginx`, `scheduler` ở trạng thái `RUNNING`.
  - Trong Railway Deploy Logs thấy log `Running ['artisan' orders:expire]` mỗi phút (không báo lỗi kết nối DB/cache).
- **Lưu ý chi phí quan trọng:** Vì `schedule:work` truy vấn MySQL mỗi phút, nếu để chạy 24/7 thì Railway Serverless Sleep **sẽ không ngủ được**. Xem `LEARNOVA_RAILWAY_COST_ANALYSIS.md` cách tạm dừng ngoài giờ demo.
- [ ] `orders:expire` chạy đúng mỗi phút, không lỗi, không overlap.

---

## PHẦN C — HOÀN THIỆN CI/CD END-TO-END (GIAI ĐOẠN 8)

### Bước 16 — Merge nhánh chuẩn bị vào `integration/learnova-complete` & Merge PR `#1` vào `main`

- **Mục đích:** Đưa toàn bộ code hoàn chỉnh (bao gồm `Dockerfile.railway` + `trustProxies`) qua đúng quy trình Pull Request → CI PASS → Merge `main`.
- **Thao tác `[Terminal CachyOS]` + `[GitHub UI]` (chỉ thực hiện sau khi bạn duyệt):**
  1. Gộp `feat/railway-deployment-prep` vào `integration/learnova-complete` (`--no-ff`), chạy full test local (`Pest` + `Node` + `Pint` + `gitleaks`), push lên `origin/integration/learnova-complete`.
  2. Chờ GitHub Actions trên **PR `#1`** (`integration/learnova-complete` → `main`) hoàn thành **100% SUCCESS** (`quality`, `secrets`, `ci`).
  3. Chuyển PR `#1` từ Draft sang Ready (`gh pr ready 1`), review diff, và merge vào `main` bằng **Create a merge commit** (D10 — **không** push thẳng vào `main`).
  4. Theo dõi workflow `CI/CD` chạy tự động trên `on: push` của `main`:
     - `quality`: PASS
     - `secrets`: PASS
     - `ci`: PASS
     - **`publish`: PASS** → đẩy image riêng tư lên `ghcr.io/tienes607/learnova:app-<SHA>` và `:web-<SHA>`!
- **Kết quả mong đợi & Xác minh:** Trong tab **Packages** của repo trên GitHub xuất hiện package private `learnova` với đúng 2 tag `app-<SHA>` và `web-<SHA>`.
- **Chi phí:** `$0`.
- [ ] PR `#1` đã merge sạch vào `main`; job `publish` chạy thành công lần đầu.

---

### Bước 17 — Kích hoạt Railway `Wait for CI` trên nhánh `main`

- **Mục đích:** Đảm bảo Railway **CHỈ** tự động triển khai commit mới trên `main` sau khi GitHub Actions CI hoàn toàn PASS — **tuyệt đối không deploy khi CI FAIL**.
- **Kiến thức cần hiểu:**
  - *Cơ chế `Wait for CI` (`docs.railway.com/deployments/github-autodeploys`):*
    - Hoạt động với workflow có trigger `on: push` trên nhánh `main` (file `.github/workflows/ci.yml` của Learnova **đã có sẵn** `on.push.branches: [main, 'integration/**']` và `cancel-in-progress: ${{ github.ref != 'refs/heads/main' }}` — tức là **không bao giờ hủy** run trên `main`!).
    - Khi có commit mới trên `main`, Railway tạo deployment ở trạng thái **`WAITING`** cho tới khi toàn bộ GitHub Actions workflows trên commit đó báo `SUCCESS`.
    - Nếu bất kỳ workflow nào `FAILED` → Railway tự động **SKIP** deployment đó, phiên bản cũ vẫn phục vụ bình thường.
  - *Phân biệt rõ để trả lời giảng viên:*
    - **Continuous Integration (CI):** GitHub Actions (`quality`, `secrets`, `ci`).
    - **Continuous Delivery (CD - Delivery):** GitHub Actions (`publish` đẩy Docker image có tag commit SHA lên GHCR/Docker Hub).
    - **Continuous Deployment (CD - Deployment):** Railway (`Wait for CI` → Build → Pre-deploy migrate → Healthcheck `/up` → Website Online).
- **Thao tác `[Railway Dashboard]`:**
  1. Vào `learnova-web` → **Settings → Source**:
     - Branch: **`main`**.
     - Bật **Wait for CI**: **ON**.
  2. *(Kiểm tra quyền GitHub App)* Nếu Railway nhắc cập nhật quyền GitHub App để đọc Check Suites → bấm **Approve** trên GitHub.
  3. Kiểm tra **Concurrency:** Vì `ci.yml` đã đặt `cancel-in-progress: false` cho `main`, mọi commit liên tiếp trên `main` đều chạy đủ CI và không gây hủy nhầm `Wait for CI`.
- **Diễn tập minh chứng CI/CD đầy đủ cho buổi bảo vệ (Bước demo #7 của giảng viên):**
  1. Tạo nhánh nhỏ `feat/demo-cicd-badge` (ví dụ cập nhật dòng link demo trong `README.md`).
  2. Mở Pull Request → `main` → chụp ảnh GitHub Actions CI chạy xanh trên PR.
  3. Merge PR → `main` → chụp ảnh:
     - GitHub Actions `push` trên `main` chạy xanh cả 4 job (`quality`, `secrets`, `ci`, `publish`).
     - Railway Deployment chuyển từ `WAITING` (chờ CI) → `BUILDING` → `DEPLOYING` (Pre-deploy migrate) → `SUCCESS` với đúng commit SHA.
     - Website cập nhật trực tuyến không gián đoạn.
- **Xác định chính xác commit SHA đang chạy trên production:** Xem trực tiếp trên Railway Dashboard → `learnova-web` → **Deployments** (hiển thị commit SHA & message), hoặc đọc biến hệ thống `RAILWAY_GIT_COMMIT_SHA` bên trong container (`railway ssh --service learnova-web -- printenv RAILWAY_GIT_COMMIT_SHA`).
- **Chi phí:** `$0`.
- [ ] Đã bật `Wait for CI` trên `main` và diễn tập thành công luồng `Feature → PR → CI → Merge → Publish → Railway Deploy`.

---

## PHẦN D — CHECKLIST KIỂM THỬ SAU DEPLOYMENT (GIAI ĐOẠN 10)

> **Nguyên tắc:** Không dùng thẻ thật / giao dịch tiền thật — chỉ dùng **VNPay Sandbox** và tài khoản demo đã tạo ở Bước 14. Mở **DevTools (F12) → Console & Network** trong suốt quá trình kiểm thử.

### 1. Authentication & Security
| ID | Test Case | Điều kiện trước | Các bước thực hiện | Kết quả mong đợi | Cách kiểm tra | Xử lý nếu thất bại |
|---|---|---|---|---|---|---|
| T-AUTH-01 | Đăng ký & Đăng nhập & Đăng xuất | Đang ở trang `/register` qua `https://` | Đăng ký học viên mới → đăng xuất → đăng nhập lại | Vào được `/`, session lưu trong MySQL, cookie có cờ `Secure` & `HttpOnly` | DevTools → Application → Cookies; `SELECT COUNT(*) FROM sessions` ≥ 1 | Kiểm tra `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `trustProxies` |
| T-AUTH-02 | CSRF & HTTPS | Truy cập `http://<domain>/login` (không có `s`) | Gõ `http://` trên trình duyệt và submit form login | Tự redirect `301` sang `https://`; submit form không bị lỗi `419` | Network tab thấy `301` → `https://`, POST `/login` trả `302` | Kiểm tra `APP_URL=https://...`, `URL::forceScheme('https')` |
| T-AUTH-03 | Phân quyền 3 vai trò | Đã đăng nhập Student | Truy cập trực tiếp `/admin` và `/instructor` | Bị chặn `403` (hoặc redirect về login panel tương ứng), không lộ dữ liệu quản trị | Kiểm tra HTTP status & giao diện | Kiểm tra `role` của user và Policy/Middleware |

### 2. Instructor
| ID | Test Case | Điều kiện trước | Các bước thực hiện | Kết quả mong đợi | Cách kiểm tra | Xử lý nếu thất bại |
|---|---|---|---|---|---|---|
| T-INST-01 | Tạo & sửa khóa học + Upload Thumbnail S3 | Đăng nhập Instructor, `COURSE_BASIC_ENABLED=true` | Vào `/instructor` → tạo khóa học mới → upload ảnh PNG/JPG (<5 MB) | Lưu khóa học thành công; thumbnail hiển thị rõ trên danh sách & catalog | Kiểm tra object mới trong S3 `<THUMB_BUCKET>`; Network tab `GET .../thumbnail` trả `200` | Kiểm tra `COURSE_BASIC_ENABLED=true`, `AWS_BUCKET`, quyền IAM `s3:PutObject` & `s3:PutObjectAcl` |
| T-INST-02 | Quản lý Curriculum + Upload Video & PDF S3 | Đã có khóa học Draft | Tạo Section → tạo Lesson → upload 1 video MP4 (10–50 MB) + 1 PDF (<20 MB) | Upload hoàn tất, hiện dung lượng & thời lượng, không lỗi `413`/`504`/`403` | Kiểm tra object mới trong S3 `<LESSON_BUCKET>`; Livewire response `200` | Kiểm tra `client_max_body_size 520M`, `upload_max_filesize=512M`, `trustProxies`, tốc độ mạng upload (<5 phút) |
| T-INST-03 | Course Publication & Course Revision | Khóa học đủ tiêu chí (1+ section, 1+ bài có video) | Vào trang Publication → bấm Gửi duyệt (`v1`) → sau khi Admin từ chối/duyệt, tạo bản sửa `v2` | Chuyển trạng thái `pending_review` đúng nghiệp vụ; hiển thị lịch sử submission/revision | Kiểm tra trạng thái khóa học và thông báo | Xem Railway Deploy Logs kiểm tra `CoursePublicationValidator` |

### 3. Admin
| ID | Test Case | Điều kiện trước | Các bước thực hiện | Kết quả mong đợi | Cách kiểm tra | Xử lý nếu thất bại |
|---|---|---|---|---|---|---|
| T-ADM-01 | Admin Dashboard & Quản lý người dùng | Đăng nhập Admin tại `/admin` | Mở Dashboard, bảng Users, khóa/mở khóa 1 tài khoản test | Biểu đồ/KPI hiển thị không lỗi JS; tài khoản bị suspend không vào được trang học | DevTools Console 0 error; đăng nhập bằng user bị suspend bị chặn | Kiểm tra asset Filament (`public/js/filament`, `public/css/filament`) đã build trong image |
| T-ADM-02 | Admin Preview & Duyệt khóa học | Có khóa học `pending_review` từ T-INST-03 | Mở trang Review → bấm Admin Preview xem nội dung revision → Phê duyệt (Approve) | Khóa học chuyển `published`, xuất hiện trên trang chủ Student | Mở `/` kiểm tra khóa học hiển thị công khai | Xem logs và kiểm tra `published_revision_id` |

### 4. Student
| ID | Test Case | Điều kiện trước | Các bước thực hiện | Kết quả mong đợi | Cách kiểm tra | Xử lý nếu thất bại |
|---|---|---|---|---|---|---|
| T-STU-01 | Khám phá & Đăng ký khóa học miễn phí | Đăng nhập Student, có khóa học đã `published` | Xem `/courses` → mở chi tiết → đăng ký học → vào `/learn/{slug}` | Vào được trang học, thấy danh sách section/bài học | Kiểm tra có bản ghi `enrollments` & `enrollment_grants` | Kiểm tra quyền truy cập và `published_revision_id` |
| T-STU-02 | Phát Video, Tua Video (Range 206), Xem PDF & Tiến độ 90% | Đang ở trang học có video + PDF | Bấm Play video → tua tới giữa/cuối video → mở tài liệu PDF → xem đạt ≥90% / hết video | Video tải trực tiếp từ S3 (`206 Partial Content`), tua mượt; PDF mở được; heartbeat 15s trả `200`; nút hoàn thành mở ở ≥90% hoặc tự hoàn thành khi `ended` | Network tab kiểm tra URL S3 presigned `206` và `POST /progress`, `POST /complete` trả `200` | Kiểm tra S3 presigned TTL, IAM `s3:GetObject`, đồng hồ container (UTC) |
| T-STU-03 | Thu hồi quyền học (Revoked Grant) | Học viên đang học 1 khóa học | Admin thu hồi `EnrollmentGrant` → học viên tải lại `/learn/{slug}` | Trả về `403` kèm thông báo; không phát được video/PDF của bài học | Kiểm tra HTTP `403` và không gọi được `/media-url` | Kiểm tra `LearningAuthorization` policy |

### 5. Finance & Payment (Sandbox)
| ID | Test Case | Điều kiện trước | Các bước thực hiện | Kết quả mong đợi | Cách kiểm tra | Xử lý nếu thất bại |
|---|---|---|---|---|---|---|
| T-PAY-01 | Checkout VNPay Sandbox & Callback/IPN | Đã cấu hình `VNPAY_*` Sandbox, có khóa học có giá + RevenuePolicy | Student bấm mua khóa học → thanh toán bằng thẻ test VNPay Sandbox → quay lại Return URL | Đơn hàng chuyển `paid`, tự cấp `EnrollmentGrant`, phân bổ doanh thu cho Instructor | Kiểm tra bảng `orders`, `payments`, `payment_notifications`, `revenue_allocations` | Kiểm tra `VNPAY_CALLBACK_BASE_URL=https://...`, `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, log IPN |
| T-PAY-02 | Đơn hàng hết hạn (`orders:expire`) | Tạo 1 đơn hàng mới nhưng **không thanh toán** | Chờ quá 60 phút (hoặc kiểm tra log scheduler chạy mỗi phút) | `orders:expire` tự chuyển đơn hàng từ `pending` → `expired` | Kiểm tra Railway Logs thấy `orders:expire` và trạng thái đơn hàng trong DB | Kiểm tra `supervisorctl status` (service `scheduler` phải `RUNNING`) |
| T-PAY-03 | Payout & Upload ảnh biên nhận | Instructor có số dư khả dụng + tài khoản ngân hàng; đã cấu hình SMTP | Admin tạo lệnh payout → gửi mã xác nhận → upload ảnh biên nhận PNG → xác nhận → bấm tải lại biên nhận | Xác nhận thành công; file lưu trong `/var/www/storage/app/private/payout-evidence/...`; tải lại được ảnh | Kiểm tra file tồn tại trên Volume sau khi **Redeploy** `learnova-web` | Nếu báo lỗi mailer → kiểm tra `MAIL_MAILER=smtp` (không dùng `log`); nếu mất file sau redeploy → kiểm tra Volume `/var/www/storage` |

### 6. Infrastructure & Vận hành
| ID | Test Case | Điều kiện trước | Các bước thực hiện | Kết quả mong đợi | Cách kiểm tra | Xử lý nếu thất bại |
|---|---|---|---|---|---|---|
| T-INF-01 | Kiểm tra truy cập từ thiết bị khác (4G/điện thoại) | Đã deploy xong | Tắt WiFi máy tính hoặc dùng điện thoại 4G mở `https://<domain>.up.railway.app` | Tải nhanh, biểu tượng ổ khóa HTTPS hợp lệ, không phụ thuộc laptop cá nhân | Kiểm tra trên điện thoại khác mạng | Kiểm tra Public Domain trên Railway |
| T-INF-02 | Dữ liệu & File tồn tại sau Redeploy | Đã có dữ liệu khóa học + user + ảnh biên nhận | Bấm **Redeploy** trên `learnova-web` → chờ xanh lại | Toàn bộ dữ liệu MySQL, session đăng nhập, ảnh biên nhận (Volume) và video S3 **còn nguyên 100%** | Đăng nhập lại, kiểm tra DB và tải lại biên nhận | Kiểm tra mount path Volume `/var/lib/mysql` và `/var/www/storage` |
| T-INF-03 | Private S3 & Private MySQL | Hệ thống đang chạy | (1) Gọi trực tiếp URL S3 không ký (`https://<bucket>.s3.ap-southeast-1.amazonaws.com/<key>`); (2) Kiểm tra Railway Networking của `learnova-mysql` | (1) Trả **`403 AccessDenied`**; (2) `learnova-mysql` không có Public Domain/TCP Proxy | `curl -I` trả `403`; Railway Dashboard xác nhận Private-only | Kiểm tra S3 Block Public Access 4/4; tắt TCP Proxy trên MySQL |
| T-INF-04 | Backup MySQL & Xem Metrics/Logs | Hệ thống đang chạy | Chạy quy trình backup trong `LEARNOVA_RAILWAY_RUNBOOK.md` và mở tab Metrics | Tạo được file `.sql.gz` hợp lệ (`gzip -t` OK); RAM Web + MySQL trong ngưỡng dự toán | Kiểm tra kích thước file backup & biểu đồ RAM/CPU | Xem mục Troubleshooting trong `LEARNOVA_RAILWAY_RUNBOOK.md` |
