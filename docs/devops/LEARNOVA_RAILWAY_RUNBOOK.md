# Learnova — Runbook Vận Hành, Backup, Rollback & Troubleshooting Trên Railway

> **Phạm vi:** Vận hành hằng ngày, khắc phục sự cố, sao lưu/khôi phục MySQL 8.4, rollback phiên bản và tắt/xóa tài nguyên an toàn sau khi hoàn thành đồ án Learnova trên Railway + AWS S3.

---

## 1. Deployment & Redeployment

### 1.1. Deploy tự động chuẩn (CI/CD trên `main`)
1. Mọi thay đổi đi qua `Feature Branch → PR → CI PASS → Merge main`.
2. GitHub Actions chạy `quality`, `secrets`, `ci`, `publish` (`ghcr.io/tienes607/learnova:app-<SHA>` & `:web-<SHA>`).
3. Railway nhận trạng thái `SUCCESS` từ **Wait for CI**, tự build `Dockerfile.railway`, chạy Pre-deploy `php artisan migrate --force`, khởi động container mới, chờ Healthcheck `GET /up` (`200 OK`) rồi chuyển traffic.

### 1.2. Redeploy thủ công (khi chỉ đổi Environment Variables)
- **Khi nào cần?** Khi thay đổi `APP_URL`, `VNPAY_*`, `MAIL_*`, `COURSE_BASIC_ENABLED` hoặc `AWS_*`.
- **Cách làm `[Railway Dashboard]`:** Chọn `learnova-web` → **Deployments** → bấm `...` ở bản mới nhất → **Redeploy** (hoặc `[Railway CLI]`: `railway redeploy --service learnova-web --yes`).
- **Lưu ý Volume:** Vì `learnova-web` gắn Volume `/var/www/storage`, Railway sẽ dừng container cũ trước khi mount vào container mới → sẽ có **gián đoạn ngắn ~5–15 giây** trong lúc chuyển đổi (bình thường theo thiết kế Railway Volume).

---

## 2. Health Check & Monitoring

| Mục kiểm tra | Cách thực hiện | Ngưỡng bình thường |
|---|---|---|
| **Health Endpoint** | `curl -fsS -I https://<domain>.up.railway.app/up` | HTTP `200 OK`, latency `< 500ms` |
| **Commit đang chạy** | `[Railway CLI]` `railway ssh --service learnova-web -- printenv RAILWAY_GIT_COMMIT_SHA` | Khớp commit mới nhất của `main` |
| **Tiến trình trong Web** | `[Railway CLI]` `railway ssh --service learnova-web -- supervisorctl status` | `php-fpm`, `nginx`, `scheduler` đều `RUNNING` |
| **Logs thời gian thực** | `[Railway CLI]` `railway logs --service learnova-web` (hoặc Railway Dashboard → Logs) | Không có `ERROR` / `CRITICAL` lặp lại |
| **Tài nguyên RAM / CPU** | Railway Dashboard → từng service → **Metrics** | Web `< 350 MB` (idle ~180 MB); MySQL `< 350 MB` (idle ~240 MB) |
| **Uptime miễn phí (tùy chọn)** | Tạo monitor HTTP miễn phí tại UptimeRobot / BetterStack kiểm tra `GET https://<domain>/up` mỗi 5 phút | *(Lưu ý: nếu dùng Serverless Sleep, KHÔNG gắn uptime ping vì sẽ đánh thức service liên tục)* |

---

## 3. Backup & Restore MySQL 8.4 (Cực kỳ quan trọng)

> **Lưu ý:** Không giữ Public TCP Proxy mở thường trực cho MySQL. Chỉ backup qua `railway ssh` nội bộ (an toàn nhất, không mở cổng Public) hoặc tạm bật TCP Proxy trong 2 phút rồi tắt ngay.

### 3.1. Quản lý `APP_KEY` & Cấu hình (Backup 1 lần)
- Xuất danh sách biến (chỉ lưu vào nơi bảo mật cá nhân **NGOÀI** thư mục Git, `chmod 600`):
  - Lưu riêng `APP_KEY`, `MYSQL_ROOT_PASSWORD`, `VNPAY_HASH_SECRET` vào trình quản lý mật khẩu (Bitwarden / KeePassXC).
  - **Cảnh báo:** Mất `APP_KEY` sẽ không giải mã được `users.payout_account` và `users.pending_payout_account` (`encrypted:array`). Nếu bắt buộc xoay `APP_KEY`, phải đưa key cũ vào biến `APP_PREVIOUS_KEYS`.

