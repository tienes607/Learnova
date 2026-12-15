# Learnova — Kế Hoạch Triển Khai Railway & Hoàn Thiện CI/CD

> **Trạng thái:** `PROPOSED` (Chỉ kiểm toán, nghiên cứu và lập kế hoạch — chưa sửa code, chưa push, chưa tạo tài nguyên cloud)
> **Ngày lập kế hoạch:** `14/12/2026`
> **Skills đã kiểm tra & áp dụng:**
> - **Có sẵn & đã kích hoạt:** `laravel-best-practices`, `testing-best-practices` (kèm `tailwindcss-development`, `fluxui-development`, `volt-development` hiện diện trong `.agents/skills/`).
> - **Không cài đặt trong môi trường này (không tự giả định):** không có skill riêng tên `docker`, `railway`, `security`, `devops` hay `cloud-deployment`; mọi thông tin Railway/Docker/Security được xác minh trực tiếp qua source code, CLI và tài liệu chính thức.

---

## 1. Xác minh trạng thái thực tế của Repository (Phase 0)

| Hạng mục | Thông tin đầu vào | Thực tế kiểm chứng (`14/12/2026`) | Trạng thái |
|---|---|---|---|
| **Nhánh tích hợp & HEAD** | `integration/learnova-complete` @ `1e9a446` | Khớp 100% (`1e9a446`, đã push lên `origin`, working tree sạch ngoài `docs/devops/` untracked) | `VERIFIED` |
| **Nhánh backup & gốc** | Đã có backup, chưa merge `main` | 7 nhánh `backup/*` nguyên vẹn; `main` local `af2fd13`, `origin/main` `d335d17`; PR `#1` vẫn `OPEN` + `DRAFT` | `VERIFIED` |
| **Độ lệch mới với `origin/AdminDashboard`** | Đã merge `5503997` (`95682fc`) | ⚠️ **Phát hiện mới:** `origin/AdminDashboard` vừa có thêm **3 commit mới** (`e1ac693`, `e280927`, `d7636fd` lúc 22:28–23:32 ngày 14/12) liên quan VNPAY reconciliation & payout refactor — cả 3 đều **FAIL CI** (chưa có fix `1e9a446`). Cần đồng bộ lại trước khi merge `main` | `PENDING` |
| **CI/CD #15 (`49323750644` PR / `49323728719` push)** | Success (~9m02s) | Khớp (`9m02s` PR, `8m52s` push): `quality` PASS (nhưng 2 bước `composer audit` & `npm audit` có **`continue-on-error: true`**), `secrets` (Gitleaks) PASS, `ci` PASS (**978/978 Pest**, 8,298 assertions, `package-release.sh`, `test-release.sh` Newman 3/3 + k6 60/60, **Trivy `--exit-code 0` report-only**), **`publish` SKIPPED** (đúng thiết kế vì chưa push `main`) | `VERIFIED` *(có điều kiện)* |
| **Authentication (sai lệch tech stack)** | Ghi "Laravel Fortify" | **Sai lệch nhỏ:** `composer.json` **không cài `laravel/fortify`**. Ứng dụng dùng custom controllers trong `app/Http/Controllers/Auth/*` + `routes/auth.php` + Laravel Web Session | `VERIFIED` |
| **Scheduled Task** | `orders:expire` mỗi phút | Khớp: `routes/console.php:11-15` (`everyMinute()->withoutOverlapping()`), thêm `inspire` (`hourly()`) | `VERIFIED` |
| **Lỗi hook `prowl: command not found`** | Cần kiểm tra | **Ngoài repository:** không có thư mục `.claude/` trong repo; lỗi đến từ `~/.claude/skills/prowl/hooks/hooks.json` trên máy cá nhân CachyOS — không ảnh hưởng CI hay Railway | `VERIFIED` |
| **AWS hiện tại** | 2 S3 dev buckets, SSO OK | `Account 138465306794`, `ap-southeast-1`, 0 IAM user, 0 EC2/ECR/OIDC, 2 dev buckets (`learnova-dev-thumbnails`, `learnova-dev-lesson-assets`), chi tiêu tháng `$0.929` | `VERIFIED` |

---

## 2. Kết quả kiểm toán toàn bộ Repository (Giai đoạn 1 — 20 hạng mục)

