# Learnova — Hướng dẫn triển khai CI/CD từng bước (A → Z)

> **Đối tượng:** Developer đang học CI/CD, Docker và AWS Deployment qua chính dự án Learnova.
> **Nhánh khảo sát:** `integration/learnova-complete` (khảo sát ban đầu tại `be79058`; trạng thái mới nhất `1e9a446` — xem [Trạng thái thực tế](#trang-thai-thuc-te)).
> **Môi trường máy cá nhân:** CachyOS/Arch Linux, Docker 29, AWS CLI v2 (SSO), GitHub CLI, PHP host 8.5 (dự án chạy PHP 8.3 trong container).
> **Nguyên tắc:** Tài liệu này **chỉ hướng dẫn**. Mọi thao tác push, merge, tạo tài nguyên AWS và deploy đều do **bạn tự thực hiện**, sau khi đã đọc hiểu và được nhóm phê duyệt.

---

<a id="trang-thai-thuc-te"></a>
## Trạng thái thực tế (cập nhật 14/12/2026)

> Mục này ghi **trạng thái đã kiểm chứng** của repo tại thời điểm cập nhật. Các Phase bên dưới vẫn là hướng dẫn đầy đủ; khi hai nơi mâu thuẫn, **mục này là nguồn sự thật mới nhất**.

### A. Git

| Hạng mục | Giá trị |
|---|---|
| Nhánh tích hợp | `integration/learnova-complete` @ `1e9a446` (đã push, fast-forward `e4174ef..95682fc..1e9a446`) |
| Đồng bộ AdminDashboard | Đã merge `origin/AdminDashboard` @ `5503997` (merge commit `95682fc`) |
| Đi trước `main` | 50 commit, không thiếu commit nào của `main` |
| Pull Request | `#1` (Draft) `integration/learnova-complete → main` |
| Nhánh backup | `backup/integration-before-admin-sync-20261214-2127` (@ `e4174ef`) và các backup cũ — **không xóa** |

**Quyết định khi merge `5503997`** (được chủ module Student phê duyệt):
- Bỏ route `GET /learn/{course}` (`courses.learn`) vì nó che route `learning.show` (`/learn/{course:slug}`) và làm hỏng trang học. Mọi link "Vào học ngay" trỏ về `learning.show`.
- Học viên bị thu hồi quyền học: `learning.show` trả **403** kèm thông báo (hợp đồng của `LearningAuthorizationTest`); `revisions.asset` và trang catalog vẫn **404**.
- Giữ nguyên Course Revision, Admin Preview (`revisions.preview`, `revisions.asset`) và Course Publication của tienes.

### B. CI trên GitHub Runner

| Run | Sự kiện | Commit | Kết quả |
|---|---|---|---|
| [`49319322605`](https://github.com/tienes607/Learnova/actions/runs/49319322605) / [`49319340082`](https://github.com/tienes607/Learnova/actions/runs/49319340082) | push / PR `#1` | `95682fc` | FAILED — Pest 977 passed, 1 failed (`AdminFinanceTest:110`); package/test-release/Trivy bị skip |
| [`49323728719`](https://github.com/tienes607/Learnova/actions/runs/49323728719) / [`49323750644`](https://github.com/tienes607/Learnova/actions/runs/49323750644) | push / PR `#1` | `1e9a446` | **SUCCESS** |

Chi tiết run `49323728719` (đã kiểm chứng bằng log và artifact):

| Job / bước | Kết quả |
|---|---|
| `quality`: composer validate, `pint --test`, Node unit tests, audit (report-only) | ✔ |
| `secrets`: gitleaks toàn lịch sử | ✔ |
| `ci`: migrate + Pest | ✔ **978 passed (8298 assertions)** |
| `ci`: `package-release.sh` | ✔ |
| `ci`: `test-release.sh` — OPcache `validate_timestamps=0` (script `set -e`, kiểm tra `exit(1)` nếu khác `0`) | ✔ |
| `ci`: Newman | ✔ 3 requests / 3 assertions / 0 failed |
| `ci`: k6 | ✔ checks 100% (60/60), `http_req_failed` 0% (0/30) |
| `ci`: Trivy (report-only, `--exit-code 0`) | ✔ — xem bảng dưới |
| `publish` | skipped (đúng thiết kế: chỉ push `main` + repo private) |
| Artifact `test-reports` | `junit.xml` (≈422 KB), `clover.xml` (≈888 KB) |
| Artifact `trivy-reports` | `learnova-app.txt`, `learnova-web.txt` |

8 test S3 từng FAIL ở run `49296719563` (`e4174ef`, thiếu tên bucket) đều **pass** trên GitHub Runner ở run mới (đối chiếu `junit.xml` hai run), không có credential AWS trong CI.

**Trivy HIGH/CRITICAL (fixed-only, `--ignore-unfixed`) trên GitHub Runner:**

| Image / lớp | Total | HIGH | CRITICAL | Ghi chú |
|---|---|---|---|---|
| `learnova-app` — Debian 13.8 | 174 | 173 | 1 | 163/167 CVE thuộc `linux-libc-dev` (header kernel, kéo theo bởi các gói `*-dev` dùng để biên dịch extension PHP; container dùng kernel host). CRITICAL `CVE-2026-139281` cũng thuộc `linux-libc-dev`. Còn lại: `openssl`/`libssl3t64`, `libc-bin`, `libzstd1` |
| `learnova-app` — Composer | 4 | 4 | 0 | `laravel/framework` 12.69.1 (fix 12.74.0), `league/commonmark` 2.10.0 (fix 2.10.2), `symfony/http-foundation` 7.4.18 (fix 7.4.19), +1 |
| `learnova-web` — Alpine 3.24.4 | 3 | 3 | 0 | `busybox`, `busybox-binsh`, `ssl_client` |

Hướng vá (PROPOSED, **cần phê duyệt riêng**, chưa làm): (1) PR sửa `docker/Dockerfile.release` — multi-stage hoặc gỡ gói `*-dev` sau `docker-php-ext-install`, `apt-get upgrade` ⇒ loại gần hết CVE lớp OS; (2) PR `composer update` có kiểm soát cho 4 gói trên; (3) rebuild `nginx:alpine` mới nhất. Sau đó mới siết Trivy sang `--exit-code 1` (D9).

### C. Lỗi còn tồn tại (chuyển cho người phụ trách — không tự sửa)

**C1. `tests/Feature/EndToEnd/AdminFinanceTest.php` › "a cancelled bank transfer releases the sale…" — ĐÃ SỬA ở `1e9a446` (lỗi có sẵn từ `2c5cc9e`, không do merge)**

Chuỗi nguyên nhân đã chứng minh bằng thí nghiệm đối chứng (tắt `livewire.temporary_file_upload.cleanup` → test PASS, 70 assertions; giữ nguyên → FAIL):
1. `tests/Support/Checkout.php:17` — `configureTestCheckout()` gọi `travelTo('2050-03-01 01:00:00')`.
2. Livewire lưu ảnh biên nhận + file meta `.json` vào disk test `tmp-for-tests` với **mtime thật** (2026).
3. `_finishUpload()` → `cleanupOldUploads()` so `now()->subDay()` (2050) với mtime (2026) ⇒ coi là file cũ ⇒ **xóa cả ảnh và `.json`**.
4. Constructor `TemporaryUploadedFile` gọi `@touch()` ⇒ tạo lại file **0 byte**.
5. Không có `.json` ⇒ MIME = `application/octet-stream` ⇒ `acceptedFileTypes(['image/jpeg','image/png','image/webp'])` báo lỗi ⇒ không có notification ⇒ payout vẫn `requested`.

Đây là lỗi **môi trường test**, không phải lỗi nghiệp vụ chi trả. Cách sửa (được chủ dự án phê duyệt, chỉ phần test setup): `tests/Support/Checkout.php` — trong `configureTestCheckout()`, ngay cạnh `travelTo(...)`, thêm `'livewire.temporary_file_upload.cleanup' => false`. Không sửa `ViewPayout`, `ManageInstructorPayouts`, không sửa/xóa assertion. Kết quả: 61/61 test của 5 file dùng helper này pass; toàn suite 978/978 (local mô phỏng CI và GitHub Runner).

Việc cho tienes: **xác nhận** bản sửa này khi đồng bộ ngược về `AdminDashboard` (hoặc cherry-pick `1e9a446`), để CI của nhánh `AdminDashboard` cũng xanh.

**C2. Phát hiện từ code review `95682fc` (đã kiểm chứng: có sẵn trên AdminDashboard, không do merge)**

| # | File | Vấn đề | Đề xuất cho tienes |
|---|---|---|---|
| R1 | `app/Filament/Support/RevenueReportMetrics.php` `detailRows()` | Chế độ mặc định gộp cả refund (số dương) vào danh sách, trong khi thẻ "Tổng sau điều chỉnh" = payments + adjustments ⇒ danh sách không cộng ra tổng, refund trông như doanh thu | Bỏ `$refunds` khỏi union mặc định (đã có view `refunds` riêng) hoặc hiển thị âm và tính vào tổng |
| R2 | `LessonAssetStorage::streamRevisionFile()` | Admin Preview trên disk **S3** không hỗ trợ `Range` ⇒ không tua được, Safari/iOS có thể không phát; bản gốc dùng `$disk->response()` cũng vậy | Truyền `Request` từ `CourseRevisionController::asset` vào `stream($asset, $request)` hoặc redirect sang `temporaryUrl()` |
| R3 | `CourseRevisionController::asset` (nhánh `grantedTo`) | Sau khi bỏ `courses.learn`, nhánh cho học viên không còn trang nào dẫn tới nhưng URL `/revisions/{id}/assets/{n}` vẫn phục vụ file không ký, không TTL cho người có grant | Cân nhắc giới hạn route cho Admin Preview; cần sửa kèm assert dòng 55 của `CourseRevisionControllerTest` (thuộc tienes) |

**C3. Scheduler production** — `orders:expire` chạy mỗi phút nhưng stack production chưa có scheduler ⇒ xem [Scheduler](#scheduler-production) (D24, PROPOSED).

### D. Đối chiếu với tài liệu CI/CD của giảng viên (Phần 9)

| # | Yêu cầu giảng viên | Learnova | Trạng thái |
|---|---|---|---|
| 1 | Dockerfile + docker-compose | `Dockerfile`, `docker-compose.yml`, `docker/Dockerfile.release`, `docker/production/docker-compose.prod.yml` | VERIFIED |
| 2 | Tài khoản registry + Secrets (`DOCKERHUB_USERNAME`, `DOCKERHUB_TOKEN`) | Dùng **GHCR** (mục 6.2 của tài liệu cho phép "Docker Hub / GitHub Container Registry"); xác thực bằng `GITHUB_TOKEN` tự cấp ⇒ **không cần** tạo secret | READY (chỉ chạy khi push `main`) |
| 3 | `ci.yml` lint + test trên push/PR | Job `quality` (Pint, composer validate, Node tests, audit) + `ci` (MySQL, Pest, build) trên push/PR vào `main`, `integration/**` | VERIFIED (run `49323728719`, `49323750644`) |
| 4 | CD chỉ trên `main`, `needs` CI | Job `publish`: `needs: [ci, secrets]`, `if: push && main && repository.private` | READY |
| 5 | Branch Protection bắt buộc CI | BLOCKED: rulesets/branch protection trả **403** (repo private, gói Free); bạn có quyền `push/triage`, **không** phải admin ⇒ chỉ `tienes607` cấu hình được | BLOCKED → Method D |
| 6 | Status Badge | `README.md` dòng 3 | VERIFIED |
| 7 | Demo feature → PR → CI → merge → CD | PR `#1` đang Draft; chưa merge `main` ⇒ `publish` chưa chạy lần nào | NOT VERIFIED |

**Docker Hub hay GHCR?**

| Tiêu chí | Docker Hub (ví dụ của giảng viên) | GHCR (Learnova đang dùng) |
|---|---|---|
| Tài khoản | Cần tài khoản Docker Hub riêng | Dùng luôn tài khoản/repo GitHub |
| Secrets | `DOCKERHUB_USERNAME`, `DOCKERHUB_TOKEN` (secret dài hạn, phải xoay vòng) | `GITHUB_TOKEN` do Actions cấp mỗi run, tự hết hạn |
| Quyền | Token có quyền theo tài khoản Docker Hub | `permissions: packages: write` chỉ trong job `publish` |
| Riêng tư | Gói Free: giới hạn repo private | Package private gắn với repo private |
| Tag | Ví dụ dùng `:latest` (không truy vết được) | `app-<SHA>`, `web-<SHA>` (truy vết từng commit, rollback được) |

Kết luận (PROPOSED): **giữ GHCR**. Đáp ứng đúng mục 6.2 của giảng viên, an toàn hơn (không có secret dài hạn) và tag theo SHA tốt hơn `:latest`. Trong báo cáo đồ án, giải thích rằng bước 2 "tạo Docker Hub + Secrets" được thay bằng GHCR + `GITHUB_TOKEN`. Chỉ chuyển sang Docker Hub nếu giảng viên **bắt buộc**; khi đó cần thêm 2 secret và bước `docker/login-action` — chưa triển khai.

⚠️ Lưu ý: điều kiện `github.event.repository.private` của job `publish` ⇒ nếu chọn chuyển repo sang **Public** để có Branch Protection miễn phí thì `publish` sẽ **bị bỏ qua**; phải sửa điều kiện này trong cùng PR.

### E. Kế hoạch Branch Protection và PR vào `main` (PROPOSED)

| Phương án | Ai làm | Điều kiện | Hệ quả |
|---|---|---|---|
| A. `tienes607` đăng ký GitHub Student Developer Pack (GitHub Pro) | Chủ repo | Email sinh viên | Bật được ruleset `.github/main-ruleset.json` trên repo private |
| B. Chuyển repo sang Public | Chủ repo, cả nhóm đồng ý | gitleaks toàn lịch sử sạch | Phải sửa điều kiện `repository.private` của `publish` |
| D. Quy ước nhóm + pre-push hook (đang dùng, APPROVED) | Mỗi thành viên | — | Không cưỡng chế phía server; ghi BLOCKED + bằng chứng 403 vào báo cáo |

Trình tự PR `#1` → `main` (chỉ khi bạn phê duyệt):
1. (C1 đã sửa ở `1e9a446`.) Nếu tienes push thêm lên `AdminDashboard`, đồng bộ lại theo mục F.
2. CI của PR `#1` xanh toàn bộ (quality, secrets, ci).
3. Chuyển PR khỏi Draft: `gh pr ready 1 --repo tienes607/Learnova`; nhờ thành viên review.
4. Merge bằng **Create a merge commit** (D10) trên giao diện GitHub — không push thẳng `main`.
5. Theo dõi run `push` trên `main`: job `publish` đẩy `ghcr.io/tienes607/learnova:app-<SHA>` và `:web-<SHA>`; chụp màn hình làm minh chứng.

### F. Đồng bộ bản sửa của tienes (khi `AdminDashboard` có commit mới)

```bash
git switch integration/learnova-complete
git fetch origin --prune
git log --oneline integration/learnova-complete..origin/AdminDashboard        # xem có gì mới
git branch "backup/integration-before-admin-sync-$(date +%Y%m%d-%H%M)"
git merge --no-ff --no-commit origin/AdminDashboard
git diff --cached --stat                                                        # rà soát phạm vi
docker compose exec -T -e DB_DATABASE=learnova_test app php artisan migrate --force   # chỉ DB test
docker compose exec -T app php -d memory_limit=1G vendor/bin/pest --compact
docker compose exec -T app node --test tests/Unit/*.test.js
docker compose exec -T app vendor/bin/pint --test
git commit                                                                      # nếu mọi thứ đạt
git push origin integration/learnova-complete                                   # không --force
```
Kiểm tra riêng: tienes **không** thêm lại route `GET /learn/{course}` (chạy `php artisan route:list --path=learn`), và `CourseRevisionControllerTest` vẫn kỳ vọng 403 cho học viên bị thu hồi.

### G. AWS read-only audit (Bước 31–34, 14/12/2026 — chỉ lệnh `get/list/describe`, không tạo/sửa gì)

| Hạng mục | Kết quả thực tế | So với kế hoạch |
|---|---|---|
| `sts get-caller-identity` | `learnova-admin` → permission set `LearnovaBootstrapAdmin`; `learnova-dev` → `LearnovaThumbnailDevelopment`; cùng 1 account; region `ap-southeast-1` | ✔ SSO, credential tạm thời (D8) |
| IAM | 0 IAM user; chỉ 2 role `AWSReservedSSO_*` | ✔ Không có access key dài hạn |
| GitHub OIDC provider | **Chưa có** (`OpenIDConnectProviderList: []`) | Bước 35 — chờ phê duyệt |
| ECR | **0** repository | Bước 36 — chờ phê duyệt |
| EC2 / EIP / SSM document | 0 / 0 / 0 | Không có tài nguyên tính phí theo giờ |
| AWS Budgets | **Đã có**: `My Monthly Cost Budget` (100 USD/tháng; cảnh báo ACTUAL > 85 và > 100, FORECASTED > 100; 1 người nhận) và `My Zero-Spend Budget` (1 USD; ACTUAL > 0,01 USD; 1 người nhận) | Bước 33: cân nhắc **sửa** budget có sẵn về `<MONTHLY_BUDGET_USD>` thay vì tạo thêm |
| Chi tiêu tháng hiện tại | ActualSpend **0,929 USD**, Forecast **2,088 USD** (đã vượt ngưỡng Zero-Spend) | Xem chi tiết miễn phí ở Billing → Bills (không dùng Cost Explorer API vì tính phí 0,01 USD/request) |

**S3 dev buckets:**

| Kiểm tra | `learnova-dev-thumbnails` | `learnova-dev-lesson-assets` | Kế hoạch prod (Bước 48–50) |
|---|---|---|---|
| Public Access Block | 4/4 `true` | 4/4 `true` | 4/4 ✔ |
| Object Ownership | `BucketOwnerEnforced` | `BucketOwnerEnforced` | ✔ |
| Encryption | `AES256` + Bucket Key | `AES256` + Bucket Key | SSE-S3 ✔ |
| Policy status | `IsPublic=False` | `IsPublic=False` | ✔ |
| Bucket policy | `DenyInsecureTransport` | `DenyInsecureTransport` | **Bổ sung vào Bước 48** (đã cập nhật) |
| CORS | Không có (`NoSuchCORSConfiguration`) | Không có | ✔ D14 |
| Versioning | `Enabled` | `Enabled` | ✔ |
| Lifecycle | **Không có** | **Không có** | Prod có abort multipart 2 ngày + noncurrent 30 ngày; dev nên thêm để tránh tích lũy version cũ (cần phê duyệt — thay đổi S3) |
| Dung lượng | 4 object, 374 788 B | 6 object, 29 918 159 B | — |

---

## Cách đọc tài liệu này

1. Làm **lần lượt** từ Bước 1 đến Bước 77. Các bước được đánh số liên tục qua mọi Phase.
2. Mỗi bước có đủ 21 mục theo một mẫu cố định, mỗi mục ghi số trong ngoặc, ví dụ **(2) Mục tiêu**, **(9) Câu lệnh**. Mục nào không áp dụng sẽ ghi rõ "Không áp dụng".
3. Đánh dấu `[x]` vào checklist sau khi bạn **có bằng chứng thật** (output terminal, ảnh chụp màn hình, link GitHub Actions run).
4. Thay các **placeholder** dạng `<ANGLE_BRACKET>` bằng giá trị thật của bạn. Tuyệt đối **không** commit giá trị bí mật (mật khẩu, `APP_KEY`, `VNPAY_HASH_SECRET`).
5. Đáp án câu hỏi kiểm tra kiến thức nằm trong khối `<details>`; hãy tự trả lời trước rồi mới mở ra.

### Ký hiệu trạng thái

| Ký hiệu | Ý nghĩa |
|---|---|
| **VERIFIED** | Đã có bằng chứng chạy thật |
| **READY** | Đã có, chưa chạy trong ngữ cảnh mới |
| **PARTIAL** | Có một phần, còn thiếu |
| **MISSING** | Chưa có |
| **FAILED** | Đã chạy và lỗi |
| **BLOCKED** | Bị chặn bởi điều kiện bên ngoài |
| **NOT VERIFIED** | Chưa kiểm chứng |
| **PROPOSED** | Đề xuất, **chưa được phê duyệt** |
| **APPROVED** | Đã được bạn/nhóm phê duyệt (tài liệu này **không tự gán** trạng thái này) |

### Placeholder dùng trong tài liệu

| Placeholder | Ý nghĩa | Cách xác định |
|---|---|---|
| `<AWS_ACCOUNT_ID>` | Mã tài khoản AWS 12 chữ số | `aws sts get-caller-identity --profile learnova-admin` |
| `<AWS_REGION>` | Region triển khai (PROPOSED: `ap-southeast-1`, Singapore, trùng region S3 hiện tại) | Xem `.env` → `AWS_DEFAULT_REGION` |
| `<GITHUB_OWNER>/<GITHUB_REPO>` | Hiện tại là `tienes607/Learnova` | `gh repo view --json nameWithOwner` |
| `<EC2_INSTANCE_ID>` | ID máy EC2, dạng `i-0abc...` | EC2 Console → Instances |
| `<EC2_PUBLIC_IP>` | IP công khai của EC2 / Elastic IP | EC2 Console → Instance → Public IPv4 |
| `<DOMAIN>` | Tên miền, ví dụ `learnova.example.com` | Nhà cung cấp domain |
| `<ECR_REGISTRY>` | `<AWS_ACCOUNT_ID>.dkr.ecr.<AWS_REGION>.amazonaws.com` | ECR Console |
| `<PROD_THUMBNAIL_BUCKET>` | Bucket thumbnail production | Bước 48 |
| `<PROD_LESSON_BUCKET>` | Bucket video/PDF production | Bước 48 |
| `<BACKUP_BUCKET>` | Bucket chứa bản backup DB | Bước 69 |
| `<MONTHLY_BUDGET_USD>` | Ngân sách tối đa/tháng | Bạn tự quyết định |
| `<DEADLINE>` | Hạn bảo vệ đồ án | Bạn tự điền |

---

## Mục lục

- [**Trạng thái thực tế (cập nhật 14/12/2026)**](#trang-thai-thuc-te)
- [Tổng quan nhanh & sơ đồ](#tong-quan)
- [PHASE 0 — Audit & Discovery (Bước 1–3)](#phase-0)
- [PHASE 1 — Git Workflow & Repository Preparation (Bước 4–12)](#phase-1)
- [PHASE 2 — CI/CD Architecture Design (Bước 13–14)](#phase-2)
- [PHASE 3 — Local CI Baseline (Bước 15–19)](#phase-3)
- [PHASE 4 — GitHub Actions CI Pipeline (Bước 20–25)](#phase-4)
- [PHASE 5 — Docker Production Preparation (Bước 26–30)](#phase-5)
- [PHASE 6 — AWS Account & Security Preparation (Bước 31–35)](#phase-6)
- [PHASE 7 — Container Registry: Amazon ECR / GHCR (Bước 36–38)](#phase-7)
- [PHASE 8 — Amazon EC2 (Bước 39–44)](#phase-8)
- [PHASE 9 — Production Database (Bước 45–47)](#phase-9)
- [PHASE 10 — AWS S3 Production Integration (Bước 48–51)](#phase-10)
- [PHASE 11 — Manual Deployment (Bước 52–55)](#phase-11)
- [PHASE 12 — Continuous Deployment Pipeline (Bước 56–60)](#phase-12)
- [PHASE 13 — Domain, DNS & HTTPS (Bước 61–64)](#phase-13)
- [PHASE 14 — Monitoring, Logging & Alerting (Bước 65–68)](#phase-14)
- [PHASE 15 — Backup & Rollback (Bước 69–72)](#phase-15)
- [PHASE 16 — Final Testing & Production Acceptance (Bước 73–75)](#phase-16)
- [PHASE 17 — Daily Development Workflow (Bước 76–77)](#phase-17)
- [Phụ lục A — Bảng thuật ngữ](#phu-luc-a)
- [Phụ lục B — Bảng tổng hợp AWS Resources](#phu-luc-b)
- [Phụ lục C — Dự toán chi phí (nguồn AWS chính thức)](#phu-luc-c)
- [Phụ lục D — Environment Variables production](#phu-luc-d)
- [Phụ lục E — GitHub Secrets & Variables](#phu-luc-e)
- [Phụ lục F — IAM Roles & Permissions](#phu-luc-f)
- [Phụ lục G — Checklist tổng thể trước production](#phu-luc-g)
- [Phụ lục H — Troubleshooting Guide](#phu-luc-h)
- [Phụ lục I — Nhật ký quyết định (Decision Log)](#phu-luc-i)
- [Phụ lục J — Tài liệu chính thức để đọc thêm](#phu-luc-j)

---

<a id="tong-quan"></a>
## Tổng quan nhanh & sơ đồ

### Bức tranh tổng thể

Hiện tại Learnova **đã có CI** chạy trên GitHub Actions (`.github/workflows/ci.yml`), gồm 3 job:

- `quality`: kiểm tra composer validate và Pint;
- `ci`: MySQL service → Pest → Vite build → đóng gói release → build 2 image Docker → kiểm thử HTTP bằng Newman và k6;
- `publish`: đẩy image lên GHCR, chỉ khi push vào `main`.

Phần **còn thiếu** là CD (đưa image lên server và chạy), production compose, kết nối AWS bằng OIDC, backup, monitoring và HTTPS.

Lộ trình gồm 5 chặng: **làm sạch Git → xác minh baseline → củng cố CI → chuẩn bị Docker production → dựng AWS → deploy thủ công → tự động hóa CD → HTTPS/monitoring/backup → nghiệm thu**.

### Sơ đồ kiến trúc đích (PROPOSED — chưa phê duyệt)

```mermaid
flowchart LR
  subgraph GitHub
    Dev[Developer] -->|Pull Request| Repo[(Repo tienes607/Learnova)]
    Repo --> CI[GitHub Actions<br/>ci.yml]
    CI --> CD[GitHub Actions<br/>deploy.yml]
  end
  subgraph AWS["AWS — <AWS_REGION>"]
    OIDC[IAM OIDC Provider] --> RoleP[Role: learnova-gha-ecr-push]
    OIDC --> RoleD[Role: learnova-gha-deploy]
    ECR[(Amazon ECR<br/>learnova-app / learnova-web)]
    SSM[Systems Manager<br/>Run Command]
    subgraph EC2["EC2 learnova-production (Ubuntu 24.04, Docker Compose)"]
      Web[web: nginx] --> App[app: php-fpm Laravel]
      App --> DB[(db: MySQL 8.4<br/>hoặc RDS)]
    end
    S3T[(S3 private<br/>thumbnails)]
    S3L[(S3 private<br/>lesson videos/PDF)]
    S3B[(S3 backups)]
  end
  CI -->|OIDC| RoleP -->|push :sha| ECR
  CD -->|OIDC| RoleD -->|send-command| SSM --> EC2
  EC2 -->|pull :sha| ECR
  App -->|Instance Profile| S3T
  App -->|Instance Profile| S3L
  EC2 -->|mysqldump| S3B
  User[Người dùng] -->|HTTP/HTTPS| Web
  User -->|Presigned URL| S3L
```

### Sơ đồ CI/CD Pipeline đích (PROPOSED)

```mermaid
flowchart TD
  A[Push / Pull Request] --> Q[quality<br/>composer validate · Pint · composer audit<br/>Node unit tests · npm audit]
  A --> S[secrets<br/>gitleaks]
  Q --> C[ci<br/>MySQL service · migrate · Pest + JUnit<br/>Vite build · package-release<br/>test-release: /up · CSS · Newman · k6<br/>Trivy scan]
  C -->|chỉ push main| P[publish<br/>OIDC → ECR :sha]
  S --> P
  P --> M{Phê duyệt thủ công<br/>workflow_dispatch}
  M --> D[deploy<br/>OIDC → SSM → deploy.sh :sha]
  D --> H[Health check /up<br/>tự rollback nếu lỗi]
  H --> X[Public smoke test]
```

### Sơ đồ Git Workflow (PROPOSED — GitHub Flow + nhánh tích hợp)

```mermaid
gitGraph
  commit id: "main d335d17"
  branch integration/learnova-complete
  commit id: "tích hợp Student+Instructor"
  commit id: "sync AdminDashboard fcc9814"
  branch ci/improve-pipeline
  commit id: "ci: node tests, audit"
  commit id: "ci: secrets, trivy"
  checkout integration/learnova-complete
  merge ci/improve-pipeline id: "PR #ci"
  checkout main
  merge integration/learnova-complete id: "PR → main (CI xanh)"
  commit id: "tag v1.0.0"
```

### Sơ đồ Deployment Workflow (PROPOSED)

```mermaid
sequenceDiagram
  autonumber
  actor Dev as Bạn
  participant GH as GitHub Actions
  participant STS as AWS STS (OIDC)
  participant ECR as Amazon ECR
  participant SSM as AWS SSM
  participant EC2 as EC2 deploy.sh
  participant DB as MySQL
  Dev->>GH: Run workflow "Deploy" (image_tag = SHA)
  GH->>GH: Kiểm tra CI của SHA đã success trên main
  GH->>STS: AssumeRoleWithWebIdentity (JWT)
  STS-->>GH: Temporary credentials (1h)
  GH->>ECR: describe-images (app + web :SHA tồn tại?)
  GH->>SSM: send-command Learnova-Deploy(ImageTag=SHA)
  SSM->>EC2: chạy /opt/learnova/deploy.sh SHA
  EC2->>ECR: docker login + pull :SHA
  EC2->>DB: backup (mysqldump) trước migrate
  EC2->>DB: php artisan migrate --force (image mới)
  EC2->>EC2: docker compose up -d (đổi IMAGE_TAG)
  EC2->>EC2: curl /up (30 lần × 4s)
  alt healthy
    EC2-->>SSM: Success + ghi releases.log
  else unhealthy
    EC2->>EC2: rollback IMAGE_TAG cũ
    EC2-->>SSM: Failed
  end
  SSM-->>GH: Status + stdout
  GH->>GH: curl https://<DOMAIN>/up
```

---

<a id="phase-0"></a>
## PHASE 0 — Audit & Discovery

### 0.A. Kết quả kiểm toán (14/12/2026, chế độ read-only)

| Thành phần | Trạng thái | Bằng chứng / Ghi chú |
|---|---|---|
| `.github/workflows/ci.yml` job `quality` (composer validate `--strict`, Pint `--test`) | **VERIFIED** | Run `49270979175` (nhánh `AdminDashboard`, 14/12) — success |
| Job `ci` (MySQL 8.4 service, migrate, Pest + coverage, Vite build) | **VERIFIED** | Như trên, ~5 phút. Chỉ chạy trên code `AdminDashboard`, **chưa** chạy trên `integration/learnova-complete` |
| `.github/scripts/package-release.sh` | **VERIFIED** | `git archive` + `composer install --no-dev` + `route:list` + kiểm tra `manifest.json` |
| `docker/Dockerfile.release` (target `app` php-fpm, `web` nginx) | **VERIFIED** | Build thành công trong CI |
| `.github/scripts/test-release.sh` (ini 512M/520M, `/up`, CSS asset, Newman, k6) | **VERIFIED / FLAKY** | Run `49235688584` lỗi `curl: (56) Connection reset by peer`; `--retry-connrefused` không retry lỗi *reset* |
| Newman `tests/api/Learnova.postman_collection.json` | **PARTIAL** | Chỉ có 3 request: health, purchase history (guest), VNPay IPN thiếu tham số |
| k6 `tests/api/load.js` | **PARTIAL** | 3 VU × 10 s, chỉ gọi IPN. Là smoke/performance tối thiểu |
| Node unit tests (`tests/Unit/*.test.js`, 16 test) | **MISSING trong CI** | `package.json` không có script `test`; `ci.yml` không gọi `node --test` |
| Job `publish` → GHCR | **READY** | Chưa chạy lần nào, vì chỉ kích hoạt khi push `main` |
| `.github/main-ruleset.json` | **BLOCKED** | API trả `403 Upgrade to GitHub Pro or make this repository public` |
| GitHub Environments | **PARTIAL** | Đã có env `Testing`; quy tắc bảo vệ chưa xác minh |
| Security scan (composer/npm audit, secret scan, image scan) | **MISSING** | |
| Workflow deploy (CD), OIDC, ECR | **MISSING** | `.env.example` chỉ nhắc OIDC trong comment |
| Compose production | **MISSING** | `docker-compose.yml` là cấu hình dev: bind mount, MySQL publish cổng `3308`, user root |
| Health check Laravel `/up` | **VERIFIED** | `bootstrap/app.php:14` |
| Bền vững dữ liệu runtime (session/cache/log/public disk) | **MISSING** | Session và cache dùng driver `file` nằm trong container → mất khi redeploy |
| Queue worker | **Không cần** | `QUEUE_CONNECTION=sync`, không có class Job |
| Scheduler (`schedule:work` / `schedule:run`) | **BẮT BUỘC — MISSING trong stack production** | Cập nhật sau khi merge `5503997`: `routes/console.php` có `orders:expire` chạy **mỗi phút** (`withoutOverlapping`). `php artisan schedule:list` xác nhận. `docker-compose.prod.yml` chưa có service scheduler → xem mục [Scheduler](#scheduler-production) |
| Cấu hình S3 (`config/filesystems.php`) | **VERIFIED (code)** | Disk `course_thumbnails_s3` và `lesson_assets_s3` không có static key, dùng Default Credential Provider Chain |
| Credential trên máy | **VERIFIED tốt** | AWS SSO (`learnova-dev`, `learnova-admin`, `learnova-thumbnail-dev`), không có `~/.aws/credentials`; `.env` được gitignore |
| Pest 778 / Node 16 / Vite / Docker release trên nhánh tích hợp | **NOT VERIFIED** (theo audit này) | Mới chỉ có số liệu trong `docs/integration/learnova-integration-report.md`, cần chạy lại ở Phase 3 |

### 0.B. Phân tích Git branches

| Nhánh | SHA local | Ghi chú |
|---|---|---|
| `integration/learnova-complete` (HEAD) | `be79058` | **Chưa có trên remote**. Upstream **trỏ nhầm** về `origin/AdminDashboard` |
| `origin/AdminDashboard` (local cache) | `1ce9579` | **Đã cũ**: remote thật hiện là `fcc9814` vì đồng đội đã push thêm |
| `feat/merge-student-into-admin-dashboard` | `786745a` | Nhánh gốc, phải bảo toàn |
| `origin/main` | `d335d17` | Skeleton cũ (31/10). Là tổ tiên của HEAD, nên PR vào `main` có thể fast-forward |
| `main` (local) | `af2fd13` | Đi sau `origin/main` 1 commit |
| `backup/*` (4 nhánh) | — | Bản backup trước khi tích hợp, giữ nguyên |

### 0.C. Blocker trước production (từ báo cáo tích hợp, mục L.3 — chưa tái xác minh)

| # | Blocker | Mức độ | Module / Người phụ trách |
|---|---|---|---|
| B1 | Admin Save làm `courses.thumbnail = NULL` (`CourseForm.php:115` dùng disk `public`) | CRITICAL | Admin |
| B2 | `CoursePolicy::updateAsInstructor` khóa giảng viên sau khi v1 bị từ chối | CRITICAL | Cần bạn phê duyệt |
| B3 | Nút Đăng ký miễn phí / Mua khóa học chưa nối backend | CRITICAL (gap) | Payment |
| B4 | VNPay IPN không throttle, ghi DB **trước** khi kiểm HMAC | HIGH | Payment |
| B5 | `role_permissions` mâu thuẫn với `can_buy` | HIGH | Payment/Admin |
| B6 | `POST /login`, `POST /register` chưa gắn throttle | MEDIUM | Auth |
| B7 | `VnpayGateway` hardcode endpoint sandbox | MEDIUM | Payment |
| B8 | Chưa có Browser E2E tự động | NOT VERIFIED | Chung |

> **Liên quan đến hạ tầng:** B1 sẽ nặng hơn khi chạy container, vì disk `public` nằm trong volume của container `app`. Theo thiết kế ở Phase 5, ảnh Admin upload sẽ nằm trong volume `storage`. Nginx chỉ phục vụ được nếu symlink `public/storage` trỏ đúng, mà điều này lại phụ thuộc vào cách module Admin xử lý.

### 0.D. Quyết định cần phê duyệt (tất cả đang **PROPOSED**)

Xem [Phụ lục I — Decision Log](#phu-luc-i): D1 → D12.

---

### Bước 1 — Tái xác nhận hiện trạng repository bằng chính tay bạn

**(2) Mục tiêu:** Tự chạy lại các lệnh audit để hiểu repository, thay vì tin hoàn toàn vào báo cáo.

**(3) Kiến thức nền:**
- **Working tree** là các file bạn đang thấy. **Index (staging)** là những gì sẽ vào commit tiếp theo. **HEAD** là commit hiện tại.
- **Remote-tracking branch** (`origin/xxx`) là *bản chụp* nhánh remote ở lần `fetch` gần nhất, không tự cập nhật.

**(4) Tại sao:** Báo cáo cũ có thể sai. Mọi quyết định CI/CD phải dựa trên trạng thái thật.

**(5) Vị trí trong pipeline:** Giai đoạn *Source*, trước mọi giai đoạn khác.

**(6) Điều kiện:** Đang ở thư mục repo; `git status` sạch.

**(7) Công cụ:** `git`, `gh`.

**(8)(9)(10) Thao tác, câu lệnh, giải thích:**

```bash
cd ~/Documents/hk1-Nam4/chuyen_de_tong_hop/code/Learnova-main
git status -sb
```
`-s` (short) in gọn; `-b` hiện tên nhánh và upstream, ví dụ `## integration/learnova-complete...origin/AdminDashboard [ahead 8]`.

```bash
git branch -a -vv
```
`-a` liệt kê cả nhánh local lẫn remote; `-vv` hiện SHA, upstream và trạng thái ahead/behind.

```bash
git log --oneline --graph --decorate -20
```
`--graph` vẽ cây commit; `--decorate` gắn tên nhánh/tag vào commit.

```bash
git ls-files .github docker Dockerfile docker-compose*.yml tests/api
```
Liệt kê các file *được Git theo dõi* liên quan tới CI/CD, giúp phân biệt với file chỉ có trên máy (như `docker-compose.override.yml`).

```bash
gh run list -R tienes607/Learnova -L 10
gh run view <RUN_ID> -R tienes607/Learnova
```
Xem 10 lần chạy workflow gần nhất và chi tiết từng job. Lệnh này chỉ đọc.

**(11)(12) File:** Không tạo hay sửa file.

**(13) GitHub UI:** Mở `https://github.com/tienes607/Learnova/actions` → chọn workflow **CI/CD** → xem run mới nhất → bấm vào job `ci` để xem log từng step.

**(14) Kết quả mong đợi:** Thấy đúng các thông tin ở bảng 0.A/0.B.

**(15) Cách kiểm tra:** So sánh output của bạn với bảng 0.B. Ghi lại mọi khác biệt.

**(16)(17) Lỗi thường gặp:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `gh: Not logged in` | Chưa đăng nhập GitHub CLI | `gh auth login` (chọn HTTPS, browser) |
| `HTTP 404` khi `gh run list` | Không có quyền repo hoặc sai tên repo | `gh repo view tienes607/Learnova`; nhờ chủ repo mời bạn |

**(18) Bảo mật & chi phí:** Không phát sinh. Không dán output có token vào nơi công khai.

**(19) Rollback:** Không cần, vì các lệnh chỉ đọc.

**(20) Checklist:**
- [ ] Đã chạy `git status -sb` và `git branch -a -vv`
- [ ] Đã xem run CI mới nhất trên GitHub
- [ ] Đã ghi chú khác biệt so với bảng 0.A/0.B (nếu có)

**(21) Câu hỏi kiểm tra:**
1. `origin/AdminDashboard` có tự cập nhật khi đồng đội push không?
<details><summary>Đáp án</summary>Không. Đó chỉ là bản chụp local tại lần <code>git fetch</code>/<code>git pull</code> gần nhất. Phải chạy <code>git fetch</code> thì nó mới cập nhật. Đây chính là lý do audit phát hiện local ghi <code>1ce9579</code> trong khi remote đã là <code>fcc9814</code>.</details>

---

### Bước 2 — Khắc phục cảnh báo `prowl: command not found` (hook an toàn)

**(2) Mục tiêu:** Hiểu và xử lý lỗi `prowl: command not found` xuất hiện mỗi khi Claude Code chạy lệnh Bash/Grep/Glob.

**(3) Kiến thức nền:**
- **Hook** của Claude Code là lệnh shell tự chạy ở một thời điểm cố định, ví dụ `PreToolUse` chạy *trước* mỗi lần agent dùng tool.
- Plugin `prowl` (cài ở `~/.claude/skills/prowl/`) khai báo hook trong `~/.claude/skills/prowl/hooks/hooks.json`:
  ```json
  { "hooks": { "PreToolUse": [ { "matcher": "Grep|Glob|Bash",
      "hooks": [ { "type": "command", "command": "prowl _search-advisory" } ] } ] } }
  ```
- Audit xác nhận binary `prowl` **không có trong `PATH`**: hook gọi `prowl`, shell không tìm thấy, nên trả về exit code 127 và in ra `prowl: command not found`.
- Hook lỗi với exit code khác 2 **không chặn** tool, chỉ hiện cảnh báo. Vì vậy lỗi này **không ảnh hưởng** đến code hay CI/CD của Learnova.

**(4) Tại sao:** Cảnh báo lặp lại gây nhiễu log và dễ che khuất lỗi thật.

**(5) Vị trí:** Môi trường phát triển cá nhân, nằm ngoài pipeline.

**(6) Điều kiện:** Có quyền trên thư mục `~/.claude`.

**(7) Công cụ:** `command -v`, `cat`, Claude Code `/plugin` hoặc `/hooks`.

**(8)(9)(10) Thao tác:**

1) Chẩn đoán:
```bash
command -v prowl || echo "prowl chưa được cài"
cat ~/.claude/skills/prowl/hooks/hooks.json
```
`command -v` in ra đường dẫn của lệnh nếu tìm thấy trong `PATH`; nếu không tìm thấy thì trả mã lỗi.

2) Chọn **một** trong hai cách xử lý:
- **Cách A — Cài Prowl** (nếu bạn muốn dùng code index của Prowl): làm theo tài liệu chính thức của Prowl, đặt binary vào `~/.local/bin` (thư mục này đã có trong `PATH`), rồi kiểm tra bằng `prowl --version`. *Không cài từ nguồn không rõ.*
- **Cách B — Tắt plugin/hook** (khuyến nghị nếu không dùng Prowl): trong Claude Code gõ `/plugin`, chọn plugin `prowl` → **Disable**. Hoặc gõ `/hooks` để xem và gỡ hook `PreToolUse` của prowl. Ưu tiên dùng UI thay vì sửa tay file JSON.

3) Nếu buộc phải sửa tay, **backup trước**:
```bash
cp ~/.claude/skills/prowl/hooks/hooks.json ~/.claude/skills/prowl/hooks/hooks.json.bak
```

**(11)(12) File:** `~/.claude/skills/prowl/hooks/hooks.json` (file cá nhân, **không** thuộc repo, không commit).

**(13) UI:** Lệnh `/plugin` và `/hooks` trong Claude Code.

**(14) Kết quả mong đợi:** Không còn dòng `prowl: command not found` khi agent chạy lệnh.

**(15) Kiểm tra:** Nhờ Claude Code chạy một lệnh Bash đơn giản (`ls`) và quan sát.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Vẫn báo lỗi sau khi cài | `PATH` của Claude Code khác shell của bạn (fish/zsh) | Khởi động lại Claude Code; kiểm tra `~/.local/bin` có trong `PATH` của zsh |
| Hook khác ngừng chạy | Lỡ xóa nhầm khối JSON | Khôi phục từ `hooks.json.bak` |

**(18) Bảo mật:** Hook chạy lệnh tùy ý trên máy, nên chỉ cài plugin từ nguồn tin cậy.

**(19) Rollback:** `cp hooks.json.bak hooks.json` hoặc Enable lại plugin.

**(20) Checklist:**
- [ ] Đã chẩn đoán đúng nguyên nhân
- [ ] Đã chọn Cách A hoặc B
- [ ] Không còn cảnh báo

**(21) Câu hỏi:** Vì sao lỗi này không làm hỏng CI trên GitHub Actions?
<details><summary>Đáp án</summary>Hook chỉ tồn tại trong cấu hình Claude Code trên máy bạn (<code>~/.claude</code>). GitHub Actions chạy trên runner sạch, không có file này.</details>

---

### Bước 3 — Lập Decision Log và thu thập thông tin còn thiếu

**(2) Mục tiêu:** Trả lời các câu hỏi còn mở và quyết định D1 → D12 trước khi tạo tài nguyên tốn tiền.

**(3) Kiến thức nền:** **ADR (Architecture Decision Record)** là ghi chép ngắn gồm *bối cảnh → quyết định → hệ quả*. Khi bảo vệ đồ án, ADR giúp bạn giải thích "tại sao chọn A mà không chọn B".

**(4) Tại sao:** Nhiều bước phía sau phụ thuộc vào quyết định (ECR hay GHCR, MySQL trong Docker hay RDS, có domain hay không).

**(5) Vị trí:** Trước Phase 2.

**(6) Điều kiện:** Đã đọc Phụ lục I.

**(7) Công cụ:** AWS Billing Console, GitHub Settings, trao đổi với nhóm.

**(8) Thao tác — trả lời các câu hỏi sau:**

| # | Câu hỏi | Cách xác định |
|---|---|---|
| Q1 | Tài khoản AWS thuộc **Free plan (credits)** hay **Paid plan / Free Tier 12 tháng cũ**? Còn bao nhiêu credits? | AWS Console → **Billing and Cost Management** → **Free Tier** và **Credits** |
| Q2 | Ngân sách tối đa `<MONTHLY_BUDGET_USD>`? | Tự quyết định |
| Q3 | Chủ repo `tienes607` có thể bật **GitHub Pro** (GitHub Student Developer Pack), chuyển repo sang **public**, hoặc cấp quyền **Admin** cho bạn không? | Hỏi chủ repo; xem `gh repo view tienes607/Learnova --json viewerPermission` |
| Q4 | Có domain chưa? | Nhà cung cấp domain |
| Q5 | `<DEADLINE>` bảo vệ đồ án? Có cần môi trường staging riêng không? | Lịch học |
| Q6 | Đã có VNPay sandbox `TMN_CODE`/`HASH_SECRET` chưa? (Chỉ trả lời có/chưa) | Email đăng ký sandbox VNPay |
| Q7 | Ai được merge vào `main`? | Thống nhất trong nhóm |

**(9)(10) Câu lệnh:**
```bash
gh repo view tienes607/Learnova --json visibility,viewerPermission,defaultBranchRef
gh api user --jq .plan.name
```
Lệnh thứ nhất cho biết repo private hay public và quyền của bạn (READ/WRITE/ADMIN). Lệnh thứ hai cho biết gói GitHub **của bạn**, không phải của chủ repo.

**(11)(12) File:** Ghi câu trả lời vào bảng Phụ lục I của tài liệu này (cột "Trạng thái").

**(13) UI:** AWS Billing → Free Tier; GitHub → Settings → Billing and plans.

**(14) Kết quả:** Có câu trả lời Q1–Q7.

**(15) Kiểm tra:** Không còn ô "?" nào trong Phụ lục I ứng với các quyết định cần cho Phase 1–4.

**(16)(17) Lỗi:** Không áp dụng.

**(18) Chi phí:** Đây là bước **phòng ngừa chi phí** quan trọng nhất.

**(19) Rollback:** Quyết định có thể đổi, chỉ cần ghi lại lý do.

**(20) Checklist:**
- [ ] Q1–Q7 đã có câu trả lời
- [ ] D1–D4 (Phụ lục I) đã được nhóm đồng ý

**(21) Câu hỏi:** Vì sao không nên tạo EC2 trước khi trả lời Q1–Q2?
<details><summary>Đáp án</summary>EC2, EBS và Public IPv4 tính tiền theo giờ ngay khi chạy. Nếu chưa biết mình có credits hay đang ở Free plan, bạn có thể bị tính phí ngoài dự kiến hoặc dùng hết credits sớm.</details>

---

<a id="phase-1"></a>
## PHASE 1 — Git Workflow & Repository Preparation

### Bước 4 — Hiểu Git Flow, GitHub Flow và chọn chiến lược cho Learnova

**(2) Mục tiêu:** Chọn một quy trình nhánh đủ đơn giản cho nhóm sinh viên.

**(3) Kiến thức nền:**

| | **Git Flow** | **GitHub Flow** |
|---|---|---|
| Nhánh chính | `main` + `develop` + `release/*` + `hotfix/*` + `feature/*` | `main` + nhánh ngắn hạn |
| Phù hợp | Phần mềm phát hành theo phiên bản định kỳ | Web app deploy liên tục |
| Độ phức tạp | Cao | Thấp |

- **Pull Request (PR)** là yêu cầu gộp nhánh A vào nhánh B, kèm review và CI.
- **Semantic Versioning** có dạng `MAJOR.MINOR.PATCH`, ví dụ `v1.2.0`: MAJOR thay đổi phá tương thích, MINOR thêm tính năng, PATCH sửa lỗi.

**(4) Tại sao:** `ci.yml` hiện có `pull_request: branches: [develop, main]`, nhưng nhánh `develop` **không tồn tại**. Cần chốt chiến lược để cấu hình trigger cho đúng.

**(5) Vị trí:** Nền tảng cho mọi trigger của CI/CD.

**(6) Điều kiện:** Bước 3.

**(7) Công cụ:** Không.

**(8) Đề xuất (PROPOSED — D1):** **GitHub Flow + một nhánh tích hợp tạm thời.**
- `main` là nhánh **production**: chỉ nhận PR, mỗi lần merge tạo ra một bản có thể deploy.
- `integration/learnova-complete` là nhánh tích hợp hiện tại. Sau khi PR vào `main` được merge, có thể giữ lại để tích hợp tiếp hoặc xóa.
- `feature/<module>-<mô-tả>`, `fix/<mô-tả>`, `ci/<mô-tả>` là nhánh ngắn hạn, tạo PR vào `integration/...` (giai đoạn hiện tại) hoặc vào `main` (sau khi ổn định).
- `hotfix/<mô-tả>` sửa gấp production, tạo PR vào `main`.
- **Không dùng `develop`** (theo YAGNI). Không dùng `release/*`; thay bằng **Git tag** `vX.Y.Z` trên `main`.

**Workflow nào chạy khi nào (sau Phase 4 và 12):**

| Sự kiện | Workflow chạy |
|---|---|
| Push lên `feature/*`, `fix/*`, `ci/*` (chưa có PR) | Không chạy, để tiết kiệm phút Actions (PROPOSED) |
| Mở hoặc cập nhật PR vào `main` hoặc `integration/**` | `CI/CD`: quality + secrets + ci |
| Push vào `integration/**` | `CI/CD` |
| Merge vào `main` (tức là push `main`) | `CI/CD` + `publish` (đẩy image lên ECR) |
| Tạo tag `v*` | Không bắt buộc; dùng để đánh dấu release |
| Bấm **Run workflow** (workflow_dispatch) | `CI/CD` chạy thủ công; `Deploy` deploy một SHA |

**(9)(10) Câu lệnh:** Không có.

**(11)(12) File:** Không có.

**(13) UI:** Không có.

**(14) Kết quả:** Nhóm thống nhất D1.

**(15) Kiểm tra:** D1 trong Phụ lục I chuyển sang APPROVED, do **bạn** ghi.

**(16)(17) Lỗi:** Không áp dụng.

**(18) Rủi ro:** Không có branch protection thì quy trình chỉ là quy ước (xem Bước 12).

**(19) Rollback:** Có thể chuyển sang Git Flow sau, vì không có thay đổi kỹ thuật nào.

**(20) Checklist:**
- [ ] Hiểu khác biệt Git Flow / GitHub Flow
- [ ] D1 được nhóm đồng ý

**(21) Câu hỏi:** Vì sao GitHub Flow hợp với Learnova hơn Git Flow?
<details><summary>Đáp án</summary>Learnova là web app có một môi trường production; nhóm nhỏ; không phải duy trì nhiều phiên bản song song. GitHub Flow ít nhánh hơn, CI/CD đơn giản hơn (chỉ cần <code>main</code> = production).</details>

---

### Bước 5 — Đồng bộ remote và đo mức lệch với `origin/AdminDashboard`

**(2) Mục tiêu:** Biết đồng đội đã push gì lên `AdminDashboard` sau lần tích hợp.

**(3) Kiến thức nền:**
- `git fetch` chỉ tải commit mới về `origin/*`, **không** đổi nhánh hiện tại hay file đang làm.
- `git pull` = `fetch` + `merge`, sẽ thay đổi nhánh hiện tại. Ở bước này **không dùng**.
- `A..B` là các commit có ở B mà không có ở A. `A...B` trong `git diff` là thay đổi phía B kể từ merge-base.

**(4) Tại sao:** Audit đã phát hiện remote `AdminDashboard` = `fcc9814`, còn local ghi `1ce9579`.

**(5) Vị trí:** Source.

**(6) Điều kiện:** Working tree sạch.

**(7) Công cụ:** `git`.

**(8)(9)(10) Thao tác:**
```bash
git fetch origin --prune
```
`--prune` xóa các ref `origin/*` mà remote đã xóa.

```bash
git rev-parse --short origin/AdminDashboard
git rev-list --left-right --count integration/learnova-complete...origin/AdminDashboard
```
Lệnh thứ nhất in SHA mới; kỳ vọng là `fcc9814`. Lệnh thứ hai in ra `X  Y`: X là số commit chỉ có ở nhánh tích hợp, Y là số commit mới phía AdminDashboard.

```bash
git log --oneline --no-merges integration/learnova-complete..origin/AdminDashboard
git diff --stat integration/learnova-complete...origin/AdminDashboard
git diff --name-only integration/learnova-complete...origin/AdminDashboard > /tmp/learnova-admin-changes.txt
```
Liệt kê commit và file mà đồng đội đã đổi. File `.txt` dùng cho Bước 9 để phân loại theo Module Ownership.

```bash
git rev-list --left-right --count integration/learnova-complete...origin/feat/merge-student-into-admin-dashboard
```
Kiểm tra nhánh gốc thứ hai có thay đổi gì mới không.

**(11)(12) File:** `/tmp/learnova-admin-changes.txt` (file tạm, không commit).

**(13) UI:** GitHub → **Compare**: `https://github.com/tienes607/Learnova/compare/1ce9579...AdminDashboard`.

**(14) Kết quả mong đợi:** `X = 8`, `Y ≥ 1`.

**(15) Kiểm tra:** `git rev-parse origin/AdminDashboard` bắt đầu bằng `fcc9814` (hoặc SHA mới hơn nếu đồng đội lại push).

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `Authentication failed` | Git chưa dùng credential của `gh` | `gh auth setup-git` |
| `fatal: ambiguous argument` | Gõ sai tên nhánh | `git branch -a` để xem tên chính xác |

**(18) Bảo mật:** Không có.

**(19) Rollback:** `fetch` không phá dữ liệu nên không cần rollback.

**(20) Checklist:**
- [ ] `git fetch` thành công
- [ ] Có số `X Y`
- [ ] Có danh sách file thay đổi phía AdminDashboard

**(21) Câu hỏi:** Sau `git fetch`, nhánh `integration/learnova-complete` có thay đổi không?
<details><summary>Đáp án</summary>Không. Chỉ các ref <code>origin/*</code> được cập nhật. Nhánh local chỉ đổi khi bạn merge, rebase hoặc reset.</details>

---

### Bước 6 — Sửa upstream đang trỏ nhầm

**(2) Mục tiêu:** Ngăn việc vô tình push nhánh tích hợp lên `AdminDashboard`.

**(3) Kiến thức nền:** **Upstream** (tracking branch) là nhánh remote mặc định cho `git pull`/`git push` khi không ghi tham số. Với `push.default=simple` (mặc định, máy bạn chưa đặt), Git **từ chối** push khi tên nhánh local khác tên upstream. Đây là lớp bảo vệ duy nhất hiện tại. Nếu ai đó đặt `push.default=upstream`, lệnh `git push` sẽ đẩy thẳng lên `AdminDashboard`.

**(4) Tại sao:** Để bảo vệ nhánh gốc `origin/AdminDashboard`.

**(5) Vị trí:** Source.

**(6) Điều kiện:** Bước 5.

**(7) Công cụ:** `git`.

**(8)(9)(10) Thao tác:**
```bash
git branch --unset-upstream integration/learnova-complete
git branch -vv | grep integration/learnova-complete
git config --get push.default || echo "push.default chưa đặt (= simple)"
```
`--unset-upstream` chỉ xóa cấu hình `branch.<name>.remote/merge` trong `.git/config`, không đụng tới remote. Upstream đúng (`origin/integration/learnova-complete`) sẽ được đặt ở Bước 11 bằng `git push -u`.

**(11)(12) File:** `.git/config` (Git tự sửa).

**(13) UI:** Không có.

**(14) Kết quả:** `git branch -vv` không còn hiện `[origin/AdminDashboard: ahead 8]` cho nhánh tích hợp.

**(15) Kiểm tra:** `git status -sb` chỉ hiện `## integration/learnova-complete`.

**(16)(17) Lỗi:** `fatal: branch has no upstream information` nghĩa là upstream đã được gỡ trước đó; không cần làm gì.

**(18) Bảo mật:** Giảm rủi ro ghi đè nhánh của người khác.

**(19) Rollback:** `git branch --set-upstream-to=origin/AdminDashboard integration/learnova-complete` (không khuyến nghị).

**(20) Checklist:**
- [ ] Upstream sai đã gỡ

**(21) Câu hỏi:** Với `push.default=upstream`, chuyện gì xảy ra nếu bạn gõ `git push` khi upstream còn sai?
<details><summary>Đáp án</summary>Git sẽ đẩy 8 commit tích hợp lên <code>AdminDashboard</code> (fast-forward), thay đổi nhánh gốc của đồng đội mà không qua review. Đây đúng là điều cần tránh.</details>

---

### Bước 7 — Tạo backup branches trước khi đồng bộ

**(2) Mục tiêu:** Có điểm khôi phục chắc chắn trước khi merge.

**(3) Kiến thức nền:** Nhánh chỉ là một **con trỏ** tới commit, tạo ra gần như không tốn gì. Giữ backup bằng nhánh local an toàn hơn so với chỉ dựa vào `reflog` (reflog có thể hết hạn).

**(4) Tại sao:** Merge có thể sinh conflict phức tạp; backup giúp làm lại từ đầu trong vài giây.

**(5) Vị trí:** Source.

**(6) Điều kiện:** Bước 6.

**(7) Công cụ:** `git`.

**(8)(9)(10) Thao tác:**
```bash
STAMP=$(date +%Y%m%d-%H%M)
git branch "backup/integration-before-admin-sync-$STAMP" integration/learnova-complete
git branch "backup/admin-remote-$STAMP" origin/AdminDashboard
git branch --list 'backup/*' -v
```
`git branch <tên> <commit>` tạo nhánh mới trỏ vào commit chỉ định mà **không** checkout. `$STAMP` gắn thời gian để không trùng tên với 4 backup cũ.

**(11)(12) File:** Không có.

**(13) UI:** Không có. Backup chỉ nằm trên máy và **không push**, để tránh làm rối remote.

**(14) Kết quả:** Có thêm 2 nhánh `backup/...`.

**(15) Kiểm tra:** `git rev-parse backup/integration-before-admin-sync-$STAMP` trùng với `git rev-parse integration/learnova-complete`.

**(16)(17) Lỗi:** `fatal: a branch named ... already exists` → chạy lại để có `STAMP` mới.

**(18) Bảo mật:** Không có.

**(19) Rollback toàn bộ Phase 1:** `git switch integration/learnova-complete && git reset --hard backup/integration-before-admin-sync-<STAMP>`. Chỉ dùng khi merge thất bại và **chưa push**.

**(20) Checklist:**
- [ ] 2 nhánh backup đã tạo và SHA đúng

**(21) Câu hỏi:** Vì sao không nên push các nhánh `backup/*` lên remote?
<details><summary>Đáp án</summary>Chúng là điểm khôi phục cá nhân. Push lên sẽ làm danh sách nhánh của nhóm rối và dễ khiến người khác nhầm, tưởng đó là nhánh làm việc.</details>

---

### Bước 8 — Merge code mới của `AdminDashboard` vào nhánh tích hợp (an toàn)

**(2) Mục tiêu:** Đưa các commit mới của đồng đội vào nhánh tích hợp mà **không** ghi đè module của họ.

**(3) Kiến thức nền:**
- **Merge** tạo một *merge commit* nối 2 lịch sử, giữ nguyên SHA cũ, nên an toàn cho nhánh đã chia sẻ.
- **Rebase** viết lại SHA, cần force push, nên **cấm** trong dự án này.
- `--no-ff` luôn tạo merge commit để lịch sử rõ ràng. `--no-commit` dừng lại trước khi commit để bạn kiểm tra kỹ.

**(4) Tại sao:** CI/CD phải chạy trên code mới nhất của cả nhóm.

**(5) Vị trí:** Source / Integration.

**(6) Điều kiện:** Bước 7 hoàn thành. D2 được phê duyệt (Phụ lục I).

**(7) Công cụ:** `git`, editor (VS Code/Zed), `git mergetool` (tùy chọn).

**(8)(9)(10) Thao tác:**
```bash
git switch integration/learnova-complete
git merge --no-ff --no-commit origin/AdminDashboard
```
Nếu **không có conflict**, Git dừng ở trạng thái "đã merge, chưa commit".

```bash
git status
git diff --cached --stat
```
`--cached` xem những gì *sẽ* vào merge commit.

Nếu **có conflict**:
```bash
git diff --name-only --diff-filter=U
```
`--diff-filter=U` (Unmerged) liệt kê file đang conflict. Xử lý theo Bước 9.

Khi mọi thứ đúng:
```bash
git commit -m "merge: sync origin/AdminDashboard (fcc9814) into integration/learnova-complete"
```

Hủy merge nếu muốn làm lại:
```bash
git merge --abort
```

**(11)(12) File:** Tùy theo conflict.

**(13) UI:** Không có.

**(14) Kết quả:** `git rev-list --left-right --count integration/learnova-complete...origin/AdminDashboard` cho `N  0`, tức nhánh tích hợp đã chứa toàn bộ AdminDashboard.

**(15) Kiểm tra:** `git merge-base --is-ancestor origin/AdminDashboard HEAD && echo OK`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `Your local changes would be overwritten` | Working tree chưa sạch | `git stash push -m "pre-merge"` hoặc commit trước |
| Conflict ở `composer.lock` | Hai bên cùng đổi dependency | Bước 9, mục "File lock" |

**(18) Rủi ro:** Merge sai có thể âm thầm xóa code của đồng đội. Vì vậy luôn kiểm tra `git diff --cached` trước khi commit.

**(19) Rollback:** Trước khi commit thì dùng `git merge --abort`. Sau khi commit (chưa push) thì dùng `git reset --hard backup/integration-before-admin-sync-<STAMP>`.

**(20) Checklist:**
- [ ] Merge xong, không còn conflict
- [ ] `--is-ancestor` in ra OK
- [ ] Chưa push

**(21) Câu hỏi:** Vì sao chọn merge thay vì rebase ở đây?
<details><summary>Đáp án</summary>Rebase viết lại SHA của 8 commit tích hợp. Nếu sau này cần push sẽ phải force push, mà force push bị cấm. Merge giữ nguyên lịch sử, an toàn khi làm việc nhóm.</details>

---

### Bước 9 — Giải quyết conflict theo Module Ownership

**(2) Mục tiêu:** Mỗi conflict được giải quyết theo **người phụ trách module**.

**(3) Kiến thức nền:** Trong lúc merge, `--ours` là nhánh hiện tại (`integration/learnova-complete`), còn `--theirs` là nhánh đang được merge vào (`origin/AdminDashboard`).

**Bảng ownership (theo quy tắc bạn đặt ra):**

| Nhóm file (glob) | Ưu tiên | Lệnh gợi ý |
|---|---|---|
| `app/Http/Controllers/Instructor/**`, `app/Http/Controllers/Learning*`, `app/Services/Learning*`, `app/Services/Course*Storage.php`, `app/Services/LessonAssetStorage.php`, `app/Services/Public*`, `resources/views/student/**`, `resources/views/instructor/**`, `resources/js/video-player.js`, test tương ứng | **Của bạn** (Student/Instructor) | `git checkout --ours -- <file>` (sau khi đọc diff) |
| `app/Filament/**`, `resources/views/filament/**`, `resources/css/filament/**` | **Admin** | `git checkout --theirs -- <file>` |
| `app/Services/Vnpay*`, `app/Services/ApplyVnpayNotification.php`, `app/Http/Controllers/OrderPayment*`, `PurchaseHistory*`, `app/Policies/OrderPolicy.php`, `Revenue*`, `InstructorPayout*` | **Payment/Finance** | `--theirs` |
| `routes/auth.php`, `app/Http/Controllers/Auth/**` | **Auth** (nhánh AdminDashboard) | `--theirs` |
| `routes/web.php`, `app/Models/**`, `database/migrations/**`, `config/**`, `resources/views/layouts/**`, `composer.json`, `package.json`, `.github/**`, `docker/**` | **Shared**: gộp thủ công | Mở file, giữ cả hai phía theo nghiệp vụ |

**(4) Tại sao:** Để không ghi đè hoặc phá module của thành viên khác (quy tắc dự án).

**(5) Vị trí:** Integration.

**(6) Điều kiện:** Đang ở giữa merge (Bước 8).

**(7) Công cụ:** `git`, editor có 3-way merge (VS Code: "Accept Current/Incoming/Both").

**(8)(9)(10) Thao tác:**
```bash
git diff --name-only --diff-filter=U
```
Liệt kê file conflict, sau đó phân loại theo bảng trên.

```bash
git diff -- <file>
```
Xem các khối `<<<<<<< ours / ======= / >>>>>>> theirs`. Luôn **đọc trước khi chọn**.

```bash
git checkout --theirs -- app/Filament/Resources/Courses/Schemas/CourseForm.php
git add app/Filament/Resources/Courses/Schemas/CourseForm.php
```
Ví dụ cho một file Admin: chọn phiên bản của AdminDashboard, rồi `git add` để đánh dấu đã giải quyết.

**File lock (`composer.lock`, `package-lock.json`):** Không sửa tay. Hãy gộp `composer.json` cho đúng trước, rồi tái tạo lock **trong container PHP 8.3**:
```bash
git checkout --theirs -- composer.lock
docker compose exec -T app composer update --lock --no-interaction
```
`--lock` chỉ cập nhật hash của lock cho khớp với `composer.json`, không nâng phiên bản package. Nếu `composer.json` có thêm package mới thì dùng `composer update <vendor/package>`.

**Migrations:** **Không** sửa migration đã chạy ở môi trường khác. Nếu hai bên cùng thêm migration mới thì giữ cả hai, rồi kiểm tra thứ tự timestamp bằng `php artisan migrate:status` (Bước 16).

Sau khi xong:
```bash
git diff --name-only --diff-filter=U    # phải rỗng
git commit
```

**(11)(12) File:** Các file conflict (không đoán trước được).

**(13) UI:** Nếu một conflict thuộc module người khác mà bạn không chắc, hãy hỏi họ, hoặc chọn `--theirs` và ghi chú trong PR.

**(14) Kết quả:** Không còn file `U`.

**(15) Kiểm tra:** `grep -rn '^<<<<<<<\|^>>>>>>>' app resources routes config database tests` không trả kết quả.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Pest lỗi `Class not found` sau merge | Autoload cũ | `docker compose exec -T app composer dump-autoload` |
| `composer update --lock` báo lỗi platform | Chạy bằng PHP 8.5 trên host | Chạy trong container (PHP 8.3) |

**(18) Rủi ro:** Chọn `--ours` cho file Admin/Payment sẽ phá module của đồng đội. Ghi danh sách quyết định conflict vào mô tả PR.

**(19) Rollback:** `git checkout -m -- <file>` để tái tạo lại trạng thái conflict của file, hoặc `git merge --abort`.

**(20) Checklist:**
- [ ] Mọi conflict đã phân loại theo ownership
- [ ] Không còn conflict marker
- [ ] Đã ghi lại các quyết định conflict để đưa vào mô tả PR

**(21) Câu hỏi:** Khi merge `origin/AdminDashboard` vào nhánh tích hợp, `--theirs` là phía nào?
<details><summary>Đáp án</summary><code>origin/AdminDashboard</code>, tức nhánh đang được merge vào. <code>--ours</code> là nhánh đang checkout (<code>integration/learnova-complete</code>). Lưu ý: khi <em>rebase</em> thì ý nghĩa ours/theirs đảo ngược.</details>

---

### Bước 10 — Chạy regression tests sau merge

**(2) Mục tiêu:** Chứng minh merge không làm hỏng chức năng nào.

**(3) Kiến thức nền:** **Regression test** là chạy lại toàn bộ test cũ để phát hiện lỗi mới phát sinh do thay đổi.

**(4) Tại sao:** Merge sạch (không conflict) **không** có nghĩa là code chạy đúng. Ví dụ có thể có hai migration xung đột logic.

**(5) Vị trí:** CI cục bộ.

**(6) Điều kiện:** Docker Compose dev đang chạy (xem Bước 15).

**(7) Công cụ:** Docker Compose, Pest, Node, Pint.

**(8)(9)(10) Thao tác:** Chạy **đúng bộ lệnh** của Bước 16–18. Bản rút gọn:
```bash
docker compose exec -T app composer install --no-interaction
docker compose exec -T app php artisan migrate --no-interaction
docker compose exec -T app vendor/bin/pint --test
docker compose exec -T app node --test tests/Unit/PanelHistory.test.js tests/Unit/LearningVideoPlayer.test.js
docker compose exec -T app php -d memory_limit=1G vendor/bin/pest --compact
docker compose exec -T app npm run build
```
- `composer install` cài các dependency mới mà đồng đội có thể đã thêm.
- `migrate` (**không** dùng `migrate:fresh`) áp dụng migration mới lên DB dev.
- `pint --test` chỉ kiểm tra định dạng, không sửa file.
- `node --test` chạy 16 unit test JavaScript.
- `pest --compact` chạy toàn bộ test PHP; `memory_limit=1G` tránh hết RAM.
- `npm run build` build asset bằng Vite.

**(11)(12) File:** Không có.

**(13) UI:** Không có.

**(14) Kết quả:** Mọi lệnh có exit code 0. Pest báo `Tests: N passed` (N ≥ 778).

**(15) Kiểm tra:** `echo $?` sau mỗi lệnh ra `0`. Lưu output vào ghi chú làm bằng chứng.

**(16)(17) Lỗi:** Xem Phụ lục H, mục "Pest/Pint".

**(18) Rủi ro:** Nếu test của module khác fail, **không sửa test để ép pass**. Báo người phụ trách module đó.

**(19) Rollback:** `git reset --hard backup/integration-before-admin-sync-<STAMP>` (khi chưa push).

**(20) Checklist:**
- [ ] Pint pass
- [ ] Node 16/16 pass
- [ ] Pest pass (ghi lại số test/assertion)
- [ ] Vite build pass

**(21) Câu hỏi:** Vì sao không dùng `migrate:fresh` ở bước này?
<details><summary>Đáp án</summary><code>migrate:fresh</code> xóa toàn bộ bảng của DB dev (dữ liệu bạn đang dùng để demo). <code>migrate</code> chỉ chạy các migration mới. Đây cũng là thói quen phải giữ trên production.</details>

---

### Bước 11 — Push nhánh tích hợp và tạo Pull Request (sau khi được phê duyệt)

**(2) Mục tiêu:** Đưa nhánh tích hợp lên GitHub để CI chạy và nhóm review.

**(3) Kiến thức nền:**
- `git push -u origin <branch>` tạo nhánh trên remote và đặt upstream **đúng tên**.
- **Draft PR** là PR chưa sẵn sàng merge, nhưng CI vẫn chạy được.

**(4) Tại sao:** Hiện CI **chưa từng** chạy trên `integration/learnova-complete`.

**(5) Vị trí:** Bắt đầu CI trên GitHub.

**(6) Điều kiện:** Bước 10 pass. **D3 được phê duyệt** (push nhánh mới lên remote chung).

**(7) Công cụ:** `git`, `gh`.

**(8)(9)(10) Thao tác:**
```bash
git push -u origin integration/learnova-complete
```
Tạo `origin/integration/learnova-complete`. Không cần `--force`, vì đây là nhánh mới.

```bash
gh pr create --repo tienes607/Learnova \
  --base main --head integration/learnova-complete \
  --draft \
  --title "Integration: Learnova complete (Student + Instructor + Admin + Payment)" \
  --body-file /tmp/learnova-pr-body.md
```
- `--base main`: nhánh đích.
- `--draft`: không cho merge vội.
- `--body-file`: nội dung PR viết sẵn trong file tạm. Nên có: tóm tắt, danh sách conflict đã giải quyết theo ownership (Bước 9), kết quả test (Bước 10), và **blocker B1–B8** còn tồn tại.

**(11)(12) File:** `/tmp/learnova-pr-body.md` (tạm, không commit).

**(13) UI:** GitHub → tab **Pull requests** → PR vừa tạo → tab **Checks** để xem `quality` và `ci` chạy.

**(14) Kết quả:** PR ở trạng thái Draft; CI chạy và xanh.

**(15) Kiểm tra:** `gh pr checks --repo tienes607/Learnova <PR_NUMBER>`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| CI fail ở `test-release` do `curl (56)` | Lỗi flaky đã biết | Bấm **Re-run failed jobs**; sửa triệt để ở Bước 21 |
| `pull request create failed: ... No commits between` | `main` đã chứa nhánh | Kiểm tra lại `git log origin/main..HEAD` |

**(18) Bảo mật:** Trước khi push, kiểm tra không có file bí mật: `git diff --stat origin/main...HEAD | grep -i env` (chỉ được thấy `.env.example`).

**(19) Rollback:** Có thể đóng PR. Xóa nhánh remote **chỉ khi nhóm đồng ý**: `git push origin --delete integration/learnova-complete`.

**(20) Checklist:**
- [ ] D3 đã phê duyệt
- [ ] Nhánh đã push, upstream đúng
- [ ] Draft PR đã tạo, CI xanh (link run: ______)

**(21) Câu hỏi:** Vì sao PR này có thể merge kiểu fast-forward vào `main`?
<details><summary>Đáp án</summary>Audit cho thấy <code>git rev-list --count HEAD..origin/main = 0</code>, tức <code>origin/main</code> (<code>d335d17</code>) là tổ tiên của nhánh tích hợp; <code>main</code> không có commit nào mà nhánh tích hợp thiếu.</details>

---

### Bước 12 — Branch Protection và phương án thay thế khi dùng GitHub Free

**(2) Mục tiêu:** Ngăn push thẳng vào `main` và bắt buộc CI xanh trước khi merge.

**(3) Kiến thức nền:**
- **Ruleset / Branch protection rule** là quy tắc GitHub áp lên nhánh: bắt buộc PR, bắt buộc status checks, cấm force push.
- **Required status checks** là tên các job phải *success* thì mới merge được (ví dụ `quality`, `ci`).
- Repo **private** trên gói **Free** **không** dùng được ruleset hay branch protection. Audit đã nhận `HTTP 403 Upgrade to GitHub Pro or make this repository public`.

**(4) Tại sao:** Nếu không có protection, ai có quyền WRITE cũng push thẳng `main` được và bỏ qua CI. Đây chính là cổng (gate) bảo vệ production.

**(5) Vị trí:** Cổng giữa CI và CD.

**(6) Điều kiện:** Bước 3 (câu trả lời Q3). Chỉ chủ repo hoặc người có quyền **Admin** mới cấu hình được.

**(7) Công cụ:** GitHub UI, `gh api`.

**(8) Các phương án (D4 — PROPOSED):**

| Phương án | Ai làm | Ưu | Nhược |
|---|---|---|---|
| **A. Chủ repo bật GitHub Pro** (qua GitHub Student Developer Pack, nếu đủ điều kiện) | `tienes607` | Giữ repo private, có ruleset | Phải xác minh tư cách sinh viên |
| **B. Chuyển repo sang Public** | `tienes607` | Miễn phí ruleset + GitHub secret scanning | Lộ mã nguồn; **phải** quét secret toàn bộ lịch sử trước (Bước 23) |
| **C. Chuyển sang Organization (GitHub Team)** | Nhóm | Quản lý quyền tốt | Tốn phí |
| **D. Quy ước + kiểm soát mềm** | Nhóm | Không tốn tiền | Không cưỡng chế được |

**Phương án D (khi không thể dùng A/B/C):**
1. Thống nhất: **không ai push trực tiếp vào `main`**, chỉ merge qua PR có CI xanh.
2. Tạo file `.github/CODEOWNERS` để GitHub tự gợi ý reviewer theo module (vẫn hoạt động trên gói Free, dù không bắt buộc được).
3. Cài **pre-push hook local** chặn push vào `main` trên máy của bạn:
   ```bash
   cat > .git/hooks/pre-push <<'EOF'
   #!/usr/bin/env bash
   while read -r local_ref local_sha remote_ref remote_sha; do
     if [[ "$remote_ref" == "refs/heads/main" ]]; then
       echo "✋ Không push trực tiếp vào main. Hãy tạo Pull Request." >&2
       exit 1
     fi
   done
   EOF
   chmod +x .git/hooks/pre-push
   ```
   Hook nằm trong `.git/hooks` (không được commit) và chỉ bảo vệ máy của bạn. Mỗi dòng stdin có dạng `<local ref> <local sha> <remote ref> <remote sha>`. Script từ chối nếu ref đích là `main`.
4. Workflow `deploy.yml` (Phase 12) **tự kiểm tra** SHA đã pass CI trên `main` trước khi deploy. Đây là cổng cưỡng chế thật, nằm ngay trong pipeline.

**(9)(10) Khi có Pro/Public/Admin, áp dụng ruleset có sẵn:**
```bash
gh api -X POST repos/tienes607/Learnova/rulesets --input .github/main-ruleset.json
gh api repos/tienes607/Learnova/rulesets --jq '.[] | {id, name, enforcement}'
```
`--input` gửi nội dung file JSON làm body. Ruleset hiện có yêu cầu PR vào `main` và 2 check `quality`, `ci` (strict, tức nhánh phải cập nhật với `main`). Sau Bước 23, thêm check `secrets` vào `required_status_checks`.

**(11)(12) File:** `.github/main-ruleset.json` (đã có). Tùy chọn tạo `.github/CODEOWNERS`:
```text
# Cú pháp: <glob> <@user hoặc @org/team>
/app/Filament/            @<ADMIN_OWNER_GITHUB>
/app/Services/Vnpay*      @<PAYMENT_OWNER_GITHUB>
/app/Http/Controllers/Instructor/  @<YOUR_GITHUB>
/resources/views/student/ @<YOUR_GITHUB>
/.github/                 @<YOUR_GITHUB> @tienes607
```
Thay các `@...` bằng username thật. Dòng nào nằm sau thì có ưu tiên cao hơn.

**(13) GitHub UI (khi có quyền):** Repo → **Settings** → **Rules** → **Rulesets** → **New branch ruleset** → Target `main` → bật *Require a pull request before merging*, *Require status checks to pass* (thêm `quality`, `ci`, `secrets`), *Block force pushes* → **Create**.

**(14) Kết quả:** Push thẳng vào `main` bị từ chối (A/B/C), hoặc bị pre-push hook chặn (D).

**(15) Kiểm tra:** Tạo một nhánh thử rồi chạy `git push origin HEAD:main --dry-run`. Hook (D) phải in thông báo chặn.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `403 Upgrade to GitHub Pro` | Gói Free + private | Phương án A/B/C/D |
| `422 Validation Failed` khi POST ruleset | Đã tồn tại ruleset cùng tên | `gh api repos/.../rulesets` rồi PUT theo id |
| Không chọn được check `secrets` | Job chưa chạy lần nào | Chạy CI ít nhất 1 lần sau Bước 23 |

**(18) Rủi ro / chi phí:** Phương án B làm lộ code và toàn bộ lịch sử commit. Pro/Team có thể tốn phí nếu không có Student Pack.

**(19) Rollback:** Có thể tắt ruleset bằng cách chuyển `enforcement` sang `disabled` hoặc xóa. Hook (D) gỡ bằng `rm .git/hooks/pre-push`.

**(20) Checklist:**
- [ ] D4 đã quyết định
- [ ] Ruleset bật (A/B/C) **hoặc** quy ước + hook (D)
- [ ] Đã thử push thẳng vào `main` và bị chặn

**(21) Câu hỏi:** Nếu không bật được branch protection, cổng nào vẫn ngăn được code chưa qua CI lên production?
<details><summary>Đáp án</summary>Bước "Require a successful CI run" trong <code>deploy.yml</code> (Bước 57): workflow deploy truy vấn GitHub API, và chỉ deploy SHA có run <code>CI/CD</code> thành công trên <code>main</code>.</details>

---

<a id="phase-2"></a>
## PHASE 2 — CI/CD Architecture Design

### Bước 13 — Nắm vững khái niệm và so sánh các phương án kiến trúc

**(2) Mục tiêu:** Hiểu đủ để tự giải thích lựa chọn kiến trúc khi bảo vệ đồ án.

**(3) Kiến thức nền:**

| Khái niệm | Định nghĩa | Ví dụ trong Learnova |
|---|---|---|
| **Continuous Integration (CI)** | Mỗi thay đổi được build và test tự động ngay khi push hoặc mở PR | Job `quality` + `ci` chạy Pint, Pest, Vite, Docker release |
| **Continuous Delivery** | Mỗi commit trên `main` *luôn sẵn sàng* deploy; việc deploy vẫn do **người bấm** | `publish` đẩy image lên ECR; bạn bấm **Run workflow: Deploy** |
| **Continuous Deployment** | Không cần người bấm: CI xanh là deploy luôn | Bật trigger `workflow_run` trong `deploy.yml` (giai đoạn sau) |
| **Build vs Deploy** | Build tạo ra *artifact* (image); Deploy đưa artifact lên máy chủ và chạy | `test-release.sh` build `learnova-app:ci`; `deploy.sh` chạy image đó trên EC2 |
| **Image vs Container** | Image là "khuôn" bất biến; container là "tiến trình" đang chạy từ khuôn | `learnova-app:<sha>` → container `learnova-app-1` |
| **Immutable deployment** | Không sửa code trên server; mỗi bản là một image mới | Deploy bằng tag commit SHA, rollback bằng cách chạy lại SHA cũ |
| **Health check** | Endpoint trả về 200 khi app sống | `GET /up` |
| **Smoke test** | Bộ kiểm thử nhanh sau deploy | Newman 3 request, `curl /up`, tải CSS |

**So sánh công cụ CI/CD:**

| Tiêu chí | **GitHub Actions** | AWS CodePipeline + CodeBuild + CodeDeploy | Jenkins |
|---|---|---|---|
| Đã có sẵn | ✅ `ci.yml` đang chạy | ❌ | ❌ |
| Hạ tầng phải tự vận hành | Không (runner do GitHub quản lý) | Không | **Có** (server Jenkins, plugin, cập nhật) |
| Tích hợp PR / status check | Gốc (native) | Phải cấu hình thêm | Plugin |
| Chi phí | Phút miễn phí theo gói (private Free có giới hạn; xem Settings → Billing) | Tính theo phút build và pipeline | Chi phí EC2 cho Jenkins |
| Giá trị học tập | Cao, phổ biến | Cao về hệ sinh thái AWS | Cao nhưng tốn công |
| **Kết luận** | **PROPOSED: giữ** | Trùng lặp chức năng | Không phù hợp (YAGNI) |

**So sánh Container Registry:**

| | **GHCR** (đã có job `publish`) | **Amazon ECR** |
|---|---|---|
| Xác thực từ GitHub Actions | `GITHUB_TOKEN` (có sẵn) | OIDC → IAM Role (Phase 6) |
| Xác thực khi EC2 pull | Cần **Personal Access Token** (`read:packages`) đặt trên server → **secret dài hạn** | **IAM Instance Profile**, không có secret dài hạn |
| Quét lỗ hổng | Không có sẵn cho private | Basic scanning khi push |
| Lifecycle policy | Hạn chế | Có |
| Chi phí | Theo gói GitHub (Packages storage) | $0.10/GB-tháng (Singapore, xem Phụ lục C) |
| **Kết luận** | Phương án dự phòng | **PROPOSED (D5)** |

**So sánh compute:**

| | **EC2 + Docker Compose** | ECS Fargate |
|---|---|---|
| Độ khó | Thấp–trung bình | Cao (task definition, service, ALB, target group) |
| Chi phí tối thiểu | 1 máy (Phụ lục C) | Fargate vCPU/GB-giờ **+ ALB theo giờ** |
| Quản trị OS | Bạn tự vá OS | AWS quản lý |
| Rollback | Đổi `IMAGE_TAG` rồi `up -d` | Đổi revision task definition |
| Tận dụng compose sẵn có | ✅ | ❌ |
| **Kết luận** | **PROPOSED (D6)** | Hướng nâng cấp dài hạn |

**So sánh database:**

| | **MySQL 8.4 trong Docker trên EC2** | Amazon RDS for MySQL |
|---|---|---|
| Chi phí thêm | 0 (dùng chung EC2, cần RAM) | Instance + storage (Phụ lục C) |
| Backup | Tự làm (`mysqldump` + cron, Bước 69) | Automated backup + PITR có sẵn |
| Độ bền | Phụ thuộc EBS của EC2 | Tách biệt, Multi-AZ (tùy chọn) |
| Bảo mật mạng | Không publish port, chỉ Docker network nội bộ | Security Group, không public |
| **Kết luận** | **PROPOSED cho MVP (D7-A)** | Khuyến nghị khi có credits hoặc cần độ bền (D7-B) |

**5 phương án tổng hợp:**

| Phương án | Độ khó | Chi phí/tháng (ước tính, Phụ lục C) | Rollback | Phù hợp đồ án |
|---|---|---|---|---|
| **A**. Actions + EC2 + MySQL Docker + S3 (+ ECR) | ★★☆☆☆ | ≈ 26–27 USD (t3.small) | Đổi tag image | ✅ Dễ nhất |
| **B**. Actions + ECR + EC2 + RDS + S3 | ★★★☆☆ | ≈ 48 USD (t3.small + db.t4g.micro) | Đổi tag + RDS snapshot | ✅ Cân bằng |
| **C**. Actions + ECR + ECS Fargate + RDS + S3 | ★★★★☆ | **NOT VERIFIED** (Fargate + ALB chưa tra giá) | Revision task | Nâng cấp dài hạn |
| **D**. CodePipeline/CodeBuild/CodeDeploy | ★★★★☆ | NOT VERIFIED | CodeDeploy | Trùng với Actions |
| **E**. Jenkins + Docker + AWS | ★★★★★ | + chi phí server Jenkins | Tự viết | Không khuyến nghị |

**(4) Tại sao:** Hội đồng thường hỏi "tại sao chọn kiến trúc này?". Câu trả lời phải dựa trên chi phí, độ khó và hiện trạng.

**(5) Vị trí:** Thiết kế, trước khi tạo bất kỳ tài nguyên nào.

**(6) Điều kiện:** Bước 3.

**(7) Công cụ:** Phụ lục C (giá AWS).

**(8)(9)(10) Thao tác:** Đọc, so sánh, rồi chọn. Không có lệnh.

**(11)(12) File:** Không có.

**(13) UI:** Tùy chọn: dùng **AWS Pricing Calculator** (`https://calculator.aws/`) để tự kiểm tra lại Phụ lục C.

**(14) Kết quả:** Hiểu rõ trade-off giữa các phương án.

**(15) Kiểm tra:** Tự trả lời được câu hỏi (21).

**(16)(17) Lỗi:** Không áp dụng.

**(18) Chi phí:** Fargate thường cần ALB (tính tiền theo giờ), RDS Multi-AZ tính gấp đôi. NAT Gateway rất đắt: **không dùng** trong thiết kế này (EC2 nằm ở public subnet, không có private subnet cần NAT).

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] Giải thích được CI vs Delivery vs Deployment
- [ ] Giải thích được vì sao ECR được đề xuất thay cho GHCR
- [ ] Giải thích được vì sao không dùng Jenkins/CodePipeline

**(21) Câu hỏi:** Vì sao dùng GHCR sẽ buộc EC2 phải giữ một secret dài hạn, còn ECR thì không?
<details><summary>Đáp án</summary>GHCR xác thực bằng token của GitHub; EC2 không có danh tính GitHub nên phải lưu một PAT. ECR là dịch vụ AWS nên EC2 dùng IAM Instance Profile: AWS cấp credential tạm thời tự xoay vòng qua IMDS, không có secret nào lưu trên đĩa.</details>

---

### Bước 14 — Ghi Architecture Decision Record (ADR)

**(2) Mục tiêu:** Chốt kiến trúc, ghi lại lý do, chuyển D5–D8 từ PROPOSED sang APPROVED (do **bạn** ghi).

**(3) Kiến thức nền:** ADR gồm Bối cảnh → Phương án → Quyết định → Hệ quả.

**(4) Tại sao:** Mọi Phase sau đều tham chiếu ADR.

**(5) Vị trí:** Kết thúc thiết kế.

**(6) Điều kiện:** Bước 13, Q1–Q2 (ngân sách).

**(7) Công cụ:** Editor.

**(8) Mẫu ADR (điền vào Phụ lục I):**
```text
ADR-001: Kiến trúc triển khai Learnova MVP
Bối cảnh: CI GitHub Actions đã chạy; ngân sách <MONTHLY_BUDGET_USD>; deadline <DEADLINE>.
Quyết định: GitHub Actions + ECR + EC2 (Docker Compose) + MySQL <Docker|RDS> + S3 private.
Lý do: tái sử dụng ci.yml/Dockerfile.release; không secret dài hạn (OIDC + Instance Profile);
       chi phí ≈ <số USD>/tháng; rollback bằng tag commit SHA.
Hệ quả: tự vá OS EC2; 1 máy → có downtime ngắn khi deploy; backup DB tự làm (nếu MySQL Docker).
Nâng cấp sau: RDS, ECS Fargate + ALB, CloudFront cho video.
```

**(9)(10) Câu lệnh:** Không có.

**(11)(12) File:** Phụ lục I của tài liệu này.

**(13) UI:** Không có.

**(14) Kết quả:** D5, D6, D7 có trạng thái rõ ràng.

**(15) Kiểm tra:** Phụ lục I không còn quyết định nào cho Phase 5–12 đang ở trạng thái "?".

**(16)(17) Lỗi:** Không áp dụng.

**(18) Chi phí:** Ghi con số cụ thể theo Phụ lục C.

**(19) Rollback:** ADR có thể bị thay bằng ADR mới (ghi "Superseded by ADR-00x").

**(20) Checklist:**
- [ ] ADR-001 đã viết
- [ ] D5, D6, D7 đã quyết định

**(21) Câu hỏi:** Kiến trúc 1 EC2 có nhược điểm gì khi deploy, và cách giảm thiểu?
<details><summary>Đáp án</summary>Có downtime ngắn (vài giây) khi container được tạo lại, và một điểm lỗi duy nhất (single point of failure). Giảm thiểu bằng cách: chạy migrate <em>trước</em> khi đổi container, health check kèm tự rollback, backup DB, và Elastic IP để giữ địa chỉ. Muốn zero-downtime thì cần 2 instance + ALB hoặc ECS.</details>

---

<a id="phase-3"></a>
## PHASE 3 — Local CI Baseline

> Mục tiêu chung: **tái hiện CI trên máy** trước khi sửa pipeline. Nếu máy bạn không xanh thì CI cũng không thể xanh.
> Lưu ý quan trọng: host đang dùng **PHP 8.5.13**, nhưng dự án yêu cầu PHP 8.2–8.4 (`openspout/openspout` không hỗ trợ 8.5). Vì vậy **mọi lệnh PHP chạy trong container `app` (PHP 8.3)**.

### Bước 15 — Kiểm tra Docker services và công cụ

**(2) Mục tiêu:** Xác nhận môi trường dev có đủ PHP 8.3, Composer, Node, MySQL.

**(3) Kiến thức nền:**
- `docker-compose.yml` (dev) có 3 service: `app` (php-fpm + Node 20, mount source), `webserver` (nginx, cổng `8080`), `db` (MySQL 8.4, cổng host `3308`).
- `docker-compose.override.yml` (gitignore, chỉ có trên máy) map UID 1000 và mount cấu hình AWS SSO.

**(4) Tại sao:** CI dùng PHP 8.3 + Node 20 + MySQL 8.4; baseline cục bộ phải cùng phiên bản.

**(5) Vị trí:** CI cục bộ.

**(6) Điều kiện:** Docker daemon đang chạy (`systemctl status docker`).

**(7) Công cụ:** Docker, Docker Compose v2.

**(8)(9)(10) Thao tác:**
```bash
docker compose ps
```
Liệt kê container và trạng thái. Cột `STATUS` nên là `Up`.

```bash
docker compose up -d
```
Khởi động (hoặc giữ nguyên) các service ở chế độ nền (`-d` = detached).

```bash
docker compose exec -T app php -v
docker compose exec -T app composer --version
docker compose exec -T app node -v
docker compose exec -T app npm -v
docker compose exec -T app php -m | grep -E '^(pdo_mysql|intl|gd|zip|bcmath|mbstring|opcache|exif|pcntl)$'
```
`exec -T` chạy lệnh trong container đang chạy; `-T` tắt pseudo-TTY để dùng được trong script hoặc pipe. `php -m` liệt kê extension; kỳ vọng thấy đủ 9 extension, trùng với `Dockerfile.release`.

**(11)(12) File:** Không có.

**(13) UI:** Không có.

**(14) Kết quả:** PHP `8.3.x`, Composer `2.x`, Node `v20.x`, đủ extension.

**(15) Kiểm tra:** Đối chiếu với `ci.yml`: `php-version: '8.3'`, `node-version: '20'`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `Cannot connect to the Docker daemon` | Docker chưa chạy hoặc user chưa thuộc group `docker` | `sudo systemctl enable --now docker`; `sudo usermod -aG docker $USER` rồi đăng nhập lại |
| `service "app" is not running` | Container chưa khởi động | `docker compose up -d app` |
| Lỗi quyền ghi `vendor/` | UID khác 1000 | Kiểm tra `LOCAL_UID` trong override (`id -u`) |

**(18) Bảo mật:** `docker-compose.override.yml` mount `~/.aws/config` read-only. **Không** mount `~/.aws/credentials`.

**(19) Rollback:** `docker compose down` (giữ volume). **Không** dùng `down -v` vì sẽ xóa DB dev.

**(20) Checklist:**
- [ ] 3 container `Up`
- [ ] PHP 8.3, Node 20, đủ extension

**(21) Câu hỏi:** Vì sao Node 20 vẫn chạy được trong dev dù Node 20 đã hết hỗ trợ (EOL)?
<details><summary>Đáp án</summary>EOL nghĩa là không còn bản vá bảo mật, chứ không phải ngừng chạy. Đây là technical debt: nên nâng cả <code>Dockerfile</code> dev lẫn <code>ci.yml</code> lên Node LTS hiện hành trong một PR riêng có kiểm thử (đề xuất D12).</details>

---

### Bước 16 — Kiểm tra MySQL, cấu hình Laravel và migrations

**(2) Mục tiêu:** Xác nhận DB dev và DB test (`learnova_test`) hoạt động, migration đồng bộ.

**(3) Kiến thức nền:** `phpunit.xml` **ép** `DB_DATABASE=learnova_test` (`force="true"`), nên Pest không bao giờ đụng vào DB `learnova` dev. CI dùng MySQL service riêng tên `learnova_test`.

**(4) Tại sao:** Lỗi migration là nguyên nhân hay gặp nhất khiến CI đỏ.

**(5) Vị trí:** CI cục bộ (tương ứng step "Migrate the test database" trong `ci.yml`).

**(6) Điều kiện:** Bước 15.

**(7) Công cụ:** `mysqladmin`, `mysql`, `artisan`.

**(8)(9)(10) Thao tác:**
```bash
docker compose exec -T db sh -c 'mysqladmin ping -h 127.0.0.1 -uroot -p"$MYSQL_ROOT_PASSWORD"'
```
`sh -c '...'` dùng dấu nháy đơn để biến `$MYSQL_ROOT_PASSWORD` được đọc **bên trong container** (từ environment của service `db`), không phải từ shell của bạn. Nhờ vậy không lộ mật khẩu trong lịch sử lệnh.

```bash
docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "SHOW DATABASES;"'
```
Phải thấy `learnova` và `learnova_test`. Nếu thiếu `learnova_test`:
```bash
docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS learnova_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"'
```

```bash
docker compose exec -T app php artisan about --only=environment
docker compose exec -T app php artisan config:show database.default
docker compose exec -T app php artisan migrate:status
```
- `about` tóm tắt môi trường (APP_ENV, debug, URL).
- `config:show` đọc giá trị cấu hình đã nạp.
- `migrate:status` liệt kê migration và cột `Ran?`.

**(11)(12) File:** Không có.

**(13) UI:** Không có.

**(14) Kết quả:** `mysqld is alive`; mọi migration ở trạng thái `Ran`.

**(15) Kiểm tra:** Không có dòng `Pending` trong `migrate:status`. Nếu có, chạy `docker compose exec -T app php artisan migrate`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `SQLSTATE[HY000] [2002] Connection refused` | DB chưa sẵn sàng hoặc `DB_HOST` sai | `DB_HOST=db` trong `.env`; đợi healthcheck |
| `Access denied for user 'root'` | `DB_PASSWORD` trong `.env` khác `MYSQL_ROOT_PASSWORD` đã khởi tạo volume | Mật khẩu chỉ áp dụng ở lần tạo volume đầu tiên; dùng mật khẩu cũ |

**(18) Bảo mật:** Cổng `3308` chỉ dùng cho dev. Trên production **không** publish cổng MySQL.

**(19) Rollback:** Không thay đổi dữ liệu nên không cần.

**(20) Checklist:**
- [ ] DB ping OK
- [ ] Có `learnova_test`
- [ ] Không có migration Pending

**(21) Câu hỏi:** Điều gì ngăn Pest xóa dữ liệu demo trong DB `learnova`?
<details><summary>Đáp án</summary><code>phpunit.xml</code> đặt <code>&lt;env name="DB_DATABASE" value="learnova_test" force="true"/&gt;</code>. <code>force="true"</code> ghi đè cả biến môi trường hiện có.</details>

---

### Bước 17 — Chạy các kiểm tra chất lượng (Composer, Pint, dependency audit)

**(2) Mục tiêu:** Tái hiện job `quality` và thử trước phần dependency audit sắp thêm vào CI.

**(3) Kiến thức nền:**
- `composer validate --strict` kiểm tra `composer.json` hợp lệ và lock khớp.
- `pint --test` kiểm tra code style mà **không sửa** (CI dùng chế độ này).
- `composer audit` đối chiếu `composer.lock` với cơ sở dữ liệu lỗ hổng (Packagist/GitHub Advisory).
- `npm audit` làm điều tương tự với `package-lock.json`.

**(4) Tại sao:** Phải biết **trước** dự án có advisory nào; nếu không, thêm audit vào CI sẽ làm CI đỏ bất ngờ.

**(5) Vị trí:** Job `quality`.

**(6) Điều kiện:** Bước 15.

**(7) Công cụ:** Composer, Pint, npm.

**(8)(9)(10) Thao tác:**
```bash
docker compose exec -T app composer validate --strict --no-check-publish
```
`--no-check-publish` bỏ qua các cảnh báo chỉ liên quan khi publish package lên Packagist.

```bash
docker compose exec -T app vendor/bin/pint --test
```
Exit code khác 0 nghĩa là có file sai style. Sửa bằng `docker compose exec -T app vendor/bin/pint --dirty` (chỉ sửa file đang thay đổi).

```bash
docker compose exec -T app composer audit --locked --abandoned=report
```
`--locked` audit theo `composer.lock` (giống CI, không cần cài đặt). `--abandoned=report` chỉ *báo* package bị bỏ rơi chứ không fail.

```bash
docker compose exec -T app npm audit --omit=dev --audit-level=high
```
`--omit=dev` chỉ xét dependency runtime. Với dự án này, `daisyui` là devDependency. Asset được build sẵn nên rủi ro runtime JS nằm ở bundle. `--audit-level=high` chỉ fail khi có lỗ hổng mức high hoặc critical.

**(11)(12) File:** Không có.

**(13) UI:** Không có.

**(14) Kết quả:** `./composer.json is valid`; Pint `PASS`; audit báo `No security vulnerability advisories found` (hoặc danh sách cần xử lý).

**(15) Kiểm tra:** Ghi lại số advisory (nếu có) để chọn **Release Policy** (D9):
- **Chặn** (fail CI) khi có advisory high/critical có bản vá;
- **Báo cáo** (không fail) khi advisory chưa có bản vá, kèm issue theo dõi.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `The lock file is not up to date` | Sửa `composer.json` mà không update lock | `composer update --lock` (trong container) |
| `composer audit` báo advisory | Package có lỗ hổng | `composer update <package>` trong PR riêng, chạy lại Pest |
| `npm audit` báo lỗi mạng | Không có Internet | Thử lại; CI có mạng |

**(18) Bảo mật:** Không tự ý nâng major version (cần phê duyệt vì thay đổi dependency).

**(19) Rollback:** `git checkout -- composer.lock package-lock.json`.

**(20) Checklist:**
- [ ] validate pass
- [ ] Pint pass
- [ ] Đã ghi lại kết quả composer audit / npm audit
- [ ] D9 (Release policy cho audit) đã quyết định

**(21) Câu hỏi:** Vì sao `composer audit --locked` không cần chạy `composer install` trước?
<details><summary>Đáp án</summary>Nó chỉ đọc tên và phiên bản trong <code>composer.lock</code> rồi đối chiếu với cơ sở dữ liệu advisory, không cần mã nguồn package trong <code>vendor/</code>.</details>

---

### Bước 18 — Chạy Pest, Node unit tests và Vite build

**(2) Mục tiêu:** Xác minh lại con số "778 Pest / 16 Node / Vite pass" trên **code hiện tại**.

**(3) Kiến thức nền:**
- **Pest** là framework test PHP xây trên PHPUnit.
- **`node --test`** là test runner tích hợp sẵn trong Node (không cần thư viện). Các test của Learnova import trực tiếp `resources/js/panel-history.js` và `resources/js/video-player.js`, đồng thời giả lập `document`/`window`, nên **không cần `npm ci`**.
- **Vite** đóng gói CSS/JS và sinh ra `public/build/manifest.json`, file mà `package-release.sh` kiểm tra.

**(4) Tại sao:** Đây là bằng chứng VERIFIED đầu tiên của nhánh tích hợp.

**(5) Vị trí:** Job `ci` (Pest, Vite) và job `quality` (Node tests, sẽ thêm ở Bước 22).

**(6) Điều kiện:** Bước 16.

**(7) Công cụ:** Pest, Node, npm.

**(8)(9)(10) Thao tác:**
```bash
docker compose exec -T app node --test tests/Unit/PanelHistory.test.js tests/Unit/LearningVideoPlayer.test.js
```
Kỳ vọng `# pass 16`, `# fail 0`.

```bash
docker compose exec -T app php -d memory_limit=1G vendor/bin/pest --compact --log-junit storage/logs/junit-local.xml
```
- `-d memory_limit=1G` tăng giới hạn RAM cho lần chạy này.
- `--compact` in gọn.
- `--log-junit` xuất báo cáo dạng JUnit XML (CI sẽ upload artifact tương tự).

```bash
docker compose exec -T app npm ci --no-audit --no-fund
docker compose exec -T app npm run build
test -s public/build/manifest.json && echo "manifest OK"
```
- `npm ci` cài đúng theo lock (xóa `node_modules` cũ).
- `test -s` kiểm tra file tồn tại và không rỗng.

**(11)(12) File:** Sinh ra `storage/logs/junit-local.xml` và `public/build/*` (đều gitignore).

**(13) UI:** Không có.

**(14) Kết quả:** Pest `N passed, 0 failed`; Node `16 pass`; `manifest OK`.

**(15) Kiểm tra:** Ghi bằng chứng vào bảng tiến độ (Phụ lục G): số test, assertions, thời gian chạy.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `Allowed memory size exhausted` | Thiếu `-d memory_limit=1G` | Thêm tham số |
| Pest fail ở test S3 | Test gọi S3 thật? | Test phải dùng `Storage::fake()`. Báo người viết test; **không** sửa test để ép pass |
| `vite: not found` | Chưa `npm ci` | Chạy `npm ci` |
| `@rollup/rollup-linux-x64-gnu` lỗi | `optionalDependencies` bị bỏ qua | `rm -rf node_modules && npm ci` |

**(18) Bảo mật:** Test không được dùng credential production.

**(19) Rollback:** Không cần.

**(20) Checklist:**
- [ ] Node 16/16
- [ ] Pest pass (số: ____ test, ____ assertions)
- [ ] Vite build + manifest OK

**(21) Câu hỏi:** Vì sao Node unit test chạy được mà không cần `npm ci`?
<details><summary>Đáp án</summary>Chúng chỉ import <code>node:test</code>, <code>node:assert</code> (có sẵn trong Node) và file JS thuần trong <code>resources/js</code>, không import package nào từ <code>node_modules</code>.</details>

---

### Bước 19 — Chạy release pipeline cục bộ (`package-release.sh` + `test-release.sh`)

**(2) Mục tiêu:** Tự build 2 image release và chạy smoke test HTTP (Newman + k6) giống như CI.

**(3) Kiến thức nền:**
- `package-release.sh` dùng `git archive HEAD` (chỉ lấy file **đã commit**), cài `composer --no-dev`, boot thử app bằng `route:list`, rồi nén thành `tar.gz`.
- `test-release.sh` build `learnova-app:ci` và `learnova-web:ci` từ `docker/Dockerfile.release`, tạo network riêng, chạy container, kiểm tra ini upload, `/up`, file CSS, Newman và k6, rồi tự dọn dẹp (`trap cleanup EXIT`).
- **Multi-stage build:** stage `app` (php-fpm) và stage `web` (nginx) dùng chung `public/` qua lệnh `COPY --from=app`.

**(4) Tại sao:** Đây là "trái tim" của Continuous Delivery: image ở bước này chính là image sẽ chạy trên production.

**(5) Vị trí:** Cuối job `ci`.

**(6) Điều kiện:** Bước 18 (đã có `public/build`). Mọi thay đổi **đã commit** (vì dùng `git archive HEAD`).

**(7) Công cụ:** Docker, git, Composer (trong container 8.3).

**(8)(9)(10) Thao tác:**

1) Đóng gói bằng PHP 8.3 (trong container dev):
```bash
docker compose exec -T app bash .github/scripts/package-release.sh /var/www/storage/app/learnova-release.tar.gz
ls -lh storage/app/learnova-release.tar.gz
```
Đường dẫn `/var/www/...` là trong container; nhờ bind mount, file xuất hiện ở `storage/app/` trên host. Kích thước kỳ vọng khoảng 20 MB.

2) Build image và kiểm thử trên host (cần Docker trên host):
```bash
bash .github/scripts/test-release.sh storage/app/learnova-release.tar.gz
```
Script sẽ pull `postman/newman:6-alpine` và `grafana/k6:0.54.0` ở lần đầu.

3) Xem image vừa build:
```bash
docker image ls 'learnova-*'
docker image inspect learnova-app:ci --format '{{.Config.Env}}'
```
Kỳ vọng thấy `APP_ENV=production APP_DEBUG=false`.

4) Dọn file tạm:
```bash
rm -f storage/app/learnova-release.tar.gz
```

**(11)(12) File:** Không sửa file nào.

**(13) UI:** Không có.

**(14) Kết quả:** Newman `3 requests, 0 failed`; k6 `checks 100%`, `http_req_failed 0.00%`; lệnh kết thúc với exit code 0.

**(15) Kiểm tra:** `echo $?` ra `0`. Ghi lại p95 của k6.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `openspout requires php <8.5` | Chạy `package-release.sh` trên host PHP 8.5 | Chạy trong container (bước 1) |
| `curl: (56) Connection reset by peer` | php-fpm chưa sẵn sàng; curl không retry lỗi reset | Chạy lại; sửa triệt để ở Bước 21 |
| `cp: public/build: No such file` | Chưa `npm run build` | Bước 18 |
| Newman không thấy file trên Docker rootless | Quyền bind mount | Kiểm tra `tests/api` có quyền đọc |

**(18) Bảo mật:** `test-release.sh` sinh `APP_KEY` ngẫu nhiên bằng `openssl rand`; không dùng key thật.

**(19) Rollback:** `docker image rm learnova-app:ci learnova-web:ci`.

**(20) Checklist:**
- [ ] Tarball tạo thành công
- [ ] 2 image build thành công
- [ ] `/up`, CSS, Newman, k6 pass (p95 = ____ ms)

**(21) Câu hỏi:** Vì sao `package-release.sh` dùng `git archive HEAD` thay vì copy toàn bộ thư mục?
<details><summary>Đáp án</summary>Để image chỉ chứa code đã commit (có thể truy vết theo SHA), không lẫn <code>.env</code>, <code>node_modules</code>, file nháp hay <code>vendor</code> có dev dependency. Đây là nền tảng của build có thể tái tạo (reproducible) và bất biến (immutable).</details>

---

<a id="phase-4"></a>
## PHASE 4 — GitHub Actions CI Pipeline

### Bước 20 — Hiểu GitHub Actions và đọc kỹ `ci.yml` hiện tại

**(2) Mục tiêu:** Đọc hiểu từng dòng của pipeline đang chạy trước khi sửa.

**(3) Kiến thức nền:**

| Thuật ngữ | Ý nghĩa | Trong `ci.yml` |
|---|---|---|
| **Workflow** | File YAML trong `.github/workflows/` | `ci.yml`, tên hiển thị `CI/CD` |
| **Event / Trigger** | Sự kiện kích hoạt workflow | `pull_request`, `push`, `workflow_dispatch` |
| **Job** | Nhóm step chạy trên **một runner**; các job mặc định chạy song song | `quality`, `ci`, `publish` |
| **Step** | Một lệnh (`run`) hoặc một action (`uses`) | `composer validate`, `actions/checkout@v6` |
| **Runner** | Máy ảo chạy job | `ubuntu-latest`, do GitHub cung cấp |
| **`needs`** | Quan hệ phụ thuộc, tạo ra thứ tự giữa các job | `ci` cần `quality` xong trước |
| **Service container** | Container phụ chạy kèm job | `mysql:8.4` |
| **Artifact** | File lưu lại sau job, tải về được | `coverage`, `release-images`, `learnova-<sha>` |
| **Cache** | Lưu thư mục giữa các lần chạy để tăng tốc | Cache tải Composer theo hash `composer.lock` |
| **Secret / Variable** | Giá trị cấu hình; secret được che (mask) trong log | `secrets.GITHUB_TOKEN` |
| **`permissions`** | Quyền của `GITHUB_TOKEN` | `contents: read` (tối thiểu) |
| **`concurrency`** | Hủy các run cũ cùng nhóm | Theo event + ref |

**Phân tích `ci.yml` hiện tại:**

```yaml
on:
  pull_request:
    branches: [develop, main]   # ① 'develop' không tồn tại
  push:
    branches: ["**"]            # ② chạy cho MỌI nhánh → tốn phút Actions (private repo)
  workflow_dispatch:
```
- ③ `quality` dùng phiên bản Pint đọc từ `composer.lock` qua `jq`, nên Pint trên CI luôn trùng với dev. Đây là thiết kế tốt.
- ④ `ci`: MySQL service map cổng ngẫu nhiên (`3306/tcp`) và đọc lại qua `job.services.mysql.ports['3306']`. Thiết kế này tránh xung đột cổng.
- ⑤ `composer install` → `key:generate` → `npm ci` + `npm run build` → `migrate` → `pest --coverage-clover`.
- ⑥ `package-release.sh` → `test-release.sh` → (chỉ khi push `main`) `docker save` → upload artifact `release-images` (giữ 1 ngày) → `publish` đẩy lên GHCR.
- ⑦ `publish` chỉ chạy khi `github.event.repository.private` = true, và kiểm tra GHCR package phải là private. Đây là thiết kế cẩn thận, tránh lộ image.
- **Còn thiếu:** Node unit tests, dependency audit, secret scan, image scan, JUnit report; retry curl chưa đủ; `cancel-in-progress` áp dụng cả `main`, nên có thể hủy build `main` giữa chừng.

**Song song hay tuần tự?**
- `quality` (khoảng 20 giây) và `secrets` (khoảng 15 giây) chạy **song song**, vì đều nhanh và độc lập.
- `ci` (khoảng 5 phút) chỉ chạy khi `quality` pass (`needs: quality`), để tiết kiệm phút: lỗi style hay lỗi dependency sẽ bị phát hiện trước khi tốn 5 phút build.
- `publish` chạy sau `ci` và `secrets`.

**(4) Tại sao:** Sửa YAML mà không hiểu sẽ dễ phá pipeline đang xanh.

**(5) Vị trí:** Toàn bộ CI.

**(6) Điều kiện:** Phase 3 xanh.

**(7) Công cụ:** Editor có YAML schema (VS Code + extension "GitHub Actions").

**(8)(9)(10) Thao tác:**
```bash
sed -n '1,200p' .github/workflows/ci.yml
gh workflow list -R tienes607/Learnova
gh run view <RUN_ID> -R tienes607/Learnova --log | less
```
`gh workflow list` liệt kê workflow trên GitHub; `--log` tải toàn bộ log của một run.

**(11)(12) File:** Chỉ đọc `.github/workflows/ci.yml`.

**(13) GitHub UI:** Actions → run → **Summary** (sơ đồ job, artifact ở cuối trang) → mở từng job để xem từng step.

**(14) Kết quả:** Bạn ghi chú được 7 điểm ①–⑦ bằng lời của mình.

**(15) Kiểm tra:** Tự vẽ lại sơ đồ job của `ci.yml` hiện tại.

**(16)(17) Lỗi:** Không áp dụng.

**(18) Bảo mật:** `persist-credentials: false` ngăn token của checkout bị lưu vào `.git/config` của runner. Đây là thói quen tốt, cần giữ.

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] Giải thích được trigger, job, needs, service, artifact, cache
- [ ] Liệt kê được các điểm còn thiếu

**(21) Câu hỏi:** Vì sao MySQL service dùng `ports: - 3306/tcp` thay vì `3306:3306`?
<details><summary>Đáp án</summary>Docker sẽ map một cổng host ngẫu nhiên còn trống, nên không bao giờ xung đột. Workflow đọc cổng thật qua <code>${{ job.services.mysql.ports['3306'] }}</code>.</details>

---

### Bước 21 — Tạo nhánh CI và khắc phục flaky smoke test trong `test-release.sh`

**(2) Mục tiêu:** Mở nhánh làm việc riêng cho CI và sửa lỗi `curl: (56)` không ổn định.

**(3) Kiến thức nền:**
- **Flaky test** là test lúc pass lúc fail dù code không đổi. Nó làm mất niềm tin vào CI.
- `curl --retry-connrefused` chỉ retry khi bị **từ chối kết nối**. Lỗi **Connection reset** (php-fpm hoặc nginx đang khởi động) **không** được retry.
- `curl --retry-all-errors` (curl ≥ 7.71) retry **mọi** lỗi, kể cả HTTP ≥ 400 khi kết hợp với `--fail`.

**(4) Tại sao:** Run `49235688584` fail chỉ vì lỗi này.

**(5) Vị trí:** Job `ci` → step "Build release images and test the HTTP contract".

**(6) Điều kiện:** Phase 1 xong (nhánh tích hợp đã đồng bộ).

**(7) Công cụ:** git, editor.

**(8)(9)(10) Thao tác:**
```bash
git switch integration/learnova-complete
git switch -c ci/improve-pipeline
```
`switch -c` tạo nhánh mới từ HEAD hiện tại và chuyển sang đó.

**(11) File:** `.github/scripts/test-release.sh`.

**(12) Nội dung thay đổi** (một dòng duy nhất):

Trước:
```bash
curl --fail --retry 15 --retry-connrefused "http://127.0.0.1:$port/up" --output /dev/null
```
Sau:
```bash
curl --fail --silent --show-error --retry 20 --retry-delay 2 --retry-all-errors "http://127.0.0.1:$port/up" --output /dev/null
```
Giải thích:
- `--retry 20 --retry-delay 2`: thử tối đa 20 lần, mỗi lần cách nhau 2 giây (khoảng 40 giây).
- `--retry-all-errors`: retry cả lỗi reset (56) và HTTP 5xx trong lúc app khởi động.
- `--silent --show-error`: ẩn thanh tiến trình nhưng vẫn in lỗi.

Kiểm tra lại cục bộ (giống Bước 19):
```bash
git add .github/scripts/test-release.sh
git commit -m "ci(release): retry all transient errors while waiting for /up"
docker compose exec -T app bash .github/scripts/package-release.sh /var/www/storage/app/learnova-release.tar.gz
bash .github/scripts/test-release.sh storage/app/learnova-release.tar.gz
rm -f storage/app/learnova-release.tar.gz
```
Phải commit trước, vì `package-release.sh` dùng `git archive HEAD`. Riêng `test-release.sh` thì chạy từ working tree.

**(13) UI:** Không có.

**(14) Kết quả:** Script vẫn pass cục bộ.

**(15) Kiểm tra:** `git show --stat HEAD` chỉ có một file thay đổi.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `curl: option --retry-all-errors: is unknown` | curl < 7.71 | Không xảy ra trên `ubuntu-latest` hay CachyOS; kiểm tra bằng `curl --version` |

**(18) Rủi ro:** Retry quá nhiều có thể che lỗi thật (app crash liên tục). 40 giây là đủ để phân biệt "đang khởi động" với "hỏng hẳn".

**(19) Rollback:** `git revert HEAD`.

**(20) Checklist:**
- [ ] Nhánh `ci/improve-pipeline` đã tạo
- [ ] `test-release.sh` đã sửa và pass cục bộ

**(21) Câu hỏi:** Vì sao không sửa flaky test bằng cách thêm `sleep 30` trước `curl`?
<details><summary>Đáp án</summary><code>sleep</code> cố định luôn lãng phí 30 giây, mà vẫn có thể fail nếu máy chậm hơn. Retry có điều kiện dừng ngay khi app sẵn sàng, chỉ chờ lâu khi thật sự cần.</details>

---

### Bước 22 — Nâng cấp `ci.yml`: trigger hợp lý, Node unit tests, dependency audit, JUnit report

**(2) Mục tiêu:** Bổ sung những phần CI còn thiếu mà **không** viết lại từ đầu.

**(3) Kiến thức nền:**
- **Path/branch filter** giới hạn khi nào workflow chạy.
- **`if: always()`** cho step chạy kể cả khi step trước fail. Dùng để upload báo cáo test kể cả khi test fail.
- **Expression** `${{ ... }}` là biểu thức GitHub tính toán trước khi chạy.

**(4) Tại sao:**
1. `develop` không tồn tại.
2. `push: "**"` tốn phút Actions của repo private.
3. 16 Node test chưa bao giờ chạy trong CI.
4. Chưa audit dependency.
5. Không có JUnit report để xem test nào fail.

**(5) Vị trí:** `quality` và `ci`.

**(6) Điều kiện:** Bước 17 (đã biết kết quả audit), D9 (release policy).

**(7) Công cụ:** Editor, `actionlint` (tùy chọn: `sudo pacman -S actionlint`).

**(8) Thao tác:** Thay **toàn bộ** phần đầu file và job `quality`, rồi sửa 2 step trong job `ci`. Job `publish` **giữ nguyên** (sẽ đổi ở Bước 38).

**(11) File:** `.github/workflows/ci.yml`.

**(12) Nội dung — phần đầu và job `quality` (thay thế hoàn toàn):**
```yaml
name: CI/CD

on:
  pull_request:
    branches: [main, 'integration/**']
  push:
    branches: [main, 'integration/**']
  workflow_dispatch:

permissions:
  contents: read

concurrency:
  group: learnova-ci-${{ github.event_name }}-${{ github.ref }}
  # Không hủy build của main: mỗi commit main phải có image để deploy/rollback.
  cancel-in-progress: ${{ github.ref != 'refs/heads/main' }}

jobs:
  quality:
    runs-on: ubuntu-latest
    timeout-minutes: 10
    steps:
      - uses: actions/checkout@v6
        with:
          persist-credentials: false

      - name: Read the project's Pint version
        id: pint
        run: |
          version=$(jq -er '."packages-dev"[] | select(.name == "laravel/pint") | .version' composer.lock)
          echo "version=${version#v}" >> "$GITHUB_OUTPUT"

      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          coverage: none
          tools: composer:v2, pint:${{ steps.pint.outputs.version }}

      - run: composer validate --strict --no-check-publish
      - run: pint --test

      - name: Audit PHP dependencies
        run: composer audit --locked --abandoned=report --no-interaction

      - uses: actions/setup-node@v6
        with:
          node-version: '20'

      - name: Run Node unit tests
        run: node --test tests/Unit/*.test.js

      - name: Audit npm runtime dependencies
        run: npm audit --omit=dev --audit-level=high
```

**Giải thích từng khối:**
- `on.pull_request.branches: [main, 'integration/**']` → CI chạy khi PR nhắm vào `main` hoặc vào bất kỳ nhánh `integration/...` nào. Glob `**` khớp được cả dấu `/`.
- `on.push.branches` → chỉ chạy khi push trực tiếp vào `main` (tức sau merge) hoặc nhánh tích hợp. Nhánh `feature/*` chạy CI **thông qua PR**.
- `cancel-in-progress: ${{ github.ref != 'refs/heads/main' }}` → biểu thức trả `false` cho `main`, nên mọi commit `main` đều được build đầy đủ.
- `composer audit --locked --abandoned=report` → fail (exit ≠ 0) khi có advisory bảo mật; package bị bỏ rơi chỉ được báo cáo. Nếu D9 chọn "chỉ báo cáo", thêm `continue-on-error: true` cho step này **và** tạo issue theo dõi.
- `node --test tests/Unit/*.test.js` → shell `bash` của runner tự mở rộng glob thành 2 file. Không cần `npm ci`.
- `npm audit --omit=dev --audit-level=high` → chỉ đọc `package-lock.json`. Fail khi có lỗ hổng high/critical ở dependency runtime.

**Sửa trong job `ci`:** thay 2 step "Migrate the test database and run Pest" và "Save coverage report" bằng:
```yaml
      - name: Migrate the test database and run Pest
        env:
          APP_ENV: testing
          DB_HOST: 127.0.0.1
          DB_PORT: ${{ job.services.mysql.ports['3306'] }}
          DB_DATABASE: learnova_test
          DB_USERNAME: root
          DB_PASSWORD: ci-password
        run: |
          php artisan migrate --no-interaction
          vendor/bin/pest --compact \
            --coverage-clover="$RUNNER_TEMP/clover.xml" \
            --log-junit="$RUNNER_TEMP/junit.xml"

      - name: Save test reports
        if: always()
        uses: actions/upload-artifact@v7
        with:
          name: test-reports
          path: |
            ${{ runner.temp }}/clover.xml
            ${{ runner.temp }}/junit.xml
          if-no-files-found: warn
          retention-days: 14
```
- `--log-junit` xuất kết quả từng test ra XML (định dạng chuẩn để công cụ khác đọc).
- `if: always()` vẫn upload khi Pest fail. Đây chính là lúc bạn cần báo cáo nhất.
- `if-no-files-found: warn` không làm job fail thêm lần nữa nếu Pest crash trước khi tạo file.
- `ci-password` chỉ là mật khẩu của MySQL tạm trong CI, bị hủy sau job, **không phải** secret thật.

**(9)(10) Kiểm tra cú pháp cục bộ (tùy chọn):**
```bash
sudo pacman -S --needed actionlint
actionlint .github/workflows/ci.yml
```
`actionlint` bắt lỗi YAML, lỗi expression và lỗi tên output trước khi push. `--needed` bỏ qua nếu đã cài.

```bash
git add .github/workflows/ci.yml
git commit -m "ci: run Node unit tests, audit dependencies, publish JUnit report, scope triggers"
```

**(13) UI:** Chưa cần (push ở Bước 24).

**(14) Kết quả:** `actionlint` không báo lỗi.

**(15) Kiểm tra:** `git diff HEAD~1 -- .github/workflows/ci.yml` chỉ đổi các khối nêu trên.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `composer audit` fail trên CI | Có advisory (đã thấy ở Bước 17) | Cập nhật package trong PR riêng, hoặc áp dụng D9 |
| `node --test` báo `Could not find '/home/runner/.../tests/Unit/*.test.js'` | Glob không khớp file nào | Kiểm tra đường dẫn và tên file |
| `Unexpected value 'cancel-in-progress'` | Lỗi thụt lề YAML | `actionlint` |

**(18) Bảo mật / chi phí:** Giới hạn trigger giúp giảm phút Actions đáng kể. Theo audit, mỗi run khoảng 5–6 phút.

**(19) Rollback:** `git revert <sha>`. Trên GitHub, run cũ không bị ảnh hưởng.

**(20) Checklist:**
- [ ] Trigger đã đổi
- [ ] Node tests + 2 audit trong `quality`
- [ ] JUnit + `if: always()` trong `ci`
- [ ] `actionlint` sạch

**(21) Câu hỏi:** Vì sao đặt Node tests ở job `quality` thay vì job `ci`?
<details><summary>Đáp án</summary>Node tests chỉ mất vài giây và không cần MySQL hay Composer. Đặt ở <code>quality</code> giúp phát hiện lỗi sớm, và vì <code>ci</code> có <code>needs: quality</code>, khi Node test fail sẽ không tốn 5 phút chạy <code>ci</code>.</details>

---

### Bước 23 — Security scanning: secret scanning (gitleaks) và image scanning (Trivy)

**(2) Mục tiêu:** Phát hiện secret bị commit và lỗ hổng trong image release.

**(3) Kiến thức nền:**
- **Secret scanning** quét lịch sử Git tìm chuỗi giống key/token (AWS key, private key, ...). **gitleaks** là công cụ mã nguồn mở, chạy được ở cả local và CI.
- **GitHub secret scanning / push protection** miễn phí cho repo public; với repo private cần gói trả phí (GitHub Secret Protection). Vì vậy dùng gitleaks.
- **Container image scanning**: **Trivy** quét package của OS (Debian trong `php:8.3-fpm`, Alpine trong `nginx:alpine`) và thư viện ứng dụng để tìm CVE.
- **ECR basic scanning** (Phase 7) cũng quét CVE. Trivy trong CI phát hiện **trước khi push**, còn ECR theo dõi **sau khi lưu**. Hai cái bổ sung cho nhau, nhưng nếu muốn tối giản thì giữ Trivy và tắt ECR scan.
- **Không thêm** Dependabot, Snyk hay SonarQube ở giai đoạn này, vì trùng chức năng với `composer audit`/`npm audit` (KISS).

**(4) Tại sao:** Repo có lịch sử nhiều nhánh và nhiều người. Nếu chọn phương án B (public repo) ở Bước 12 thì **bắt buộc** phải quét secret trước.

**(5) Vị trí:** Job mới `secrets` (song song với `quality`) và step Trivy cuối job `ci`.

**(6) Điều kiện:** Bước 22.

**(7) Công cụ:** gitleaks, Trivy (qua Docker image, không cần cài lên runner).

**(8)(9)(10) Thao tác:**

1) Chạy thử gitleaks trên máy:
```bash
sudo pacman -S --needed gitleaks
gitleaks detect --source . --redact --no-banner --verbose
```
- `detect` quét toàn bộ lịch sử Git của thư mục.
- `--redact` che giá trị secret trong output, tránh lộ khi chụp màn hình.
- Exit code `1` nghĩa là có phát hiện.

Nếu có **false positive** (ví dụ chuỗi giả trong test), tạo file `.gitleaksignore` chứa *fingerprint* mà gitleaks in ra (mỗi dòng một fingerprint), kèm lý do trong commit message. **Không bao giờ** ignore một secret thật. Secret thật phải được **thu hồi (revoke/rotate) ngay**, rồi mới xử lý lịch sử.

2) Chạy thử Trivy trên máy (image từ Bước 19):
```bash
docker run --rm -v /var/run/docker.sock:/var/run/docker.sock \
  aquasec/trivy:0.58.1 image --scanners vuln --severity HIGH,CRITICAL --ignore-unfixed learnova-app:ci
```
- Mount `docker.sock` để Trivy đọc image trong Docker local.
- `--ignore-unfixed` bỏ qua CVE chưa có bản vá, vì chưa thể làm gì với chúng.
- Kiểm tra phiên bản Trivy mới nhất tại trang release chính thức và **pin cụ thể** (không dùng `latest`).

**(11) File:** `.github/workflows/ci.yml`.

**(12) Nội dung:**

a) Thêm job `secrets` (đặt ngang hàng với `quality`):
```yaml
  secrets:
    runs-on: ubuntu-latest
    timeout-minutes: 5
    env:
      GITLEAKS_VERSION: 8.18.4
    steps:
      - uses: actions/checkout@v6
        with:
          fetch-depth: 0
          persist-credentials: false

      - name: Install gitleaks
        run: |
          curl -sSfL "https://github.com/gitleaks/gitleaks/releases/download/v${GITLEAKS_VERSION}/gitleaks_${GITLEAKS_VERSION}_linux_x64.tar.gz" \
            | tar -xz -C "$RUNNER_TEMP" gitleaks

      - name: Scan the full git history for committed secrets
        run: '"$RUNNER_TEMP/gitleaks" detect --source . --redact --no-banner --verbose'
```
- `fetch-depth: 0` tải **toàn bộ** lịch sử (mặc định checkout chỉ lấy 1 commit), để quét được cả các commit cũ.
- Tải binary theo phiên bản cố định thay vì dùng action của bên thứ ba. Lý do: giảm rủi ro supply chain (đã có tiền lệ action bị chiếm quyền, ví dụ `tj-actions/changed-files` tháng 3/2025).
- Dấu nháy đơn bao quanh lệnh `run` giúp YAML không hiểu nhầm `"` ở đầu dòng.

b) Thêm vào **cuối** job `ci`, ngay sau step "Build release images and test the HTTP contract":
```yaml
      - name: Scan release images for HIGH/CRITICAL vulnerabilities
        env:
          TRIVY_VERSION: 0.58.1
        run: |
          mkdir -p "$RUNNER_TEMP/trivy"
          for component in app web; do
            docker run --rm \
              -v /var/run/docker.sock:/var/run/docker.sock \
              "aquasec/trivy:${TRIVY_VERSION}" image \
              --scanners vuln --severity HIGH,CRITICAL --ignore-unfixed \
              --exit-code 0 --no-progress \
              "learnova-$component:ci" | tee "$RUNNER_TEMP/trivy/learnova-$component.txt"
          done

      - name: Save image scan reports
        if: always()
        uses: actions/upload-artifact@v7
        with:
          name: trivy-reports
          path: ${{ runner.temp }}/trivy
          if-no-files-found: warn
          retention-days: 14
```
- `--exit-code 0`: **chỉ báo cáo**, không chặn (PROPOSED theo D9). Khi nhóm đã xử lý xong CVE tồn đọng, đổi thành `--exit-code 1` để chặn release có CVE high/critical **đã có bản vá**.
- `tee` vừa in log, vừa lưu file để upload artifact.

c) Cập nhật `publish` để chờ cả `secrets`:
```yaml
  publish:
    needs: [ci, secrets]
```

**(13) GitHub UI:** Sau khi chạy, xem artifact `trivy-reports` ở cuối trang Summary của run.

**(14) Kết quả:** Job `secrets` xanh; có báo cáo Trivy.

**(15) Kiểm tra:** `actionlint .github/workflows/ci.yml` sạch; gitleaks local exit 0.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| gitleaks phát hiện `.env` trong lịch sử | Từng commit nhầm `.env` | **Rotate** mọi secret trong đó; báo nhóm; cân nhắc `git filter-repo` (cần phê duyệt, vì là viết lại lịch sử) |
| Trivy `TOOMANYREQUESTS` | Bị giới hạn tốc độ khi tải DB lỗ hổng | Chạy lại; hoặc dùng `--db-repository` mirror |
| Trivy báo hàng chục CVE ở `php:8.3-fpm` | Base image Debian | Rebuild định kỳ để lấy bản vá OS; `--ignore-unfixed` |

**(18) Bảo mật:** Không in secret ra log; `--redact` bắt buộc phải có.

**(19) Rollback:** Xóa job `secrets` hoặc step Trivy bằng `git revert`.

**(20) Checklist:**
- [ ] gitleaks local sạch (hoặc đã xử lý phát hiện)
- [ ] Job `secrets` thêm vào CI
- [ ] Trivy chạy và upload báo cáo
- [ ] `publish.needs` có `secrets`

**(21) Câu hỏi:** Phát hiện AWS access key thật trong lịch sử Git. Việc **đầu tiên** cần làm là gì?
<details><summary>Đáp án</summary>Vô hiệu hóa hoặc xoay key đó ngay trên AWS IAM. Xóa khỏi lịch sử Git không đủ, vì key có thể đã bị sao chép từ trước. Sau đó mới tính tới việc dọn lịch sử.</details>

---

### Bước 24 — Push nhánh CI, xem kết quả trên GitHub Actions và diễn tập "CI phải fail"

**(2) Mục tiêu:** Chứng minh CI mới **xanh khi code đúng** và **đỏ khi code sai**.

**(3) Kiến thức nền:** Một pipeline không bao giờ fail thì không chứng minh được gì. Phải diễn tập trường hợp lỗi (negative test).

**(4) Tại sao:** Đây là bằng chứng nghiệm thu cho các tình huống "Push code hợp lệ → CI pass" và "Push code lỗi → CI fail".

**(5) Vị trí:** Kiểm chứng toàn bộ CI.

**(6) Điều kiện:** Bước 21–23 đã commit. Nhánh tích hợp đã có trên remote (Bước 11).

**(7) Công cụ:** git, gh, GitHub UI.

**(8)(9)(10) Thao tác:**

1) Push và tạo PR vào nhánh tích hợp:
```bash
git push -u origin ci/improve-pipeline
gh pr create --repo tienes607/Learnova --base integration/learnova-complete --head ci/improve-pipeline \
  --title "ci: node tests, dependency audit, secret & image scanning, flaky /up retry" \
  --body "Xem docs/devops/LEARNOVA_CICD_STEP_BY_STEP.md Bước 21–23."
gh pr checks --watch --repo tienes607/Learnova
```
`--watch` theo dõi trạng thái check theo thời gian thực cho tới khi xong.

2) Diễn tập fail, trên một nhánh **tạm**:
```bash
git switch -c ci/failure-drill
mkdir -p tests/Feature
cat > tests/Feature/CiFailureDrillTest.php <<'EOF'
<?php

it('fails on purpose to prove CI blocks broken code', function (): void {
    expect(true)->toBeFalse();
});
EOF
git add tests/Feature/CiFailureDrillTest.php
git commit -m "test: CI failure drill (do not merge)"
git push -u origin ci/failure-drill
gh pr create --repo tienes607/Learnova --base integration/learnova-complete --head ci/failure-drill --draft \
  --title "DRILL: CI must fail (do not merge)" --body "Diễn tập CI fail. Sẽ đóng PR và xóa nhánh."
gh pr checks --watch --repo tienes607/Learnova
```
Kỳ vọng: job `ci` **fail** ở step Pest, và artifact `test-reports` vẫn được upload (nhờ `if: always()`).

3) Dọn dẹp diễn tập:
```bash
gh pr close --repo tienes607/Learnova --delete-branch ci/failure-drill
git switch ci/improve-pipeline
git branch -D ci/failure-drill
```
`--delete-branch` xóa nhánh remote của PR. `-D` xóa nhánh local, vì nhánh chưa merge nên phải dùng `-D` để ép xóa.

**(11)(12) File:** `tests/Feature/CiFailureDrillTest.php` (chỉ trên nhánh tạm, **không merge**).

**(13) GitHub UI:**
- Actions → run → **Summary**: sơ đồ `quality ∥ secrets → ci`.
- Mở job `ci` (bị fail) → step Pest → thấy dòng `Failed asserting that true is false`.
- Kéo xuống **Artifacts** → tải `test-reports` → mở `junit.xml`.
- PR → tab **Checks**: dấu ❌. Nếu có ruleset thì nút Merge bị khóa.

**(14) Kết quả:** PR CI xanh; PR diễn tập đỏ.

**(15) Kiểm tra:** Ghi lại 2 link run (pass/fail) vào Phụ lục G.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Workflow không chạy cho PR | Base branch không khớp `integration/**` | Kiểm tra `on.pull_request.branches` |
| `Resource not accessible by integration` | Quyền `GITHUB_TOKEN` thiếu | Không cần quyền ghi ở CI; kiểm tra lại `permissions` |

**(18) Chi phí:** Mỗi run khoảng 6 phút. Diễn tập tốn thêm khoảng 6 phút.

**(19) Rollback:** Đóng PR. Xóa nhánh.

**(20) Checklist:**
- [ ] PR CI xanh (link: ______)
- [ ] PR diễn tập đỏ đúng chỗ (link: ______)
- [ ] Đã tải và mở `junit.xml`
- [ ] Đã dọn nhánh diễn tập

**(21) Câu hỏi:** Vì sao file test diễn tập phải nằm trên nhánh riêng thay vì `ci/improve-pipeline`?
<details><summary>Đáp án</summary>Để không vô tình merge một test luôn fail vào nhánh thật. Nhánh tạm cô lập thí nghiệm và xóa được hoàn toàn.</details>

---

### Bước 25 — Chốt required status checks và theo dõi chi phí Actions

**(2) Mục tiêu:** Đặt các check bắt buộc và kiểm soát số phút Actions.

**(3) Kiến thức nền:** Tên check bắt buộc là **tên job** (`quality`, `secrets`, `ci`). Nếu đổi tên job mà không cập nhật ruleset thì PR sẽ bị treo, chờ một check không bao giờ chạy.

**(4) Tại sao:** Để hoàn thiện cổng CI trước khi làm CD.

**(5) Vị trí:** Cổng giữa CI và CD.

**(6) Điều kiện:** Bước 12 (quyền), Bước 24.

**(7) Công cụ:** GitHub UI, `gh api`.

**(8)(9)(10) Thao tác:**

1) Cập nhật `.github/main-ruleset.json`, thêm `secrets` vào danh sách check:
```json
"required_status_checks": [{"context": "quality"}, {"context": "secrets"}, {"context": "ci"}]
```
2) Nếu có quyền (A/B/C ở Bước 12):
```bash
RULESET_ID=$(gh api repos/tienes607/Learnova/rulesets --jq '.[] | select(.name=="Learnova main CI") | .id')
gh api -X PUT "repos/tienes607/Learnova/rulesets/$RULESET_ID" --input .github/main-ruleset.json
```
`PUT` thay toàn bộ ruleset bằng nội dung file. `--jq` lọc ID theo tên.

3) Theo dõi phút Actions:
```bash
gh api /repos/tienes607/Learnova/actions/runs --jq '[.workflow_runs[:20][] | {name, conclusion, run_started_at, updated_at}]'
```
Xem nhanh 20 run gần nhất. Tổng số phút đã dùng xem trên UI: chủ repo vào Settings → **Billing and plans** → **Usage** (dữ liệu tính theo tài khoản chủ repo).

4) Merge PR `ci/improve-pipeline` → `integration/learnova-complete` **sau khi** được review. Chọn **Create a merge commit** (PROPOSED D10: không squash, để giữ lịch sử commit từng tác giả).

**(11)(12) File:** `.github/main-ruleset.json`.

**(13) UI:** Settings → Rules → Rulesets → *Learnova main CI* → Required checks.

**(14) Kết quả:** Ruleset (nếu có) yêu cầu 3 check; nhánh tích hợp chứa CI mới.

**(15) Kiểm tra:** Mở một PR thử vào `main` → thấy 3 check "Required".

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| PR treo "Expected — Waiting for status" | Tên check trong ruleset khác tên job | Sửa cho khớp tên job |

**(18) Chi phí:** Nếu vượt quota phút miễn phí của repo private thì cần thêm phút trả phí, hoặc giảm trigger.

**(19) Rollback:** PUT lại file ruleset cũ (`git show HEAD~1:.github/main-ruleset.json`).

**(20) Checklist:**
- [ ] Ruleset có 3 check (hoặc ghi rõ BLOCKED nếu không có quyền)
- [ ] PR CI đã merge vào nhánh tích hợp
- [ ] Biết cách xem phút Actions đã dùng

**(21) Câu hỏi:** Vì sao `strict_required_status_checks_policy: true` hữu ích?
<details><summary>Đáp án</summary>Nó buộc nhánh PR phải cập nhật với <code>main</code> mới nhất trước khi merge. Nhờ vậy CI đã chạy trên đúng tổ hợp code sẽ nằm trên <code>main</code>, tránh trường hợp 2 PR riêng lẻ đều xanh nhưng gộp lại thì lỗi.</details>

---

<a id="phase-5"></a>
## PHASE 5 — Docker Production Preparation

### Bước 26 — Phân biệt Docker development và production; phân tích `Dockerfile.release`

**(2) Mục tiêu:** Hiểu vì sao **không được** dùng `docker-compose.yml` dev trên server.

**(3) Kiến thức nền:**

| Khía cạnh | Dev (`Dockerfile`, `docker-compose.yml`) | Production (`docker/Dockerfile.release` + compose prod) |
|---|---|---|
| Mã nguồn | **Bind mount** `.:/var/www` (sửa code là thấy ngay) | **Đóng gói trong image** (bất biến) |
| Dependency | Có dev (Pest, Pint, Boost, Faker) + Node + git | `composer --no-dev`, không có Node/git |
| `APP_ENV`/`APP_DEBUG` | `local` / `true` | `production` / `false` (đặt sẵn trong `ENV` của image) |
| MySQL | Publish cổng `3308`, user `root` | **Không publish cổng**, user riêng, không dùng root |
| Image tag | `learnova-app` (không có phiên bản) | `learnova-app:<commit SHA>` |
| Nginx | Image `nginx:alpine` + mount config | Image `learnova-web:<sha>` đã chứa `public/` và config |

**Phân tích `docker/Dockerfile.release`:**
```dockerfile
FROM php:8.3-fpm AS app                       # ① stage "app": PHP-FPM chính thức (Debian)
RUN apt-get update && apt-get install -y --no-install-recommends \
        libicu-dev libonig-dev libpng-dev libxml2-dev libzip-dev \
    && docker-php-ext-install -j2 pdo_mysql mbstring exif pcntl bcmath zip gd xml opcache intl \
    && rm -rf /var/lib/apt/lists/*            # ② cài extension rồi xóa cache apt cho image nhỏ
WORKDIR /var/www
COPY opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY uploads.ini /usr/local/etc/php/conf.d/uploads.ini   # ③ 512M upload / 520M post (video 500MB)
ADD release.tar.gz ./                         # ④ ADD tự giải nén tarball từ package-release.sh
RUN chown -R www-data:www-data storage bootstrap/cache   # ⑤ worker FPM (www-data) cần ghi
ENV APP_ENV=production APP_DEBUG=false        # ⑥ giá trị mặc định an toàn

FROM nginx:alpine AS web                      # ⑦ stage "web"
COPY app.conf /etc/nginx/conf.d/default.conf  # ⑧ client_max_body_size 520M, fastcgi_pass app:9000
COPY --from=app /var/www/public /var/www/public          # ⑨ asset tĩnh lấy từ stage app
RUN ln -s /var/www/storage/app/public /var/www/public/storage   # ⑩ symlink tới disk "public"
```

**Điểm cần bổ sung cho production (đề xuất PROPOSED D11):**

| # | Vấn đề | Giải pháp | Ở bước |
|---|---|---|---|
| P1 | `opcache.validate_timestamps=1`: PHP kiểm tra file thay đổi sau mỗi 10 giây, gây lãng phí | Thêm `zz-opcache-production.ini` với `validate_timestamps=0` (code trong image không bao giờ đổi) | 27 |
| P2 | `storage/` nằm trong container nên mất khi redeploy | Named volume `storage` | 28 |
| P3 | Session/Cache driver `file` | `SESSION_DRIVER=database`, `CACHE_STORE=database` (đã có migration `sessions`, `cache`) | 28 |
| P4 | Symlink ⑩ trỏ vào thư mục không tồn tại trong image `web` | Mount volume `storage` read-only vào `web` | 28 |
| P5 | Chưa cache config/route/view | `php artisan optimize` sau khi khởi động | 29 |
| P6 | Chưa có bước migrate | `docker compose run --rm app php artisan migrate --force` **trước** khi đổi container | 29 |
| P7 | Log ghi vào file trong container | `LOG_CHANNEL=stderr` → `docker logs` + rotation | 28 |

**(4) Tại sao:** Dùng compose dev trên Internet sẽ mở MySQL ra ngoài, chạy `APP_DEBUG=true` (lộ stack trace), và code có thể bị sửa trực tiếp trên server.

**(5) Vị trí:** Artifact → Runtime.

**(6) Điều kiện:** Phase 3, Bước 19.

**(7) Công cụ:** Docker.

**(8)(9)(10) Thao tác:**
```bash
docker image history learnova-app:ci --no-trunc --format '{{.Size}}\t{{.CreatedBy}}' | head -20
docker run --rm learnova-app:ci php -i | grep -E 'opcache.validate_timestamps|upload_max_filesize|post_max_size|memory_limit'
docker run --rm learnova-app:ci ls -la storage bootstrap/cache
docker run --rm learnova-web:ci ls -la /var/www/public/storage
```
- `image history` hiển thị từng layer và kích thước, giúp hiểu image được tạo ra như thế nào.
- `php -i` in cấu hình PHP thực tế trong image.
- Lệnh cuối cho thấy symlink `storage -> /var/www/storage/app/public`. Đích của symlink không tồn tại trong image `web` (P4).

**(11)(12) File:** Không sửa.

**(13) UI:** Không có.

**(14) Kết quả:** Bạn xác nhận được P1 và P4 bằng output.

**(15) Kiểm tra:** `opcache.validate_timestamps => On`.

**(16)(17) Lỗi:** `Unable to find image 'learnova-app:ci'` → chạy lại Bước 19.

**(18) Bảo mật:** `APP_DEBUG=false` được đặt sẵn trong image. Nếu ai đó quên đặt biến trong env file thì vẫn an toàn.

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] Giải thích được 10 dòng ①–⑩
- [ ] Xác nhận P1, P4 bằng lệnh

**(21) Câu hỏi:** Vì sao image `web` cần `COPY --from=app /var/www/public`?
<details><summary>Đáp án</summary>Nginx phục vụ trực tiếp file tĩnh (CSS/JS đã build, favicon) mà không qua PHP. Chỉ request <code>.php</code> mới được chuyển tới <code>app:9000</code>. Hai image phải dùng <strong>cùng tag</strong> để <code>public/build/manifest.json</code> khớp với file asset.</details>

---

### Bước 27 — Tối ưu OPcache cho image release

**(2) Mục tiêu:** Tắt việc kiểm tra timestamp file PHP ở production mà không ảnh hưởng tới dev.

**(3) Kiến thức nền:**
- **OPcache** lưu bytecode PHP đã biên dịch trong RAM.
- PHP đọc file trong `conf.d/` theo **thứ tự chữ cái**, file sau ghi đè file trước. Vì vậy `zz-...` luôn được đọc cuối cùng.

**(4) Tại sao:** Code trong image không bao giờ thay đổi, nên kiểm tra timestamp là vô ích.

**(5) Vị trí:** Build image (job `ci` → `test-release.sh`).

**(6) Điều kiện:** Đang ở nhánh `ci/...` hoặc nhánh mới `ci/production-runtime`.

**(7) Công cụ:** Editor, Docker.

**(8)(9)(10) Thao tác:**
```bash
git switch integration/learnova-complete && git pull --ff-only
git switch -c ci/production-runtime
```
`pull --ff-only` chỉ cập nhật khi có thể fast-forward, nên không tạo merge commit ngoài ý muốn.

**(11) File:**
1. **Tạo mới** `docker/php/opcache-production.ini`
2. **Sửa** `docker/Dockerfile.release`
3. **Sửa** `.github/scripts/test-release.sh` (danh sách file copy vào build context)

**(12) Nội dung:**

`docker/php/opcache-production.ini`:
```ini
; Chỉ dùng trong image release: mã nguồn bất biến nên không cần kiểm tra timestamp.
; Sau khi chạy "php artisan optimize" trong một container đang chạy, hãy restart container app.
opcache.validate_timestamps=0
```

`docker/Dockerfile.release`: thêm **một dòng** ngay sau dòng `COPY uploads.ini ...`:
```dockerfile
COPY opcache-production.ini /usr/local/etc/php/conf.d/zz-opcache-production.ini
```

`.github/scripts/test-release.sh`: sửa dòng `cp` để copy thêm file mới:
```bash
cp docker/php/opcache.ini docker/php/opcache-production.ini docker/php/uploads.ini docker/nginx/conf.d/app.conf "$context/"
```
Dockerfile.release được build với *context* là thư mục tạm `$context`, nên file nào không được copy vào thì `COPY` sẽ báo lỗi "not found".

Thêm kiểm tra vào `test-release.sh`, ngay sau khối `docker exec ... php -r` đang kiểm tra 512M/520M:
```bash
docker exec "$network-app" php -r 'if (ini_get("opcache.validate_timestamps") !== "0") { fwrite(STDERR, "opcache.validate_timestamps must be 0 in the release image.\n"); exit(1); }'
```

Kiểm tra cục bộ:
```bash
git add docker/php/opcache-production.ini docker/Dockerfile.release .github/scripts/test-release.sh
git commit -m "build(release): disable OPcache timestamp validation in the release image"
docker compose exec -T app bash .github/scripts/package-release.sh /var/www/storage/app/learnova-release.tar.gz
bash .github/scripts/test-release.sh storage/app/learnova-release.tar.gz
docker run --rm learnova-app:ci php -r 'var_dump(ini_get("opcache.validate_timestamps"));'
rm -f storage/app/learnova-release.tar.gz
```
Kỳ vọng dòng cuối in `string(1) "0"`.

**(13) UI:** Không có.

**(14) Kết quả:** `test-release.sh` pass, OPcache không kiểm tra timestamp.

**(15) Kiểm tra:** Dev container vẫn là `On`, vì dev `Dockerfile` không copy file mới:
```bash
docker compose exec -T app php -r 'var_dump(ini_get("opcache.validate_timestamps"));'
```

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `COPY failed: file not found in build context: opcache-production.ini` | Quên sửa dòng `cp` | Sửa `test-release.sh` |
| Sửa code trên server nhưng không thấy thay đổi | `validate_timestamps=0` | Đúng như thiết kế: không sửa code trên server, mà deploy image mới |

**(18) Rủi ro:** Nếu chạy `php artisan optimize` *lần thứ hai* trong cùng một container, file cache mới có thể không được nạp. Cần `docker compose restart app`. `deploy.sh` (Bước 29) chỉ chạy `optimize` một lần, ngay sau khi container mới được tạo.

**(19) Rollback:** `git revert <sha>`.

**(20) Checklist:**
- [ ] File ini mới + Dockerfile + test-release.sh
- [ ] Release image in ra `"0"`; dev vẫn `On`

**(21) Câu hỏi:** Vì sao đặt tên file là `zz-opcache-production.ini`?
<details><summary>Đáp án</summary>PHP nạp các file <code>conf.d/*.ini</code> theo thứ tự chữ cái. Tiền tố <code>zz-</code> bảo đảm file này được nạp sau <code>opcache.ini</code>, nên giá trị của nó ghi đè.</details>

---

### Bước 28 — Tạo Docker Compose và file môi trường dành riêng cho production

**(2) Mục tiêu:** Có stack production: không publish cổng nội bộ, có volume bền vững, log rotation, giới hạn RAM và restart policy.

**(3) Kiến thức nền:**
- **Named volume** là vùng lưu trữ do Docker quản lý, tồn tại độc lập với vòng đời container. Lần đầu mount vào một thư mục có sẵn dữ liệu trong image, Docker **sao chép** dữ liệu đó vào volume.
- **Profiles**: service có `profiles: ["local-db"]` chỉ chạy khi `COMPOSE_PROFILES=local-db`. Nhờ vậy một file compose hỗ trợ được cả phương án MySQL Docker lẫn RDS.
- **Interpolation** `${VAR:?message}`: compose báo lỗi ngay nếu biến chưa được đặt, tránh trường hợp chạy nhầm image `learnova-app:` (tag rỗng).
- **Restart policy** `unless-stopped`: container tự khởi động lại khi crash hoặc khi server reboot, trừ khi bạn chủ động `stop`.
- **`mem_limit`**: giới hạn RAM để MySQL không "ăn" hết bộ nhớ của PHP trên máy 2 GB.

**(4) Tại sao:** Giải quyết P2, P3, P4, P7 (Bước 26).

**(5) Vị trí:** Runtime trên EC2.

**(6) Điều kiện:** Bước 27.

**(7) Công cụ:** Editor, `docker compose config`.

**(8) Thao tác:** Tạo thư mục `docker/production/` (nằm trong thư mục `docker/` đã có, không tạo thư mục gốc mới), gồm 4 file mẫu và cập nhật `.gitignore`.

**(11) File:**
- `docker/production/docker-compose.prod.yml`
- `docker/production/.env.production.example`
- `docker/production/.env.db.example`
- `docker/production/release.env.example`
- `.gitignore` (thêm 2 dòng)

**(12) Nội dung:**

`docker/production/docker-compose.prod.yml`:
```yaml
# Learnova production stack — đặt tại /opt/learnova trên EC2.
# KHÔNG dùng cho development. KHÔNG publish cổng MySQL (3306) hay PHP-FPM (9000).
name: learnova

x-logging: &default-logging
  driver: json-file
  options:
    max-size: "10m"
    max-file: "5"

services:
  app:
    image: ${ECR_REGISTRY:?ECR_REGISTRY is required}/learnova-app:${IMAGE_TAG:?IMAGE_TAG is required}
    restart: unless-stopped
    env_file:
      - .env.production
    volumes:
      - storage:/var/www/storage
    networks:
      - backend
    depends_on:
      db:
        condition: service_healthy
        required: false
    mem_limit: ${APP_MEM_LIMIT:-768m}
    logging: *default-logging

  web:
    image: ${ECR_REGISTRY:?ECR_REGISTRY is required}/learnova-web:${IMAGE_TAG:?IMAGE_TAG is required}
    restart: unless-stopped
    ports:
      - "${WEB_HTTP_PORT:-80}:80"
    volumes:
      - storage:/var/www/storage:ro
    networks:
      - backend
    depends_on:
      - app
    healthcheck:
      test: ["CMD-SHELL", "wget -q -O /dev/null http://127.0.0.1/up || exit 1"]
      interval: 30s
      timeout: 5s
      retries: 3
      start_period: 20s
    mem_limit: 128m
    logging: *default-logging

  db:
    image: mysql:8.4
    profiles: ["local-db"]
    restart: unless-stopped
    env_file:
      - .env.db
    command:
      - --innodb-buffer-pool-size=256M
      - --max-connections=60
    volumes:
      - dbdata:/var/lib/mysql
    networks:
      - backend
    healthcheck:
      test: ["CMD-SHELL", "mysqladmin ping -h 127.0.0.1 --silent"]
      interval: 10s
      timeout: 5s
      retries: 12
      start_period: 60s
    mem_limit: ${DB_MEM_LIMIT:-640m}
    logging: *default-logging

networks:
  backend: {}

volumes:
  storage: {}
  dbdata: {}
```

Giải thích các khối quan trọng:
- `name: learnova`: tên project, là tiền tố của container và volume (`learnova_storage`, `learnova_dbdata`).
- `x-logging` + `&default-logging`/`*default-logging`: **YAML anchor/alias**, khai báo một lần rồi dùng lại. `max-size 10m × max-file 5` giới hạn tối đa khoảng 50 MB log cho mỗi container, tránh đầy ổ đĩa.
- `app.image`: tag là commit SHA; `:?` chặn trường hợp biến rỗng.
- `app.env_file: .env.production`: biến môi trường Laravel (có secret), file chỉ nằm trên server với quyền `600`.
- `app.volumes: storage:/var/www/storage`: log fallback, file upload tạm của Livewire (video tối đa 500 MB **trước khi** đẩy lên S3), disk `local`/`public`, view cache.
- `depends_on.db.required: false` (Compose ≥ 2.20): nếu dùng RDS (không bật profile `local-db`), `app` vẫn chạy được.
- `web.ports: "${WEB_HTTP_PORT:-80}:80"`: **chỉ** Nginx được publish. Mặc định là cổng 80; diễn tập local có thể dùng cổng khác.
- `web.volumes: storage:...:ro`: giúp symlink `public/storage` (P4) hoạt động; `ro` nghĩa là Nginx chỉ đọc.
- `web.healthcheck`: gọi `/up` qua Nginx → PHP-FPM → Laravel. `wget` có sẵn trong `nginx:alpine` (đã kiểm tra).
- `db.profiles: ["local-db"]`: chỉ chạy với phương án MySQL Docker (D7-A).
- `db.command`: buffer pool 256 MB cho vừa máy 2 GB; `max-connections=60` là đủ vì PHP-FPM mặc định có 5 worker.
- `db` **không có `ports:`**, nên MySQL chỉ truy cập được qua network `backend` nội bộ.
- `mysqladmin ping` trả về thành công khi server sống (kể cả khi bị từ chối đăng nhập), nên không cần đưa mật khẩu vào healthcheck.

`docker/production/.env.production.example`:
```dotenv
# Copy thành /opt/learnova/.env.production (chmod 600). KHÔNG commit file thật.
APP_NAME=Learnova
APP_ENV=production
# Tạo: docker run --rm <ECR_REGISTRY>/learnova-app:<SHA> php artisan key:generate --show
# KHÔNG đổi APP_KEY sau khi có dữ liệu (cột payout_account dùng cast "encrypted").
APP_KEY=
APP_DEBUG=false
# Giai đoạn chưa có domain: http://<EC2_PUBLIC_IP> ; khi có HTTPS: https://<DOMAIN>
APP_URL=http://<EC2_PUBLIC_IP>
APP_LOCALE=en
APP_FALLBACK_LOCALE=en

LOG_CHANNEL=stderr
LOG_LEVEL=warning

DB_CONNECTION=mysql
# MySQL Docker: db | RDS: <RDS_ENDPOINT>
DB_HOST=db
DB_PORT=3306
DB_DATABASE=learnova
DB_USERNAME=learnova_app
DB_PASSWORD=<STRONG_DB_PASSWORD>

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
# Đổi thành true khi đã có HTTPS (Bước 64)
SESSION_SECURE_COOKIE=false
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
BROADCAST_CONNECTION=log
MAIL_MAILER=log

# AWS: dùng IAM Instance Profile của EC2. KHÔNG đặt AWS_PROFILE / AWS_ACCESS_KEY_ID / AWS_SECRET_ACCESS_KEY.
AWS_DEFAULT_REGION=<AWS_REGION>
AWS_BUCKET=<PROD_THUMBNAIL_BUCKET>
AWS_LESSON_ASSETS_BUCKET=<PROD_LESSON_BUCKET>
AWS_USE_PATH_STYLE_ENDPOINT=false

# Sao chép giá trị đã kiểm chứng từ .env dev sau khi xác nhận ý nghĩa với nhóm
COURSE_BASIC_ENABLED=<true|false>
COURSE_THUMBNAIL_DISK=course_thumbnails_s3
COURSE_THUMBNAIL_DELIVERY=stream
COURSE_THUMBNAIL_URL_TTL_SECONDS=
LESSON_ASSET_DISK=lesson_assets_s3
LESSON_VIDEO_MAX_KB=512000
LESSON_DOCUMENT_MAX_KB=20480
LESSON_VIDEO_URL_TTL_SECONDS=900
LESSON_DOCUMENT_URL_TTL_SECONDS=300
LESSON_PROGRESS_HEARTBEAT_SECONDS=15

# VNPay SANDBOX (VnpayGateway hiện hardcode endpoint sandbox — blocker B7)
VNPAY_TMN_CODE=<VNPAY_SANDBOX_TMN_CODE>
VNPAY_HASH_SECRET=<VNPAY_SANDBOX_HASH_SECRET>
VNPAY_CALLBACK_BASE_URL=http://<EC2_PUBLIC_IP>
PAYOUT_SANDBOX_SOURCE_ACCOUNTS=demo-bank-source
PAYOUT_PRODUCTION_SOURCE_ACCOUNTS=
```

`docker/production/.env.db.example`:
```dotenv
# Copy thành /opt/learnova/.env.db (chmod 600). Chỉ dùng cho phương án MySQL Docker.
MYSQL_DATABASE=learnova
MYSQL_USER=learnova_app
MYSQL_PASSWORD=<STRONG_DB_PASSWORD>
MYSQL_ROOT_PASSWORD=<ANOTHER_STRONG_ROOT_PASSWORD>
```
Image `mysql:8.4` tự tạo database `MYSQL_DATABASE` và user `MYSQL_USER`, rồi cấp `ALL PRIVILEGES` **chỉ trên database đó**, ở lần khởi tạo volume đầu tiên. `MYSQL_PASSWORD` phải **trùng** `DB_PASSWORD` trong `.env.production`.

`docker/production/release.env.example`:
```dotenv
# Copy thành /opt/learnova/release.env (chmod 600). Không chứa mật khẩu.
# Dùng cho: docker compose --env-file (interpolation) và deploy.sh/backup-db.sh (bash source).
ECR_REGISTRY=<AWS_ACCOUNT_ID>.dkr.ecr.<AWS_REGION>.amazonaws.com
AWS_REGION=<AWS_REGION>
# deploy.sh tự cập nhật dòng này
IMAGE_TAG=
# MySQL Docker: local-db | RDS: để trống
COMPOSE_PROFILES=local-db
HEALTH_URL=http://127.0.0.1/up
# Tùy chọn (Bước 69)
BACKUP_BUCKET=
```

`.gitignore`: thêm vào cuối file:
```gitignore
/docker/production/.env.db
/docker/production/release.env
```
(`.env.production` đã được `.gitignore` chặn sẵn ở mọi thư mục.)

**(9)(10) Kiểm tra cú pháp compose:**
```bash
cd docker/production
cp .env.production.example .env.production
cp .env.db.example .env.db
cp release.env.example release.env
sed -i 's/^IMAGE_TAG=.*/IMAGE_TAG=0000000000000000000000000000000000000000/' release.env
docker compose -f docker-compose.prod.yml --env-file release.env config --quiet && echo "compose OK"
docker compose -f docker-compose.prod.yml --env-file release.env config --services
rm .env.production .env.db release.env
cd -
git status --short docker/production
```
- `config --quiet` kiểm tra cú pháp và interpolation mà không in ra.
- `config --services` liệt kê service đang được bật (có `db` vì `COMPOSE_PROFILES=local-db`).
- `git status` chỉ được thấy 4 file `*.example` và compose. Không được thấy `.env.production`, `.env.db` hay `release.env`.

```bash
git add .gitignore docker/production
git commit -m "build(production): add production compose stack and environment templates"
```

**(13) UI:** Không có.

**(14) Kết quả:** `compose OK`; liệt kê `app`, `web`, `db`.

**(15) Kiểm tra:** `git check-ignore -v docker/production/.env.production docker/production/.env.db docker/production/release.env` in ra cả 3 file (nghĩa là đã bị ignore).

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `IMAGE_TAG is required` | Biến rỗng | Đúng như thiết kế; đặt tag |
| `depends_on ... required: additional property not allowed` | Docker Compose < 2.20 | Cập nhật Docker (EC2 sẽ cài bản mới ở Bước 42) |
| `env file .env.db not found` | Thiếu file khi bật profile `local-db` | Tạo `.env.db` hoặc bỏ profile |

**(18) Bảo mật:** Chỉ commit file `.example`; giá trị thật chỉ nằm trên server. `APP_KEY` **không được đổi** sau khi có dữ liệu (cột `payout_account` mã hóa bằng key này). Nếu bắt buộc phải xoay, dùng `APP_PREVIOUS_KEYS`.

**(19) Rollback:** `git revert`.

**(20) Checklist:**
- [ ] 4 file mẫu + compose đã tạo
- [ ] `.gitignore` chặn 3 file thật
- [ ] `docker compose config` OK

**(21) Câu hỏi:** Vì sao `SESSION_DRIVER=database` tốt hơn `file` cho Learnova trên container?
<details><summary>Đáp án</summary>Với driver <code>file</code>, nếu thư mục session không nằm trên volume thì mỗi lần redeploy (tạo container mới) mọi người dùng đều bị đăng xuất. Driver <code>database</code> lưu session trong MySQL (bảng <code>sessions</code> đã có migration), không phụ thuộc container, và sẵn sàng khi sau này chạy nhiều container.</details>

<a id="scheduler-production"></a>
#### Bổ sung bắt buộc cho Bước 28 — Laravel Scheduler cho `orders:expire` (PROPOSED, chưa triển khai)

**Vì sao cần:** Sau khi đồng bộ `origin/AdminDashboard` (`5503997`, merge `95682fc`), `routes/console.php` có lệnh `orders:expire` chạy **mỗi phút**: chuyển đơn `pending` đã quá `expires_at` sang `expired`. Laravel **không tự chạy** lịch này; phải có một tiến trình gọi scheduler. Stack hiện tại chỉ có `app`, `web`, `db` và `deploy.sh` chỉ khởi động lại `app web`, nên trên production **đơn quá hạn sẽ không bao giờ hết hạn**: học viên có thể bị kẹt ở thông báo "khóa học này đã có giao dịch ở đơn khác".

**Bằng chứng (14/12/2026):**
```bash
docker compose exec -T app php artisan schedule:list
#   0 * * * *  php artisan inspire ........ Next Due: ...
#   * * * * *  php artisan orders:expire .. Next Due: ...
```
`withoutOverlapping()` dùng cache lock; với `CACHE_STORE=database`, bảng `cache_locks` đã có trong migration `2026_10_31_161404_create_cache_table.php`.

**Thiết kế đề xuất (KISS, không thêm cron trên host):** thêm service `scheduler` dùng **cùng image** với `app`, chạy `php artisan schedule:work` ở foreground (lệnh này tự gọi `schedule:run` mỗi phút).

```yaml
# docker/production/docker-compose.prod.yml — thêm dưới services:
  scheduler:
    image: ${ECR_REGISTRY:?ECR_REGISTRY is required}/learnova-app:${IMAGE_TAG:?IMAGE_TAG is required}
    command: ["php", "artisan", "schedule:work"]
    user: www-data
    restart: unless-stopped
    env_file:
      - .env.production
    volumes:
      - storage:/var/www/storage
    networks:
      - backend
    depends_on:
      db:
        condition: service_healthy
        required: false
    mem_limit: 256m
    logging: *default-logging
```
Giải thích: cùng image ⇒ cùng code/config với `app` (không bao giờ lệch phiên bản); `networks: backend` để thấy được MySQL (thiếu dòng này scheduler không kết nối được DB); không mở cổng; `user: www-data` để file trong `storage` có đúng chủ sở hữu; `restart: unless-stopped` để tự chạy lại sau reboot. Các trường `env_file`, `volumes`, `networks`, `depends_on`, anchor `*default-logging` đã đối chiếu với service `app` trong `docker/production/docker-compose.prod.yml` (14/12/2026).

**Phải sửa kèm trong `docker/production/deploy.sh`:** mọi chỗ `pull app web` / `up -d app web` (cả nhánh deploy và nhánh rollback) đổi thành `pull app web scheduler` / `up -d app web scheduler`, để scheduler luôn chạy **cùng** `IMAGE_TAG` với `app`. Nếu quên, scheduler sẽ chạy code cũ sau mỗi lần deploy.

**Kiểm chứng sau khi triển khai:**
```bash
docker compose ... ps scheduler                      # State = running
docker compose ... logs --since=3m scheduler         # thấy "Running [...] orders:expire" mỗi phút
docker compose ... exec -T app php artisan schedule:list
```

**Trạng thái:** PROPOSED — chưa sửa `docker-compose.prod.yml` / `deploy.sh`. Cần bạn phê duyệt (D24) và một PR riêng có diễn tập lại Bước 30.

---

### Bước 29 — Viết script deploy và backup chạy trên server

**(2) Mục tiêu:** Đóng gói toàn bộ quy trình deploy thành **một lệnh** có validate, lock, backup, migrate, health check và tự rollback.

**(3) Kiến thức nền:**
- `set -euo pipefail`: dừng khi có lỗi (`-e`), khi dùng biến chưa khai báo (`-u`), và khi bất kỳ lệnh nào trong pipe lỗi (`pipefail`).
- `flock`: khóa file, đảm bảo không có 2 lần deploy chạy cùng lúc.
- Thứ tự an toàn: **pull → backup → migrate (bằng image mới) → đổi container → optimize → health check → (rollback)**.
- **Expand–contract migration**: migration phải tương thích với *cả* code cũ lẫn code mới (chỉ thêm cột/bảng; xóa cột ở release sau). Nhờ vậy rollback image vẫn chạy được trên schema mới.

**(4) Tại sao:** Deploy thủ công nhiều bước rất dễ quên bước. CD (Phase 12) chỉ cần gọi script này.

**(5) Vị trí:** Bước "Deploy" của CD.

**(6) Điều kiện:** Bước 28.

**(7) Công cụ:** bash, `shellcheck` (`sudo pacman -S --needed shellcheck`).

**(11) File:**
- `docker/production/deploy.sh`
- `docker/production/backup-db.sh`

**(12) Nội dung:**

`docker/production/deploy.sh`:
```bash
#!/usr/bin/env bash
# Learnova production deploy.
# Usage: sudo /opt/learnova/deploy.sh <40-char git commit SHA>
# Runs on the EC2 host only (manually or via the Learnova-Deploy SSM document).
set -euo pipefail

APP_DIR=/opt/learnova
RELEASE_ENV="$APP_DIR/release.env"
COMPOSE=(docker compose --project-name learnova --project-directory "$APP_DIR"
         --env-file "$RELEASE_ENV" --file "$APP_DIR/docker-compose.prod.yml")
if [[ -f "$APP_DIR/docker-compose.https.yml" ]]; then
    COMPOSE+=(--file "$APP_DIR/docker-compose.https.yml")
fi

new_tag="${1:?Usage: deploy.sh <image-tag>}"
if [[ ! "$new_tag" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Image tag must be a 40-character commit SHA." >&2
    exit 2
fi

exec 9>"$APP_DIR/deploy.lock"
if ! flock -n 9; then
    echo "Another deployment is already running." >&2
    exit 3
fi

# shellcheck source=/dev/null
source "$RELEASE_ENV"
export COMPOSE_PROFILES="${COMPOSE_PROFILES:-}"
previous_tag="${IMAGE_TAG:-}"
health_url="${HEALTH_URL:-http://127.0.0.1/up}"

log() { echo "$(date -u +%FT%TZ) $*" | tee -a "$APP_DIR/releases.log"; }
set_tag() { sed -i "s/^IMAGE_TAG=.*/IMAGE_TAG=$1/" "$RELEASE_ENV"; }
healthy() {
    for _ in $(seq 1 30); do
        if curl --silent --fail --max-time 5 --output /dev/null "$health_url"; then
            return 0
        fi
        sleep 4
    done
    return 1
}

log "START $new_tag (current: ${previous_tag:-none})"

aws ecr get-login-password --region "$AWS_REGION" \
    | docker login --username AWS --password-stdin "$ECR_REGISTRY"

export IMAGE_TAG="$new_tag"
"${COMPOSE[@]}" pull app web

if [[ "$COMPOSE_PROFILES" == *local-db* ]]; then
    "${COMPOSE[@]}" up -d --wait db
fi

"${COMPOSE[@]}" run --rm --no-deps app bash -c \
    'mkdir -p storage/framework/{cache/data,sessions,views} storage/logs storage/app/public storage/app/private \
     && chown -R www-data:www-data storage'

if [[ -n "$previous_tag" && -x "$APP_DIR/backup-db.sh" ]]; then
    "$APP_DIR/backup-db.sh" "pre-${new_tag:0:12}"
fi

if ! "${COMPOSE[@]}" run --rm --no-deps app php artisan migrate --force --no-interaction; then
    log "FAILED migrate $new_tag — running containers untouched (${previous_tag:-none})"
    exit 1
fi

set_tag "$new_tag"
"${COMPOSE[@]}" up -d app web
"${COMPOSE[@]}" exec -T -u www-data app php artisan optimize || log "WARN optimize failed for $new_tag"

if healthy; then
    log "OK $new_tag (previous: ${previous_tag:-none})"
    docker image prune --all --force --filter "until=168h" > /dev/null || true
    exit 0
fi

log "UNHEALTHY $new_tag"
if [[ -n "$previous_tag" ]]; then
    set_tag "$previous_tag"
    export IMAGE_TAG="$previous_tag"
    "${COMPOSE[@]}" up -d app web
    "${COMPOSE[@]}" exec -T -u www-data app php artisan optimize || true
    if healthy; then
        log "ROLLED BACK to $previous_tag"
    else
        log "ROLLBACK UNHEALTHY — manual intervention required"
    fi
fi
exit 1
```

Giải thích từng khối:
- `COMPOSE=(...)`: **mảng bash** giữ đúng các tham số, kể cả khi đường dẫn có dấu cách. `--project-directory` giúp đường dẫn tương đối trong compose (`.env.production`) được tính từ `/opt/learnova`, dù bạn chạy script ở thư mục nào. Nếu có file `docker-compose.https.yml` (Phase 13), script tự ghép thêm file đó (`COMPOSE+=`), nhờ vậy cổng 443 và chứng chỉ không bị mất sau mỗi lần deploy.
- Regex `^[0-9a-f]{40}$`: chỉ chấp nhận SHA đầy đủ, chặn injection và tag `latest`.
- `exec 9>... ; flock -n 9`: mở file descriptor 9 rồi giữ khóa; `-n` báo lỗi ngay nếu đang có deploy khác.
- `source "$RELEASE_ENV"`: nạp `ECR_REGISTRY`, `AWS_REGION`, `IMAGE_TAG` (tag hiện tại, dùng làm điểm rollback).
- `aws ecr get-login-password | docker login --password-stdin`: lấy token ECR (có hạn 12 giờ) bằng **Instance Profile**. Mật khẩu đi qua stdin nên không lộ trong danh sách tiến trình.
- `export IMAGE_TAG="$new_tag"`: biến môi trường của shell **ưu tiên hơn** `--env-file`, nên `pull`/`run` dùng image mới trong khi `release.env` vẫn còn tag cũ.
- `up -d --wait db`: chờ MySQL healthy trước khi migrate.
- `run --rm --no-deps app bash -c 'mkdir ...'`: tạo khung thư mục `storage` trên volume (an toàn khi chạy lại nhiều lần) và trả quyền cho `www-data`.
- `backup-db.sh` chỉ chạy khi đã có bản trước (`previous_tag`). Lần deploy đầu chưa có dữ liệu nên bỏ qua.
- `run --rm --no-deps app php artisan migrate --force`: migrate **bằng image mới**, **trước khi** đổi container. Nếu lỗi thì container cũ vẫn chạy nguyên vẹn. `--force` là bắt buộc khi `APP_ENV=production`.
- `set_tag` → `up -d app web`: Compose chỉ tạo lại container có image thay đổi.
- `exec -T -u www-data app php artisan optimize`: cache config, route, view, event (và Filament). Chạy với user `www-data` để file cache có đúng chủ sở hữu. `|| log "WARN ..."`: nếu lệnh lỗi, script **không** thoát ngay (vì `set -e`), mà vẫn đi tiếp tới health check, để health check quyết định có rollback hay không.
- `healthy`: thử `/up` tối đa 30 × 4 giây (2 phút).
- `docker image prune --all --filter until=168h`: xóa image **không dùng** và cũ hơn 7 ngày để giữ dung lượng ổ đĩa. Image cũ hơn vẫn pull lại được từ ECR.
- Nhánh rollback: trả `IMAGE_TAG` về bản trước, `up -d`, kiểm tra lại, rồi exit 1 để CD biết lần deploy đã **thất bại** (dù đã rollback thành công).

`docker/production/backup-db.sh`:
```bash
#!/usr/bin/env bash
# Learnova MySQL (Docker) logical backup.
# Usage: sudo /opt/learnova/backup-db.sh [label]
set -euo pipefail

APP_DIR=/opt/learnova
COMPOSE=(docker compose --project-name learnova --project-directory "$APP_DIR"
         --file "$APP_DIR/docker-compose.prod.yml" --env-file "$APP_DIR/release.env")

# shellcheck source=/dev/null
source "$APP_DIR/release.env"
export COMPOSE_PROFILES="${COMPOSE_PROFILES:-}"

if [[ "$COMPOSE_PROFILES" != *local-db* ]]; then
    echo "Database is not the Docker MySQL service; rely on RDS automated backups/snapshots." >&2
    exit 0
fi

label="${1:-manual}"
backup_dir="$APP_DIR/backups"
file="$backup_dir/learnova-$(date -u +%Y%m%dT%H%M%SZ)-$label.sql.gz"
install -d -m 700 "$backup_dir"
trap 'rm -f "$file"' ERR

"${COMPOSE[@]}" exec -T db sh -c \
    'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction --quick --triggers --no-tablespaces -u"$MYSQL_USER" "$MYSQL_DATABASE"' \
    | gzip -9 > "$file"
gzip -t "$file"
trap - ERR
echo "Backup written: $file ($(du -h "$file" | cut -f1))"

if [[ -n "${BACKUP_BUCKET:-}" ]]; then
    aws s3 cp "$file" "s3://$BACKUP_BUCKET/mysql/$(basename "$file")" --only-show-errors
fi

find "$backup_dir" -name 'learnova-*.sql.gz' -mtime +7 -delete
```
- `--single-transaction`: snapshot nhất quán cho InnoDB mà **không khóa bảng**, nên website vẫn chạy trong lúc backup.
- `--quick`: đọc từng dòng để tiết kiệm RAM.
- `--no-tablespaces`: user ứng dụng không có quyền `PROCESS`; thiếu cờ này `mysqldump` 8.x sẽ báo lỗi.
- `MYSQL_PWD=...` (trong container): không đưa mật khẩu lên dòng lệnh. Biến được đọc từ `.env.db` **bên trong container**.
- `trap 'rm -f "$file"' ERR`: xóa file dở dang nếu backup lỗi, tránh để lại file backup "giả".
- `gzip -t`: kiểm tra file nén hợp lệ.
- Giữ 7 ngày trên đĩa; bản trên S3 dùng lifecycle riêng (Bước 69).

**(9)(10) Thao tác:**
```bash
chmod +x docker/production/deploy.sh docker/production/backup-db.sh
shellcheck docker/production/deploy.sh docker/production/backup-db.sh
git add docker/production/deploy.sh docker/production/backup-db.sh
git commit -m "build(production): add deploy script with migrate, health check and automatic rollback"
```
`shellcheck` phân tích tĩnh để bắt lỗi bash phổ biến (thiếu nháy, biến không dùng, ...). `chmod +x` được Git ghi nhận (mode `100755`).

**(13) UI:** Không có.

**(14) Kết quả:** `shellcheck` không có lỗi (cảnh báo `SC1090/SC1091` đã được chú thích bằng `# shellcheck source=/dev/null`).

**(15) Kiểm tra:** `git ls-files -s docker/production/deploy.sh` hiện mode `100755`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `mysqldump: Error: 'Access denied; you need the PROCESS privilege'` | Thiếu `--no-tablespaces` | Đã có trong script |
| `flock: command not found` | Thiếu `util-linux` | Có sẵn trên Ubuntu |
| `$'\r': command not found` | File bị đổi sang line ending CRLF (Windows) | `sed -i 's/\r$//' deploy.sh`; `.editorconfig` của repo dùng LF |

**(18) Bảo mật:** Script không chứa secret. Chạy với `sudo` vì cần Docker. Chỉ SSM document `Learnova-Deploy` (Bước 56) được phép gọi nó từ xa, và chỉ với tham số là SHA.

**(19) Rollback:** Chính script đã có cơ chế rollback. Rollback thủ công: Bước 71.

**(20) Checklist:**
- [ ] 2 script đã tạo, `chmod +x`
- [ ] `shellcheck` sạch
- [ ] Hiểu thứ tự pull → backup → migrate → switch → optimize → health → rollback

**(21) Câu hỏi:** Vì sao migrate **trước** khi đổi container, và rollback image có làm rollback database không?
<details><summary>Đáp án</summary>Migrate trước: nếu migration lỗi thì phiên bản cũ vẫn phục vụ người dùng, không có thời điểm nào "code mới chạy trên schema cũ". Rollback image <strong>không</strong> rollback database: schema vẫn ở trạng thái mới. Vì vậy migration phải theo kiểu expand–contract (chỉ thêm, không xóa hay đổi tên trong cùng release) để code cũ vẫn chạy được. Muốn khôi phục dữ liệu thì phải restore từ backup (Bước 72).</details>

---

### Bước 30 — Diễn tập stack production trên máy cá nhân (không tốn chi phí AWS)

**(2) Mục tiêu:** Chạy thử compose production với image local, trước khi tạo bất kỳ tài nguyên AWS nào.

**(3) Kiến thức nền:** Diễn tập (rehearsal) giúp phát hiện lỗi cấu hình (`APP_KEY`, quyền `storage`, session database) khi chi phí sửa lỗi còn bằng 0.

**(4) Tại sao:** Lỗi phát hiện trên EC2 vừa tốn tiền vừa khó debug hơn.

**(5) Vị trí:** Kiểm tra release image trước khi deploy.

**(6) Điều kiện:** Bước 27–29; image `learnova-app:ci`, `learnova-web:ci` vừa build từ commit hiện tại (Bước 27).

**(7) Công cụ:** Docker Compose.

**(8)(9)(10) Thao tác:**

1) Chuẩn bị thư mục diễn tập **ngoài repo**:
```bash
SHA=$(git rev-parse HEAD)
REH=~/learnova-rehearsal
mkdir -p "$REH"
cp docker/production/docker-compose.prod.yml "$REH/"
cp docker/production/.env.db.example "$REH/.env.db"
cp docker/production/.env.production.example "$REH/.env.production"
docker tag learnova-app:ci "local/learnova-app:$SHA"
docker tag learnova-web:ci "local/learnova-web:$SHA"
```
Tag `local/...` giả lập tên registry; Compose thấy image đã có sẵn trên máy nên không pull.

2) Tạo `release.env` và sửa các file env (chỉ dùng **giá trị diễn tập**):
```bash
cat > "$REH/release.env" <<EOF
ECR_REGISTRY=local
AWS_REGION=ap-southeast-1
IMAGE_TAG=$SHA
COMPOSE_PROFILES=local-db
HEALTH_URL=http://127.0.0.1:8081/up
WEB_HTTP_PORT=8081
EOF
APP_KEY=$(docker run --rm learnova-app:ci php artisan key:generate --show)
sed -i \
  -e "s|^APP_KEY=.*|APP_KEY=$APP_KEY|" \
  -e "s|^APP_URL=.*|APP_URL=http://localhost:8081|" \
  -e "s|^DB_PASSWORD=.*|DB_PASSWORD=rehearsal-app-pass|" \
  -e "s|^COURSE_BASIC_ENABLED=.*|COURSE_BASIC_ENABLED=true|" \
  -e "s|^COURSE_THUMBNAIL_DISK=.*|COURSE_THUMBNAIL_DISK=local|" \
  -e "s|^LESSON_ASSET_DISK=.*|LESSON_ASSET_DISK=local|" \
  "$REH/.env.production"
sed -i \
  -e "s|^MYSQL_PASSWORD=.*|MYSQL_PASSWORD=rehearsal-app-pass|" \
  -e "s|^MYSQL_ROOT_PASSWORD=.*|MYSQL_ROOT_PASSWORD=rehearsal-root-pass|" \
  "$REH/.env.db"
chmod 600 "$REH"/.env.production "$REH"/.env.db
```
- `key:generate --show` chỉ **in** ra key, không ghi file.
- `sed -i -e ...` thay giá trị theo từng dòng; dùng `|` làm dấu phân cách vì giá trị có thể chứa `/`.
- Diễn tập dùng disk `local` vì máy cá nhân **không** có Instance Profile.

3) Chạy theo đúng thứ tự mà `deploy.sh` sẽ làm:
```bash
cd "$REH"
C=(docker compose -p learnova-rehearsal -f docker-compose.prod.yml --env-file release.env)
"${C[@]}" up -d --wait db
"${C[@]}" run --rm --no-deps app bash -c 'mkdir -p storage/framework/{cache/data,sessions,views} storage/logs storage/app/public storage/app/private && chown -R www-data:www-data storage'
"${C[@]}" run --rm --no-deps app php artisan migrate --force --no-interaction
"${C[@]}" up -d app web
"${C[@]}" exec -T -u www-data app php artisan optimize
curl -fsS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8081/up
curl -fsS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8081/login
"${C[@]}" ps
"${C[@]}" logs --tail=50 app web
```
- `-p learnova-rehearsal`: tên project khác `learnova` để không đụng tới stack dev.
- `-w '%{http_code}'`: in mã HTTP; kỳ vọng `200` cho cả hai.

4) Kiểm tra seeder demo **không chạy được** với image production (đây là rào chắn tốt):
```bash
"${C[@]}" run --rm --no-deps app php artisan db:seed --class=LearnovaDemoSeeder --force || echo "Expected: demo seeder needs dev dependencies (Faker/factories)"
```
`LearnovaDemoSeeder` dùng factory và Faker, là dependency `require-dev` không có trong image release. Lệnh này *dự kiến* sẽ lỗi.

5) Dọn dẹp (**chỉ** stack diễn tập):
```bash
"${C[@]}" down -v
cd - && rm -rf "$REH"
docker image rm "local/learnova-app:$SHA" "local/learnova-web:$SHA"
```
`down -v` xóa cả volume của project **learnova-rehearsal**. Không bao giờ chạy lệnh này trên production.

**(11)(12) File:** Chỉ các file tạm trong `~/learnova-rehearsal` (ngoài repo).

**(13) UI:** Mở `http://localhost:8081/login` trên trình duyệt; mở DevTools (F12) → Console, không được có lỗi tải CSS/JS.

**(14) Kết quả:** `/up` 200; `/login` 200 với giao diện đầy đủ CSS; `ps` hiện `web` ở trạng thái `healthy`.

**(15) Kiểm tra:**
```bash
"${C[@]}" exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT COUNT(*) FROM sessions;"'
```
Sau khi mở trang `/login` trên trình duyệt, bảng `sessions` phải có ≥ 1 dòng, chứng tỏ session đã lưu trong DB.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `/up` trả 502 | `app` chưa sẵn sàng hoặc crash | `"${C[@]}" logs app` |
| 500 + log `No application encryption key` | `APP_KEY` rỗng | Kiểm tra bước sed |
| `The stream or file ... laravel.log could not be opened` | Quyền `storage` | Chạy lại lệnh `chown` |
| `bind: address already in use` (8081) | Cổng bận | Đổi `WEB_HTTP_PORT` |
| CSS 404 | Image `web` và `app` khác tag | Tag lại cả 2 từ cùng build |

**(18) Chi phí:** 0 đồng. Mật khẩu diễn tập **không bao giờ** được dùng lại cho production.

**(19) Rollback:** Bước 5 (dọn dẹp).

**(20) Checklist:**
- [ ] `/up` và `/login` 200
- [ ] Session lưu trong DB
- [ ] Demo seeder không chạy được trong image release
- [ ] Đã dọn stack diễn tập

**(21) Câu hỏi:** Diễn tập này chưa kiểm chứng được phần nào của production?
<details><summary>Đáp án</summary>S3 qua Instance Profile (IMDSv2), pull từ ECR, Security Group, HTTPS, và hiệu năng trên EC2 2 GB RAM. Các phần này được kiểm chứng ở Phase 8–13.</details>

---

<a id="phase-6"></a>
## PHASE 6 — AWS Account & Security Preparation

> ⚠️ Bắt đầu Phase này **chỉ khi** D5–D7 (Phụ lục I) đã được phê duyệt và đã có ngân sách (Q1–Q2).

### Bước 31 — Bảo mật tài khoản AWS và chọn Region

**(2) Mục tiêu:** Tài khoản có MFA; không dùng root cho công việc hằng ngày; chốt Region.

**(3) Kiến thức nền:**
- **Root user** có toàn quyền, kể cả đóng tài khoản. Chỉ dùng cho vài tác vụ đặc biệt (billing, khôi phục).
- **IAM Identity Center (SSO)** quản lý user và *permission set*, cấp **temporary credentials** khi đăng nhập. Máy bạn **đã dùng** cách này (`sso-session learnova-sso`, profile `learnova-admin`, `learnova-dev`, `learnova-thumbnail-dev`).
- **IAM User + Access Key** là khóa dài hạn, rủi ro cao nếu lộ. **Không dùng** cho Learnova.
- **IAM Role** là danh tính *được assume* tạm thời: dùng cho EC2 (Instance Profile) và GitHub Actions (OIDC).
- **Region**: mọi tài nguyên (EC2, ECR, S3) nên ở **cùng region** để tránh phí truyền dữ liệu giữa các region và giảm độ trễ. S3 hiện tại dùng `ap-southeast-1` (theo `.env.example`) → PROPOSED `<AWS_REGION>=ap-southeast-1` (D8).

**(4) Tại sao:** Tài khoản AWS bị chiếm có thể phát sinh hóa đơn rất lớn (ví dụ bị dùng để đào tiền ảo).

**(5) Vị trí:** Nền tảng bảo mật.

**(6) Điều kiện:** Có quyền root hoặc quyền admin của tài khoản.

**(7) Công cụ:** AWS Management Console.

**(8) Thao tác trên Console:**
1. Đăng nhập bằng root → góc phải → **Security credentials** → **Multi-factor authentication (MFA)** → **Assign MFA device** → chọn Authenticator app hoặc Passkey → làm theo hướng dẫn.
2. Ở cùng trang, mục **Access keys**: phải **không có** access key nào cho root. Nếu có thì xóa.
3. **IAM Identity Center** → **Users**: kiểm tra user của bạn → **Permission sets**: user admin dùng `AdministratorAccess` **chỉ cho người**, không cấp cho pipeline. User dev dùng quyền hẹp.
4. Bật MFA cho user Identity Center: IAM Identity Center → **Settings** → **Authentication** → **Multi-factor authentication** → *Every time they sign in*.
5. Góc phải Console → chọn Region **Asia Pacific (Singapore) ap-southeast-1** (hoặc region đã chốt ở D8).

**(9)(10) Câu lệnh kiểm tra:**
```bash
aws configure list-profiles
aws sso login --profile learnova-admin
aws sts get-caller-identity --profile learnova-admin
```
- `list-profiles` liệt kê profile trong `~/.aws/config`.
- `sso login` mở trình duyệt để xác thực, rồi lưu token vào `~/.aws/sso/cache`. Audit ghi nhận token cũ **đã hết hạn**, nên phải đăng nhập lại.
- `get-caller-identity` trả về `Account` (đây là `<AWS_ACCOUNT_ID>`) và `Arn` dạng `assumed-role/AWSReservedSSO_...`. Phải có chữ `assumed-role`, chứng tỏ bạn đang dùng credential tạm thời.

**(11)(12) File:** `~/.aws/config` (đã có, không sửa).

**(13) UI:** Như mục (8).

**(14) Kết quả:** Root có MFA; không có access key root; `get-caller-identity` thành công.

**(15) Kiểm tra:** IAM → **Dashboard** → *Security recommendations* đều xanh.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `Token has expired and refresh failed` | Phiên SSO hết hạn (đã gặp khi audit) | `aws sso login --profile <profile>` |
| `The SSO session associated with this profile has expired` | Như trên | Như trên |

**(18) Bảo mật:** Không chia sẻ màn hình hay ảnh chụp có số tài khoản kèm ARN chi tiết lên nơi công khai.

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] MFA cho root và cho user SSO
- [ ] Root không có access key
- [ ] `<AWS_ACCOUNT_ID>` và `<AWS_REGION>` đã ghi vào Phụ lục I (D8)

**(21) Câu hỏi:** Khác biệt cốt lõi giữa IAM User access key và credential từ SSO/Role là gì?
<details><summary>Đáp án</summary>Access key của IAM User dài hạn, chỉ hết hiệu lực khi bị xóa, nên một khi lộ là kẻ tấn công dùng được mãi. Credential từ SSO hoặc Role là tạm thời (thường 1–12 giờ), tự hết hạn và luôn gắn với một phiên xác thực có MFA.</details>

---

### Bước 32 — AWS CLI, Default Credential Provider Chain và kiểm tra quyền

**(2) Mục tiêu:** Hiểu Laravel (AWS SDK for PHP) lấy credential từ đâu ở từng môi trường.

**(3) Kiến thức nền — Default Credential Provider Chain** (SDK thử lần lượt theo thứ tự):
1. Biến môi trường `AWS_ACCESS_KEY_ID`/`AWS_SECRET_ACCESS_KEY`. **Learnova không dùng.**
2. Shared config/credentials (`~/.aws/config`, `AWS_PROFILE`, SSO). Đây là cách **dev local** qua `docker-compose.override.yml`.
3. Web identity token (`AWS_WEB_IDENTITY_TOKEN_FILE`). Đây là cách của OIDC/EKS.
4. ECS container credentials.
5. **EC2 Instance Metadata Service (IMDSv2)**. Đây là cách của **production trên EC2**.

`config/filesystems.php` của các disk `course_thumbnails_s3` và `lesson_assets_s3` **không có `key`/`secret`** và có `use_aws_shared_config_files => true`. Vì vậy **cùng một code** chạy đúng ở cả dev (SSO) và production (Instance Profile).

**(4) Tại sao:** Lỗi credential S3 là lỗi hay gặp nhất khi đưa Laravel lên AWS.

**(5) Vị trí:** Kết nối Runtime ↔ AWS.

**(6) Điều kiện:** Bước 31.

**(7) Công cụ:** AWS CLI v2 (đã có: 2.42.4).

**(8)(9)(10) Thao tác:**
```bash
aws configure get region --profile learnova-admin
aws configure get sso_role_name --profile learnova-dev
aws iam list-roles --profile learnova-admin --query 'Roles[?contains(RoleName, `learnova`)].RoleName' --output table
aws s3api list-buckets --profile learnova-admin --query 'Buckets[].Name' --output table
```
- `--query` dùng cú pháp **JMESPath** để lọc kết quả; `--output table` in dạng bảng.
- `contains(RoleName, \`learnova\`)`: dấu backtick là chuỗi literal trong JMESPath.

**(11)(12) File:** Không có.

**(13) UI:** IAM → Roles; S3 → Buckets.

**(14) Kết quả:** Thấy danh sách bucket dev hiện tại (thumbnail và lesson assets).

**(15) Kiểm tra:** Ghi tên bucket dev vào ghi chú (không cần đưa vào Git).

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `AccessDenied` với `learnova-dev` | Permission set hẹp | Dùng `learnova-admin` cho các thao tác quản trị |

**(18) Bảo mật:** Dùng profile quyền hẹp nhất có thể; chỉ dùng `learnova-admin` khi tạo tài nguyên.

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] Giải thích được 5 bậc của Credential Chain
- [ ] Liệt kê được bucket hiện có

**(21) Câu hỏi:** Trên EC2, nếu `.env.production` lỡ có `AWS_PROFILE=learnova-dev` thì chuyện gì xảy ra?
<details><summary>Đáp án</summary>SDK sẽ cố đọc profile này từ <code>~/.aws/config</code> trong container (không tồn tại hoặc không có token SSO), nên báo lỗi credential, thay vì rơi xuống bậc IMDS. Vì vậy production phải <strong>không đặt</strong> <code>AWS_PROFILE</code>.</details>

---

### Bước 33 — AWS Budget và Billing Alerts

**(2) Mục tiêu:** Nhận email cảnh báo **trước khi** vượt ngân sách.

**(3) Kiến thức nền:**
- **AWS Budgets**: đặt ngưỡng chi phí (thực tế hoặc dự báo), gửi email khi vượt.
- **Cost Explorer**: biểu đồ chi phí theo dịch vụ, theo ngày.
- **Free Tier usage alerts**: cảnh báo khi sắp hết hạn mức miễn phí.
- Budget **không tự tắt** tài nguyên. Nó chỉ cảnh báo, trừ khi bạn cấu hình Budget Actions.

**(4) Tại sao:** Đây là quy tắc quản lý chi phí số 1 của dự án.

**(5) Vị trí:** Quản trị chi phí, trước khi tạo tài nguyên tính phí.

**(6) Điều kiện:** Có `<MONTHLY_BUDGET_USD>`.

**(7) Công cụ:** Billing Console hoặc AWS CLI.

**(8) Thao tác trên Console:**
1. **Billing and Cost Management** → **Budgets** → **Create budget** → **Use a template** → **Monthly cost budget**.
2. Budget name: `learnova-monthly`; Budgeted amount: `<MONTHLY_BUDGET_USD>`; Email recipients: email của bạn.
3. Mặc định template gửi cảnh báo ở mức 85% thực tế và 100% dự báo. Thêm ngưỡng **50%** thực tế.
4. **Billing preferences** → bật **Free Tier usage alerts** và **CloudWatch billing alerts**.
5. **Cost Explorer** → **Enable** (lần đầu cần khoảng 24 giờ để có dữ liệu).

**(9)(10) Câu lệnh thay thế (tùy chọn):**
```bash
aws budgets create-budget --profile learnova-admin \
  --account-id <AWS_ACCOUNT_ID> \
  --budget '{"BudgetName":"learnova-monthly","BudgetLimit":{"Amount":"<MONTHLY_BUDGET_USD>","Unit":"USD"},"TimeUnit":"MONTHLY","BudgetType":"COST"}' \
  --notifications-with-subscribers '[{"Notification":{"NotificationType":"ACTUAL","ComparisonOperator":"GREATER_THAN","Threshold":50,"ThresholdType":"PERCENTAGE"},"Subscribers":[{"SubscriptionType":"EMAIL","Address":"<YOUR_EMAIL>"}]},{"Notification":{"NotificationType":"FORECASTED","ComparisonOperator":"GREATER_THAN","Threshold":100,"ThresholdType":"PERCENTAGE"},"Subscribers":[{"SubscriptionType":"EMAIL","Address":"<YOUR_EMAIL>"}]}]'
```
- `--budget`: JSON định nghĩa ngân sách tháng theo USD.
- `--notifications-with-subscribers`: hai cảnh báo, một khi chi phí **thực tế** vượt 50%, một khi chi phí **dự báo** vượt 100%.

**(11)(12) File:** Không có.

**(13) UI:** Như mục (8).

**(14) Kết quả:** Budget `learnova-monthly` xuất hiện; có email xác nhận.

**(15) Kiểm tra:** `aws budgets describe-budgets --account-id <AWS_ACCOUNT_ID> --profile learnova-admin --query 'Budgets[].BudgetName'`.

**(16)(17) Lỗi:** `AccessDeniedException` → permission set thiếu quyền Billing; dùng tài khoản có quyền billing (root bật "IAM access to billing").

**(18) Chi phí:** Theo trang giá AWS Budgets, budget cơ bản **không tính phí** (chỉ Budget Actions hoặc báo cáo nâng cao mới có thể tính phí). Kiểm tra lại trên trang giá chính thức.

**(19) Rollback:** `aws budgets delete-budget ...` hoặc xóa trên Console.

**(20) Checklist:**
- [ ] Budget tháng đã tạo
- [ ] Free Tier alerts bật
- [ ] Cost Explorer bật

**(21) Câu hỏi:** Budget có ngăn được việc bị tính tiền vượt ngân sách không?
<details><summary>Đáp án</summary>Không. Budget chỉ gửi cảnh báo. Bạn phải tự dừng hoặc xóa tài nguyên (hoặc cấu hình Budget Actions). Đó là lý do mỗi tài nguyên trong tài liệu này đều có mục "cách dừng/xóa".</details>

---

### Bước 34 — Rà soát S3 hiện tại (read-only)

**(2) Mục tiêu:** Kiểm chứng bucket dev đang private, có mã hóa, không có bucket policy công khai.

**(3) Kiến thức nền:**
- **Block Public Access (BPA)**: 4 công tắc chặn ACL và policy công khai. Cả 4 phải là `true`.
- **Object Ownership: Bucket owner enforced** tắt ACL. Lưu ý: code đặt `'ACL' => 'bucket-owner-full-control'` trong `options`; chế độ *Bucket owner enforced* vẫn **chấp nhận** ACL này.
- **Default encryption SSE-S3** được AWS bật mặc định cho bucket mới.

**(4) Tại sao:** Production sẽ sao chép cấu hình từ bucket dev; phải chắc rằng cấu hình gốc đúng.

**(5) Vị trí:** Storage.

**(6) Điều kiện:** Bước 32 (có tên bucket).

**(7) Công cụ:** AWS CLI.

**(8)(9)(10) Thao tác** (thay `<DEV_BUCKET>` lần lượt bằng từng bucket dev):
```bash
B=<DEV_BUCKET>
P=learnova-admin
aws s3api get-public-access-block   --bucket "$B" --profile $P
aws s3api get-bucket-ownership-controls --bucket "$B" --profile $P
aws s3api get-bucket-encryption     --bucket "$B" --profile $P
aws s3api get-bucket-policy-status  --bucket "$B" --profile $P
aws s3api get-bucket-cors           --bucket "$B" --profile $P
aws s3api get-bucket-versioning     --bucket "$B" --profile $P
aws s3 ls "s3://$B" --recursive --summarize --profile $P | tail -2
```
- `get-bucket-policy-status` → `IsPublic: false`. Nếu báo `NoSuchBucketPolicy` nghĩa là không có policy, đó là tốt.
- `get-bucket-cors` → `NoSuchCORSConfiguration` là bình thường (xem Bước 50).
- `ls --summarize | tail -2` in tổng số object và dung lượng, dùng để ước tính chi phí.

**(11)(12) File:** Không có.

**(13) UI:** S3 → bucket → tab **Permissions**.

**(14) Kết quả:** BPA cả 4 `true`; `IsPublic: false`; có SSE.

**(15) Kiểm tra:** Ghi kết quả vào Phụ lục G (mục S3).

**(16)(17) Lỗi:** `AccessDenied` → dùng profile có quyền `s3:GetBucket*`.

**(18) Bảo mật:** Bước này **chỉ đọc**; không chạy bất kỳ lệnh `put-*` nào trên bucket dev.

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] Bucket dev private (BPA 4/4)
- [ ] Biết dung lượng hiện tại

**(21) Câu hỏi:** Nếu BPA bật nhưng bucket policy có `"Principal": "*"` thì sao?
<details><summary>Đáp án</summary>Khi BPA (<code>BlockPublicPolicy</code>, <code>RestrictPublicBuckets</code>) bật, AWS từ chối lưu hoặc vô hiệu hóa policy công khai đó. BPA là lớp bảo vệ cuối cùng.</details>

---

### Bước 35 — Tạo GitHub OIDC Identity Provider trong AWS IAM

**(2) Mục tiêu:** Cho phép GitHub Actions lấy credential AWS **tạm thời** mà không cần lưu access key.

**(3) Kiến thức nền — luồng OIDC:**
```mermaid
sequenceDiagram
  participant Job as GitHub Actions job
  participant GH as GitHub OIDC issuer<br/>token.actions.githubusercontent.com
  participant STS as AWS STS
  participant IAM as IAM Role (trust policy)
  Job->>GH: Xin ID token (cần permissions: id-token: write)
  GH-->>Job: JWT (sub = repo:OWNER/REPO:ref:refs/heads/main hoặc :environment:production)
  Job->>STS: AssumeRoleWithWebIdentity(RoleArn, JWT)
  STS->>IAM: Kiểm tra issuer, aud = sts.amazonaws.com, sub khớp điều kiện
  IAM-->>STS: Cho phép
  STS-->>Job: AccessKeyId/SecretAccessKey/SessionToken (≈1 giờ)
```
- **JWT `sub` (subject)** mô tả *ai* đang xin quyền: repo nào, nhánh nào, environment nào. Trust policy dựa vào `sub` để chỉ cho phép đúng repo và nhánh.
- **`aud` (audience)** = `sts.amazonaws.com`.
- **Thumbprint**: theo tài liệu AWS hiện hành, IAM tự xác thực chứng chỉ của GitHub OIDC; Console tự xử lý khi tạo provider.

**(4) Tại sao:** Không còn secret AWS dài hạn trong GitHub. Nếu repo bị lộ, cũng không có key nào để đánh cắp.

**(5) Vị trí:** Cầu nối GitHub Actions ↔ AWS (dùng ở Bước 38 và 56).

**(6) Điều kiện:** Bước 31.

**(7) Công cụ:** IAM Console hoặc AWS CLI.

**(8) Thao tác trên Console:** IAM → **Identity providers** → **Add provider** → **OpenID Connect**:
- Provider URL: `https://token.actions.githubusercontent.com`
- Audience: `sts.amazonaws.com`
- → **Add provider**.

**(9)(10) Câu lệnh thay thế:**
```bash
aws iam create-open-id-connect-provider --profile learnova-admin \
  --url https://token.actions.githubusercontent.com \
  --client-id-list sts.amazonaws.com
aws iam list-open-id-connect-providers --profile learnova-admin
```
`--client-id-list` chính là audience. Nếu CLI báo thiếu `--thumbprint-list` (CLI cũ), hãy dùng Console.

**(11)(12) File:** Không có. Role cụ thể được tạo ở Bước 38 (ECR push) và Bước 56 (deploy).

**(13) UI:** Như mục (8).

**(14) Kết quả:** Có provider `arn:aws:iam::<AWS_ACCOUNT_ID>:oidc-provider/token.actions.githubusercontent.com`.

**(15) Kiểm tra:** Lệnh `list-open-id-connect-providers` in ra ARN trên.

**(16)(17) Lỗi:** `EntityAlreadyExists` → provider đã tồn tại (mỗi tài khoản chỉ cần 1), dùng lại.

**(18) Bảo mật / chi phí:** Bản thân provider không cấp quyền gì; quyền nằm ở Role. **Miễn phí.**

**(19) Rollback:** `aws iam delete-open-id-connect-provider --open-id-connect-provider-arn <ARN>`.

**(20) Checklist:**
- [ ] OIDC provider đã tạo

**(21) Câu hỏi:** Vì sao job cần `permissions: id-token: write`?
<details><summary>Đáp án</summary>Mặc định <code>GITHUB_TOKEN</code> không được xin ID token OIDC. Quyền <code>id-token: write</code> cho phép job yêu cầu JWT từ GitHub. Chỉ nên cấp ở job cần AWS, không cấp cho toàn workflow.</details>

---

<a id="phase-7"></a>
## PHASE 7 — Container Registry: Amazon ECR (hoặc GHCR)

### Bước 36 — Tạo ECR repositories, lifecycle policy và image scanning

**(2) Mục tiêu:** Có 2 repository `learnova-app` và `learnova-web` với tag **bất biến**.

**(3) Kiến thức nền:**
- **Registry / Repository**: registry `<ECR_REGISTRY>` chứa nhiều repository; mỗi repository chứa nhiều phiên bản (tag) của một image.
- **Manifest** là JSON mô tả các layer của image. **Digest** (`sha256:...`) là hash của manifest, định danh **tuyệt đối** cho image.
- **Tag** là nhãn dễ đọc trỏ tới một digest. **Tag immutability** chặn việc ghi đè tag đã có, nên `:<sha>` luôn trỏ đúng một image duy nhất. Vì thế **không dùng `latest`**.
- **Lifecycle policy** tự xóa image cũ để tiết kiệm chi phí lưu trữ.
- **Basic scanning** quét CVE khi push.

**(4) Tại sao:** ECR là nơi lưu artifact đã qua CI; EC2 pull bằng Instance Profile.

**(5) Vị trí:** Artifact registry (giữa CI và CD).

**(6) Điều kiện:** D5 = ECR (APPROVED). Bước 33 (budget).

**(7) Công cụ:** AWS CLI hoặc ECR Console.

**(8)(9)(10) Thao tác:**
```bash
P=learnova-admin; R=<AWS_REGION>
for repo in learnova-app learnova-web; do
  aws ecr create-repository --profile $P --region $R \
    --repository-name "$repo" \
    --image-tag-mutability IMMUTABLE \
    --image-scanning-configuration scanOnPush=true \
    --encryption-configuration encryptionType=AES256
done
```
- `IMMUTABLE`: không ghi đè tag.
- `scanOnPush=true`: quét CVE (basic) mỗi lần push.
- `AES256`: mã hóa lưu trữ bằng key do AWS quản lý (không tốn phí KMS).

Tạo file lifecycle policy tạm:
```bash
cat > /tmp/ecr-lifecycle.json <<'EOF'
{
  "rules": [
    {
      "rulePriority": 1,
      "description": "Expire untagged images after 7 days",
      "selection": { "tagStatus": "untagged", "countType": "sinceImagePushed", "countUnit": "days", "countNumber": 7 },
      "action": { "type": "expire" }
    },
    {
      "rulePriority": 2,
      "description": "Keep only the 20 most recent images",
      "selection": { "tagStatus": "any", "countType": "imageCountMoreThan", "countNumber": 20 },
      "action": { "type": "expire" }
    }
  ]
}
EOF
for repo in learnova-app learnova-web; do
  aws ecr put-lifecycle-policy --profile $P --region $R --repository-name "$repo" \
    --lifecycle-policy-text file:///tmp/ecr-lifecycle.json
done
```
- Rule 1: xóa image không tag sau 7 ngày.
- Rule 2: giữ 20 image mới nhất. Đủ để rollback nhiều phiên bản mà vẫn giới hạn dung lượng.
- `file://` đọc nội dung từ file.

**(11)(12) File:** `/tmp/ecr-lifecycle.json` (tạm). Có thể lưu bản sao vào tài liệu này làm bằng chứng.

**(13) UI:** ECR → **Private registry** → **Repositories** → `learnova-app` → **Lifecycle Policy**, **Image scanning**.

**(14) Kết quả:** 2 repo, trạng thái *Immutable*, có scan on push.

**(15) Kiểm tra:**
```bash
aws ecr describe-repositories --profile $P --region $R \
  --query 'repositories[].{name:repositoryName,uri:repositoryUri,mutability:imageTagMutability,scan:imageScanningConfiguration.scanOnPush}' --output table
```
Ghi `repositoryUri` (phần trước `/learnova-app` chính là `<ECR_REGISTRY>`).

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `RepositoryAlreadyExistsException` | Đã tạo trước đó | Bỏ qua, dùng lại |
| `InvalidParameterException` khi put lifecycle | JSON sai | `python3 -m json.tool /tmp/ecr-lifecycle.json` |

**(18) Chi phí:** $0.10/GB-tháng (Singapore, Phụ lục C). Basic scanning miễn phí theo tài liệu ECR. Dữ liệu pull từ ECR về EC2 **cùng region** không tính phí truyền dữ liệu (kiểm tra lại trên trang giá ECR).

**(19) Rollback / xóa:** `aws ecr delete-repository --repository-name learnova-app --force` (xóa cả image). Chỉ làm khi không còn dùng.

**(20) Checklist:**
- [ ] 2 repo IMMUTABLE + scanOnPush
- [ ] Lifecycle policy áp dụng
- [ ] Đã ghi `<ECR_REGISTRY>`

**(21) Câu hỏi:** Vì sao tag `:<commit SHA>` + IMMUTABLE tốt hơn `:latest`?
<details><summary>Đáp án</summary><code>latest</code> trỏ sang image khác sau mỗi lần push, nên không biết server đang chạy code nào và rollback không chắc chắn. SHA + IMMUTABLE luôn trỏ đúng một image ứng với đúng một commit, giúp truy vết và rollback chính xác.</details>

---

### Bước 37 — Thực hành push/pull thủ công lên ECR (học bản chất)

**(2) Mục tiêu:** Tự tay làm các thao tác mà CI sẽ tự động hóa: login → tag → push → pull → inspect.

**(3) Kiến thức nền:** `docker login` với ECR dùng username cố định `AWS`, còn mật khẩu là token 12 giờ do `aws ecr get-login-password` cấp.

**(4) Tại sao:** Hiểu rõ thì mới debug được khi CI hoặc CD lỗi.

**(5) Vị trí:** Registry.

**(6) Điều kiện:** Bước 36; có image local từ Bước 27.

**(7) Công cụ:** Docker, AWS CLI.

**(8)(9)(10) Thao tác:**
```bash
P=learnova-admin; R=<AWS_REGION>; REG=<ECR_REGISTRY>
aws ecr get-login-password --profile $P --region $R | docker login --username AWS --password-stdin "$REG"
SHORT=$(git rev-parse --short=12 HEAD)
docker tag learnova-app:ci "$REG/learnova-app:manual-$SHORT"
docker push "$REG/learnova-app:manual-$SHORT"
```
- Tag `manual-<sha12>` **tách biệt** với tag SHA 40 ký tự mà CI dùng. Repo là IMMUTABLE, nên nếu bây giờ push bằng tag SHA đầy đủ thì CI sau này sẽ không push được nữa.
- Image build trên máy bạn **không phải** artifact đã qua CI, vì vậy không bao giờ deploy tag `manual-*` lên production.

```bash
aws ecr describe-images --profile $P --region $R --repository-name learnova-app \
  --query 'imageDetails[].{tags:imageTags,digest:imageDigest,sizeMB:imageSizeInBytes,pushed:imagePushedAt}' --output table
aws ecr describe-image-scan-findings --profile $P --region $R --repository-name learnova-app \
  --image-id imageTag="manual-$SHORT" --query 'imageScanFindings.findingSeverityCounts'
docker image rm "$REG/learnova-app:manual-$SHORT"
docker pull "$REG/learnova-app:manual-$SHORT"
docker image inspect "$REG/learnova-app:manual-$SHORT" --format '{{index .RepoDigests 0}}'
```
- `describe-images` liệt kê tag, digest, kích thước (byte) và thời điểm push.
- `describe-image-scan-findings` cho số lỗ hổng theo mức độ.
- Xóa image local rồi pull lại để chứng minh image thực sự nằm trên ECR.
- `RepoDigests` cho thấy digest `sha256:...`, định danh bất biến của image.

Dọn dẹp image thử trên ECR:
```bash
aws ecr batch-delete-image --profile $P --region $R --repository-name learnova-app --image-ids imageTag="manual-$SHORT"
```

**(11)(12) File:** Không có.

**(13) UI:** ECR → `learnova-app` → **Images** → bấm vào tag → **Vulnerabilities**.

**(14) Kết quả:** Push và pull thành công; thấy digest và kết quả scan.

**(15) Kiểm tra:** Digest sau khi pull trùng với digest trên ECR.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `no basic auth credentials` | Chưa login, hoặc token quá 12 giờ | Login lại |
| `tag invalid: The image tag ... already exists` | IMMUTABLE | Dùng tag khác |
| `denied: User ... is not authorized to perform: ecr:InitiateLayerUpload` | Profile thiếu quyền | Dùng `learnova-admin` |

**(18) Bảo mật / chi phí:** `docker login` lưu token vào `~/.docker/config.json` (hết hạn sau 12 giờ). Có thể `docker logout "$REG"` sau khi xong.

**(19) Rollback:** Lệnh `batch-delete-image` ở trên.

**(20) Checklist:**
- [ ] Push, describe, scan, pull thành công
- [ ] Đã xóa image thử

**(21) Câu hỏi:** Vì sao không deploy image build từ laptop lên production?
<details><summary>Đáp án</summary>Image đó chưa đi qua toàn bộ CI (Pest, audit, Trivy) trên môi trường sạch, và có thể chứa code chưa commit. Chỉ image do CI build từ commit trên <code>main</code> mới là artifact được chứng nhận.</details>

---

### Bước 38 — Để CI tự push image lên ECR qua OIDC (thay job `publish` GHCR)

**(2) Mục tiêu:** Mỗi commit trên `main` qua CI xanh sẽ có `learnova-app:<sha>` và `learnova-web:<sha>` trên ECR.

**(3) Kiến thức nền:**
- **Promote, not rebuild**: image dùng cho deploy chính là image **đã được test** trong job `ci`, chuyển sang job `publish` qua artifact `release-images` (`docker save`/`docker load`). Không build lại, nên không có rủi ro "test một đằng, chạy một nẻo".
- **Trust policy** quyết định *ai* được assume role. **Permission policy** quyết định role *được làm gì*.

**(4) Tại sao:** Thực hiện D5 (ECR) với nguyên tắc least privilege.

**(5) Vị trí:** Cuối CI → Registry.

**(6) Điều kiện:** Bước 35–36. Biết chính xác `<GITHUB_OWNER>/<GITHUB_REPO>` (`tienes607/Learnova`).

**(7) Công cụ:** IAM Console/CLI, editor.

**(8)(9)(10) Thao tác:**

1) Tạo role `learnova-gha-ecr-push`.

`/tmp/trust-ecr-push.json`:
```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Principal": { "Federated": "arn:aws:iam::<AWS_ACCOUNT_ID>:oidc-provider/token.actions.githubusercontent.com" },
      "Action": "sts:AssumeRoleWithWebIdentity",
      "Condition": {
        "StringEquals": {
          "token.actions.githubusercontent.com:aud": "sts.amazonaws.com",
          "token.actions.githubusercontent.com:sub": "repo:tienes607/Learnova:ref:refs/heads/main"
        }
      }
    }
  ]
}
```
`sub` khớp **chính xác** với nhánh `main` của đúng repo. Nhánh khác, PR hay fork đều không assume được.

`/tmp/policy-ecr-push.json`:
```json
{
  "Version": "2012-10-17",
  "Statement": [
    { "Sid": "EcrAuth", "Effect": "Allow", "Action": "ecr:GetAuthorizationToken", "Resource": "*" },
    {
      "Sid": "PushLearnovaImages",
      "Effect": "Allow",
      "Action": [
        "ecr:BatchCheckLayerAvailability", "ecr:InitiateLayerUpload", "ecr:UploadLayerPart",
        "ecr:CompleteLayerUpload", "ecr:PutImage", "ecr:BatchGetImage", "ecr:DescribeImages"
      ],
      "Resource": [
        "arn:aws:ecr:<AWS_REGION>:<AWS_ACCOUNT_ID>:repository/learnova-app",
        "arn:aws:ecr:<AWS_REGION>:<AWS_ACCOUNT_ID>:repository/learnova-web"
      ]
    }
  ]
}
```
`GetAuthorizationToken` không hỗ trợ giới hạn theo resource nên bắt buộc là `*`. Các quyền push chỉ áp dụng cho đúng 2 repo.

```bash
P=learnova-admin
aws iam create-role --profile $P --role-name learnova-gha-ecr-push \
  --assume-role-policy-document file:///tmp/trust-ecr-push.json \
  --max-session-duration 3600
aws iam put-role-policy --profile $P --role-name learnova-gha-ecr-push \
  --policy-name ecr-push-learnova --policy-document file:///tmp/policy-ecr-push.json
aws iam get-role --profile $P --role-name learnova-gha-ecr-push --query Role.Arn --output text
```
`put-role-policy` gắn **inline policy**, tức policy chỉ thuộc role này. `--max-session-duration 3600` nghĩa là credential tồn tại tối đa 1 giờ.

2) Lưu ARN vào GitHub **Variables** (không phải secret: ARN không phải bí mật, nhưng cũng không nên công khai rộng rãi):
```bash
gh variable set AWS_REGION --repo tienes607/Learnova --body "<AWS_REGION>"
gh variable set AWS_ECR_PUSH_ROLE_ARN --repo tienes607/Learnova --body "arn:aws:iam::<AWS_ACCOUNT_ID>:role/learnova-gha-ecr-push"
```
Cần quyền Admin repo. Nếu không có quyền, nhờ chủ repo làm qua Settings → Secrets and variables → Actions → **Variables**.

3) **Thay** job `publish` trong `.github/workflows/ci.yml` bằng:
```yaml
  publish:
    needs: [ci, secrets]
    if: github.event_name == 'push' && github.ref == 'refs/heads/main'
    runs-on: ubuntu-latest
    timeout-minutes: 15
    permissions:
      contents: read
      id-token: write
    steps:
      - uses: actions/download-artifact@v8
        with:
          name: release-images

      - name: Authenticate to AWS with GitHub OIDC
        uses: aws-actions/configure-aws-credentials@v4
        with:
          role-to-assume: ${{ vars.AWS_ECR_PUSH_ROLE_ARN }}
          aws-region: ${{ vars.AWS_REGION }}

      - name: Log in to Amazon ECR
        id: ecr
        uses: aws-actions/amazon-ecr-login@v2

      - name: Publish the tested images with the commit SHA tag
        env:
          REGISTRY: ${{ steps.ecr.outputs.registry }}
        run: |
          set -euo pipefail
          aws sts get-caller-identity --query Arn --output text
          docker load --input images.tar.gz
          for component in app web; do
            repository="learnova-$component"
            if aws ecr describe-images --repository-name "$repository" --image-ids imageTag="$GITHUB_SHA" > /dev/null 2>&1; then
              echo "$repository:$GITHUB_SHA already exists (immutable) — skipping."
              continue
            fi
            docker tag "learnova-$component:ci" "$REGISTRY/$repository:$GITHUB_SHA"
            docker push "$REGISTRY/$repository:$GITHUB_SHA"
          done
          echo "### Published images" >> "$GITHUB_STEP_SUMMARY"
          echo "- \`$REGISTRY/learnova-app:$GITHUB_SHA\`" >> "$GITHUB_STEP_SUMMARY"
          echo "- \`$REGISTRY/learnova-web:$GITHUB_SHA\`" >> "$GITHUB_STEP_SUMMARY"
```
Giải thích:
- `if: ... refs/heads/main`: chỉ publish sau khi merge vào `main`. Đã **bỏ** điều kiện `repository.private` của bản GHCR.
- `permissions.id-token: write`: **chỉ job này** được xin JWT OIDC.
- `configure-aws-credentials`: đổi JWT lấy credential tạm thời, rồi xuất ra biến môi trường cho các step sau. Phiên bản action (`@v4`) nên được kiểm tra trên trang release chính thức. Cân nhắc pin theo commit SHA để giảm rủi ro supply chain.
- `amazon-ecr-login`: tự chạy `docker login` và xuất `registry` (`<ECR_REGISTRY>`).
- `aws sts get-caller-identity`: in ARN dạng `assumed-role/learnova-gha-ecr-push/...`, là bằng chứng OIDC hoạt động.
- Kiểm tra `describe-images` trước khi push: khi **re-run** workflow cùng SHA, tag đã tồn tại (IMMUTABLE), nên bỏ qua thay vì fail.
- `$GITHUB_STEP_SUMMARY`: ghi markdown vào trang Summary của run.

**Phương án GHCR (nếu D5 = GHCR):** giữ nguyên job `publish` hiện có. Trên EC2 cần một PAT (fine-grained hoặc classic với `read:packages`) lưu tại `/root/.docker/config.json` qua `docker login ghcr.io`. Phải xoay PAT định kỳ. Trong `deploy.sh`, thay dòng `aws ecr get-login-password ...` bằng bước login GHCR đã chuẩn bị sẵn, và đặt `ECR_REGISTRY=ghcr.io/tienes607/learnova` (image dạng `ghcr.io/tienes607/learnova:app-<sha>`; khi đó cần sửa `image:` trong compose cho khớp quy ước tag `app-<sha>`/`web-<sha>` của job hiện có).

```bash
actionlint .github/workflows/ci.yml
git add .github/workflows/ci.yml
git commit -m "ci(publish): push CI-tested images to Amazon ECR via GitHub OIDC"
```

**(11)(12) File:** `.github/workflows/ci.yml` (job `publish`); các file JSON tạm trong `/tmp`.

**(13) UI:** Sau khi PR được merge vào `main`: Actions → run trên `main` → job `publish` → step "Authenticate" và Summary "Published images". ECR → repo → thấy tag 40 ký tự.

**(14) Kết quả:** ECR có 2 image với tag = SHA của commit merge trên `main`.

**(15) Kiểm tra:**
```bash
aws ecr describe-images --profile learnova-admin --region <AWS_REGION> --repository-name learnova-app --image-ids imageTag=<MAIN_SHA>
```

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `Not authorized to perform sts:AssumeRoleWithWebIdentity` | `sub` không khớp (sai owner/repo/nhánh, phân biệt hoa thường) | Xem claim thực tế trong log của step; sửa trust policy |
| `Credentials could not be loaded` | Thiếu `id-token: write` | Thêm vào `permissions` của job |
| `Could not assume role ... (ARN is empty)` | Chưa đặt `vars.AWS_ECR_PUSH_ROLE_ARN` | Bước 2 |
| `artifact not found: release-images` | Job `ci` không chạy trên push `main` | Kiểm tra điều kiện `if` của các step lưu image trong `ci` |

**(18) Bảo mật:** Role không push được repo nào khác, và không assume được từ nhánh khác. **Không** cấp `AdministratorAccess`. **Không** tạo access key.

**(19) Rollback:** `git revert` commit workflow; `aws iam delete-role-policy` + `aws iam delete-role` để gỡ role.

**(20) Checklist:**
- [ ] Role + trust (`sub` = main) + inline policy
- [ ] Variables `AWS_REGION`, `AWS_ECR_PUSH_ROLE_ARN`
- [ ] Job `publish` mới chạy xanh trên `main`; log in ra `assumed-role/learnova-gha-ecr-push`
- [ ] ECR có image tag SHA

**(21) Câu hỏi:** Một PR từ fork có assume được `learnova-gha-ecr-push` không? Vì sao?
<details><summary>Đáp án</summary>Không. Thứ nhất, workflow của PR từ fork không được cấp <code>id-token: write</code>. Thứ hai, dù có token thì <code>sub</code> sẽ là <code>repo:tienes607/Learnova:pull_request</code>, không khớp <code>...:ref:refs/heads/main</code> trong trust policy.</details>

---

<a id="phase-8"></a>
## PHASE 8 — Amazon EC2

### Bước 39 — Tạo Security Group và IAM Role (Instance Profile) cho EC2

**(2) Mục tiêu:** Chuẩn bị "tường lửa" và "danh tính" cho máy chủ **trước khi** tạo máy.

**(3) Kiến thức nền:**
- **VPC** là mạng riêng ảo. **Subnet public** có route `0.0.0.0/0` tới **Internet Gateway**. Mỗi region có sẵn một *default VPC* với các subnet public, đủ dùng cho MVP. **Không** cần NAT Gateway vì không có private subnet nào cần ra Internet.
- **Security Group (SG)** là tường lửa **stateful** ở mức instance: chỉ khai báo inbound; phản hồi của kết nối đã được cho phép thì tự động được đi ra. **Network ACL** là tường lửa **stateless** ở mức subnet; giữ mặc định.
- **IAM Role cho EC2** được gắn qua **Instance Profile**. Ứng dụng trong máy nhận credential tạm thời qua **IMDSv2**.

**(4) Tại sao:** Nguyên tắc: chỉ mở cổng 80/443; **không mở 22 (SSH)**, vì sẽ quản trị qua SSM; **không mở 3306/9000**.

**(5) Vị trí:** Hạ tầng.

**(6) Điều kiện:** Phase 6–7.

**(7) Công cụ:** EC2/IAM Console hoặc CLI.

**(8)(9)(10) Thao tác:**

1) Security Group `learnova-web-sg` trong default VPC:
```bash
P=learnova-admin; R=<AWS_REGION>
VPC_ID=$(aws ec2 describe-vpcs --profile $P --region $R --filters Name=isDefault,Values=true --query 'Vpcs[0].VpcId' --output text)
SG_ID=$(aws ec2 create-security-group --profile $P --region $R --vpc-id "$VPC_ID" \
  --group-name learnova-web-sg --description "Learnova web: HTTP/HTTPS only" --query GroupId --output text)
aws ec2 authorize-security-group-ingress --profile $P --region $R --group-id "$SG_ID" \
  --ip-permissions 'IpProtocol=tcp,FromPort=80,ToPort=80,IpRanges=[{CidrIp=0.0.0.0/0,Description="HTTP"}]' \
                   'IpProtocol=tcp,FromPort=443,ToPort=443,IpRanges=[{CidrIp=0.0.0.0/0,Description="HTTPS"}]'
echo "$SG_ID"
```
- `describe-vpcs --filters isDefault=true` lấy ID của default VPC.
- Inbound chỉ có 80 và 443 từ mọi nơi. Outbound mặc định cho phép tất cả (cần để pull ECR, gọi S3, tải gói cập nhật).

2) IAM Role `learnova-ec2-role`.

`/tmp/trust-ec2.json`:
```json
{
  "Version": "2012-10-17",
  "Statement": [
    { "Effect": "Allow", "Principal": { "Service": "ec2.amazonaws.com" }, "Action": "sts:AssumeRole" }
  ]
}
```
`/tmp/policy-ec2-ecr-pull.json`:
```json
{
  "Version": "2012-10-17",
  "Statement": [
    { "Sid": "EcrAuth", "Effect": "Allow", "Action": "ecr:GetAuthorizationToken", "Resource": "*" },
    {
      "Sid": "PullLearnovaImages",
      "Effect": "Allow",
      "Action": ["ecr:BatchGetImage", "ecr:GetDownloadUrlForLayer", "ecr:BatchCheckLayerAvailability"],
      "Resource": [
        "arn:aws:ecr:<AWS_REGION>:<AWS_ACCOUNT_ID>:repository/learnova-app",
        "arn:aws:ecr:<AWS_REGION>:<AWS_ACCOUNT_ID>:repository/learnova-web"
      ]
    }
  ]
}
```
```bash
aws iam create-role --profile $P --role-name learnova-ec2-role --assume-role-policy-document file:///tmp/trust-ec2.json
aws iam attach-role-policy --profile $P --role-name learnova-ec2-role \
  --policy-arn arn:aws:iam::aws:policy/AmazonSSMManagedInstanceCore
aws iam put-role-policy --profile $P --role-name learnova-ec2-role \
  --policy-name ecr-pull-learnova --policy-document file:///tmp/policy-ec2-ecr-pull.json
aws iam create-instance-profile --profile $P --instance-profile-name learnova-ec2-profile
aws iam add-role-to-instance-profile --profile $P --instance-profile-name learnova-ec2-profile --role-name learnova-ec2-role
```
- `AmazonSSMManagedInstanceCore`: managed policy tối thiểu để SSM Agent đăng ký và nhận lệnh (Session Manager, Run Command).
- Quyền S3 sẽ gắn ở Bước 49, khi đã có bucket production.
- **Instance Profile** là "vỏ bọc" chứa role để gắn vào EC2.

**(11)(12) File:** JSON tạm trong `/tmp`.

**(13) UI:** EC2 → Security Groups; IAM → Roles → `learnova-ec2-role` → tab **Permissions**.

**(14) Kết quả:** Có SG chỉ mở 80/443; role có 2 policy; có instance profile.

**(15) Kiểm tra:**
```bash
aws ec2 describe-security-groups --profile $P --region $R --group-ids "$SG_ID" --query 'SecurityGroups[0].IpPermissions[].{from:FromPort,to:ToPort,cidr:IpRanges[0].CidrIp}' --output table
aws iam list-attached-role-policies --profile $P --role-name learnova-ec2-role
aws iam list-role-policies --profile $P --role-name learnova-ec2-role
```

**(16)(17) Lỗi:** `InvalidGroup.Duplicate` → SG đã tồn tại; lấy ID bằng `describe-security-groups --filters Name=group-name,Values=learnova-web-sg`.

**(18) Bảo mật / chi phí:** SG, IAM role và instance profile đều **miễn phí**. Không mở cổng 22 ra `0.0.0.0/0`.

**(19) Rollback:** `aws ec2 delete-security-group --group-id ...`; gỡ role khỏi instance profile → xóa profile → detach/xóa policy → xóa role.

**(20) Checklist:**
- [ ] `learnova-web-sg` (80, 443)
- [ ] `learnova-ec2-role` (SSM core + ECR pull) + `learnova-ec2-profile`

**(21) Câu hỏi:** Vì sao Security Group "stateful" nghĩa là không cần mở cổng outbound cho phản hồi HTTP?
<details><summary>Đáp án</summary>SG ghi nhớ kết nối đã được cho phép đi vào, nên gói phản hồi của chính kết nối đó tự động được đi ra, không cần thêm rule outbound nào.</details>

---

### Bước 40 — Khởi tạo EC2 instance

**(2) Mục tiêu:** Tạo máy chủ `learnova-production` đúng cấu hình bảo mật.

**(3) Kiến thức nền:**
- **AMI** là ảnh hệ điều hành. Chọn **Ubuntu Server 24.04 LTS (x86_64)**: SSM Agent cài sẵn (dạng snap), Docker hỗ trợ chính thức qua apt.
- **Instance type** (CPU/RAM). Image release được build cho **x86_64/amd64** trên runner GitHub, vì vậy **phải** chọn dòng x86 (`t3.*`). Dòng `t4g` (ARM Graviton) rẻ hơn khoảng 20% nhưng cần build multi-arch (ngoài phạm vi MVP).

  | Type | vCPU / RAM | Giá Singapore ($/giờ) | Gợi ý |
  |---|---|---|---|
  | t3.micro | 2 / 1 GiB | 0.0132 | Chỉ khi dùng RDS (MySQL không chạy trên máy) |
  | **t3.small** | 2 / 2 GiB | 0.0264 | **PROPOSED (D6)** cho MySQL Docker + swap 2 GB |
  | t3.medium | 2 / 4 GiB | 0.0528 | Nếu demo nhiều người cùng upload video |
- **EBS gp3**: ổ đĩa của máy. 30 GiB đủ cho OS, Docker images, volume `storage` (file upload tạm 500 MB) và MySQL.
- **IMDSv2 + hop limit 2**: Bắt buộc dùng token (chống tấn công SSRF). Container Docker nằm sau một bridge network (thêm 1 hop), nên **hop limit phải là 2** thì SDK trong container mới lấy được credential của Instance Profile. Đây là lỗi kinh điển khi chạy Laravel trong Docker trên EC2.
- **Public IPv4**: tính phí $0.005/giờ (Phụ lục C) kể cả khi gắn vào instance đang chạy.

**(4) Tại sao:** Đây là máy sẽ chạy Learnova trên Internet.

**(5) Vị trí:** Hạ tầng compute.

**(6) Điều kiện:** Bước 39; **bạn xác nhận chấp nhận chi phí**.

**(7) Công cụ:** EC2 Console.

**(8) Thao tác trên Console:** EC2 → **Launch instance**:
1. **Name**: `learnova-production`.
2. **AMI**: *Ubuntu* → *Ubuntu Server 24.04 LTS (HVM), SSD Volume Type*, Architecture **64-bit (x86)**.
3. **Instance type**: `t3.small` (hoặc theo D6).
4. **Key pair**: **Proceed without a key pair** (quản trị qua SSM, không dùng SSH).
5. **Network settings** → **Edit**: VPC mặc định, subnet bất kỳ (public), **Auto-assign public IP: Enable**, **Select existing security group**: `learnova-web-sg`.
6. **Configure storage**: `30 GiB`, **gp3**, mở *Advanced* → **Encrypted: Yes**.
7. **Advanced details**:
   - **IAM instance profile**: `learnova-ec2-profile`
   - **Termination protection**: Enable
   - **Metadata accessible**: Enabled; **Metadata version**: **V2 only (token required)**; **Metadata response hop limit**: **2**
   - **Credit specification**: *Standard*. Chế độ *Unlimited* có thể phát sinh phí khi CPU cao kéo dài.
8. **Launch instance**.

**(9)(10) Câu lệnh tương đương (tham khảo):**
```bash
AMI_ID=$(aws ssm get-parameter --profile $P --region $R \
  --name /aws/service/canonical/ubuntu/server/24.04/stable/current/amd64/hvm/ebs-gp3/ami-id --query Parameter.Value --output text)
aws ec2 run-instances --profile $P --region $R \
  --image-id "$AMI_ID" --instance-type t3.small \
  --security-group-ids "$SG_ID" \
  --iam-instance-profile Name=learnova-ec2-profile \
  --metadata-options HttpTokens=required,HttpPutResponseHopLimit=2,HttpEndpoint=enabled \
  --block-device-mappings 'DeviceName=/dev/sda1,Ebs={VolumeSize=30,VolumeType=gp3,Encrypted=true,DeleteOnTermination=true}' \
  --credit-specification CpuCredits=standard \
  --disable-api-termination \
  --associate-public-ip-address \
  --tag-specifications 'ResourceType=instance,Tags=[{Key=Name,Value=learnova-production},{Key=Project,Value=learnova}]'
```
- Tham số SSM public `/aws/service/canonical/...` luôn trả về AMI Ubuntu 24.04 mới nhất do Canonical công bố. Nếu tên tham số đổi, xem tài liệu Canonical/AWS.
- `HttpTokens=required` = IMDSv2; `HttpPutResponseHopLimit=2` = cho phép container truy cập.
- `--disable-api-termination` = termination protection.

**(11)(12) File:** Không có.

**(13) UI:** Như mục (8). Sau khi tạo: Instances → chọn máy → ghi lại `<EC2_INSTANCE_ID>` và `<EC2_PUBLIC_IP>`.

**(14) Kết quả:** Instance ở trạng thái *Running*, Status checks *2/2 passed* (sau vài phút).

**(15) Kiểm tra:**
```bash
aws ec2 describe-instances --profile $P --region $R --filters Name=tag:Name,Values=learnova-production \
  --query 'Reservations[].Instances[].{id:InstanceId,state:State.Name,type:InstanceType,ip:PublicIpAddress,imds:MetadataOptions.HttpTokens,hop:MetadataOptions.HttpPutResponseHopLimit}' --output table
```
Kỳ vọng: `imds=required`, `hop=2`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Hop limit 1 | Quên chỉnh | `aws ec2 modify-instance-metadata-options --instance-id <ID> --http-put-response-hop-limit 2 --http-tokens required` |
| Không có public IP | Subnet không tự gán | Gắn Elastic IP (Bước 44) |
| `InsufficientInstanceCapacity` | Hết tài nguyên ở AZ đó | Chọn subnet hoặc AZ khác |

**(18) Chi phí:** **Bắt đầu tính tiền ngay khi Running**: EC2 theo giờ, EBS theo GB-tháng (kể cả khi Stopped), Public IPv4 theo giờ. Xem Phụ lục C.

**(19) Rollback / dừng:** *Stop instance* thì ngừng tính phí compute, nhưng EBS **vẫn tính**; public IP tự động thì bị trả lại. *Terminate* thì xóa máy và EBS (vì `DeleteOnTermination`); phải tắt termination protection trước.

**(20) Checklist:**
- [ ] Instance Running, 2/2 checks
- [ ] IMDSv2 required, hop limit 2
- [ ] EBS gp3 30 GiB encrypted
- [ ] Đã ghi `<EC2_INSTANCE_ID>`, `<EC2_PUBLIC_IP>`

**(21) Câu hỏi:** Laravel trong container báo `Error retrieving credentials from the instance profile metadata service`, trong khi `aws sts get-caller-identity` chạy trên host lại thành công. Nguyên nhân khả dĩ nhất là gì?
<details><summary>Đáp án</summary>Hop limit của IMDSv2 đang là 1: gói phản hồi token đi qua bridge network của Docker bị giảm TTL về 0 nên bị loại bỏ. Đặt hop limit = 2 là khắc phục được.</details>

---

### Bước 41 — Kết nối vào EC2 bằng AWS Systems Manager Session Manager

**(2) Mục tiêu:** Có shell trên server mà **không mở cổng SSH** và **không cần key pair**.

**(3) Kiến thức nền:** **SSM Agent** trên EC2 chủ động kết nối ra ngoài tới dịch vụ SSM (qua HTTPS). Session Manager mở shell qua kênh đó, có ghi log và kiểm soát bằng IAM. Không có cổng inbound nào phải mở.

**(4) Tại sao:** Giảm bề mặt tấn công. Run Command của SSM cũng là kênh CD sẽ dùng (Phase 12).

**(5) Vị trí:** Vận hành.

**(6) Điều kiện:** Bước 40; role có `AmazonSSMManagedInstanceCore`.

**(7) Công cụ:** Console (Session Manager) hoặc AWS CLI + Session Manager plugin.

**(8)(9)(10) Thao tác:**

Cách 1 — Console: EC2 → chọn instance → **Connect** → tab **Session Manager** → **Connect**.

Cách 2 — CLI từ CachyOS:
```bash
yay -S aws-session-manager-plugin
session-manager-plugin --version
aws ssm describe-instance-information --profile learnova-admin --region <AWS_REGION> \
  --query 'InstanceInformationList[].{id:InstanceId,ping:PingStatus,agent:AgentVersion,os:PlatformName}' --output table
aws ssm start-session --profile learnova-admin --region <AWS_REGION> --target <EC2_INSTANCE_ID>
```
- Plugin có trên AUR, cài bằng AUR helper như `yay` hoặc `paru`. Hãy đọc PKGBUILD trước khi cài.
- `describe-instance-information`: `PingStatus=Online` nghĩa là Agent đã đăng ký.
- `start-session`: mở shell với user `ssm-user`. Dùng `sudo -i` khi cần quyền root.

**(11)(12) File:** Không có.

**(13) UI:** Systems Manager → **Fleet Manager** (thấy instance) → **Session Manager** → *Session history*.

**(14) Kết quả:** Có shell trên server.

**(15) Kiểm tra:**
```bash
whoami; uname -m; lsb_release -ds; free -h; df -h /
TOKEN=$(curl -sX PUT http://169.254.169.254/latest/api/token -H 'X-aws-ec2-metadata-token-ttl-seconds: 60')
curl -s -H "X-aws-ec2-metadata-token: $TOKEN" http://169.254.169.254/latest/meta-data/iam/security-credentials/
```
- `uname -m` → `x86_64`.
- Hai lệnh cuối gọi IMDSv2: lấy token, rồi đọc tên role. Kỳ vọng in ra `learnova-ec2-role`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Instance không xuất hiện trong Fleet Manager | Thiếu role/policy SSM, hoặc SG chặn outbound | Kiểm tra Bước 39; outbound 443 phải mở |
| `SessionManagerPlugin is not found` | Chưa cài plugin | Cài từ AUR |
| Mất 5–10 phút mới Online | Agent mới khởi động | Đợi |

**(18) Bảo mật:** Session Manager miễn phí (tính năng cơ bản). Có thể bật ghi log phiên (S3/CloudWatch, có tính phí lưu trữ).

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] Kết nối được qua SSM
- [ ] IMDSv2 trả về tên role

**(21) Câu hỏi:** Vì sao Session Manager an toàn hơn SSH mở cổng 22?
<details><summary>Đáp án</summary>Không có cổng inbound nên không bị quét hay brute-force; không có private key để lộ; quyền truy cập kiểm soát bằng IAM (có MFA) và có lịch sử phiên để kiểm toán.</details>

---

### Bước 42 — Cài Docker Engine, Docker Compose, AWS CLI và swap trên EC2

**(2) Mục tiêu:** Server có đủ runtime để chạy stack production.

**(3) Kiến thức nền:**
- Cài Docker từ **repository chính thức của Docker** (gói `docker-ce` và `docker-compose-plugin`) thay vì gói `docker.io` của Ubuntu, để có Compose ≥ 2.20.
- **Swap** là vùng đĩa dùng như RAM dự phòng, giúp máy 2 GB không bị OOM-kill (Out Of Memory) khi build cache hoặc khi Composer chạy.
- **Firewall**: Docker tự chèn rule iptables, **bỏ qua UFW**. Vì vậy Security Group là tường lửa chính; không bật UFW để tránh hiểu nhầm là "đã chặn".

**(4) Tại sao:** `deploy.sh` cần `docker compose`, `aws`, `curl` và `flock`.

**(5) Vị trí:** Hạ tầng runtime.

**(6) Điều kiện:** Bước 41 (đang trong SSM session, đã `sudo -i`).

**(7) Công cụ:** apt, curl.

**(8)(9)(10) Thao tác** (chạy trên **EC2**):
```bash
sudo -i
apt-get update && apt-get -y upgrade
apt-get install -y ca-certificates curl gnupg unzip
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
  > /etc/apt/sources.list.d/docker.list
apt-get update
apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
systemctl enable --now docker
docker version && docker compose version
```
- Tải GPG key của Docker và khai báo repo với `signed-by`, để apt chỉ tin gói được ký bằng key này.
- `$VERSION_CODENAME` của Ubuntu 24.04 là `noble`.
- `systemctl enable --now`: bật dịch vụ ngay và **tự khởi động cùng máy**.

```bash
curl -fsSL "https://awscli.amazonaws.com/awscli-exe-linux-x86_64.zip" -o /tmp/awscliv2.zip
unzip -q /tmp/awscliv2.zip -d /tmp && /tmp/aws/install && rm -rf /tmp/aws /tmp/awscliv2.zip
aws --version
aws sts get-caller-identity
```
Cài AWS CLI v2 bằng bộ cài chính thức. `get-caller-identity` trên EC2 phải trả về ARN `assumed-role/learnova-ec2-role/i-...`. Đây là Instance Profile đang hoạt động.

```bash
fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab
sysctl -w vm.swappiness=10 && echo 'vm.swappiness=10' > /etc/sysctl.d/99-learnova.conf
free -h
```
- Tạo file swap 2 GB, chỉ root đọc được (`600`), và khai báo trong `/etc/fstab` để swap tồn tại sau khi reboot.
- `swappiness=10`: chỉ dùng swap khi RAM thật sự thiếu.

```bash
ufw status
```
Kỳ vọng `inactive`. Giữ nguyên trạng thái này.

```bash
systemctl status unattended-upgrades --no-pager
```
Ubuntu tự cài bản vá bảo mật OS qua dịch vụ này (mặc định bật).

**(11)(12) File:** `/etc/apt/sources.list.d/docker.list`, `/etc/fstab`, `/etc/sysctl.d/99-learnova.conf` (trên EC2).

**(13) UI:** Không có.

**(14) Kết quả:** `docker compose version` ≥ v2.20; `aws sts get-caller-identity` ra role EC2; `free -h` có Swap 2.0Gi.

**(15) Kiểm tra:**
```bash
docker run --rm hello-world
TOKEN=$(curl -sX PUT http://169.254.169.254/latest/api/token -H 'X-aws-ec2-metadata-token-ttl-seconds: 60')
docker run --rm curlimages/curl -s -H "X-aws-ec2-metadata-token: $TOKEN" http://169.254.169.254/latest/meta-data/iam/security-credentials/
```
Lệnh cuối gọi IMDS **từ bên trong container**. Nếu in ra `learnova-ec2-role` thì hop limit đã đúng. (Token được lấy từ host; để kiểm tra trọn vẹn hơn, lấy token ngay trong container bằng `sh -c`.)

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `E: Unable to locate package docker-ce` | Sai repo | Kiểm tra `/etc/apt/sources.list.d/docker.list` |
| `aws: command not found` | Cài sai đường dẫn | `/usr/local/bin/aws --version` |
| Container không lấy được IMDS | Hop limit = 1 | Bước 40, mục lỗi |

**(18) Bảo mật:** Không thêm `ssm-user` vào group `docker` (tương đương quyền root). Dùng `sudo`.

**(19) Rollback:** `apt-get purge docker-ce ...`; `swapoff /swapfile && rm /swapfile` và xóa dòng tương ứng trong fstab.

**(20) Checklist:**
- [ ] Docker + Compose plugin, enable khi boot
- [ ] AWS CLI v2, `get-caller-identity` = role EC2
- [ ] Swap 2 GB
- [ ] Container truy cập được IMDS

**(21) Câu hỏi:** Vì sao bật UFW và chặn cổng 80 vẫn không chặn được container Nginx?
<details><summary>Đáp án</summary>Docker ghi rule NAT/forward trực tiếp vào iptables (chain <code>DOCKER</code>), được xử lý trước rule của UFW (chain INPUT). Gói tin tới cổng đã publish được forward thẳng vào container. Tường lửa có hiệu lực ở đây là Security Group.</details>

---

### Bước 43 — Chuẩn bị thư mục triển khai `/opt/learnova` và cấu hình production

**(2) Mục tiêu:** Đặt compose, script và file env (secret) lên server với quyền chặt chẽ.

**(3) Kiến thức nền:** Quyền file Unix: `600` = chỉ chủ sở hữu đọc/ghi; `700` = chỉ chủ sở hữu vào được thư mục. File chứa secret phải thuộc root và có quyền `600`.

**(4) Tại sao:** `deploy.sh` mặc định làm việc trong `/opt/learnova`.

**(5) Vị trí:** Cấu hình runtime.

**(6) Điều kiện:** Bước 42; các file ở Bước 28–29 đã có trong repo.

**(7) Công cụ:** SSM session, `nano` hoặc `vim`, `openssl`.

**(8)(9)(10) Thao tác** (trên **EC2**, với `sudo -i`):
```bash
install -d -m 700 /opt/learnova /opt/learnova/backups
cd /opt/learnova
```
`install -d -m 700` tạo thư mục với quyền đặt sẵn trong một lệnh.

Chép **nội dung** các file từ repo vào server. Repo là private nên server không `git clone` (tránh phải đặt token GitHub lên server). Cách đơn giản: mở từng file trên máy bạn, copy nội dung, rồi dán vào trình soạn thảo trên server:
```bash
nano /opt/learnova/docker-compose.prod.yml   # dán nội dung docker/production/docker-compose.prod.yml
nano /opt/learnova/deploy.sh                 # dán docker/production/deploy.sh
nano /opt/learnova/backup-db.sh              # dán docker/production/backup-db.sh
nano /opt/learnova/release.env               # từ release.env.example, điền giá trị thật
nano /opt/learnova/.env.production           # từ .env.production.example, điền giá trị thật
nano /opt/learnova/.env.db                   # chỉ khi D7 = MySQL Docker
chmod 700 deploy.sh backup-db.sh
chmod 600 release.env .env.production .env.db
sed -i 's/\r$//' deploy.sh backup-db.sh
```
- `sed 's/\r$//'` xóa ký tự CRLF nếu lỡ dán từ Windows.
- Sau khi nhóm thống nhất, có thể chuyển sang cách đồng bộ file qua S3 (`aws s3 cp`), hoặc thêm bước đồng bộ vào SSM document. Cách thủ công phù hợp cho lần học đầu tiên.

Tạo secret mạnh **ngay trên server**, không gửi qua chat hay Git:
```bash
openssl rand -base64 32 | tr -d '/+=' | cut -c1-32
```
In ra một chuỗi ngẫu nhiên 32 ký tự (chỉ chữ và số) để dùng làm mật khẩu DB. Chạy 2 lần cho `MYSQL_PASSWORD`/`DB_PASSWORD` (giống nhau) và `MYSQL_ROOT_PASSWORD` (khác).

Tạo `APP_KEY` (sau khi đã có image trên ECR, tức sau Bước 38):
```bash
source /opt/learnova/release.env
aws ecr get-login-password --region "$AWS_REGION" | docker login --username AWS --password-stdin "$ECR_REGISTRY"
docker run --rm "$ECR_REGISTRY/learnova-app:<MAIN_SHA>" php artisan key:generate --show
```
Dán kết quả `base64:...` vào `APP_KEY=` trong `.env.production`. **Sao lưu `APP_KEY`** vào nơi an toàn (trình quản lý mật khẩu). Mất key này thì không giải mã được cột `payout_account`.

Kiểm tra cấu hình:
```bash
sed -i 's/^IMAGE_TAG=.*/IMAGE_TAG=<MAIN_SHA>/' release.env
docker compose --project-name learnova --project-directory /opt/learnova -f docker-compose.prod.yml --env-file release.env config --quiet && echo "compose OK"
grep -E '^(AWS_PROFILE|AWS_ACCESS_KEY_ID|AWS_SECRET_ACCESS_KEY)=' .env.production && echo "❌ XÓA các dòng này" || echo "✅ Không có AWS static credential"
ls -la /opt/learnova
```
`grep ... && ... || ...`: nếu tìm thấy biến AWS tĩnh thì in cảnh báo, nếu không thì in OK.

**(11)(12) File (trên EC2):** `/opt/learnova/{docker-compose.prod.yml,deploy.sh,backup-db.sh,release.env,.env.production,.env.db}`.

**(13) UI:** Không có.

**(14) Kết quả:** `compose OK`; quyền file đúng (`-rw-------` cho env, `-rwx------` cho script).

**(15) Kiểm tra:** `stat -c '%a %U %n' /opt/learnova/* /opt/learnova/.env*`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `IMAGE_TAG is required` | Chưa đặt tag | Lệnh `sed` ở trên |
| Ký tự lạ trong file | Dán sai encoding | Mở lại bằng `nano`, kiểm tra bằng `cat -A` |

**(18) Bảo mật:** Không đưa `.env.production` vào Git, ảnh chụp màn hình hay chat. Chỉ root đọc được.

**(19) Rollback:** Xóa và tạo lại file. Lưu bản backup các file env (đã mã hóa) ngoài server, ví dụ trong trình quản lý mật khẩu.

**(20) Checklist:**
- [ ] 6 file trên server, quyền đúng
- [ ] `APP_KEY` đã tạo và đã sao lưu an toàn
- [ ] Không có AWS static credential
- [ ] `compose OK`

**(21) Câu hỏi:** Vì sao không `git clone` repo lên server?
<details><summary>Đáp án</summary>Repo private cần token GitHub trên server (thêm một secret dài hạn), và server không cần mã nguồn vì code đã nằm trong image. Server chỉ cần compose, script và env: đây đúng là tinh thần immutable deployment.</details>

---

### Bước 44 — Elastic IP (khi cần) và kiểm tra tự khởi động sau reboot

**(2) Mục tiêu:** Giữ IP cố định cho DNS; đảm bảo stack tự chạy lại sau khi server reboot.

**(3) Kiến thức nền:**
- Public IP tự động **thay đổi** mỗi lần Stop/Start instance. **Elastic IP (EIP)** là IP cố định, gắn được vào instance.
- Từ 2024, AWS tính phí **mọi** public IPv4, kể cả EIP đang gắn. Vì vậy EIP không đắt hơn IP tự động khi đang dùng, nhưng EIP **không gắn** vào đâu vẫn bị tính phí.
- `restart: unless-stopped` + `systemctl enable docker` giúp container tự khởi động lại sau reboot.

**(4) Tại sao:** DNS A record (Phase 13) cần IP cố định.

**(5) Vị trí:** Network.

**(6) Điều kiện:** Bước 40. Chỉ cần EIP khi có domain, hoặc khi cần IP ổn định cho VNPay callback.

**(7) Công cụ:** EC2 Console/CLI.

**(8)(9)(10) Thao tác:**
```bash
ALLOC_ID=$(aws ec2 allocate-address --profile $P --region $R --domain vpc \
  --tag-specifications 'ResourceType=elastic-ip,Tags=[{Key=Name,Value=learnova-production}]' --query AllocationId --output text)
aws ec2 associate-address --profile $P --region $R --instance-id <EC2_INSTANCE_ID> --allocation-id "$ALLOC_ID"
aws ec2 describe-addresses --profile $P --region $R --allocation-ids "$ALLOC_ID" --query 'Addresses[0].PublicIp' --output text
```
- `allocate-address --domain vpc` xin một EIP.
- `associate-address` gắn EIP vào instance; IP tự động cũ được trả lại.

Kiểm tra reboot (sau khi đã deploy ở Phase 11):
```bash
aws ec2 reboot-instances --profile $P --region $R --instance-ids <EC2_INSTANCE_ID>
# đợi ~2 phút
curl -fsS -o /dev/null -w '%{http_code}\n' http://<EC2_PUBLIC_IP>/up
```

**(11)(12) File:** Không có.

**(13) UI:** EC2 → **Elastic IPs** → **Allocate** → **Associate**.

**(14) Kết quả:** IP cố định; sau reboot `/up` trả 200 mà không cần làm gì thêm.

**(15) Kiểm tra:** Trên EC2: `docker ps --format '{{.Names}} {{.Status}}'` hiện `Up X minutes`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Sau reboot không có container nào | `docker.service` chưa enable | `systemctl enable docker` |
| `AddressLimitExceeded` | Hết hạn mức 5 EIP | Giải phóng EIP không dùng |

**(18) Chi phí:** EIP $0.005/giờ (cùng mức với public IPv4, Phụ lục C). **Nhớ release** EIP khi xóa instance, nếu không sẽ tiếp tục bị tính phí.

**(19) Rollback:** `aws ec2 disassociate-address --association-id ...` rồi `aws ec2 release-address --allocation-id "$ALLOC_ID"`.

**(20) Checklist:**
- [ ] EIP (nếu cần) đã gắn và đã ghi vào `<EC2_PUBLIC_IP>`
- [ ] Reboot test pass (sau Phase 11)

**(21) Câu hỏi:** Sau khi terminate instance, khoản phí nào vẫn có thể tiếp tục phát sinh?
<details><summary>Đáp án</summary>EIP chưa release, EBS snapshot, image trên ECR, object trên S3 (kể cả backup), CloudWatch log/alarm, và RDS (nếu có). Phải dọn từng thứ một.</details>

---

<a id="phase-9"></a>
## PHASE 9 — Production Database

### Bước 45 — Phương án A: MySQL 8.4 chạy trong Docker trên EC2

**(2) Mục tiêu:** Khởi tạo DB production với user ứng dụng riêng, không publish cổng ra ngoài.

**(3) Kiến thức nền:**
- Image `mysql:8.4` đọc `.env.db` ở **lần khởi tạo volume đầu tiên** (thư mục `/var/lib/mysql` còn rỗng). Nó tạo database, user `learnova_app` với `ALL PRIVILEGES ON learnova.*` và mật khẩu root. Từ lần sau, đổi `.env.db` **không còn tác dụng**.
- **Persistent storage**: volume `learnova_dbdata` nằm trên EBS. Mất EBS là mất DB, vì vậy phải backup (Phase 15).
- **Least privilege**: Laravel chỉ dùng `learnova_app`; tài khoản root MySQL chỉ dùng để bảo trì.

**(4) Tại sao:** Phương án rẻ nhất (D7-A), tận dụng compose đã có.

**(5) Vị trí:** Data layer.

**(6) Điều kiện:** Bước 43 (`.env.db`, `release.env` có `COMPOSE_PROFILES=local-db`).

**(7) Công cụ:** Docker Compose trên EC2.

**(8)(9)(10) Thao tác** (trên **EC2**, `sudo -i`):
```bash
cd /opt/learnova
C=(docker compose --project-name learnova --project-directory /opt/learnova -f docker-compose.prod.yml --env-file release.env)
"${C[@]}" up -d --wait db
"${C[@]}" ps db
```
`--wait` chờ tới khi healthcheck `healthy`. Lần đầu mất khoảng 30–60 giây để khởi tạo.

```bash
"${C[@]}" exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "SELECT user, host FROM mysql.user; SHOW GRANTS FOR \"$MYSQL_USER\"@\"%\";"'
```
Kiểm tra user và quyền. Kỳ vọng `GRANT ALL PRIVILEGES ON \`learnova\`.* TO \`learnova_app\`@\`%\``, nghĩa là chỉ có quyền trên database `learnova`.

```bash
ss -ltnp | grep -E ':3306|:9000' || echo "✅ MySQL/PHP-FPM không lắng nghe trên host"
```
`ss -ltnp` liệt kê các cổng TCP đang lắng nghe trên **host**. 3306 và 9000 **không** được xuất hiện.

**(11)(12) File:** Không có thêm (dùng `.env.db` ở Bước 43).

**(13) UI:** Không có.

**(14) Kết quả:** `db` healthy; user `learnova_app` chỉ có quyền trên `learnova`; không có cổng 3306 trên host.

**(15) Kiểm tra:** Từ máy bạn: `nc -zv <EC2_PUBLIC_IP> 3306` phải **timeout hoặc bị từ chối** (Security Group không mở cổng này).

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `db` unhealthy và log báo `[ERROR] ... Out of memory` | RAM không đủ | Kiểm tra swap; giảm `innodb-buffer-pool-size` |
| Đổi mật khẩu trong `.env.db` nhưng không có tác dụng | Volume đã khởi tạo | `ALTER USER` bằng root, rồi cập nhật cả 2 file env |

**(18) Bảo mật / chi phí:** Không tốn thêm tiền (dùng chung EC2). **Không** dùng root cho ứng dụng. **Không** publish cổng.

**(19) Rollback:** Volume chưa có dữ liệu thì có thể `"${C[@]}" down` rồi `docker volume rm learnova_dbdata`. **Tuyệt đối không** làm điều này khi đã có dữ liệu thật.

**(20) Checklist:**
- [ ] `db` healthy
- [ ] User `learnova_app` đúng quyền
- [ ] Cổng 3306 không mở trên host hay Internet

**(21) Câu hỏi:** Vì sao Laravel kết nối được tới `db:3306` dù cổng không được publish?
<details><summary>Đáp án</summary>Container <code>app</code> và <code>db</code> cùng nằm trong network <code>backend</code> của Compose. Docker có DNS nội bộ phân giải tên service <code>db</code>, và lưu lượng đi trong mạng ảo nội bộ, không qua cổng của host.</details>

---

### Bước 46 — Phương án B: Amazon RDS for MySQL

**(2) Mục tiêu:** Dùng DB được AWS quản lý (backup tự động, vá lỗi, có PITR).

**(3) Kiến thức nền:**
- **RDS** là MySQL do AWS vận hành. **Automated backups** cùng **Point-in-Time Recovery (PITR)** cho phép khôi phục tới từng giây trong khoảng retention.
- **Multi-AZ**: có bản sao dự phòng ở AZ khác, chi phí gấp khoảng 2 lần. Không cần cho MVP.
- **Security Group chaining**: SG của RDS chỉ cho phép inbound 3306 **từ SG** `learnova-web-sg`, không dùng dải IP.

**(4) Tại sao:** D7-B. Phù hợp nếu có credits, hoặc muốn tách DB khỏi máy web.

**(5) Vị trí:** Data layer.

**(6) Điều kiện:** D7 = RDS; budget đã điều chỉnh (Phụ lục C).

**(7) Công cụ:** RDS Console.

**(8) Thao tác trên Console:**
1. EC2 → Security Groups → **Create**: `learnova-db-sg`, inbound **MySQL/Aurora 3306**, Source = **`learnova-web-sg`** (chọn theo SG, không theo IP).
2. RDS → **Create database** → **Standard create** → Engine **MySQL**, version **8.4.x**.
3. Templates: **Free tier** (nếu tài khoản đủ điều kiện) hoặc **Dev/Test**.
4. Availability: **Single-AZ DB instance**.
5. DB instance identifier: `learnova-production`; Master username: `learnova_admin`; Credentials management: **Self managed**, đặt mật khẩu mạnh (tạo bằng `openssl rand` như Bước 43). Tùy chọn *Managed in AWS Secrets Manager* sẽ tốn phí theo secret.
6. Instance class: **db.t4g.micro** (Graviton). Với RDS, kiến trúc ARM không ảnh hưởng gì tới image ứng dụng.
7. Storage: **gp3, 20 GiB**; tắt *Storage autoscaling* hoặc đặt mức tối đa nhỏ.
8. Connectivity: VPC mặc định, **Public access: No**, VPC security group: `learnova-db-sg` (bỏ `default`).
9. Additional configuration: Initial database name `learnova`; **Backup retention 7 ngày**; **Enable deletion protection**; Encryption **bật**.
10. **Create database** và đợi trạng thái *Available*. Ghi **Endpoint** (`<RDS_ENDPOINT>`).

**(9)(10) Tạo user ứng dụng (từ EC2, dùng container client tạm thời):**
```bash
docker run --rm -it mysql:8.4 mysql -h <RDS_ENDPOINT> -u learnova_admin -p
```
`-it` cho phép nhập mật khẩu tương tác; `-p` không kèm giá trị nên mật khẩu không nằm trong lịch sử lệnh.

Trong prompt MySQL:
```sql
CREATE USER 'learnova_app'@'%' IDENTIFIED BY '<STRONG_DB_PASSWORD>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES,
      CREATE TEMPORARY TABLES, LOCK TABLES, TRIGGER
  ON learnova.* TO 'learnova_app'@'%';
SHOW GRANTS FOR 'learnova_app'@'%';
```
Đây là các quyền đủ cho Laravel chạy và migrate; **không** có quyền toàn cục như `SUPER`, `FILE` hay `PROCESS`.

Cập nhật trên EC2:
- `.env.production`: `DB_HOST=<RDS_ENDPOINT>`, `DB_USERNAME=learnova_app`, `DB_PASSWORD=...`
- `release.env`: `COMPOSE_PROFILES=` (để trống), để service `db` không chạy.
- Xóa `.env.db` (không còn dùng).

**(11)(12) File:** `/opt/learnova/.env.production`, `/opt/learnova/release.env`.

**(13) UI:** Như mục (8).

**(14) Kết quả:** RDS *Available*, không public; user ứng dụng đã tạo.

**(15) Kiểm tra:**
```bash
aws rds describe-db-instances --profile learnova-admin --region <AWS_REGION> --db-instance-identifier learnova-production \
  --query 'DBInstances[0].{status:DBInstanceStatus,public:PubliclyAccessible,multiAZ:MultiAZ,backup:BackupRetentionPeriod,deletionProtection:DeletionProtection,encrypted:StorageEncrypted}'
```
Kỳ vọng `public=false`, `backup=7`, `deletionProtection=true`, `encrypted=true`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `Can't connect to MySQL server on '<endpoint>'` | SG RDS không cho phép SG của EC2 | Sửa inbound `learnova-db-sg` |
| `Access denied for user 'learnova_app'` | Sai mật khẩu hoặc host | `SHOW GRANTS`; kiểm tra `'%'` |

**(18) Chi phí:** db.t4g.micro Single-AZ $0.025/giờ + gp3 $0.138/GB-tháng (Singapore, Phụ lục C). **Stop** RDS chỉ được tối đa 7 ngày, sau đó AWS tự khởi động lại. Storage và backup vẫn tính phí khi stopped.

**(19) Rollback / xóa:** Tắt deletion protection → **Delete** → tạo *final snapshot* (snapshot giữ lại sẽ tiếp tục tính phí lưu trữ).

**(20) Checklist:**
- [ ] `learnova-db-sg` chỉ nhận từ `learnova-web-sg`
- [ ] RDS không public, có backup 7 ngày, deletion protection
- [ ] User `learnova_app` quyền hẹp
- [ ] Env trên EC2 đã cập nhật, `COMPOSE_PROFILES` rỗng

**(21) Câu hỏi:** Vì sao dùng SG làm source thay vì IP của EC2?
<details><summary>Đáp án</summary>IP có thể thay đổi (stop/start, thay máy). Tham chiếu SG nghĩa là "mọi instance mang SG <code>learnova-web-sg</code>" được phép, vẫn đúng khi IP đổi hay thêm máy.</details>

---

### Bước 47 — Kiểm tra kết nối, migration và bảo mật database

**(2) Mục tiêu:** Chứng minh Laravel kết nối được DB production và migration chạy sạch.

**(3) Kiến thức nền:**
- `php artisan migrate --force` chỉ chạy migration **chưa chạy** (đối chiếu bảng `migrations`).
- `migrate:status` cho biết trạng thái từng migration.
- **Cấm** dùng `migrate:fresh`, `migrate:reset`, `db:wipe` và demo seeder trên production.

**(4) Tại sao:** Lỗi DB là lỗi production nghiêm trọng nhất.

**(5) Vị trí:** Data layer ↔ App.

**(6) Điều kiện:** Bước 45 **hoặc** 46; image trên ECR (Bước 38); `.env.production` hoàn chỉnh (Bước 43).

**(7) Công cụ:** Docker Compose, artisan.

**(8)(9)(10) Thao tác** (trên **EC2**):
```bash
cd /opt/learnova
source release.env
aws ecr get-login-password --region "$AWS_REGION" | docker login --username AWS --password-stdin "$ECR_REGISTRY"
C=(docker compose --project-name learnova --project-directory /opt/learnova -f docker-compose.prod.yml --env-file release.env)
"${C[@]}" pull app
"${C[@]}" run --rm --no-deps app php artisan db:show
```
`db:show` hiển thị thông tin kết nối (host, database, phiên bản MySQL, số bảng) mà **không** in mật khẩu.

```bash
"${C[@]}" run --rm --no-deps app php artisan migrate:status
"${C[@]}" run --rm --no-deps app php artisan migrate --force --no-interaction
"${C[@]}" run --rm --no-deps app php artisan migrate:status
```
Lần đầu tất cả đang `Pending`, sau khi chạy thì chuyển thành `Ran`. Migration `create_role_permission_tables` cũng **tự chèn** dữ liệu `roles`/`permissions`/`role_permissions` (đây là dữ liệu hệ thống, không phải demo).

**(11)(12) File:** Không có.

**(13) UI:** Không có.

**(14) Kết quả:** Mọi migration `Ran`; `db:show` hiện đúng host và database.

**(15) Kiểm tra:**
```bash
"${C[@]}" run --rm --no-deps app php artisan tinker --execute 'echo DB::table("role_permissions")->count(), PHP_EOL;'
```
Kết quả phải > 0.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `SQLSTATE[HY000] [2002]` | Sai `DB_HOST` hoặc DB chưa chạy | `db` (Docker) hay `<RDS_ENDPOINT>`? |
| `SQLSTATE[HY000] [1045] Access denied` | Mật khẩu `.env.production` ≠ `.env.db` | Đồng bộ lại |
| Migration lỗi giữa chừng | Lỗi trong migration | **Dừng lại**; xem log; báo người viết migration; **không** chạy `migrate:fresh` |

**(18) Bảo mật:** Chỉ ứng dụng truy cập DB. Không cài phpMyAdmin hay Adminer công khai trên production.

**(19) Rollback:** DB trống thì có thể làm lại. Khi đã có dữ liệu: restore từ backup (Bước 72).

**(20) Checklist:**
- [ ] `db:show` OK
- [ ] Tất cả migration `Ran`
- [ ] `role_permissions` có dữ liệu

**(21) Câu hỏi:** Vì sao `--force` là bắt buộc khi migrate trên production?
<details><summary>Đáp án</summary>Khi <code>APP_ENV=production</code>, Laravel hỏi xác nhận trước khi migrate để chống chạy nhầm. Trong script không có người trả lời, nên <code>--force</code> bỏ qua câu hỏi này một cách có chủ đích.</details>

---

<a id="phase-10"></a>
## PHASE 10 — AWS S3 Production Integration

### Bước 48 — Tạo bucket production riêng (private, mã hóa, versioning, lifecycle)

**(2) Mục tiêu:** Tách dữ liệu production khỏi dev.

**(3) Kiến thức nền:**
- **Tách bằng bucket hay prefix?** `config/filesystems.php` của `course_thumbnails_s3` và `lesson_assets_s3` **không có tùy chọn `root`/prefix**. Muốn tách bằng prefix thì phải sửa code (không thuộc phạm vi). Vì vậy **tách bằng bucket riêng** (PROPOSED D13): chỉ cần đổi biến `AWS_BUCKET`/`AWS_LESSON_ASSETS_BUCKET`, không sửa code.
- **Versioning** giữ phiên bản cũ khi object bị ghi đè hoặc xóa, chống mất dữ liệu do thao tác nhầm. Đổi lại, phiên bản cũ vẫn tốn tiền lưu trữ, nên cần lifecycle xóa phiên bản cũ sau N ngày.
- **Multipart upload**: SDK chia file lớn (video 500 MB) thành nhiều phần. Phần dở dang **vẫn bị tính phí** cho tới khi bị hủy, nên lifecycle cần có rule *AbortIncompleteMultipartUpload*.
- Tên bucket là **duy nhất toàn cầu**. Nên thêm hậu tố ngẫu nhiên.

**(4) Tại sao:** Để dữ liệu thử nghiệm ở dev không lẫn vào production, và để quyền IAM tách biệt (role EC2 production chỉ chạm được bucket production).

**(5) Vị trí:** Storage.

**(6) Điều kiện:** Bước 34 (đã biết cấu hình bucket dev).

**(7) Công cụ:** AWS CLI.

**(8)(9)(10) Thao tác:**
```bash
P=learnova-admin; R=<AWS_REGION>
SUFFIX=$(openssl rand -hex 3)
TB="learnova-prod-thumbnails-$SUFFIX"
LB="learnova-prod-lessons-$SUFFIX"
echo "$TB $LB"
for B in "$TB" "$LB"; do
  aws s3api create-bucket --profile $P --region $R --bucket "$B" --create-bucket-configuration LocationConstraint=$R
  aws s3api put-public-access-block --profile $P --bucket "$B" \
    --public-access-block-configuration BlockPublicAcls=true,IgnorePublicAcls=true,BlockPublicPolicy=true,RestrictPublicBuckets=true
  aws s3api put-bucket-ownership-controls --profile $P --bucket "$B" \
    --ownership-controls 'Rules=[{ObjectOwnership=BucketOwnerEnforced}]'
  aws s3api put-bucket-encryption --profile $P --bucket "$B" \
    --server-side-encryption-configuration '{"Rules":[{"ApplyServerSideEncryptionByDefault":{"SSEAlgorithm":"AES256"},"BucketKeyEnabled":true}]}'
  aws s3api put-bucket-versioning --profile $P --bucket "$B" --versioning-configuration Status=Enabled
  aws s3api put-bucket-tagging --profile $P --bucket "$B" --tagging 'TagSet=[{Key=Project,Value=learnova},{Key=Environment,Value=production}]'
done
```
- `LocationConstraint` là bắt buộc với mọi region khác `us-east-1`.
- BPA bật cả 4 công tắc.
- `BucketOwnerEnforced` tắt ACL; vẫn chấp nhận header `bucket-owner-full-control` mà code gửi.
- SSE-S3 (`AES256`) mã hóa lưu trữ, miễn phí.
- Tag `Project`/`Environment` giúp lọc chi phí trong Cost Explorer.

Lifecycle:
```bash
cat > /tmp/s3-lifecycle.json <<'EOF'
{
  "Rules": [
    {
      "ID": "abort-incomplete-multipart",
      "Status": "Enabled",
      "Filter": {},
      "AbortIncompleteMultipartUpload": { "DaysAfterInitiation": 2 }
    },
    {
      "ID": "expire-old-versions",
      "Status": "Enabled",
      "Filter": {},
      "NoncurrentVersionExpiration": { "NoncurrentDays": 30 }
    }
  ]
}
EOF
for B in "$TB" "$LB"; do
  aws s3api put-bucket-lifecycle-configuration --profile $P --bucket "$B" --lifecycle-configuration file:///tmp/s3-lifecycle.json
done
```
- Hủy multipart dở dang sau 2 ngày.
- Xóa phiên bản cũ (noncurrent) sau 30 ngày.

Chỉ cho phép truy cập qua HTTPS (giống bucket dev hiện có, audit Bước 34 ngày 14/12/2026):
```bash
for B in "$TB" "$LB"; do
  cat > /tmp/s3-tls-only.json <<EOF
{
  "Version": "2012-10-17",
  "Statement": [{
    "Sid": "DenyInsecureTransport",
    "Effect": "Deny",
    "Principal": "*",
    "Action": "s3:*",
    "Resource": ["arn:aws:s3:::$B", "arn:aws:s3:::$B/*"],
    "Condition": { "Bool": { "aws:SecureTransport": "false", "aws:PrincipalIsAWSService": "false" } }
  }]
}
EOF
  aws s3api put-bucket-policy --profile $P --bucket "$B" --policy file:///tmp/s3-tls-only.json
done
```
- Statement chỉ có `Deny` nên **không** làm bucket thành public (BPA vẫn cho phép) và `get-bucket-policy-status` vẫn trả `IsPublic=False`.
- Presigned URL của Laravel dùng `https://` nên không bị ảnh hưởng.

**(11)(12) File:** `/tmp/s3-lifecycle.json`, `/tmp/s3-tls-only.json` (tạm). Ghi `<PROD_THUMBNAIL_BUCKET>=$TB`, `<PROD_LESSON_BUCKET>=$LB` vào Phụ lục I.

**(13) UI:** S3 → bucket → tab **Properties** (Versioning, Encryption, Tags), tab **Permissions** (BPA, Object Ownership), tab **Management** (Lifecycle).

**(14) Kết quả:** 2 bucket private, mã hóa, có versioning và lifecycle.

**(15) Kiểm tra:** Chạy lại các lệnh `get-*` của Bước 34 trên 2 bucket mới.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `BucketAlreadyExists` | Tên đã có người dùng | Tạo `SUFFIX` mới |
| `IllegalLocationConstraintException` | Region không khớp | Đảm bảo `--region` = `LocationConstraint` |

**(18) Chi phí:** S3 Standard $0.025/GB-tháng (Singapore, 50 TB đầu) + phí request + data transfer ra Internet (Phụ lục C). Versioning làm tăng dung lượng khi file bị ghi đè.

**(19) Rollback:** Bucket rỗng: `aws s3api delete-bucket --bucket <B>`. Bucket có versioning phải xóa hết mọi version trước (dùng Console → **Empty**).

**(20) Checklist:**
- [ ] 2 bucket production (BPA, BucketOwnerEnforced, SSE, versioning, tags)
- [ ] Lifecycle: abort multipart + noncurrent 30 ngày
- [ ] D13 ghi nhận

**(21) Câu hỏi:** Vì sao cần rule *AbortIncompleteMultipartUpload* cho Learnova?
<details><summary>Đáp án</summary>Video lên tới 500 MB được upload theo multipart. Nếu upload bị ngắt (mạng hoặc timeout), các phần đã tải lên vẫn nằm trong S3, bị tính phí nhưng không hiển thị như object bình thường. Rule này tự dọn chúng.</details>

---

### Bước 49 — Gắn quyền S3 tối thiểu cho IAM Role của EC2

**(2) Mục tiêu:** Laravel trên EC2 đọc, ghi và xóa được **đúng** 2 bucket production, không hơn.

**(3) Kiến thức nền:**
- `s3:ListBucket` áp dụng trên **bucket** (`arn:aws:s3:::bucket`), dùng cho kiểm tra tồn tại và liệt kê.
- `s3:GetObject`/`PutObject`/`DeleteObject` áp dụng trên **object** (`arn:aws:s3:::bucket/*`).
- `s3:PutObjectAcl`: code gửi `ACL: bucket-owner-full-control` khi upload. Một số trường hợp, IAM yêu cầu quyền này khi request có ACL header.
- **Presigned URL** được ký bằng credential của role, nên role **phải** có `s3:GetObject` thì URL mới hợp lệ.
- **Bucket policy** là *không cần thiết*: role trong cùng tài khoản đã đủ quyền qua IAM policy. Thêm bucket policy chỉ làm phức tạp thêm (YAGNI).

**(4) Tại sao:** Least privilege: nếu server bị chiếm, kẻ tấn công cũng không chạm được bucket dev hay backup.

**(5) Vị trí:** IAM ↔ Storage.

**(6) Điều kiện:** Bước 39, 48.

**(7) Công cụ:** AWS CLI.

**(8)(9)(10) Thao tác:**

`/tmp/policy-ec2-s3.json`:
```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "ListLearnovaProductionBuckets",
      "Effect": "Allow",
      "Action": ["s3:ListBucket", "s3:GetBucketLocation"],
      "Resource": [
        "arn:aws:s3:::<PROD_THUMBNAIL_BUCKET>",
        "arn:aws:s3:::<PROD_LESSON_BUCKET>"
      ]
    },
    {
      "Sid": "ReadWriteLearnovaProductionObjects",
      "Effect": "Allow",
      "Action": ["s3:GetObject", "s3:PutObject", "s3:PutObjectAcl", "s3:DeleteObject"],
      "Resource": [
        "arn:aws:s3:::<PROD_THUMBNAIL_BUCKET>/*",
        "arn:aws:s3:::<PROD_LESSON_BUCKET>/*"
      ]
    }
  ]
}
```
```bash
aws iam put-role-policy --profile learnova-admin --role-name learnova-ec2-role \
  --policy-name s3-learnova-production --policy-document file:///tmp/policy-ec2-s3.json
aws iam simulate-principal-policy --profile learnova-admin \
  --policy-source-arn arn:aws:iam::<AWS_ACCOUNT_ID>:role/learnova-ec2-role \
  --action-names s3:PutObject s3:GetObject \
  --resource-arns "arn:aws:s3:::<PROD_LESSON_BUCKET>/healthcheck/x" "arn:aws:s3:::<DEV_BUCKET>/x" \
  --query 'EvaluationResults[].{action:EvalActionName,resource:EvalResourceName,decision:EvalDecision}' --output table
```
`simulate-principal-policy` **mô phỏng** quyết định của IAM mà không cần gọi S3 thật. Kỳ vọng: `allowed` với bucket production, `implicitDeny` với bucket dev.

> Đối chiếu thêm: so sánh với policy mà permission set `learnova-dev`/`learnova-thumbnail-dev` đang dùng cho bucket dev. Nếu dev cần thêm action nào (ví dụ `s3:AbortMultipartUpload`, `s3:ListMultipartUploadParts` khi upload video lớn), hãy bổ sung tương ứng. **NOT VERIFIED**: chưa đọc được policy dev, vì phiên SSO hết hạn lúc audit.

**(11)(12) File:** `/tmp/policy-ec2-s3.json` (tạm).

**(13) UI:** IAM → Roles → `learnova-ec2-role` → Permissions → `s3-learnova-production`.

**(14) Kết quả:** Role có quyền trên đúng 2 bucket.

**(15) Kiểm tra:** Bảng `simulate` như kỳ vọng; kiểm tra thực tế ở Bước 51.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Upload video lớn lỗi `AccessDenied` khi `CompleteMultipartUpload` | Thiếu quyền multipart | Thêm `s3:AbortMultipartUpload`, `s3:ListMultipartUploadParts` (thuộc `PutObject` theo tài liệu AWS; kiểm tra log) |
| `exists()` trả false dù object có | Thiếu `s3:ListBucket` → S3 trả 403 thay vì 404 | Đã có trong policy |

**(18) Bảo mật:** Không dùng `s3:*`, không dùng `Resource: "*"`. Không thêm bucket policy công khai.

**(19) Rollback:** `aws iam delete-role-policy --role-name learnova-ec2-role --policy-name s3-learnova-production`.

**(20) Checklist:**
- [ ] Policy S3 đã gắn
- [ ] Simulate: production allowed, dev denied

**(21) Câu hỏi:** Vì sao `s3:ListBucket` và `s3:GetObject` có Resource khác nhau?
<details><summary>Đáp án</summary><code>ListBucket</code> là thao tác trên chính bucket (ARN không có <code>/*</code>), còn <code>GetObject</code> là thao tác trên object bên trong (ARN <code>bucket/*</code>). Ghi sai Resource thì IAM sẽ từ chối.</details>

---

### Bước 50 — CORS, Presigned URL, video streaming và HTTP Range Requests

**(2) Mục tiêu:** Hiểu cách Learnova phát video và tài liệu từ S3 private, và quyết định có cần CORS không.

**(3) Kiến thức nền:**
- **Presigned URL** là URL kèm chữ ký và thời hạn (`X-Amz-Expires`). Ai có URL thì truy cập được object cho tới khi URL hết hạn. Learnova cấu hình TTL bằng `LESSON_VIDEO_URL_TTL_SECONDS=900` (15 phút) và `LESSON_DOCUMENT_URL_TTL_SECONDS=300` (5 phút).
- **HTTP Range Request** (`Range: bytes=0-1023` → `206 Partial Content`): trình duyệt dùng để tua video mà không phải tải cả file. S3 hỗ trợ Range với presigned URL.
- **Luồng thực tế trong code (đã đọc khi audit):**
  - `resources/js/video-player.js` gọi `fetch(this.mediaUrlEndpoint)`, một endpoint **cùng origin** của Laravel, để lấy URL. Sau đó thẻ `<video>` tải video trực tiếp từ URL đó.
  - `LessonAssetStorage::temporaryUrl()` tạo presigned URL; `LessonAssetStorage::streamRange()` có thể **proxy** video qua PHP, kèm `Accept-Ranges: bytes`.
  - `CourseThumbnailStorage` mặc định `COURSE_THUMBNAIL_DELIVERY=stream` (Laravel đọc S3 rồi trả ảnh).
- **CORS** chỉ cần khi JavaScript (fetch/XHR) hoặc `<video crossorigin>` gọi **trực tiếp** sang domain S3. Thẻ `<video src>` và `<img src>` thông thường **không cần CORS**. Upload đi qua Laravel/Livewire (server → S3), không phải trình duyệt → S3, nên cũng không cần CORS.
- **Kết luận (PROPOSED D14):** **Không cấu hình CORS** trên bucket production. Chỉ thêm khi kiểm thử ở Bước 51/55 thấy lỗi CORS trong DevTools.

**(4) Tại sao:** Cấu hình CORS thừa là mở rộng bề mặt truy cập không cần thiết.

**(5) Vị trí:** Storage ↔ Browser.

**(6) Điều kiện:** Bước 48–49.

**(7) Công cụ:** Đọc code, DevTools.

**(8)(9)(10) Thao tác — đọc code để tự kiểm chứng:**
```bash
grep -n "mediaUrlEndpoint\|crossorigin\|crossOrigin" resources/js/video-player.js
grep -n "function temporaryUrl\|function streamRange\|Accept-Ranges\|Content-Range" app/Services/LessonAssetStorage.php
grep -rn "lesson.*asset\|media-url\|mediaUrl" routes/web.php
```
Lần theo route → controller → service để xác định học viên nhận **presigned URL** hay video **proxy qua PHP**.

> **Lưu ý vận hành:** báo cáo audit (L.3 #9) ghi nhận `lessonAsset()` proxy video S3 qua PHP-FPM. Nếu học viên phát video qua đường proxy, mỗi lượt xem sẽ chiếm một worker PHP-FPM (mặc định chỉ có 5) và tạo data transfer S3 → EC2 → Internet. Với MVP thì chấp nhận được. Đây là **technical debt** cần báo người phụ trách module trước khi có nhiều người dùng; **không** tự sửa trong phạm vi CI/CD.

Nếu sau này thật sự cần CORS, ví dụ khi bật `crossorigin` cho phụ đề, tạo file mẫu (chưa áp dụng):
```json
{
  "CORSRules": [
    {
      "AllowedOrigins": ["https://<DOMAIN>"],
      "AllowedMethods": ["GET", "HEAD"],
      "AllowedHeaders": ["Range"],
      "ExposeHeaders": ["Content-Range", "Accept-Ranges", "Content-Length", "ETag"],
      "MaxAgeSeconds": 3000
    }
  ]
}
```
Chỉ cho phép origin của Learnova, chỉ GET/HEAD, và chỉ header `Range`.

**(11)(12) File:** Không áp dụng (chưa cấu hình CORS).

**(13) UI:** Không có.

**(14) Kết quả:** Có kết luận rõ ràng: học viên nhận presigned URL hay proxy; không cần CORS.

**(15) Kiểm tra:** Bước 51 và Bước 55 (DevTools → Network → request video có trạng thái `206`).

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Video không tua được | Thiếu `206`/`Accept-Ranges` | Kiểm tra Range ở Bước 51 |
| `403 Request has expired` | Presigned URL quá TTL | Player gọi lại endpoint để lấy URL mới (đã có `mediaUrlEndpoint`) |
| `SignatureDoesNotMatch` | Đồng hồ server lệch | `timedatectl` (Ubuntu đồng bộ NTP mặc định) |

**(18) Bảo mật / chi phí:** URL bị chia sẻ cho người khác chỉ dùng được trong TTL. Data transfer ra Internet tính phí theo GB (Phụ lục C), và video là thành phần tốn băng thông nhất. CloudFront/HLS **không** triển khai cho MVP.

**(19) Rollback:** Nếu đã thêm CORS: `aws s3api delete-bucket-cors --bucket <B>`.

**(20) Checklist:**
- [ ] Đã lần theo luồng phát video trong code
- [ ] D14 (không CORS) đã ghi nhận
- [ ] Đã ghi technical debt về proxy video

**(21) Câu hỏi:** Vì sao `<video src="presigned-url">` không cần CORS còn `fetch(presigned-url)` thì cần?
<details><summary>Đáp án</summary>Trình duyệt cho phép tải media "đơn giản" từ origin khác (giống <code>&lt;img&gt;</code>) nhưng không cho JavaScript đọc nội dung. <code>fetch</code> cho phép JS đọc response, nên trình duyệt áp dụng chính sách same-origin và yêu cầu header CORS từ S3.</details>

---

### Bước 51 — Kiểm thử S3 từ container production

**(2) Mục tiêu:** Chứng minh bằng thực tế: upload, kiểm tra tồn tại, presigned URL, Range 206, URL hết hạn và truy cập trực tiếp bị chặn.

**(3) Kiến thức nền:** `php artisan tinker --execute` chạy một đoạn PHP trong ngữ cảnh ứng dụng, dùng **chính** config và credential chain của production.

**(4) Tại sao:** S3 là phần chưa thể kiểm chứng được ở Bước 30 (máy cá nhân không có Instance Profile).

**(5) Vị trí:** Storage.

**(6) Điều kiện:** Bước 47–49; `.env.production` có tên bucket production.

**(7) Công cụ:** tinker, curl.

**(8)(9)(10) Thao tác** (trên **EC2**):
```bash
cd /opt/learnova
C=(docker compose --project-name learnova --project-directory /opt/learnova -f docker-compose.prod.yml --env-file release.env)
"${C[@]}" run --rm --no-deps app php artisan tinker --execute '
$d = Storage::disk("lesson_assets_s3");
var_dump($d->put("healthcheck/ping.txt", str_repeat("L", 4096)));
var_dump($d->exists("healthcheck/ping.txt"));
echo $d->temporaryUrl("healthcheck/ping.txt", now()->addMinutes(2)), PHP_EOL;
'
```
- `put` trả `true` nếu upload thành công (credential từ IMDS).
- `exists` trả `true`.
- `temporaryUrl` in ra presigned URL có hạn 2 phút.

Kiểm tra URL (trên EC2 hoặc máy của bạn):
```bash
URL='<DÁN_PRESIGNED_URL>'
curl -s -o /dev/null -w 'full=%{http_code}\n' "$URL"
curl -s -o /dev/null -w 'range=%{http_code}\n' -H 'Range: bytes=0-1023' "$URL"
curl -s -o /dev/null -w 'unsigned=%{http_code}\n' "https://<PROD_LESSON_BUCKET>.s3.<AWS_REGION>.amazonaws.com/healthcheck/ping.txt"
sleep 130; curl -s -o /dev/null -w 'expired=%{http_code}\n' "$URL"
```
Kỳ vọng `full=200`, `range=206`, `unsigned=403`, `expired=403`.

Lặp lại với disk thumbnail rồi dọn dẹp:
```bash
"${C[@]}" run --rm --no-deps app php artisan tinker --execute '
$t = Storage::disk("course_thumbnails_s3");
var_dump($t->put("healthcheck/ping.txt", "ok"));
var_dump($t->exists("healthcheck/ping.txt"));
Storage::disk("lesson_assets_s3")->delete("healthcheck/ping.txt");
$t->delete("healthcheck/ping.txt");
'
```

**(11)(12) File:** Không có.

**(13) UI:** S3 → bucket → thấy (rồi không còn thấy) `healthcheck/ping.txt`; tab Versions hiện *delete marker* (do bật versioning).

**(14) Kết quả:** 200 / 206 / 403 / 403 như kỳ vọng.

**(15) Kiểm tra:** Ghi 4 mã HTTP vào Phụ lục G (mục S3).

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `Error retrieving credentials from the instance profile metadata service` | Hop limit = 1, hoặc chưa gắn profile | Bước 40, mục lỗi |
| `AccessDenied` khi `put` | Policy S3 thiếu hoặc sai tên bucket | Bước 49 |
| `PermanentRedirect` | Region của bucket khác `AWS_DEFAULT_REGION` | Đồng bộ region |
| `unsigned=200` | **Bucket đang public!** | Dừng lại, bật lại BPA (Bước 48) |

**(18) Bảo mật:** `unsigned` **bắt buộc** phải là 403. Đây là bằng chứng bucket không bị public ngoài ý muốn.

**(19) Rollback:** Xóa object thử (đã có trong lệnh).

**(20) Checklist:**
- [ ] put/exists OK trên cả 2 disk
- [ ] 200 / 206 / 403 / 403
- [ ] Đã dọn object thử

**(21) Câu hỏi:** Mã `206` chứng minh điều gì cho video player?
<details><summary>Đáp án</summary>S3 trả về đúng đoạn byte được yêu cầu, nên trình duyệt tua được video mà chỉ tải phần cần thiết, không phải tải lại toàn bộ file 500 MB.</details>

---

<a id="phase-11"></a>
## PHASE 11 — Manual Deployment

### Bước 52 — Deploy thủ công lần đầu (từng lệnh)

**(2) Mục tiêu:** Tự tay thực hiện từng bước mà `deploy.sh` sẽ tự động hóa, để hiểu trọn vẹn quy trình.

**(3) Kiến thức nền:** Thứ tự: login ECR → pull → (DB healthy) → chuẩn bị storage → migrate → up → optimize → health check.

**(4) Tại sao:** Phải hiểu quy trình thủ công trước, rồi mới tự động hóa được nó một cách đúng đắn.

**(5) Vị trí:** Deploy.

**(6) Điều kiện:** Phase 8–10 hoàn tất; `<MAIN_SHA>` có image trên ECR (Bước 38); **bạn phê duyệt lần deploy đầu tiên (D15)**.

**(7) Công cụ:** SSM session, Docker Compose.

**(8)(9)(10) Thao tác** (trên **EC2**, `sudo -i`):
```bash
cd /opt/learnova
sed -i 's/^IMAGE_TAG=.*/IMAGE_TAG=<MAIN_SHA>/' release.env
source release.env
export COMPOSE_PROFILES
C=(docker compose --project-name learnova --project-directory /opt/learnova -f docker-compose.prod.yml --env-file release.env)

aws ecr get-login-password --region "$AWS_REGION" | docker login --username AWS --password-stdin "$ECR_REGISTRY"
"${C[@]}" pull app web
"${C[@]}" up -d --wait db            # bỏ qua nếu dùng RDS
"${C[@]}" run --rm --no-deps app bash -c 'mkdir -p storage/framework/{cache/data,sessions,views} storage/logs storage/app/public storage/app/private && chown -R www-data:www-data storage'
"${C[@]}" run --rm --no-deps app php artisan migrate --force --no-interaction
"${C[@]}" up -d app web
"${C[@]}" exec -T -u www-data app php artisan optimize
"${C[@]}" ps
curl -fsS -o /dev/null -w '%{http_code}\n' http://127.0.0.1/up
echo "$(date -u +%FT%TZ) OK $IMAGE_TAG (manual first deploy)" >> /opt/learnova/releases.log
```
Mỗi lệnh tương ứng một khối trong `deploy.sh` (xem giải thích ở Bước 29). `releases.log` ghi lại lịch sử phiên bản đã deploy.

**(11)(12) File:** `/opt/learnova/release.env` (`IMAGE_TAG`), `/opt/learnova/releases.log`.

**(13) UI:** Không có.

**(14) Kết quả:** `ps` hiện `app` Up, `web` Up (healthy), `db` healthy; `/up` = 200.

**(15) Kiểm tra:** Từ **máy bạn**: `curl -I http://<EC2_PUBLIC_IP>/up` → `HTTP/1.1 200 OK`.

**(16)(17) Lỗi:** Xem Phụ lục H, mục "Deploy".

**(18) Bảo mật:** **Ngay khi lệnh `up -d web` chạy xong, website đã công khai trên Internet** qua HTTP (chưa mã hóa). Không nhập mật khẩu thật qua HTTP trên mạng công cộng cho tới khi có HTTPS (Phase 13).

**(19) Rollback:** `"${C[@]}" stop web` để ngừng phục vụ ra Internet ngay lập tức.

**(20) Checklist:**
- [ ] D15 phê duyệt
- [ ] Containers chạy; `/up` 200 từ Internet
- [ ] `releases.log` có dòng đầu tiên

**(21) Câu hỏi:** Từ thời điểm nào người ngoài có thể truy cập Learnova?
<details><summary>Đáp án</summary>Ngay khi container <code>web</code> publish cổng 80 và Security Group cho phép 0.0.0.0/0:80. Vì vậy mọi cấu hình bảo mật (<code>APP_DEBUG=false</code>, không có tài khoản demo) phải sẵn sàng <em>trước</em> lệnh <code>up</code>.</details>

---

### Bước 53 — Tạo tài khoản Admin đầu tiên (không dùng demo seeder)

**(2) Mục tiêu:** Có một tài khoản admin thật với mật khẩu mạnh; production không có tài khoản demo nào.

**(3) Kiến thức nền:**
- `LearnovaDemoSeeder` tạo tài khoản demo với mật khẩu công khai trong tài liệu, nên **cấm** chạy trên production. Seeder này cũng cần Faker (dev dependency), vốn không có trong image release.
- Model `User` có `role` và `status` **không nằm trong `$fillable`**, nên phải dùng `forceFill`.
- Theo commit trên `main`, đăng ký mới mặc định có `role=student`, `status=active`.

**(4) Tại sao:** Cần admin để duyệt khóa học, quản lý người dùng.

**(5) Vị trí:** Khởi tạo dữ liệu production.

**(6) Điều kiện:** Bước 52. Xác nhận với **người phụ trách Admin/Auth** rằng cách tạo admin dưới đây đủ trường dữ liệu (**NOT VERIFIED**).

**(7) Công cụ:** Trình duyệt, tinker.

**(8)(9)(10) Thao tác:**
1. Trên trình duyệt: `http://<EC2_PUBLIC_IP>/register` → đăng ký bằng email quản trị thật `<ADMIN_EMAIL>` và mật khẩu mạnh (trình quản lý mật khẩu). Nhờ cách này, mật khẩu **không** đi qua terminal.
2. Nâng quyền thành admin (trên **EC2**):
```bash
"${C[@]}" exec -T app php artisan tinker --execute '
$u = App\Models\User::where("email", "<ADMIN_EMAIL>")->firstOrFail();
$u->forceFill(["role" => App\Models\User::ROLE_ADMIN, "status" => App\Models\User::STATUS_ACTIVE])->save();
echo $u->id, " ", $u->role, " ", $u->status, PHP_EOL;
'
```
- `firstOrFail` báo lỗi nếu email không tồn tại, tránh nâng quyền nhầm người.
- `forceFill` bỏ qua `$fillable` một cách có chủ đích, chỉ cho đúng 2 trường.
3. Đăng xuất rồi đăng nhập lại ở `/login` → được chuyển tới `/admin`.

**(11)(12) File:** Không có.

**(13) UI:** `/register`, `/login`, `/admin`.

**(14) Kết quả:** Truy cập được `/admin`.

**(15) Kiểm tra:**
```bash
"${C[@]}" exec -T app php artisan tinker --execute 'echo App\Models\User::where("role","admin")->count(), PHP_EOL;'
```
Kết quả = 1.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Đăng nhập xong vẫn vào trang học viên | Session cũ | Đăng xuất, xóa cookie |
| `/admin` 403 | Admin cần thêm quyền hoặc trường dữ liệu | Hỏi người phụ trách Admin |

**(18) Bảo mật:** Sau khi tạo admin, cân nhắc xem có cần đóng đăng ký công khai trong giai đoạn demo không. Đây là quyết định nghiệp vụ của nhóm, **không tự đổi**. Blocker B6 (thiếu throttle `/login`, `/register`) làm tăng rủi ro brute-force.

**(19) Rollback:** `forceFill(["role" => "student"])`.

**(20) Checklist:**
- [ ] Admin thật tạo xong, không có tài khoản demo
- [ ] Mật khẩu lưu trong trình quản lý mật khẩu

**(21) Câu hỏi:** Vì sao không tạo admin bằng `Hash::make('...')` trong tinker?
<details><summary>Đáp án</summary>Mật khẩu sẽ xuất hiện trong lịch sử lệnh, log của SSM session và lịch sử của PsySH. Đăng ký qua form web rồi nâng quyền giúp mật khẩu chỉ đi qua trình duyệt (nên dùng HTTPS).</details>

---

### Bước 54 — Smoke test và đọc logs

**(2) Mục tiêu:** Xác nhận app hoạt động và biết đọc log khi có sự cố.

**(3) Kiến thức nền:**
- `LOG_CHANNEL=stderr` đẩy log Laravel ra stderr; php-fpm image ghi lại output của worker, nên `docker compose logs app` thấy được log.
- Log Nginx (`access`/`error`) của image `nginx:alpine` được symlink ra stdout/stderr.
- ⚠️ **Không chạy k6 hay Newman (request VNPay IPN) vào production.** Blocker B4 khiến IPN ghi vào bảng `payment_notifications` *trước khi* xác thực HMAC, nên test tải sẽ tạo rác trong DB thật. k6/Newman đã chạy trong CI trên container cô lập là đủ.

**(4) Tại sao:** Smoke test là bằng chứng "deploy thành công", còn log là công cụ chẩn đoán số 1.

**(5) Vị trí:** Sau deploy.

**(6) Điều kiện:** Bước 52–53.

**(7) Công cụ:** curl, docker compose logs.

**(8)(9)(10) Thao tác** (từ **máy bạn**):
```bash
BASE=http://<EC2_PUBLIC_IP>
for path in /up /login /courses; do
  printf '%-10s ' "$path"; curl -s -o /dev/null -w '%{http_code} %{time_total}s\n' "$BASE$path"
done
CSS=$(curl -s "$BASE/login" | grep -oE '/build/assets/app-[^"]+\.css' | head -1)
curl -s -o /dev/null -w "css $CSS %{http_code}\n" "$BASE$CSS"
curl -sI "$BASE/login" | grep -iE '^(server|x-powered-by|set-cookie):'
```
- Vòng lặp kiểm tra mã HTTP và thời gian phản hồi của 3 trang công khai.
- Tìm file CSS trong HTML rồi tải về, để kiểm tra asset (manifest khớp giữa `web` và `app`).
- Header `Set-Cookie` phải có `HttpOnly` (mặc định của Laravel). `X-Powered-By` không nên lộ phiên bản PHP; nếu có, ghi nhận là việc hardening sau này.

Trên **EC2**:
```bash
"${C[@]}" logs --since=10m --tail=100 app
"${C[@]}" logs --since=10m --tail=100 web
"${C[@]}" exec -T app php artisan about --only=environment,cache,drivers
docker stats --no-stream
df -h / && free -h
```
- `about` xác nhận `Environment: production`, `Debug Mode: OFF`, `Config: CACHED`, `Routes: CACHED`, `Views: CACHED`, Session `database`, Cache `database`.
- `docker stats` cho biết RAM và CPU từng container.

**(11)(12) File:** Không có.

**(13) UI:** Trình duyệt: `/`, `/courses`, `/login`. DevTools → Console không có lỗi; Network không có 404.

**(14) Kết quả:** Tất cả 200; `Debug Mode OFF`; cache đã bật.

**(15) Kiểm tra:** Truy cập `$BASE/khong-ton-tai` → trang 404 **không** có stack trace.

**(16)(17) Lỗi:** Phụ lục H.

**(18) Bảo mật:** Tuyệt đối không bật `APP_DEBUG=true` trên production để debug. Hãy đọc log.

**(19) Rollback:** Bước 71.

**(20) Checklist:**
- [ ] `/up`, `/login`, `/courses`, CSS: 200
- [ ] `about`: production, debug OFF, config/route/view cached
- [ ] Không có stack trace ở trang lỗi
- [ ] Đã đọc được log app và web

**(21) Câu hỏi:** Vì sao không chạy lại k6 load test vào production?
<details><summary>Đáp án</summary>Script k6 gọi endpoint VNPay IPN. Do blocker B4, mỗi request đều ghi một dòng vào <code>payment_notifications</code> trước khi kiểm HMAC, làm bẩn dữ liệu thật. Ngoài ra, test tải trên máy 2 GB còn gây gián đoạn cho người dùng thật.</details>

---

### Bước 55 — Kiểm thử chức năng theo vai trò trên production

**(2) Mục tiêu:** Xác nhận các luồng nghiệp vụ chính chạy đúng trên hạ tầng thật (S3, MySQL, session database).

**(3) Kiến thức nền:** Kiểm thử chấp nhận thủ công (manual acceptance) dùng tài khoản **thật nhưng chỉ phục vụ kiểm thử**, ví dụ `qa-student@...`, `qa-instructor@...`. Đây không phải tài khoản demo có mật khẩu công khai. Sau khi kiểm thử xong, khóa hoặc xóa các tài khoản này.

**(4) Tại sao:** Unit/feature test chạy với `Storage::fake()` và MySQL CI, chưa chạm tới S3 thật hay IMDS.

**(5) Vị trí:** Acceptance.

**(6) Điều kiện:** Bước 54. Tạo 1 tài khoản instructor QA (đăng ký rồi nâng quyền như Bước 53, với `ROLE_INSTRUCTOR`).

**(7) Công cụ:** Trình duyệt (DevTools mở sẵn).

**(8) Kịch bản** (đánh dấu khi pass, ghi bằng chứng vào Phụ lục G):

| # | Vai trò | Kịch bản | Kỳ vọng |
|---|---|---|---|
| F1 | Instructor | Tạo khóa học, upload thumbnail | Thumbnail hiển thị; object xuất hiện trong `<PROD_THUMBNAIL_BUCKET>` |
| F2 | Instructor | Tạo chương/bài, upload video (thử ~100 MB, sau đó ~500 MB) | Upload thành công; không 413/504; object trong `<PROD_LESSON_BUCKET>` |
| F3 | Instructor | Upload PDF tài liệu | Thành công |
| F4 | Instructor | Gửi duyệt khóa học | Trạng thái pending |
| F5 | Admin | Duyệt khóa học | Published. ⚠️ **Không bấm Save ở trang edit khóa học** (blocker B1 sẽ xóa thumbnail) |
| F6 | Student | Xem `/courses`, chi tiết khóa học | Thumbnail hiển thị |
| F7 | Student | Đăng ký học | ⚠️ Blocker B3: CTA chưa nối backend. Ghi **BLOCKED** |
| F8 | Student | Học bài video: tua, xem ≥ 90%, hoàn thành | DevTools → Network: request video `206`; tiến độ được lưu |
| F9 | Student | Mở PDF | Mở được; URL hết hạn sau 5 phút |
| F10 | Payment | Thanh toán VNPay **sandbox** | Chỉ thực hiện nếu đã cấu hình sandbox (Q6) và đã có callback URL (Phase 13). Nếu không: **NOT VERIFIED** |
| F11 | Tất cả | Đăng xuất/đăng nhập lại sau khi redeploy | Session không mất (`SESSION_DRIVER=database`) |

**(9)(10) Câu lệnh hỗ trợ** (trên **EC2**, xem object vừa upload):
```bash
aws s3 ls "s3://<PROD_LESSON_BUCKET>/" --recursive --human-readable | tail -5
```

**(11)(12) File:** Không có.

**(13) UI:** Như bảng trên.

**(14) Kết quả:** F1–F6, F8, F9, F11 pass; F7, F10 ghi trạng thái đúng sự thật (BLOCKED / NOT VERIFIED).

**(15) Kiểm tra:** Mỗi dòng có ảnh chụp hoặc mã HTTP làm bằng chứng.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Upload video `413 Request Entity Too Large` | Nginx `client_max_body_size` | Đã là 520M trong `app.conf`; kiểm tra image `web` đúng tag |
| Upload video `504 Gateway Timeout` | Upload quá 300 giây (`fastcgi_read_timeout`) | Mạng chậm; thử lại với file nhỏ hơn; ghi nhận giới hạn |
| Livewire upload lỗi `The upload failed` | Disk đầy hoặc quyền `storage/app/private/livewire-tmp` | `df -h`; chạy lại lệnh `chown` |
| Thumbnail Admin hỏng | Blocker B1 | Ghi nhận; báo người phụ trách Admin |

**(18) Bảo mật / chi phí:** Video thử nghiệm làm tăng dung lượng S3 và data transfer. Xóa sau khi xong.

**(19) Rollback:** Xóa dữ liệu thử nghiệm qua UI hoặc bằng tay. **Không** dùng `migrate:fresh`.

**(20) Checklist:**
- [ ] Bảng F1–F11 đã điền trạng thái và bằng chứng
- [ ] Tài khoản QA được khóa hoặc xóa sau kiểm thử

**(21) Câu hỏi:** Vì sao F7 và F10 không được đánh dấu VERIFIED dù toàn bộ hạ tầng đã chạy?
<details><summary>Đáp án</summary>Vì chúng phụ thuộc vào nghiệp vụ chưa hoàn thiện (B3: CTA chưa nối backend) hoặc cấu hình bên ngoài (VNPay sandbox, callback URL công khai). Hạ tầng đúng không có nghĩa là chức năng đúng. Chỉ đánh dấu VERIFIED khi có bằng chứng thực tế.</details>

---

<a id="phase-12"></a>
## PHASE 12 — Continuous Deployment Pipeline

> Giai đoạn đầu dùng **Continuous Delivery**: bạn bấm **Run workflow** để deploy một SHA đã pass CI. Chỉ bật **Continuous Deployment** (tự deploy sau mỗi lần merge) khi đã ổn định và nhóm phê duyệt (D16).

### Bước 56 — IAM Role deploy (OIDC) và SSM Document `Learnova-Deploy` (least privilege)

**(2) Mục tiêu:** GitHub Actions chỉ được làm **đúng một việc** trên server: chạy `/opt/learnova/deploy.sh <SHA>`.

**(3) Kiến thức nền:**
- **SSM Run Command** gửi lệnh tới SSM Agent trên EC2. Document có sẵn `AWS-RunShellScript` cho phép chạy **bất kỳ lệnh nào** với quyền root, quá rộng.
- **Custom SSM Document** với tham số có `allowedPattern` (regex): chỉ chạy được `deploy.sh` kèm tham số là SHA hợp lệ. Đây là least privilege ở mức lệnh.
- So sánh các phương thức deploy:

  | Phương thức | Ưu | Nhược | Kết luận |
  |---|---|---|---|
  | SSH từ GitHub Actions | Đơn giản, phổ biến | Phải mở cổng 22 + lưu private key trong GitHub Secrets (secret dài hạn) | Không chọn |
  | **SSM Run Command + OIDC** | Không mở cổng, không có secret dài hạn, có log trong AWS | Thêm một khái niệm cần học | **PROPOSED (D17)** |
  | AWS CodeDeploy | Có chiến lược deploy, rollback | Cần agent, appspec, thêm dịch vụ | Quá mức cần thiết cho MVP |
  | ECS deployment | Rolling update gốc | Cần ECS (phương án C) | Hướng nâng cấp |

**(4) Tại sao:** Nếu workflow bị chiếm quyền, kẻ tấn công cũng chỉ deploy được một image **đã có** trên ECR.

**(5) Vị trí:** Cầu nối CD → Server.

**(6) Điều kiện:** Phase 11 thành công (deploy.sh đã chạy tay được); Bước 35.

**(7) Công cụ:** AWS CLI.

**(8)(9)(10) Thao tác:**

1) SSM Document — `/tmp/ssm-learnova-deploy.json`:
```json
{
  "schemaVersion": "2.2",
  "description": "Deploy a CI-verified Learnova image tag on the production host.",
  "parameters": {
    "ImageTag": {
      "type": "String",
      "description": "40-character git commit SHA that passed CI on main.",
      "allowedPattern": "^[0-9a-f]{40}$"
    }
  },
  "mainSteps": [
    {
      "action": "aws:runShellScript",
      "name": "deploy",
      "inputs": {
        "timeoutSeconds": "900",
        "runCommand": ["/opt/learnova/deploy.sh {{ ImageTag }}"]
      }
    }
  ]
}
```
- `allowedPattern`: SSM **từ chối** ngay mọi giá trị không phải SHA 40 ký tự (chặn injection kiểu `abc; rm -rf /`).
- `timeoutSeconds 900`: tối đa 15 phút.

```bash
P=learnova-admin; R=<AWS_REGION>
aws ssm create-document --profile $P --region $R --name Learnova-Deploy \
  --document-type Command --document-format JSON --content file:///tmp/ssm-learnova-deploy.json
aws ssm describe-document --profile $P --region $R --name Learnova-Deploy --query 'Document.{status:Status,version:DocumentVersion}'
```

2) Role `learnova-gha-deploy` — trust `/tmp/trust-deploy.json`:
```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Principal": { "Federated": "arn:aws:iam::<AWS_ACCOUNT_ID>:oidc-provider/token.actions.githubusercontent.com" },
      "Action": "sts:AssumeRoleWithWebIdentity",
      "Condition": {
        "StringEquals": {
          "token.actions.githubusercontent.com:aud": "sts.amazonaws.com",
          "token.actions.githubusercontent.com:sub": "repo:tienes607/Learnova:environment:production"
        }
      }
    }
  ]
}
```
Khi job khai báo `environment: production`, claim `sub` có dạng `repo:<owner>/<repo>:environment:production`. Như vậy **chỉ** job chạy trong environment `production` mới assume được role này.

Permission `/tmp/policy-deploy.json`:
```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "RunOnlyTheLearnovaDeployDocumentOnTheProductionInstance",
      "Effect": "Allow",
      "Action": "ssm:SendCommand",
      "Resource": [
        "arn:aws:ssm:<AWS_REGION>:<AWS_ACCOUNT_ID>:document/Learnova-Deploy",
        "arn:aws:ec2:<AWS_REGION>:<AWS_ACCOUNT_ID>:instance/<EC2_INSTANCE_ID>"
      ]
    },
    {
      "Sid": "ReadCommandResults",
      "Effect": "Allow",
      "Action": ["ssm:GetCommandInvocation", "ssm:ListCommandInvocations"],
      "Resource": "*"
    },
    {
      "Sid": "VerifyImagesExist",
      "Effect": "Allow",
      "Action": "ecr:DescribeImages",
      "Resource": [
        "arn:aws:ecr:<AWS_REGION>:<AWS_ACCOUNT_ID>:repository/learnova-app",
        "arn:aws:ecr:<AWS_REGION>:<AWS_ACCOUNT_ID>:repository/learnova-web"
      ]
    }
  ]
}
```
- `ssm:SendCommand` cần quyền trên **cả** document **lẫn** instance. Ở đây giới hạn đúng 1 document và 1 instance.
- `GetCommandInvocation`/`ListCommandInvocations` không hỗ trợ giới hạn theo resource nên dùng `*`. Đây là quyền **chỉ đọc** kết quả lệnh.
- `ecr:DescribeImages`: kiểm tra image tồn tại trước khi deploy.

```bash
aws iam create-role --profile $P --role-name learnova-gha-deploy \
  --assume-role-policy-document file:///tmp/trust-deploy.json --max-session-duration 3600
aws iam put-role-policy --profile $P --role-name learnova-gha-deploy \
  --policy-name deploy-learnova --policy-document file:///tmp/policy-deploy.json
gh variable set AWS_DEPLOY_ROLE_ARN --repo tienes607/Learnova --body "arn:aws:iam::<AWS_ACCOUNT_ID>:role/learnova-gha-deploy"
gh variable set EC2_INSTANCE_ID --repo tienes607/Learnova --body "<EC2_INSTANCE_ID>"
gh variable set PRODUCTION_URL --repo tienes607/Learnova --body "http://<EC2_PUBLIC_IP>"
```
`PRODUCTION_URL` sẽ đổi thành `https://<DOMAIN>` sau Phase 13.

3) Thử gọi document bằng tay từ máy bạn (dùng quyền admin của bạn):
```bash
aws ssm send-command --profile $P --region $R --document-name Learnova-Deploy \
  --instance-ids <EC2_INSTANCE_ID> --parameters ImageTag=<CURRENT_MAIN_SHA> \
  --comment "manual test of Learnova-Deploy" --query Command.CommandId --output text
aws ssm send-command --profile $P --region $R --document-name Learnova-Deploy \
  --instance-ids <EC2_INSTANCE_ID> --parameters 'ImageTag=latest'
```
- Lệnh thứ nhất deploy lại SHA đang chạy. Việc này an toàn: `deploy.sh` vẫn pull, migrate (không có gì mới) và health check.
- Lệnh thứ hai **phải bị từ chối** với lỗi `InvalidParameters`, chứng minh `allowedPattern` có hiệu lực.

**(11)(12) File:** JSON tạm trong `/tmp`.

**(13) UI:** Systems Manager → **Documents** → *Owned by me* → `Learnova-Deploy`; **Run Command** → *Command history* → xem Output.

**(14) Kết quả:** Lệnh thử 1 `Success`; lệnh thử 2 bị từ chối.

**(15) Kiểm tra:**
```bash
aws ssm list-command-invocations --profile $P --region $R --details --max-items 1 \
  --query 'CommandInvocations[0].{status:Status,output:CommandPlugins[0].Output}'
```

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `InvalidInstanceId` | Instance chưa Online trong SSM | Bước 41 |
| Status `Failed` + `Permission denied` | `deploy.sh` thiếu quyền thực thi | `chmod 700 /opt/learnova/deploy.sh` |
| `InvalidParameters` với SHA hợp lệ | SHA viết hoa | Dùng chữ thường (`git rev-parse` luôn trả chữ thường) |

**(18) Bảo mật / chi phí:** Run Command loại cơ bản không tính phí. Role không làm được gì khác ngoài deploy một SHA.

**(19) Rollback:** `aws ssm delete-document --name Learnova-Deploy`; xóa role.

**(20) Checklist:**
- [ ] Document `Learnova-Deploy` có `allowedPattern`
- [ ] Role `learnova-gha-deploy` (sub = environment:production)
- [ ] Variables `AWS_DEPLOY_ROLE_ARN`, `EC2_INSTANCE_ID`, `PRODUCTION_URL`
- [ ] Test hợp lệ Success, test `latest` bị từ chối

**(21) Câu hỏi:** Vì sao không cấp `ssm:SendCommand` cho `AWS-RunShellScript`?
<details><summary>Đáp án</summary>Khi đó, ai assume được role (ví dụ qua một workflow bị chỉnh sửa) sẽ chạy được <em>bất kỳ</em> lệnh nào với quyền root trên server. Document riêng có <code>allowedPattern</code> giới hạn hành động chỉ còn "deploy một SHA".</details>

---

### Bước 57 — Viết workflow `deploy.yml`

**(2) Mục tiêu:** Workflow deploy có cổng kiểm tra CI, OIDC, SSM, health check, chống chạy chồng (concurrency) và báo lỗi rõ ràng.

**(3) Kiến thức nền:**
- **`workflow_dispatch` + `inputs`**: chạy thủ công kèm tham số.
- **`workflow_run`**: kích hoạt khi workflow khác (CI/CD) kết thúc. Dùng khi chuyển sang Continuous Deployment.
- **Environment**: gắn job với `production` (để có URL hiển thị, phê duyệt nếu gói GitHub hỗ trợ, và claim OIDC `environment:production`).
- **`concurrency` với `cancel-in-progress: false`**: lần deploy mới phải **đợi** lần trước xong, không hủy giữa chừng (hủy giữa lúc migrate rất nguy hiểm).

**(4) Tại sao:** Tự động hóa Phase 11 một cách an toàn và lặp lại được.

**(5) Vị trí:** CD.

**(6) Điều kiện:** Bước 56. Image của SHA cần deploy đã có trên ECR.

**(7) Công cụ:** Editor, `actionlint`.

**(8)(9)(10) Thao tác:**
```bash
git switch integration/learnova-complete && git pull --ff-only
git switch -c ci/deploy-workflow
```

**(11) File:** `.github/workflows/deploy.yml` (tạo mới).

**(12) Nội dung:**
```yaml
name: Deploy

on:
  workflow_dispatch:
    inputs:
      image_tag:
        description: "Full 40-character commit SHA on main that passed CI/CD"
        required: true
        type: string
  # Bật khi chuyển sang Continuous Deployment (D16):
  # workflow_run:
  #   workflows: ["CI/CD"]
  #   types: [completed]
  #   branches: [main]

permissions:
  contents: read

concurrency:
  group: learnova-deploy-production
  cancel-in-progress: false

jobs:
  gate:
    name: Verify the release candidate
    if: github.event_name == 'workflow_dispatch' || github.event.workflow_run.conclusion == 'success'
    runs-on: ubuntu-latest
    timeout-minutes: 5
    permissions:
      contents: read
      actions: read
    outputs:
      tag: ${{ steps.tag.outputs.tag }}
    steps:
      - name: Resolve and validate the image tag
        id: tag
        env:
          INPUT_TAG: ${{ inputs.image_tag || github.event.workflow_run.head_sha }}
        run: |
          set -euo pipefail
          if [[ ! "$INPUT_TAG" =~ ^[0-9a-f]{40}$ ]]; then
            echo "::error::image_tag must be a full lowercase 40-character commit SHA."
            exit 1
          fi
          echo "tag=$INPUT_TAG" >> "$GITHUB_OUTPUT"

      - name: Require a successful CI/CD push run on main for this commit
        env:
          GH_TOKEN: ${{ github.token }}
          TAG: ${{ steps.tag.outputs.tag }}
        run: |
          set -euo pipefail
          runs=$(gh api "repos/$GITHUB_REPOSITORY/actions/workflows/ci.yml/runs?head_sha=$TAG&branch=main&event=push&status=success" --jq '.total_count')
          if [[ "$runs" -lt 1 ]]; then
            echo "::error::Commit $TAG has no successful CI/CD run on main. Refusing to deploy."
            exit 1
          fi
          echo "CI/CD verified for $TAG ($runs successful run(s))."

  deploy:
    name: Deploy to production
    needs: gate
    runs-on: ubuntu-latest
    timeout-minutes: 20
    environment:
      name: production
      url: ${{ vars.PRODUCTION_URL }}
    permissions:
      contents: read
      id-token: write
    env:
      TAG: ${{ needs.gate.outputs.tag }}
      INSTANCE_ID: ${{ vars.EC2_INSTANCE_ID }}
    steps:
      - name: Authenticate to AWS with GitHub OIDC
        uses: aws-actions/configure-aws-credentials@v4
        with:
          role-to-assume: ${{ vars.AWS_DEPLOY_ROLE_ARN }}
          aws-region: ${{ vars.AWS_REGION }}

      - name: Require both images in Amazon ECR
        run: |
          set -euo pipefail
          aws sts get-caller-identity --query Arn --output text
          for repository in learnova-app learnova-web; do
            aws ecr describe-images --repository-name "$repository" --image-ids imageTag="$TAG" \
              --query 'imageDetails[0].imageDigest' --output text
          done

      - name: Run Learnova-Deploy on the production instance
        run: |
          set -euo pipefail
          command_id=$(aws ssm send-command \
            --document-name Learnova-Deploy \
            --instance-ids "$INSTANCE_ID" \
            --parameters "ImageTag=$TAG" \
            --comment "GitHub run $GITHUB_RUN_ID deploys $TAG" \
            --query Command.CommandId --output text)
          echo "SSM command: $command_id"
          status=Pending
          for _ in $(seq 1 90); do
            sleep 10
            status=$(aws ssm get-command-invocation --command-id "$command_id" --instance-id "$INSTANCE_ID" \
              --query Status --output text 2>/dev/null || echo Pending)
            case "$status" in
              Pending|InProgress|Delayed) continue ;;
              *) break ;;
            esac
          done
          aws ssm get-command-invocation --command-id "$command_id" --instance-id "$INSTANCE_ID" \
            --query StandardOutputContent --output text || true
          aws ssm get-command-invocation --command-id "$command_id" --instance-id "$INSTANCE_ID" \
            --query StandardErrorContent --output text >&2 || true
          if [[ "$status" != "Success" ]]; then
            echo "::error::Deployment of $TAG finished with status $status (deploy.sh may have rolled back)."
            exit 1
          fi

      - name: Public smoke test
        env:
          BASE_URL: ${{ vars.PRODUCTION_URL }}
        run: |
          set -euo pipefail
          curl --fail --silent --show-error --retry 10 --retry-delay 3 --retry-all-errors "$BASE_URL/up" --output /dev/null
          curl --fail --silent --show-error "$BASE_URL/login" --output /dev/null
          {
            echo "### Deployed"
            echo "- Commit: \`$TAG\`"
            echo "- URL: $BASE_URL"
          } >> "$GITHUB_STEP_SUMMARY"
```

**Giải thích từng khối:**
- `on.workflow_dispatch.inputs.image_tag`: bạn dán SHA khi bấm **Run workflow**. Khối `workflow_run` được comment lại cho giai đoạn Continuous Deployment.
- `permissions: contents: read` ở cấp workflow; mỗi job tự xin thêm đúng quyền nó cần.
- `concurrency ... cancel-in-progress: false`: không bao giờ hủy một lần deploy đang chạy.
- Job **`gate`**:
  - `if:` chạy khi dispatch tay, hoặc khi CI/CD kết thúc **thành công** (với `workflow_run`).
  - `INPUT_TAG: ${{ inputs.image_tag || github.event.workflow_run.head_sha }}`: lấy SHA từ input hoặc từ run CI.
  - Kiểm tra regex trên GitHub, trước cả `allowedPattern` của SSM (phòng thủ nhiều lớp).
  - **Cổng CI**: gọi GitHub API, đếm số run `ci.yml` **thành công**, sự kiện **push** trên **main** cho đúng SHA. Bằng 0 thì từ chối. Cổng này vẫn hoạt động khi repo **không có** branch protection (Bước 12-D).
  - `permissions.actions: read`: cần để đọc danh sách run của repo private.
- Job **`deploy`**:
  - `environment: production`: hiển thị URL, áp dụng quy tắc của environment, và tạo `sub = ...:environment:production` khớp với trust policy của Bước 56.
  - `id-token: write`: chỉ job này xin OIDC token.
  - "Require both images": `describe-images` lỗi (exit ≠ 0) nếu tag không tồn tại, khiến job dừng **trước** khi chạm vào server.
  - "Run Learnova-Deploy": gửi lệnh rồi **thăm dò (poll)** trạng thái mỗi 10 giây, tối đa 15 phút. In stdout/stderr của `deploy.sh` vào log GitHub. Mọi trạng thái khác `Success` (bao gồm `Failed` khi `deploy.sh` đã rollback) đều làm job **fail**.
  - "Public smoke test": kiểm tra từ Internet (`/up`, `/login`), rồi ghi tóm tắt vào Summary.

```bash
actionlint .github/workflows/deploy.yml
git add .github/workflows/deploy.yml
git commit -m "cd: add manual production deploy workflow (OIDC + SSM + CI gate + health check)"
git push -u origin ci/deploy-workflow
gh pr create --repo tienes607/Learnova --base integration/learnova-complete --head ci/deploy-workflow \
  --title "cd: production deploy workflow" --body "Xem docs/devops/LEARNOVA_CICD_STEP_BY_STEP.md Bước 56–60."
```
Workflow `workflow_dispatch` **chỉ xuất hiện** trong tab Actions khi file đã nằm trên **nhánh mặc định** (`main`). Vì vậy phải merge lên `main` (qua PR, theo D1) thì mới bấm Run được.

**(13) UI:** Không có (cho tới Bước 59).

**(14) Kết quả:** `actionlint` sạch; PR tạo thành công.

**(15) Kiểm tra:** Review YAML cùng nhóm.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Không thấy nút Run workflow | File chưa có trên `main` | Merge PR |
| `gh: Resource not accessible by integration (HTTP 403)` ở gate | Thiếu `actions: read` | Đã khai báo trong job `gate` |
| `Not authorized to perform sts:AssumeRoleWithWebIdentity` | Job thiếu `environment: production`, hoặc trust `sub` sai | Kiểm tra claim trong log |

**(18) Bảo mật:** Không có secret nào trong workflow. Chỉ dùng `vars.*` (ARN, ID, URL) và OIDC.

**(19) Rollback:** `git revert`. Xóa file workflow thì không ai deploy qua GitHub được nữa (server vẫn chạy bình thường).

**(20) Checklist:**
- [ ] `deploy.yml` đã viết, `actionlint` sạch
- [ ] Đã hiểu cổng CI, OIDC, SSM, polling, smoke test

**(21) Câu hỏi:** Vì sao cổng CI kiểm tra `event=push&branch=main` mà không chỉ kiểm tra SHA có run thành công?
<details><summary>Đáp án</summary>Run thành công trên một PR hay nhánh feature chưa chứng minh commit đó đã được merge vào <code>main</code> (đã qua review), và chỉ run push trên <code>main</code> mới chạy job <code>publish</code> đưa image lên ECR. Điều kiện này đảm bảo "chỉ deploy cái đã nằm trên main và đã qua CI".</details>

---

### Bước 58 — Cấu hình GitHub Environment `production` và cơ chế phê duyệt

**(2) Mục tiêu:** Mọi lần deploy production đều có bước **phê duyệt thủ công**.

**(3) Kiến thức nền:**
- **Environment** trong GitHub có thể có: *Required reviewers* (người phải bấm Approve), *Wait timer*, *Deployment branches* (chỉ nhánh nào được deploy), và *Environment secrets/variables*.
- **Tính khả dụng theo gói (NOT VERIFIED cho repo này):** theo tài liệu GitHub, một số quy tắc bảo vệ environment (đặc biệt là Required reviewers) với repo **private** chỉ có ở các gói trả phí. Repo đã có env `Testing`; hãy kiểm tra trực tiếp trên UI xem có mục Required reviewers không.

**(4) Tại sao:** Yêu cầu của dự án: "không tự động deploy production, ưu tiên manual approval".

**(5) Vị trí:** Cổng giữa Delivery và Deployment.

**(6) Điều kiện:** Quyền Admin repo (Bước 12).

**(7) Công cụ:** GitHub UI.

**(8) Thao tác trên UI:** Repo → **Settings** → **Environments** → **New environment** → `production` → **Configure**:
1. **Deployment branches and tags** → *Selected branches and tags* → thêm `main`. Workflow chạy từ nhánh khác sẽ không vào được environment này.
2. **Required reviewers** (nếu có) → thêm bạn và một thành viên tin cậy; bật *Prevent self-review* nếu nhóm có từ 2 người duyệt trở lên.
3. **Environment variables** (tùy chọn): có thể chuyển `PRODUCTION_URL`, `EC2_INSTANCE_ID` vào đây thay vì để ở cấp repo.

**Nếu không có Required reviewers (gói Free + private):**
- Phê duyệt chính là hành động **Run workflow** bằng tay (Continuous Delivery). Chỉ người được nhóm chỉ định mới bấm (quy ước, ghi trong README nhóm).
- Cổng CI ở job `gate` vẫn cưỡng chế điều kiện "SHA phải pass CI trên main".
- *Deployment branches* `main` (nếu có) chặn deploy từ nhánh khác.

**(9)(10) Câu lệnh kiểm tra:**
```bash
gh api repos/tienes607/Learnova/environments --jq '.environments[] | {name, protection_rules: [.protection_rules[]?.type]}'
```
Liệt kê environment và loại quy tắc bảo vệ đang bật (`required_reviewers`, `branch_policy`, `wait_timer`).

**(11)(12) File:** Không có.

**(13) UI:** Như mục (8).

**(14) Kết quả:** Environment `production` tồn tại, giới hạn nhánh `main`, có (hoặc không có) required reviewers, ghi đúng sự thật.

**(15) Kiểm tra:** Kết quả lệnh `gh api` ở trên.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Không thấy mục Required reviewers | Giới hạn theo gói | Dùng quy ước ở trên; ghi **BLOCKED** cho tính năng này |
| Deploy bị chặn "Branch is not allowed to deploy" | Chạy workflow từ nhánh khác `main` | Chọn `main` khi Run workflow |

**(18) Bảo mật:** Đừng để environment secrets chứa AWS key. OIDC đã thay thế việc đó.

**(19) Rollback:** Xóa hoặc sửa environment.

**(20) Checklist:**
- [ ] Environment `production` + deployment branch `main`
- [ ] Required reviewers bật **hoặc** ghi BLOCKED kèm quy ước thay thế

**(21) Câu hỏi:** Khác biệt giữa Continuous Delivery và Continuous Deployment trong cấu hình này nằm ở đâu?
<details><summary>Đáp án</summary>Delivery: <code>deploy.yml</code> chỉ có <code>workflow_dispatch</code>, nên con người quyết định khi nào deploy. Deployment: bật thêm trigger <code>workflow_run</code>, nên mỗi lần CI/CD trên <code>main</code> thành công sẽ tự deploy (vẫn qua gate và có thể qua required reviewers).</details>

---

### Bước 59 — Chạy CD lần đầu và xác minh deployment

**(2) Mục tiêu:** Deploy một SHA mới lên production hoàn toàn qua GitHub Actions.

**(3) Kiến thức nền:** **Release versioning**: mỗi lần deploy gắn với một SHA. Khi cần, gắn thêm Git tag `vX.Y.Z` cho SHA đó để dễ đọc.

**(4) Tại sao:** Đây là bằng chứng "CD hoạt động".

**(5) Vị trí:** Toàn bộ pipeline, từ đầu tới cuối.

**(6) Điều kiện:** `deploy.yml` đã có trên `main`; một commit mới trên `main` đã có `publish` xanh.

**(7) Công cụ:** GitHub UI hoặc `gh`.

**(8)(9)(10) Thao tác:**
```bash
SHA=$(gh api repos/tienes607/Learnova/commits/main --jq .sha)
echo "$SHA"
gh run list --repo tienes607/Learnova --workflow ci.yml --branch main --limit 3
gh workflow run deploy.yml --repo tienes607/Learnova --ref main -f image_tag="$SHA"
sleep 5
gh run watch --repo tienes607/Learnova "$(gh run list --repo tienes607/Learnova --workflow deploy.yml --limit 1 --json databaseId --jq '.[0].databaseId')"
```
- `commits/main --jq .sha` lấy SHA đầy đủ của `main`.
- `gh workflow run ... -f image_tag=` tương đương bấm **Run workflow** và điền input.
- `gh run watch` theo dõi trực tiếp đến khi xong.

Gắn tag phiên bản (Semantic Versioning, sau khi deploy thành công):
```bash
git fetch origin main
git tag -a v1.0.0 "$SHA" -m "Learnova v1.0.0 — first production release via CI/CD"
git push origin v1.0.0
```
`-a` tạo **annotated tag** (có người tạo, ngày, thông điệp). Push tag cần sự đồng ý của nhóm (D18).

**(11)(12) File:** Không có.

**(13) UI:** Actions → **Deploy** → **Run workflow** → Branch `main` → dán SHA → **Run**. Nếu có required reviewers: **Review deployments** → **Approve**. Xem Summary và URL environment.

**(14) Kết quả:** Run xanh. Trên server, `releases.log` có dòng `OK <SHA>`.

**(15) Kiểm tra:**
```bash
aws ssm start-session --profile learnova-admin --region <AWS_REGION> --target <EC2_INSTANCE_ID>
sudo tail -5 /opt/learnova/releases.log
sudo grep IMAGE_TAG /opt/learnova/release.env
```

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Gate: "no successful CI/CD run on main" | CI chưa xong hoặc fail | Đợi hoặc sửa CI |
| `describe-images ... ImageNotFoundException` | `publish` fail hoặc chưa chạy | Xem job `publish` |
| SSM `Failed` | `deploy.sh` lỗi (migrate/health) | Đọc stdout trong log GitHub; `releases.log` |
| Smoke test fail nhưng SSM Success | Security Group hoặc DNS | `curl` từ máy bạn |

**(18) Chi phí:** Mỗi lần deploy khoảng 2–5 phút Actions.

**(19) Rollback:** Bước 71.

**(20) Checklist:**
- [ ] Run Deploy xanh (link: ______)
- [ ] `releases.log` ghi nhận SHA
- [ ] Tag `v1.0.0` (nếu D18 được duyệt)

**(21) Câu hỏi:** Image deploy lên production có phải được build lại trong `deploy.yml` không?
<details><summary>Đáp án</summary>Không. <code>deploy.yml</code> không build gì cả. Nó chỉ yêu cầu server pull đúng image <code>:SHA</code> mà job <code>ci</code> đã test và job <code>publish</code> đã đẩy lên ECR. Đây là nguyên tắc "build once, deploy many".</details>

---

### Bước 60 — Diễn tập lỗi: CI fail thì không deploy; health check fail thì tự rollback

**(2) Mục tiêu:** Chứng minh các cơ chế an toàn hoạt động thật.

**(3) Kiến thức nền:** Diễn tập lỗi (failure drill / game day). Không phá dữ liệu, chỉ mô phỏng lỗi có kiểm soát. Lý tưởng nhất là làm trên **staging**. Nếu không có staging (để tiết kiệm chi phí), làm trên production **trước khi công bố website** hoặc vào giờ không có người dùng.

**(4) Tại sao:** Tình huống bắt buộc trong Phase 16: "CI fail → không deploy", "Health check fail → deployment failed → rollback".

**(5) Vị trí:** Kiểm chứng CD.

**(6) Điều kiện:** Bước 59; có **2 SHA** đã publish (`<SHA_A>` đang chạy, `<SHA_B>` mới hơn).

**(7) Công cụ:** gh, SSM.

**(8)(9)(10) Thao tác:**

**Drill 1 — SHA không qua CI bị từ chối:**
```bash
gh workflow run deploy.yml --repo tienes607/Learnova --ref main -f image_tag=0123456789abcdef0123456789abcdef01234567
```
Kỳ vọng: job `gate` fail với "no successful CI/CD run on main"; job `deploy` **không chạy** và server không bị đụng tới.

**Drill 2 — Health check fail → tự rollback:**
Trên **EC2**, tạm làm health check fail bằng cách trỏ `HEALTH_URL` tới một đường dẫn không tồn tại:
```bash
sudo sed -i 's|^HEALTH_URL=.*|HEALTH_URL=http://127.0.0.1/__health_drill_404|' /opt/learnova/release.env
```
Từ máy bạn:
```bash
gh workflow run deploy.yml --repo tienes607/Learnova --ref main -f image_tag=<SHA_B>
```
Kỳ vọng sau khoảng 2 phút (30 lần × 4 giây): `deploy.sh` ghi `UNHEALTHY <SHA_B>` → `ROLLED BACK to <SHA_A>`; SSM `Failed`; GitHub run **đỏ**.

Khôi phục cấu hình và deploy lại thật:
```bash
sudo sed -i 's|^HEALTH_URL=.*|HEALTH_URL=http://127.0.0.1/up|' /opt/learnova/release.env
sudo tail -6 /opt/learnova/releases.log
```
```bash
gh workflow run deploy.yml --repo tienes607/Learnova --ref main -f image_tag=<SHA_B>
```

**Drill 3 — Chống chạy chồng:** bấm Run workflow 2 lần liên tiếp. Kỳ vọng: run thứ hai ở trạng thái *Pending/Waiting* cho tới khi run thứ nhất xong (do `concurrency`). Nếu cả 2 cùng tới được server, `flock` trong `deploy.sh` sẽ chặn run thứ hai với exit 3.

**Drill 4 — Secrets không lộ trong log:** mở log của run Deploy và CI, tìm `APP_KEY`, `DB_PASSWORD`, `AWS_SECRET`. Kỳ vọng không có kết quả nào (workflow không bao giờ đọc file env của server).
```bash
gh run view <RUN_ID> --repo tienes607/Learnova --log | grep -iE 'APP_KEY=|DB_PASSWORD=|SECRET_ACCESS_KEY|BEGIN (RSA|OPENSSH) PRIVATE KEY' || echo "✅ Không thấy secret trong log"
```

**(11)(12) File:** `/opt/learnova/release.env` (sửa tạm thời rồi khôi phục).

**(13) UI:** Actions → Deploy → xem 3–4 run và trạng thái tương ứng.

**(14) Kết quả:** Drill 1 bị chặn ở gate; Drill 2 rollback rồi run đỏ; Drill 3 tuần tự; Drill 4 không lộ secret.

**(15) Kiểm tra:** `releases.log` có chuỗi `UNHEALTHY` → `ROLLED BACK`; website vẫn 200 trong suốt Drill 2 (chỉ downtime vài giây khi container được tạo lại).

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Drill 2 rollback cũng unhealthy | Quên khôi phục `HEALTH_URL` khi health check của bản rollback dùng cùng URL | Đúng như dự kiến trong drill: script ghi `ROLLBACK UNHEALTHY`, nhưng container cũ vẫn chạy. Khôi phục `HEALTH_URL` rồi kiểm tra `curl /up` |
| Website lỗi sau Drill 2 | Migration của `<SHA_B>` không tương thích ngược | Vi phạm expand–contract. Xem Bước 72 |

> Lưu ý về Drill 2: vì `HEALTH_URL` sai áp dụng cho **cả** lần kiểm tra sau rollback, log sẽ ghi `ROLLBACK UNHEALTHY` dù container `<SHA_A>` đang chạy bình thường. Điều quan trọng cần quan sát là: (1) run GitHub **đỏ**; (2) `IMAGE_TAG` trong `release.env` đã trở về `<SHA_A>`; (3) `curl http://127.0.0.1/up` vẫn 200.

**(18) Bảo mật / chi phí:** Không phá dữ liệu. Tốn thêm vài phút Actions.

**(19) Rollback:** Khôi phục `HEALTH_URL`, rồi deploy lại SHA mong muốn.

**(20) Checklist:**
- [ ] Drill 1: SHA chưa qua CI bị chặn (link: ______)
- [ ] Drill 2: tự rollback, run đỏ (link: ______)
- [ ] Drill 3: không chạy chồng
- [ ] Drill 4: không lộ secret

**(21) Câu hỏi:** Vì sao deploy thất bại nhưng đã rollback thành công vẫn phải là run **đỏ**?
<details><summary>Đáp án</summary>Vì phiên bản mong muốn (<code>SHA_B</code>) <em>không</em> được đưa lên. Đánh dấu xanh sẽ khiến nhóm tưởng production đang chạy code mới. Run đỏ buộc mọi người điều tra nguyên nhân.</details>

---

<a id="phase-13"></a>
## PHASE 13 — Domain, DNS & HTTPS

### Bước 61 — Phương án chưa có domain: demo bằng Public IP (HTTP)

**(2) Mục tiêu:** Có thể demo ngay mà không cần mua domain, đồng thời hiểu rõ rủi ro.

**(3) Kiến thức nền:**
- **HTTP** truyền dữ liệu **không mã hóa**: mật khẩu, cookie session có thể bị đọc trên mạng Wi-Fi công cộng.
- Cookie `Secure` chỉ gửi qua HTTPS. Khi chạy bằng IP, phải để `SESSION_SECURE_COOKIE=false`, nếu không sẽ không đăng nhập được.
- Chứng chỉ TLS phổ biến (Let's Encrypt) cấp cho **tên miền**. Không khuyến nghị dùng HTTPS bằng IP cho dự án này.

**(4) Tại sao:** Demo nhanh khi chưa có domain (Q4).

**(5) Vị trí:** Edge.

**(6) Điều kiện:** Phase 11.

**(7) Công cụ:** Không.

**(8)(9)(10) Thao tác:** Không cần làm thêm. Cấu hình hiện tại là:
- `.env.production`: `APP_URL=http://<EC2_PUBLIC_IP>`, `SESSION_SECURE_COOKIE=false`
- Repo variable `PRODUCTION_URL=http://<EC2_PUBLIC_IP>`
- Khuyến nghị gắn **Elastic IP** (Bước 44), để IP không đổi giữa các buổi demo.

**Giới hạn khi chạy bằng IP:**
- Chỉ dùng **tài khoản QA**, không dùng mật khẩu thật trên Wi-Fi công cộng.
- VNPay sandbox có thể yêu cầu callback HTTPS. Khi đó luồng thanh toán (F10) **NOT VERIFIED** cho tới khi có domain.

**(11)(12) File:** Không có.

**(13) UI:** Không có.

**(14) Kết quả:** Demo được qua `http://<EC2_PUBLIC_IP>`.

**(15) Kiểm tra:** `curl -I http://<EC2_PUBLIC_IP>/login` → 200.

**(16)(17) Lỗi:** Đăng nhập xong bị đá ra ngay → `SESSION_SECURE_COOKIE=true` trên HTTP; đặt lại `false` rồi làm lại thao tác ở Bước 64 (recreate + optimize).

**(18) Bảo mật:** Chỉ dùng cho demo ngắn hạn.

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] Hiểu và chấp nhận rủi ro HTTP cho giai đoạn demo (ghi vào Phụ lục I)

**(21) Câu hỏi:** Vì sao bật `SESSION_SECURE_COOKIE=true` khi chạy HTTP lại làm hỏng đăng nhập?
<details><summary>Đáp án</summary>Trình duyệt không gửi cookie có cờ <code>Secure</code> qua HTTP, nên mỗi request tới server đều không có session, và người dùng luôn ở trạng thái chưa đăng nhập.</details>

---

### Bước 62 — Domain và DNS: trỏ A Record về EC2

**(2) Mục tiêu:** `<DOMAIN>` phân giải về Elastic IP của EC2.

**(3) Kiến thức nền:**
- **Domain** là tên dễ nhớ; **DNS** là hệ thống dịch tên sang địa chỉ IP.
- **A record**: tên → IPv4. **CNAME**: tên → một tên khác (không dùng ở apex `example.com`). **TTL** là thời gian các resolver được phép cache kết quả.
- Có thể dùng DNS của nhà cung cấp domain (thường miễn phí) hoặc **Route 53 hosted zone** (có phí theo tháng; xem trang giá Route 53).

**(4) Tại sao:** Cần domain để cấp HTTPS (Let's Encrypt).

**(5) Vị trí:** Edge.

**(6) Điều kiện:** Có domain (Q4); **Elastic IP** (Bước 44).

**(7) Công cụ:** Trang quản lý DNS của nhà cung cấp; `dig`.

**(8) Thao tác:** Tại trang quản lý DNS:
- Type `A`, Name `@` (hoặc subdomain, ví dụ `learnova`), Value `<EC2_PUBLIC_IP>` (Elastic IP), TTL `300`.
- (Tùy chọn) Type `A`, Name `www`, cùng IP. Hoặc dùng `CNAME www → <DOMAIN>`.

**(9)(10) Câu lệnh kiểm tra** (`dig` có trong gói `bind`: `sudo pacman -S --needed bind`):
```bash
dig +short <DOMAIN> A
dig +short <DOMAIN> A @1.1.1.1
dig +short <DOMAIN> A @8.8.8.8
```
Hỏi DNS mặc định và 2 resolver công cộng. Cả 3 phải trả về `<EC2_PUBLIC_IP>`.

**(11)(12) File:** Không có.

**(13) UI:** Trang DNS của nhà cung cấp.

**(14) Kết quả:** `http://<DOMAIN>/up` → 200.

**(15) Kiểm tra:** `curl -I http://<DOMAIN>/up`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `dig` trả IP cũ hoặc rỗng | DNS chưa lan truyền, hoặc TTL cũ còn hiệu lực | Đợi (vài phút tới vài giờ) |
| IP đổi sau khi Stop/Start | Không dùng EIP | Bước 44 |

**(18) Chi phí:** Phí domain theo năm (nhà cung cấp). Route 53 hosted zone có phí hằng tháng (**NOT VERIFIED**, tra trang giá).

**(19) Rollback:** Xóa A record.

**(20) Checklist:**
- [ ] A record trỏ về EIP
- [ ] `dig` từ 2 resolver công cộng đều đúng

**(21) Câu hỏi:** Vì sao nên đặt TTL thấp (300 giây) khi mới cấu hình?
<details><summary>Đáp án</summary>Nếu nhập sai IP hoặc phải đổi máy, thay đổi sẽ lan truyền trong khoảng 5 phút thay vì hàng giờ. Khi đã ổn định thì có thể tăng TTL.</details>

---

### Bước 63 — HTTPS với Let's Encrypt (Certbot) và cấu hình Nginx

**(2) Mục tiêu:** Website chạy `https://<DOMAIN>`, HTTP tự chuyển sang HTTPS, chứng chỉ tự gia hạn.

**(3) Kiến thức nền:**
- **TLS/SSL certificate** chứng minh server sở hữu domain và mã hóa kết nối. **Let's Encrypt** cấp miễn phí, có hạn 90 ngày, nên cần **gia hạn tự động**.
- **ACME challenge**: Let's Encrypt gọi `http://<DOMAIN>/.well-known/acme-challenge/<token>` để xác minh quyền sở hữu domain.
  - Lần đầu dùng **standalone** (Certbot tự mở cổng 80, nên phải dừng tạm Nginx).
  - Các lần gia hạn dùng **webroot** (Nginx phục vụ file challenge, không cần downtime).
- **Compose override file**: `docker-compose.https.yml` được ghép thêm vào file chính. `deploy.sh` (Bước 29) tự nhận file này nếu nó tồn tại.

**(4) Tại sao:** Bảo vệ mật khẩu và session; VNPay và trình duyệt hiện đại yêu cầu HTTPS.

**(5) Vị trí:** Edge.

**(6) Điều kiện:** Bước 62; Security Group đã mở 443 (Bước 39).

**(7) Công cụ:** Docker image `certbot/certbot`, editor.

**(8) Thao tác:**

**A. Trong repo** (nhánh `ci/https`): tạo 2 file.

**(11) File:**
- `docker/production/nginx/app-https.conf`
- `docker/production/docker-compose.https.yml`

**(12) Nội dung:**

`docker/production/nginx/app-https.conf` (thay `learnova.example.com` bằng `<DOMAIN>` khi copy lên server):
```nginx
# HTTP: chỉ phục vụ ACME challenge và /up (health check nội bộ); mọi thứ khác chuyển sang HTTPS.
server {
    listen 80;
    server_name learnova.example.com;
    root /var/www/public;

    location /.well-known/acme-challenge/ {
        root /var/www/certbot;
    }

    location = /up {
        try_files $uri /index.php?$query_string;
    }

    location ~ \.php$ {
        internal;
        fastcgi_pass app:9000;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location / {
        return 301 https://$host$request_uri;
    }
}

server {
    listen 443 ssl;
    http2 on;
    server_name learnova.example.com;
    root /var/www/public;
    index index.php index.html;
    client_max_body_size 520M;

    ssl_certificate     /etc/letsencrypt/live/learnova.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/learnova.example.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 1d;

    add_header Strict-Transport-Security "max-age=86400" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        fastcgi_split_path_info ^(.+\.php)(/.+)$;
        fastcgi_pass app:9000;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_read_timeout 300s;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```
Giải thích:
- Server cổng 80:
  - `location = /up` vẫn trả về bằng HTTP, để healthcheck của Docker và `deploy.sh` (`http://127.0.0.1/up`) hoạt động mà không phải theo redirect.
  - `location ~ \.php$ { internal; }`: chỉ nhận **chuyển hướng nội bộ** (từ `try_files` của `/up`). Gọi trực tiếp `http://domain/index.php/...` sẽ nhận 404, nên không thể vô tình dùng site qua HTTP.
  - `return 301 https://...`: mọi đường dẫn khác chuyển vĩnh viễn sang HTTPS.
- Server cổng 443:
  - Giữ nguyên `client_max_body_size 520M` và `fastcgi_read_timeout 300s` như `app.conf`, để upload video 500 MB vẫn chạy.
  - `include fastcgi_params` có sẵn dòng `fastcgi_param HTTPS $https if_not_empty;` (đã kiểm tra trong image `nginx:alpine`). Nhờ đó Laravel biết request là HTTPS mà **không cần** cấu hình TrustProxies.
  - `ssl_protocols TLSv1.2 TLSv1.3`: tắt các giao thức cũ, không an toàn.
  - **HSTS** bắt đầu với `max-age=86400` (1 ngày) để có thể quay lại HTTP nếu cấu hình sai. Khi đã ổn định thì tăng lên `31536000` (1 năm).
  - `location ~ /\.(?!well-known)`: chặn các file ẩn như `.env`, `.git` (phòng thủ thêm, dù image không chứa chúng).

`docker/production/docker-compose.https.yml`:
```yaml
# Ghép thêm vào docker-compose.prod.yml khi đã có domain + chứng chỉ (deploy.sh tự nhận file này).
services:
  web:
    ports:
      - "443:443"
    volumes:
      - ./nginx/app-https.conf:/etc/nginx/conf.d/default.conf:ro
      - /etc/letsencrypt:/etc/letsencrypt:ro
      - ./certbot-www:/var/www/certbot:ro
```
- Khi merge file, Compose **cộng thêm** danh sách `ports` (80 + 443) và `volumes`.
- File config HTTPS được mount **đè** lên `default.conf` đã có sẵn trong image `web`.

```bash
git add docker/production/nginx/app-https.conf docker/production/docker-compose.https.yml
git commit -m "build(production): add HTTPS nginx config and compose override for Let's Encrypt"
```

**B. Trên EC2** (`sudo -i`):

**(9)(10) Câu lệnh:**
```bash
DOMAIN=<DOMAIN>; EMAIL=<ADMIN_EMAIL>
cd /opt/learnova
install -d -m 755 /opt/learnova/nginx /opt/learnova/certbot-www
C=(docker compose --project-name learnova --project-directory /opt/learnova --env-file release.env -f docker-compose.prod.yml)
"${C[@]}" stop web
docker run --rm -p 80:80 \
  -v /etc/letsencrypt:/etc/letsencrypt -v /var/lib/letsencrypt:/var/lib/letsencrypt \
  certbot/certbot certonly --standalone -d "$DOMAIN" --email "$EMAIL" --agree-tos --no-eff-email
ls /etc/letsencrypt/live/"$DOMAIN"/
```
- `stop web` giải phóng cổng 80 trong khoảng 30 giây (downtime ngắn, có chủ đích).
- `certonly --standalone`: Certbot tự phục vụ challenge trên cổng 80 và chỉ lấy chứng chỉ, không sửa cấu hình web server.
- `--agree-tos --no-eff-email`: đồng ý điều khoản, không đăng ký nhận email quảng bá.
- Chứng chỉ nằm ở `/etc/letsencrypt/live/<DOMAIN>/fullchain.pem` và `privkey.pem`.

```bash
nano /opt/learnova/nginx/app-https.conf          # dán nội dung từ repo
sed -i "s/learnova.example.com/$DOMAIN/g" /opt/learnova/nginx/app-https.conf
nano /opt/learnova/docker-compose.https.yml      # dán nội dung từ repo
C+=(-f docker-compose.https.yml)
"${C[@]}" config --quiet && "${C[@]}" up -d web
"${C[@]}" exec -T web nginx -t
curl -sI "http://$DOMAIN/login" | head -3
curl -sI "https://$DOMAIN/login" | head -3
curl -s -o /dev/null -w '%{http_code}\n' "http://127.0.0.1/up"
```
- `sed s/.../g` thay **mọi** chỗ có domain mẫu.
- `C+=(...)` từ nay mọi lệnh compose thủ công đều kèm file HTTPS. **Nhớ dùng đúng mảng này** khi thao tác bằng tay, nếu không `up -d web` sẽ tạo lại `web` mà không có cổng 443.
- `nginx -t` kiểm tra cú pháp config trong container.
- Kỳ vọng: HTTP `301` → HTTPS `200`; `/up` nội bộ `200`.

Gia hạn tự động, file `/etc/cron.d/learnova-certbot`:
```bash
cat > /etc/cron.d/learnova-certbot <<'EOF'
# Thử gia hạn 2 lần/ngày; Certbot chỉ gia hạn khi chứng chỉ còn < 30 ngày.
17 3,15 * * * root docker run --rm -v /etc/letsencrypt:/etc/letsencrypt -v /var/lib/letsencrypt:/var/lib/letsencrypt -v /opt/learnova/certbot-www:/var/www/certbot certbot/certbot renew --webroot -w /var/www/certbot --quiet && docker exec learnova-web-1 nginx -s reload >> /var/log/learnova-certbot.log 2>&1
EOF
chmod 644 /etc/cron.d/learnova-certbot
docker run --rm -v /etc/letsencrypt:/etc/letsencrypt -v /var/lib/letsencrypt:/var/lib/letsencrypt \
  -v /opt/learnova/certbot-www:/var/www/certbot certbot/certbot renew --webroot -w /var/www/certbot --dry-run
```
- File trong `/etc/cron.d` có thêm cột **user** (`root`).
- `renew --webroot -w`: dùng webroot (Nginx phục vụ challenge), không cần dừng web. Tham số này cũng ghi đè phương thức `standalone` đã lưu từ lần cấp đầu.
- `nginx -s reload` nạp chứng chỉ mới mà không ngắt kết nối. `learnova-web-1` là tên container mặc định của Compose (project `learnova`, service `web`, chỉ số 1).
- `--dry-run` chạy thử gia hạn với môi trường staging của Let's Encrypt.

**(13) UI:** Trình duyệt mở `https://<DOMAIN>` → biểu tượng ổ khóa → xem chứng chỉ (Issuer: Let's Encrypt).

**(14) Kết quả:** HTTPS hoạt động; `--dry-run` báo `Congratulations, all simulated renewals succeeded`.

**(15) Kiểm tra:**
```bash
echo | openssl s_client -connect <DOMAIN>:443 -servername <DOMAIN> 2>/dev/null | openssl x509 -noout -issuer -dates
```
In ra Issuer và ngày hết hạn (`notAfter`).

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `Timeout during connect (likely firewall problem)` | SG chưa mở 80, hoặc DNS chưa trỏ đúng | Bước 39, 62 |
| `too many certificates already issued` | Vượt rate limit của Let's Encrypt | Dùng `--dry-run`/staging khi thử nghiệm; đợi |
| `nginx: [emerg] cannot load certificate` | Sai đường dẫn domain trong config | Kiểm tra lại bước `sed` |
| Mất 443 sau deploy | `deploy.sh` cũ không có khối HTTPS | Dùng `deploy.sh` mới nhất (Bước 29) |

**(18) Bảo mật / chi phí:** Let's Encrypt miễn phí. `privkey.pem` chỉ root đọc được; mount `:ro` vào container.

**(19) Rollback:** Xóa `/opt/learnova/docker-compose.https.yml` rồi chạy `docker compose ... -f docker-compose.prod.yml up -d web` để quay về HTTP (lưu ý HSTS 1 ngày có thể khiến trình duyệt vẫn ép HTTPS).

**(20) Checklist:**
- [ ] Chứng chỉ đã cấp
- [ ] HTTP 301 → HTTPS 200; `/up` HTTP nội bộ 200
- [ ] Cron gia hạn + dry-run thành công

**(21) Câu hỏi:** Vì sao lần đầu dùng `--standalone` còn gia hạn dùng `--webroot`?
<details><summary>Đáp án</summary>Lần đầu chưa có chứng chỉ nên Nginx chưa thể chạy với cấu hình HTTPS. Dừng Nginx một lát để Certbot tự phục vụ challenge là cách đơn giản nhất. Khi gia hạn, Nginx đang chạy và đã có <code>location /.well-known/acme-challenge/</code>, nên Certbot chỉ cần ghi file vào webroot, không gây downtime.</details>

---

### Bước 64 — Cấu hình Laravel cho HTTPS: `APP_URL`, Secure Cookies, VNPay callback

**(2) Mục tiêu:** Laravel sinh URL `https://`, cookie có cờ `Secure`, callback thanh toán đúng domain.

**(3) Kiến thức nền:**
- `APP_URL` dùng để sinh URL tuyệt đối (email, redirect, URL trả về sau thanh toán).
- `SESSION_SECURE_COOKIE=true` thêm cờ `Secure` cho cookie session.
- **Config cache**: sau `php artisan optimize`, Laravel **không đọc lại `.env`**. Đổi env thì phải **tạo lại container** (`--force-recreate`) rồi `optimize` lại. Container mới cũng có OPcache sạch (`validate_timestamps=0`).
- VNPay: `VNPAY_CALLBACK_BASE_URL` được code dùng để tạo URL trả về. **IPN URL** (`https://<DOMAIN>/payments/vnpay/ipn`, route `GET payments/vnpay/ipn` đã có) phải được khai báo trong cổng quản trị merchant sandbox của VNPay.

**(4) Tại sao:** Nếu không làm, có thể bị lỗi "mixed content", redirect về HTTP, cookie không an toàn.

**(5) Vị trí:** Cấu hình ứng dụng.

**(6) Điều kiện:** Bước 63.

**(7) Công cụ:** nano, Docker Compose.

**(8)(9)(10) Thao tác** (trên **EC2**):
```bash
cd /opt/learnova
sed -i \
  -e 's|^APP_URL=.*|APP_URL=https://<DOMAIN>|' \
  -e 's|^SESSION_SECURE_COOKIE=.*|SESSION_SECURE_COOKIE=true|' \
  -e 's|^VNPAY_CALLBACK_BASE_URL=.*|VNPAY_CALLBACK_BASE_URL=https://<DOMAIN>|' \
  .env.production
C=(docker compose --project-name learnova --project-directory /opt/learnova --env-file release.env -f docker-compose.prod.yml -f docker-compose.https.yml)
"${C[@]}" up -d --force-recreate app
"${C[@]}" exec -T -u www-data app php artisan optimize
"${C[@]}" exec -T app php artisan config:show app.url
curl -sI https://<DOMAIN>/login | grep -i '^set-cookie'
```
- `--force-recreate app`: tạo container mới để nạp env mới.
- `config:show app.url` xác nhận giá trị đã có hiệu lực.
- Header `Set-Cookie` phải chứa `secure; httponly; samesite=lax`.

Trên máy bạn:
```bash
gh variable set PRODUCTION_URL --repo tienes607/Learnova --body "https://<DOMAIN>"
```
Từ nay smoke test trong `deploy.yml` sẽ kiểm tra qua HTTPS.

VNPay sandbox (nếu Q6 = đã có): đăng nhập trang quản trị merchant sandbox → cấu hình **IPN URL** = `https://<DOMAIN>/payments/vnpay/ipn`. Thực hiện F10 (Bước 55) và ghi kết quả.

**(11)(12) File:** `/opt/learnova/.env.production` (trên EC2).

**(13) UI:** DevTools → Application → Cookies → cookie session có cột *Secure* ✓.

**(14) Kết quả:** `app.url` = `https://<DOMAIN>`; cookie có `secure`; không có cảnh báo mixed content.

**(15) Kiểm tra:** Đăng nhập, đăng xuất, upload thumbnail qua HTTPS đều thành công.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `config:show` vẫn ra HTTP | Chưa `--force-recreate` hoặc chưa `optimize` | Làm lại 2 lệnh đó |
| Livewire upload lỗi `419`/`401` | Cookie/APP_URL không khớp domain | Kiểm tra `APP_URL`, `SESSION_DOMAIN=null` |
| VNPay trả về URL HTTP | `VNPAY_CALLBACK_BASE_URL` cũ | Sửa env + recreate |

**(18) Bảo mật:** Sau khoảng 1 tuần ổn định, tăng HSTS lên `max-age=31536000` (sửa `app-https.conf`, rồi `nginx -s reload`).

**(19) Rollback:** Trả lại giá trị env cũ, rồi recreate và optimize.

**(20) Checklist:**
- [ ] `APP_URL` HTTPS, Secure cookie
- [ ] `PRODUCTION_URL` = HTTPS
- [ ] VNPay IPN URL (nếu có sandbox) + F10 đã thử

**(21) Câu hỏi:** Vì sao sửa `.env.production` xong mà website vẫn dùng giá trị cũ?
<details><summary>Đáp án</summary>Config đã được cache (<code>bootstrap/cache/config.php</code>) bởi <code>php artisan optimize</code>, và OPcache không kiểm tra timestamp. Phải tạo lại container để nạp biến môi trường mới, rồi chạy lại <code>optimize</code>.</details>

---

<a id="phase-14"></a>
## PHASE 14 — Monitoring, Logging & Alerting

> Nguyên tắc: đơn giản, chi phí thấp. **Không** dùng Kubernetes, Prometheus, Grafana hay ELK.

### Bước 65 — Logs: Laravel, Nginx, Docker và log rotation

**(2) Mục tiêu:** Biết đọc log ở đâu và chắc chắn log không làm đầy ổ đĩa.

**(3) Kiến thức nền:**
- **Laravel** (`LOG_CHANNEL=stderr`, `LOG_LEVEL=warning`) ghi ra stderr của php-fpm worker, và Docker thu lại stream này.
- **Nginx**: access log ghi ra stdout, error log ghi ra stderr của container `web`.
- **Docker json-file driver** + `max-size 10m` × `max-file 5` (đã đặt trong compose) là cơ chế **log rotation**: giữ tối đa khoảng 50 MB cho mỗi container.
- **journald**: log của hệ điều hành (docker.service, snap.amazon-ssm-agent).

**(4) Tại sao:** Khi có sự cố, log là nguồn sự thật đầu tiên cần xem.

**(5) Vị trí:** Vận hành.

**(6) Điều kiện:** Phase 11.

**(7) Công cụ:** `docker compose logs`, `journalctl`.

**(8)(9)(10) Thao tác** (trên **EC2**):
```bash
cd /opt/learnova
C=(docker compose --project-name learnova --project-directory /opt/learnova --env-file release.env -f docker-compose.prod.yml)
[[ -f docker-compose.https.yml ]] && C+=(-f docker-compose.https.yml)
"${C[@]}" logs --since=1h app | grep -iE 'error|critical|exception' | tail -20
"${C[@]}" logs --since=1h web | awk '$9 ~ /^5/' | tail -20
"${C[@]}" logs -f --tail=20 app web
journalctl -u docker --since today --no-pager | tail -20
docker inspect learnova-app-1 --format '{{json .HostConfig.LogConfig}}'
du -sh /var/lib/docker/containers/*/*-json.log | sort -h | tail -5
```
- Dòng `[[ -f ... ]] && C+=(...)` tự thêm file HTTPS nếu file đó tồn tại.
- `grep -iE` lọc các dòng lỗi trong log Laravel.
- `awk '$9 ~ /^5/'`: theo định dạng log mặc định của Nginx, cột thứ 9 là mã HTTP, nên lệnh này lọc các response 5xx.
- `logs -f` theo dõi log thời gian thực (Ctrl+C để thoát).
- `docker inspect ... LogConfig` xác nhận rotation đã được áp dụng.
- `du -sh ...json.log` xem dung lượng thật của các file log.

**(11)(12) File:** Không có thêm (rotation đã khai báo ở compose, Bước 28).

**(13) UI:** Không có (CloudWatch Logs là tùy chọn có phí, không dùng cho MVP).

**(14) Kết quả:** Đọc được log của cả 3 tầng; mỗi file log ≤ 10 MB.

**(15) Kiểm tra:** Gây một lỗi 404, rồi thấy dòng tương ứng trong log `web`.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| Log Laravel trống | `LOG_CHANNEL` khác `stderr`, hoặc mức log quá cao | Kiểm tra `.env.production`; `LOG_LEVEL=warning` sẽ không ghi `info` |
| Ổ đĩa đầy do log | Container ngoài compose không có rotation | Thêm `/etc/docker/daemon.json` với `log-opts` (tùy chọn) |

**(18) Bảo mật:** Không log mật khẩu hay token. Code Learnova đã ghi log S3 "an toàn" (không lộ credential, theo báo cáo L.4).

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] Biết lệnh xem log app, web, docker
- [ ] Rotation đã xác nhận

**(21) Câu hỏi:** Vì sao `LOG_CHANNEL=stderr` hợp với container hơn là file `storage/logs/laravel.log`?
<details><summary>Đáp án</summary>Docker đã có sẵn cơ chế thu thập và xoay vòng log của stdout/stderr. Ghi vào file trong volume vừa phải tự xoay vòng, vừa khó xem bằng <code>docker logs</code>, và tốn đĩa nếu quên dọn.</details>

---

### Bước 66 — CloudWatch: CPU, Status Check, tự phục hồi EC2 và cảnh báo email

**(2) Mục tiêu:** Nhận email khi CPU cao kéo dài hoặc EC2 hỏng; EC2 tự phục hồi khi lỗi phần cứng.

**(3) Kiến thức nền:**
- EC2 gửi **basic metrics** (CPUUtilization, NetworkIn/Out, StatusCheckFailed) tới CloudWatch mỗi 5 phút, **mặc định và không cần agent**.
- **RAM và disk không có trong basic metrics.** Muốn có thì phải cài **CloudWatch Agent**, và mỗi metric tùy chỉnh đều tính phí (**NOT VERIFIED**: xem trang giá CloudWatch).
- **CloudWatch Alarm** + **SNS topic** (email) dùng để cảnh báo.
- **Auto recovery**: alarm `StatusCheckFailed_System` kèm action `recover` sẽ chuyển instance sang phần cứng khác, giữ nguyên ID, IP và EBS.
- **T3 CPU credits**: chế độ *Standard* (Bước 40) khi hết credit sẽ bị giới hạn CPU. Alarm `CPUCreditBalance` thấp là dấu hiệu cần nâng cấp instance.

**(4) Tại sao:** Phát hiện sự cố trước khi người dùng báo.

**(5) Vị trí:** Giám sát hạ tầng.

**(6) Điều kiện:** Phase 8.

**(7) Công cụ:** AWS CLI.

**(8)(9)(10) Thao tác:**
```bash
P=learnova-admin; R=<AWS_REGION>; I=<EC2_INSTANCE_ID>
TOPIC=$(aws sns create-topic --profile $P --region $R --name learnova-alerts --query TopicArn --output text)
aws sns subscribe --profile $P --region $R --topic-arn "$TOPIC" --protocol email --notification-endpoint <YOUR_EMAIL>
```
Tạo topic SNS và đăng ký email. Bạn **phải bấm Confirm** trong email AWS gửi tới thì mới nhận được cảnh báo.

```bash
aws cloudwatch put-metric-alarm --profile $P --region $R --alarm-name learnova-cpu-high \
  --namespace AWS/EC2 --metric-name CPUUtilization --dimensions Name=InstanceId,Value=$I \
  --statistic Average --period 300 --evaluation-periods 3 --threshold 80 \
  --comparison-operator GreaterThanThreshold --alarm-actions "$TOPIC"

aws cloudwatch put-metric-alarm --profile $P --region $R --alarm-name learnova-system-check-recover \
  --namespace AWS/EC2 --metric-name StatusCheckFailed_System --dimensions Name=InstanceId,Value=$I \
  --statistic Maximum --period 60 --evaluation-periods 2 --threshold 0 \
  --comparison-operator GreaterThanThreshold \
  --alarm-actions "arn:aws:automate:$R:ec2:recover" "$TOPIC"

aws cloudwatch put-metric-alarm --profile $P --region $R --alarm-name learnova-cpu-credits-low \
  --namespace AWS/EC2 --metric-name CPUCreditBalance --dimensions Name=InstanceId,Value=$I \
  --statistic Minimum --period 300 --evaluation-periods 3 --threshold 20 \
  --comparison-operator LessThanThreshold --alarm-actions "$TOPIC"
```
- Alarm 1: CPU trung bình > 80% trong 15 phút (3 × 5 phút).
- Alarm 2: lỗi phần cứng hoặc nền tảng 2 phút liên tiếp, thì tự `recover` và gửi email.
- Alarm 3: CPU credit < 20, cảnh báo sắp bị giới hạn CPU.

**Disk/RAM (miễn phí, không cần agent):** thêm kiểm tra vào runbook (Bước 68) và một cron cảnh báo trong log hệ thống:
```bash
cat > /etc/cron.d/learnova-disk <<'EOF'
*/30 * * * * root usage=$(df --output=pcent / | tail -1 | tr -dc 0-9); [ "$usage" -ge 85 ] && logger -t learnova "DISK USAGE ${usage}% on /"
EOF
```
(chạy trên **EC2**). Mỗi 30 phút, nếu ổ `/` ≥ 85% thì ghi cảnh báo vào syslog (xem bằng `journalctl -t learnova`). Muốn nhận **email** cho disk/RAM thì cần CloudWatch Agent (có phí, D19).

**(11)(12) File:** `/etc/cron.d/learnova-disk` (trên EC2).

**(13) UI:** CloudWatch → **Alarms** → *All alarms*; EC2 → instance → tab **Monitoring**.

**(14) Kết quả:** 3 alarm ở trạng thái `OK` (hoặc `INSUFFICIENT_DATA` lúc đầu); đã nhận email xác nhận SNS.

**(15) Kiểm tra:**
```bash
aws cloudwatch set-alarm-state --profile $P --region $R --alarm-name learnova-cpu-high --state-value ALARM --state-reason "drill"
```
Ép alarm sang trạng thái ALARM để thử. Bạn phải nhận được email (alarm sẽ tự trở về OK ở chu kỳ tiếp theo).

**(16)(17) Lỗi:** Không nhận email → chưa Confirm subscription, hoặc email nằm trong thư mục Spam.

**(18) Chi phí:** Basic metrics miễn phí. Alarm và SNS email có thể nằm trong hạn mức miễn phí hoặc tính phí rất nhỏ (**NOT VERIFIED**, xem trang giá CloudWatch/SNS).

**(19) Rollback:** `aws cloudwatch delete-alarms --alarm-names ...`; `aws sns delete-topic`.

**(20) Checklist:**
- [ ] SNS email đã confirm
- [ ] 3 alarm (CPU, recover, credits)
- [ ] Drill alarm gửi email thành công
- [ ] Cron cảnh báo disk

**(21) Câu hỏi:** Vì sao CloudWatch mặc định không biết RAM của EC2?
<details><summary>Đáp án</summary>Hypervisor chỉ quan sát được CPU, mạng và đĩa ở mức ảo hóa. Bộ nhớ đang dùng là thông tin <em>bên trong</em> hệ điều hành, nên phải có agent chạy trong OS gửi ra.</details>

---

### Bước 67 — Uptime monitoring và error monitoring

**(2) Mục tiêu:** Được báo khi website không truy cập được **từ Internet**.

**(3) Kiến thức nền:**
- **Uptime monitoring** là dịch vụ bên ngoài gọi `https://<DOMAIN>/up` định kỳ. Nó phát hiện cả lỗi mà CloudWatch không thấy (DNS, chứng chỉ hết hạn, Security Group).
- Các lựa chọn:

  | Phương án | Chi phí | Ghi chú |
  |---|---|---|
  | Dịch vụ uptime bên thứ ba có gói miễn phí | 0 | Đọc điều khoản; chỉ cấu hình URL `/up` (không lộ dữ liệu) — **PROPOSED (D20)** |
  | CloudWatch Synthetics canary | Có phí theo lượt chạy | NOT VERIFIED giá |
  | Route 53 health check | Có phí theo tháng | NOT VERIFIED giá |
  | GitHub Actions `schedule` | Tốn phút Actions của repo private | Không khuyến nghị |
- **Error monitoring** (Sentry, ...): là dependency mới, cần phê duyệt (YAGNI cho MVP). Thay thế bằng việc đọc log (Bước 65) và lọc theo `ERROR`.

**(4) Tại sao:** CloudWatch chỉ biết máy còn chạy, không biết người dùng có truy cập được hay không.

**(5) Vị trí:** Giám sát ứng dụng.

**(6) Điều kiện:** Bước 63/64 (đã có URL công khai).

**(7) Công cụ:** Dịch vụ uptime đã chọn.

**(8) Thao tác:** Tạo monitor HTTP(S): URL `https://<DOMAIN>/up`, chu kỳ 5 phút, điều kiện "status = 200", cảnh báo qua email. Nếu dịch vụ hỗ trợ, bật thêm cảnh báo **chứng chỉ sắp hết hạn**.

**(9)(10) Kiểm tra thủ công tương đương:**
```bash
curl -s -o /dev/null -w 'status=%{http_code} time=%{time_total}s\n' https://<DOMAIN>/up
```

**(11)(12) File:** Không có.

**(13) UI:** Dashboard của dịch vụ uptime.

**(14) Kết quả:** Monitor "Up".

**(15) Kiểm tra:** Trong giờ thấp điểm, `stop web` khoảng 10 phút → nhận email "Down" → `up -d web` → nhận email "Up".

**(16)(17) Lỗi:** Báo Down giả do timeout → tăng timeout của monitor lên 10–30 giây.

**(18) Bảo mật:** `/up` không lộ thông tin nhạy cảm.

**(19) Rollback:** Xóa monitor.

**(20) Checklist:**
- [ ] Monitor `/up` hoạt động
- [ ] Đã diễn tập Down/Up

**(21) Câu hỏi:** Kể ra một sự cố mà uptime monitor phát hiện được nhưng CloudWatch EC2 thì không.
<details><summary>Đáp án</summary>Chứng chỉ TLS hết hạn, DNS bị trỏ sai, Security Group lỡ xóa rule 443, hoặc container <code>web</code> dừng. Trong các trường hợp này EC2 vẫn "khỏe" (CPU bình thường, status check OK), nhưng người dùng không vào được.</details>

---

### Bước 68 — Runbook: xử lý khi website gặp sự cố

**(2) Mục tiêu:** Có quy trình chẩn đoán từng bước, không phải hoảng loạn khi có sự cố.

**(3) Kiến thức nền:** **Runbook** là danh sách thao tác chuẩn cho các sự cố thường gặp. Mục tiêu là **khôi phục dịch vụ trước, điều tra nguyên nhân sau** (giảm MTTR — thời gian trung bình để khôi phục).

**(4) Tại sao:** Lúc có sự cố, người ta dễ thao tác sai nếu không có quy trình.

**(5) Vị trí:** Vận hành.

**(6) Điều kiện:** Phase 11–14.

**(7) Công cụ:** SSM, curl, docker.

**(8)(9)(10) Quy trình (theo thứ tự):**
```bash
# 1. Từ máy bạn: lỗi ở mức nào?
curl -s -o /dev/null -w '%{http_code}\n' https://<DOMAIN>/up      # 000=mạng/DNS/SG, 502=app chết, 500=lỗi Laravel
dig +short <DOMAIN>
# 2. Trên EC2 (SSM):
sudo -i; cd /opt/learnova
C=(docker compose --project-name learnova --project-directory /opt/learnova --env-file release.env -f docker-compose.prod.yml)
[[ -f docker-compose.https.yml ]] && C+=(-f docker-compose.https.yml)
"${C[@]}" ps
"${C[@]}" logs --since=30m --tail=200 app web db
df -h / ; free -h ; docker stats --no-stream
tail -5 /opt/learnova/releases.log
# 3. Khôi phục nhanh theo triệu chứng:
"${C[@]}" up -d                               # container dừng → khởi động lại theo cấu hình
"${C[@]}" restart app                         # app treo
docker image prune -af --filter until=168h    # disk đầy do image cũ
/opt/learnova/deploy.sh <PREVIOUS_GOOD_SHA>   # lỗi do bản mới → rollback (Bước 71)
```

| Triệu chứng | Nguyên nhân thường gặp | Hành động |
|---|---|---|
| `000` / timeout | SG, DNS, EC2 stopped | EC2 Console; Bước 39, 62 |
| `502 Bad Gateway` | Container `app` chết, OOM | `ps`, `logs app`, `free -h`; `up -d` |
| `500` hàng loạt sau deploy | Lỗi code/config bản mới | Rollback (Bước 71) |
| `500` khi xem thumbnail/video | S3 credential/quyền | Log `CredentialsException`; Bước 40/49 |
| Đăng nhập bị đá ra | Cookie Secure trên HTTP, APP_URL sai | Bước 64 |
| Upload video lỗi | Disk đầy, timeout | `df -h`; Bước 55 |
| Chứng chỉ hết hạn | Cron gia hạn lỗi | `/var/log/learnova-certbot.log`; Bước 63 |

**(11)(12) File:** Bảng trên chính là runbook. In ra hoặc lưu cùng ghi chú vận hành.

**(13) UI:** EC2 Console, CloudWatch Alarms.

**(14) Kết quả:** Khôi phục dịch vụ trong vài phút với các sự cố phổ biến.

**(15) Kiểm tra:** Diễn tập: `"${C[@]}" stop app` → `/up` trả `502` → làm theo runbook → về `200`.

**(16)(17) Lỗi:** Xem bảng.

**(18) Bảo mật:** **Không** bật `APP_DEBUG=true` để debug trên production.

**(19) Rollback:** Bước 71.

**(20) Checklist:**
- [ ] Đã diễn tập runbook với sự cố `stop app`

**(21) Câu hỏi:** Vì sao nguyên tắc là "khôi phục trước, điều tra sau"?
<details><summary>Đáp án</summary>Mỗi phút downtime ảnh hưởng tới người dùng. Rollback về bản tốt đã biết (một lệnh) nhanh hơn rất nhiều so với tìm lỗi trên production. Sau đó vẫn điều tra được bằng log, <code>releases.log</code>, và tái hiện lỗi trên máy local hoặc staging.</details>

---

<a id="phase-15"></a>
## PHASE 15 — Backup & Rollback

### Bước 69 — Tự động backup database lên S3

**(2) Mục tiêu:** Có backup DB hằng ngày, lưu **ngoài** EC2, và không thể bị xóa bởi chính server.

**(3) Kiến thức nền:**
- **RPO** (Recovery Point Objective) là lượng dữ liệu tối đa chấp nhận mất. Backup hằng ngày tương ứng RPO ≤ 24 giờ.
- **RTO** (Recovery Time Objective) là thời gian tối đa để khôi phục.
- **3-2-1 rút gọn**: bản trên EC2 (7 ngày) + bản trên S3 (30 ngày).
- Role EC2 chỉ có `s3:PutObject` lên bucket backup, **không có Delete/Get**. Nếu server bị chiếm quyền thì backup cũng không bị xóa.
- Với **RDS**: automated backups (7 ngày) + PITR đã có sẵn. `backup-db.sh` sẽ tự bỏ qua.

**(4) Tại sao:** Rollback image không khôi phục được dữ liệu. Chỉ backup mới làm được.

**(5) Vị trí:** Data protection.

**(6) Điều kiện:** D7-A (MySQL Docker); Bước 29 (`backup-db.sh`).

**(7) Công cụ:** AWS CLI, cron.

**(8)(9)(10) Thao tác:**

1) Bucket backup (từ máy bạn):
```bash
P=learnova-admin; R=<AWS_REGION>
BB="learnova-prod-backups-$(openssl rand -hex 3)"
aws s3api create-bucket --profile $P --region $R --bucket "$BB" --create-bucket-configuration LocationConstraint=$R
aws s3api put-public-access-block --profile $P --bucket "$BB" \
  --public-access-block-configuration BlockPublicAcls=true,IgnorePublicAcls=true,BlockPublicPolicy=true,RestrictPublicBuckets=true
aws s3api put-bucket-versioning --profile $P --bucket "$BB" --versioning-configuration Status=Enabled
cat > /tmp/backup-lifecycle.json <<'EOF'
{ "Rules": [
  { "ID": "expire-backups-30d", "Status": "Enabled", "Filter": { "Prefix": "mysql/" },
    "Expiration": { "Days": 30 }, "NoncurrentVersionExpiration": { "NoncurrentDays": 7 } },
  { "ID": "abort-incomplete-multipart", "Status": "Enabled", "Filter": {},
    "AbortIncompleteMultipartUpload": { "DaysAfterInitiation": 2 } } ] }
EOF
aws s3api put-bucket-lifecycle-configuration --profile $P --bucket "$BB" --lifecycle-configuration file:///tmp/backup-lifecycle.json
echo "$BB"
```

2) Quyền ghi tối thiểu cho role EC2, `/tmp/policy-ec2-backup.json`:
```json
{
  "Version": "2012-10-17",
  "Statement": [
    { "Sid": "WriteOnlyDatabaseBackups", "Effect": "Allow", "Action": "s3:PutObject",
      "Resource": "arn:aws:s3:::<BACKUP_BUCKET>/mysql/*" }
  ]
}
```
```bash
aws iam put-role-policy --profile $P --role-name learnova-ec2-role --policy-name s3-learnova-backups-write --policy-document file:///tmp/policy-ec2-backup.json
```

3) Trên **EC2**: đặt `BACKUP_BUCKET=<BACKUP_BUCKET>` trong `/opt/learnova/release.env`, chạy thử, rồi lập lịch:
```bash
sudo /opt/learnova/backup-db.sh manual
sudo ls -lh /opt/learnova/backups/
cat <<'EOF' | sudo tee /etc/cron.d/learnova-backup
# 01:30 giờ Việt Nam (18:30 UTC) mỗi ngày
30 18 * * * root /opt/learnova/backup-db.sh nightly >> /var/log/learnova-backup.log 2>&1
EOF
```
Server Ubuntu mặc định dùng múi giờ UTC (kiểm tra bằng `timedatectl`).

4) Từ máy bạn, xác nhận file đã lên S3:
```bash
aws s3 ls "s3://<BACKUP_BUCKET>/mysql/" --profile $P --human-readable
```

**(11)(12) File:** `/etc/cron.d/learnova-backup`, `release.env` (`BACKUP_BUCKET`).

**(13) UI:** S3 → `<BACKUP_BUCKET>` → `mysql/`.

**(14) Kết quả:** Có file `learnova-<timestamp>-manual.sql.gz` cả trên EC2 lẫn S3.

**(15) Kiểm tra:** Ngày hôm sau có thêm file `-nightly`; `/var/log/learnova-backup.log` không có lỗi.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `AccessDenied` khi `aws s3 cp` | Policy sai prefix | Resource phải là `.../mysql/*` |
| File backup 20 byte | mysqldump lỗi | Script đã có `pipefail` + `gzip -t`; xem log |

**(18) Chi phí:** S3 Standard $0.025/GB-tháng. DB MVP vài chục MB nên chi phí gần như bằng 0.

**(19) Rollback:** Xóa cron, xóa bucket (phải xóa hết version trước).

**(20) Checklist:**
- [ ] Bucket backup private, versioning, lifecycle 30 ngày
- [ ] Role EC2 chỉ có `PutObject` vào `mysql/*`
- [ ] Backup thủ công và cron hoạt động

**(21) Câu hỏi:** Vì sao role EC2 không được quyền `s3:DeleteObject`/`GetObject` trên bucket backup?
<details><summary>Đáp án</summary>Nếu server bị chiếm quyền (ví dụ ransomware), kẻ tấn công không xóa hay đọc trộm được backup. Việc khôi phục được thực hiện bằng quyền admin của bạn từ máy khác.</details>

---

### Bước 70 — EBS snapshot tự động (Data Lifecycle Manager)

**(2) Mục tiêu:** Có ảnh chụp toàn bộ ổ đĩa EC2 hằng ngày để khôi phục cả máy.

**(3) Kiến thức nền:**
- **EBS snapshot** là bản sao **gia tăng** (incremental) của ổ đĩa, lưu trên S3 do AWS quản lý.
- **Data Lifecycle Manager (DLM)** tự tạo và xóa snapshot theo lịch.
- Snapshot ở mức đĩa của MySQL đang chạy là **crash-consistent** (giống như bị mất điện). InnoDB thường tự phục hồi được, nhưng vẫn nên **kết hợp** với `mysqldump` (Bước 69).

**(4) Tại sao:** Phục vụ Disaster Recovery: khôi phục nhanh toàn bộ server (OS, Docker, `/opt/learnova`, volume).

**(5) Vị trí:** Data protection.

**(6) Điều kiện:** Bước 40 (instance có tag `Project=learnova`).

**(7) Công cụ:** EC2 Console.

**(8) Thao tác trên Console:** EC2 → **Lifecycle Manager** → **Create lifecycle policy** → *EBS snapshot policy*:
- Target resource: **Instance**, tag `Project = learnova`.
- IAM role: *Default role* (Console tự tạo `AWSDataLifecycleManagerDefaultRole`).
- Schedule: *Daily*, 19:00 UTC; **Retain: 7**.
- Tags: thêm `Project=learnova`.
- **Create policy**.

**(9)(10) Kiểm tra bằng CLI:**
```bash
aws dlm get-lifecycle-policies --profile learnova-admin --region <AWS_REGION>
aws ec2 describe-snapshots --profile learnova-admin --region <AWS_REGION> --owner-ids self \
  --filters Name=tag:Project,Values=learnova --query 'Snapshots[].{id:SnapshotId,start:StartTime,state:State,size:VolumeSize}' --output table
```

**(11)(12) File:** Không có.

**(13) UI:** EC2 → **Snapshots**.

**(14) Kết quả:** Sau 1 ngày có 1 snapshot `completed`.

**(15) Kiểm tra:** Snapshot có tag `Project=learnova`.

**(16)(17) Lỗi:** Không có snapshot → tag trên instance sai, hoặc policy *Disabled*.

**(18) Chi phí:** Snapshot $0.05/GB-tháng (Singapore, Phụ lục C), tính trên dữ liệu thực tế và gia tăng. Ổ 30 GB thường tốn ít hơn 1.5 USD/tháng.

**(19) Rollback:** Disable/xóa policy; xóa snapshot cũ.

**(20) Checklist:**
- [ ] DLM policy daily, retain 7
- [ ] Có ít nhất 1 snapshot

**(21) Câu hỏi:** Vì sao vẫn cần `mysqldump` khi đã có EBS snapshot?
<details><summary>Đáp án</summary>Snapshot chỉ crash-consistent và gắn với toàn bộ ổ đĩa. <code>mysqldump</code> nhất quán ở mức giao dịch, nhỏ gọn, nằm ngoài EC2, và khôi phục được riêng database (kể cả sang RDS hay máy khác).</details>

---

### Bước 71 — Rollback ứng dụng (image) an toàn

**(2) Mục tiêu:** Quay lại phiên bản trước trong vòng vài phút.

**(3) Kiến thức nền:**
- **Rollback image ≠ rollback database.** Rollback chỉ đổi code; schema giữ nguyên trạng thái mới nhất.
- Rollback an toàn khi migration của bản mới **tương thích ngược** (expand–contract: chỉ thêm bảng/cột nullable).
- Khi chạy `deploy.sh <SHA_cũ>`, lệnh `migrate` với image cũ **không làm gì**: các migration "lạ" (của bản mới) đã có trong bảng `migrations` sẽ được bỏ qua, và image cũ không có migration nào chưa chạy.
- Nguồn để tìm SHA tốt trước đó: `/opt/learnova/releases.log`, lịch sử run Deploy trên GitHub, tag `vX.Y.Z`.

**(4) Tại sao:** Đây là "phanh khẩn cấp" của CD.

**(5) Vị trí:** CD / vận hành.

**(6) Điều kiện:** Image của SHA cũ vẫn còn trên ECR (lifecycle giữ 20 bản).

**(7) Công cụ:** GitHub Actions hoặc SSM.

**(8)(9)(10) Thao tác:**

Cách 1 — qua GitHub (khuyến nghị, có log):
```bash
gh workflow run deploy.yml --repo tienes607/Learnova --ref main -f image_tag=<PREVIOUS_GOOD_SHA>
```
Gate vẫn kiểm tra SHA cũ đã pass CI trên `main`, nên lệnh hợp lệ.

Cách 2 — khẩn cấp, trên server:
```bash
sudo grep ' OK ' /opt/learnova/releases.log | tail -5
sudo /opt/learnova/deploy.sh <PREVIOUS_GOOD_SHA>
```

Cách 3 — revert code (để `main` không còn chứa lỗi):
```bash
git switch -c fix/revert-<short-sha> origin/main
git revert <BAD_MERGE_SHA> -m 1
git push -u origin fix/revert-<short-sha>
gh pr create --repo tienes607/Learnova --base main --title "revert: <mô tả>" --body "Rollback lỗi production."
```
`-m 1` dùng khi revert một **merge commit**: giữ phía parent thứ nhất (`main`). Sau khi PR được merge, CI tạo image mới, rồi deploy như bình thường.

**(11)(12) File:** Không có.

**(13) UI:** Actions → Deploy → Run workflow với SHA cũ.

**(14) Kết quả:** `/up` 200; `releases.log` ghi `OK <PREVIOUS_GOOD_SHA>`.

**(15) Kiểm tra:** Tính năng lỗi không còn xuất hiện; smoke test pass.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `ImageNotFoundException` | Image cũ đã bị lifecycle xóa | Revert code (Cách 3) |
| Bản cũ lỗi `Unknown column` hoặc `Column cannot be null` | Migration bản mới không tương thích ngược | Bước 72 |

**(18) Rủi ro:** Rollback bản có thay đổi schema phá vỡ tương thích (xóa hoặc đổi tên cột) có thể làm hỏng cả bản cũ.

**(19) Rollback của rollback:** Deploy lại SHA mới.

**(20) Checklist:**
- [ ] Đã thực hành rollback bằng Cách 1 (link run: ______)
- [ ] Biết dùng Cách 2 khi GitHub gặp sự cố

**(21) Câu hỏi:** Sau khi rollback image, bảng mới do bản lỗi tạo ra có bị xóa không?
<details><summary>Đáp án</summary>Không. Bảng vẫn còn vì <code>deploy.sh</code> chỉ chạy <code>migrate</code> tiến, không bao giờ <code>rollback</code> schema. Thông thường điều này vô hại: code cũ không biết tới bảng đó nên không dùng.</details>

---

### Bước 72 — Restore database, xử lý migration không tương thích, Disaster Recovery

**(2) Mục tiêu:** Biết khôi phục dữ liệu và toàn bộ hệ thống khi xảy ra sự cố nghiêm trọng.

**(3) Kiến thức nền:**
- **Diễn tập restore** vào một database **khác** (`learnova_restore_check`). Chưa từng restore thử thì backup chưa được kiểm chứng.
- **Restore thật** = bật maintenance mode (`php artisan down`), import dump, `up`. Dữ liệu phát sinh sau thời điểm backup sẽ **mất**, nên chỉ dùng khi thật sự cần.
- **Migration không tương thích**: ưu tiên **sửa tiến** (forward fix, tức một migration mới sửa lại) thay vì `migrate:rollback`. Lý do: `down()` có thể làm mất dữ liệu, và code chạy song song có thể đã ghi dữ liệu theo schema mới.
- **S3**: versioning (Bước 48) khôi phục được object bị xóa hoặc ghi đè trong 30 ngày.

**(4) Tại sao:** Đây là tuyến phòng thủ cuối cùng.

**(5) Vị trí:** Disaster Recovery.

**(6) Điều kiện:** Bước 69–70.

**(7) Công cụ:** Docker Compose, AWS CLI.

**(8)(9)(10) Thao tác:**

**A. Diễn tập restore** (an toàn, không đụng tới DB thật), trên **EC2**:
```bash
cd /opt/learnova
C=(docker compose --project-name learnova --project-directory /opt/learnova --env-file release.env -f docker-compose.prod.yml)
LATEST=$(ls -1t backups/learnova-*.sql.gz | head -1); echo "$LATEST"
"${C[@]}" exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "CREATE DATABASE learnova_restore_check CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"'
gunzip -c "$LATEST" | "${C[@]}" exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot learnova_restore_check'
"${C[@]}" exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "SELECT (SELECT COUNT(*) FROM learnova.users) AS live_users, (SELECT COUNT(*) FROM learnova_restore_check.users) AS restored_users;"'
"${C[@]}" exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "DROP DATABASE learnova_restore_check;"'
```
- `gunzip -c` giải nén ra stdout rồi pipe thẳng vào `mysql` trong container (`-T` để stdin chạy được qua pipe).
- So sánh số user giữa DB thật và DB vừa restore. Chênh lệch nhỏ là bình thường (dữ liệu phát sinh sau thời điểm backup).
- `DROP DATABASE` **chỉ** áp dụng cho database diễn tập vừa tạo. Hãy kiểm tra kỹ tên trước khi chạy.

**B. Restore thật** (chỉ khi dữ liệu production bị hỏng, và **phải được nhóm phê duyệt**):
```bash
"${C[@]}" exec -T -u www-data app php artisan down --retry=60
/opt/learnova/backup-db.sh before-restore
gunzip -c backups/<CHOSEN_BACKUP>.sql.gz | "${C[@]}" exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u"$MYSQL_USER" "$MYSQL_DATABASE"'
"${C[@]}" exec -T -u www-data app php artisan up
```
- `down --retry=60` hiển thị trang bảo trì (HTTP 503 kèm header `Retry-After`).
- Backup thêm trạng thái hiện tại **trước khi** ghi đè, để còn đường lùi.
- Dump của `mysqldump` mặc định có lệnh `DROP TABLE IF EXISTS` cho từng bảng, nên import sẽ thay thế toàn bộ dữ liệu của các bảng có trong dump.

Với **RDS**: Console → RDS → database → **Actions** → *Restore to point in time* → tạo instance **mới**, rồi đổi `DB_HOST` sang endpoint mới (sau khi đã kiểm tra dữ liệu).

**C. Disaster Recovery — mất EC2:**
1. Tạo EC2 mới theo Bước 40–43 (hoặc *Create volume* từ EBS snapshot gần nhất rồi gắn vào máy mới).
2. Chép lại các file env từ bản sao lưu an toàn (trình quản lý mật khẩu). **`APP_KEY` phải giống cũ.**
3. Khởi động DB rỗng → restore dump mới nhất từ `s3://<BACKUP_BUCKET>/mysql/` (tải về bằng quyền admin của bạn).
4. `deploy.sh <LAST_GOOD_SHA>`; chuyển Elastic IP sang máy mới; cập nhật `EC2_INSTANCE_ID` trong GitHub Variables và trong policy của role deploy.
5. File S3 (video, thumbnail) không bị ảnh hưởng vì nằm ngoài EC2.

**(11)(12) File:** Không có.

**(13) UI:** RDS (PITR), EC2 Snapshots, S3 Versions.

**(14) Kết quả:** Diễn tập restore thành công; có ghi chú RTO thực tế (thời gian thực hiện).

**(15) Kiểm tra:** Ghi lại số `restored_users` và thời gian diễn tập vào Phụ lục G.

**(16)(17) Lỗi:**

| Lỗi | Nguyên nhân | Khắc phục |
|---|---|---|
| `ERROR 1049 Unknown database` | Chưa tạo DB diễn tập | Lệnh `CREATE DATABASE` |
| Không giải mã được dữ liệu `payout_account` sau DR | `APP_KEY` khác | Dùng `APP_KEY` cũ (hoặc `APP_PREVIOUS_KEYS`) |

**(18) Rủi ro:** Restore thật làm mất dữ liệu phát sinh sau thời điểm backup. **Cấm** dùng `migrate:fresh`/`db:wipe` làm "cách sửa nhanh".

**(19) Rollback:** Dùng dump `before-restore` vừa tạo.

**(20) Checklist:**
- [ ] Diễn tập restore A thành công (RTO: ____ phút)
- [ ] Hiểu quy trình B và C
- [ ] `APP_KEY` + env đã sao lưu ngoài server

**(21) Câu hỏi:** Migration bản mới đổi tên cột `title` thành `name`, và bản đó bị lỗi. Vì sao rollback image không cứu được?
<details><summary>Đáp án</summary>Schema đã đổi thành <code>name</code>, trong khi code cũ vẫn truy vấn <code>title</code>, nên bản cũ cũng lỗi. Cách đúng: tách đổi tên thành nhiều release (thêm cột mới → ghi cả hai cột → chuyển code đọc sang cột mới → xóa cột cũ), hoặc sửa tiến bằng một migration mới.</details>

---

<a id="phase-16"></a>
## PHASE 16 — Final Testing & Production Acceptance

### Bước 73 — Tổng hợp bằng chứng kiểm thử tự động (pipeline)

**(2) Mục tiêu:** Lập bảng tình huống bắt buộc kèm bằng chứng.

**(3) Kiến thức nền:** **Acceptance criteria** là tiêu chí nghiệm thu đo được. Mỗi dòng chỉ được đánh dấu VERIFIED khi có link hoặc ảnh chụp làm bằng chứng.

**(4) Tại sao:** Yêu cầu của dự án: "Chỉ đánh dấu VERIFIED khi có bằng chứng thực tế".

**(5) Vị trí:** Nghiệm thu.

**(6) Điều kiện:** Phase 4, 12, 15.

**(7) Công cụ:** GitHub Actions, `gh`.

**(8) Bảng tình huống:**

| # | Tình huống | Bước | Trạng thái | Bằng chứng (link/ảnh) |
|---|---|---|---|---|
| T1 | Push code hợp lệ → CI pass | 24 | NOT VERIFIED | |
| T2 | Push code lỗi → CI fail | 24 | NOT VERIFIED | |
| T3 | PR có test fail → không merge được | 12, 24 | NOT VERIFIED / BLOCKED (nếu không có ruleset) | |
| T4 | Docker build fail → không deploy | 57 (gate yêu cầu CI success) | NOT VERIFIED | |
| T5 | Security check nghiêm trọng → xử lý theo D9 | 23 | NOT VERIFIED | |
| T6 | Deploy thành công | 59 | NOT VERIFIED | |
| T7 | Health check fail → deployment failed | 60 | NOT VERIFIED | |
| T8 | Rollback về version trước | 60, 71 | NOT VERIFIED | |
| T9 | Production manual approval | 58 | NOT VERIFIED / BLOCKED | |
| T10 | Secrets không xuất hiện trong logs | 60 (Drill 4) | NOT VERIFIED | |
| T11 | Laravel kết nối MySQL | 47 | NOT VERIFIED | |
| T12 | S3 upload thumbnail | 51, 55 (F1) | NOT VERIFIED | |
| T13 | S3 video playback (Range 206) | 51, 55 (F8) | NOT VERIFIED | |
| T14 | Tài liệu PDF | 55 (F3, F9) | NOT VERIFIED | |

**(9)(10) Câu lệnh thu thập link:**
```bash
gh run list --repo tienes607/Learnova --limit 30 --json databaseId,workflowName,headBranch,conclusion,url \
  --jq '.[] | "\(.workflowName)\t\(.headBranch)\t\(.conclusion)\t\(.url)"'
```

**(11)(12) File:** Điền vào bảng trên (trong tài liệu này).

**(13) UI:** GitHub Actions.

**(14) Kết quả:** T1–T14 có trạng thái **đúng sự thật**.

**(15) Kiểm tra:** Không có dòng VERIFIED nào thiếu bằng chứng.

**(16)(17) Lỗi:** Không áp dụng.

**(18) Rủi ro:** Ghi VERIFIED mà không có bằng chứng sẽ dẫn tới quyết định go-live sai.

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] T1–T14 điền đủ

**(21) Câu hỏi:** Nếu không có ruleset, T3 có thể được ghi VERIFIED không?
<details><summary>Đáp án</summary>Không, nếu tiêu chí là "không thể merge". Khi đó ghi BLOCKED (do gói GitHub), kèm ghi chú: CI vẫn đỏ, và cổng deploy (gate) vẫn chặn được SHA chưa qua CI.</details>

---

### Bước 74 — Kiểm thử chức năng, phân quyền và bảo mật

**(2) Mục tiêu:** Nghiệm thu Authentication, Authorization, Student/Instructor/Admin, Livewire và các điểm bảo mật cơ bản.

**(3) Kiến thức nền:**
- **IDOR** (Insecure Direct Object Reference): đổi ID hoặc slug trên URL để truy cập dữ liệu của người khác.
- **Port scan**: kiểm tra từ bên ngoài, chỉ được thấy cổng 80/443 mở.

**(4) Tại sao:** Hạ tầng an toàn nhưng phân quyền sai thì vẫn lộ dữ liệu.

**(5) Vị trí:** Nghiệm thu.

**(6) Điều kiện:** Bước 55; tài khoản QA cho 3 vai trò.

**(7) Công cụ:** Trình duyệt, curl, `nmap` (`sudo pacman -S --needed nmap`).

**(8) Bảng kiểm thử:**

| # | Hạng mục | Kịch bản | Kỳ vọng |
|---|---|---|---|
| S1 | Authentication | Đăng nhập sai mật khẩu nhiều lần | Bị từ chối. **Lưu ý B6**: chưa có throttle `/login`, nên ghi nhận là rủi ro |
| S2 | Authentication | Tài khoản bị khóa (`status=locked`) đăng nhập | Bị chặn (`EnsureUserIsActive`) |
| S3 | Authorization | Student mở `/admin`, `/instructor` | 403 hoặc chuyển hướng |
| S4 | Authorization (IDOR) | Student mở `/learn/<slug-chưa-mua>` | 403 |
| S5 | Authorization (IDOR) | Instructor A mở `/instructor/courses/<id-của-B>/edit` | 403 |
| S6 | Livewire | Upload trong Course Studio, curriculum kéo-thả | Hoạt động; không lỗi 419 |
| S7 | Admin Dashboard | Các trang `/admin/*` chính | 200. Không Save form khóa học (B1) |
| S8 | Instructor Dashboard | `/instructor`, `/instructor/courses` | 200 |
| S9 | Student Learning | `/my-courses`, `/learn/{slug}`, tiến độ, hoàn thành bài ≥ 90% | Hoạt động |
| S10 | Payment sandbox | F10 | Theo Q6 / B3 / B4 |
| S11 | Cổng mở | `nmap` từ Internet | Chỉ 80, 443 |
| S12 | Trang lỗi | `/khong-ton-tai`, gây lỗi 500 | Không có stack trace |
| S13 | S3 | URL object không ký | 403 |
| S14 | Header | `curl -sI https://<DOMAIN>/` | Có HSTS, `X-Content-Type-Options` |

**(9)(10) Câu lệnh:**
```bash
nmap -Pn -p 1-1024,3306,9000 <EC2_PUBLIC_IP>
curl -sI https://<DOMAIN>/ | grep -iE 'strict-transport|x-content-type|referrer-policy|x-powered-by'
```
- `nmap -Pn` bỏ qua bước ping (AWS mặc định chặn ICMP); quét các cổng 1–1024 và 2 cổng nhạy cảm 3306, 9000. Kỳ vọng chỉ `80/tcp open`, `443/tcp open`.
- **Chỉ quét máy của chính bạn.**

**(11)(12) File:** Bảng trên.

**(13) UI:** Trình duyệt (DevTools).

**(14) Kết quả:** S1–S14 có trạng thái kèm bằng chứng; các blocker đã biết được ghi đúng.

**(15) Kiểm tra:** Không có cổng nào ngoài 80/443.

**(16)(17) Lỗi:** Thấy 3306 mở → đã publish cổng DB hoặc SG sai. **Đóng ngay.**

**(18) Bảo mật:** Không thử tấn công hệ thống của người khác.

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] S1–S14 điền đủ

**(21) Câu hỏi:** Vì sao S4 và S5 (IDOR) quan trọng với nền tảng học trả phí?
<details><summary>Đáp án</summary>Nếu đổi slug hay ID mà xem được khóa học chưa mua, hoặc sửa được khóa học của giảng viên khác, thì doanh thu và quyền sở hữu nội dung bị xâm phạm trực tiếp. Đây là lỗi phân quyền phổ biến nhất ở ứng dụng web.</details>

---

### Bước 75 — Performance, Browser E2E và ký nghiệm thu production

**(2) Mục tiêu:** Đo hiệu năng nhẹ, kiểm thử trên trình duyệt thật, và ra quyết định go-live.

**(3) Kiến thức nền:**
- **Performance test trên production** chỉ ở mức **nhẹ** và **chỉ đọc** (GET trang công khai). Test tải nặng làm trong CI (container cô lập) hoặc trên staging.
- **Browser E2E** (Playwright/Dusk) **chưa cài** trong repo (báo cáo L.8). Thêm vào là thay đổi dependency, nên cần phê duyệt (D21). Hiện tại làm **kiểm thử trình duyệt thủ công**.

**(4) Tại sao:** Ra quyết định go-live dựa trên bằng chứng.

**(5) Vị trí:** Nghiệm thu cuối.

**(6) Điều kiện:** Bước 73–74.

**(7) Công cụ:** k6 (qua Docker), trình duyệt.

**(8)(9)(10) Thao tác:**

Test nhẹ, chỉ GET trang công khai (**không** gọi IPN), trên **máy bạn**:
```bash
mkdir -p /tmp/learnova-k6
cat > /tmp/learnova-k6/public-pages.js <<'EOF'
import http from 'k6/http';
import { check, sleep } from 'k6';
export const options = { vus: 3, duration: '30s', thresholds: { http_req_failed: ['rate<0.01'], http_req_duration: ['p(95)<1500'] } };
const base = __ENV.BASE_URL;
export default function () {
  for (const path of ['/up', '/', '/courses']) {
    const res = http.get(`${base}${path}`);
    check(res, { [`${path} is 200`]: (r) => r.status === 200 });
  }
  sleep(1);
}
EOF
docker run --rm -v /tmp/learnova-k6:/scripts:ro grafana/k6:0.54.0 run -e BASE_URL=https://<DOMAIN> /scripts/public-pages.js
```
- 3 VU trong 30 giây, chỉ gửi GET tới 3 trang công khai. Ngưỡng: lỗi < 1%, p95 < 1.5 giây.
- File nằm trong `/tmp`, không thêm vào repo.

Kiểm thử trình duyệt thủ công: Chrome/Firefox (máy tính) + một trình duyệt di động, với các luồng F1–F11/S6–S9: responsive, Console không lỗi, phát video, Livewire.

**Ký nghiệm thu go-live** (điền vào Phụ lục G):

| Tiêu chí | Bắt buộc | Trạng thái |
|---|---|---|
| T1–T14 không có FAILED | ✔ | |
| S1–S14 không có FAILED nghiêm trọng | ✔ | |
| Blocker B1–B5 đã xử lý **hoặc** được nhóm chấp nhận rủi ro bằng văn bản | ✔ | |
| HTTPS (nếu có người dùng thật) | ✔ | |
| Backup + diễn tập restore | ✔ | |
| Budget alert | ✔ | |

**(11)(12) File:** `/tmp/learnova-k6/public-pages.js` (tạm).

**(13) UI:** Trình duyệt.

**(14) Kết quả:** p95 đo được trên production; quyết định **GO / NO-GO** có lý do rõ ràng.

**(15) Kiểm tra:** Ghi p95 và quyết định vào Phụ lục G.

**(16)(17) Lỗi:** p95 cao → kiểm tra `docker stats` và CPU credit (Bước 66).

**(18) Rủi ro:** Không chạy `tests/api/load.js` (gọi IPN) vào production, vì blocker B4.

**(19) Rollback:** Không áp dụng.

**(20) Checklist:**
- [ ] k6 nhẹ trên production (p95: ____ ms)
- [ ] Kiểm thử trình duyệt thủ công
- [ ] Browser E2E tự động: BLOCKED (D21) hoặc đã thêm khi được duyệt
- [ ] Quyết định GO/NO-GO đã ghi

**(21) Câu hỏi:** Vì sao p95 tốt hơn trung bình (average) khi đánh giá hiệu năng?
<details><summary>Đáp án</summary>Trung bình che giấu các request chậm. p95 nghĩa là 95% request nhanh hơn ngưỡng này, phản ánh trải nghiệm của cả nhóm người dùng gặp tình huống xấu.</details>

---

<a id="phase-17"></a>
## PHASE 17 — Daily Development Workflow

### Bước 76 — Quy trình làm việc hằng ngày sau khi có CI/CD

**(2) Mục tiêu:** Mọi thành viên làm việc theo cùng một luồng an toàn.

**(3) Kiến thức nền:**
```mermaid
flowchart LR
  A[git switch -c feature/...] --> B[Code + test local]
  B --> C[git push]
  C --> D[Pull Request]
  D --> E{CI: quality · secrets · ci}
  E -- đỏ --> B
  E -- xanh --> F[Code Review theo CODEOWNERS]
  F --> G[Merge vào main]
  G --> H[CI trên main + publish ECR :sha]
  H --> I[Run workflow Deploy :sha]
  I --> J{Health check}
  J -- OK --> K[Website cập nhật]
  J -- Fail --> L[Tự rollback + run đỏ]
```

**(4) Tại sao:** Quy trình giúp không ai vô tình phá production.

**(5) Vị trí:** Toàn bộ vòng đời.

**(6) Điều kiện:** Phase 0–16.

**(7) Công cụ:** git, gh, Docker Compose dev.

**(8)(9)(10) Tình huống cụ thể:**

**a) Bạn sửa một chức năng Student:**
```bash
git switch main && git pull --ff-only
git switch -c feature/student-<mo-ta>
# ... code ...
docker compose exec -T app vendor/bin/pint --dirty
docker compose exec -T app php -d memory_limit=1G vendor/bin/pest --compact --filter=<TênTest>
docker compose exec -T app node --test tests/Unit/*.test.js
git add -p && git commit -m "feat(student): <mô tả>"
git push -u origin feature/student-<mo-ta>
gh pr create --repo tienes607/Learnova --base main --fill
```
- `pint --dirty` chỉ format các file đang thay đổi.
- `--filter` chạy test liên quan; CI sẽ chạy toàn bộ.
- `git add -p` duyệt từng đoạn thay đổi trước khi stage, tránh commit nhầm.
- `--fill` lấy tiêu đề và mô tả PR từ commit.

**b) Đồng đội sửa Admin hoặc Payment:** họ tạo PR. Bạn **review** nếu được CODEOWNERS chỉ định, nhưng **không** sửa code module của họ. Nếu PR đụng tới Shared (routes, migrations, layouts), cùng nhau thảo luận trong PR.

**c) CI thất bại:** mở run → job đỏ → step đỏ → đọc lỗi; tải artifact `test-reports` (JUnit) nếu là lỗi Pest. Tái hiện bằng đúng lệnh đó ở local (Phase 3). Sửa trên **cùng nhánh** rồi push lại; CI tự chạy lại. **Không** sửa test để ép pass.

**d) Có migration mới:** viết theo **expand–contract** (thêm cột nullable hoặc có default; không xóa hay đổi tên trong cùng release). Chạy `php artisan migrate` ở local và test cả `migrate:rollback --step=1` ở **local**. CI sẽ migrate trên MySQL sạch. Khi deploy, `deploy.sh` tự backup rồi migrate trước khi chuyển container.

**(11)(12) File:** Không có.

**(13) UI:** GitHub PR, tab Checks, nút Merge.

**(14) Kết quả:** Mọi thay đổi lên production đều đi qua PR → CI → main → Deploy.

**(15) Kiểm tra:** `git log --first-parent main` chỉ gồm các merge commit của PR.

**(16)(17) Lỗi:** PR báo *This branch is out-of-date* → `git merge origin/main` vào nhánh feature (không rebase nhánh đã chia sẻ).

**(18) Bảo mật:** Không commit `.env`; gitleaks trong CI sẽ bắt.

**(19) Rollback:** Bước 71.

**(20) Checklist:**
- [ ] Nhóm thống nhất luồng a–d

**(21) Câu hỏi:** Vì sao chạy `--filter` ở local là đủ, dù CI chạy toàn bộ test?
<details><summary>Đáp án</summary>Chạy test liên quan ở local cho phản hồi nhanh khi code. CI là lưới an toàn cuối cùng, chạy toàn bộ test trên môi trường sạch để bắt các ảnh hưởng ngoài dự kiến tới module khác.</details>

---

### Bước 77 — Xử lý sự cố thường gặp: CD fail, lỗi production, credentials hết hạn

**(2) Mục tiêu:** Có phản xạ đúng với các sự cố thường gặp.

**(3) Kiến thức nền:** Credential trong hệ thống Learnova có **thời hạn khác nhau**:

| Credential | Thời hạn | Gia hạn |
|---|---|---|
| AWS SSO trên laptop (`learnova-dev`, `learnova-admin`) | Vài giờ (theo cấu hình SSO) | `aws sso login --profile <p>` |
| Instance Profile trên EC2 | Tự xoay vòng (khoảng 6 giờ) | Tự động qua IMDS |
| GitHub OIDC → AWS | ~1 giờ mỗi job | Tự động mỗi run |
| Token `docker login` ECR | 12 giờ | `deploy.sh` login lại mỗi lần chạy |
| Chứng chỉ Let's Encrypt | 90 ngày | Cron (Bước 63) |
| VNPay sandbox secret | Theo VNPay | Thủ công |

**(4) Tại sao:** Phần lớn sự cố "đột nhiên hỏng" đều do hết hạn hoặc thay đổi cấu hình.

**(5) Vị trí:** Vận hành.

**(6) Điều kiện:** Toàn bộ.

**(7) Công cụ:** gh, SSM, AWS CLI.

**(8)(9)(10) Playbook:**

**CD thất bại:**
1. Xem run Deploy: lỗi ở `gate` (CI chưa xanh, SHA sai), ở bước OIDC (trust/variables), ở `describe-images` (chưa publish), hay ở SSM (`deploy.sh`)?
2. Lỗi ở SSM: đọc stdout trong log; trên server xem `tail releases.log`. Nếu `deploy.sh` đã rollback thì website vẫn chạy bản cũ, nên **không cần vội**.
3. Sửa nguyên nhân → merge → deploy lại.

**Website production lỗi sau deploy:** Bước 71 (Cách 1) ngay lập tức, rồi điều tra sau.

**AWS credentials hết hạn:**
```bash
aws sts get-caller-identity --profile learnova-dev || aws sso login --profile learnova-dev
docker compose up -d app
```
Trên laptop, `docker-compose.override.yml` mount thư mục `~/.aws/sso/cache`. Sau khi login lại, container dev đọc được token mới (restart app nếu vẫn lỗi). Trên EC2: nếu S3 báo lỗi credential, kiểm tra `aws sts get-caller-identity` trên host, hop limit và việc instance profile còn được gắn không.

**Chứng chỉ sắp hoặc đã hết hạn:** `cat /var/log/learnova-certbot.log`; chạy tay lệnh `renew` (Bước 63), rồi `nginx -s reload`.

**Ổ đĩa đầy:** `docker system df`; `docker image prune -af --filter until=168h`; xóa backup cũ trong `/opt/learnova/backups` (đã có trên S3); xem xét tăng kích thước EBS (*Modify volume*, rồi `growpart` + `resize2fs`).

**(11)(12) File:** Không có.

**(13) UI:** GitHub Actions, AWS Console.

**(14) Kết quả:** Xử lý được các sự cố phổ biến mà không cần hỗ trợ.

**(15) Kiểm tra:** Tự diễn tập: để SSO hết hạn → container dev báo lỗi S3 → login lại → hết lỗi.

**(16)(17) Lỗi:** Xem Phụ lục H.

**(18) Bảo mật:** Không bao giờ "sửa nhanh" bằng cách tạo access key dài hạn.

**(19) Rollback:** Bước 71.

**(20) Checklist:**
- [ ] Đọc hiểu playbook
- [ ] Đã diễn tập SSO hết hạn

**(21) Câu hỏi:** Pipeline CD có bao giờ "hết hạn credential" giống laptop không? Vì sao?
<details><summary>Đáp án</summary>Không, theo nghĩa cần người can thiệp. Mỗi job xin JWT OIDC mới và đổi lấy credential AWS mới (khoảng 1 giờ). Không có secret dài hạn nào để hết hạn hay phải xoay vòng. Đây là lợi ích lớn nhất của OIDC.</details>

---

<a id="phu-luc-a"></a>
## Phụ lục A — Bảng thuật ngữ

| Thuật ngữ | Giải thích ngắn | Trong Learnova |
|---|---|---|
| CI | Tự động build và test mỗi thay đổi | `ci.yml` |
| Continuous Delivery | Luôn sẵn sàng deploy, người bấm | `deploy.yml` + `workflow_dispatch` |
| Continuous Deployment | Tự deploy khi CI xanh | `workflow_run` (D16) |
| Workflow / Job / Step | File YAML / nhóm bước trên 1 runner / 1 lệnh | `quality`, `secrets`, `ci`, `publish`, `gate`, `deploy` |
| Runner | Máy ảo chạy job | `ubuntu-latest` |
| Artifact | File lưu sau job | `test-reports`, `trivy-reports`, `release-images` |
| Cache | Lưu dependency giữa các run | Composer cache |
| Secret / Variable | Cấu hình bí mật / không bí mật | Chỉ dùng Variables + OIDC |
| Environment | Môi trường deploy có quy tắc bảo vệ | `production` |
| Container image / Container | Khuôn bất biến / tiến trình đang chạy | `learnova-app:<sha>` |
| Registry / Repository | Kho image | ECR `learnova-app`, `learnova-web` |
| Tag / Digest | Nhãn / hash định danh image | `<sha>` / `sha256:...` |
| Multi-stage build | Nhiều `FROM` trong một Dockerfile | Stage `app`, `web` |
| Health check | Endpoint kiểm tra sống | `/up` |
| Smoke test | Kiểm tra nhanh sau deploy | `curl /up`, `/login` |
| Regression test | Chạy lại toàn bộ test | Pest 778+ |
| Rollback | Quay lại phiên bản trước | `deploy.sh <SHA cũ>` |
| Immutable deployment | Không sửa server, chỉ thay image | Tag SHA, IMMUTABLE |
| Expand–contract | Migration tương thích ngược | Thêm trước, xóa sau |
| IaC | Hạ tầng mô tả bằng code | Chưa dùng (Terraform: hướng nâng cấp) |
| OIDC | Liên kết danh tính, không cần secret | GitHub → AWS STS |
| IAM Role / Instance Profile | Danh tính tạm thời / gắn role vào EC2 | `learnova-ec2-role` |
| IMDSv2 | Dịch vụ metadata EC2 dùng token | Hop limit 2 cho Docker |
| SSM Run Command | Gửi lệnh tới EC2 không cần SSH | `Learnova-Deploy` |
| Security Group | Tường lửa stateful | `learnova-web-sg` |
| Presigned URL | URL S3 có chữ ký và thời hạn | Video 15 phút, PDF 5 phút |
| Range request | Tải một đoạn byte (206) | Tua video |
| RPO / RTO | Dữ liệu tối đa mất / thời gian khôi phục | Backup hằng ngày |

---

<a id="phu-luc-b"></a>
## Phụ lục B — Bảng tổng hợp AWS Resources

| Tài nguyên | Tên | Mục đích | Bước | Tính phí? | Cách xóa an toàn |
|---|---|---|---|---|---|
| IAM OIDC provider | token.actions.githubusercontent.com | GitHub → AWS | 35 | Không | `delete-open-id-connect-provider` |
| IAM Role | `learnova-gha-ecr-push` | CI push ECR | 38 | Không | delete-role-policy → delete-role |
| IAM Role | `learnova-gha-deploy` | CD qua SSM | 56 | Không | như trên |
| IAM Role + Profile | `learnova-ec2-role` / `learnova-ec2-profile` | EC2 → ECR/S3/SSM | 39 | Không | remove-role-from-instance-profile → … |
| ECR repo | `learnova-app`, `learnova-web` | Lưu image | 36 | Có (GB-tháng) | `delete-repository --force` |
| Security Group | `learnova-web-sg` (+ `learnova-db-sg` nếu RDS) | Tường lửa | 39, 46 | Không | `delete-security-group` |
| EC2 | `learnova-production` (t3.small) | Chạy app | 40 | **Có (giờ)** | Tắt termination protection → Terminate |
| EBS gp3 30 GiB | (theo instance) | Ổ đĩa | 40 | **Có (GB-tháng, kể cả khi Stopped)** | Xóa cùng instance |
| Public IPv4 / EIP | — | Truy cập Internet | 40, 44 | **Có (giờ)** | Disassociate → Release |
| RDS (tùy chọn) | `learnova-production` | DB | 46 | **Có (giờ + GB)** | Tắt deletion protection → Delete (snapshot cũng tốn phí) |
| S3 | `learnova-prod-thumbnails-*`, `learnova-prod-lessons-*` | Media | 48 | Có (GB + request + transfer) | Empty (mọi version) → Delete |
| S3 | `learnova-prod-backups-*` | Backup DB | 69 | Có (nhỏ) | như trên |
| SSM Document | `Learnova-Deploy` | Lệnh deploy | 56 | Không | `delete-document` |
| SNS + CloudWatch alarms | `learnova-alerts`, 3 alarm | Cảnh báo | 66 | Có thể (nhỏ) | delete-alarms, delete-topic |
| DLM policy + snapshots | — | Snapshot EBS | 70 | Có (GB-tháng) | Disable policy, xóa snapshot |
| Budget | `learnova-monthly` | Cảnh báo chi phí | 33 | Không (cơ bản) | delete-budget |

---

<a id="phu-luc-c"></a>
## Phụ lục C — Dự toán chi phí (nguồn AWS chính thức)

**Nguồn và thời điểm kiểm tra:** Giá On-Demand khu vực **Asia Pacific (Singapore) ap-southeast-1**, lấy từ dữ liệu giá công khai của AWS (`b0.p.awsstatic.com/pricing/2.0/meteredUnitMaps/...`, cùng nguồn dữ liệu với trang giá và AWS Pricing Calculator). Ngày công bố trong file dữ liệu: EC2/EBS **11/12/2026**, RDS **14/12/2026**, VPC (IPv4)/ECR/S3 **10/12/2026**. Kiểm tra ngày **14/12/2026**. Giá có thể thay đổi. Hãy kiểm tra lại tại các trang chính thức ở Phụ lục J trước khi tạo tài nguyên. Tháng tính bằng **730 giờ**.

**Đơn giá:**

| Hạng mục | Đơn giá (USD) | Ghi chú |
|---|---|---|
| EC2 t3.micro (2 vCPU, 1 GiB) | 0.0132 / giờ | Linux |
| EC2 t3.small (2 vCPU, 2 GiB) | 0.0264 / giờ | Linux |
| EC2 t3.medium (2 vCPU, 4 GiB) | 0.0528 / giờ | Linux |
| EC2 t4g.small (ARM) | 0.0212 / giờ | Cần image multi-arch, chưa dùng |
| EBS gp3 | 0.096 / GB-tháng | |
| EBS snapshot | 0.05 / GB-tháng | Gia tăng |
| Public IPv4 (in-use hoặc idle, kể cả EIP) | 0.005 / giờ | |
| RDS MySQL db.t4g.micro Single-AZ | 0.025 / giờ | |
| RDS MySQL db.t3.micro Single-AZ | 0.026 / giờ | |
| RDS gp3 storage Single-AZ | 0.138 / GB-tháng | |
| RDS snapshot (ngoài hạn mức miễn phí) | 0.095 / GB-tháng | |
| ECR storage | 0.10 / GB-tháng | |
| S3 Standard (50 TB đầu) | 0.025 / GB-tháng | Chưa gồm request |
| Data transfer ra Internet | **NOT VERIFIED** | Xem trang giá EC2 → Data Transfer; AWS có hạn mức miễn phí hằng tháng cho data transfer out (kiểm tra lại) |
| CloudWatch alarm / custom metric, SNS, Route 53 | **NOT VERIFIED** | Xem trang giá tương ứng |
| ECS Fargate, ALB | **NOT VERIFIED** | Chỉ cần nếu chọn phương án C |

**Ước tính theo phương án** (on-demand, chưa trừ credits hay Free Tier):

| Thành phần | **A** (t3.small + MySQL Docker) | **B** (t3.small + RDS db.t4g.micro) | **B-lite** (t3.micro + RDS) |
|---|---|---|---|
| EC2 | 19.27 | 19.27 | 9.64 |
| EBS 30 GB | 2.88 | 2.88 | 2.88 |
| Public IPv4 | 3.65 | 3.65 | 3.65 |
| RDS instance | — | 18.25 | 18.25 |
| RDS storage 20 GB | — | 2.76 | 2.76 |
| ECR (~1 GB) | 0.10 | 0.10 | 0.10 |
| S3 media (~20 GB) | 0.50 | 0.50 | 0.50 |
| EBS snapshots (≤ 30 GB) | ≤ 1.50 | ≤ 1.50 | ≤ 1.50 |
| **Tổng / tháng (USD)** | **≈ 26.4 – 27.9** | **≈ 47.4 – 48.9** | **≈ 37.8 – 39.3** |
| Theo giờ | ≈ 0.036 | ≈ 0.065 | ≈ 0.052 |
| Chưa tính | Data transfer, request S3, CloudWatch | như A | như A |

**Free Tier / Credits:** Chính sách Free Tier của AWS đã thay đổi theo thời gian: tài khoản mới có thể dùng gói Free kèm **credits**, tài khoản cũ có Free Tier 12 tháng theo giờ sử dụng. **NOT VERIFIED cho tài khoản của bạn.** Hãy xem **Billing → Free Tier / Credits** (Q1). Nếu tài khoản còn Free Tier 12 tháng cho `t3.micro`/`db.t3.micro`, phương án **B-lite** có thể gần như miễn phí trong thời gian đó (cần xác minh).

**Khi nào bắt đầu tính phí, và điều gì vẫn tính sau khi dừng:**

| Tài nguyên | Bắt đầu tính | Sau khi Stop/Delete vẫn tính? |
|---|---|---|
| EC2 | Khi *Running* | Stop: EBS + EIP vẫn tính |
| RDS | Khi *Available* | Stop (tối đa 7 ngày): storage + backup vẫn tính |
| EIP | Khi được cấp phát | Cho tới khi Release |
| S3 / ECR / Snapshot | Theo dung lượng | Cho tới khi xóa dữ liệu |

---

<a id="phu-luc-d"></a>
## Phụ lục D — Environment Variables production

| Biến | Giá trị production | Bí mật? | Ghi chú |
|---|---|---|---|
| `APP_ENV` | `production` | Không | Image đặt sẵn |
| `APP_DEBUG` | `false` | Không | Image đặt sẵn |
| `APP_KEY` | `base64:...` | **Có** | Không đổi sau khi có dữ liệu (cast `encrypted`) |
| `APP_URL` | `http://<EC2_PUBLIC_IP>` → `https://<DOMAIN>` | Không | Bước 64 |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `warning` | Không | |
| `DB_HOST` | `db` hoặc `<RDS_ENDPOINT>` | Không | |
| `DB_DATABASE` / `DB_USERNAME` | `learnova` / `learnova_app` | Không | Không dùng root |
| `DB_PASSWORD` | mạnh, 32 ký tự | **Có** | Trùng `MYSQL_PASSWORD` |
| `SESSION_DRIVER` / `CACHE_STORE` | `database` / `database` | Không | |
| `SESSION_SECURE_COOKIE` | `false` (HTTP) → `true` (HTTPS) | Không | |
| `QUEUE_CONNECTION` | `sync` | Không | Không cần worker |
| `AWS_DEFAULT_REGION` | `<AWS_REGION>` | Không | |
| `AWS_BUCKET` | `<PROD_THUMBNAIL_BUCKET>` | Không | |
| `AWS_LESSON_ASSETS_BUCKET` | `<PROD_LESSON_BUCKET>` | Không | |
| `AWS_PROFILE`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | **KHÔNG ĐẶT** | — | Dùng Instance Profile |
| `COURSE_BASIC_ENABLED` | theo nhóm | Không | Xác nhận ý nghĩa với nhóm |
| `COURSE_THUMBNAIL_DISK` | `course_thumbnails_s3` | Không | |
| `COURSE_THUMBNAIL_DELIVERY` | `stream` | Không | |
| `LESSON_ASSET_DISK` | `lesson_assets_s3` | Không | |
| `LESSON_VIDEO_MAX_KB` | `512000` | Không | Khớp `uploads.ini` 512M |
| `LESSON_VIDEO_URL_TTL_SECONDS` / `LESSON_DOCUMENT_URL_TTL_SECONDS` | `900` / `300` | Không | |
| `VNPAY_TMN_CODE` / `VNPAY_HASH_SECRET` | sandbox | **Có** (hash secret) | |
| `VNPAY_CALLBACK_BASE_URL` | `https://<DOMAIN>` | Không | |
| `MYSQL_*` (`.env.db`) | — | **Có** | Chỉ phương án MySQL Docker |
| `release.env`: `ECR_REGISTRY`, `AWS_REGION`, `IMAGE_TAG`, `COMPOSE_PROFILES`, `HEALTH_URL`, `BACKUP_BUCKET` | — | Không | Compose interpolation + script |

---

<a id="phu-luc-e"></a>
## Phụ lục E — GitHub Secrets & Variables

| Loại | Tên | Giá trị | Dùng ở | Bước |
|---|---|---|---|---|
| Secret (tự động) | `GITHUB_TOKEN` | Do GitHub cấp mỗi run | `gate` (đọc runs), GHCR (nếu dùng) | — |
| Variable | `AWS_REGION` | `<AWS_REGION>` | `publish`, `deploy` | 38 |
| Variable | `AWS_ECR_PUSH_ROLE_ARN` | `arn:aws:iam::<ID>:role/learnova-gha-ecr-push` | `publish` | 38 |
| Variable | `AWS_DEPLOY_ROLE_ARN` | `arn:aws:iam::<ID>:role/learnova-gha-deploy` | `deploy` | 56 |
| Variable | `EC2_INSTANCE_ID` | `<EC2_INSTANCE_ID>` | `deploy` | 56 |
| Variable | `PRODUCTION_URL` | `http://<IP>` → `https://<DOMAIN>` | `deploy` (environment URL, smoke test) | 56, 64 |

**Không có** secret AWS dài hạn, mật khẩu DB hay `APP_KEY` nào trong GitHub. Đây là chủ ý thiết kế.

---

<a id="phu-luc-f"></a>
## Phụ lục F — IAM Roles & Permissions

| Role | Ai assume (trust) | Quyền (permission) | Không được |
|---|---|---|---|
| `learnova-gha-ecr-push` | OIDC, `sub = repo:tienes607/Learnova:ref:refs/heads/main`, `aud = sts.amazonaws.com` | `ecr:GetAuthorizationToken` (*); push/describe trên `learnova-app`, `learnova-web` | Deploy, S3, IAM, repo ECR khác |
| `learnova-gha-deploy` | OIDC, `sub = repo:tienes607/Learnova:environment:production` | `ssm:SendCommand` (document `Learnova-Deploy` + 1 instance); `ssm:GetCommandInvocation`/`ListCommandInvocations` (*); `ecr:DescribeImages` (2 repo) | Chạy lệnh tùy ý, push image, S3 |
| `learnova-ec2-role` | `ec2.amazonaws.com` | `AmazonSSMManagedInstanceCore`; ECR pull (2 repo); S3 `List/Get/Put/PutObjectAcl/Delete` trên 2 bucket production; `s3:PutObject` trên `<BACKUP_BUCKET>/mysql/*` | Bucket dev, đọc/xóa backup, IAM |
| Permission set SSO `learnova-admin` | Bạn (SSO + MFA) | Quản trị (chỉ dành cho người) | Không dùng trong pipeline |
| Permission set SSO `learnova-dev` | Bạn (dev local) | S3 bucket dev | Production |

---

<a id="phu-luc-g"></a>
## Phụ lục G — Checklist tổng thể trước production & bảng tiến độ

> Cập nhật ngày **14/12/2026** (nhánh `integration/learnova-complete`, `HEAD`: `e4174ef`, Draft PR `#1` vào `main`).
> Quy ước trạng thái: `VERIFIED` (đã chạy thực tế & có bằng chứng), `READY` (đã sẵn sàng thực thi ngay khi phê duyệt), `PARTIAL` (đã xong một phần), `FAILED` (đã chạy nhưng thất bại), `BLOCKED` (chặn bởi điều kiện tiên quyết như SSO hết hạn / lỗi CI), `NOT VERIFIED` (chưa thực hiện / chưa có bằng chứng thực tế).

### Bảng tiến độ theo Phase

| Phase | Nội dung | Trạng thái | Bằng chứng | Bước tiếp theo |
|---|---|---|---|---|
| 0 | Audit & Discovery (Bước 1–3) | VERIFIED | Git/GH CLI audit (`14/12/2026`), Decision Log đã phê duyệt `D1, D2, D3, D5, D6, D7, D8, D10` (Bước 2 chủ động skip theo xác nhận người dùng) | Đã xong |
| 1 | Git Workflow (Bước 4–12) | VERIFIED | Đồng bộ `origin/AdminDashboard` lần 2 (`5503997` → merge `95682fc`, 14/12/2026): xử lý 2 conflict + route trùng `/learn/{course}`; backup `backup/integration-before-admin-sync-20261214-2127`; push fast-forward `e4174ef..95682fc..1e9a446`; Draft PR `#1` | Chờ CI xanh + review trước khi merge `main` |
| 2 | Architecture (Bước 13–14) | PARTIAL | Kiến trúc đã chốt ở `D5, D6, D7, D8`; chưa viết file ADR riêng (Bước 14) | Bước 14 (nếu cần lưu ADR trong repo) |
| 3 | Local CI Baseline (Bước 15–19) | VERIFIED | Docker stack OK, 37 migrations OK, `composer validate` + `pint` + Node 16/16 + `npm run build` + `package-release.sh` & `test-release.sh` PASS; baseline audit ghi nhận 84 Composer advisories, 13 npm vulns, 1 lỗi Pest upstream (`AdminFinanceTest:110`) | Đã xong baseline |
| 4 | GitHub Actions CI (Bước 20–25) | VERIFIED (nhánh integration) | Commit `1e9a446` (14/12/2026): run `49323728719` (`push`) và `49323750644` (`pull_request`, PR `#1`) đều **success** — `quality` ✔, `secrets` ✔, `ci` ✔ (Pest **978 passed / 8298 assertions**, package-release ✔, test-release ✔: OPcache `validate_timestamps=0`, Newman 3/3, k6 checks 100% & `http_req_failed` 0%, Trivy ✔ report-only), `publish` skipped (chỉ chạy khi push `main`). Artifact: `test-reports` (`junit.xml`, `clover.xml`), `trivy-reports` (`learnova-app.txt`, `learnova-web.txt`). 8 test S3 FAIL→pass trên runner (so JUnit run `49296719563`) | Bước 25: Branch Protection (BLOCKED → Method D); merge `main` khi được phê duyệt để `publish` GHCR chạy lần đầu |
| 5 | Docker Production (Bước 26–30) | VERIFIED | `opcache-production.ini` (`validate_timestamps=0`), `docker/production/*`, `deploy.sh` & `backup-db.sh` (`100755`, `shellcheck` 0 lỗi); Bước 30 diễn tập cục bộ PASS 100% sau khi fix 2 lỗi thực tế (`--log-bin-trust-function-creators=1` & xóa view thừa `livewire/auth/register.blade.php`) | Đã xong |
| 6 | AWS Account & Security (Bước 31–35) | PARTIAL | Bước 31–34 read-only (14/12/2026): `sts` OK cho `learnova-admin` (permission set `LearnovaBootstrapAdmin`) và `learnova-dev` (`LearnovaThumbnailDevelopment`), account 1 nơi, `ap-southeast-1`; 0 IAM user; chỉ 2 role SSO; **chưa có** GitHub OIDC provider; **đã có** 2 budget (`My Monthly Cost Budget` 100 USD, `My Zero-Spend Budget` 1 USD, mỗi budget 1 người nhận); chi tiêu tháng 0,929 USD (dự báo 2,088) | Phê duyệt Bước 35 (OIDC) — chưa tạo |
| 7 | ECR (Bước 36–38) | NOT VERIFIED | `describe-repositories` = 0 repo ở `ap-southeast-1` (14/12/2026); chưa tạo theo ràng buộc | Chờ phê duyệt tạo tài nguyên |
| 8 | EC2 (Bước 39–44) | NOT VERIFIED | Chưa tạo tài nguyên AWS theo ràng buộc | Chờ Phase 7 |
| 9 | Database (Bước 45–47) | NOT VERIFIED | `docker-compose.prod.yml` đã sẵn sàng (Bước 30 PASS local), chưa triển khai lên EC2 | Chờ Phase 8 |
| 10 | S3 (Bước 48–51) | PARTIAL | Audit 2 bucket dev (`learnova-dev-thumbnails` 4 object/0,37 MB, `learnova-dev-lesson-assets` 6 object/29,9 MB): BPA 4/4, `BucketOwnerEnforced`, SSE `AES256` + Bucket Key, Versioning `Enabled`, không CORS, policy `DenyInsecureTransport`, `IsPublic=False`; **thiếu lifecycle** (abort multipart, noncurrent expiry). Chưa có bucket prod | Phê duyệt Bước 48 (bucket prod) |
| 11 | Manual Deploy (Bước 52–55) | NOT VERIFIED | Chưa triển khai EC2 | Chờ Phase 8–10 |
| 12 | CD Pipeline (Bước 56–60) | NOT VERIFIED | Chưa tạo OIDC deploy role / `deploy.yml` | Chờ Phase 11 |
| 13 | Domain/HTTPS (Bước 61–64) | NOT VERIFIED | Chưa chốt `<DOMAIN>` | Chờ Phase 11 |
| 14 | Monitoring (Bước 65–68) | NOT VERIFIED | Chưa triển khai EC2 | Chờ Phase 11 |
| 15 | Backup & Rollback (Bước 69–72) | NOT VERIFIED | `backup-db.sh` đã kiểm chứng cục bộ ở Bước 30; chưa gắn cron/S3 backup trên EC2 | Chờ Phase 11 |
| 16 | Acceptance (Bước 73–75) | NOT VERIFIED | Chưa deploy production | Chờ Phase 11–15 |
| 17 | Daily Workflow (Bước 76–77) | NOT VERIFIED | Chưa go-live | Chờ Phase 16 |

### Bảng tổng hợp tiến độ toàn bộ 77 bước

| Bước | Tên bước | Trạng thái | Ghi chú / Bằng chứng |
|---|---|---|---|
| 1 | Tái xác nhận hiện trạng repository | VERIFIED | `git status`, `git branch -a -vv`, `gh run list` |
| 2 | Khắc phục cảnh báo `prowl` hook | NOT VERIFIED | Bỏ qua chủ động theo xác nhận người dùng |
| 3 | Lập Decision Log & thu thập thông tin | VERIFIED | Đã phê duyệt `D1, D2, D3, D5, D6, D7, D8, D10` |
| 4 | Chọn chiến lược Git (GitHub Flow + nhánh tích hợp) | VERIFIED | `D1` APPROVED; repo private, quyền WRITE |
| 5 | Đồng bộ remote & đo mức lệch `origin/AdminDashboard` | VERIFIED | `git fetch origin --prune`; phát hiện `fcc9814`, `2c5cc9e` |
| 6 | Sửa upstream đang trỏ nhầm | VERIFIED | Đã `--unset-upstream` trước khi push nhánh mới |
| 7 | Tạo backup branches trước khi đồng bộ | VERIFIED | 6 nhánh `backup/*` nguyên vẹn |
| 8 | Merge `origin/AdminDashboard` (`2c5cc9e`) an toàn | VERIFIED | Merge commit `0b1e614` (`--no-ff`) |
| 9 | Giải quyết conflict theo Module Ownership | VERIFIED | 2 file conflict + 1 test `CoursePublicationTest` (`39c23bb`) |
| 10 | Chạy regression tests sau merge | VERIFIED | Local: 964 pass / 1 fail upstream (`AdminFinanceTest:110`); Node 16/16; build OK |
| 11 | Push nhánh tích hợp & tạo Draft PR vào `main` | VERIFIED | Đã push `e4174ef`, tạo Draft PR `#1` (`https://github.com/tienes607/Learnova/pull/1`) |
| 12 | Branch Protection / phương án thay thế (Method D) | VERIFIED | Local `.git/hooks/pre-push` (`755`) chặn push trực tiếp `main` |
| 13 | Nắm vững khái niệm & chọn kiến trúc CI/CD | VERIFIED | Đã chốt `D5` (ECR), `D6` (`t3.small`), `D7` (MySQL Docker), `D8` (`ap-southeast-1`) |
| 14 | Ghi Architecture Decision Record (ADR) | READY | Có thể bổ sung file ADR vào `docs/adr/` nếu cần |
| 15 | Kiểm tra Docker services & công cụ | VERIFIED | `learnova-app-service` (PHP 8.3.37), `learnova-db` (MySQL 8.4.13), `learnova-webserver`, `aws-cli 2.42.4`, `gh` |
| 16 | Kiểm tra MySQL, cấu hình Laravel & migrations | VERIFIED | Dev/CI/Prod đều `mysql:8.4`; 37 migrations đồng nhất |
| 17 | Kiểm tra chất lượng (Composer, Pint, audit) | VERIFIED | `composer validate` & `pint` PASS; audit baseline: 84 Composer advisories, 13 npm vulns |
| 18 | Chạy Pest, Node unit tests & Vite build | VERIFIED | Local Pest 964/965, Node 16/16, Vite build `1.55s` |
| 19 | Chạy release pipeline cục bộ (`package-release` + `test-release`) | VERIFIED | Newman 3/3, k6 60/60 (p95 `22.32ms`) |
| 20 | Đọc kỹ `ci.yml` hiện tại | VERIFIED | Đã phân tích đầy đủ các job và thiếu sót |
| 21 | Sửa flaky smoke test `/up` trong `test-release.sh` | VERIFIED | Commit `3d6b760`; đã kiểm chứng thực tế |
| 22 | Nâng cấp `ci.yml` (triggers, Node tests, audit, JUnit) | VERIFIED | Commit `3c675fe`; `actionlint` PASS; chạy thật trên GH Actions (`quality` PASS 32s, `test-reports` 112 KB) |
| 23 | Security scanning (`gitleaks` + `Trivy`) | VERIFIED | Commits `077ac97`, `e4174ef`; GH Actions `secrets` PASS (7s); local `gitleaks` 0 leaks; local `Trivy` đã quét xong cả 2 image (CI step Trivy bị skip do Pest fail trước) |
| 24 | Push nhánh CI, xem kết quả GH Actions & diễn tập fail | FAILED | Runs `49296671273` (`push`) & `49296719563` (`pull_request`): `quality` PASS, `secrets` PASS, `ci` FAILED do 9 lỗi Pest (8 S3 bucket env + 1 `AdminFinanceTest:110`) |
| 25 | Chốt required status checks & theo dõi chi phí Actions | BLOCKED | Chờ `ci` xanh hoàn toàn trên PR `#1` |
| 26 | Phân biệt Docker dev/prod & phân tích `Dockerfile.release` | VERIFIED | Đã kiểm chứng các khoảng trống P1–P7 |
| 27 | Tối ưu OPcache cho image release | VERIFIED | Commit `ea11085`; release `validate_timestamps="0"`, dev `"1"` |
| 28 | Tạo `docker-compose.prod.yml` & env templates | VERIFIED | Commits `ade1e25`, `7015fa1`; `docker compose config` PASS; `.gitignore` chặn 3 file env |
| 29 | Viết `deploy.sh` & `backup-db.sh` | VERIFIED | Commit `37e90c7`; mode `100755`, `shellcheck` 0 lỗi |
| 30 | Diễn tập stack production cục bộ (0 đồng) | VERIFIED | 37 migrations + `artisan optimize` + `/up` 200 + `/login` 200 + CSS/JS 200 + `sessions` DB + `mysqldump` + demo seeder fail đúng kỳ vọng; đã dọn sạch |
| 31 | Bảo mật tài khoản AWS & chọn Region | BLOCKED | Đã xác nhận config SSO (`ap-southeast-1`, `LearnovaBootstrapAdmin`), nhưng token SSO hết hạn; chưa kiểm tra được Root MFA trên Console |
| 32 | AWS CLI, Credential Chain & kiểm tra quyền | BLOCKED | `aws sts get-caller-identity` thất bại do SSO token hết hạn (`Token has expired and refresh failed`) |
| 33 | AWS Budget & Billing Alerts | BLOCKED | Chờ SSO login & chốt `<MONTHLY_BUDGET_USD>` |
| 34 | Rà soát S3 hiện tại (read-only) | BLOCKED | Chờ SSO login (`aws s3api get-*` chưa chạy được); đã rà soát `config/filesystems.php` & S3 services trong code |
| 35 | Tạo GitHub OIDC Identity Provider trong IAM | NOT VERIFIED | Chưa thực hiện (cần phê duyệt tạo tài nguyên AWS) |
| 36–38 | Phase 7 — Amazon ECR & CI push qua OIDC | NOT VERIFIED | Chờ Phase 6 + phê duyệt tạo tài nguyên AWS |
| 39–44 | Phase 8 — Amazon EC2, SG, Instance Profile, SSM, Docker, EIP | NOT VERIFIED | Chờ Phase 7 + phê duyệt |
| 45–47 | Phase 9 — Production Database trên EC2/RDS | NOT VERIFIED | Chờ Phase 8 (Bước 45 đã diễn tập cục bộ OK ở Bước 30) |
| 48–51 | Phase 10 — AWS S3 Production Buckets, IAM, Range Requests | NOT VERIFIED | Chờ Bước 34 + phê duyệt |
| 52–55 | Phase 11 — Manual Deployment, Admin thật, Smoke & Role Tests | NOT VERIFIED | Chờ Phase 8–10 |
| 56–60 | Phase 12 — CD Pipeline (`Learnova-Deploy`, `deploy.yml`, Rollback drill) | NOT VERIFIED | Chờ Phase 11 |
| 61–64 | Phase 13 — Domain, DNS, Let's Encrypt HTTPS, Secure Cookies | NOT VERIFIED | Chờ Phase 11 & quyết định `<DOMAIN>` |
| 65–68 | Phase 14 — Logs, CloudWatch Alarms, Uptime, Runbook | NOT VERIFIED | Chờ Phase 11 |
| 69–72 | Phase 15 — Backup DB lên S3, EBS Snapshot DLM, Rollback & Restore Drill | NOT VERIFIED | Chờ Phase 11 |
| 73–75 | Phase 16 — Final Testing, Security & Production Acceptance | NOT VERIFIED | Chờ Phase 11–15 |
| 76–77 | Phase 17 — Daily Development Workflow & Incident Playbook | NOT VERIFIED | Chờ Phase 16 |

### Checklist trước production

**Git & CI**
- [x] Nhánh tích hợp đã đồng bộ `origin/AdminDashboard` mới nhất (`2c5cc9e`); 2 nhánh gốc nguyên vẹn
- [ ] CI xanh trên `main`: quality, secrets, ci, publish *(hiện PR `#1`: `quality` & `secrets` PASS; `ci` FAILED 9 test Pest)*
- [x] Branch protection hoặc phương án thay thế (D4 — Method D: `.git/hooks/pre-push`)

**Bảo mật**
- [ ] MFA root + SSO; không có access key dài hạn *(cần kiểm chứng sau SSO login)*
- [x] Không có secret trong Git (`gitleaks` sạch trên cả local và GH Actions)
- [x] `APP_DEBUG=false` trong image release; không chạy được `LearnovaDemoSeeder` trên production image *(admin thật tạo ở Bước 53)*
- [ ] SG chỉ mở 80/443; `nmap` xác nhận
- [ ] S3 private (unsigned = 403); BPA 4/4 *(chờ Bước 34 & 48–51)*
- [x] MySQL production compose không publish cổng 3306; user ứng dụng `learnova_app` không phải root *(đã xác minh ở Bước 30)*
- [ ] HTTPS + Secure cookie (khi có người dùng thật)

**Vận hành**
- [ ] Service `scheduler` chạy `schedule:work` cùng `IMAGE_TAG` với `app`; `orders:expire` thấy trong log mỗi phút ([Scheduler](#scheduler-production))
- [ ] Budget alert
- [ ] Backup DB hằng ngày lên S3 + đã diễn tập restore *(lệnh `mysqldump` đã kiểm chứng ở Bước 30)*
- [ ] EBS snapshot (DLM)
- [ ] CloudWatch alarms + uptime monitor
- [ ] Rollback đã diễn tập
- [ ] `APP_KEY` và env đã sao lưu an toàn ngoài server

**Nghiệp vụ (ngoài phạm vi CI/CD, cần người phụ trách)**
- [ ] B1 Thumbnail Admin
- [ ] B2 Policy sửa khóa học sau reject *(đã có cải tiến từ `2c5cc9e`, cần xác nhận nghiệm thu)*
- [ ] B3 CTA đăng ký/mua *(đã bổ sung `OrderController` từ `2c5cc9e`, cần xác nhận nghiệm thu)*
- [ ] B4 VNPay IPN throttle + HMAC trước khi ghi DB
- [ ] B5 role_permissions
- [ ] B6 throttle login/register
- [ ] B7 VNPay endpoint theo môi trường

---

<a id="phu-luc-h"></a>
## Phụ lục H — Troubleshooting Guide

| Nhóm | Triệu chứng | Nguyên nhân | Khắc phục |
|---|---|---|---|
| Pest/Pint | `Allowed memory size exhausted` | Thiếu RAM | `php -d memory_limit=1G vendor/bin/pest` |
| Pest/Pint | Pint fail trên CI nhưng local pass | Khác phiên bản Pint | CI đọc phiên bản từ `composer.lock`; chạy `vendor/bin/pint` của dự án |
| Composer | `openspout requires php <8.5` | Chạy bằng PHP 8.5 trên host | Chạy trong container 8.3 |
| CI | `curl: (56) Connection reset` | Flaky `/up` | Bước 21 |
| CI | Job `publish` không chạy | Không phải push `main` | Đúng như thiết kế |
| CI | 8 test S3 fail `Chưa cấu hình S3 bucket` trên GH Actions | `.env.example` để trống `AWS_BUCKET`/`AWS_LESSON_ASSETS_BUCKET` trong khi `Storage::fake()` không đổi `config('filesystems.disks.*')` | Set bucket giả lập trong config của 8 test dùng `Storage::fake('*_s3')` |
| CI | `AdminFinanceTest:110` (`A notification was not sent`) | `Checkout.php:17` gọi `travelTo('2050-03-01')` nên `WithFileUploads::cleanupOldUploads()` xóa mất file upload tạm có OS `mtime` năm 2026 trước khi Filament validate | Điều phối người phụ trách Finance/Admin sửa ngày `travelTo` hoặc tắt `cleanup` trong test |
| OIDC | `Not authorized to perform sts:AssumeRoleWithWebIdentity` | `sub`/`aud` không khớp; thiếu `id-token: write` | Bước 38/56 |
| ECR | `no basic auth credentials` | Chưa login hoặc token hết hạn | `aws ecr get-login-password ...` |
| ECR | `tag ... already exists` | IMMUTABLE | Đúng như thiết kế; dùng SHA mới |
| EC2 | Container không lấy được credential | IMDS hop limit = 1 | Bước 40 |
| EC2 | Không thấy instance trong SSM | Thiếu role, hoặc outbound bị chặn | Bước 39, 41 |
| Deploy | `IMAGE_TAG is required` | `release.env` thiếu | Bước 43 |
| Deploy | `/up` 502 | `app` chết hoặc OOM | `logs app`, `free -h`, swap |
| Deploy | 500 + `No application encryption key` | `APP_KEY` rỗng | Bước 43 |
| Deploy | Mất HTTPS sau deploy | Không ghép file HTTPS | `deploy.sh` mới tự ghép (Bước 29) |
| DB | `[2002] Connection refused` | `DB_HOST` sai, DB chưa chạy | Bước 47 |
| DB | `[1045] Access denied` | Mật khẩu 2 file env lệch nhau | Đồng bộ lại |
| DB | `SQLSTATE[HY000]: 1419 You do not have the SUPER privilege` khi migrate trigger | User ít quyền (`learnova_app`) tạo `TRIGGER` khi `log_bin=ON` | `--log-bin-trust-function-creators=1` (Docker MySQL / RDS Parameter Group) |
| S3 | `AccessDenied` | Policy hoặc tên bucket | Bước 49 |
| S3 | `PermanentRedirect` | Sai region | `AWS_DEFAULT_REGION` |
| S3 | Video không tua được | Không có 206 | Bước 51 |
| Upload | 413 | `client_max_body_size` | Image `web` đúng tag (520M) |
| Upload | 504 | Upload quá 300 giây | Mạng; ghi nhận giới hạn |
| HTTPS | Certbot timeout | SG/DNS | Bước 39, 62 |
| Session | Đăng nhập bị đá ra | Secure cookie trên HTTP | Bước 61/64 |
| Config | Đổi env không có tác dụng | Config cache + OPcache | `--force-recreate app` + `optimize` |
| Hook | `prowl: command not found` | Hook plugin, thiếu binary | Bước 2 |
| Scheduler | Đơn `pending` quá hạn không chuyển `expired` | Không có tiến trình chạy scheduler | Thêm service `scheduler` ([Scheduler](#scheduler-production)); kiểm tra `logs scheduler` |
| CI (test) | `AdminFinanceTest` fail: biên nhận bị từ chối "must be a file of type image/..." | `travelTo('2050-…')` + Livewire `cleanupOldUploads()` xóa file tạm upload | Xem [Trạng thái thực tế](#trang-thai-thuc-te) |

---

<a id="phu-luc-i"></a>
## Phụ lục I — Nhật ký quyết định (Decision Log)

> Cập nhật trạng thái phê duyệt ngày **14/12/2026**. Các mục `PROPOSED` cần xác nhận trước khi thực thi giai đoạn tương ứng.

| ID | Quyết định | Đề xuất | Lý do chính | Trạng thái |
|---|---|---|---|---|
| D1 | Git workflow | GitHub Flow + nhánh tích hợp; không dùng `develop` | Đơn giản; `develop` không tồn tại | APPROVED (14/12/2026) |
| D2 | Đồng bộ AdminDashboard | `merge --no-ff --no-commit`, không rebase | Không viết lại lịch sử | APPROVED (14/12/2026) |
| D3 | Push nhánh tích hợp + Draft PR vào `main` | Có | Đã thực hiện (PR `#1`) | APPROVED (14/12/2026) |
| D4 | Branch protection | A (Pro) > B (Public) > D (quy ước + hook + gate) | Đã cài local hook (Method D) | APPROVED (Method D, 14/12/2026) |
| D5 | Registry | **ECR** (GHCR dự phòng) | Không có secret dài hạn trên EC2 | APPROVED (14/12/2026) |
| D6 | Compute | EC2 **t3.small** Ubuntu 24.04 x86_64 + Docker Compose | Rẻ, tận dụng compose; image amd64 | APPROVED (14/12/2026) |
| D7 | Database | **A: MySQL Docker** (MVP); B: RDS nếu có credits | Chi phí | APPROVED (Option A, 14/12/2026) |
| D8 | Region | `ap-southeast-1` | Trùng S3 hiện tại | APPROVED (14/12/2026) |
| D9 | Release policy bảo mật | Audit & Trivy report-only lúc đầu; siết chặn sau khi PR nâng cấp dependency pass | Run `49323728719` (14/12/2026): `composer audit` **85 advisories / 21 packages**; `npm audit --omit=dev` **13 vulns (2 moderate, 9 high, 2 critical)**; Trivy: app OS 174, app Composer 4 HIGH, web 3 HIGH (xem D25, D26) | PROPOSED |
| D10 | Merge method | Create a merge commit | Giữ lịch sử từng tác giả | APPROVED (14/12/2026) |
| D11 | Hardening runtime | OPcache prod, volume storage, session/cache DB, log stderr | Đã triển khai & diễn tập ở Phase 5 | VERIFIED / PROPOSED |
| D12 | Nâng Node LTS | PR riêng | Node 20 đã EOL | PROPOSED |
| D13 | Tách S3 | Bucket riêng cho production | Code không hỗ trợ prefix | PROPOSED |
| D14 | CORS | Không cấu hình | Không có fetch cross-origin tới S3 | PROPOSED |
| D15 | Deploy thủ công lần đầu | Theo Bước 52 | Học quy trình | PROPOSED |
| D16 | Continuous Deployment | Chỉ bật sau khi Delivery ổn định | Yêu cầu dự án | PROPOSED |
| D17 | Cơ chế deploy | SSM Run Command + custom document | Không SSH, least privilege | PROPOSED |
| D18 | Versioning | Git tag SemVer `vX.Y.Z` trên `main` | Dễ đọc, dễ rollback | PROPOSED |
| D19 | Giám sát RAM/disk qua email | CloudWatch Agent (có phí) hay chỉ cron log | Chi phí | PROPOSED |
| D20 | Uptime monitor | Dịch vụ ngoài có gói miễn phí | Phát hiện lỗi edge | PROPOSED |
| D21 | Browser E2E tự động | Thêm Playwright/Dusk sau khi được phê duyệt dependency | Hiện chưa cài | PROPOSED |
| D22 | Staging | Không có staging riêng cho MVP; diễn tập trước go-live | Tiết kiệm ~50% chi phí | PROPOSED |
| D23 | Demo HTTP bằng IP | Chấp nhận tạm thời, chỉ với tài khoản QA | Chưa có domain | PROPOSED |
| D24 | Laravel Scheduler production | Service `scheduler` (`schedule:work`, cùng image `app`) + `deploy.sh` cập nhật cả `scheduler` | `orders:expire` chạy mỗi phút từ `5503997` | PROPOSED |
| D25 | Vá CVE lớp OS của image release | PR riêng sửa `docker/Dockerfile.release`: multi-stage hoặc gỡ gói `*-dev` sau khi biên dịch extension + `apt-get upgrade`; rebuild `nginx:alpine` | Trivy run `49323728719`: app Debian 174 (173 HIGH, 1 CRITICAL; 163/167 CVE ở `linux-libc-dev`), web Alpine 3 HIGH | PROPOSED — chờ phê duyệt |
| D26 | Vá CVE thư viện PHP | PR riêng `composer update` có kiểm soát: `laravel/framework` → ≥12.74.0, `league/commonmark` → ≥2.10.2, `symfony/http-foundation` → ≥7.4.19 (+1 gói); chạy lại toàn bộ CI | Trivy composer-vendor: 4 HIGH | PROPOSED — chờ phê duyệt |
| D27 | Mức `<MONTHLY_BUDGET_USD>` | Sửa `My Monthly Cost Budget` (đang 100 USD) về mức bạn chọn thay vì tạo budget mới; giữ `My Zero-Spend Budget` | Audit 14/12: đã có 2 budget, chi 0,929 USD/tháng | PROPOSED — chờ giá trị |
| D28 | Lifecycle cho bucket dev | Thêm abort multipart 2 ngày + noncurrent 30 ngày cho 2 bucket dev | Audit 14/12: dev chưa có lifecycle, versioning bật | PROPOSED — thay đổi S3, chờ phê duyệt |

**Giá trị cần điền:** `<AWS_ACCOUNT_ID>` `138465306794` (đã xác minh trước khi SSO hết hạn) · `<AWS_REGION>` `ap-southeast-1` · `<MONTHLY_BUDGET_USD>` ____ · `<DOMAIN>` ____ · `<DEADLINE>` ____ · `<EC2_INSTANCE_ID>` ____ · `<PROD_THUMBNAIL_BUCKET>` ____ · `<PROD_LESSON_BUCKET>` ____ · `<BACKUP_BUCKET>` ____

---

<a id="phu-luc-j"></a>
## Phụ lục J — Tài liệu chính thức để đọc thêm

**GitHub**
- GitHub Actions: https://docs.github.com/actions
- Workflow syntax: https://docs.github.com/actions/reference/workflow-syntax-for-github-actions
- OIDC với AWS: https://docs.github.com/actions/deployment/security-hardening-your-deployments/configuring-openid-connect-in-amazon-web-services
- Environments: https://docs.github.com/actions/deployment/targeting-different-environments/using-environments-for-deployment
- Rulesets: https://docs.github.com/repositories/configuring-branches-and-merges-in-your-repository/managing-rulesets/about-rulesets
- Security hardening cho Actions: https://docs.github.com/actions/security-guides/security-hardening-for-github-actions

**AWS**
- `aws-actions/configure-aws-credentials`: https://github.com/aws-actions/configure-aws-credentials
- IAM OIDC identity providers: https://docs.aws.amazon.com/IAM/latest/UserGuide/id_roles_providers_create_oidc.html
- Amazon ECR: https://docs.aws.amazon.com/AmazonECR/latest/userguide/what-is-ecr.html
- ECR lifecycle policies: https://docs.aws.amazon.com/AmazonECR/latest/userguide/LifecyclePolicies.html
- EC2 IMDSv2: https://docs.aws.amazon.com/AWSEC2/latest/UserGuide/configuring-instance-metadata-service.html
- Systems Manager Run Command / Session Manager: https://docs.aws.amazon.com/systems-manager/latest/userguide/
- S3 Block Public Access: https://docs.aws.amazon.com/AmazonS3/latest/userguide/access-control-block-public-access.html
- S3 presigned URLs: https://docs.aws.amazon.com/AmazonS3/latest/userguide/using-presigned-url.html
- RDS for MySQL: https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/CHAP_MySQL.html
- AWS Budgets: https://docs.aws.amazon.com/cost-management/latest/userguide/budgets-managing-costs.html
- Giá: https://aws.amazon.com/ec2/pricing/on-demand/ · https://aws.amazon.com/ebs/pricing/ · https://aws.amazon.com/rds/mysql/pricing/ · https://aws.amazon.com/ecr/pricing/ · https://aws.amazon.com/s3/pricing/ · https://aws.amazon.com/vpc/pricing/ · https://aws.amazon.com/cloudwatch/pricing/ · https://calculator.aws/
- AWS Free Tier: https://aws.amazon.com/free/

**Docker / Laravel / công cụ**
- Docker Engine trên Ubuntu: https://docs.docker.com/engine/install/ubuntu/
- Compose file reference: https://docs.docker.com/reference/compose-file/
- Laravel 12 Deployment: https://laravel.com/docs/12.x/deployment
- Laravel Configuration caching: https://laravel.com/docs/12.x/configuration#configuration-caching
- Laravel Filesystem (S3): https://laravel.com/docs/12.x/filesystem
- Let's Encrypt / Certbot: https://letsencrypt.org/docs/ · https://eff-certbot.readthedocs.io/
- gitleaks: https://github.com/gitleaks/gitleaks
- Trivy: https://trivy.dev/
- k6: https://grafana.com/docs/k6/latest/

---

*Tài liệu được tạo dựa trên audit read-only ngày 14/12/2026 của nhánh `integration/learnova-complete` (`be79058`). Mọi quyết định đang ở trạng thái PROPOSED cho tới khi được phê duyệt.*

