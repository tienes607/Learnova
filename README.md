# Learnova

[![CI/CD](https://github.com/tienes607/Learnova/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/tienes607/Learnova/actions/workflows/ci.yml)

## Tra cứu tính năng

Tra [bản đồ tính năng](docs/FEATURE_MAP.md) theo mã FR hoặc tên chức năng để mở đặc tả, mã xử lý và test liên quan. Ví dụ, [FR-71](docs/use-cases/FR-71.md) thuộc [thống kê quản trị](docs/features/statistics/README.md).

Cả nhóm dùng [AGENTS.md](AGENTS.md) làm hướng dẫn chung cho AI. Sau khi pull nhánh, có thể giao việc bằng mã FR kèm yêu cầu cụ thể. Nếu công cụ cần khai báo file hướng dẫn, chọn `AGENTS.md` tại thư mục gốc.

Khi thêm tính năng hoặc đổi vị trí mã và test, cập nhật bản đồ cùng tài liệu module trong chính pull request đó. Ghi mã FR và kết quả kiểm thử vào mô tả PR để người tiếp theo có thể tiếp tục từ đúng chỗ.

## Thanh toán VNPAY Sandbox

Điền `VNPAY_TMN_CODE` và `VNPAY_HASH_SECRET` do VNPAY cấp vào `.env`. Đặt `VNPAY_CALLBACK_BASE_URL` thành địa chỉ HTTPS công khai của bản test. Nếu bỏ trống biến này, Learnova dùng `APP_URL`. Đăng ký IPN URL với VNPAY bằng cách nối `/payments/vnpay/ipn` vào địa chỉ công khai.

Khi học viên bấm **Thanh toán bằng VNPAY**, Learnova ký URL và chuyển trình duyệt đến Sandbox. Trang quay về hiển thị trạng thái đã lưu. IPN hợp lệ xác nhận thanh toán và cấp quyền học. Đơn cũ đang có giao dịch chưa xác minh cần được đối soát trước khi thu tiền lại. [Tài liệu tích hợp VNPAY](https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html)

## VNPAY thực tế và đối soát

Mặc định thu tiền thật bị tắt. Với môi trường `APP_ENV=production`, đặt `VNPAY_ALLOW_SANDBOX_IN_PRODUCTION=false` và cấu hình riêng nhóm `VNPAY_PRODUCTION_*` trong [mẫu cấu hình](.env.example). Dùng mã merchant, khóa, URL thanh toán và URL tra cứu HTTPS do VNPAY cung cấp, địa chỉ IP công khai dùng để tra cứu và địa chỉ HTTPS công khai của Learnova. Đăng ký đường dẫn IPN như trên. Chỉ đặt `VNPAY_PRODUCTION_ENABLED=true` tại nơi được phép thu tiền thật. Lệnh chi trả bằng thẻ thử nghiệm vẫn chỉ dùng ở Sandbox.

Chạy migration và làm mới cache cấu hình sau khi triển khai. Bật Laravel Scheduler mỗi phút với cache dùng chung giữa web và scheduler. Nếu dùng tiến trình có sẵn trong image Railway, đặt `ENABLE_SCHEDULER=true`. Xem [cảnh báo và quy trình xử lý giao dịch tồn](docs/features/payment/README.md#trung-tâm-đối-soát).

## Kiểm thử

Chạy migration trên database phát triển để nạp bảng quyền. Để chạy Pest, tạo database MySQL riêng tên `learnova_test` và chạy các lệnh sau từ thư mục project.

```sh
docker compose exec -T -e DB_DATABASE=learnova_test app php artisan migrate --no-interaction
docker compose exec -T app php vendor/bin/pest --compact
```

Có thể nhập [đặc tả webhook VNPAY](docs/vnpay.openapi.json) vào Swagger Editor và [collection HTTP](tests/api/Learnova.postman_collection.json) vào Postman. Biến `baseUrl` mặc định là `http://localhost:8080`. Collection kiểm tra ứng dụng đang chạy, quyền của khách và phản hồi lỗi JSON. Các ca chữ ký hợp lệ, gửi lặp và dữ liệu thanh toán sai nằm trong [bộ test webhook](tests/Feature/OrderPaymentControllerTest.php).

```sh
newman run tests/api/Learnova.postman_collection.json --env-var baseUrl=http://localhost:8080
k6 run -e BASE_URL=http://localhost:8080 tests/api/load.js
```

## CI/CD

GitHub Actions chạy Pint, build Vite, migrate MySQL, chạy Pest với PCOV và lưu báo cáo Clover trong artifact `coverage`. CI khởi động hai image PHP-FPM và Nginx từ gói production rồi chạy Newman và k6 qua HTTP. Khi push lên `main` thành công, job `publish` dùng `GITHUB_TOKEN` để gửi chính hai image đã kiểm tra lên `ghcr.io/tienes607/learnova` với tag `app-<commit-sha>` và `web-<commit-sha>`. Hai container dùng chung mạng, với tên DNS `app` cho PHP-FPM. Cấu hình database và APP_KEY ở môi trường triển khai. Lưu bền dữ liệu của PHP tại `/var/www/storage`. Mount cùng thư mục `/var/www/storage/app/public` cho Nginx ở chế độ chỉ đọc để phục vụ file đã tải lên. Chạy `php artisan migrate --force` bằng image PHP khi triển khai.

Trên repository private, sau khi các job đã chạy lần đầu, người quản trị có thể nhập [quy tắc bảo vệ main](.github/main-ruleset.json) tại **Settings → Rules → Rulesets → Import a ruleset**. Quy tắc yêu cầu pull request và hai check `quality`, `ci` thành công trước khi merge. Kiểm tra quyền ghi Packages của Actions và quyền hiển thị **Private** của package GHCR.
