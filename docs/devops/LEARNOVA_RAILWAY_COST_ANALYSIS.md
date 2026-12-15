# Learnova — Phân Tích & Tối Ưu Chi Phí Triển Khai Railway + AWS S3

> **Ngày xác minh bảng giá:** `14/12/2026`
> **Tỷ giá quy đổi tham khảo:** `1 USD ≈ 25,500 VNĐ` *(tỷ giá thực tế phụ thuộc ngân hàng phát hành thẻ thanh toán)*.
> **Nguyên tắc trung thực:** Không khẳng định Railway miễn phí hoàn toàn — mọi con số dưới đây dựa trực tiếp trên bảng giá công khai chính thức của Railway và AWS.

---

## 1. Nguồn giá chính thức đã xác minh (`14/12/2026`)

### 1.1. Railway Pricing
- **Nguồn chính thức:**
  - `https://railway.com/pricing`
  - `https://docs.railway.com/pricing/plans`
  - `https://docs.railway.com/pricing/free-plan`
  - `https://docs.railway.com/pricing/understanding-your-bill`
  - `https://docs.railway.com/pricing/cost-control`

| Thành phần Railway | Đơn giá chính thức | Ghi chú & Điều kiện áp dụng |
|---|---|---|
| **Gói Free** | `$0/tháng` (tặng `$5/tháng` credit, không cần thẻ) | **Bắt buộc sleep khi idle**; giới hạn **0.5 GB RAM/service**, 0.5 GB Volume, 3 services, không Cron. *(Hơi chật cho MySQL 8.4 + Laravel/Filament)* |
| **Gói Trial** | `$0` trong **30 ngày** (tặng `$5` 1 lần, không cần thẻ) | **Always-on**, 1 GB RAM/service, 5 services, 0.5 GB Volume. Hết 30 ngày hoặc hết `$5` tự dừng (dữ liệu Volume giữ 30 ngày) |
| **Gói Hobby (ĐỀ XUẤT)** | **`$5/tháng`** (đã gồm `$5` usage credit, cần thẻ) | Dùng `≤ $5` chỉ trả đúng `$5`; vượt `$5` mới trả phần chênh lệch. Tối đa 48 GB RAM, 5 GB Volume, 50 services, Rollback 72h |
| **Gói Pro** | `$20/tháng` (đã gồm `$20` credit) | Chỉ cần nếu dùng **Private Docker Registry** (Phương án C **không** cần Pro) |
| **CPU (Container)** | `$20.00 / vCPU / tháng` (`$0.000463 / vCPU / phút`) | Chỉ tính theo CPU thực tế tiêu thụ |
| **RAM (Container)** | `$10.00 / GB / tháng` (`$0.000231 / GB / phút`) | Tính theo lượng RAM container đang chiếm giữ (kể cả lúc idle!) |
| **Persistent Volume** | `$0.15 / GB / tháng` | Tính theo dung lượng **thực dùng** (không tính theo dung lượng tối đa cấp phát; có ~2–3% overhead hệ thống file) |
| **Public Network Egress** | `$0.05 / GB` | Lưu lượng Internet đi ra từ `learnova-web` (video phát trực tiếp từ S3 nên không tốn egress Railway) |
| **Private Networking** | **`$0.00`** | Toàn bộ lưu lượng `learnova-web` ↔ `learnova-mysql` miễn phí |
| **Docker Builds** | **`$0.00`** | Toàn bộ thời gian build `Dockerfile.railway` miễn phí trên mọi gói |

### 1.2. AWS S3, GitHub Actions & Registry Pricing (`ap-southeast-1`)
- **Nguồn chính thức:** `https://aws.amazon.com/s3/pricing/`, `https://docs.github.com/billing/managing-billing-for-products/managing-billing-for-github-actions/about-billing-for-github-actions`.

