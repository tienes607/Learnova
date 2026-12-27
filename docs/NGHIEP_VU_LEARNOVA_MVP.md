# Learnova MVP — Nghiệp vụ chính thức

**Trạng thái: APPROVED — chủ dự án đã phê duyệt.**  
**Ngày hợp nhất: 17/11/2026.**  
**Phạm vi: Hệ thống thương mại điện tử bán khóa học video quay sẵn.**

## 1. Hiệu lực và nguồn quyết định

Đây là tài liệu nghiệp vụ duy nhất có hiệu lực trong repository Learnova MVP. Căn cứ là bản phê duyệt OD-01 đến OD-13 của chủ dự án và các quyết định Final/TD đã được xác nhận tại OD-02. Nội dung dưới đây hợp nhất các quyết định đó, không lấy nghiệp vụ từ diagram, API cũ hoặc code hiện có.

Các diagram hiện tại do chủ dự án tiếp tục chỉnh sửa, có thể sai hoặc chưa đồng bộ. Chúng được giữ nguyên theo yêu cầu, không dùng làm căn cứ thay đổi nghiệp vụ trong tài liệu này. Khi code/schema/diagram khác tài liệu này, phải ghi nhận chênh lệch và sửa thiết kế sau khi được phép; không tự thay đổi quyết định đã duyệt.

Tài liệu phê duyệt nghiệp vụ, không chứng nhận code/database đã triển khai, chạy đúng hoặc được nghiệm thu. Việc hợp nhất tài liệu không cấp phép sửa Laravel, tạo/sửa migration, chạy DDL/DML hoặc sinh API/service/model. Cần sự chấp thuận tiếp theo của chủ dự án trước triển khai.

## 2. Phạm vi MVP và tác nhân

Tám phân hệ: Authentication & Authorization; Course Management; Enrollment & Payment; Learning Management; Revenue Management; Instructor Payout; Review & Rating; Catalog & Search.

| Tác nhân | Quyền và trách nhiệm |
| --- | --- |
| Khách | Xem danh mục, thông tin công khai, tìm kiếm/lọc, đăng ký/đăng nhập. Không được truy cập nội dung học riêng tư khi chưa có quyền học. |
| Người dùng có quyền học | Học khóa được cấp quyền, xem tiến độ, đánh dấu hoàn thành; review theo điều kiện. Quyền học độc lập vai trò hiện tại. |
| Student | Sử dụng nghiệp vụ học viên: đăng ký free, mua khóa, xem đơn/thanh toán của mình, học và review. |
| Instructor | Quản lý khóa của mình, soạn nội dung/gửi duyệt, xem học viên và doanh thu/chi trả thuộc mình. Có thể học theo grant hợp lệ; không mua khóa do chính mình sở hữu. |
| Admin | Quản trị tài khoản, danh mục, duyệt khóa, xử lý vi phạm và quyền học, đối soát tiền, quản lý chính sách và thực hiện toàn bộ quy trình chi trả thủ công. |

Mỗi tài khoản chỉ có **một role tại một thời điểm**: student, instructor hoặc admin. Không dùng multi-role để giải quyết quyền học. Quyền thao tác còn phụ thuộc ownership, trạng thái tài khoản và các điều kiện nghiệp vụ; biết ID bản ghi không tạo quyền truy cập.

## 3. Sổ quyết định chính thức