| # | Thành phần | Hiện trạng | Tương thích Railway | Hành động | Rủi ro | Bằng chứng |
|---|---|---|---|---|---|---|
| 1 | Cấu trúc Docker Dev (`Dockerfile`, `docker-compose.yml`) | PHP 8.3-fpm + Nginx Alpine + MySQL 8.4 | Không chạy trực tiếp Compose trên Railway | **KEEP** (chỉ dùng cho dev local) | Thấp | `Dockerfile`, `docker-compose.yml` |
| 2 | Dockerfile Production (`docker/Dockerfile.release`) | Yêu cầu `release.tar.gz` tạo sẵn từ `.github/scripts/package-release.sh` và tách 2 target `app`/`web` | **Không build trực tiếp được từ Git trên Railway** | **KEEP** (cho CI `test-release.sh`) + **tạo mới `Dockerfile.railway`** (multi-stage tự build) | Trung bình | `docker/Dockerfile.release:1-17` |
| 3 | Kết nối Nginx ↔ PHP-FPM (`docker/nginx/conf.d/app.conf`) | `listen 80;`, `fastcgi_pass app:9000;`, `client_max_body_size 520M`, `fastcgi_read_timeout 300s` | Cần bind `0.0.0.0:$PORT` và `127.0.0.1:9000` (nếu gộp 1 container) | **MODIFY** (tạo template `docker/railway/nginx.conf.template` dùng `envsubst`) | Trung bình | `docker/nginx/conf.d/app.conf:2,6,15,19` |
| 4 | Frontend Build (Vite) | `npm ci && npm run build` (Node 20, Vite 6, Tailwind 4, daisyUI 5) | Tương thích hoàn toàn trong stage build Docker | **REUSE** (trong stage 1 của `Dockerfile.railway`) | Thấp | `package.json`, `vite.config.js` |
| 5 | PHP Extensions | `pdo_mysql mbstring exif pcntl bcmath zip gd xml opcache intl` | Tương thích hoàn toàn | **REUSE** (giữ nguyên danh sách extension) | Thấp | `docker/Dockerfile.release:4` |
| 6 | Phiên bản PHP / Node / MySQL | PHP 8.3, Node 20, MySQL 8.4 (đồng nhất Dev/CI/Prod) | ⚠️ **Railway MySQL mặc định là `mysql:9` — sẽ LỖI migration** (`CHECK (BINARY currency = BINARY 'VND')`) | **MODIFY** (pin Railway MySQL sang **`mysql:8.4`**) | **CAO** | `database/migrations/2026_11_17_120016`, `120018`, `120021`; Railway GraphQL template `mysql:9` |
| 7 | Database Migrations & Triggers | 37 migrations; 4 MySQL `TRIGGER`; 1 `LOCK TABLES orders WRITE`; auto-seed roles | Tương thích 100% trên MySQL 8.4 + Railway Pre-deploy Command (`php artisan migrate --force`) | **REUSE** | Thấp (nếu pin `8.4`) | `database/migrations/*` |
| 8 | Database Initialization / Seeders | `LearnovaDemoSeeder` chặn `production` và dùng `Faker` (`require-dev`) | Không chạy được trên image `--no-dev` | **MODIFY** (tạo tài khoản demo bằng `tinker` hoặc viết 1 command/seeder không dùng Faker) | Trung bình | `database/seeders/LearnovaDemoSeeder.php:53-55` |
| 9 | Session Driver | Mặc định `file` (`.env.example`), đã có bảng `sessions` | Bắt buộc đổi sang `SESSION_DRIVER=database` + `SESSION_SECURE_COOKIE=true` | **REUSE** (cấu hình qua env var) | Thấp | `config/session.php`, migration `120002` |
| 10 | Cache Driver | Mặc định `file`, đã có bảng `cache` & `cache_locks` | Bắt buộc đổi sang `CACHE_STORE=database` (hỗ trợ `withoutOverlapping()`) | **REUSE** (cấu hình qua env var) | Thấp | `config/cache.php`, migration `161404` |
| 11 | Queue Driver | `QUEUE_CONNECTION=sync`, 0 `ShouldQueue`, 0 `app/Jobs/` | Không cần Queue Worker hay Redis | **KEEP** | Thấp | Kiểm toán `app/` & `config/queue.php` |
| 12 | Laravel Scheduler | `orders:expire` chạy `everyMinute()->withoutOverlapping()` | ⚠️ **Railway Cron tối thiểu 5 phút** — không chạy mỗi phút được | **MODIFY** (chạy `php artisan schedule:work` qua `supervisord` trong `learnova-web` hoặc service riêng) | Trung bình | `routes/console.php:11-15`; `docs.railway.com/cron-jobs` |
| 13 | AWS S3 Configuration | `course_thumbnails_s3` & `lesson_assets_s3` dùng AWS SDK Default Credential Provider Chain (không khai báo `key`/`secret`) | **Tương thích 100%** với `AWS_ACCESS_KEY_ID` + `AWS_SECRET_ACCESS_KEY` qua Railway env vars (đã xác minh trong `vendor/aws/aws-sdk-php`) | **REUSE** code + tạo 1 IAM user tối thiểu cho Railway | Trung bình | `config/filesystems.php:60-86`; `CredentialProvider.php:81-98` |
| 14 | Livewire Temporary Uploads | `LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=local`, max `512000` KB | ⚠️ Railway Edge giới hạn thời gian truyền request body **5 phút** (video 500 MB cần >13.3 Mbps) | **REUSE** (ghi nhận giới hạn upload 5 phút) | Trung bình | `config/livewire.php:131-143`; `docs.railway.com/.../specs-and-limits` |
| 15 | Persistent Storage (Local disk) | `ManageInstructorPayouts:177` (payout receipts → `local`), Filament avatars (`avatars/`), Livewire tmp | Container Railway là ephemeral — mất file sau redeploy nếu không có Volume | **MODIFY** (mount Railway Volume vào `/var/www/storage` + khởi tạo thư mục ở `entrypoint.sh`) | Trung bình | `ManageInstructorPayouts.php:177`, `UserForm.php:82-89` |
| 16 | Health Check | Laravel native `GET /up` (`bootstrap/app.php:16`) | Tương thích 100% với Railway Healthcheck Path `/up` (lưu ý `Host: healthcheck.railway.app`) | **KEEP** | Thấp | `bootstrap/app.php:16` |
| 17 | Payment Callback & VNPay | `VnpayGateway` hardcode `sandbox`, bắt buộc `https://`, đọc `$request->ip()` | Rất tương thích nhờ HTTPS tự động của Railway; cần `trustProxies` | **KEEP** (+ `trustProxies`, xem mục 18) | Thấp | `app/Services/VnpayGateway.php:13-40` |
| 18 | HTTPS & Trusted Proxies | **Thiếu `$middleware->trustProxies(at: '*')`** trong `bootstrap/app.php` và không ép HTTPS scheme | ⚠️ **Lỗi nghiêm trọng nếu không sửa:** Signed URLs (`403`), Livewire upload (`403`), CSRF (`419`), sai client IP | **MODIFY** (`bootstrap/app.php` + `AppServiceProvider.php`) | **CAO** | `bootstrap/app.php:18-23`, `AppServiceProvider.php:32-57` |
| 19 | Phụ thuộc AWS EC2 / ECR / SSM | `docker/production/*` (`deploy.sh`, `backup-db.sh`, `docker-compose.prod.yml`) viết cho EC2 | Không dùng trên Railway | **REMOVE / ARCHIVE** (giữ nguyên làm tài liệu đối chiếu AWS, không chạy trên Railway) | Thấp | `docker/production/*` |
| 20 | Mailer & `COURSE_BASIC_ENABLED` | `ManageInstructorPayouts:137` **chặn `MAIL_MAILER=log` ở production**; `COURSE_BASIC_ENABLED` mặc định `false` (trả 503 Instructor) | Cần set `COURSE_BASIC_ENABLED=true` và cấu hình SMTP thật (Resend/Mailtrap/Brevo free) nếu demo payout | **MODIFY** (qua Railway Env Vars) | Trung bình | `ManageInstructorPayouts.php:137-139`, `config/course-basic.php` |