| Dịch vụ | Đơn giá / Hạn mức | Dự kiến cho đồ án Learnova |
|---|---|---|
| **AWS S3 Standard Storage** | `$0.025 / GB / tháng` | 1–5 GB video/PDF/thumbnail demo → **`$0.03 – $0.13 / tháng`** |
| **AWS S3 Requests** | PUT `$0.005 / 1,000 req`; GET `$0.0004 / 1,000 req` | Vài trăm–vài nghìn request → **`< $0.02 / tháng`** |
| **AWS S3 Data Transfer Out** | 100 GB đầu miễn phí/tháng toàn AWS account (`$0.09/GB` sau đó — cần xác minh hạn mức tài khoản trong Billing → Bills) | Demo đồ án < 5 GB video stream → **`$0.00`** (nếu trong 100 GB free) hoặc tối đa **`~$0.45`** |
| **AWS KMS** | `$1.00 / CMK / tháng` | **`$0.00`** (Learnova dùng **SSE-S3 `AES256`**, **không** tạo KMS CMK) |
| **AWS IAM User** | Miễn phí | **`$0.00`** |
| **GitHub Actions (Repo Private Free)** | 2,000 phút Linux/tháng miễn phí | Mỗi run ~9 phút × 50–100 run/tháng = 450–900 phút → **`$0.00`** |
| **GHCR (GitHub Packages Free)** | 500 MB storage + 1 GB transfer/tháng miễn phí *(lưu ý xóa các tag cũ định kỳ nếu nhiều commit `main`)* | Giữ 2–3 phiên bản image mới nhất → **`$0.00`** *(Docker Hub Free cũng `$0` cho 1 private repo)* |
| **Thuế / Phí thanh toán quốc tế** | VAT/GST (nếu áp dụng) + phí chuyển đổi ngoại tệ thẻ VN (~2–4%) | Cộng thêm dự phòng ~**5–10%** trên tổng hóa đơn thẻ |

---

## 2. Ước tính mức tiêu thụ tài nguyên thực tế của Learnova (Cấu hình tối ưu)

Với cấu hình **2 services** (`learnova-web` gộp Nginx + PHP-FPM + `schedule:work`, và `learnova-mysql` chạy `mysql:8.4` với `--innodb-buffer-pool-size=128M`):

| Service | RAM trung bình (idle / demo) | CPU trung bình (idle / demo) | Volume thực dùng | Chi phí nếu chạy **24/7 trọn 1 tháng (730h)** |
|---|---|---|---|---|
| **1. `learnova-web`** (Nginx + PHP-FPM + Scheduler) | `~0.18 GB` (idle) / `~0.35 GB` (demo) | `~0.01 vCPU` (idle) / `~0.15 vCPU` (demo) | `~0.15 GB` (`/var/www/storage`) | RAM `~$1.80` + CPU `~$0.20` + Vol `$0.02` ≈ **`$2.02 / tháng`** |
| **2. `learnova-mysql`** (`mysql:8.4`, buffer pool `128M`) | `~0.24 GB` (idle) / `~0.30 GB` (demo) | `~0.01 vCPU` (idle) / `~0.08 vCPU` (demo) | `~0.30 GB` (`/var/lib/mysql`) | RAM `~$2.40` + CPU `~$0.20` + Vol `$0.05` ≈ **`$2.65 / tháng`** |
| **3. `learnova-scheduler`** *(nếu tách service riêng thay vì gộp)* | `~0.08 GB` | `~0.005 vCPU` | `0 GB` | Thêm `~$0.90 / tháng` *(chỉ tính nếu chọn tách 3 services)* |
| **4. Queue Worker / Redis** | **Không dùng** | **Không dùng** | — | **`$0.00`** |
| **Tổng Compute + Volume (2 services, 24/7)** | `~0.42 GB` tổng | `~0.02 vCPU` tổng | `~0.45 GB` tổng | **`~$4.67 / tháng`** *(nằm gọn trong `$5` credit của gói Hobby!)* |

> **So sánh nhanh với phương án AWS EC2 cũ:**
> - AWS EC2 `t3.small` + EBS 30 GiB + Public IPv4 (24/7): **`~$26.4 – $27.9 / tháng` (~673,000 – 711,000 VNĐ/tháng)**.
> - Railway Hobby (`learnova-web` + `learnova-mysql` tối ưu): **`~$5.00 – $6.50 / tháng` (~128,000 – 166,000 VNĐ/tháng)** — **rẻ hơn gấp 4–5 lần**, lại có sẵn HTTPS tự động không cần mua domain/Certbot!

---

## 3. Tính toán chi phí theo 3 kịch bản sử dụng

### Kịch bản A — Chỉ chạy khi demo / chấm đồ án (~20 giờ chạy/tháng, tắt service ngoài giờ demo)
- *Cách vận hành:* Giữ Volume nguyên vẹn (dữ liệu MySQL & Storage không mất), bấm **Stop / Remove Deployment** (tạm dừng container) sau mỗi buổi demo; trước buổi demo 5 phút bấm **Redeploy** để bật lại.
- *Chi tiết chi phí:*
  - Railway Compute (`20h / 730h ≈ 2.7%` tháng): `~$0.15` (Web + MySQL).
  - Railway Volume (`0.45 GB` luôn lưu giữ dữ liệu kể cả khi tắt container): `~$0.07`.
  - Railway Egress (~0.2 GB): `~$0.01`.
  - **Tổng usage Railway:** **`~$0.23 / tháng`**.
  - **Hóa đơn thực tế phải trả:**
    - Nếu còn trong **30 ngày Trial**: **`$0.00`** (trừ vào `$5` trial credit).
    - Nếu dùng gói **Hobby**: trả mức sàn **`$5.00 / tháng`** (vì tối thiểu Hobby là `$5`).
  - AWS S3 + KMS + GitHub Actions + GHCR: **`~$0.05 – $0.20 / tháng`** *(Lưu ý: tài khoản AWS hiện có chi tiêu sẵn `$0.929` tháng này — cần xem Billing → Bills xem phát sinh từ mục nào)*.