| Mã | Lựa chọn | Trạng thái | Nội dung đã chốt |
| --- | --- | --- | --- |
| OD-01 | A | APPROVED | Revoke trên enrollment_grants; restore cùng grant; audit và giữ progress. |
| OD-02 | A | APPROVED | Final/TD đã chốt là căn cứ tham số/quy tắc; không suy từ diagram cũ. |
| OD-03 | A | APPROVED | gateway_fee_confirmation phân biệt unknown với phí đã biết bằng0; append-only. |
| OD-04 | B | APPROVED | Mọi success muộn sau hạn order chuyển Admin đối soát, không tự cấp quyền. |
| OD-05 | A | APPROVED | Một Admin tạo, duyệt, ghi nhận chuyển khoản; đủ actor/time/history. |
| OD-06 | A | APPROVED | Admin nhập/xác minh ngân hàng mỗi payout; encrypted snapshot và proof. |
| OD-07 | A | APPROVED | Nội dung public mới phải có revision được Admin duyệt; không withdrawal MVP. |
| OD-08 | A | APPROVED | Private video/tài liệu; kiểm grant; object/version; không preview/HLS/transcode. |
| OD-09 | A | APPROVED | Laravel web session authentication; không Sanctum/token API. |
| OD-10 | A | APPROVED | Search title, filters cơ bản, category phân cấp; không dynamic ranking/social. |
| OD-11 | A | APPROVED | Entitlement độc lập role; cấm self-purchase; audit/chặn đổi role còn nghĩa vụ tiền. |
| OD-12 | A | APPROVED | Không certificates, instructor applications, discussion/Q&A nhiều cấp/social. |
| OD-13 | A | APPROVED | Bảo toàn lịch sử; archive/soft-delete/RESTRICT; không tự purge/anonymize. |

Không còn OPEN trong bộ OD-01–13. Các chi tiết vận hành chưa được xác định không làm mất hiệu lực phê duyệt và không được tự biến thành quy tắc mới.

## 4. Các giá trị và nguyên tắc cố định

| Nội dung | Quy tắc có hiệu lực |
| --- | --- |
| Một đơn hàng | Đúng một khóa học; nhiều lần thử thanh toán được lưu riêng; tối đa một giao dịch được chọn tất toán đơn. |
| Tiền tệ | VND, số nguyên đồng; không tính tiền bằng float. |
| Tỷ lệ chia chung | Instructor70%, Platform30% theo policy đã duyệt; version hóa khi thay đổi chính sách trong tương lai. Không tỷ lệ riêng theo giảng viên/khóa. |
| Cơ sở chia | Số tiền khóa học sau giảm giá, trước phí cổng thanh toán. |
| Phí cổng | Platform chịu; unknown khác0; không giảm phần Instructor bằng phí cổng. |
| Hạn đơn hàng | 30phút từ lúc tạo; lưu hạn trên order. Không dùng60phút từ diagram cũ. |
| Kỳ chờ chi trả | 7ngày lịch tính từ mốc backend xác minh thành công hợp lệ lần đầu; lưu eligibility lịch sử. |
| Thời hạn quyền học | Trọn đời theo grant, không expiry định kỳ; có thể revoke/restore theo nghiệp vụ. |
| Giảm giá | Giá sale trực tiếp, bật/tắt thủ công, không lịch sale tự động. |
| Hoàn thành | Người học chủ động đánh dấu từng bài; không tự hoàn thành theo80%/90% video. |
| Chi trả | Chuyển khoản thủ công, một Admin phụ trách; cho phép partial payout. |

## 5. Tài khoản, xác thực và phân quyền

- Đăng ký tài khoản học viên; người dùng không được tự cấp role Admin/Instructor từ dữ liệu form. MVP không có quy trình ứng tuyển/xét duyệt Instructor.
- Email được trim và lowercase trước lưu, tìm và kiểm trùng. Email duy nhất suốt vòng đời, kể cả tài khoản soft-deleted; không tái đăng ký chiếm email cũ.
- Mật khẩu lưu dạng hash một chiều; có đăng nhập/đăng xuất/đổi mật khẩu/khôi phục mật khẩu theo Laravel web session. Token đặt lại mật khẩu có hạn và dùng một lần theo cấu hình broker; không tự đặt thời hạn nghiệp vụ mới ở đây.
- Hồ sơ gồm tên, ảnh, thông tin liên hệ; Instructor có tiểu sử/kinh nghiệm. Chỉ sửa dữ liệu hồ sơ được phép, không qua form hồ sơ để sửa role/status/quyền chi trả.
- Admin khóa/mở khóa tài khoản có lịch sử actor/time/reason. Khóa chặn sử dụng tài khoản, không xóa grant, progress hoặc sổ tiền. Request phải kiểm trạng thái tài khoản; session cũ không được bypass việc khóa.
- Role quyết định quản lý khóa/chi trả; grant quyết định quyền học. Đổi role không xóa hoặc chuyển chủ lịch sử giao dịch/khóa/quyền. Kiểm tra nghĩa vụ tài chính và khóa trả phí theo [FR-80, BR02 và BR03](use-cases/FR-80.md). Ghi audit mỗi lần thay đổi hợp lệ.
- Chặn chi trả giảng viên là kiểm soát độc lập với khóa đăng nhập. Không tự coi khóa tài khoản đồng nghĩa doanh thu biến mất.

