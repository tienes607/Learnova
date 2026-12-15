# Learnova — Kiến Trúc Triển Khai Trên Railway & CI/CD

> **Trạng thái tài liệu:** `PROPOSED` (Chờ phê duyệt trước khi triển khai — chưa sửa source code, chưa tạo tài nguyên Railway/AWS)
> **Ngày kiểm toán & xác minh:** `14/12/2026`
> **Nhánh nguồn khảo sát:** `integration/learnova-complete` @ `1e9a446` (PR `#1` Draft → `main`)
> **Môi trường phát triển:** CachyOS (Arch Linux), Docker Compose, PHP 8.3 (container)

---

## 1. Tech Stack cuối cùng (đã đối chiếu source code)

Toàn bộ tầng ứng dụng, nghiệp vụ và cơ sở dữ liệu được **giữ nguyên 100%** — chỉ thay tầng hạ tầng vận hành từ AWS EC2 + ECR + SSM sang **Railway Cloud**, giữ nguyên **AWS S3** cho media private.

| Tầng | Công nghệ thực tế (đã xác minh) | Phiên bản / Bằng chứng | Thay đổi khi lên Railway |
|---|---|---|---|
| **Backend** | PHP + Laravel | PHP `8.3` (`Dockerfile:1`, `Dockerfile.release:1`), `laravel/framework v12.69.1` (`composer.lock`) | **KEEP** |
| **Admin / Instructor Panel** | Filament + Livewire + Flux/Volt | `filament/filament v5.9.0`, `livewire/livewire v4.4.3`, `livewire/flux v2.18.0`, `livewire/volt v1.11.2` | **KEEP** |
| **Architecture & ORM** | MVC + Service Layer + Eloquent | `app/Services/*`, `app/Models/*` | **KEEP** |
| **Auth & Authorization** | Custom Auth Controllers + Session + Policy/Gate/Middleware | `routes/auth.php`, `app/Http/Controllers/Auth/*`, `app/Policies/*`, `app/Providers/AppServiceProvider.php` *(Lưu ý: `composer.json` **không** cài `laravel/fortify` — xem mục sai lệch trong Deployment Plan)* | **KEEP** (+ thêm `trustProxies` cho HTTPS proxy) |
| **Frontend & Styling** | Blade + Livewire + Tailwind CSS v4 + daisyUI + Vite | `tailwindcss ^4.0.7`, `daisyui ^5.x`, `vite ^6.0`, Node.js `20` (`package.json`, `.github/workflows/ci.yml:49`) | **KEEP** |
| **Web Server & App Runtime** | Nginx + PHP-FPM 8.3 (gộp 1 container cho Railway) | `nginx` + `php:8.3-fpm` + `supervisord`, bind `0.0.0.0:$PORT`, `fastcgi_pass 127.0.0.1:9000` | **MODIFY** (tạo `Dockerfile.railway` độc lập, giữ nguyên `Dockerfile` dev và `docker/Dockerfile.release` CI) |
| **Database** | MySQL `8.4` (bắt buộc pin `8.4`, **không dùng MySQL 9**) | Railway MySQL Service đổi image → `mysql:8.4` + Persistent Volume `/var/lib/mysql` | **REPLACE** (từ MySQL Docker trên EC2 sang Railway MySQL `8.4`) |
| **Session & Cache** | MySQL (`SESSION_DRIVER=database`, `CACHE_STORE=database`) | Bảng `sessions`, `cache`, `cache_locks` đã có migration | **KEEP** (không cần Redis) |
| **Queue** | Đồng bộ (`QUEUE_CONNECTION=sync`) | 0 class `ShouldQueue`, 0 `app/Jobs/` | **KEEP** (không cần Queue Worker) |
| **Scheduler** | Laravel Scheduler (`orders:expire` mỗi phút) | `routes/console.php:11-15` (`everyMinute()->withoutOverlapping()`) | **MODIFY** (chạy `php artisan schedule:work` trên Railway — xem mục 6) |
| **Object Storage** | AWS S3 (`ap-southeast-1`, Private) | `league/flysystem-aws-s3-v3 3.35.3`, `aws/aws-sdk-php 3.413.2`, disk `course_thumbnails_s3` & `lesson_assets_s3` | **KEEP** (đổi cơ chế xác thực sang IAM user quyền tối thiểu cho Railway runtime) |
| **Payment (Demo/Sandbox)** | VNPay Sandbox | `app/Services/VnpayGateway.php` (bắt buộc `https://`, Railway cung cấp HTTPS tự động miễn phí) | **KEEP** |
| **CI/CD & Quality** | GitHub Actions + Pest + Node Test + Pint + Gitleaks + Trivy | `.github/workflows/ci.yml`, `ghcr.io` (hoặc Docker Hub nếu giảng viên bắt buộc) + Railway GitHub Autodeploy (`Wait for CI`) | **MODIFY** (giữ nguyên CI, thêm cấu hình Railway deploy sau CI) |