*(Ghi chú phụ: `bootstrap/providers.php:6,13` đăng ký `App\Providers\FolioServiceProvider` nhưng file này không tồn tại — đề xuất dọn dẹp nhẹ khi sửa `bootstrap/app.php`.)*

---

## 3. Nghiên cứu Railway & So sánh 3 phương án kiến trúc (Giai đoạn 2 & 3)

### 3.1. Tóm tắt dữ liệu chính thức từ Railway (xác minh `14/12/2026`)
- **Bảng giá (`https://railway.com/pricing`, `https://docs.railway.com/pricing/plans`):**
  - **Free (`$0/tháng`):** Tặng `$5/tháng` credit, không cần thẻ, nhưng **bắt buộc Serverless sleep**, giới hạn 1 project / 3 service / **0.5 GB RAM** / 0.5 GB Volume / không Cron. *(0.5 GB RAM rất chật cho MySQL 8.4 + Laravel/Filament).*
  - **Trial (`$0`, 30 ngày):** Tặng `$5` một lần, không cần thẻ, giới hạn 5 service / **1 GB RAM/service** / 0.5 GB Volume / always-on. *(Rất phù hợp để dựng thử trước khi nâng Hobby).*
  - **Hobby (`$5/tháng`):** Bao gồm `$5` usage credit (dùng `≤ $5` chỉ trả `$5`; vượt trả phần chênh lệch), cần thẻ thanh toán, tối đa 50 service / 48 GB RAM / **5 GB Volume** / 50 Cron / Rollback 72h / Spending Hard Limit (tối thiểu `$10`, Soft Alert tùy chỉnh).
  - **Pro (`$20/tháng`):** Bao gồm `$20` credit — **bắt buộc nếu dùng Private Docker Registry** (`https://docs.railway.com/builds/private-registries`).