## 6. Catalog, danh mục và giá bán

Khách xem các khóa đã công khai và đang được phép hiển thị/bán. Metadata public lấy từ revision đã duyệt; không lộ draft hoặc revision đang pending. Hồ sơ công khai Instructor không bao gồm thông tin ngân hàng, mật khẩu hay dữ liệu giao dịch.

Tìm kiếm cơ bản theo tiêu đề public. Bộ lọc gồm danh mục, giá hiệu lực, rating hợp lệ và cấp độ. Danh mục có cấu trúc cha/con, không tự tham chiếu hoặc tạo chu trình; không xóa danh mục còn được dữ liệu cần giữ tham chiếu. Không suy thêm trạng thái category Active từ diagram cũ.

Giá hiệu lực = sale_price nếu có, ngược lại price. Khóa free có price=0 và sale_price=NULL. Khóa trả phí có price>0; sale_price chỉ NULL hoặc 0<sale_price<price. Không giảm khóa trả phí về0 bằng sale_price. Giá thương mại thay trực tiếp có audit theo OD-07A; không thay giá order đã tạo, không thu hồi free grant cũ khi khóa đổi sang có phí.

Không triển khai ranking/recommendations động, favorites, dynamic banner management hoặc chức năng mạng xã hội.

## 7. Khóa học, phiên bản và xét duyệt

Instructor tạo draft của khóa mình: tiêu đề, mô tả ngắn/chi tiết, mục tiêu, yêu cầu đầu vào, danh mục, cấp độ, ảnh, giá; tiếp tục soạn chương/bài/tệp và sắp thứ tự.

Luồng công khai: **draft → submit immutable revision → Admin approve/reject → public pointer**. Submission ghi người gửi/thời điểm; review ghi người duyệt/thời điểm/kết quả và lý do khi từ chối. Không ghi trạng thái approved/rejected vào trạng thái xuất bản của course.

Mọi thay đổi **nội dung công khai** phải qua revision mới và Admin duyệt trước khi công khai. Trong thời gian chờ, revision đã công khai tiếp tục phục vụ. Bản pending và thao tác sửa draft không được overwrite snapshot public. Rejected không tháo bản public cũ; sửa rồi gửi lại tạo revision/submission mới. Instructor không được rút submission trong MVP.

| Loại thay đổi | Cách xử lý |
| --- | --- |
| Title/category/level/thumbnail, mô tả/mục tiêu/yêu cầu, chương/bài/thứ tự/nội dung/media/asset manifest | Thay đổi nội dung public: draft và revision mới qua Admin duyệt. |
| Giá thương mại price/sale_price | Cập nhật giá theo quy tắc đã duyệt và audit; order cũ giữ snapshot. |
| Lưu draft chưa submit | Lưu vùng soạn thảo; không tự public, không cần tạo revision sau từng lần gõ. |
| Progress/review/profile người dùng/số liệu thống kê | Nghiệp vụ độc lập, không tạo course revision chỉ vì dữ liệu này đổi. |
| Unpublish, khóa truy cập do vi phạm | Hành động quản trị có audit, không cách lách duyệt nội dung. |

Unpublish ngừng hiển thị/bán nhưng giữ quyền người đã học và revision cần phục vụ. Chặn truy cập vì vi phạm là trạng thái kiểm soát riêng có lý do/lịch sử; không xóa entitlement để biểu diễn unpublish.

## 8. Nội dung học và tệp

Khóa gồm các chương, chương gồm các bài có thứ tự. Bài có nội dung văn bản/video và tài liệu đính kèm phù hợp phạm vi. Thứ tự thuộc đúng cha; chuyển/sắp xếp không được làm bài thuộc nhầm khóa.

Video và tài liệu là nội dung private. Trước khi trả nội dung hoặc URL truy cập có hạn, kiểm tài khoản, grant, trạng thái khóa và lesson/asset thuộc revision được phục vụ. Không có URL công khai cố định để bỏ qua quyền học. Không preview video, HLS hay transcoding trong MVP.