- **Tổng Kịch bản A:**
  - **Trong 30 ngày Trial:** **`~$0.05 – $0.20` (~1,300 – 5,100 VNĐ)**.
  - **Trên gói Hobby:** **`~$5.05 – $5.20 / tháng` (~129,000 – 133,000 VNĐ/tháng)** *(+ ~5–10% thuế/phí thẻ nếu có → tối đa ~145,000 VNĐ)*.

### Kịch bản B — Website chạy 24/7, ít người truy cập (luôn mở link công khai suốt tháng)
- *Cách vận hành:* Chạy liên tục 730 giờ/tháng (2 services: `learnova-web` gộp scheduler + `learnova-mysql` buffer pool `128M`).
- *Chi tiết chi phí:*
  - `learnova-web` (24/7): `~$2.02`.
  - `learnova-mysql` (24/7): `~$2.65`.
  - Egress (~2 GB HTML/CSS/JS/Thumbnail proxy): `~$0.10`.
  - *(Nếu tách riêng Service 3 `learnova-scheduler`: cộng thêm `~$0.90`.)*
  - **Tổng usage Railway:** **`~$4.77 / tháng`** (2 services) hoặc **`~$5.67 / tháng`** (3 services).
  - **Hóa đơn Railway (gói Hobby `$5/tháng` đã gồm `$5` credit):** **`$5.00 – $5.67 / tháng`**.
  - AWS S3 (2–5 GB, ít người xem): **`~$0.10 – $0.50 / tháng`**.
  - GitHub Actions + GHCR: **`$0.00`**.
- **Tổng Kịch bản B (24/7, gói Hobby):**
  - **2 services (gộp Scheduler):** **`~$5.10 – $5.50 / tháng` (~130,000 – 140,000 VNĐ/tháng)** *(cộng dự phòng 10% phí thẻ/thuế ≈ **~155,000 VNĐ/tháng**).*
  - **3 services (tách Scheduler):** **`~$5.80 – $6.20 / tháng` (~148,000 – 158,000 VNĐ/tháng)**.

### Kịch bản C — Ngày bảo vệ đồ án (nhiều người truy cập, xem video & upload đồng thời trong 4–8 giờ)
- *Cách vận hành:* Trong ngày bảo vệ (giảng viên + hội đồng + nhóm 5–10 người truy cập đồng thời, upload 3–5 video 50–100 MB, phát video song song), nới tạm RAM Web lên `1 GB` và CPU `2 vCPU` (tính theo phút nên chỉ tốn thêm vài xu trong 1 ngày!).
- *Chi tiết chi phí phát sinh thêm cho riêng ngày bảo vệ (8 giờ cao điểm):*
  - Web burst (`0.6 GB RAM`, `0.5 vCPU` trong 8h): `~$0.18`.
  - MySQL burst (`0.4 GB RAM`, `0.2 vCPU` trong 8h): `~$0.09`.
  - Public Egress Railway (~1 GB thumbnail/HTML/Livewire): `~$0.05`.
  - Video playback phát trực tiếp từ **S3 Presigned URL** (~3–5 GB data transfer): **`$0.00`** (trong 100 GB/tháng free transfer out của AWS) hoặc tối đa `~$0.45`.
- **Tổng chi phí cả tháng có ngày bảo vệ (Kịch bản B + cao điểm C):**
  - **`~$5.50 – $6.80 / tháng` (~140,000 – 173,000 VNĐ/tháng)** *(dự phòng thuế/phí thẻ tối đa ~**190,000 VNĐ/tháng**)*.

### Bảng tổng hợp 3 kịch bản