- **Đơn giá sử dụng (tính theo phút):** CPU `$20/vCPU/tháng` · RAM `$10/GB/tháng` · Volume `$0.15/GB/tháng` (theo dung lượng thực dùng) · Public Egress `$0.05/GB` · Private Network **`$0`** · Docker Build **`$0`**.
- **Giới hạn & thay đổi quan trọng:**
  - `railway.toml` / `railway.json` đã **deprecated** cho service mới, dừng hoàn toàn `01/01/2027` (`https://docs.railway.com/config-as-code`).
  - Railway Cron tối thiểu **5 phút** (`https://docs.railway.com/cron-jobs`).
  - Railway Edge timeout upload request body tối đa **5 phút** (`https://docs.railway.com/networking/public-networking/specs-and-limits`).
  - `Wait for CI` chỉ hoạt động với GitHub Actions `on: push` và chờ toàn bộ check suite trên commit thành công (`https://docs.railway.com/deployments/github-autodeploys`).

### 3.2. So sánh 3 phương án triển khai

| Tiêu chí | Phương án A: Railway GitHub Autodeploy thuần | Phương án B: GitHub Actions → Private Registry → Railway Deploy Image | **Phương án C (ĐỀ XUẤT): GitHub Actions CI + Publish Registry + Railway GitHub Autodeploy (`Wait for CI`)** |
|---|---|---|---|
| **Chi phí Railway tối thiểu** | `$0` (Trial) / **`$5/tháng`** (Hobby) | **`$20/tháng`** (Bắt buộc **Pro** để pull Private Registry) hoặc phải để Image **Public** | `$0` (Trial) / **`$5/tháng`** (Hobby) |
| **Độ khó thiết lập** | Rất thấp | Cao (cần quản lý token Registry + GraphQL/CLI update tag mỗi commit) | Thấp–Trung bình (chỉ bật `Wait for CI` trên Railway + giữ `publish` có sẵn) |
| **Thời gian thiết lập** | ~1–2 giờ | ~4–6 giờ | ~2–3 giờ |
| **Tận dụng code & CI hiện tại** | Tận dụng `ci.yml` nhưng bỏ trống job `publish` | Phải viết lại `Dockerfile.release` thành 1 image + sửa `publish` + thêm CD trigger | **Tận dụng 100%** `ci.yml` + `publish` (GHCR hoặc Docker Hub) |
| **Giữ Docker Image riêng tư** | Không dùng registry | Chỉ riêng tư nếu trả **Pro `$20/tháng`** | **Có** (GHCR private đi theo repo private, `$0`) |
| **Đáp ứng yêu cầu giảng viên (publish image)** | **KHÔNG** (thiếu mục 2 & 4) | Có | **CÓ ĐẦY ĐỦ 100%** |
| **Đảm bảo chỉ deploy khi CI PASS** | Có (`Wait for CI`) | Có (`needs: [ci, secrets]`) | **Có** (`Wait for CI` chờ toàn bộ workflow `on: push` của `main` PASS) |
| **Rollback & truy vết commit SHA** | Có (Railway Deployment History giữ commit SHA + rollback 1 click trong 72h Hobby) | Có (theo image tag SHA) | **Có cả 2** (Railway ghi đúng commit SHA + GHCR/Docker Hub lưu image `app-<SHA>`, `web-<SHA>`) |
| **Nhược điểm** | Không có bước publish image cho môn học | Đắt gấp 4 lần (`$20/mo`) hoặc lộ code trong image public | Build Docker 2 lần (1 lần trong CI test/publish, 1 lần trên Railway — nhưng build trên Railway **miễn phí `$0`**) |