Lưu tham chiếu object key/version và metadata cần kiểm chứng tệp. Thay bytes nội dung tạo object/version mới; không ghi đè hoặc xóa tệp còn được revision lịch sử cần giữ tham chiếu. Archive chương/bài/asset không được phá nội dung đã cấp quyền. Không có cơ chế tự động dọn tệp khi chưa duyệt chính sách retention.

## 9. Ghi danh và quyền học

Enrollment ghi nhận một người tham gia một khóa; grant ghi nguồn cấp quyền paid/free và trạng thái quyền hiện hành. Một cặp user/course không tạo enrollment trùng; một enrollment có grant hiện hành duy nhất. Ghi danh thành công phải có grant hợp lệ, không suy quyền từ order hoặc payment redirect.

**Free:** server kiểm giá hiệu lực bằng0 và khóa được đăng ký; tạo enrollment/grant source=free và audit trong cùng đơn vị xử lý. Không tạo order0, payment giả hoặc revenue allocation. Nhấn đăng ký lặp không nhân quyền. Grant revoked không được tự restore bằng đăng ký lại.

**Paid:** chỉ cấp từ giao dịch đã backend xác minh, đủ điều kiện và được chọn settlement cho đúng order/user/course. Trạng thái success của một attempt chưa đủ nếu đó là giao dịch trùng/muộn hoặc chưa đối soát.

**Revoke:** Admin cập nhật revoked_at, revoked_by, **revocation_reason** trên **enrollment_grants**, ghi lịch sử. Không đặt vòng đời revoke ở enrollments. **Restore:** khôi phục chính grant đó, giữ grant ID, nguồn paid/free, payment và thời điểm cấp ban đầu; lưu actor/time/reason/diff của lần restore trong audit. Không tạo grant mới hoặc yêu cầu mua lại chỉ để restore.

Giữ progress, enrollment và toàn bộ lịch sử revoke/restore. Quyền học dựa grant hiện hành, độc lập role; vẫn phải tuân kiểm soát account/course khi phục vụ request.

## 10. Đơn hàng, thanh toán và đối soát

1. Checkout kiểm người dùng, khóa bán được, tự mua khóa mình, grant hiện có và giá ở server. Tạo order một khóa với mã/khóa chống lặp, snapshot tiêu đề, Instructor thụ hưởng, revision lúc mua, list_price, discount_amount, amount, VND và expires_at30phút.
2. Mỗi lần thử cổng thanh toán được lưu riêng. Giữ request/order/transaction identity theo phạm vi provider, environment và merchant; không dùng retry để tạo thu tiền trùng.
3. Nhận webhook/callback/query, lưu bản tin/chứng cứ cần thiết, kiểm chữ ký, merchant, environment, identity, amount và currency. Browser redirect không là bằng chứng để cấp quyền.
4. Delivery lặp hoặc nhiều delivery cho cùng giao dịch không được cấp quyền, settlement hoặc ghi doanh thu hai lần. Cùng idempotency key nhưng khác nội dung là xung đột, không coi là retry thành công.
5. Thành công đúng hạn và đủ điều kiện: chọn đúng một winning payment cho order, ghi settlement/quyền/audit nhất quán. Payment thất bại không cấp quyền; unknown giữ trạng thái cần xác minh, không tự coi failed.
6. **OD-04B: success sau khi đơn hết hạn bắt buộc Admin đối soát. Không tự tạo enrollment/grant/allocation hoặc tự tất toán chỉ dựa thông báo muộn. Không ngoại lệ auto-settle chỉ vì provider_paid_at được báo trước deadline.**
7. Admin xem order, kết quả cổng, thời hạn, quyền đã có và các giao dịch khác, rồi ghi kết luận cùng người xử lý/thời điểm/kết quả/chứng cứ. Nếu quyết định cho settlement hợp lệ, vẫn kiểm lại chống trùng/ownership/tiền trong cùng transaction. Không tự cấp lần hai khi đã có quyền hoặc winner.
8. Giao dịch thu tiền thật nhưng trùng/muộn vẫn được bảo toàn và đối soát; không xóa fact để làm báo cáo đẹp. Không bổ sung quy trình yêu cầu hoàn tiền trong hệ thống MVP.