### 3.2. Backup MySQL về máy CachyOS (không cần mở cổng Public)
- **Cách 1 (Khuyến nghị — qua `railway ssh` vào `learnova-mysql`):**
  ```bash
  # [Terminal CachyOS]
  mkdir -p ~/learnova-backups && chmod 700 ~/learnova-backups
  FILE="$HOME/learnova-backups/learnova-railway-$(date -u +%Y%m%dT%H%M%SZ).sql.gz"

  railway ssh --service learnova-mysql -- \
    sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump --single-transaction --quick --triggers --routines --events --no-tablespaces -uroot "$MYSQL_DATABASE"' \
    | gzip -9 > "$FILE"

  gzip -t "$FILE" && ls -lh "$FILE"
  ```
  - `--single-transaction`: tạo snapshot InnoDB nhất quán mà không khóa bảng đang phục vụ người dùng.
  - `--triggers`: bảo toàn đủ 4 MySQL triggers (`categories`, `financial_adjustments`).
  - `gzip -t`: xác minh file nén không bị hỏng.

### 3.3. Restore MySQL từ file backup `.sql.gz`
> **Cảnh báo:** Chỉ chạy restore khi thực sự cần khôi phục dữ liệu; luôn chụp 1 bản backup trạng thái hiện tại trước khi restore!
1. Tạm dừng `learnova-web` (hoặc đặt `php artisan down`) để tránh người dùng ghi dữ liệu trong lúc restore.
2. Restore từ máy CachyOS vào `learnova-mysql`:
   ```bash
   # [Terminal CachyOS]
   FILE="$HOME/learnova-backups/<ten-file-backup>.sql.gz"
   gzip -t "$FILE"
   zcat "$FILE" | railway ssh --service learnova-mysql -- \
     sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE"'
   ```
3. Kiểm tra số bảng và dữ liệu, sau đó bật lại `learnova-web`.

---

## 4. Rollback Quy Trình Chuẩn

> **Nguyên tắc sống còn:** **Rollback Application (Docker Image / Railway Deployment) KHÔNG tự động rollback Database!** Schema MySQL vẫn ở trạng thái mới sau migration. Do đó mọi migration mới phải tuân theo quy tắc **Expand–Contract** (chỉ thêm bảng/cột mới; không xóa hay đổi tên cột đang dùng trong cùng 1 release) để phiên bản code cũ vẫn chạy được trên schema mới.

### 4.1. Rollback nhanh khi lỗi ứng dụng (trong vòng 72h trên gói Hobby / 24h trên Trial)
1. Mở `[Railway Dashboard]` → `learnova-web` → **Deployments**.
2. Tìm deployment gần nhất có trạng thái **SUCCESS** trước bản lỗi.
3. Bấm `...` → **Rollback** → xác nhận.
4. Railway khôi phục ngay image cũ + bộ biến môi trường tương ứng **không cần build lại** (~15–30 giây).
5. Kiểm tra `GET https://<domain>/up` → `200` và kiểm tra logs.

### 4.2. Rollback bằng Git (khi quá hạn retention 72h hoặc cần đồng bộ lịch sử)
```bash
# [Terminal CachyOS] — Tạo PR revert (không force push main!)
git switch main && git pull --ff-only
git switch -c fix/revert-bad-release
git revert -m 1 <MERGE_COMMIT_SHA>
git push -u origin fix/revert-bad-release
# Mở PR -> CI xanh -> Merge main -> Railway tự deploy lại bản cũ
```

### 4.3. Xử lý khi Migration mới không tương thích / thất bại
- **Trường hợp 1 — Migration lỗi ngay trong bước Pre-deploy:** Railway tự hủy deployment, container cũ vẫn đang phục vụ bình thường. Kiểm tra Pre-deploy Logs, sửa migration ở nhánh mới rồi deploy lại.
- **Trường hợp 2 — Migration đã chạy xong nhưng làm hỏng dữ liệu hoặc code cũ không tương thích:**
  1. **KHÔNG** chạy `php artisan migrate:fresh` hay `migrate:rollback` bừa bãi nếu có nguy cơ mất dữ liệu.
  2. Rollback `learnova-web` về deployment cũ.
  3. Nếu schema mới làm code cũ crash → khôi phục database từ bản backup `.sql.gz` gần nhất (mục 3.3), rồi kiểm tra lại toàn bộ chức năng.

---

## 5. Bảng Troubleshooting 15 Lỗi Thường Gặp Trên Railway