### 3.3. Kết luận đề xuất: **CHỌN PHƯƠNG ÁN C**
- **Tiết kiệm tối đa:** Giữ được gói **Trial (`$0`) / Hobby (`$5/tháng`)** thay vì Pro `$20/tháng`.
- **Đáp ứng trọn vẹn yêu cầu môn học:** GitHub Actions vẫn chạy đủ lint, test, security scan và publish Docker image riêng tư tag theo commit SHA từ `main`.
- **An toàn tuyệt đối:** Railway bật **Wait for CI** trên nhánh `main` (chỉ build & deploy sau khi CI trên `main` xanh; mọi lỗi ở Pest/Pint/Gitleaks đều tự động chặn deploy).
- **Bảo mật:** Không cần tạo thêm Railway Account/Workspace token hay mở public Docker image.

---

## 4. Đối chiếu yêu cầu giảng viên (Giai đoạn 9)

| # | Yêu cầu giảng viên | Learnova hiện tại | Phương án C + Railway đáp ứng thế nào | Còn phải làm |
|---|---|---|---|---|
| 1 | Dockerfile & Docker Compose | Có đủ `Dockerfile`, `docker-compose.yml`, `docker/Dockerfile.release` | Giữ nguyên Docker Compose cho local dev; bổ sung `Dockerfile.railway` cho production trên Railway | Tạo `Dockerfile.railway` + `docker/railway/*` |
| 2 | Docker Hub & GitHub Secrets | Đang dùng **GHCR** + `GITHUB_TOKEN` (tài liệu GV mục 6.2 cho phép GHCR) | Giữ GHCR (an toàn hơn, không secret dài hạn). **Nếu giảng viên bắt buộc Docker Hub**, thêm bước `docker/login-action` + `DOCKERHUB_USERNAME`/`DOCKERHUB_TOKEN` song song hoặc thay GHCR | Xác nhận với giảng viên xem GHCR đã đủ hay bắt buộc Docker Hub |
| 3 | CI chạy lint & test | `quality` (Pint, composer validate, Node 16/16, audit) + `secrets` (Gitleaks) + `ci` (MySQL 8.4, Pest 978/978, release test, Trivy) | GitHub Actions đảm nhiệm 100% phần **Continuous Integration** | Đã `VERIFIED` (`49323728719`, `49323750644`) |
| 4 | CD build & publish Docker Image từ `main` | Job `publish` (`needs: [ci, secrets]`, chỉ chạy `push` trên `main`) | GitHub Actions đảm nhiệm **Continuous Delivery** (publish image `app-<SHA>`, `web-<SHA>`); Railway đảm nhiệm **Continuous Deployment** (`Wait for CI` → build → migrate → deploy → `/up` healthcheck) | Merge PR `#1` vào `main` để chạy lần đầu & chụp minh chứng |
| 5 | Branch Protection | `BLOCKED` (HTTP 403 trên repo private gói Free; user không phải admin repo) | Áp dụng Method D (pre-push hook + quy ước PR) hoặc chủ repo `tienes607` kích hoạt GitHub Student Pack (Pro miễn phí) để bật Ruleset | Ghi rõ bằng chứng 403 hoặc nhờ `tienes607` đăng ký Student Pack |
| 6 | Status Badge trong `README.md` | Có sẵn ở `README.md:3` | Cập nhật thêm link demo Railway (tùy chọn) sau khi deploy xong | Đã `VERIFIED` |
| 7 | Demo `Feature → PR → CI → Merge → CD` | PR `#1` đang Draft | Sau khi merge PR `#1` và deploy xong, tạo 1 nhánh demo nhỏ (`feat/demo-cicd`) → PR → CI xanh → Merge `main` → GHCR publish + Railway tự động deploy | Thực hiện ở Phase 8–9 sau khi duyệt |

---