Order history dùng snapshot lúc mua, không title/price draft hiện tại. Đơn hết hạn không đồng nghĩa cổng chắc chắn chưa thu tiền. Không hủy attempt còn unknown chỉ để tạo đơn mới. Mọi thao tác tiền/quyền phải có transaction và phục hồi khi callback/job lặp hoặc tiến trình gián đoạn.

## 11. Học tập và tiến độ

Người có grant học theo revision công khai hiện hành theo TD-08; grant/order giữ revision lịch sử tại thời điểm cấp/mua nhưng không mặc định pin toàn bộ việc học vào revision mua.

Tiến độ theo enrollment + lesson identity. Ghi lần truy cập, vị trí video gần nhất và mốc hoàn thành/revision tương ứng. Heartbeat/video watched không tự đánh dấu hoàn thành. Chỉ thao tác chủ động của người học cập nhật trạng thái hoàn thành; request phải thuộc đúng người/khóa/bài/revision có quyền.

Sửa nhỏ cùng bản chất giữ lesson ID và progress. Thay đổi bản chất bài tạo lesson ID mới, không nhận completion của bài cũ. Không xóa progress bài cũ khi curriculum đổi. Tab/player gửi revision đã cũ phải tải lại trước khi ghi tiến độ.

Tỷ lệ hoàn thành = số bài đã hoàn thành thuộc tập bài của revision hiện hành / tổng số bài trong tập đó ×100. Không tính draft hoặc bài đã loại khỏi revision; không lưu phần trăm như dữ liệu nhập độc lập. Khi tập bài thay đổi, tỷ lệ có thể thay đổi dù lịch sử hoàn thành vẫn được giữ. Trường hợp chưa có bài không chia cho0 và không suy thành hoàn thành khóa. Không cấp chứng chỉ MVP.

## 12. Review, rating và báo cáo vi phạm

- Paid/free learner đã bắt đầu học, có started_at và grant không revoked được tạo/sửa review của mình. Một review cho mỗi enrollment; rating nguyên1–5, comment gắn review.
- Khi grant bị revoke, không tạo/sửa review; review cũ vẫn hiển thị nếu chưa bị moderation ẩn/xóa. Owner sửa không tự gỡ hidden do Admin đặt.
- Review bị xóa mềm/ẩn không tính vào tập rating công khai tương ứng. Điểm trung bình và số lượng được tính từ các review hợp lệ, không bình quân các trung bình không trọng số.
- Người dùng báo cáo review vi phạm; lưu review, người gửi, lý do, trạng thái và kết quả xử lý. Admin xem xét, ghi người/thời điểm/kết luận, giữ lịch sử và chứng cứ cần thiết.
- Đây là nhận xét gắn đánh giá khóa học, không mở rộng thành threaded comments, Q&A hoặc mạng xã hội.

## 13. Ghi nhận và phân chia doanh thu

Chỉ ghi nhận allocation cho giao dịch hợp lệ đã settlement; tối đa một allocation/payment. Free enrollment không sinh allocation. Snapshot policy/version/rate/basis/shares/rounding_delta/eligible_at để thay chính sách tương lai không tính lại quá khứ. Chính sách toàn cục không có hai tỷ lệ chồng lấn hiệu lực.

Gọi B là số tiền thực làm cơ sở chia sau giảm giá, trước phí cổng; r=0.700000 theo policy hiện tại:

- Instructor = half_up(B×r), làm tròn nguyên đồng.
- Platform = B−Instructor.
- rounding_delta = Instructor−B×r.
- Instructor+Platform=B chính xác; không làm tròn hai phần độc lập.

Ví dụ B=5đ: Instructor4đ, Platform1đ, delta0.5đ. B=1đ: Instructor1đ, Platform0đ, delta0.3đ. Rate/delta là giá trị chính xác; dùng decimal, không float. Quy ước kỹ thuật TD: tiền DECIMAL(19,2) nhưng phải nguyên đồng, rate DECIMAL(9,6), delta DECIMAL(19,6).