---

## 2. Sơ đồ System Architecture

```mermaid
flowchart TD
    User["Nguoi dung (Student / Instructor / Admin / Giang vien cham do an)"]
    VNPay["VNPay Sandbox Gateway (IPN / Return URL)"]

    subgraph Railway["Railway Cloud (Project: learnova - Production)"]
        Edge["Railway Edge Proxy (TLS 1.2/1.3 HTTPS - *.up.railway.app)"]

        subgraph WebSvc["Service 1: learnova-web (Single Container)"]
            Sup["supervisord (PID 1)"]
            Nginx["Nginx (listen 0.0.0.0:$PORT, 520M upload)"]
            FPM["PHP-FPM 8.3 (OPcache prod, Laravel 12)"]
            VolApp[("Railway Volume: /var/www/storage (Payout receipts, avatars, Livewire tmp)")]
        end

        subgraph SchedSvc["Service 3 (hoac chung container): learnova-scheduler"]
            Sched["php artisan schedule:work (orders:expire moi phut)"]
        end

        subgraph DbSvc["Service 2: learnova-mysql (mysql:8.4)"]
            MySQL["MySQL 8.4 (Private only - learnova-mysql.railway.internal:3306)"]
            VolDB[("Railway Volume: /var/lib/mysql (Persistent Data)")]
        end
    end

    subgraph AWS["AWS Cloud (ap-southeast-1)"]
        IAM["IAM User toi thieu (learnova-railway-s3-runtime)"]
        S3Thumb[("S3 Bucket: Thumbnails (Private, BPA 4/4, SSE-S3)")]
        S3Lesson[("S3 Bucket: Lesson Videos & PDFs (Private, BPA 4/4, SSE-S3)")]
    end

    User -->|"HTTPS 443"| Edge
    VNPay -->|"HTTPS GET /payments/vnpay/ipn"| Edge
    Edge -->|"HTTP -> $PORT + X-Forwarded-Proto: https"| Nginx
    Sup --> Nginx
    Sup --> FPM
    Nginx -->|"FastCGI 127.0.0.1:9000"| FPM
    FPM --> VolApp
    FPM -->|"Private WireGuard Mesh ($0 egress)"| MySQL
    Sched -->|"Private WireGuard Mesh ($0 egress)"| MySQL
    MySQL --> VolDB
    FPM -->|"AWS SDK Env Credentials (HTTPS)"| IAM
    IAM --> S3Thumb
    IAM --> S3Lesson
    User -.->|"Video / PDF Presigned GET URL (HTTP 206 Range)"| S3Lesson
```

---

## 3. Sơ đồ Deployment Architecture (Multi-stage Docker Build & Boot Flow)

```mermaid
flowchart LR
    Repo["GitHub Repo: tienes607/Learnova (branch: main)"]
    subgraph Build["Railway Build Engine (Build mien phi - $0)"]
        Stage1["Stage 1: node:20-alpine (npm ci + npm run build -> public/build)"]
        Stage2["Stage 2: composer:2 + php:8.3 (composer install --no-dev + filament:upgrade)"]
        Stage3["Stage 3: php:8.3-fpm + nginx + supervisor (OPcache prod + uploads.ini + app.conf template)"]
    end

    subgraph Release["Railway Deployment Lifecycle"]
        PreDeploy["Pre-deploy Command (Container rieng, co Private Network): php artisan migrate --force"]
        Boot["Container Start (entrypoint.sh): khoi tao thu muc storage + chown + envsubst PORT + artisan optimize + exec supervisord"]
        Health["Railway Healthcheck: GET http://127.0.0.1:$PORT/up (Host: healthcheck.railway.app) -> 200 OK"]
        Live["Traffic Switch -> Website Online"]
    end

    Repo --> Stage1
    Repo --> Stage2
    Stage1 --> Stage3
    Stage2 --> Stage3
    Stage3 --> PreDeploy
    PreDeploy -->|"Exit 0"| Boot
    Boot --> Health
    Health -->|"HTTP 200"| Live
```

