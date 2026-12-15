# Course Basic + AWS S3 — Hướng dẫn triển khai từ tài khoản AWS mới

Ngày đối chiếu: **26/11/2026**. Điểm xuất phát: bạn đã tạo AWS Account, chưa xác nhận MFA/Budget/IAM/S3; terminal được khảo sát chưa có lệnh `aws` trong PATH.

**Đây là một tài liệu hướng dẫn duy nhất. Việc tạo tài liệu chưa áp dụng bất kỳ code/config nào, chưa cài package và chưa tạo tài nguyên AWS.** Các lệnh bên dưới là để thực hiện lần lượt khi bạn bắt đầu từng bước, không chạy toàn bộ một lượt.

## Mục lục

1. [Kết quả cần đạt và hiện trạng](#1-kết-quả-cần-đạt-và-hiện-trạng)
2. [Bản đồ thực hiện](#2-bản-đồ-thực-hiện)
3. [M1 — AWS Foundation](#3-m1--aws-foundation)
4. [B0 — Hoàn thiện nền tảng Course Basic](#4-b0--hoàn-thiện-nền-tảng-course-basic)
5. [M2 — Backend Integration](#5-m2--backend-integration)
6. [M3 — Feature Integration](#6-m3--feature-integration)
7. [M4 — Testing và Security](#7-m4--testing-và-security)
8. [Chuyển dữ liệu và rollback](#8-chuyển-dữ-liệu-và-rollback)
9. [Xử lý lỗi thường gặp](#9-xử-lý-lỗi-thường-gặp)
10. [M5 — Deployment để sau](#10-m5--deployment-để-sau)
11. [Checklist nghiệm thu](#11-checklist-nghiệm-thu)
12. [Nguồn đối chiếu](#12-nguồn-đối-chiếu)

## 1. Kết quả cần đạt và hiện trạng

### 1.1 Phạm vi kết quả

Sau M1–M4, ứng dụng vẫn chạy local/Docker và MySQL hiện có; thumbnail lưu trên S3 private. Một Instructor active đăng nhập được, tạo/sửa draft của mình, nhập metadata/giá, upload và xem thumbnail. Lưu lỗi không làm mất ảnh cũ hoặc tạo course/audit nửa chừng. Người khác không được lấy ảnh qua endpoint ứng dụng. Có kiểm thử URL có hạn nếu chọn bật presigned delivery.

Không làm EC2, RDS, CloudWatch, CloudFront, SES, SQS, video/lesson CRUD, publish/review, thanh toán hoặc payout trong đợt này. Không cần đổi authentication sang Cognito.

### 1.2 Hiện trạng đã đọc từ code

| Thành phần | Hiện có | Cần làm |
|---|---|---|
| Framework | Laravel 12.69.1; Composer yêu cầu PHP ^8.2 | Dùng API đúng Laravel 12 |
| Runtime | Docker/CI PHP 8.3; host PHP 8.5.13 | Ưu tiên chạy build/test trong runtime nhất quán |
| Data | MySQL 8.4, Course/Category/User/AuditLog và migrations | Kiểm DB runtime trước khi chạy migration |
| Auth | `config/auth.php` có web session guard | Chưa có login/logout thực cho browser |
| Backend Course Basic | Controller, Request, Policy, Middleware, Service | Tái sử dụng; không tạo lại toàn bộ |
| Feature flag | `config/course-basic.php`: enabled=false | Chỉ bật sau các gate kiểm thử |
| Thumbnail | Local private; JPEG/PNG/WebP, 512 KiB theo code | S3 adapter và service storage riêng |
| View | Có instructor layout/navigation | Thiếu `instructor.courses.form` mà Controller đang gọi |
| Bootstrap | Đăng ký `FolioServiceProvider` nhưng không có file/class | Giải quyết trước Artisan/test |
| Test | Có data layer, model, seeder, shell tests | Chưa có file test Course Basic/thumbnail riêng |
| AWS | Có config s3 mẫu | Chưa có S3 adapter/AWS SDK được cài như package thực |

Các tên package xuất hiện trong `suggest`/`require-dev` của dependency trong lockfile không chứng minh package đã được cài. Dùng `composer show` để xác nhận.

Code khảo sát gồm cả thay đổi chưa commit. Không reset working tree để làm theo tài liệu. Hướng dẫn Course Basic cũ trong repository có phần hiện trạng đã lỗi thời; sử dụng code thực tế và bảng trên khi quyết định file nào cần tạo.

### 1.3 Quy tắc phải giữ

Nguồn nghiệp vụ: [Learnova MVP](../NGHIEP_VU_LEARNOVA_MVP.md), đặc biệt phần 5–8, 15 và 17.

- Role/status/owner/currency/public pointer do server quản lý, không nhận từ form.
- Course Basic hiện chỉ sửa draft chưa có revision, chưa publish, chưa block. Đây là giới hạn rollout, không phải thiết kế đầy đủ chỉnh sửa khóa đã public.
- Giá là VND nguyên đồng; không dùng float. Giá sale phải lớn hơn 0 và nhỏ hơn giá gốc.
- Thumbnail private. Không đổi sang public bucket để tránh viết authorization.
- Thay ảnh tạo key mới; không tự xóa ảnh cũ đã commit hoặc ảnh được revision tham chiếu.
- Storage và MySQL không chung transaction. Không upload bên trong callback transaction có retry.
- TTL presigned URL, thay đổi giới hạn upload và các quyết định nghiệp vụ chưa chốt phải được xác nhận trước khi bật thật.

## 2. Bản đồ thực hiện

| Chặng | Làm gì | Được đi tiếp khi |
|---|---|---|
| M1 | MFA → Budget → SSO/IAM → private bucket → CLI → smoke test | Role hạn chế đọc/ghi đúng prefix, anonymous không đọc được |
| B0 | Sửa bootstrap, có login/logout và form | Browser dùng được Course Basic local, có baseline tests |
| M2 | S3 adapter, `CourseThumbnailStorage`, config, credentials runtime | PHP thực sự đọc/ghi S3 được |
| M3 | Tích hợp service/controller, xử lý lỗi và ảnh cũ | Tạo/sửa/xem ảnh chạy xuyên suốt |
| M4 | Fake tests, AWS integration, security, regression | Test và browser acceptance đạt |
| M5 | Hosting, RDS, monitoring | Thực hiện sau, có kế hoạch riêng |

M1 có thể làm trước B0 vì không cần ứng dụng khởi động. Không kết luận tính năng hoàn thành chỉ vì AWS CLI upload thành công.

```mermaid
flowchart LR
    B[Browser có session] --> M[Middleware + Request + Policy]
    M --> C[CourseController]
    C --> S[CourseBasicService]
    S --> T[CourseThumbnailStorage]
    T --> S3[(S3 private)]
    S --> DB[(MySQL local)]
    C --> T
    C -. sau Gate, nếu bật presigned .-> U[Redirect URL có hạn]
    U -.-> S3
```

Chuẩn bị một nơi ghi thông tin không bí mật: account ID, region, bucket name, SSO start URL, profile name. Không ghi access key, session token, mật khẩu, QR MFA hoặc presigned URL vào Git/tài liệu.

## 3. M1 — AWS Foundation

### M1.1 Bảo vệ tài khoản root

**Mục đích:** giữ quyền sở hữu account an toàn trước khi tạo tài nguyên.

1. Vào [AWS Console](https://console.aws.amazon.com/), đăng nhập Root user bằng email đã đăng ký.
2. Menu tên tài khoản → **Security credentials**.
3. **Multi-factor authentication (MFA)** → **Assign MFA device**.
4. Đặt tên thiết bị, chọn authenticator app/security key, hoàn tất xác minh theo màn hình. Bạn tự giữ mã/QR; không gửi cho người hỗ trợ.
5. Lưu thông tin khôi phục email và MFA trong password manager. Nếu có điều kiện, thêm thiết bị dự phòng.
6. Kiểm tra mục access keys của root: không tạo key để dùng CLI/Laravel.
7. Kiểm tra thông tin liên hệ billing/security và email nhận thông báo account.

**Kiểm tra:** đăng nhập lại được với MFA. **Lỗi thường gặp:** OTP sai do giờ thiết bị lệch hoặc chọn nhầm authenticator entry. Không xóa MFA đang hoạt động trước khi có cách thay thế.

### M1.2 Region và Budget

Region tài nguyên của hướng dẫn: **Asia Pacific (Singapore) — `ap-southeast-1`**. Đây là lựa chọn kỹ thuật cho thử nghiệm gần Việt Nam, không phải yêu cầu pháp lý về vị trí dữ liệu.

1. Console → **Billing and Cost Management → Budgets → Create budget**.
2. Chọn cost budget theo tháng, tên `learnova-dev-monthly`.
3. Đề xuất ngân sách cảnh báo **5 USD/tháng** cho thử nghiệm thumbnail nhỏ. Đây không phải giá cam kết hay hạn mức tự ngắt.
4. Scope toàn account để không bỏ sót tài nguyên tạo nhầm region.
5. Đặt actual alerts 50%, 80%, 100% và forecast 100% nếu giao diện hỗ trợ.
6. Nhập email bạn thực sự theo dõi; hoàn tất bước xác nhận email nếu AWS yêu cầu.
7. Xem account plan/credits trong Billing. Nếu việc bật Organizations/SSO yêu cầu đổi plan, đọc tác động thanh toán trước khi chấp nhận; không giả định mọi dịch vụ đều miễn phí.

Budget chỉ cảnh báo, dữ liệu billing có độ trễ. Có thể bị tính tiền vượt ngưỡng trước khi nhận email. M1 không tạo NAT, EC2, RDS, CloudWatch billing alarm hoặc paid support plan.

**Quyền:** dùng root lúc bootstrap hoặc danh tính quản trị được cấp quyền billing/budget; không cấp billing cho runtime app. **Kiểm tra:** budget và đúng email xuất hiện trong Console.

### M1.3 Tạo danh tính quản trị qua IAM Identity Center

**Mục đích:** từ đây rời root; CLI dùng phiên đăng nhập tạm thời thay vì access key dài hạn.

Console → tìm **IAM Identity Center**, chọn Singapore.

1. Chọn Enable và dùng **organization instance** để cấp quyền truy cập AWS account. Account instance chỉ phục vụ các trường hợp ứng dụng được hỗ trợ, không thay thế organization instance cho hướng dẫn account permission sets này.
2. Nếu chưa có AWS Organizations, đọc yêu cầu tạo organization trên màn hình. Tài khoản cá nhân thường trở thành management account. Kiểm tra account plan trước khi tiếp tục.
3. Giữ Identity Center directory làm identity source nếu chưa có nhà cung cấp danh tính khác.
4. Users → Add user: tạo người vận hành, email của bạn; hoàn tất thư mời.
5. Groups → tạo `LearnovaAdministrators`, thêm người vận hành.
6. Permission sets → tạo `LearnovaBootstrapAdmin` dùng `AdministratorAccess` **chỉ cho quản trị nền tảng**. Đây là quyền mạnh, không phải quyền ứng dụng.
7. AWS accounts → chọn đúng account → Assign users or groups → nhóm trên → permission set vừa tạo.
8. Settings → Authentication/MFA → yêu cầu MFA theo tùy chọn được cung cấp; đăng ký thiết bị cho người dùng SSO. MFA root không tự trở thành MFA người dùng SSO.
9. Lấy AWS access portal URL/Start URL từ dashboard Identity Center.
10. Đăng xuất root, đăng nhập portal, chọn account và quyền quản trị để tiếp tục tạo bucket/policy.

Giữ quyền quản trị riêng cho tác vụ quản trị; không dùng profile này chạy Laravel hay integration tests. Khi nền tảng ổn định, rà lại quyền quản trị/nhóm và giới hạn theo trách nhiệm.

**Nếu không thấy AWS accounts/Permission sets:** kiểm tra instance type, organization và quyền hiện tại; không tạo root key để đi vòng. **Nếu account không hỗ trợ thiết lập này:** dừng phần credential, ghi lại thông báo để chọn cơ chế phù hợp; không tự chuyển sang IAM user có quyền toàn S3.

Nguồn: [Identity Center bootstrap](https://docs.aws.amazon.com/singlesignon/latest/userguide/quick-start-default-idc.html).

### M1.4 Tạo bucket private

Dùng phiên quản trị SSO. Console → **S3 → General purpose buckets → Create bucket**.

| Trường | Giá trị |
|---|---|
| Region | `ap-southeast-1` |
| Bucket name | `learnova-dev-thumbnails-<account-id>-<suffix>`; chữ thường, tên duy nhất |
| Bucket type | General purpose |
| Object Ownership | Bucket owner enforced; ACLs disabled |
| Block Public Access | Bật cả bốn tùy chọn |
| Versioning | Enable |
| Default encryption | SSE-S3; không cần customer-managed KMS key cho M1 |
| Tags | Project=Learnova, Environment=development, Owner=<tên bạn> |

Không bật static website hosting, Object Lock hoặc lifecycle xóa current/noncurrent versions. Không cần CORS cho upload từ PHP và hiển thị ảnh bằng `<img>`/redirect thông thường. Chỉ thêm CORS theo origin cụ thể nếu sau này có browser fetch/canvas/direct upload cần nó.

Ghi bucket name vào ghi chú không bí mật. Từ đây mọi `REPLACE_BUCKET_NAME` phải thay bằng tên thật, không giữ dấu `<...>`.

**Kiểm tra:** Permissions cho thấy Block Public Access bật và ACL disabled; Properties cho thấy versioning/encryption đúng.

**Lưu ý versioning:** `DeleteObject` không có VersionId thường tạo delete marker; bytes phiên bản cũ có thể vẫn tồn tại và tính phí. Rollback logical không đồng nghĩa xóa vật lý mọi version. Không cấp DeleteObjectVersion cho app.

### M1.5 Bucket policy bắt buộc TLS

Bucket → Permissions → Bucket policy → Edit. Thay tên bucket rồi lưu policy sau:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "DenyInsecureTransport",
      "Effect": "Deny",
      "Principal": "*",
      "Action": "s3:*",
      "Resource": [
        "arn:aws:s3:::REPLACE_BUCKET_NAME",
        "arn:aws:s3:::REPLACE_BUCKET_NAME/*"
      ],
      "Condition": {
        "Bool": {
          "aws:SecureTransport": "false",
          "aws:PrincipalIsAWSService": "false"
        }
      }
    }
  ]
}
```

Đây là **Deny**, không phải public Allow. Ngoại lệ service principal tránh chặn nhầm tích hợp AWS tương lai có network context bị lược bỏ. Policy không cấp quyền đọc cho người lạ; Allow của app nằm ở IAM permission set bên dưới.

Nếu Console báo invalid resource: kiểm tên bucket trong cả hai ARN. Không tắt Block Public Access để chữa lỗi policy.

### M1.6 Permission set tối thiểu cho phát triển thumbnail

Identity Center → Permission sets → Create custom permission set → tên `LearnovaThumbnailDevelopment`. Đặt thời lượng session phù hợp công việc; không kéo dài chỉ để tránh đăng nhập lại.

Thêm **inline policy** dưới đây, thay bucket name:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "ReadBucketRegion",
      "Effect": "Allow",
      "Action": "s3:GetBucketLocation",
      "Resource": "arn:aws:s3:::REPLACE_BUCKET_NAME"
    },
    {
      "Sid": "ListOnlyThumbnailPrefix",
      "Effect": "Allow",
      "Action": "s3:ListBucket",
      "Resource": "arn:aws:s3:::REPLACE_BUCKET_NAME",
      "Condition": {
        "StringLike": {
          "s3:prefix": ["course-thumbnails/", "course-thumbnails/*"]
        }
      }
    },
    {
      "Sid": "ManageThumbnailObjects",
      "Effect": "Allow",
      "Action": ["s3:GetObject", "s3:PutObject", "s3:DeleteObject"],
      "Resource": "arn:aws:s3:::REPLACE_BUCKET_NAME/course-thumbnails/*"
    }
  ]
}
```

Tạo group `LearnovaDevelopers`, thêm người phát triển; AWS accounts → Assign group với permission set mới. Provision lại sau khi sửa permission set nếu Console yêu cầu.

Không cấp `s3:*`, `ListAllMyBuckets`, `PutBucketPolicy`, `PutObjectAcl` hoặc `DeleteObjectVersion`. Role này có thể không duyệt bucket bằng giao diện S3 tổng quan; dùng CLI với bucket/prefix cụ thể. Đây không phải lỗi cần cấp FullAccess.

Một runtime role dùng chung không phân biệt Instructor 1 và 2 ở IAM. Policy Laravel vẫn phải kiểm ownership. M1 chỉ giới hạn quyền AWS, không thay thế quyền nghiệp vụ.

### M1.7 Cài AWS CLI v2

**Máy thực hiện:** Linux host, không phải container PHP. Hiện chưa thấy `aws` trong PATH. Nếu bạn đã cài ở terminal khác, kiểm lại trước khi cài thêm.

```bash
command -v aws
aws --version
uname -m
```

Dùng hướng dẫn cài chính thức [AWS CLI v2](https://docs.aws.amazon.com/cli/latest/userguide/getting-started-install.html) cho kiến trúc máy. Phương án installer script hiện tại có thể chạy user-local, không cần sudo:

```bash
curl -fsSL https://awscli.amazonaws.com/v2/install.sh -o /tmp/learnova-awscli-install.sh
```

Trước khi chạy, thực hiện phần xác minh chữ ký installer trong trang AWS chính thức; chỉ tiếp tục khi xác minh thành công. Không sao chép public key/signature từ một blog không rõ nguồn.

```bash
bash /tmp/learnova-awscli-install.sh
export PATH="$HOME/.local/bin:$PATH"
aws --version
```

Kết quả mong đợi chứa `aws-cli/2.`. Nếu user-local path khác theo installer, dùng path nó thông báo. Thêm PATH vào cấu hình shell của bạn khi cần; không thay đổi `$HOME` hoặc cài vào project/vendor.

Nếu thiếu curl/unzip/glibc hoặc installer không hỗ trợ hệ thống, xử lý theo package manager của máy và tài liệu chính thức, không đoán lệnh apt cho Ryoku. Việc cài này là thay đổi máy phát triển, không phải Laravel dependency.

### M1.8 Đăng nhập SSO bằng profile hạn chế

```bash
aws configure sso --profile learnova-dev
```

Điền:

| Prompt | Giá trị |
|---|---|
| SSO session name | `learnova` |
| SSO start URL | Access portal URL ở M1.3 |
| SSO region | Region đã bật Identity Center, ở hướng dẫn là Singapore |
| Registration scopes | Giữ giá trị mặc định của wizard |
| Account | Account chứa bucket |
| Role | `LearnovaThumbnailDevelopment`, không chọn BootstrapAdmin |
| Default client Region | `ap-southeast-1` |
| Output | `json` |

```bash
aws sso login --profile learnova-dev
aws sts get-caller-identity --profile learnova-dev
```

Đối chiếu account ID và ARN assumed role. Không cần gửi output credentials; STS identity chỉ để xác nhận danh tính. Không gọi `aws configure` rồi dán key vào vì hướng dẫn này dùng SSO.

Nếu sai role: sửa profile bằng wizard. Nếu `ExpiredToken`: login lại. Nếu không thấy permission set: kiểm assignment đã provision cho đúng user/group/account. Nguồn: [CLI SSO](https://docs.aws.amazon.com/cli/latest/userguide/cli-configure-sso.html).

### M1.9 Smoke test S3 bằng CLI

Các lệnh này tạo **một file thử không nhạy cảm**, không dùng ảnh thật/nghiệp vụ. Mở Bash; khai báo biến task, không dùng biến hệ thống làm tên:

```bash
LEARNOVA_BUCKET='REPLACE_BUCKET_NAME'
LEARNOVA_TEST_KEY="course-thumbnails/_m1-check/$(date -u +%Y%m%dT%H%M%SZ).txt"
LEARNOVA_TEST_DIR=$(mktemp -d)
printf 'Learnova M1 smoke test\n' > "$LEARNOVA_TEST_DIR/upload.txt"

aws s3api put-object --profile learnova-dev --region ap-southeast-1 \
  --bucket "$LEARNOVA_BUCKET" --key "$LEARNOVA_TEST_KEY" \
  --body "$LEARNOVA_TEST_DIR/upload.txt" --content-type text/plain

aws s3api head-object --profile learnova-dev --region ap-southeast-1 \
  --bucket "$LEARNOVA_BUCKET" --key "$LEARNOVA_TEST_KEY"

aws s3api get-object --profile learnova-dev --region ap-southeast-1 \
  --bucket "$LEARNOVA_BUCKET" --key "$LEARNOVA_TEST_KEY" \
  "$LEARNOVA_TEST_DIR/download.txt"

cmp "$LEARNOVA_TEST_DIR/upload.txt" "$LEARNOVA_TEST_DIR/download.txt"

aws s3api list-objects-v2 --profile learnova-dev --region ap-southeast-1 \
  --bucket "$LEARNOVA_BUCKET" --prefix course-thumbnails/_m1-check/ --max-keys 10
```

Kết quả: put/head/get thành công, `cmp` exit code 0, object đúng prefix. Smoke test prefix `_m1-check` cố ý không hợp lệ với regex Course Basic, nên không được đưa key này vào database course.

**Kiểm tra truy cập anonymous:**

```bash
aws s3api get-object --no-sign-request --region ap-southeast-1 \
  --bucket "$LEARNOVA_BUCKET" --key "$LEARNOVA_TEST_KEY" \
  "$LEARNOVA_TEST_DIR/anonymous.txt"
```

Phải bị từ chối. Nếu thành công, dừng M2 và sửa quyền bucket.

**Kiểm tra phạm vi IAM:** role development không được list prefix ngoài phạm vi:

```bash
aws s3api list-objects-v2 --profile learnova-dev --region ap-southeast-1 \
  --bucket "$LEARNOVA_BUCKET" --prefix finance/
```

Phải `AccessDenied`. Không dùng thử thao tác xóa bucket hoặc thay policy để kiểm quyền.

**Kiểm tra presigned cơ sở:** 60 giây dưới đây chỉ là TTL kiểm thử cho file text thử, không phải TTL nghiệp vụ được duyệt.

```bash
aws s3 presign "s3://$LEARNOVA_BUCKET/$LEARNOVA_TEST_KEY" \
  --profile learnova-dev --region ap-southeast-1 --expires-in 60
```

Mở URL ngay: đọc được; sau khi hết hạn, tạo HTTP request mới, không dùng bản browser cache: phải bị từ chối. URL chứa chữ ký/session token; không paste vào issue, chat, log hoặc commit. URL presigned không cần public bucket.

**Dọn object thử sau khi đã kiểm:**

```bash
aws s3api delete-object --profile learnova-dev --region ap-southeast-1 \
  --bucket "$LEARNOVA_BUCKET" --key "$LEARNOVA_TEST_KEY"
```

Với versioning, lệnh tạo delete marker; quản trị có thể xóa riêng các version của đúng file smoke test qua Console nếu muốn dọn bytes. Không áp dụng thao tác này cho thumbnail nghiệp vụ hoặc mọi object trong bucket.

**Gate M1:** MFA root/SSO, Budget, bucket private, đúng role, upload/download/checksum và anonymous denial đều đã kiểm. Ghi ngày kiểm và bucket/profile, không ghi URL ký hoặc credentials.

## 4. B0 — Hoàn thiện nền tảng Course Basic

### B0.1 Kiểm tra repository và môi trường

Tại thư mục project:

```bash
git status --short
composer show --direct
docker compose ps
```

Không ghi đè thay đổi đang có. `.ai/rules` chưa tồn tại khi khảo sát; nếu lúc triển khai có thư mục này, đọc index và các rule khớp trước khi sửa file.

Đề xuất dùng PHP trong container `app` nhất quán với PHP 8.3. Các lệnh `php artisan ...` sau đây chạy trong container bằng tiền tố `docker compose exec -T app`, hoặc chạy host nếu bạn đã chủ động chọn runtime host và DB host `127.0.0.1:3308`. Không trộn hai kiểu cấu hình DB.

### B0.2 Sửa provider không tồn tại

File: `bootstrap/providers.php`.

- Hiện đăng ký `App\Providers\FolioServiceProvider`, nhưng không có class này.
- Tìm các caller/package Folio trước. Với code khảo sát không dùng Folio, bỏ registration dư; không tạo class rỗng để che lỗi.
- Giữ `AppServiceProvider` và `VoltServiceProvider`.

Sau khi sửa:

```bash
php artisan list --no-interaction
php artisan route:list --except-vendor
```

Nếu vẫn lỗi, xử lý lỗi bootstrap hiện ra trước. Chưa chạy migration để chữa lỗi provider.

### B0.3 Database và dữ liệu local

- Container app nối `db:3306`; host nối `127.0.0.1:3308` theo Compose hiện hữu.
- Chạy `php artisan migrate:status --no-interaction` để xem migration; kiểm đúng DB trước khi chạy lệnh có ghi.
- Chỉ `php artisan migrate --no-interaction` khi database local cần migration và bạn đã kiểm scope/backup. Không dùng `migrate:fresh`, `db:wipe` hoặc reset dữ liệu đang có.
- Cần Category và một Instructor active hợp lệ để thao tác browser.
- Có `LearnovaDemoSeeder` nhưng nó tạo nhiều dữ liệu, không chỉ instructor; chỉ dùng database demo/local riêng và đọc preconditions trước. Không chạy lại trên DB thật chỉ để có tài khoản.
- Nếu DB demo còn trống và bạn chọn nạp dữ liệu demo: `php artisan db:seed --class=LearnovaDemoSeeder --no-interaction`. Đây là thao tác có ghi, không phải bước bắt buộc.
- Khi dùng demo account, lấy thông tin từ seeder/factory hiện tại; không mang tài khoản/mật khẩu demo ra production.

### B0.4 Bổ sung đăng nhập/đăng xuất tối thiểu

SSO ở M1 là **người phát triển đăng nhập AWS**. Người dùng Learnova vẫn đăng nhập bằng Laravel session. Hai hệ thống này độc lập.

Hiện có guard nhưng không có route login/logout. Không được đánh dấu browser acceptance xong bằng `actingAs()` hoặc gọi Auth::login trong Tinker.

Đề xuất các file khi chưa có module Auth khác đang phát triển:

| File mới/sửa | Trách nhiệm |
|---|---|
| `app/Http/Controllers/Auth/SessionController.php` — mới | create/store/destroy session |
| `app/Http/Requests/LoginRequest.php` — mới | Email/password validation, normalize email |
| `resources/views/auth/login.blade.php` — mới | Form POST có CSRF, không log/điền lại password |
| `routes/web.php` | GET/POST login và POST logout; named routes |
| `app/Providers/AppServiceProvider.php` | Named login rate limiter theo email đã normalize + IP |
| `tests/Feature/AuthenticationTest.php` — mới | Success/failure/locked/logout/session |
| `tests/Feature/DatabaseCleanupTest.php` | Điều chỉnh assertions login/logout không còn đúng |

Luồng triển khai cụ thể:

1. Tạo controller/request/test bằng Artisan `make:* --no-interaction`, đọc `--help` nếu chưa biết options.
2. `LoginRequest`: required email và password; trim/lowercase email. Không trim hoặc normalize password.
3. Form login gửi email/password/CSRF. Không nhận role/status/instructor ID.
4. POST login gọi `Auth::guard('web')->attempt()` với email/password và `status=active`. User dùng SoftDeletes, vẫn phải kiểm tài khoản bị xóa không đăng nhập được.
5. Sai credentials trả lỗi chung; không phân biệt email tồn tại. Rate limit dùng cache local hiện có, giới hạn cần được chốt trước public rollout.
6. Thành công regenerate session ID; Instructor chuyển đến named route `instructor.courses.create`. Với role khác, chuyển home hoặc đích hợp lệ; middleware Course vẫn chặn role không phù hợp.
7. Logout: `Auth::guard('web')->logout()`, invalidate session, regenerate CSRF token; POST có CSRF. Không dùng GET logout.
8. Giữ kiểm status/role trên **mỗi request Course** trong `EnsureCourseInstructor`, để user đã đăng nhập rồi bị khóa cũng bị chặn.
9. Test guest Course hiện kỳ vọng 401 khi feature bật. Không đổi sang redirect login một cách âm thầm; nếu muốn UX đó, sửa middleware và tests trong một thay đổi riêng có chủ đích.
10. Cập nhật đúng hai kỳ vọng login/logout cũ trong `DatabaseCleanupTest`; giữ tests cho register/reset/settings chưa triển khai.

Không cần đăng ký, email verification hay reset password để kiểm flow Instructor với tài khoản đã cấp, nhưng không được gọi phần này là toàn bộ Auth MVP đã hoàn thành. [Laravel authentication](https://laravel.com/docs/12.x/authentication).

### B0.5 Hoàn thiện form Course Basic

Tạo `resources/views/instructor/courses/form.blade.php`, dùng `@extends('layouts.instructor')` và `@section('content')`; layout hiện hỗ trợ kiểu này. Tái sử dụng navigation, không tạo layout mới.

| Thành phần form | Yêu cầu |
|---|---|
| Action | Create: `route('instructor.courses.store')`; edit: `route('instructor.courses.update', $course)` |
| HTTP | POST, `enctype="multipart/form-data"`, `@csrf`; edit thêm `@method('PUT')` |
| Required | title, category_id, price |
| Optional | short_description, description, objectives, prerequisites, level, sale_price, thumbnail |
| Concurrency | Edit có hidden content_version lấy từ model; create không gửi trường này |
| Giá | String nguyên đồng; không dùng JS Number/float để tính hoặc format giá 17 chữ số |
| Category | Dùng `$categories` Controller truyền, không query trong Blade |
| Giá trị cũ | Dùng old input sau validation; không điền lại file upload |
| Thumbnail hiện tại | URL named route `instructor.courses.thumbnail`, không dựng URL S3 public |
| Thông báo | Errors từng field + session status “Đã lưu bản nháp.” |
| Escape | Blade escaped output; không render description người dùng bằng raw HTML |
| Trường cấm | Không input owner/status/currency/slug/thumbnail_path/thumbnail_disk |

File input nên ghi rõ định dạng và 512 KiB theo config hiện tại. `accept` trên browser chỉ hỗ trợ UX, không thay validation server. Xử lý rõ form stale 409: yêu cầu tải lại và nhập lại có kiểm soát, không âm thầm ghi đè.

Chạy baseline tests local trước khi thay backend storage. `enabled=false` được giữ trong config gốc cho đến khi feature đủ điều kiện.

## 5. M2 — Backend Integration

### M2.1 Cài adapter khi bắt đầu triển khai code

```bash
composer require league/flysystem-aws-s3-v3:^3.0
composer show league/flysystem-aws-s3-v3
composer show aws/aws-sdk-php
```

Nếu dùng Docker: chạy Composer trong `app` để resolve theo PHP runtime đã chọn. Review cả composer.json và lockfile, không chấp nhận cập nhật hàng loạt dependency không liên quan chỉ để cài adapter. Không cần SDK wrapper tổng hợp; adapter kéo SDK tương thích làm dependency.

Nguồn API: [Laravel 12 filesystem](https://laravel.com/docs/12.x/filesystem). Nếu khi triển khai Boost `search-docs` khả dụng, dùng nó để kiểm lại API phiên bản đang cài.

### M2.2 Cấu hình disk dành riêng cho thumbnail

Trong `config/filesystems.php`, **thêm** disk `course_thumbnails_s3` vào `disks`, không thay toàn bộ file hoặc default disk:

```php
'course_thumbnails_s3' => [
    'driver' => 's3',
    'key' => env('AWS_ACCESS_KEY_ID'),
    'secret' => env('AWS_SECRET_ACCESS_KEY'),
    'token' => env('AWS_SESSION_TOKEN'),
    'region' => env('AWS_DEFAULT_REGION', 'ap-southeast-1'),
    'bucket' => env('AWS_BUCKET'),
    'use_path_style_endpoint' => false,
    'throw' => true,
    'options' => [
        'ACL' => 'bucket-owner-full-control',
        'CacheControl' => 'private, no-store',
    ],
],
```

Bucket owner enforced chấp nhận request không có ACL hoặc bucket-owner-full-control. Cấu hình trên tránh adapter gửi canned ACL `private` không được BOE hỗ trợ; nó không làm bucket public. Không gọi `setVisibility()`/`putFilePublicly()` và không cấp `PutObjectAcl` để chữa lỗi adapter. Xác minh header behavior với adapter thực đã cài trong M4.

`token` là bắt buộc khi dùng access key/secret **tạm thời** từ SSO export. Chỉ truyền key+secret mà bỏ session token sẽ thất bại. Khi dùng role/profile credential chain không điền fake key; để SDK resolve credentials. [S3 Object Ownership](https://docs.aws.amazon.com/AmazonS3/latest/userguide/about-object-ownership.html).

Sửa `config/course-basic.php` thành config có environment mapping:

```php
<?php

return [
    'enabled' => env('COURSE_BASIC_ENABLED', false),
    'thumbnail_disk' => env('COURSE_THUMBNAIL_DISK', 'local'),
    'thumbnail_max_kb' => 512,
    'thumbnail_delivery' => env('COURSE_THUMBNAIL_DELIVERY', 'stream'),
    'thumbnail_url_ttl_seconds' => env('COURSE_THUMBNAIL_URL_TTL_SECONDS'),
];
```

TTL không có default nghiệp vụ tự đặt. Chỉ đọc/validate TTL nếu delivery=presigned. Mặc định stream để giữ hành vi private hiện có.

Thêm các **tên biến không bí mật** vào `.env.example`:

```dotenv
COURSE_BASIC_ENABLED=false
COURSE_THUMBNAIL_DISK=local
COURSE_THUMBNAIL_DELIVERY=stream
COURSE_THUMBNAIL_URL_TTL_SECONDS=
AWS_SESSION_TOKEN=
```

Trong môi trường local dùng S3 khi đã hoàn tất M1:

```dotenv
AWS_DEFAULT_REGION=ap-southeast-1
AWS_BUCKET=REPLACE_BUCKET_NAME
FILESYSTEM_DISK=local
COURSE_THUMBNAIL_DISK=course_thumbnails_s3
COURSE_THUMBNAIL_DELIVERY=stream
COURSE_BASIC_ENABLED=false
```

Không thêm `AWS_URL` public; không đặt custom endpoint khi dùng S3 chuẩn. Không đưa secret vào `VITE_*`. Không tạo lại `APP_KEY` nếu đã có dữ liệu encrypted trong DB.

### M2.3 Đưa credentials đến đúng PHP runtime

#### Nhánh A — PHP chạy trên host

Đăng nhập SSO bằng cùng OS user chạy PHP. SDK PHP hỗ trợ profile credentials; có thể chọn `AWS_PROFILE=learnova-dev` khi khởi động process, và bảo đảm process đọc được profile/cache SSO. Nếu dùng PHP-FPM user khác, không cho đọc toàn bộ home chỉ để giải quyết vấn đề.

Phương án đơn giản để kiểm local trong một terminal Bash: nạp temporary credentials từ AWS CLI vào environment của process, không dán vào file source:

```bash
aws sso login --profile learnova-dev
set +x
eval "$(aws configure export-credentials --profile learnova-dev --format env)"
php artisan serve --host=127.0.0.1
```

`eval` ở đây chỉ áp dụng output của **AWS CLI chính thức với profile cố định bạn quản lý**, không áp dụng output từ URL/text tùy ý. Không bật shell tracing hoặc in env. Process PHP kế thừa credentials có thời hạn; login lại không tự cập nhật env của process đang chạy. Khi hết hạn, dừng server, export lại rồi khởi động lại. Sau phiên làm việc, unset ba biến key/secret/token trong terminal.

#### Nhánh B — PHP chạy Docker Compose, phù hợp project hiện tại

SSO host không tự đi vào container. Chọn một cách truyền temporary credentials có kiểm soát. Không mount nguyên `~/.aws` của profile admin vào container.

1. Trước tiên thêm `.env.aws.local` vào `.gitignore` nếu dự định dùng tên này; ưu tiên file tạm ngoài repository như ví dụ dưới. Nếu tạo image, `.dockerignore` phải loại `.env` và `.env.*` có secret.
2. Tạo **file cấu hình đề xuất khi triển khai** `docker-compose.aws-local.yml` ở root; đây không phải file đã tạo bởi tài liệu:

```yaml
services:
  app:
    env_file:
      - ${LEARNOVA_AWS_ENV_FILE:?Set LEARNOVA_AWS_ENV_FILE first}
```

3. Trong Bash trên host, sau khi SSO login:

```bash
set +x
umask 077
export LEARNOVA_AWS_ENV_FILE=$(mktemp /tmp/learnova-aws-env.XXXXXX)
aws configure export-credentials --profile learnova-dev --format env-no-export > "$LEARNOVA_AWS_ENV_FILE"
chmod 600 "$LEARNOVA_AWS_ENV_FILE"

docker compose -f docker-compose.yml -f docker-compose.aws-local.yml up -d --force-recreate app
```

4. Giữ file tạm cho các lần Compose command cần parse override; không commit hoặc gửi file. Docker daemon/admin máy vẫn có thể đọc container env, nên chỉ dùng credentials hạn chế và ngắn hạn.
5. Khi credentials hết hạn: SSO login lại, export đè file tạm, recreate app. Chỉ chạy `aws sso login` không tự cập nhật container.
6. Kiểm PHP CLI **và request web qua FPM**. Nếu CLI có env nhưng web không có, kiểm `clear_env`/FPM pool và cách inject; không in giá trị credentials ra trang chẩn đoán.
7. Không dùng `docker compose config` hoặc `docker inspect` để chia sẻ output vì có thể hiển thị secrets đã resolve. Chỉ gửi lỗi đã che thông tin nhạy cảm.
8. Sau khi ngừng phiên AWS local, recreate app bằng Compose cơ sở để bỏ credentials cũ rồi xóa đúng file tạm này. Không đưa lệnh xóa hàng loạt `/tmp` vào script.

`AWS_SESSION_TOKEN` phải đến PHP cùng key và secret. Không ghi credentials vào Dockerfile/Compose YAML. Nguồn lệnh export: [AWS CLI export-credentials](https://docs.aws.amazon.com/cli/latest/reference/configure/export-credentials.html).

### M2.4 Tạo CourseThumbnailStorage

Tầng storage chỉ quản lý I/O, key shape, response và ký URL. Nó không quyết định course thuộc ai, không query DB và không chứa transaction nghiệp vụ.

```bash
php artisan make:class Services/CourseThumbnailStorage --no-interaction
```

Hợp đồng đề xuất cho `app/Services/CourseThumbnailStorage.php`:

| Method | Trách nhiệm |
|---|---|
| `store(UploadedFile $file, int $instructorId): string` | Lưu key mới; kiểm kết quả, trả key, không trả public URL |
| `isManagedPath(string $path): bool` | Regex key hiện có, không đổi format vô cớ |
| `stream(string $path): StreamedResponse` | Kiểm key, exists, MIME; response private/no-store/nosniff |
| `temporaryUrl(string $path, int $ttlSeconds): string` | Kiểm key/object/MIME rồi ký GET; không authorize user |
| `deleteNewUpload(string $path): void` | Chỉ primitive xóa sau khi domain service đã chứng minh không tham chiếu |

Mẫu implementation dưới đây là **toàn bộ class đề xuất**, chưa được áp dụng/chạy. Khi tích hợp, kiểm API và tests với adapter thực:

```php
<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseThumbnailStorage
{
    public static function isManagedPath(string $path): bool
    {
        return preg_match('/\Acourse-thumbnails\/[1-9][0-9]*\/[A-Za-z0-9]{40}\.(?:jpg|jpeg|png|webp)\z/', $path) === 1;
    }

    public function store(UploadedFile $file, int $instructorId): string
    {
        if ($instructorId < 1) {
            throw new InvalidArgumentException('Invalid instructor identity.');
        }

        $path = Storage::disk($this->diskName())->putFile('course-thumbnails/'.$instructorId, $file);

        if (! is_string($path) || ! self::isManagedPath($path)) {
            throw new RuntimeException('Không thể lưu thumbnail với key hợp lệ.');
        }

        return $path;
    }

    public function stream(string $path): StreamedResponse
    {
        $mime = $this->readableMime($path);

        return Storage::disk($this->diskName())->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function temporaryUrl(string $path, int $ttlSeconds): string
    {
        if ($ttlSeconds < 1) {
            throw new InvalidArgumentException('Signed URL TTL must be approved and positive.');
        }

        $mime = $this->readableMime($path);

        return Storage::disk($this->diskName())->temporaryUrl(
            $path,
            now()->addSeconds($ttlSeconds),
            [
                'ResponseContentType' => $mime,
                'ResponseCacheControl' => 'private, no-store',
            ],
        );
    }

    public function deleteNewUpload(string $path): void
    {
        if (! self::isManagedPath($path)) {
            throw new InvalidArgumentException('Invalid managed thumbnail path.');
        }

        if (! $this->disk()->delete($path)) {
            throw new RuntimeException('Không thể dọn thumbnail mới.');
        }
    }

    private function readableMime(string $path): string
    {
        abort_unless(self::isManagedPath($path), 404);
        $disk = Storage::disk($this->diskName());
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $mime;
    }

    private function diskName(): string
    {
        return (string) config('course-basic.thumbnail_disk');
    }

    private function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }
}
```

Storage service giả định caller đã validate file bằng `SaveCourseDraftRequest`. Nếu thêm caller ngoài HTTP, caller đó phải validate cùng quy tắc. Không tái sử dụng service để upload tùy ý video/document.

Không cần binding trong `AppServiceProvider` cho class concrete không có interface; Laravel container tự resolve constructor dependency. Không tạo Repository/DTO/AwsService chỉ để chuyển disk.

### M2.5 Kiểm cấu hình

Sau khi sửa `.env`/config ở local:

```bash
php artisan config:clear
```

Không dùng `config:show filesystems` để gửi output cho người khác vì có thể lộ credentials. Kiểm bằng test/integration flow trả trạng thái thành công, không dump cấu hình.

Để `COURSE_BASIC_ENABLED=false` cho đến M3/M4; tests bật flag trong bộ nhớ. Giữ local disk làm fallback phát triển, không fallback âm thầm khi S3 lỗi: ghi một phần local, một phần S3 với cùng cột path sẽ làm dữ liệu khó phục hồi.

## 6. M3 — Feature Integration

### M3.1 CourseBasicService: thay I/O, giữ nghiệp vụ

File `app/Services/CourseBasicService.php` đã tồn tại. Không thay toàn bộ service bằng một hàm upload đơn giản.

1. Inject `CourseThumbnailStorage` qua constructor property promotion.
2. Thay `Storage::disk(...)->putFile(...)` bằng `$this->thumbnails->store($thumbnail, (int) $actor->id)`.
3. Giữ upload **trước** `DB::transaction(...)` và giữ `$newPath` cho compensation.
4. Giữ nguyên Gate trước upload và Gate dưới user/course lock.
5. Giữ category check, content_version, increment khi dirty, UUID slug, VND, status draft và audit giá.
6. Trong catch, chỉ xét cleanup `$newPath` của request này; rethrow exception gốc.
7. Trong `discardUnreferencedUpload`, giữ query `Course::withTrashed()` và `CourseRevision` trước khi gọi `deleteNewUpload()`.
8. Nếu kiểm tham chiếu DB thất bại, report cleanup error và **không xóa**. Không biến “không biết có tham chiếu không” thành “không có”.
9. Cleanup thất bại không được che exception lưu course ban đầu.
10. Không xóa old thumbnail sau update thành công.

Constructor đề xuất:

```php
public function __construct(private CourseThumbnailStorage $thumbnails) {}
```

Sau khi thay caller, tìm mọi chỗ dùng helper cũ:

```bash
rg -n 'isManagedThumbnail|CourseBasicService|thumbnail_disk' app tests resources routes
```

Chuyển caller `isManagedThumbnail` sang `CourseThumbnailStorage::isManagedPath` rồi mới bỏ helper cũ nếu hết dùng. Không để hai regex lệch nhau.

**Ranh giới transaction:** service hiện tự sở hữu transaction. Không bọc nó trong outer transaction ở production rồi rollback sau khi service trả về, vì compensation sẽ không biết. Tests có outer rollback để cô lập DB phải dùng fake disk riêng.

Nếu PHP bị kill sau upload nhưng trước lưu DB, vẫn có thể còn orphan. M1–M4 chưa có automatic GC; log/đối chiếu thủ công và giữ nguyên chính sách retention hiện hành.

### M3.2 CourseController: authorize trước khi đọc hoặc ký URL

Inject cả domain service và thumbnail storage:

```php
public function __construct(
    private CourseBasicService $service,
    private CourseThumbnailStorage $thumbnails,
) {}
```

Store/update giữ nguyên việc lấy validated data từ Form Request và gọi domain service. Không dùng AWS SDK trong Controller.

Với delivery=stream, method thumbnail cần:

```php
public function thumbnail(Course $course): StreamedResponse
{
    Gate::authorize('update', $course);
    abort_unless(is_string($course->thumbnail), 404);

    return $this->thumbnails->stream($course->thumbnail);
}
```

Route hiện có đã nằm trong `EnsureCourseInstructor`. Không bỏ middleware vì URL S3 có chữ ký.

### M3.3 Presigned URL — lựa chọn có điều kiện, không bật ngầm

Hai lựa chọn:

| Delivery | Ưu điểm | Giới hạn |
|---|---|---|
| Stream mặc định | Kiểm session/policy ở mỗi request mới, giữ response headers hiện có | PHP tải và stream bytes |
| Presigned redirect | Browser lấy bytes trực tiếp từ S3 | Bất kỳ người giữ URL còn hạn đều có thể đọc |

Nếu chủ dự án yêu cầu thumbnail phải thu hồi truy cập ngay khi logout/khóa user, giữ stream. Signed URL đã cấp không tự liên hệ DB để kiểm lại quyền. Xóa thumbnail để thu hồi URL sẽ phá lịch sử nên không dùng làm giải pháp.

Trước khi bật presigned thật, chốt TTL và chấp nhận cửa sổ quyền còn hiệu lực. Chỉ dùng TTL ngắn thử nghiệm trên staging/test, không tự biến nó thành quy tắc production.

Triển khai nhánh presigned trong **cùng endpoint thumbnail đã authorize**:

1. Giữ Gate và key check trước mọi lời gọi storage.
2. Đọc `course-basic.thumbnail_delivery`, chỉ chấp nhận stream/presigned; giá trị lạ phải báo lỗi cấu hình.
3. Với presigned, kiểm TTL là integer dương và giới hạn tối đa đã duyệt, không nhận TTL từ query string.
4. Gọi `$this->thumbnails->temporaryUrl($course->thumbnail, $ttl)`.
5. Trả `redirect()->away($url)` với `Cache-Control: private, no-store` và `Referrer-Policy: no-referrer`.
6. Đổi return type thành `StreamedResponse|RedirectResponse` và thêm import đúng.
7. Form vẫn dùng named thumbnail route; không lưu signed URL vào `courses.thumbnail`, session hoặc DB.
8. Đặt `referrerpolicy="no-referrer"` trên ảnh khi cần tránh phát tán referrer; không đưa signed query vào analytics/logs.

`nosniff` trên redirect không kiểm soát headers của response S3 cuối cùng. S3 GET response overrides không cung cấp tùy ý mọi security header; dùng MIME chuẩn, chỉ format an toàn và không hứa hành vi headers giống stream. Nếu yêu cầu header đầy đủ, giữ stream trong đợt này.

Signed URL ký bằng credentials tạm thời có thể hết hạn trước TTL cấu hình nếu session credential hết hạn. Request GET đã bắt đầu có thể tiếp tục sau mốc hết hạn; expiration test phải tạo request mới. [S3 presigned URL](https://docs.aws.amazon.com/AmazonS3/latest/userguide/using-presigned-url.html).

### M3.4 Route và form cuối cùng

Không cần route upload trực tiếp S3 hoặc endpoint nhận object key. Giữ:

| Method | Route | Kết quả |
|---|---|---|
| GET | `instructor.courses.create` | Form create |
| POST | `instructor.courses.store` | Lưu draft rồi redirect edit |
| GET | `instructor.courses.edit` | Form edit đúng owner |
| PUT/PATCH | `instructor.courses.update` | Lưu có content_version |
| GET | `instructor.courses.thumbnail` | Stream hoặc redirect sau kiểm quyền |

Kiểm Nginx `client_max_body_size`, PHP `upload_max_filesize` và `post_max_size` đủ chứa multipart request có ảnh 512 KiB và text. Đây là giới hạn vận hành, không tăng validation max ảnh chỉ để chữa 413. Ví dụ có thể đặt upload_max_filesize=2M và post_max_size/client_max_body_size=4M cho local sau khi kiểm tổng text; cần áp dụng đúng Nginx/FPM runtime rồi restart/reload.

Khi frontend thay đổi, chạy `npm run build` hoặc `npm run dev` theo môi trường. Không dùng dev Vite server làm production deployment.

## 7. M4 — Testing và Security

### M4.1 Test files cần tạo/cập nhật

Tạo bằng Artisan, không thêm `Feature/` vào tên Pest test:

```bash
php artisan make:test --pest CourseBasicTest --no-interaction
php artisan make:test --pest CourseThumbnailTest --no-interaction
php artisan make:test --pest AuthenticationTest --no-interaction
```

Nếu file đã tồn tại lúc triển khai, cập nhật file hiện hữu. Không tạo test trùng, không xóa tests cũ để suite xanh.

Đọc `.agents/skills/testing-best-practices/SKILL.md` và sibling tests trước khi viết. Project dùng MySQL `learnova_test`, không dùng SQLite thay cho các ràng buộc CHECK/trigger/FK hiện có.

Trong setup Course tests:

- Assert database name là `learnova_test`.
- Dùng factories `User::factory()->instructor()` và Category/Course factories phù hợp.
- Bật feature trong bộ nhớ test; chọn disk fake cùng tên disk mà service đọc.
- `Storage::fake('course_thumbnails_s3')` cho test hành vi, không gọi AWS thật từ suite thông thường.
- Dùng transaction isolation theo pattern test đang có; không chạy migration/reset DB thật tự động.
- Laravel HTTP tests thường bypass CSRF: cần thêm kiểm browser thật ở M4.4.

### M4.2 Ma trận kiểm thử bắt buộc

| Nhóm | Tình huống | Mong đợi |
|---|---|---|
| Flag | enabled=false | 503; không upload/ghi DB |
| Auth | Guest khi flag bật | 401; không truy cập storage |
| Auth | Student/admin/locked/deleted instructor | Từ chối theo middleware/policy; không role override |
| Create | Dữ liệu hợp lệ, giá 0 hoặc giá trả phí | Course draft/VND/owner server/version 1; audit giá |
| Validation | Thiếu title/category/price, category không tồn tại | Errors; không tạo object/course |
| Giá | Sale >= price, sale=0, giá âm/decimal/exponent | Từ chối theo Request hiện tại |
| Injection | Gửi instructor_id/status/currency/thumbnail_path/disk | Từ chối, không mass assign |
| Update | Đúng owner và content_version | Lưu; version tăng khi dirty |
| Conflict | content_version stale | 409; không đổi course; cleanup upload mới nếu có |
| Scope | Course người khác/soft-deleted | 404 theo policy/binding |
| Scope | Published/blocked/có revision | 403 theo policy hiện tại |
| Upload | JPEG/PNG/WebP hợp lệ trong giới hạn | Lưu đúng key, DB chỉ lưu key |
| Upload | Fake extension/MIME, SVG, >512 KiB | Validation fail, không ghi object |
| Storage lỗi | put trả false hoặc throw | Không course/audit mới, không success flash |
| DB lỗi | Lỗi lưu/audit sau upload | Rollback course/audit; cleanup chỉ file mới chưa tham chiếu |
| Cleanup lỗi | Delete lỗi hoặc query tham chiếu lỗi | Report, giữ exception gốc; không xóa thiếu bằng chứng |
| Replace | Thay ảnh thành công | Key mới khác; giữ ảnh cũ |
| Read | Key không hợp lệ/không tồn tại/MIME sai | 404; không đọc URL tùy ý từ DB |
| Stream | Owner hợp lệ | 200 đúng MIME/private/no-store/nosniff |
| Presigned | Owner hợp lệ, mode bật, TTL hợp lệ | Redirect no-store đến URL do storage service tạo |
| Presigned | Guest/sai owner | Không gọi signer; không lộ Location S3 |
| Presigned | TTL thiếu/sai, mode sai | Lỗi cấu hình rõ, không URL dài hạn mặc định |
| Auth session | Login/logout/khóa tài khoản sau login | Session regeneration; session cũ không bypass status |

Để mô phỏng DB/audit lỗi, dùng test seam ở biên ghi phù hợp; không tạo query lỗi trên DB người dùng. Để test cleanup giữ exception gốc, tạo exception riêng cho upload/save và exception khác cho cleanup, assert exception gốc còn nguyên.

### M4.3 Kiểm S3 thật trên bucket development

Fake storage không chứng minh IAM, BOE ACL hay AWS session token đúng. Thực hiện integration test opt-in bằng role development:

1. Dùng file ảnh thử, không dùng dữ liệu người dùng thật.
2. Upload bằng **request ứng dụng/PHP runtime thực**, không chỉ CLI.
3. Xem key và Content-Type trong S3; không có public ACL.
4. App owner đọc được; Instructor khác không nhận được nội dung/URL.
5. Anonymous GET trực tiếp S3 bị từ chối.
6. Nếu mode presigned bật, URL GET hoạt động trước hạn và request mới bị chặn sau hạn; kiểm behavior khi SSO credentials gần hết hạn.
7. Đổi policy development tạm thời để deny PutObject trong môi trường thử đã cô lập hoặc mock boundary lỗi; không sửa policy môi trường đang dùng thật để thử outage.
8. Kiểm lại ảnh cũ sau thay mới; không mất reference.
9. Dọn đúng object thử được tạo trong bài test, ghi rõ versioning/delete marker; không purge cả prefix nghiệp vụ.

Presigned GET không dùng HEAD để kết luận URL lỗi: phương thức HTTP là một phần chữ ký. Test expiration phải dùng GET mới không cache.

### M4.4 Browser acceptance theo từng thao tác

1. Chọn local DB có Category và tài khoản Instructor đã được cấp. Bật `COURSE_BASIC_ENABLED=true` **chỉ local/staging** sau các checks trên, rồi clear config cache/restart runtime nếu cần.
2. Mở login, đăng nhập Instructor A. Tự resolve URL theo host/port đang chạy; không mặc định deployment URL là localhost.
3. Mở route create, nhập title/category/price, chọn PNG nhỏ, submit.
4. Xác nhận redirect edit, success flash, ảnh hiển thị.
5. Sửa title/giá/ảnh; kiểm giá và ảnh mới, old object vẫn còn.
6. Mở edit hai tab. Tab 1 lưu trước; tab 2 lưu stale phải bị 409, không overwrite.
7. Upload file không hợp lệ/oversize: thấy lỗi đúng field, không mất text đã nhập.
8. Đăng nhập Instructor B ở browser profile khác; edit/thumbnail Course A bị từ chối.
9. Logout rồi gọi thumbnail route: bị từ chối. Nếu giữ presigned URL còn hạn từ trước, ghi nhận nó có thể vẫn đọc được — đây là giới hạn đã chấp thuận, không giả vờ test thu hồi tức thì đã pass.
10. POST thiếu/sai CSRF token bằng công cụ kiểm thử browser phải bị 419; không disable CSRF để vượt qua.
11. Kiểm log không lộ key/secret/session token/password/signed query.

### M4.5 Formatter và regression

Sau khi sửa PHP:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact tests/Feature/CourseBasicTest.php tests/Feature/CourseThumbnailTest.php tests/Feature/AuthenticationTest.php tests/Feature/DatabaseCleanupTest.php
```

Sau tests hẹp đạt, chạy suite đầy đủ trên database test đã chuẩn bị:

```bash
php artisan test --compact
```

`DB_DATABASE=learnova_test` trong phpunit.xml không tự tạo database hay schema. Kiểm `.env.testing`/connection không bị `DB_URL` trỏ sang database thật. Test suite hiện có seeder/data tests, chỉ chạy khi test DB riêng sẵn sàng. Rerun test sau mỗi chỉnh sửa ảnh hưởng đến nó.

### M4.6 Checklist bảo mật

- [ ] Root và SSO có MFA; không có root key.
- [ ] Laravel không dùng BootstrapAdmin/profile admin.
- [ ] Bucket private, BOE, TLS, SSE-S3, versioning đúng.
- [ ] Không public URL/ACL; không bật CORS wildcard để chữa 403.
- [ ] Role chỉ đúng bucket/prefix; không có quyền xóa phiên bản lịch sử.
- [ ] Gate chạy trước stream/sign; signed URL không được lưu DB.
- [ ] TTL được chốt trước bật presigned; hiểu giới hạn revoke và session expiry.
- [ ] Không nhận path/disk/instructor ID tùy ý từ form.
- [ ] Secrets/temp env không vào Git/build artifacts/log.
- [ ] Không dùng `chmod 777` để chữa quyền storage.
- [ ] `APP_KEY` được giữ ổn định; không log bank snapshot/audit payload.
- [ ] CSRF/session/locked user đã kiểm bằng browser.
- [ ] Không tự bật auto-GC/lifecycle xóa ảnh cũ.
- [ ] Budget có người theo dõi.

## 8. Chuyển dữ liệu và rollback

### 8.1 Nếu chưa có thumbnail nghiệp vụ

Không cần migration DB chỉ để dùng S3. Chọn disk S3 trước khi tạo các thumbnail mới. Demo/legacy thumbnail URL ngoài hoặc key không đúng regex vẫn 404 theo thiết kế hiện tại; upload lại qua form nếu cần ảnh managed. Không tự tải URL ngoài từ DB vì có nguy cơ SSRF.

### 8.2 Nếu đã có thumbnail local

`courses.thumbnail` và `course_revisions.thumbnail` chỉ có path, không có disk. Đổi config ngay sẽ làm app tìm key cũ trên bucket trống.

1. Backup DB và local files; không đổi APP_KEY.
2. Inventory các key được Course (gồm soft-deleted), CourseRevision và nội dung snapshot có liên quan tham chiếu. Không chỉ copy file course đang active.
3. Chỉ xử lý managed local keys; ghi riêng legacy/external URLs để review.
4. Copy từng file sang S3 **giữ nguyên key**, MIME và cache metadata; không dùng `sync --delete`.
5. Đối chiếu số lượng, bytes và SHA-256. ETag không luôn là MD5 nên không dùng làm bằng chứng duy nhất.
6. Tạm dừng thao tác ghi Course Basic cho khoảng cutover hoặc có cơ chế copy delta; không để upload local tiếp tục sau khi inventory đã chốt.
7. Đổi disk config sang S3, clear config cache, restart process nếu cần.
8. Kiểm ảnh cũ và upload mới, sau đó mở lại ghi.
9. Giữ bản local dự phòng; chưa xóa theo lịch tự đặt.

Chưa cần tạo cột mới nếu toàn bộ thumbnail dùng một disk sau cutover. Nếu cần nhiều disk cùng tồn tại lâu dài, thiết kế metadata/migration riêng trước, không fallback hai nơi âm thầm.

### 8.3 Rollback khi S3 tích hợp lỗi

- Nếu chưa có write mới trên S3: tắt feature, trỏ lại disk local đã giữ nguyên, clear cache, kiểm lại rồi bật.
- Nếu đã có thumbnail mới trên S3: **không chỉ đổi disk về local**. Dừng ghi, copy tất cả key mới đang được DB tham chiếu về local, kiểm checksum trước khi chuyển config.
- Nếu rollback code nhưng DB vẫn chứa key mới, giữ class/config tương thích hoặc deploy bản rollback đã được kiểm với dữ liệu sau cutover.
- Không restore DB cũ tùy tiện làm mất draft/audit vừa được tạo.
- Không xóa object để chữa presigned URL đã phát hành.

## 9. Xử lý lỗi thường gặp

| Triệu chứng | Kiểm tra theo thứ tự | Không làm |
|---|---|---|
| `aws: command not found` | CLI v2 install path, PATH, shell mới | Không giả định đã cấu hình AWS |
| `ExpiredToken` | SSO login, export lại, restart PHP/container | Không cấp key dài hạn để né refresh |
| `InvalidAccessKeyId`/signature error | Key/secret/token cùng phiên, region, clock | Không log đầy đủ credentials |
| CLI được, web lỗi AWS | Credential env của FPM/container, session token, clear_env | Không mount home/admin profile tùy tiện |
| S3 `AccessDenied` | Account/role, ARN bucket, prefix, explicit deny | Không gắn S3FullAccess |
| Missing key trả 403 thay vì 404 | HeadObject và quyền ListBucket; app error handling | Không kết luận object chắc chắn tồn tại |
| `AccessControlListNotSupported` | BOE + header ACL của adapter, bucket-owner-full-control option | Không bật lại public ACL |
| Thumbnail route 503 | Course feature flag/cached config | Không bỏ middleware |
| Thumbnail route 401 | Browser session login thực | Không Auth::login trong Tinker để giả session browser |
| 403/404 theo Policy | Role/status/owner/draft/revisions/blocked/trashed | Không bỏ Gate |
| View not found | Tạo đúng instructor/courses/form.blade.php | Không đổi sang placeholder để báo xong |
| Folio provider class not found | Registration dư trong bootstrap/providers.php | Không cài package không dùng |
| Upload 413 | Nginx body limit, PHP post/upload limits | Không bỏ validation max ảnh |
| Form validation 422/redirect | MIME, giá string, content_version, trường bị cấm | Không đưa raw request vào model |
| Update 409 | Form stale, reload draft | Không tự overwrite version |
| S3 ảnh cũ mất sau đổi disk | Migration key/copy delta/config cache | Không xóa DB thumbnail path |
| Signed URL 403 | TTL, session expiry, region, method GET, query không bị sửa | Không bật public bucket |
| Tests đòi `/login` 404 | Test cleanup cũ cần cập nhật theo auth mới | Không xóa toàn bộ test file |
| DB connection refused | Host 3308 vs container db:3306 | Không đổi tất cả môi trường cùng một host |
| Không thấy ảnh/CSS mới | Named route, app config, Vite manifest/build | Không chạy `storage:link` cho S3 private |

## 10. M5 — Deployment để sau

Không tạo EC2/RDS/CloudWatch trong M1–M4. Khi bắt đầu M5:

1. Chốt domain, ngân sách, RPO/RTO và cấu hình production.
2. Tạo bucket production riêng và IAM runtime role riêng, không dùng bucket/SSO development.
3. Thay local temporary credentials bằng EC2 instance role; không copy file env tạm lên máy chủ.
4. Build immutable release, HTTPS, secret injection, APP_DEBUG=false và secure session cookies.
5. Chuyển DB sang private RDS có TLS/backup; kiểm MySQL constraints và restore.
6. Bổ sung CloudWatch và cảnh báo; không log signed URLs/secrets.
7. Kiểm rollback/cutover trước khi mở traffic thật.

CourseThumbnailStorage giữ abstraction Laravel Storage nên M5 không cần viết lại nghiệp vụ course. M1–M4 hoàn thành không đồng nghĩa website đã được host công khai trên AWS.

## 11. Checklist nghiệm thu

### M1

- [ ] Account hoạt động, MFA root và SSO xong.
- [ ] Budget 5 USD hoặc ngưỡng đã chọn, email nhận cảnh báo đúng.
- [ ] Profile `learnova-dev` có role thumbnail hạn chế.
- [ ] Bucket Singapore private/BOE/SSE-S3/versioning/TLS đúng.
- [ ] CLI v2 và STS identity đã xác minh.
- [ ] Smoke upload/download/cmp thành công.
- [ ] Anonymous read và list prefix ngoài phạm vi bị từ chối.
- [ ] Presigned smoke test hoạt động trước hạn, bị chặn ở request mới sau hạn.

### B0 + M2

- [ ] App boot, không provider thiếu.
- [ ] Login/logout browser có session thực; Category/Instructor local sẵn sàng.
- [ ] Form tạo/sửa tồn tại và không gửi trường hệ thống.
- [ ] S3 adapter cài đúng runtime, lockfile được review.
- [ ] CourseThumbnailStorage và disk config đúng.
- [ ] PHP/FPM thực dùng temporary development credentials, không admin/key tĩnh.

### M3 + M4

- [ ] Lưu draft/giá/audit/version giữ nghiệp vụ cũ.
- [ ] Upload/read private chạy được từ browser.
- [ ] DB lỗi/storage lỗi/cleanup lỗi được kiểm và không mất ảnh cũ.
- [ ] Authorization/IDOR/CSRF/stale update đạt.
- [ ] Delivery stream hoặc presigned được chọn rõ; TTL và giới hạn quyền đã chấp thuận nếu bật presigned.
- [ ] Ảnh cũ được migrate nếu có; rollback cả key mới đã được thử.
- [ ] Tests hẹp, regression đầy đủ và browser acceptance đạt.
- [ ] Không có credentials/signed URLs trong Git/log/artifact.
- [ ] Không tạo EC2/RDS/CloudWatch trước M5.

**Thứ tự tối ưu:** làm M1 trước để chứng minh AWS quyền hạn đúng; hoàn thiện B0 để có workflow chạy được; M2 tạo storage boundary; M3 thay I/O có giới hạn; M4 chứng minh nghiệp vụ không đổi. M5 chỉ bắt đầu khi bản local + S3 đã đủ bằng chứng vận hành.

## 12. Nguồn đối chiếu

### Code và nghiệp vụ trong repository

- [Nghiệp vụ chính thức](../NGHIEP_VU_LEARNOVA_MVP.md)
- [CourseBasicService](../../app/Services/CourseBasicService.php)
- [CourseController](../../app/Http/Controllers/Instructor/CourseController.php)
- [SaveCourseDraftRequest](../../app/Http/Requests/SaveCourseDraftRequest.php)
- [CoursePolicy](../../app/Policies/CoursePolicy.php)
- [EnsureCourseInstructor](../../app/Http/Middleware/EnsureCourseInstructor.php)
- [Config Course Basic](../../config/course-basic.php)
- [Filesystem config](../../config/filesystems.php)
- [Auth config](../../config/auth.php)
- [Routes](../../routes/web.php)
- [Instructor layout](../../resources/views/layouts/instructor.blade.php)
- [Tests cleanup/auth cũ](../../tests/Feature/DatabaseCleanupTest.php)

### Tài liệu nhà cung cấp

- [IAM best practices](https://docs.aws.amazon.com/IAM/latest/UserGuide/best-practices.html)
- [Identity Center setup](https://docs.aws.amazon.com/singlesignon/latest/userguide/quick-start-default-idc.html)
- [AWS Budgets](https://docs.aws.amazon.com/cost-management/latest/userguide/budgets-create.html)
- [AWS CLI installation](https://docs.aws.amazon.com/cli/latest/userguide/getting-started-install.html)
- [AWS CLI SSO](https://docs.aws.amazon.com/cli/latest/userguide/cli-configure-sso.html)
- [AWS CLI credential export](https://docs.aws.amazon.com/cli/latest/reference/configure/export-credentials.html)
- [S3 Object Ownership](https://docs.aws.amazon.com/AmazonS3/latest/userguide/about-object-ownership.html)
- [S3 bucket policy condition keys](https://docs.aws.amazon.com/AmazonS3/latest/userguide/amazon-s3-policy-keys.html)
- [S3 presigned URL](https://docs.aws.amazon.com/AmazonS3/latest/userguide/using-presigned-url.html)
- [Laravel 12 filesystem](https://laravel.com/docs/12.x/filesystem)
- [Laravel 12 authentication](https://laravel.com/docs/12.x/authentication)

Các tên màn hình Console/package có thể thay đổi. Kiểm tài liệu chính thức tại thời điểm thực hiện. Mã minh họa trong tài liệu chưa được thực thi hoặc kiểm thử; chỉ đánh dấu checklist sau khi bạn quan sát kết quả thật.