Platform chịu phí gateway. Phí chưa biết là NULL; doanh thu ròng sau phí chưa xác định không được trình bày như đã biết phí0. Xác nhận phí bằng adjustment loại **gateway_fee_confirmation**, kể cả khi phí bằng0. Không sửa allocation cũ. Điều chỉnh có actor phê duyệt, thời điểm, lý do và bằng chứng; reversal đối dấu chính xác các delta bản gốc, không tự tính lại theo policy mới.

Phí không được vừa trừ vào phần chia Instructor vừa trừ lại ở Platform. Báo cáo tách basis thu, phần Instructor, phần Platform trước phí, phí đã xác nhận và phần Platform ròng. Financial adjustment không tự cấp quyền hoàn tiền hoặc revoke học.

## 14. Số dư và chi trả Instructor

Phân biệt doanh thu đã ghi nhận, khoản chưa đủ7ngày, khoản đủ hạn, khoản đang reserve cho payout và khoản đã chuyển thành công. Không coi tổng doanh thu là tiền có thể chi ngay.

Theo Instructor/currency/environment tại thời điểm xét:

- E: tổng phần Instructor từ allocations hợp lệ; D: tổng điều chỉnh Instructor đã có hiệu lực.
- P: tổng items thuộc payout thành công; R: tổng items của requested/processing/unknown.
- N=E+D−P: nghĩa vụ còn lại; không che số âm bằng0 trên báo cáo.
- Mỗi allocation có phần còn lại w=earning đã điều chỉnh−paid−reserved. T là tổng phần còn lại đủ hạn. Khả dụng A=max(0,min(N−R,T)) với điều kiện không có ngoại lệ tài chính chưa xử lý chặn chi.
- Mỗi item dương, không vượt phần đủ hạn còn lại; tổng items bằng payout.amount và không vượt A. Các writer tiền phải serialize cùng Instructor và đọc lại số dư mới trong transaction.

**Luồng:** Admin tạo payout nội bộ → nhập/xác minh ngân hàng nhận → reserve allocation portions → cùng Admin duyệt → chuyển khoản ngoài hệ thống → cùng Admin ghi và xác nhận kết quả/chứng từ. Trường hợp phải đổi người phụ trách áp dụng [FR-110, BR02](use-cases/FR-110.md). Có created_by, assigned_admin_id, approved_at, confirmed_by/at, paid_at, reference và audit các hành động. Không yêu cầu Maker–Checker hai người; không instructor withdrawal module.

Cho phép partial payout: một allocation chi qua nhiều đợt nhưng không vượt tổng khả dụng. Một cặp payout/allocation không trùng. Snapshot tài khoản nhận được mã hóa và gắn payout; thay thông tin cho lần sau không sửa chứng từ lần trước. Giới hạn quyền xem dữ liệu ngân hàng và proof.

Trạng thái payout: requested, processing, unknown, succeeded, failed, cancelled. Unknown vẫn giữ reservation vì có thể đã chuyển. Chỉ nhả reservation khi chắc chắn chưa chuyển/đã hủy hợp lệ. Không xóa items khi thất bại; suy reservation từ trạng thái payout. Khi succeeded, khoản chuyển từ reserved sang paid, không trừ hai lần.

Nếu phát hiện đã chuyển sau khi trước đó ghi failed/cancelled: giữ bằng chứng, dừng chi thêm liên quan và đối soát để phản ánh khoản chi thật có audit; không tạo payout thay thế để che lịch sử. Số âm cần hiển thị và xử lý, không tự cấn trừ hoặc tự hoàn tiền. Mã ngân hàng và proof phải được đối chiếu để tránh xác nhận hoặc chuyển hai lần.

## 15. Quản trị, lịch sử và bảo mật

Admin quản lý người dùng, khóa/danh mục, duyệt nội dung, đơn/giao dịch, quyền học, review/report, doanh thu/policy và payout trong phạm vi MVP. Dashboard là tổng hợp từ dữ liệu nguồn, phân biệt lượt enrollment và người học duy nhất; không cộng tiền lặp do join nhiều attempts/items/adjustments.

Các sự kiện cần audit: đổi role, lock/unlock, block/unblock course, submit/approve/reject/publish/unpublish, cấp/revoke/restore grant, settlement/reconciliation, policy/adjustment, từng bước payout và moderation. Log có actor hoặc nguồn hệ thống phù hợp, thời điểm, đối tượng, hành động/kết quả, lý do/chứng cứ khi cần và khóa chống lặp. Domain update và audit quan trọng phải nhất quán; heartbeat không cần audit như completion.