> **Lưu ý kiến trúc quan trọng (từ tài liệu chính thức Railway):**
> - **Pre-deploy Command** chạy trong container riêng, có Private Network tới MySQL nên chạy `php artisan migrate --force` cực kỳ an toàn (nếu migration lỗi → hủy deploy, bản cũ vẫn chạy).
> - **Pre-deploy Command KHÔNG mount Volume**, nên việc `mkdir -p /var/www/storage/... && chown -R www-data:www-data /var/www/storage` **bắt buộc** phải nằm trong `entrypoint.sh` lúc Start Command, không đặt trong Pre-deploy!

---

## 4. Sơ đồ CI/CD (Phương án C — Kết hợp yêu cầu giảng viên + Railway Hobby)

```mermaid
flowchart TD
    Feat["Feature Branch (feat/*)"] -->|"Open PR"| PR1["PR -> integration/learnova-complete"]
    PR1 -->|"on: pull_request"| CI1["GitHub Actions CI: quality + secrets + ci (978 Pest, 16 JS, release build, Newman, k6, Trivy)"]
    CI1 -->|"PASS"| Int["Merge -> integration/learnova-complete"]
    Int -->|"Open PR + Review"| PR2["PR -> main"]
    PR2 -->|"on: pull_request"| CI2["GitHub Actions CI (Full Verification)"]
    CI2 -->|"PASS + Approve"| Main["Merge -> main (Create a merge commit)"]

    Main -->|"on: push (main)"| CIMain["GitHub Actions CI on main"]
    CIMain -->|"needs: [ci, secrets]"| Pub["Job publish: Push Image len GHCR (hoac Docker Hub) tag app-SHA & web-SHA"]
    CIMain -->|"GitHub Check Suite = SUCCESS"| WaitCI["Railway Wait for CI (tu dong cho tat ca workflows tren commit main PASS)"]
    WaitCI -->|"Chi deploy khi CI PASS"| RBuild["Railway Build Dockerfile.railway ($0 build)"]
    RBuild --> RPre["Pre-deploy: php artisan migrate --force"]
    RPre --> RHealth["Start + Healthcheck GET /up -> 200"]
    RHealth --> Online["Website Online (https://<domain>.up.railway.app)"]
```

---

## 5. Luồng xử lý chi tiết các nghiệp vụ cốt lõi

### 5.1. Luồng Request HTTP & HTTPS (Reverse Proxy)
```mermaid
sequenceDiagram
    participant Browser as Trinh duyet (Student/Admin)
    participant Edge as Railway Edge (HTTPS 443)
    participant Nginx as Nginx (0.0.0.0:$PORT)
    participant PHP as PHP-FPM 8.3 (127.0.0.1:9000)
    participant DB as MySQL 8.4 (Private)

    Browser->>Edge: HTTPS GET /login (hoac POST Livewire)
    Edge->>Nginx: HTTP GET /login + X-Forwarded-Proto: https + X-Real-IP
    Nginx->>PHP: FastCGI (SCRIPT_FILENAME=/var/www/public/index.php)
    PHP->>PHP: TrustProxies("*") doc X-Forwarded-Proto = https
    PHP->>DB: Doc/ghi session (bang sessions) qua *.railway.internal:3306
    DB-->>PHP: Ket qua truy van
    PHP-->>Nginx: HTML + Set-Cookie (Secure, HttpOnly, SameSite=Lax)
    Nginx-->>Edge: HTTP 200
    Edge-->>Browser: HTTPS 200
```