| Kịch bản | Gói Railway | Railway (USD) | AWS S3 (USD) | GitHub / Registry | Tổng ước tính (USD) | Quy đổi VNĐ (`25,500`) |
|---|---|---|---|---|---|---|
| **A — Chỉ bật khi demo (Trial)** | Trial (30 ngày) | `$0.00` *(trong `$5` credit)* | `$0.05 – $0.20` | `$0` | **`$0.05 – $0.20`** | **~1,300 – 5,100 ₫** |
| **A — Chỉ bật khi demo (Hobby)** | Hobby (`$5/tháng`) | `$5.00` *(sàn Hobby)* | `$0.05 – $0.20` | `$0` | **`$5.05 – $5.20`** | **~129,000 – 133,000 ₫** |
| **B — Chạy 24/7 ít traffic (2 svc)** | Hobby (`$5/tháng`) | `$5.00` *(usage ~$4.77)* | `$0.10 – $0.50` | `$0` | **`$5.10 – $5.50`** | **~130,000 – 140,000 ₫** |
| **C — 24/7 + Ngày bảo vệ cao điểm** | Hobby (`$5/tháng`) | `$5.20 – $6.00` | `$0.20 – $0.80` | `$0` | **`$5.40 – $6.80`** | **~138,000 – 173,000 ₫** |

---

## 4. Phân tích Serverless Sleep, Scheduler & Dữ liệu khi tạm dừng

| Câu hỏi | Câu trả lời chính xác (đã xác minh từ tài liệu Railway) |
|---|---|
| **Service nào có thể Sleep (Serverless)?** | Cả `learnova-web` và `learnova-mysql` đều hỗ trợ bật **Serverless** trên Hobby (tự ngủ sau **5–10 phút** không có gói tin outbound; tự tỉnh lại khi có request HTTP hoặc kết nối Private Network). |
| **Scheduler (`orders:expire`) có phá cơ chế Sleep không?** | **CÓ!** Vì `orders:expire` chạy **mỗi 1 phút** và gửi truy vấn ra MySQL → bộ đếm idle 5 phút của cả Web lẫn MySQL **bị reset liên tục** → **KHÔNG BAO GIỜ NGỦ**. Nếu bạn muốn tận dụng Serverless Sleep để giảm bill xuống gần `$0` ngoài giờ demo, cần tắt `ENABLE_SCHEDULER=false` khi không demo tính năng hết hạn đơn hàng, **hoặc** chấp nhận chạy 24/7 (~`$4.8/tháng`, vẫn nằm trong `$5` credit Hobby!). |
| **Tạm dừng website sau buổi demo có mất dữ liệu MySQL không?** | **KHÔNG MẤT!** Dữ liệu nằm trong **Railway Volume** (`/var/lib/mysql` và `/var/www/storage`), tách biệt hoàn toàn với vòng đời container. Khi tắt deployment, bạn không trả tiền CPU/RAM nữa, chỉ trả tiền Volume vài xu (`$0.15/GB/tháng`), và dữ liệu vẫn còn nguyên khi bấm Redeploy. *(Lưu ý: chỉ mất khi bạn bấm **Delete Volume** hoặc hủy gói Hobby quá 60 ngày / hết Trial quá 30 ngày.)* |
| **Rủi ro phát sinh chi phí bất ngờ lớn nhất là gì?** | (1) Quên giảm `--innodb-buffer-pool-size=1G` trên MySQL → tốn `~$10–12/tháng`; (2) Quên tắt dịch vụ sau khi học kỳ kết thúc → tự gia hạn `$5/tháng` mỗi tháng; (3) Để bật public upload video khổng lồ hoặc không xóa noncurrent versions S3; (4) Dùng nhầm gói Pro `$20/tháng`. |

---

## 5. Cách theo dõi ngân sách & Dọn dẹp sau khi hoàn thành đồ án

1. **Theo dõi hằng tuần:**
   - Railway: **Workspace → Usage** (xem dự báo cuối tháng *Projected Usage*) + đặt sẵn **Soft Alert `$5`**, **Hard Limit `$10`**.
   - AWS: **Billing and Cost Management → Bills** (miễn phí, **không** dùng Cost Explorer API) + kiểm tra email từ AWS Budgets hiện có.
2. **Giảm chi phí ngay sau khi bảo vệ xong:**
   - Sao lưu MySQL (`.sql.gz`) về máy CachyOS (xem `LEARNOVA_RAILWAY_RUNBOOK.md`).
   - Xóa các deployment đang chạy trên Railway (hoặc xóa toàn bộ project `learnova` + chuyển gói Hobby về Free/hủy subscription để dừng phí `$5/tháng`).
   - Trên AWS: vô hiệu hóa và xóa IAM User `learnova-railway-s3-runtime` + xóa các object/versions trong 2 bucket production (nếu tạo riêng) rồi xóa bucket.