## 5. Đối chiếu tài liệu CI/CD cũ (AWS EC2) sang kiến trúc Railway (Giai đoạn 13)

> **Nguyên tắc:** Giữ nguyên [LEARNOVA_CICD_STEP_BY_STEP.md](file:///home/tungnguyen/Documents/hk1-Nam4/chuyen_de_tong_hop/code/Learnova-main/docs/devops/LEARNOVA_CICD_STEP_BY_STEP.md) làm tài liệu đối chiếu (không xóa).

| Nhóm trong tài liệu AWS cũ | Phân loại | Lý do & Ánh xạ sang Railway |
|---|---|---|
| Phase 0–1: Git Workflow, đồng bộ `AdminDashboard`, backup, PR `#1` (Bước 1–12) | **KEEP** | Hoàn toàn độc lập với nền tảng cloud |
| Phase 3–4: Local CI Baseline & GitHub Actions CI (`ci.yml`, `test-release.sh`, Gitleaks, Trivy) (Bước 15–25) | **KEEP / REUSE** | Giữ nguyên 100% pipeline CI đã xanh |
| `docker/php/opcache-production.ini`, `docker/php/uploads.ini`, `docker/nginx/conf.d/app.conf` (Bước 27) | **REUSE / MODIFY** | Tái sử dụng trực tiếp 2 file PHP ini; chuyển `app.conf` thành template nhận `$PORT` và `127.0.0.1:9000` |
| `docker/production/docker-compose.prod.yml`, `deploy.sh`, `backup-db.sh` (Bước 28–29) | **REPLACE** | Thay bằng `Dockerfile.railway`, `docker/railway/entrypoint.sh`, `supervisord.conf`, Railway Pre-deploy + Railway Volumes |
| AWS EC2, Security Group, EIP, Swap, Ubuntu setup (Phase 8: Bước 39–44) | **REMOVE** | Railway tự quản lý compute, OS, networking, restart policy |
| Amazon ECR + GitHub OIDC Provider + IAM Deploy Role + SSM Document `Learnova-Deploy` (Bước 35–38, 56–57) | **REMOVE** | Thay bằng GHCR (cho yêu cầu môn học) + Railway GitHub Integration (`Wait for CI`) |
| SSH Deployment / Session Manager (Bước 41) | **REPLACE** | Thay bằng Railway Dashboard Logs + `railway ssh` / `railway run` |
| MySQL Docker trên EC2 / Amazon RDS (Phase 9: Bước 45–47) | **REPLACE** | Thay bằng **Railway MySQL Service (`mysql:8.4`)** + Private Network + Volume |
| AWS S3 (`ap-southeast-1`, Private buckets, BPA 4/4, SSE-S3, `DenyInsecureTransport`) (Phase 6 & 10: Bước 34, 48–51) | **KEEP / MODIFY** | Giữ nguyên AWS S3; thay EC2 Instance Profile bằng **1 IAM User quyền tối thiểu** cho Railway |
| Certbot / Let's Encrypt / Custom Nginx 443 (Phase 13: Bước 61–64) | **REMOVE / REPLACE** | Railway cấp sẵn HTTPS tự động (`*.up.railway.app`, Let's Encrypt auto-renew) |
| Laravel Scheduler (`orders:expire`) (C3 / D24) | **MODIFY** | Chạy `php artisan schedule:work` qua `supervisord` trong container Web (hoặc service thứ 3) |
| CloudWatch Alarms, EBS DLM Snapshots (Phase 14–15: Bước 65–72) | **REPLACE** | Thay bằng Railway Metrics/Logs + Spending Alerts + script `mysqldump` thủ công/định kỳ + Railway 1-click Rollback |

---

## 6. Danh sách file dự kiến tạo / sửa (CHƯA THỰC HIỆN — Chờ phê duyệt)