### 5.2. Luồng truy cập MySQL (Private Networking)
- Mọi kết nối từ `learnova-web` và `learnova-scheduler` tới `learnova-mysql` đi qua **Railway Private Network** (`learnova-mysql.railway.internal:3306`, WireGuard encrypted mesh).
- Môi trường Railway tạo sau `16/10/2025` hỗ trợ **dual-stack IPv4 + IPv6** (`docs.railway.com/networking/private-networking`), nên PHP PDO MySQL kết nối bình thường không cần chỉnh cấu hình IPv6.
- **Không bật Public TCP Proxy** cho MySQL (trừ lúc tạm mở vài phút để `mysqldump` backup/restore từ máy CachyOS rồi tắt ngay, hoặc chạy dump qua `railway ssh` / container nội bộ).
- Lưu lượng Private Networking có giá **`$0/GB`**.

### 5.3. Luồng Upload & Phát Video / PDF / Thumbnail qua AWS S3
```mermaid
sequenceDiagram
    participant Inst as Instructor Browser
    participant Stud as Student Browser
    participant Web as Railway Web (Nginx + PHP-FPM)
    participant S3 as AWS S3 (ap-southeast-1, Private)

    Note over Inst,S3: 1. Upload Thumbnail / Video / PDF
    Inst->>Web: HTTPS POST (Livewire upload -> storage/app/private/livewire-tmp)
    Web->>Web: Validate MIME & size (Video <= 500MB, PDF <= 20MB, Img <= 5MB)
    Web->>S3: AWS SDK PutObject (Env IAM key, ACL=bucket-owner-full-control)
    S3-->>Web: 200 OK (Private Object)
    Web-->>Inst: Luu object_key vao MySQL

    Note over Stud,S3: 2. Xem Thumbnail (Proxy Stream)
    Stud->>Web: GET /courses/{slug}/thumbnail (hoac /learn/{slug}/thumbnail)
    Web->>S3: GetObject (CourseThumbnailStorage::stream)
    S3-->>Web: Image stream
    Web-->>Stud: Image response (private, no-store)

    Note over Stud,S3: 3. Phat Video & Tua Video (Presigned URL + HTTP 206 Range)
    Stud->>Web: POST /learn/{slug}/lessons/{id}/media-url (auth + EnrollmentGrant check)
    Web->>S3: Tao Presigned GET URL (TTL 900s, ky bang IAM key)
    Web-->>Stud: Tra ve Presigned URL (HTTPS)
    Stud->>S3: GET Presigned URL (Range: bytes=0-...) -> 206 Partial Content
    Stud->>Web: POST /progress (heartbeat 15s) & POST /complete (>=90% hoac ended)
```

> **Cảnh báo kỹ thuật về upload video 500 MB qua Railway Edge (`specs-and-limits`):**
> Railway giới hạn thời gian truyền request body tối đa **5 phút (300 giây)**. Video lớn hơn ~200–300 MB trên mạng upload chậm (<13.3 Mbps) có thể bị ngắt ở mốc 5 phút (khớp với `fastcgi_read_timeout 300s` của Nginx). Với video demo đồ án (thường 10–100 MB), tốc độ upload tiêu chuẩn hoàn thành trong vài giây đến dưới 1 phút — hoàn toàn ổn định.

---

## 6. Danh sách Railway Services (Tối giản cho Đồ án)