Theo TD-07: soft-delete users/courses/reviews; archive sections/lessons/assets; giữ revisions và facts tài chính/audit. FK lịch sử RESTRICT; ngoại lệ session có thể CASCADE khi xóa user vật lý hợp lệ. Không xóa cứng dữ liệu đang referenced, không cascade mất quyền/tiền/progress; không giải phóng email soft-deleted.

Không auto-delete/anonymize/GC trong MVP, không tự đặt thời hạn giữ dữ liệu. Bảo vệ mật khẩu, token, bank snapshot, private media, webhook payload và audit; không log secret hoặc trả dữ liệu người khác. Truy vấn tham số hóa, input/sort allowlist, kiểm authorization server-side; các thao tác nhạy cảm phải kiểm lại dưới lock. Không gọi ngân hàng/cổng/S3 trong transaction có thể retry rồi nhân side effect.

## 16. Các chức năng không triển khai

Không certificates; không instructor applications; không threaded discussion/Q&A nhiều cấp; không social/favorites/dynamic recommendations/banner management; không video preview/HLS/transcoding; không Sanctum/API token; không refund request; không multi-role; không giỏ hàng/order nhiều khóa; không automatic sale scheduling; không bank transfer API tự động; không auto purge/anonymization. Mở rộng chỉ khi có quyết định mới của chủ dự án.

## 17. Chi tiết chưa được phép tự suy đoán

OD-01–13 đã chốt. Điều kiện đổi vai trò và bàn giao lệnh chi đã được chốt tại [FR-80, BR02 và BR03](use-cases/FR-80.md) và [FR-110, BR02](use-cases/FR-110.md).

Các chi tiết còn lại cần được làm rõ từ chủ dự án hoặc hợp đồng nhà cung cấp nếu chưa có căn cứ gồm giới hạn tiền/payload/chữ ký merchant thực tế, thời hạn signed URL/session/reset-token, chuẩn chứng từ và reference ngân hàng, tiêu chí định lượng preflight khóa học, giới hạn cây danh mục và quy tắc cụ thể sửa lỗi payout/đối soát ngoài hệ thống.

Đây không phải quyền tự chọn tham số hay thêm chức năng. Không lấy diagram cũ, ví dụ UI hoặc đề xuất audit chưa duyệt làm phê duyệt cho các chi tiết còn thiếu. Những lựa chọn không ảnh hưởng nghiệp vụ có thể quyết định ở thiết kế kỹ thuật và ghi rõ căn cứ.

## 18. Tiêu chí kiểm chứng khi được phép triển khai

| Nhóm | Kết quả nghiệp vụ cần chứng minh |
| --- | --- |
| Auth/role | Email unique cả soft-delete; role đơn; locked không bypass session; đổi vai trò giữ quyền và tuân thủ FR-80. |
| Course | Pending không sửa public; reject giữ public cũ; mọi public content change qua approval; không withdrawal. |
| Free/access | Retry chỉ một enrollment/grant; không payment0; revoke/restore cùng grant, giữ progress. |
| Payment | Wrong signature/amount/owner không grant; callbacks trùng không nhân tiền/quyền; mọi success muộn manual reconciliation. |
| Money | Basis bằng tổng chia; half-up/remainder đúng; unknown fee khác confirmed0; policy mới không đổi lịch sử. |
| Payout | Reserve đồng thời không chi vượt; partial cộng đúng; unknown giữ R; một Admin phụ trách, bàn giao theo FR-110; proof/reference chống trùng. |
| Learning/review | Manual completion; stale revision bị từ chối; % derived; free started được review; revoked không viết/sửa. |
| History/security | Không xóa historical references; dữ liệu private có access control; audit đủ actor/time/action và không nhân do retry. |

Các tiêu chí này là yêu cầu nghiệm thu tương lai, không phải kết quả test đã chạy. Mọi thay đổi nghiệp vụ sau tài liệu này cần chủ dự án phê duyệt và cập nhật ngay tại file này; không tạo lại nhiều bản nghiệp vụ có thẩm quyền cạnh tranh.