| # | Triệu chứng / Lỗi | Nguyên nhân gốc | Cách chẩn đoán & Khắc phục |
|---|---|---|---|
| 1 | **Pre-deploy migration lỗi cú pháp `BINARY`** | Railway MySQL đang chạy mặc định **`mysql:9`** (đã xóa toán tử `BINARY expr` dùng trong 3 migration Learnova) | Đổi image `learnova-mysql` sang **`mysql:8.4`**. Nếu Volume đã init bằng MySQL 9, xóa Volume trống cũ rồi tạo Volume mới và deploy lại |
| 2 | **HTTP `502 Bad Gateway` / `503 Service Unavailable`** | Container `learnova-web` chưa khởi động xong, Nginx không bind đúng `$PORT`, `php-fpm` crash (OOM), hoặc service vừa tỉnh từ Serverless Sleep | Xem **Deploy Logs** & **Metrics (RAM)** của `learnova-web`; kiểm tra `entrypoint.sh` đã chạy `envsubst` thay `${PORT}` và xóa default site Nginx; tăng nhẹ Replica RAM limit nếu OOM |
| 3 | **Laravel HTTP `500 Internal Server Error`** | Thiếu `APP_KEY`, sai quyền thư mục `/var/www/storage`, hoặc lỗi config cache | Mở **Deploy Logs** (`LOG_CHANNEL=stderr` in rõ stacktrace); nếu thấy `Permission denied` trong `storage/` → kiểm tra `chown -R www-data:www-data /var/www/storage` trong `entrypoint.sh` |
| 4 | **`SQLSTATE[HY000] [2002] Connection refused` / `Unknown host`** | `learnova-mysql` chưa khởi động, sai `DB_HOST`, hoặc dùng nhầm Public Host thay vì Private Domain | Đảm bảo `DB_HOST=${{learnova-mysql.RAILWAY_PRIVATE_DOMAIN}}`, `DB_PORT=3306`, cùng chung 1 Project & Environment `production`; xem Logs của `learnova-mysql` |
| 5 | **AWS S3 `403 AccessDenied` / `PermanentRedirect`** | Sai tên bucket, sai `AWS_DEFAULT_REGION`, hoặc IAM Policy thiếu `s3:PutObjectAcl` / `s3:GetObject` / `s3:DeleteObject` | Đối chiếu `AWS_BUCKET`, `AWS_LESSON_ASSETS_BUCKET`, `AWS_DEFAULT_REGION=ap-southeast-1`; kiểm tra Inline Policy của `learnova-railway-s3-runtime` (có đủ `s3:PutObjectAcl` và 2 ARN bucket + `/*`) |
| 6 | **AWS `ExpiredToken` / `InvalidClientTokenId`** | Dán nhầm SSO session token ngắn hạn hoặc đặt nhầm `AWS_SESSION_TOKEN` / `AWS_PROFILE` trên Railway | Xóa `AWS_PROFILE` và `AWS_SESSION_TOKEN` khỏi Railway Variables; dùng Access Key của IAM User `learnova-railway-s3-runtime` |
| 7 | **Upload video báo `413` hoặc bị ngắt giữa chừng** | (a) Quá 520 MB ở Nginx/PHP; (b) Tốc độ upload chậm vượt quá **timeout 5 phút** của Railway Edge Proxy (`specs-and-limits`) | Kiểm tra `client_max_body_size 520M` và `upload_max_filesize=512M`; với buổi demo, dùng file video `10–100 MB` (đảm bảo upload xong dưới 1 phút) |
| 8 | **Livewire upload báo `403 Invalid Signature` hoặc `422`** | Thiếu `$middleware->trustProxies(at: '*')` trong `bootstrap/app.php`, hoặc thư mục `storage/app/private/livewire-tmp` không ghi được | Kiểm tra `bootstrap/app.php` có `trustProxies(at: '*')`, `APP_URL=https://...`, `LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=local` và quyền ghi `/var/www/storage` |
| 9 | **Lỗi `419 Page Expired` (CSRF)** | `SESSION_DRIVER` còn là `file`, hoặc `SESSION_SECURE_COOKIE=true` nhưng Laravel tưởng request là `http://` do thiếu `trustProxies` | Đặt `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`, `trustProxies(at: '*')`, rồi Redeploy |
| 10 | **Mixed Content (trình duyệt chặn CSS/JS/Livewire vì tải qua `http://`)** | `APP_URL` thiếu `https://` hoặc chưa bật `URL::forceScheme('https')` | Sửa `APP_URL=https://<domain>.up.railway.app` và kiểm tra `AppServiceProvider::boot()` ép HTTPS khi `APP_URL` bắt đầu bằng `https://` |
| 11 | **Lỗi `503` khi vào trang Instructor (`/instructor/courses`)** | `COURSE_BASIC_ENABLED` đang là `false` (giá trị mặc định trong `config/course-basic.php`) | Đặt `COURSE_BASIC_ENABLED=true` trên Railway Variables → Redeploy |
| 12 | **Lỗi gửi mã xác nhận payout (`Chưa cấu hình gửi email...`)** | `ManageInstructorPayouts.php:137` chặn `MAIL_MAILER=log` / `array` trên `APP_ENV=production` | Cấu hình SMTP thật (Resend / Mailtrap / Brevo free) qua `MAIL_MAILER=smtp` + `MAIL_HOST/PORT/USERNAME/PASSWORD` → Redeploy |
| 13 | **Scheduler `orders:expire` không chạy** | `ENABLE_SCHEDULER=false`, process `scheduler` trong `supervisord` bị crash, hoặc bảng `cache_locks` lỗi | Chạy `railway ssh --service learnova-web -- supervisorctl status` và `php artisan schedule:list`; xem log `scheduler` |
| 14 | **Deployment thất bại ở bước Build / Pre-deploy** | Lỗi Dockerfile, hết thời gian build, hoặc migration lỗi | Đọc đúng tab **Build Logs** hoặc **Pre-deploy Logs**; build thử lại ở local bằng `docker build -f Dockerfile.railway .` trước khi push |
| 15 | **Cảnh báo vượt ngân sách Railway (75% / 90% / 100%)** | Quên giảm `--innodb-buffer-pool-size=128M` trên MySQL, RAM bị memory leak, hoặc chạy quá nhiều service | Vào **Usage** xem service nào tốn RAM/CPU nhất; giảm buffer pool MySQL, đặt Replica Limits, dừng tạm các service ngoài giờ demo |