| File | Hành động | Tác động nghiệp vụ | Lý do |
|---|---|---|---|
| `bootstrap/app.php` | **MODIFY** (+2 dòng) | Không đổi nghiệp vụ (sửa lỗi proxy HTTPS) | Thêm `$middleware->trustProxies(at: '*')` để Signed URLs, Livewire, VNPay IP và Secure Cookies chạy đúng sau Railway Edge |
| `app/Providers/AppServiceProvider.php` | **MODIFY** (+3 dòng) | Không đổi nghiệp vụ | Ép `URL::forceScheme('https')` khi `str_starts_with((string) config('app.url'), 'https://')` |
| `bootstrap/providers.php` | **MODIFY** (-2 dòng, tùy chọn) | Không | Dọn tham chiếu `FolioServiceProvider` không tồn tại |
| `Dockerfile.railway` | **CREATE** | Không | Multi-stage Dockerfile tự build Vite + Composer `--no-dev` + Nginx + PHP-FPM 8.3 + `supervisord` cho Railway |
| `docker/railway/nginx.conf.template` | **CREATE** | Không | Cấu hình Nginx đọc `${PORT}`, `fastcgi_pass 127.0.0.1:9000`, `client_max_body_size 520M`, `fastcgi_read_timeout 300s` |
| `docker/railway/supervisord.conf` | **CREATE** | Không | Quản lý `php-fpm`, `nginx`, và `php artisan schedule:work` (có thể bật/tắt bằng biến `ENABLE_SCHEDULER=true`) |
| `docker/railway/entrypoint.sh` | **CREATE** | Không | Tạo thư mục trong volume `/var/www/storage`, `chown www-data`, `envsubst` Nginx port, `php artisan optimize`, `exec supervisord` |
| `.dockerignore` | **MODIFY** | Không | Loại trừ `.git`, `node_modules`, `vendor`, `storage/logs`, `docs/` để Railway build nhanh và không lọt file thừa |
| `database/seeders/ProductionDemoSeeder.php` *(hoặc Artisan command)* | **CREATE** (tùy chọn) | Không | Tạo nhanh tài khoản Admin/Instructor/Student và 1–2 khóa học demo an toàn trên production mà **không cần `Faker`** |
| `.github/workflows/ci.yml` | **KEEP** (hoặc chỉnh nhẹ nếu GV bắt buộc Docker Hub) | Không | Đã hỗ trợ sẵn `on: push` trên `main` (khớp Railway `Wait for CI`) và `publish` lên GHCR |

---

## 7. Quản trị rủi ro & Phụ thuộc

| Rủi ro | Mức độ | Nguyên nhân | Biện pháp kiểm soát |
|---|---|---|---|
| **Lỗi migration do MySQL 9.x** | **Cao** | Template mặc định của Railway là `mysql:9`; Learnova dùng `BINARY` trong `CHECK` constraint | **Bắt buộc** đổi image MySQL trên Railway sang `mysql:8.4` ngay trước khi chạy migration |
| **Tràn chi phí vượt ngân sách** | **Cao** | Default MySQL `--innodb-buffer-pool-size=1G` tốn ~`$10–12/tháng`; quên tắt service sau demo | Đặt `--innodb-buffer-pool-size=128M`, đặt Replica RAM limit, bật **Soft Alert `$5` & Hard Limit `$10`** trên Railway |
| **Lỗi 403/419 trên Livewire & Signed URLs** | **Cao** | Thiếu `trustProxies(at: '*')` sau Railway reverse proxy | Bổ sung vào `bootstrap/app.php` trước khi deploy + kiểm thử đầy đủ ở Giai đoạn 10 |
| **Mất đồng bộ với 3 commit mới trên `AdminDashboard`** | **Trung bình** | `origin/AdminDashboard` vừa có thêm `e1ac693`, `e280927`, `d7636fd` (đang fail CI) | Chốt với `tienes` và đồng bộ `AdminDashboard` vào `integration/learnova-complete` trước khi merge PR `#1` vào `main` |
| **Lộ AWS IAM Access Key của Railway** | **Trung bình** | Railway dùng IAM user key dài hạn để gọi S3 | Tạo IAM user riêng (`learnova-railway-s3-runtime`), chỉ cấp quyền trên đúng 2 bucket, lưu duy nhất ở Railway Variables, xoay/xóa ngay sau bảo vệ đồ án |
| **Upload video 500 MB bị timeout 5 phút** | **Trung bình** | Railway Edge giới hạn thời gian truyền request body tối đa 5 phút | Dùng video demo 10–100 MB (khuyến nghị); ghi nhận rõ giới hạn kiến trúc trong báo cáo |
| **Lỗi gửi mã xác nhận payout (`MAIL_MAILER=log`)** | **Trung bình** | `ManageInstructorPayouts:137` chặn mailer `log`/`array` trên production | Cấu hình SMTP miễn phí (Resend / Mailtrap / Brevo) hoặc chấp nhận dùng Demo Wallet / VNPay Sandbox khi demo |
| **CVE tồn đọng trong Trivy & `composer audit`** | **Trung bình** | 4 CVE HIGH ở `composer-vendor` (`laravel/framework`, `symfony/http-foundation`, `league/commonmark`) + CVE OS base image | Mở PR riêng nâng cấp `composer.lock` và dọn gói `*-dev` trong `Dockerfile.release` / `Dockerfile.railway` |