| # | Tên Service | Nguồn Build / Image | Volume | Public Domain | Ghi chú & Lý do |
|---|---|---|---|---|---|
| **1** | `learnova-web` | GitHub `main` → `Dockerfile.railway` (Nginx + PHP-FPM 8.3 + `supervisord`) | `/var/www/storage` (0.5–1 GB) | Có (`https://learnova-*.up.railway.app`) | Gộp Nginx + PHP-FPM vào 1 container để dùng chung `/var/www/public` & `/var/www/storage`, giảm chi phí & độ phức tạp gấp đôi so với tách 2 service |
| **2** | `learnova-mysql` | Docker Image **`mysql:8.4`** *(bắt buộc ghi đè template mặc định `mysql:9`)* | `/var/lib/mysql` (1–2 GB) | **Không** (chỉ Private Network) | Lưu toàn bộ dữ liệu ứng dụng, `sessions`, `cache`, `cache_locks`. Giảm `--innodb-buffer-pool-size=128M` để tiết kiệm RAM |
| **3** | `learnova-scheduler` *(tùy chọn tách hoặc gộp)* | Chung repo `Dockerfile.railway`, Start Command: `php artisan schedule:work` | Không cần | **Không** | Chạy `orders:expire` mỗi phút (`withoutOverlapping` dùng bảng `cache_locks` trên MySQL). **Có thể gộp vào `supervisord` của `learnova-web`** (chỉ tốn 2 service thay vì 3, tiết kiệm RAM và chạy được cả khi giữ 1 replica) — xem chi tiết phân tích trong `LEARNOVA_RAILWAY_DEPLOYMENT_PLAN.md` |
| — | ~~Queue Worker / Redis~~ | **KHÔNG TẠO** | — | — | Đã xác minh: 0 job `ShouldQueue` trong toàn bộ repo; `QUEUE_CONNECTION=sync` |

---

## 7. Tóm tắt các quyết định kiến trúc (ADRs — `PROPOSED`)

| ID | Quyết định | Lựa chọn đề xuất | Lý do chính (có bằng chứng) |
|---|---|---|---|
| **R-ADR-01** | Mô hình CI/CD + Deploy | **Phương án C:** GitHub Actions CI + publish image lên GHCR (hoặc Docker Hub nếu GV bắt buộc) + Railway GitHub Autodeploy (`Wait for CI`) | Private Registry trên Railway đòi gói **Pro `$20/tháng`** (`docs.railway.com/builds/private-registries`). Phương án C chạy được trên **Hobby `$5/tháng`** (hoặc Trial `$0`), vẫn giữ 100% pipeline CI/CD và publish image riêng tư theo yêu cầu giảng viên |
| **R-ADR-02** | Cấu trúc Web Container | **Gộp Nginx + PHP-FPM** trong 1 container (`Dockerfile.railway` + `supervisord`) | Giữ nguyên Nginx (`520M`, `300s`, static assets) + PHP-FPM 8.3 (OPcache prod), dùng chung volume `/var/www/storage`, không bị lỗi lệch file giữa 2 container |
| **R-ADR-03** | Phiên bản MySQL | **Pin `mysql:8.4`** + `--innodb-buffer-pool-size=128M` | 3 migration Learnova dùng `BINARY currency = BINARY 'VND'` bị **xóa bỏ ở MySQL 9.0**; default `1G` buffer pool gây tốn RAM/OOM |
| **R-ADR-04** | Laravel Scheduler (`orders:expire`) | **Gộp `schedule:work` vào `supervisord` của `learnova-web`** (mặc định đồ án 1 replica) hoặc tách service thứ 3 nếu cần minh họa tách biệt | Railway Cron tối thiểu **5 phút** (không đáp ứng yêu cầu mỗi phút của `orders:expire`). Gộp vào `supervisord` tiết kiệm ~$0.60–$1/tháng, tắt/bật đồng bộ với Web khi dừng sau demo |
| **R-ADR-05** | Xác thực AWS S3 từ Railway | **IAM User riêng quyền tối thiểu** (`learnova-railway-s3-runtime`) truyền qua Railway Env Vars `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` | Railway không có AWS IMDSv2/OIDC runtime; đã xác minh `Aws\Credentials\CredentialProvider::defaultProvider()` tự đọc 2 biến env này **không cần sửa `config/filesystems.php`** |
| **R-ADR-06** | HTTPS & Proxy Trust | Thêm `$middleware->trustProxies(at: '*')` vào `bootstrap/app.php` + ép HTTPS scheme khi `APP_URL` dùng `https://` | Bắt buộc để Signed URLs, Livewire uploads, VNPay `$request->ip()` và Secure Cookies hoạt động sau Railway Edge Proxy |
| **R-ADR-07** | Config-as-Code Railway | Cấu hình qua **Railway Dashboard** (hoặc IaC `.railway/railway.ts`), **không** dùng `railway.toml` / `railway.json` | Tài liệu chính thức Railway xác nhận `railway.toml` / `railway.json` đã **deprecated** cho service mới và ngừng hoạt động hoàn toàn vào `01/01/2027` |