---

## 6. Quy trình xử lý sự cố khẩn cấp (Incident Handling trong ngày bảo vệ)

1. **Giữ bình tĩnh — không xóa database hoặc chạy lệnh phá hủy.**
2. Mở ngay **Railway Dashboard → `learnova-web` → Deploy Logs** (và `learnova-mysql` Logs) để đọc dòng lỗi đầu tiên.
3. Nếu vừa deploy code mới gây lỗi → bấm **Rollback** ngay về deployment xanh gần nhất (~30 giây hồi phục).
4. Nếu container bị treo hoặc OOM → bấm **Restart** trên service đó và tạm tăng Replica RAM limit lên `1 GB`.
5. Nếu S3 bị lỗi mạng/credential → kiểm tra lại `AWS_*` Variables; không đổi `APP_KEY`.

---

## 7. Quy trình Tắt & Xóa tài nguyên an toàn sau khi hoàn thành đồ án (Shutdown Checklist)

Thực hiện đúng thứ tự sau khi đã bảo vệ xong và có điểm môn học:

1. **Sao lưu dữ liệu lần cuối:**
   - Chạy backup MySQL về máy CachyOS theo mục **3.2** (`gzip -t` xác nhận OK).
   - Nếu cần giữ video/thumbnail S3, tải về máy bằng `aws s3 sync --profile learnova-admin`.
2. **Dừng / Xóa trên Railway (dừng hoàn toàn phí `$5/tháng`):**
   - Vào project `learnova` → xóa từng service (`learnova-web`, `learnova-mysql`, và `learnova-scheduler` nếu có) + xóa các Volume đi kèm.
   - Vào **Workspace Settings → Billing** → chuyển gói **Hobby** về **Free** (hủy gói thuê bao hằng tháng để không bị trừ tiền tháng sau).
3. **Thu hồi & Dọn dẹp trên AWS (dừng hoàn toàn rủi ro lộ key & phí S3):**
   - IAM Console → tìm user **`learnova-railway-s3-runtime`** → **Deactivate & Delete Access Key** → xóa Inline Policy → **Delete IAM User**.
   - *(Nếu tạo 2 bucket production riêng)* Empty toàn bộ object + **tất cả các object versions** (vì có bật Versioning) rồi **Delete Bucket**.
   - Kiểm tra **Billing → Bills** sau 48 giờ xác nhận không còn phát sinh phí mới.
4. **Dọn dẹp trên GitHub (tùy chọn):**
   - Xóa các bản image cũ không còn dùng trong GitHub Packages (GHCR) nếu muốn giữ sạch dung lượng miễn phí.
   - Giữ nguyên repository, lịch sử Git, PR `#1` và `docs/devops/` làm hồ sơ minh chứng đồ án.