---

## 8. Lộ trình thực hiện & Thời gian dự kiến (sau khi phê duyệt)

| Giai đoạn | Công việc | Thời gian dự kiến | Trạng thái |
|---|---|---|---|
| **Phase 0–6** | Audit, nghiên cứu Railway, lập kế hoạch & 5 tài liệu hướng dẫn | Đã xong (`14/12/2026`) | `VERIFIED` |
| **Phase 7 (Implementation)** | Đồng bộ `AdminDashboard` (nếu cần), thêm `trustProxies`, tạo `Dockerfile.railway` + `docker/railway/*`, test build cục bộ trên CachyOS | ~1.5–2 giờ | `PENDING` (chờ duyệt) |
| **Phase 8 (First Manual Deploy)** | Tạo Railway Project, MySQL `8.4`, IAM User S3, Web Service, Pre-deploy migrate, tạo tài khoản demo, HTTPS & Scheduler | ~1.5–2 giờ | `PENDING` (chờ duyệt) |
| **Phase 9 (CI/CD & Acceptance)** | Merge PR `#1` → `main`, kiểm chứng GHCR publish + Railway `Wait for CI` auto-deploy, chạy checklist kiểm thử toàn bộ 5 vai trò/module | ~1–1.5 giờ | `PENDING` (chờ duyệt) |
| **Tổng thời gian thực hiện** | Từ lúc phê duyệt đến khi website online + CI/CD hoàn chỉnh | **~4 – 5.5 giờ** (1 buổi làm việc) | — |

---

## 9. Các điểm cần bạn phê duyệt trước khi sang Phase 7

1. **Kiến trúc triển khai:** Xác nhận chọn **Phương án C** (GitHub Actions CI + publish GHCR + Railway GitHub Autodeploy với `Wait for CI`).
2. **Gói Railway:** Bắt đầu bằng **Trial (`$5` credit / 30 ngày, `$0`)** rồi nâng **Hobby (`$5/tháng`)** khi vào giai đoạn bảo vệ đồ án?
3. **Container Registry theo giảng viên:** Giữ **GHCR** (như hiện tại) hay cần bổ sung **Docker Hub** (`DOCKERHUB_USERNAME`, `DOCKERHUB_TOKEN`) theo đúng mẫu bài giảng?
4. **Laravel Scheduler (`orders:expire`):** Chọn **gộp `schedule:work` vào `supervisord` trong `learnova-web`** (tiết kiệm nhất, 2 service tổng cộng) hay **tách thành service thứ 3 `learnova-scheduler`** (rõ ràng hơn trên sơ đồ Railway Dashboard)?
5. **AWS S3 cho Demo Railway:**
   - *(a)* Tạo **2 S3 bucket riêng** cho production/demo Railway (`learnova-prod-thumbnails-*`, `learnova-prod-lessons-*`) để cô lập hoàn toàn dữ liệu dev; hay
   - *(b)* Tạm dùng 2 bucket dev hiện có (`learnova-dev-thumbnails`, `learnova-dev-lesson-assets`)? *(Khuyến nghị phương án **a** — chi phí S3 gần như `$0` và an toàn tuyệt đối cho dữ liệu dev).*
6. **Đồng bộ 3 commit mới nhất của `origin/AdminDashboard` (`d7636fd`):** Đồng bộ trước khi làm Phase 7 hay giữ nguyên mốc `1e9a446` đã xanh CI?
7. **Thay đổi code tối thiểu:** Cho phép sửa `bootstrap/app.php` (`trustProxies`), `AppServiceProvider.php` (force HTTPS), `.dockerignore`, và thêm mới `Dockerfile.railway` + `docker/railway/*`?
8. **Mailer cho tính năng Payout:** Có cần cấu hình SMTP miễn phí (Mailtrap/Resend/Brevo) để demo nút gửi mã xác nhận chuyển khoản ngân hàng không?
