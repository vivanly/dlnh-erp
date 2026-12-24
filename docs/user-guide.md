# Hướng dẫn sử dụng DLNH ERP

**Tài liệu thao tác theo vai trò · Phiên bản 1.9 · Rà soát luồng theo code ngày 24/12/2026**

Tài liệu này mô tả cách sử dụng các màn hình nghiệp vụ đang có trong ứng dụng: chuẩn bị danh mục, mua hàng, nhận hàng, kiểm soát chất lượng, bán hàng, lập kế hoạch, sản xuất, nhập kho, giao hàng, điều chỉnh tồn và truy xuất. Tên menu, nút và trường được đối chiếu với giao diện, routes và xử lý hiện tại.

Mục **Hướng dẫn** trên từng màn hình trích các bước liên quan từ cẩm nang này. Hướng dẫn theo menu chỉ là phần tham chiếu nhanh; trạng thái hồ sơ và quyền tài khoản quyết định thao tác nào thực hiện được.

> **Lưu ý về quyền:** Chỉ đăng nhập bằng tài khoản được cấp. Màn hình và nút thao tác phụ thuộc phòng ban/chức danh; máy chủ kiểm tra quyền khi lưu, duyệt hoặc xuất kho. Menu **Nhân sự** chỉ hiện với IT; controller cho phép Ban Giám Đốc truy cập một số trang đọc ở chế độ chỉ đọc. Danh sách **Phòng ban** có thể xem sau khi đăng nhập, nhưng IT mới được quản lý dữ liệu; Ban Giám Đốc chỉ được truy cập một số trang GET an toàn. Hệ thống hiện không có luồng đăng ký công khai.

## Mục lục

- Sơ đồ chức năng nghiệp vụ và luồng bàn giao
1. Bắt đầu và đọc trạng thái
2. Vai trò và menu
3. Chuẩn bị danh mục
4. Mua hàng và nhận hàng
5. Kiểm tra chất lượng lô nhà cung cấp
6. Lập đơn bán và xử lý đơn hàng
7. BOM, MRP và duyệt kế hoạch
8. Lệnh sản xuất và nhập thành phẩm
9. Nhãn, đóng gói và giao hàng
10. Tồn kho, truy xuất và quản trị
11. Xử lý tình huống thường gặp
12. Danh sách kiểm tra bàn giao công việc

## Sơ đồ chức năng nghiệp vụ

Sơ đồ dưới đây tóm tắt nhiệm vụ chính và điểm bàn giao giữa các bộ phận trong các luồng mua hàng, bán hàng và sản xuất. Chi tiết thao tác nằm tại các mục tương ứng bên dưới.

![Sơ đồ tổng quan chức năng nghiệp vụ DLNH ERP](/images/erp-business-workflow.svg)

Trên màn hình nhỏ, vuốt ngang trên sơ đồ để xem đầy đủ các bộ phận và mũi tên bàn giao.

**Phân biệt trách nhiệm:** DLT, NL, PL, TD và BB nhận qua phiếu nhập tạm: Kho lập phiếu (ghi số lô NSX, NSX và HSD riêng cho từng lô DLT) → QC kiểm tra cảm quan, rồi kiểm nghiệm nếu cần → nếu có phần không đạt, Kinh doanh quyết định trả hay nhận phần đạt → Kho lập phiếu nhập chính thức cho các lô QC đạt. Luồng vật tư này không yêu cầu COA hoặc bước QA. Lô sản phẩm mua ngoài dùng `SupplierBatch` là quy trình riêng: Kho ghi thông tin lô và COA → QC kiểm nghiệm → QA thẩm tra COA, ban hành lô. Với thành phẩm sản xuất nội bộ, QA gán số lô trước khi chạy; sau khi nhập kho, QC ghi PKN và duyệt phiếu, rồi QA rà soát và ban hành. IT hỗ trợ hệ thống, không thay người có trách nhiệm nghiệp vụ để phê duyệt.

## 1. Bắt đầu và đọc trạng thái

1. Đăng nhập bằng tài khoản cá nhân được cấp. Tài khoản phải còn hiệu lực và được gán phòng ban/chức danh phù hợp.
2. Từ thanh điều hướng bên trái, mở nhóm công việc rồi chọn màn hình cần xử lý. Chọn **Tổng quan** để quay về dashboard.
3. Trên màn danh sách, dùng ô tìm kiếm và bộ lọc trạng thái để thu hẹp kết quả. Mở một mã đơn/mã lệnh để xem chi tiết trước khi thực hiện nghiệp vụ.
4. Sau khi lưu hoặc duyệt, đọc thông báo thành công/lỗi và kiểm tra lại trạng thái mới. Lỗi xác thực thường được hiển thị ngay trên màn hình; sửa trường được nêu rồi gửi lại.
5. Sử dụng các bộ lọc và phân trang để tìm hồ sơ cũ. Mã đơn, mã lô và mã lệnh là các thông tin tra cứu hữu ích nhất.

Nút **Thông báo** trên thanh đầu trang tổng hợp các việc đang chờ theo quyền và dẫn tới màn hình xử lý. Mở chuông để xem các nhóm việc và chọn một nhóm để đi thẳng tới danh sách cần xử lý. QA có thể nhận việc gán lô; Sản xuất nhận việc đóng hàng theo đơn đã được phân lô; Kế hoạch nhận việc điều xe sau khi Sản xuất xác nhận đóng; Kho nhận việc lô tạm chờ QC, phiếu trả NCC chờ giao, lệnh chờ xuất nguyên liệu hoặc xác nhận gửi đơn đã có xe. Các nhóm và số lượng hiển thị tùy quyền, trạng thái và dữ liệu hiện có. Số trên chuông là tổng lượt việc của các nhóm, không nhất thiết là số hồ sơ duy nhất. Chuông hiện không lưu lịch sử thông báo hoặc trạng thái đã đọc/chưa đọc. Nếu tải lỗi, mở lại chuông hoặc tải lại trang; không coi số trên chuông là chứng từ hay thao tác đã được lưu.

### Trạng thái cần phân biệt

- **Nháp / Draft:** hồ sơ chưa gửi duyệt; có thể còn chỉnh sửa.
- **Chờ duyệt / Pending:** đang nằm trong hàng đợi của người có quyền phê duyệt.
- **Bị từ chối / Rejected:** xem lý do, sửa hồ sơ nếu được phép rồi gửi lại.
- **Đã duyệt:** cho phép bước nghiệp vụ kế tiếp; không đồng nghĩa với đã nhập kho hoặc đã giao hàng.
- **Chờ QC:** lô chưa được phép sử dụng cho đến khi quy trình QC xác nhận đạt.
- **Đã đóng hàng:** Sản xuất ghi nhận lượng đóng theo đơn (riêng DLT do Kho đóng); chưa phải đã gửi và chưa trừ tồn.
- **Hoàn thành:** bước cuối tương ứng đã được chốt. Kiểm tra hồ sơ và số lượng trước khi coi là hoàn tất.

## 2. Vai trò và menu

Menu có thể thay đổi theo quyền. Bảng dưới đây mô tả nơi thường bắt đầu công việc, không thay thế ma trận phân quyền do doanh nghiệp ban hành.

| Nhóm người dùng | Menu và công việc chính |
|---|---|
| Ban Giám Đốc / người duyệt | Duyệt đơn mua, duyệt đơn bán, duyệt kế hoạch sản xuất bù/tháng và BOM theo quyền tài khoản. Hàng đợi chỉ thao tác được khi controller xác nhận quyền; menu có thể không hiện đồng nhất với quyền được cấp. |
| Kinh doanh | Quản lý khách hàng, nhà cung cấp, đơn bán và đơn mua; theo dõi trạng thái và phản hồi từ bước duyệt. |
| QA | Quản lý danh mục sản phẩm; sau khi QC duyệt PKN thành phẩm, rà soát hồ sơ và ban hành lô; xử lý COA cho luồng lô NCC riêng; gán số lô thành phẩm cho lệnh sản xuất đã duyệt trước khi sản xuất. QA không thay Kho nhập dữ liệu lô và không chọn lô giao cho đơn bán. |
| Kế hoạch | Gom nhu cầu thiếu theo sản phẩm để lập kế hoạch sản xuất bù; lập kế hoạch sản xuất tháng; nhập sản lượng tháng thủ công; quản lý BOM. MRP là màn tính dựa trên BOM sản phẩm đã duyệt. |
| Sản xuất | Tiếp nhận lệnh, yêu cầu cấp nhãn theo QCĐG, xác nhận đóng gói nhãn theo lệnh, chốt sản lượng và nguyên liệu trả; sau khi Kho phân lô, đóng hàng theo từng đơn bán và lượng giao của đợt. |
| Người được cấp quyền in nhãn | In nhãn theo yêu cầu sản xuất; tại **Quản lý nhãn**, theo dõi tồn và ghi nhận nhãn cấp/trả; quyền do quản trị cấp. |
| Kho | Nhận đơn mua, lập phiếu tiếp nhận tạm; nhập riêng số lượng, số lô NSX, NSX và HSD của từng DLT; nhập tồn chính thức sau khi QC đạt; chọn lô thành phẩm theo gợi ý FEFO, xuất nguyên liệu, xác nhận gửi các đơn đã được đóng và phân xe. Đơn DLT vẫn do Kho đóng theo lô nguyên liệu. |
| QC | Kiểm tra cảm quan trước và kiểm nghiệm sau (nếu cần) cho từng lô vật tư; ghi số lượng không đạt để Kinh doanh quyết định. Với thành phẩm, lập PKN và duyệt phiếu; QA ban hành lô thành phẩm riêng sau đó. |
| IT / Quản trị kỹ thuật | Tạo/cấp và quản lý tài khoản, quản lý dữ liệu phòng ban; menu Nhân sự chỉ hiện với IT. Controller vẫn cho phép Ban Giám Đốc truy cập một số trang GET ở chế độ chỉ đọc. IT có thể hỗ trợ một số màn hình theo controller nhưng **không phải một bước phê duyệt nghiệp vụ**. |

Trong menu **Kho**, các chức năng được nhóm theo luồng: **Mua hàng** (nhận và trả nhà cung cấp), **Sản xuất** (xuất/nhận lại nguyên liệu và nhập thành phẩm), **Đơn bán** (kiểm tra tồn, xuất và giao hàng), và **Tồn kho** (tra cứu tồn).

> Đây là mô tả nhóm công việc, không phải bảng cấp quyền. Controller có thể cho phép Giám đốc/Kế hoạch/IT theo từng thao tác; menu sidebar hiện tại có một số mục (đặc biệt BOM) không hiển thị cho mọi tài khoản được controller cho phép. Nếu không thấy mục, xác nhận quyền và URL với quản trị hệ thống; không suy ra rằng chức năng đã bị vô hiệu.

## 3. Chuẩn bị danh mục

Chỉ người được giao quản lý dữ liệu chuẩn mới nên tạo hoặc sửa danh mục. Dữ liệu sai có thể ảnh hưởng đơn hàng, định mức, quy đổi và tồn kho.

### 3.1. Sản phẩm / dược liệu

1. Mở **QA → Danh mục → Sản phẩm**. Danh sách tên màn hình là **Quản lý Danh mục Dược liệu / Hàng hóa**. Có thể tìm theo tên sản phẩm hoặc lọc theo phân loại. Người dùng đăng nhập có thể xem danh sách; chỉ QA và IT được thêm, sửa, xóa, import hoặc export.
2. Chọn **Thêm sản phẩm mới**. Biểu mẫu mở ngay trên danh sách. Trường có dấu `*` là bắt buộc: **Phân loại**, **Mã hàng (SKU)** và **Tên hàng hóa**. Mã hàng phải duy nhất; tên hàng hóa là tên chính dùng để nhận diện sản phẩm.
3. Chọn đúng phân loại: **DL** (Dược Liệu), **DLSC** (Dược Liệu Sơ Chế), **VTCT** (Vị Thuốc Cổ Truyền), **VT** (Vị Thuốc), **TCT** (Thuốc Cổ Truyền) hoặc **TPCN** (Thực Phẩm Chức Năng). Phân loại ảnh hưởng cách sản phẩm được chọn trong các luồng đơn hàng và sản xuất; không chọn theo tên gọi gần giống.
4. Điền các trường tùy chọn theo hồ sơ đã được xác nhận: **Đơn vị tính**, **Nguồn gốc**, **Dược liệu thô nguồn** (nếu cần liên kết), **Bộ phận dùng**, **Phương pháp chế biến (PPCB)**, **Tên khoa học**, **Mã GTIN**, **Tài liệu tham khảo tên khoa học** và **Ghi chú**. Không nhập GTIN hoặc PPCB chưa được xác minh.
5. Chọn **Lưu sản phẩm**. Khi lưu thành công, hệ thống quay về danh sách và báo kết quả. Nếu SKU hoặc GTIN bị trùng, hoặc trường bắt buộc chưa hợp lệ, biểu mẫu hiển thị lỗi; sửa lỗi rồi lưu lại. Không tạo mã khác chỉ để né trùng khi đó là cùng một sản phẩm.
6. Để nhập hàng loạt, chọn **Import Excel**. Tệp được chấp nhận là `.xlsx`, `.xls` hoặc `.csv`, tối đa 2 MB. Dòng đầu phải có tên cột theo mẫu trên màn hình; ba cột bắt buộc là `phan_loai`, `ma_hang_sku`, `ten_hang_hoa`. Các cột tùy chọn gồm `dvt`, `nguon_goc`, `bo_phan_dung`, `ma_ppcb`, `ten_khoa_hoc`, `ghi_chu`, `gtin` và `tai_lieu_tham_khao`. Hệ thống bỏ qua dòng trống; dòng lỗi được báo theo số dòng và không ngăn các dòng hợp lệ được import. Kiểm tra kết quả và sửa các dòng bị bỏ qua trước khi import lại.
7. Chọn **Export Excel** để tải danh sách. Trước khi xuất, có thể tìm theo tên và lọc theo phân loại; file xuất theo điều kiện lọc hiện tại. Chỉ dùng file export làm dữ liệu đầu vào sau khi đã kiểm tra lại mã và phân loại.

### 3.2. Khách hàng

1. Mở **Kinh doanh → Khách hàng**. Có thể tìm theo mã, tên, số điện thoại hoặc địa chỉ và lọc **Đang hoạt động / Không hoạt động**.
2. Chọn **Thêm khách hàng mới** để mở biểu mẫu.
3. Nhập **Mã khách hàng**, **Tên khách hàng / Đơn vị** và **Phân loại**; cả ba trường đều bắt buộc. Giấy phép kinh doanh, điện thoại, địa chỉ, email và ghi chú là thông tin bổ sung.
4. Chọn **Lưu khách hàng**. Nếu hệ thống báo trường thiếu hoặc mã đã được dùng, sửa theo thông báo rồi lưu lại.
5. Khi lập đơn bán, chọn đúng khách hàng và đối chiếu thông tin liên hệ/địa chỉ giao hàng với yêu cầu thực tế.
6. Khi khách không còn giao dịch, tại danh sách chọn **Ngưng dùng** thay vì xóa. Có thể lọc trạng thái rồi chọn **Kích hoạt** để dùng lại. Chỉ tài khoản có quyền quản lý mới thấy thao tác thêm/sửa/ngưng dùng.

### 3.3. Nhà cung cấp

1. Mở **Kinh doanh → Nhà cung cấp**. Có thể tìm theo tên, mã, điện thoại, email hoặc người liên hệ và lọc trạng thái hoạt động.
2. Chọn **Thêm mới Nhà Cung Cấp** để mở biểu mẫu.
3. Nhập **Mã NCC** và **Tên NCC** (bắt buộc); bổ sung điện thoại, email, địa chỉ, người liên hệ và ghi chú nếu có.
4. Chọn **Lưu nhà cung cấp** trong cửa sổ thêm mới. Nếu dùng trang tạo riêng, nút lưu có thể ghi **Lưu lại**. Sửa các lỗi được hiển thị trước khi gửi lại.
5. Khi ngừng giao dịch, chọn **Ngưng dùng** thay vì xóa. NCC không hoạt động không được chọn cho PO mới; lịch sử PO cũ vẫn được giữ. Có thể lọc trạng thái rồi chọn **Kích hoạt** để sử dụng lại.

### 3.4. PPCB và hồ sơ liên quan

1. Mở **QA → Danh mục → Phương pháp chế biến (PPCB)**; tìm theo mã, tên hoặc chi tiết để tránh tạo trùng.
2. QA hoặc IT chọn **Thêm mới PPCB**, nhập **Mã PPCB** duy nhất và **Tên PPCB**; bổ sung chi tiết và ghi chú theo hồ sơ đã được xác nhận, rồi lưu.
3. Dùng thao tác sửa trên dòng để cập nhật khi được phân công; kiểm tra sản phẩm và các đơn đang sử dụng trước khi xóa.
4. Có thể **Import Excel** theo mẫu của màn hình hoặc **Export Excel** theo bộ lọc. Tệp import hỗ trợ XLSX, XLS, CSV tối đa 2 MB; kiểm tra thông báo các dòng bị bỏ qua.
5. PPCB được chọn trên sản phẩm và một số dòng đơn bán/kế hoạch; không tự suy đoán quy trình từ tên gần giống.

### 3.5. Dược liệu thô, nguyên liệu, phụ liệu, tá dược và bao bì

1. Mở **QA → Danh mục** rồi chọn **Dược liệu thô**, **Nguyên liệu**, **Phụ liệu**, **Tá dược** hoặc **Bao bì**. Mỗi màn hình có bộ trường và quyền thao tác riêng; dùng đúng biểu mẫu và mẫu import của loại hàng đó.
2. Tìm theo tên/mã hàng. Chỉ sửa/xóa danh mục khi được giao quản lý dữ liệu chuẩn; trước khi import, kiểm tra tên cột, đơn vị và mã hàng theo hướng dẫn ngay trên màn hình.
3. Dược liệu thô, nguyên liệu, phụ liệu, tá dược, bao bì và sản phẩm khác có thể được chọn làm thành phần BOM. Mỗi loại hàng có danh mục và tồn riêng. Đơn vị của vật tư phải trùng đơn vị gốc đã khai báo trên danh mục.
4. Không chỉnh số tồn bằng cách sửa danh mục. Dược liệu thô, nguyên liệu/phụ liệu, tá dược và bao bì được theo dõi qua phiếu nhận/QC và giao dịch kho. Nguyên liệu/phụ liệu, tá dược và bao bì theo dõi tồn tổng; dược liệu thô cần số lô, ngày sản xuất, hạn dùng và COA trước khi QC duyệt nhập tồn.

### 3.6. Hồ sơ, tiêu chuẩn và bảo quản sản phẩm

- **SCB/SĐK sản phẩm**: mở **QA → SCB/SĐK sản phẩm**, tìm theo sản phẩm hoặc số hồ sơ. QA/IT thêm hồ sơ bằng cách chọn sản phẩm, loại hồ sơ, loại hình/cơ quan cấp, số và ngày cấp rồi lưu. GPNK chỉ được chọn cho sản phẩm có nguồn gốc Trung Quốc. Màn hình lưu thông tin hồ sơ, không có chức năng tải tệp hồ sơ.
- **Tiêu chuẩn chất lượng**: mở **QC → Tiêu chuẩn chất lượng**, tìm hoặc lọc theo sản phẩm/phân loại. QC/IT thêm tiêu chuẩn bằng cách chọn loại và sản phẩm, nhập loại tiêu chuẩn, chỉ tiêu, yêu cầu và phương pháp, rồi lưu.
- **Phương pháp bảo quản**: mở **QA → Phương pháp bảo quản**, tìm theo sản phẩm hoặc nội dung. QA/IT chọn sản phẩm, nhập phương pháp bảo quản và ghi chú nếu có, rồi lưu. Khi in nhãn, kiểm tra nội dung bảo quản trên biểu mẫu in; không mặc định hệ thống đã tự lấy đúng nội dung này.
- Chỉ nhập tài liệu và chỉ tiêu đã được bộ phận chất lượng/pháp chế xác nhận; giao diện không thay thế SOP và hồ sơ pháp lý gốc.

## 4. Mua hàng và nhận hàng

### 4.1. Lập đơn mua (Kinh doanh)

1. Mở **Kinh doanh → Đơn mua hàng**, chọn tạo đơn mới. Biểu mẫu mở ngay trên danh sách; chọn **Đóng** hoặc nhấn bên ngoài để tạm giữ nội dung, chọn **Hủy bỏ** để bỏ nội dung đang nhập.
2. Chọn **Loại hàng đặt mua**: **DLT** (Dược liệu thô), **NL** (Nguyên liệu), **PL** (Phụ liệu), **BB** (Bao bì) hoặc **TD** (Tá dược); nhập mã PO, nhà cung cấp, ngày đặt và ngày giao dự kiến nếu đã có.
3. Thêm từng dòng từ danh mục tương ứng. Trên biểu mẫu hiện tại, loại hàng được chọn áp dụng cho các dòng của PO; không đổi loại giữa các dòng. **Nguyên liệu** và **Phụ liệu** là hai danh mục và nhóm tồn riêng. Chọn đúng hàng hóa, nhập số lượng và đơn giá; đơn vị lấy theo danh mục.
4. Nhập thuế suất VAT (%) cho đơn, kể cả 0% nếu không có thuế; hệ thống tính tiền thuế và tổng thanh toán. Nhập ghi chú nếu cần và kiểm tra các số tiền.
5. Lưu PO, mở lại chi tiết, rà soát rồi gửi duyệt.
6. Theo dõi trạng thái ở danh sách đơn mua. Nếu bị từ chối, đọc lý do, sửa đơn khi ở trạng thái **Nháp** hoặc **Bị từ chối**, rồi gửi duyệt lại. Đơn đã gửi duyệt hoặc đã được duyệt không thể sửa bằng luồng hiện tại.
7. Trong chi tiết đơn, chọn **In đơn mua**, kiểm tra hàng hóa và số tiền rồi chọn **In / Lưu PDF**. Dùng Chrome hoặc Edge phiên bản mới để dòng chân trang nằm cuối mỗi trang.

### 4.2. Duyệt đơn mua (Ban Giám Đốc)

1. Mở **Ban Giám Đốc → Duyệt đơn mua**. Có thể lọc danh sách trạng thái **Chờ duyệt**.
2. Mở mã PO và kiểm tra NCC, ngày đặt/giao, từng sản phẩm, số lượng, đơn giá, thuế, tổng tiền và ghi chú.
3. Chọn **Phê Duyệt Đơn** nếu đồng ý.
4. Nếu không đồng ý, mở vùng **Từ Chối**, nhập **Lý do từ chối đơn hàng** (bắt buộc) rồi xác nhận. Người lập đơn cần nhận được lý do để sửa.
5. Duyệt PO chỉ cho phép theo dõi giao hàng; chưa ghi nhận hàng về kho.

### 4.3. Xác nhận hàng đến và tiếp nhận kho tạm

**Luồng vật tư/dược liệu thô theo danh mục kho**:

1. Mở **Kho → Tiếp nhận kho tạm vật tư**, tìm PO theo mã đơn/NCC và mở đúng đơn đã duyệt.
2. Chọn **Xác nhận đợt giao đến** khi hàng thực sự đến công ty. Khi PO chuyển sang trạng thái hàng đã đến, chọn **Lập phiếu nhập kho tạm** để mở form nổi lập phiếu tiếp nhận; dùng nút **Đóng** để quay lại danh sách.
3. Với từng dòng, đối chiếu **Còn xử lý** và nhập **SL không tiếp nhận** cho hàng trả ngay NCC; số lượng này vẫn chờ giao bổ sung, không chuyển QC hay cộng tồn. Với DLT, thêm một dòng lô cho mỗi số lô NSX; mỗi lô cần số lượng, số lô, NSX và HSD. Tổng lượng các lô phải bằng SL tiếp nhận và tổng nhận/trả không được vượt PO còn xử lý. NL, PL, TD và BB tiếp tục nhập tổng SL tiếp nhận theo lần giao. Các lần không tiếp nhận ghi nhận trước khi thay đổi này vẫn giữ cách xử lý cũ.
4. Chọn **Lập phiếu tiếp nhận tạm**. Mỗi DLT được tạo thành lô riêng; tất cả lô tự chuyển vào **QC → Dược liệu thô** chờ kiểm tra cảm quan, không cần thao tác đẩy từ danh sách kho tạm. NL, PL, TD và BB cũng tự chuyển vào hàng chờ cảm quan; các loại này được quản lý theo từng lần nhập.
5. QC ghi kết quả cảm quan riêng. Nếu không đạt, nhập số lượng không đạt và lý do; phần còn lại chờ Kinh doanh chọn trả cả lô hoặc giữ phần đạt. Phần đạt cảm quan được Kinh doanh giữ lại sẽ chuyển sang kiểm nghiệm.
6. Sau cảm quan đạt, QC chọn kết quả kiểm nghiệm hoặc **Không yêu cầu kiểm nghiệm**. Khi kiểm nghiệm không đạt, nhập lượng không đạt và lý do; Kinh doanh quyết định phần đạt tiếp tục nhập kho hay trả. Tại **Kho → Nhập kho vật tư QC đạt**, chọn các lô của cùng một PO để lập chung một phiếu nhập chính thức; các lô chưa chọn tiếp tục chờ nhập đợt sau. Mỗi lô vẫn ghi riêng số lượng, thông tin lô và kết quả QC. Luồng này không yêu cầu COA hoặc bước QA cho vật tư nhận qua phiếu nhập tạm.
7. Nếu mới nhận một phần PO, hệ thống để phần còn lại tiếp tục chờ giao. Khi nhà cung cấp giao tiếp, Kho xác nhận hàng đến lần nữa rồi lập phiếu cho phần **Còn xử lý**; không nhập vượt số dư PO.
8. Mở chi tiết PO, mục **Đối chiếu chứng từ của đơn mua** để xem các phiếu tiếp nhận tạm, phiếu nhập kho và phiếu trả NCC; phiếu từ chối toàn bộ khi tiếp nhận vẫn có trong danh sách phiếu tạm. Tại **Kho → Xem / in phiếu vật tư theo lô**, các lô phù hợp cùng phiếu được gom lại; chọn **Xem lô** để mở chi tiết. Trên phiếu nhập kho, kiểm tra bảng vật tư, số lượng và thông tin lô; chọn **Xem chi tiết** tại mục **Kiểm nghiệm & truy xuất** để đối chiếu QC theo số thứ tự từng dòng. **In phiếu** mặc định chỉ in chứng từ, bảng vật tư và khu vực ký; chọn **In kèm chi tiết QC & truy xuất** trước khi in nếu cần kèm kết quả QC, tiếp nhận tạm và thông tin truy xuất.

**Luồng phiếu nhận sản phẩm hiện hữu (nếu PO có dòng sản phẩm `product_id`)**: tại cùng danh sách, chọn **Lập phiếu nhập kho**. Nhập ngày nhận, số lượng hàng nhận đạt, lượng trả tại điểm nhận và lý do trả; lượng tạo lô chỉ là phần nhận đạt. Bản ghi nhập làm tăng sổ giao dịch kho, nhưng lô vẫn ở trạng thái chờ QA/QC và chưa được phân bổ/xuất cho đến khi QC đạt và QA duyệt COA. Không lập thêm phiếu nhập kho lần nữa cho cùng lượng hàng.

Trong chi tiết phiếu nhận sản phẩm mua ngoài, chọn **In phiếu** để in chứng từ nhập. Phiếu tiếp nhận tạm vật tư cũng có nút **In phiếu** trong trang chi tiết; đây không phải chứng từ nhập tồn chính thức.

### 4.4. Trả hàng nhà cung cấp (lô vật tư QC không đạt)

1. Khi QC ghi nhận hàng không đạt, Kinh doanh hoặc IT mở **Kho → Trả hàng nhà cung cấp**, chọn **Xử lý** ở dòng hàng tương ứng và chọn **Trả toàn bộ lô** hoặc **Nhận phần đạt · trả lỗi, chờ giao bù**; có thể mở chi tiết PO và quyết định tại lô đang chờ xử lý. Lựa chọn đầu trả cả phần đạt; lựa chọn sau chuyển phần đạt từ cảm quan sang kiểm nghiệm, hoặc từ kiểm nghiệm sang chờ Kho nhập tồn; phần lỗi chờ trả NCC. Nếu chỉ cần xem thông tin PO, hãy mở đúng PO trước khi chọn quyết định.
2. Kho dùng cùng nút **Xử lý** ở dòng hàng, mở **Lập phiếu trả hàng** và chọn đúng lô còn được trả. Với dược liệu thô đối chiếu số lô NCC; với nguyên liệu, phụ liệu, tá dược và bao bì đối chiếu đúng lần tiếp nhận/lô vật tư.
3. Nhập số lượng trả và lý do (bắt buộc); bổ sung số phiếu kiểm nghiệm và ngày kiểm nghiệm nếu có. Số trả không được vượt số lượng còn được trả của đúng lô.
4. Chọn lập đơn trả để tạo mã trả ở trạng thái **Chờ giao**. Lô QC không đạt chưa được cộng vào tồn sử dụng, nên không coi thao tác này là giao dịch trừ tồn khả dụng.
5. Các phiếu trả của cùng dòng hàng được liệt kê trong cửa sổ **Xử lý**. Kinh doanh phải chọn kết thúc phần trả hoặc chờ giao bổ sung cho từng phiếu trước khi Kho có thể xác nhận giao trả. Sau khi hàng thực sự được giao NCC, Kho dùng **Xác nhận đã giao trả** cho đúng từng phiếu. Sau mỗi thao tác, cửa sổ giữ vị trí và hiển thị kết quả để tiếp tục xử lý. Phiếu cũ chưa gắn dòng hàng được hiển thị riêng, không tự gộp; phiếu đã giao trước đây nhưng chưa có lựa chọn vẫn cần Kinh doanh bổ sung.
6. Nếu chờ giao bổ sung, sau khi trả hàng Kho theo dõi PO, xác nhận đợt giao mới và nhập tạm phần được giao bù; hàng giao bù tự chuyển qua QC cảm quan và kiểm nghiệm (nếu cần), sau đó Kho nhập tồn phần được giữ. Không có bước QA/COA trong luồng này. PO chỉ hoàn thành khi đủ số lượng đặt đã nhập chính thức hoặc giao trả theo lựa chọn kết thúc; hàng chưa giao không tự được đóng đơn.

## 5. Kiểm tra chất lượng lô nhà cung cấp

### 5.1. COA và quyết định QC

1. Với vật tư nhận qua phiếu nhập tạm, đi theo thứ tự **Kho nhập thông tin từng lô DLT → QC cảm quan → QC kiểm nghiệm (nếu cần) → Kinh doanh quyết định phần không đạt → Kho nhập tồn phần được giữ lại**. Các lô tự chuyển vào hàng chờ QC. Luồng này không có bước COA/QA.
2. Với lô sản phẩm mua từ nhà cung cấp, Kho nhập số lô, NSX, HSD và COA; QC ghi nhận kết quả kiểm nghiệm trước, sau đó QA đối soát COA và ban hành lô. Sổ giao dịch ghi nhận lượng hàng nhận đạt khi lập phiếu, nhưng lô chờ QA/QC chưa phải tồn khả dụng để phân bổ hoặc xuất. QC xử lý tại **QC → Kiểm nghiệm lô nhà cung cấp**; QA xử lý hồ sơ tại **QA → Thẩm tra COA**.
3. Hàng QC đạt nhưng chưa có phiếu nhập chính thức vẫn chưa phải tồn khả dụng. Hàng không đạt không được dùng; Kinh doanh quyết định trả hoặc giữ phần đạt theo bước QC bị lỗi.
4. Tài liệu COA/PKN chỉ mở được theo trạng thái đăng nhập và quyền truy cập của ứng dụng. Không tải hoặc chia sẻ hồ sơ ra ngoài phạm vi công việc.

### 5.2. PKN cho lô nội bộ

1. Mở **Kiểm tra chất lượng (QC) → Kiểm nghiệm và duyệt lô thành phẩm**, tìm theo mã lô hoặc sản phẩm. Trang hiển thị lô đã nhập kho đang chờ QC hoàn thiện PKN hoặc duyệt phiếu.
2. Đối chiếu sản phẩm, mã lô, NSX/HSD, giấy phép, tồn và lượng chờ nhập.
3. Nhập **Số PKN** và **Ngày ra phiếu**, tải lên tệp PKN dạng PDF/JPG/PNG.
4. Chọn **Ghi nhận kết quả đạt** hoặc **Ghi nhận kết quả không đạt** đúng theo kết quả thử nghiệm. Nếu kết quả đạt, QC thực hiện riêng **QC duyệt phiếu kiểm nghiệm**.
5. QA mở **QA → QA ban hành lô thành phẩm**, xem PKN và người QC duyệt; chỉ ban hành sau khi rà soát hồ sơ. Từ thời điểm QA ban hành, lô mới xuất hiện trong lựa chọn phân bổ của Kho. PKN đạt hoặc QC duyệt phiếu riêng lẻ chưa đủ để phân bổ.

### 5.3. QC vật tư theo lô nhập tạm

1. Mở **Kiểm tra chất lượng (QC) → Kiểm tra dược liệu thô (cảm quan, kiểm nghiệm nếu cần)** hoặc **Kiểm tra chất lượng (QC) → Kiểm tra nguyên liệu, phụ liệu, tá dược và bao bì**, chọn đúng loại hàng và lô đang chờ QC.
   Mọi tài khoản đã đăng nhập có thể xem danh sách và mở phiếu để in; chỉ QC và IT được ghi nhận kết quả. Kho cũng có thể vào **Kho → Xem / in phiếu vật tư theo lô**, chọn mã **Tiếp nhận tạm** hoặc lọc **Đã nhập kho** và chọn **Phiếu nhập kho**.
2. Chọn **Ghi nhận cảm quan** hoặc **Ghi nhận kiểm nghiệm** tại đúng lô để mở biểu mẫu nổi; dùng **Đóng** để quay lại danh sách. Chọn kết quả kiểm nghiệm là **Không yêu cầu** nếu không có phép thử; nếu có, chọn Đạt/Không đạt và nhập số phiếu, ngày, tệp kết quả. Khi form báo lỗi, chọn lại tệp kiểm nghiệm nếu có.
3. Nếu cảm quan hoặc kiểm nghiệm không đạt, nhập riêng số lượng không đạt và lý do. Lô chuyển Kinh doanh; chọn nhận phần đạt để đưa phần đó sang bước QC còn thiếu hoặc nhập tồn, hay trả toàn bộ.
4. Khi kiểm nghiệm đạt hoặc được chọn **Không yêu cầu kiểm nghiệm**, lô chuyển **Kho → Nhập kho vật tư QC đạt**. Kho kiểm tra và chọn các lô của cùng PO rồi lập phiếu nhập chính thức; có thể mở và in phiếu ngay sau khi lập. Chỉ các lô được chọn mới cộng tồn; những lô còn lại tiếp tục chờ.
   Các phiếu cũ cùng PO và cùng ngày nhập được hiển thị thêm dưới dạng một bản tổng hợp; các ngày khác nhau không gộp chung. Mã phiếu cũ, thời gian và người nhập của từng dòng được giữ nguyên; chọn **Phiếu cũ** để xem chứng từ riêng. Phiếu cũ không có ngày nhập không được tự động gộp.
5. Các màn hình và route nhập COA/QA của `MaterialLot` đã được gỡ. Dữ liệu lịch sử không bị xóa nhưng không còn xử lý qua luồng này. Quy trình lô nhà cung cấp dùng `SupplierBatch` là luồng riêng.

## 6. Lập đơn bán và xử lý đơn hàng

### 6.1. Lập đơn bán (Kinh doanh)

1. Mở **Kinh doanh → Đơn bán hàng**, chọn **Lên đơn mới**. Biểu mẫu mở ngay trên danh sách; chọn **Đóng** hoặc nhấn bên ngoài để tạm giữ nội dung, chọn **Hủy bỏ** để bỏ nội dung đang nhập.
2. Nhập **Mã đơn hàng**, chọn khách hàng; kiểm tra mã và địa chỉ khách hàng tự hiển thị.
3. Chọn **Loại đơn hàng**: **DLT** (Dược liệu thô), **DL** (Dược liệu), **DLSC** (Dược liệu sơ chế), **VTCT** (Vị thuốc cổ truyền), **VT** (Vị thuốc), **TCT** (Thuốc cổ truyền) hoặc **TPCN** (Thực phẩm chức năng); nhập ngày nhận đơn, ngày dự kiến giao, tỉnh/thành và thông tin liên hệ.
4. Danh sách hàng gợi ý theo loại đơn; các loại thành phẩm lọc theo mã phân loại tương ứng trong danh mục, còn **DLT** lấy từ danh mục dược liệu thô. Với thành phẩm, nhập **Số lượng**, **QCĐG**, chọn PPCB nếu áp dụng và ghi chú. Đơn **DLT** không áp dụng PPCB/QCĐG thành phẩm.
5. Thành phẩm dự kiến được tính từ số lượng yêu cầu và QCĐG khi có giá trị QCĐG hợp lệ. Rà soát kết quả từng dòng, đơn vị, lô/ghi chú và ngày giao.
6. Chọn **Lưu Đơn Hàng Mới**. Mở chi tiết đơn và chọn **Gửi duyệt** với đơn nháp hoặc đơn bị từ chối nếu có quyền. Phần **Tiến độ xử lý đơn hàng** thể hiện các chứng từ và công đoạn liên quan, gồm kế hoạch sản xuất bù, lệnh sản xuất, nhập kho, QC, QA và giao hàng nếu phát sinh. Số lô sản xuất bù không mặc nhiên là số lô giao; xem **Lô Kho chọn** trên từng dòng để đối chiếu lô được giữ/gửi. Với dược liệu thô, bảng hiển thị lô NCC đã xuất thay cho phân lô thành phẩm.
7. Danh sách đơn hỗ trợ tìm theo mã đơn, khách hàng hoặc số lô và lọc theo trạng thái. Các trạng thái thường gặp: chờ duyệt, chờ Kho xác nhận tồn, chờ lập kế hoạch bù, chờ sản xuất, chờ Kho xác nhận tồn bổ sung, chờ xuất giao và hoàn thành.
8. Trong chi tiết đơn, chọn **In đơn bán**, kiểm tra nội dung rồi chọn **In / Lưu PDF**. Bản in không có đơn giá vì đơn bán hiện không lưu giá. Dùng Chrome hoặc Edge phiên bản mới để dòng chân trang nằm cuối mỗi trang.

### 6.2. Duyệt đơn bán (Ban Giám Đốc)

1. Mở **Ban Giám Đốc → Duyệt đơn bán**.
2. Mở hồ sơ, xác nhận khách hàng, sản phẩm, số lượng, QCĐG, thành phẩm dự kiến, hạn giao và ghi chú.
3. Duyệt nếu thông tin phù hợp hoặc từ chối theo chức năng trên màn hình. Khi trả lại, nêu lý do rõ để Kinh doanh sửa.
4. Sau duyệt, đơn thành phẩm đi đến bước Kho xác nhận tồn; đơn dược liệu thô chuyển Kho xuất bán. Việc duyệt không tự động giữ/trừ hàng trong kho.

### 6.3. Kho xác nhận tồn và chọn lô theo FEFO

1. Mở **Kho → Kiểm tra tồn đơn bán** sau khi đơn được duyệt. Danh sách xếp đơn có hạn giao sớm trước, hiển thị lượng còn cần, lượng đã giữ và các lô đủ điều kiện còn khả dụng.
2. Hệ thống gợi ý lô theo **FEFO**: hạn dùng sớm hơn được ưu tiên trước; cùng hạn dùng thì ưu tiên lô nhập trước. Lô hết hạn, lô NCC chưa được QA ban hành sau QC hoặc lô thành phẩm chưa có PKN đạt, QC duyệt phiếu và QA ban hành không được đưa vào lựa chọn.
3. Kho đối chiếu mã lô, HSD và số lượng, sau đó nhập số lượng muốn giữ ở từng lô. Có thể chọn lô đủ điều kiện khác gợi ý, nhưng phải ghi lý do. Khi tồn không đủ cho các đơn cùng sản phẩm, ưu tiên đơn hẹn giao sớm; nếu xác nhận đơn đến hạn muộn hơn trước, phải ghi lý do. Không chọn lô hết hạn hoặc chưa đủ điều kiện chất lượng.
4. Chọn **Xác nhận lô / chuyển kế hoạch**. Hàng được giữ cho đơn nhưng chưa trừ tồn vật lý; tồn chỉ giảm khi Kho xác nhận gửi hàng. Đơn còn thiếu chuyển sang hàng đợi Kế hoạch sản xuất bù.
5. Khi thành phẩm sản xuất bù đã nhập kho, QC ghi nhận PKN đạt và duyệt phiếu; sau đó QA rà soát và ban hành lô. Chỉ sau khi QA ban hành, lô mới đủ điều kiện để Kho chọn. Đơn thiếu được đưa lại vào hàng đợi xác nhận tồn; Kho tiếp tục chọn lô theo FEFO cho lượng còn thiếu. Phần sản xuất dư không gắn đơn sẽ ở tồn khả dụng cho đơn sau.

> Đơn loại **Dược Liệu Thô** đi theo mục 6.5 sau khi được duyệt, không qua bước kiểm tra tồn đơn thành phẩm này.

### 6.4. Kế hoạch sản xuất bù cho đơn thiếu

1. Kế hoạch mở **Kế hoạch → Kế hoạch sản xuất bù**. Hệ thống tổng hợp lượng thiếu chưa được giữ và chưa nằm trong kế hoạch đang chờ/đã duyệt theo từng sản phẩm; các đơn được liệt kê kèm hạn giao.
2. Chọn sản phẩm cần bù, kiểm tra/chọn PPCB và nhập sản lượng kế hoạch. PPCB mặc định theo sản phẩm; có thể chọn PPCB khác nếu quy trình đã được phê duyệt. Có thể tăng/giảm so với tổng thiếu; nếu giảm, phần chưa được đưa vào kế hoạch vẫn hiện là nhu cầu cần xử lý. Khi không có đơn thiếu, vẫn có thể thêm sản phẩm, PPCB và số lượng để lập kế hoạch sản xuất bổ sung.
3. Chọn **Tạo kế hoạch bù và gửi duyệt**. Hệ thống gắn lượng kế hoạch vào các đơn thiếu theo hạn giao sớm trước, đánh dấu phần đó đang được lên kế hoạch để tránh tạo trùng. Sản lượng vượt nhu cầu không gắn đơn cụ thể.
4. Ban Giám Đốc mở **Duyệt kế hoạch bù**, kiểm tra sản phẩm, PPCB, số lượng, đơn liên quan và hạn giao; duyệt để tạo các lệnh sản xuất hoặc trả lại kèm lý do.
5. QA gán số lô thành phẩm cho từng lệnh đã duyệt trước khi Kho xuất nguyên liệu. Đây là số lô phục vụ truy xuất mẻ sản xuất; không phải lô Kho chọn để giao đơn bán.
6. Sau khi sản xuất, Kho nhập thành phẩm theo sản lượng thực tế; QC ghi nhận PKN đạt và duyệt phiếu, sau đó QA rà soát và ban hành lô. Chỉ sau khi QA ban hành, đơn thiếu mới quay lại hàng đợi xác nhận tồn và Kho mới có thể giữ lô bổ sung theo FEFO. Lượng dư không gắn đơn được để ở tồn khả dụng.
7. Nếu sản lượng thực nhận thấp hơn kế hoạch hoặc lô không đạt, không tự xác nhận đủ hàng. Ghi nhận đúng lượng hợp lệ, xử lý phần thiếu theo phê duyệt và tiếp tục lập kế hoạch bù khi cần.

### 6.5. Đơn bán dược liệu thô

1. Kinh doanh tạo đơn bán như bình thường, nhưng chọn loại **Dược Liệu Thô**. Danh sách hàng sẽ tìm trong danh mục dược liệu thô, không phải danh mục sản phẩm dược liệu.
2. Gửi đơn qua duyệt bán. Sau khi được duyệt, đơn chuyển đến **Kho → Đóng hàng đơn dược liệu thô**; không đi qua phân bổ lô thành phẩm hay kế hoạch sản xuất.
3. Kho chọn các lô NCC còn hạn và số lượng đủ cho từng dòng, rồi xác nhận đóng hàng. Tồn cũ chưa ghi hạn dùng vẫn được hiển thị và cần đối chiếu hồ sơ. Đóng hàng chưa giữ hay trừ tồn.
4. Sau khi đóng hàng, Kế hoạch phân bổ xe. Kho mở **Đóng gói và xuất hàng**, kiểm tra lô và xe rồi xác nhận gửi; hệ thống kiểm tra lại hạn dùng, số lượng tồn và chỉ trừ tồn khi gửi đủ đơn.
5. Nếu lô không còn đủ tồn hoặc hết hạn, Kho chưa thể gửi. Kế hoạch hủy xe chưa gửi, sau đó Kho chọn **Đóng lại hàng** để chọn lô khác. Kinh doanh/Thầu xác nhận khách nhận hàng, theo dõi và khóa đơn sau khi Kho gửi.

### 6.6. Đơn hỗn hợp MIX (Kinh doanh, Kho, người in nhãn và Sản xuất)

1. Khi lập đơn, chọn **MIX · Đơn Hỗn Hợp (DLT + DLSC + VTCT + TPCN)**. Thêm từng dòng, chọn đúng **Loại dòng** và mặt hàng tương ứng. Dòng DLT lấy từ danh mục dược liệu thô, không dùng PPCB; các dòng DLSC, VTCT và TPCN chọn thành phẩm và PPCB theo biểu mẫu. Chỉ đánh dấu **Yêu cầu in nhãn** cho dòng DLT cần nhãn.
2. Gửi đơn duyệt như đơn bán thông thường. Sau khi được duyệt, Kho xử lý từng loại dòng: với DLT, mở hàng đợi xuất DLT đơn bán, chọn lô nguyên liệu và số lượng, rồi nhập **Số nhãn cần in** nếu dòng yêu cầu nhãn trước khi xác nhận xuất. Với dòng thành phẩm, Kho xác nhận tồn và chọn lô theo luồng kiểm tra tồn đơn bán.
3. Người được cấp quyền in nhãn mở hàng đợi **Đơn DLT / MIX DLT chờ in và bàn giao nhãn** từ thông báo công việc. In theo dòng đơn, đối chiếu sản phẩm/lô và số lượng nhãn yêu cầu; mỗi lần in ghi số bản thực in. Bàn giao nhãn cho Sản xuất và ghi nhận bàn giao trong lịch sử in. Nếu còn thiếu số bản in hoặc bàn giao, đơn chưa đủ điều kiện đóng gói.
4. Sản xuất mở **Xác nhận đóng hàng theo đơn** và xác nhận đóng từng dòng MIX đủ điều kiện. Dòng DLT chỉ có thể đóng sau khi Kho xuất nguyên liệu và, nếu có yêu cầu, đủ nhãn đã in và bàn giao. Dòng thành phẩm cần Kho xác nhận tồn. Kiểm tra số lượng từng dòng trước khi xác nhận.
5. Kế hoạch chỉ phân xe khi mọi dòng đã hoàn tất công đoạn bắt buộc. Kho kiểm tra đơn, lô và xe tại **Đóng gói và xuất hàng**, rồi xác nhận gửi khi hàng thực tế rời kho; tồn chỉ bị trừ ở bước gửi hàng. Đơn MIX có nhiều dòng nên theo dõi tiến độ từng dòng trên chi tiết đơn.
6. Đơn DLT độc lập cũng theo chuỗi xuất DLT → in/bàn giao nhãn nếu được yêu cầu → Sản xuất xác nhận đóng gói → phân xe và Kho xác nhận gửi. Đơn thành phẩm không phải DLT tiếp tục dùng luồng kiểm tra tồn và đóng gói hiện có.

## 7. BOM, MRP và duyệt kế hoạch

### 7.1. Tạo BOM (Kế hoạch/người được phân quyền)

1. Mở **Kế hoạch → Định mức sản xuất (BOM)** (mục có thể bị ẩn khỏi sidebar tùy tài khoản), chọn **Tạo phiên bản BOM**.
2. Chọn **Thành phẩm**, nhập **Sản lượng định mức**, **Đơn vị đầu ra** và **Tỷ lệ thu hồi (%)**. Nếu đơn vị đầu ra khác đơn vị gốc của thành phẩm, nhập hệ số quy đổi về đơn vị gốc. Ghi chú nếu cần.
3. Trong bảng thành phần, giữ ít nhất một dòng; chọn đúng loại và mặt hàng: **Sản phẩm**, **Dược liệu thô**, **Nguyên liệu**, **Phụ liệu**, **Tá dược** hoặc **Bao bì**. Nhập lượng tiêu hao theo sản lượng định mức. Với vật tư, đơn vị phải trùng đơn vị gốc; với thành phần là sản phẩm, khai báo hệ số quy đổi khi đơn vị khác đơn vị gốc. Bấm **Thêm thành phần** để thêm dòng, **Xóa** để bỏ dòng không dùng.
4. Kiểm tra thành phẩm/nguyên liệu không bị chọn nhầm và các đơn vị/quy đổi nhất quán; chọn **Lưu phiên bản BOM**.
5. BOM mới ở trạng thái chờ duyệt; chưa được xem là định mức đang áp dụng cho đến khi người có quyền duyệt xác nhận. Tạo BOM cần quyền Kế hoạch hoặc IT; duyệt dùng quyền duyệt BOM riêng.

### 7.2. Duyệt BOM (Ban Giám Đốc)

1. Mở danh sách **BOM**. Controller cho phép IT, Tổng Giám đốc/chức danh hoặc role được khai báo quyền duyệt; tuy nhiên sidebar hiện chỉ gắn đường dẫn hàng đợi BOM dưới menu Ban Giám Đốc cho IT. Nếu bạn có quyền mà không thấy mục, nhờ quản trị xác nhận đường dẫn/menu trước khi thao tác.
2. Rà soát phiên bản, trạng thái, sản lượng đầu ra, tỷ lệ thu hồi và từng nguyên liệu/định mức.
3. Chọn **Duyệt BOM** để áp dụng phiên bản đã kiểm tra.
4. Nếu không duyệt, nhập **Lý do từ chối** rồi chọn **Từ chối**. Kế hoạch sửa/tạo phiên bản đúng và gửi lại theo quy trình.
5. Người duyệt BOM không mặc nhiên có quyền quản lý/lập BOM; các quyền tạo và duyệt được tách theo tài khoản.

### 7.3. Tính nhu cầu nguyên liệu (MRP)

1. Mở **Kế hoạch → Nhu cầu nguyên liệu** hoặc từ danh sách BOM chọn **Tính nhu cầu MRP**.
2. Chọn thành phẩm và nhập số lượng cần sản xuất theo đơn vị gốc.
3. Chọn **Tính nguyên liệu**. Đọc BOM phiên bản đang được áp dụng và bảng nguyên liệu cần chuẩn bị.
4. MRP chỉ là phép tính/kế hoạch; **không giữ hoặc trừ tồn kho**. Dùng số liệu để đối chiếu kế hoạch, không thay cho phiếu xuất thực tế.

### 7.4. Lập và duyệt kế hoạch sản xuất bù

1. Mở **Kế hoạch → Kế hoạch sản xuất bù**. Nhu cầu được gom theo sản phẩm từ các đơn đang thiếu sau khi Kho kiểm tra và giữ lượng khả dụng.
2. Với từng sản phẩm, rà soát tổng thiếu, PPCB và danh sách đơn/hạn giao. Chọn dòng cần đưa vào kế hoạch, nhập sản lượng; có thể bổ sung sản phẩm khác và chọn PPCB. Nếu không có đơn thiếu, vẫn có thể lập kế hoạch từ sản phẩm bổ sung.
3. Gửi kế hoạch bù lên Ban Giám Đốc. Trong khi chờ duyệt hoặc đang sản xuất, lượng đã gắn kế hoạch được đánh dấu để không lập kế hoạch trùng.
4. Người duyệt kiểm tra các sản phẩm, PPCB, sản lượng và đơn thiếu liên quan; chọn **Duyệt / tạo lệnh** hoặc trả chỉnh sửa với lý do.
5. QA gán số lô thành phẩm cho lệnh đã duyệt trước khi Kho xuất nguyên liệu. Kho xuất theo lô nguyên liệu được phép dùng, nhận lại nguyên liệu dư và nhập thành phẩm theo số lượng thực tế.
6. Sau khi nhập kho, QC ghi PKN đạt và duyệt phiếu; QA rà soát rồi ban hành lô. Đơn thiếu trở lại danh sách Kho xác nhận tồn sau khi lô được ban hành. Kho phân bổ lượng thiếu theo gợi ý FEFO; lượng dư không gắn nhu cầu vẫn nằm trong tồn kho để phục vụ đơn sau.
7. **Kế hoạch sản xuất tháng** vẫn là luồng riêng, độc lập với đơn bán và kế hoạch bù. Không gộp hoặc thay thế hai loại kế hoạch này.
8. Để tra cứu, mở **Kế hoạch → Lịch sử kế hoạch**, chọn loại kế hoạch bù hoặc tháng, kết hợp tháng và trạng thái nếu cần rồi chọn **Lọc**.

### 7.5. Kế hoạch sản xuất theo tháng

1. Kế hoạch mở **Kế hoạch → Kế hoạch sản xuất tháng**, chọn tháng và thêm một dòng cho mỗi sản phẩm.
2. Nhập sản lượng dự kiến, chọn PPCB nếu phù hợp và ghi chú nếu cần. Hiện tại sản lượng do Kế hoạch nhập thủ công; các dòng kế hoạch tháng không còn bắt buộc phải gắn BOM. Không nhầm PPCB với BOM.
3. Lưu dự thảo, rà soát rồi chọn **Gửi duyệt**. Mỗi tháng chỉ có một kế hoạch; mở kế hoạch hiện có để sửa thay vì tạo trùng.
4. Người có quyền mở **Ban Giám Đốc → Duyệt kế hoạch tháng**, xem tháng, sản phẩm, sản lượng và PPCB (nếu có); chọn duyệt hoặc trả lại với lý do.
5. Khi duyệt, hệ thống tạo các lệnh sản xuất độc lập với đơn bán. QA gán số lô cho từng lệnh trước khi Kho xuất nguyên liệu. Lệnh hiển thị nguồn là kế hoạch tháng; Sản xuất nhập QCĐG, yêu cầu nhãn và xác nhận đóng gói sau khi nhãn được in, cấp đủ trước khi báo sản lượng.
6. Gợi ý sản lượng tự động dựa trên lịch sử đơn bán là chức năng dự kiến phát triển sau; hiện tại hệ thống không tự tính hoặc tự thay đổi sản lượng đã nhập.

## 8. Lệnh sản xuất và nhập thành phẩm

### 8.1. Kho xuất nguyên liệu

1. Sau khi kế hoạch/lệnh được duyệt, QA mở **QA → Gán số lô cho lệnh sản xuất**, chọn lệnh và gán **một số lô thành phẩm** theo SOP. Có thể khai báo ngày sản xuất, hạn sử dụng và chọn PPCB; hạn sử dụng không được trước ngày sản xuất. Mã lô phải được gán trước khi bắt đầu mẻ.
2. Mở **Kho → Xuất / nhận lại NL sản xuất**, tìm lệnh đã được duyệt và mở lệnh. Kho chỉ xuất được khi lệnh đã có lô được QA gán.
3. Với **Dược liệu thô**, tìm theo tên hoặc mã trong toàn bộ danh mục, chọn mặt hàng rồi kiểm tra số lô NCC, NSX, HSD, ngày nhập kho đầu tiên và tồn trước khi nhập lượng xuất cho từng lô. Mặt hàng chưa có lô còn tồn vẫn tìm được nhưng chỉ để tra cứu, không thể nhập lượng xuất. Có thể chọn nhiều mặt hàng và nhiều lô. Với **Nguyên liệu, Phụ liệu, Tá dược, Bao bì**, chọn đúng mặt hàng và lớp tồn theo từng lần nhập FIFO. Không xuất vượt tồn hiển thị.
4. Kiểm tra tổng lượng theo từng nguyên liệu và lô, sau đó chọn **Lập phiếu xuất và trừ kho**. Các lần tiếp theo, kể cả khi đang sản xuất nhưng chưa báo sản lượng, dùng **Xuất bổ sung và trừ kho**: chỉ nhập lượng xuất thêm, hệ thống cộng vào lượng đã xuất. Mỗi lần xuất mới có phiếu riêng, có thể mở in tại chi tiết lệnh hoặc **Kho → Phiếu xuất kho**. Đây là giao dịch xuất kho thực tế. Nếu Kho xuất bổ sung khi Sản xuất đang mở trang báo sản lượng, cần kiểm tra lại danh sách lô và lượng dự kiến trả trước khi gửi.
5. Nếu thiếu tồn ở bất kỳ nguồn nào, dừng thao tác và phối hợp QA/Kế hoạch; không chọn mặt hàng khác hoặc lô chưa được QC chấp nhận. Xuất theo lệnh ghi nhận ledger tương ứng với loại hàng.

### 8.2. Sản xuất tiếp nhận lệnh, đóng gói và chốt sản lượng

1. Mở **Sản xuất → Lệnh sản xuất**, chọn lệnh đã được Kho xuất nguyên liệu, rồi chọn **Bắt đầu sản xuất** khi mẻ thực sự bắt đầu.
2. Khi trạng thái chuyển sang **Đang sản xuất**, lấy QCĐG tham khảo từ đơn bán liên kết hoặc thêm QCĐG khác, rồi nhập số nhãn theo từng quy cách. Mã sản phẩm được lấy cố định theo lệnh. Tổng khối lượng nhãn yêu cầu không được vượt khối lượng kế hoạch của lô.
3. Gửi yêu cầu đến bộ phận nhãn. Người được cấp quyền in nhãn sẽ nhận thông báo và xử lý yêu cầu trong **In nhãn → In nhãn sản xuất**. Không dùng luồng **In Nhãn Tay** hoặc nhãn theo đơn hàng thay thế.
4. Khi có nhãn đã cấp, Sản xuất có thể mở **Sản xuất → Xác nhận nhãn đã đóng gói** và xác nhận theo từng QCĐG, tối đa bằng số nhãn đã cấp còn chưa đóng. Có thể xác nhận nhiều đợt; số còn phải in, còn phải cấp và tiến độ từng lệnh tiếp tục hiển thị cho đến khi đủ.
5. Chỉ khi toàn bộ số nhãn yêu cầu đã được in, cấp và xác nhận đóng gói đủ, Sản xuất mới nhận thông báo báo sản lượng. Vào **Sản xuất → Xác nhận sản lượng** (trang riêng), mở đúng lệnh rồi nhập **Sản lượng thực tế** và lượng nguyên liệu chưa dùng dự kiến trả theo từng lô. Sản lượng phải khớp tổng khối lượng đã đóng gói; phần chênh phải khai báo là hao hụt và ghi lý do.
6. Số lượng nguyên liệu trả không vượt lượng đã xuất từ lô đó. Chọn **Gửi xác nhận sản lượng**. Nếu có nguyên liệu trả, lệnh chờ Kho lập phiếu nhập nguyên liệu trả rồi hoàn tất; nếu không có nguyên liệu trả, lệnh tự hoàn tất và chuyển sang chờ Kho lập phiếu nhập thành phẩm / bán thành phẩm theo sản lượng thực tế.

### 8.3. QA quản lý mã lô sản xuất và cập nhật PKN

1. Với lô sản xuất mới, QA vào **QA → Gán số lô cho lệnh sản xuất** để gán số lô cho lệnh đã duyệt **trước khi Kho xuất nguyên liệu**. Tại đây QA có thể nhập ngày sản xuất, hạn sử dụng và chọn PPCB. Một lệnh/mẻ chỉ có một số lô; nếu cần chia thành nhiều lô sản xuất, phải lập các lệnh/mẻ riêng trước khi bắt đầu.
2. Khi Sản xuất báo cáo và Kho xác nhận hoàn thành, hệ thống ghi sản lượng thực tế vào đúng lô đã gán, đồng thời giữ liên kết lô với lệnh, các lô nguyên liệu đầu vào và lượng tiêu hao/trả.
3. Kho nhập lô theo sản lượng thực tế. Cỡ lô ghi nhận không thấp hơn lượng thực tế; nếu sản lượng vượt kế hoạch, hệ thống cập nhật sức chứa lô theo lượng báo cáo. Không dùng mã lô đó cho đầu ra của một lệnh khác.
4. Lô mới nhập vẫn phải qua QC và có PKN theo quy trình chất lượng. Trạng thái chờ QC/không đạt không được dùng để xuất giao.
5. Lô độc lập không gắn lệnh sản xuất chỉ dùng cho dữ liệu tồn/lô được QA kiểm soát theo quy trình riêng, không dùng thay lô của mẻ sản xuất mới.

### 8.4. Kho nhập thành phẩm

1. Mở **Kho → Nhập thành phẩm**. Tìm lô đang chờ nhập theo mã lô, sản phẩm hoặc lệnh (nếu có).
2. Kiểm tra mã lô, nguồn lô, lượng sản xuất thực tế, lượng đã nhập và lượng còn chờ.
3. Nhập **SL nhận thực tế** không vượt lượng còn chờ theo báo cáo sản xuất, rồi chọn **Nhập kho**. Không cần đợi đơn bán đóng gói để nhập kho.
4. Có thể nhập thành nhiều lần cho đến khi nhận đủ. Mỗi lần nhập BTP / TP mới tạo một phiếu riêng, in ngay sau khi nhập hoặc mở lại tại **Kho → Phiếu nhập BTP / TP**. Các lần nhập trước khi có chức năng này không tự tạo phiếu. Nhập kho chưa tự làm đơn sẵn sàng giao: thành phẩm còn phải có PKN đạt, QC duyệt phiếu và QA ban hành lô. Chỉ khi toàn bộ lượng hàng đã giữ cho đơn được nhập đủ và các lô qua QA, hệ thống mới có thể chuyển đơn sang bước đóng gói/giao; với phần thiếu từ kế hoạch bù, đơn quay lại Kho xác nhận tồn để giữ lô bổ sung.
5. PKN đang chờ không nhất thiết chặn thao tác nhập, nhưng lô chưa đạt QC không được coi là đã đạt để xuất hàng.

## 9. Nhãn, đóng gói và giao hàng

### 9.1. Nhãn sản xuất và kho nhãn riêng

1. Sản xuất tạo yêu cầu nhãn trong chi tiết lệnh đang **Đang sản xuất**. QCĐG từ đơn bán/kế hoạch bù được gợi ý sẵn; có thể thêm QCĐG khác và nhập số nhãn cần cho từng loại. Mã sản phẩm trên nhãn luôn lấy theo lệnh sản xuất; tổng khối lượng yêu cầu không vượt khối lượng lô.
2. Sau khi Sản xuất gửi yêu cầu, người được cấp quyền in nhãn nhận thông báo. Mở **In nhãn → In nhãn sản xuất**, đối chiếu mã lệnh, sản phẩm, QCĐG và số lượng còn phải in. Mở **Tùy chọn in** để chọn tiêu chuẩn chất lượng, bảo quản, tên vị thuốc cổ truyền và watermark nếu cần; sau đó chọn **In nhãn** để in bằng trình duyệt.
3. Khi in xong, mở **In nhãn → Quản lý nhãn**. Theo dõi số đã in, đã cấp, đã đóng gói và tồn kho; ghi nhận đúng số nhãn thực giao cho Sản xuất hoặc số nhãn chưa sử dụng được trả về. Lịch sử được lưu theo từng lần in.
4. Khi đã có nhãn được cấp, Sản xuất nhận thông báo và có thể xác nhận đóng gói từng phần theo số nhãn thực nhận còn lại. Hàng đợi hiển thị số yêu cầu, đã in, đã cấp, đã đóng gói, phần còn thiếu và tiến độ theo từng lệnh. Không dùng **In Nhãn Tay** cho yêu cầu này.
5. Chỉ sau khi toàn bộ nhãn yêu cầu đã được in, cấp và xác nhận đóng gói đủ, Sản xuất mới nhận thông báo và được mở trang xác nhận sản lượng. Trước đó, trang báo sản lượng không hiển thị lệnh và không cho mở trực tiếp. Nếu hộp thoại in bị hủy hoặc số nhãn giấy thực tế không khớp, kiểm tra lịch sử tại **Quản lý nhãn** trước khi in lại.

### 9.2. Sản xuất đóng hàng theo đơn và Kho xác nhận gửi

1. Sau khi Kho phân bổ đủ lô, đơn sẵn sàng giao sẽ xuất hiện tại **Sản xuất → Đóng hàng theo đơn**. Đây là đóng hàng theo đơn bán, tách biệt với **Đóng gói theo lệnh** (xác nhận nhãn/QCĐG).
2. Sản xuất đối chiếu lô đã phân bổ, lượng còn lại theo đơn và nhập **Đóng đợt này** cho từng dòng. Có thể đóng một phần; số lượng không vượt lượng lô đã giữ còn lại hoặc lượng chưa giao. Việc ghi nhận này chưa trừ tồn kho.
3. Chọn **Xác nhận đóng hàng theo đơn**. Đơn chuyển sang Kế hoạch để phân bổ xe; nếu giao nhiều đợt, Sản xuất xác nhận lượng của từng đợt trước khi Kế hoạch điều xe cho đợt đó.
4. Sau khi có xe, Kho mở **Kho → Đóng gói và xuất hàng**, kiểm tra lượng đóng và thông tin xe, rồi chọn **Xác nhận đã gửi hàng** khi hàng thực sự rời kho. Đơn DLT vẫn được Kho đóng theo lô nguyên liệu tại mục 6.5.
5. Xác nhận gửi hàng là thời điểm ghi nhận giao dịch **SALE_SHIPMENT**, trừ tồn và lập phiếu xuất riêng. Nếu gửi một phần, phần còn lại tiếp tục chờ Sản xuất đóng và cần phân bổ xe mới; không bấm xác nhận trước khi hàng thực sự rời kho.

### 9.3. In Nhãn Tay

Đây là chức năng riêng, dùng khi được cấp quyền in nhãn nhập tay. Không nhầm **In Nhãn Tay** với yêu cầu nhãn sản xuất.

#### Tạo nhãn nhập tay

1. Mở **In Nhãn Tay → In nhãn mới**. Nếu có dữ liệu lệnh sản xuất, dùng ô tìm kiếm để tìm theo mã nhãn, lệnh sản xuất, tên hàng hoặc số lô; nhập ít nhất hai ký tự rồi chọn kết quả để điền trước thông tin.
2. Chọn **Loại nhãn**, nhập **Tên sản phẩm** và **Số lô**. Đây là các thông tin bắt buộc. Kiểm tra mẫu nhãn có đúng chủng loại và mục đích sử dụng không.
3. Điền **Tên khoa học**, **Bộ phận dùng**, **NSX**, **HSD**, **Nguồn gốc**, **SĐK/SCB**, **Tiêu chuẩn chất lượng** và **Bảo quản** theo hồ sơ đã được xác nhận. Không tự điền giá trị ước đoán.
4. Nhập **Khối lượng tịnh** nếu cần in. Chọn **Ẩn Khối Lượng Tịnh** nếu mẫu/đơn hàng yêu cầu không hiển thị trường này.
5. Nhập **Nội dung mã QR** nếu cần QR; có thể để trống nếu không in. Nhập **Số lượng nhãn in** từ 1 đến 1.000 cho mỗi lần và ghi chú khi cần.
6. Kiểm tra cảnh báo các trường còn trống hoặc có giá trị như `NA`. Cảnh báo giúp rà soát nhưng không tự chặn in; người in chịu trách nhiệm xác minh dữ liệu trên bản xem trước.
7. Chọn **In nhãn**. Hệ thống mở trang in và ghi nhận lượt in vào lịch sử. Kiểm tra nội dung/mẫu trước khi gửi máy in; sau khi in hãy đối chiếu số lượng thực tế.

#### Quản lý lệnh nhãn và mã hàng

1. Mở **In Nhãn Tay → Lệnh sản xuất** để tìm theo mã nhãn, lệnh sản xuất, tên hàng hoặc số lô. Màn hình cho biết số lượng lệnh, số nhãn cần, đã in, còn thiếu và trạng thái.
2. Chọn **Thêm lệnh** để tạo dữ liệu. Nhập mã lệnh, ngày, rồi thêm từng dòng với tên hàng, số lô, NSX/HSD, **QCĐG (kg)**, **Số lượng (kg)**, mẫu nhãn, nội dung QR và bảo quản nếu áp dụng. Mã nhãn được tự sinh khi lưu.
3. Số nhãn cần được tính từ **Số lượng / QCĐG**. Kiểm tra giá trị còn lẻ; dữ liệu QCĐG/số lượng không hợp lệ sẽ khiến hệ thống không tính được số nhãn.
4. Khi cần nạp nhiều dòng, dùng **Import Excel** và đúng mẫu do màn hình cung cấp. Sau import, tìm các dòng có lỗi hoặc tên hàng chưa có trong danh mục mã hàng và sửa trước khi in.
5. **Mã hàng** là danh mục dùng để điền nhanh thông tin nhãn. Tạo/sửa mã hàng với tên chính xác; bổ sung chủng loại, tên khoa học, tiêu chuẩn, nguồn gốc, bộ phận dùng và số đăng ký. Có thể Import Excel khi được cấp quyền.
6. **Export Excel** trong danh sách lệnh hỗ trợ lọc theo ngày, tuần (từ thứ Hai đến Chủ nhật), tháng hoặc khoảng ngày. Kiểm tra ngày lọc và nội dung file trước khi bàn giao.

#### In theo lệnh và theo dõi tồn nhãn

1. Từ lệnh sản xuất, chọn **In theo lệnh SX**, kiểm tra từng mã nhãn, tên hàng, số lô, mẫu, số cần in, đã in và còn thiếu.
2. Nhập số nhãn cần in cho từng dòng; không vượt phần còn thiếu nếu chưa được cho phép. Mỗi lần in tối đa 1.000 nhãn. Hệ thống hiển thị số tờ đủ bốn nhãn và số nhãn ở tờ cuối.
3. Chọn **Chỉ in tờ đủ 4 nhãn** hoặc, khi cần, xác nhận **In cả tờ cuối chưa đủ**. Lượt in được ghi nhận khi mở trang in, kể cả khi hủy hộp thoại máy in; kiểm tra lịch sử trước khi bấm in lại để tránh ghi nhận trùng.
4. Mở **Quản lý nhãn** để lọc theo lệnh, mã nhãn, tên hàng, lô hoặc trạng thái còn/hết tồn. Tồn nhãn được tính theo **Số nhãn in − Thực xuất + Nhãn trả**.
5. Chọn **Xuất** để ghi số nhãn thực giao; nhập số lượng, khách hàng, người nhận và ghi chú nếu có. Chỉ nhập số đã giao thực tế, không dùng số dự kiến.
6. Chọn **Trả** để ghi số nhãn khách/đơn vị nhận trả. Không nhập vượt số lượng có thể trả. Xem **Nhật ký** để đối chiếu thời điểm, số lượng, người thực hiện và ghi chú.
7. Có thể dùng **In lại** khi cần bản in thay thế; lượt in lại cũng được ghi nhận. Thao tác **Xóa** không thể hoàn tác và có thể xóa cả lịch sử xuất/trả liên quan, vì vậy chỉ dùng khi có phê duyệt và đã đối chiếu dữ liệu.

### 9.4. Phân bổ xe và theo dõi giao hàng

#### Quản lý xe, tuyến và chi phí

1. Phòng Kế hoạch mở **Kế hoạch → Quản lý xe & lịch chạy** và chọn từng mục **Xe & hạn**, **Chuyến & tuyến**, **Lịch sử điều xe**, **Bảo dưỡng & đăng kiểm** hoặc **Nhiên liệu & chi phí** để xem riêng. Ban Giám đốc được xem; Kế hoạch được nhập và cập nhật.
2. Thêm xe công ty, gán tài xế phụ trách, nhập số km và các mốc đăng kiểm/bảo dưỡng. Cảnh báo hiển thị tại mục xe và chuông thông báo của Kế hoạch từ 10 ngày hoặc 1.000 km trước hạn, kể cả khi đã quá hạn. Cập nhật mốc tiếp theo sau khi hoàn tất công việc.
3. Ở **Lịch chuyến và tuyến chạy**, chọn xe, tài xế, giờ bắt đầu/kết thúc, ghi các điểm dừng theo thứ tự (mỗi dòng một điểm) và chọn một hoặc nhiều đơn đã đóng hàng. Có thể lập chuyến không gắn đơn. Khi trùng lịch xe, tài xế hoặc công việc, hệ thống vẫn lưu và hiển thị cảnh báo; lịch điều xe cũ chỉ có ngày nên chỉ cảnh báo khả năng trùng cùng ngày.
4. Kho xác nhận gửi từng đơn trước khi Kế hoạch chọn **Khởi hành**, sau đó chọn **Hoàn thành chuyến**. Có thể hủy chuyến chưa khởi hành khi chưa có đơn nào được gửi; các đơn chưa gửi được bỏ phân bổ để lập chuyến khác. Muốn đổi lịch chuyến chưa gửi, hủy chuyến cũ và lập lại.
5. **Lịch sử điều xe cũ** giữ thông tin đã có; khi lọc theo xe, dữ liệu cũ được đối chiếu bằng biển số lưu trên lần phân bổ, không tự suy đoán tuyến hoặc thời gian.
6. Lập lịch sửa chữa, bảo dưỡng, đăng kiểm hoặc đổ nhiên liệu; khi hoàn tất, nhập chi phí thực tế và số km nếu có. Với lịch đổ nhiên liệu, ghi tiền ở mục **Nhiên liệu và chi phí** để không tính trùng. Có thể điều chỉnh chi phí và số km của công việc đã hoàn thành.
7. Mỗi lần đổ nhiên liệu ghi ngày, số km, số lít và đơn giá; thành tiền tự tính. Lọc theo xe để xem lịch và tổng chi phí nhiên liệu cộng với chi phí công việc hoàn thành. Có thể sửa bản ghi nhiên liệu; nếu đã nhập nhầm số km quá cao, sửa bản ghi rồi điều chỉnh lại số km trong hồ sơ xe.

#### Phân bổ xe

1. Mở **Kế hoạch → Phân bổ xe giao hàng**. Danh sách gồm các đơn bán Sản xuất đã xác nhận đóng và đơn DLT Kho đã đóng; tìm bằng mã đơn hoặc tên khách hàng.
2. Kiểm tra mã đơn, khách hàng, địa chỉ/tỉnh thành và ngày hẹn giao trước khi phân bổ.
3. Chọn **xe công ty** đã khai báo hoặc nhập **biển số xe khác**. Khi chọn xe công ty, hệ thống gợi ý tài xế phụ trách; có thể chọn nhân viên khác hoặc nhập lái xe ngoài. Kiểm tra tài xế, nhập thêm số điện thoại, **Ngày giao** và ghi chú nếu cần rồi chọn **Phân bổ xe**. Nếu có lịch liên quan cùng ngày, hệ thống cảnh báo nhưng vẫn lưu; màn hình này không ghi giờ nên không xác định chính xác lịch có trùng giờ hay không.
4. Đơn chưa có xe/chuyến phân bổ sau lần đóng hàng hiện tại sẽ chưa thể được Kho xác nhận gửi. Nếu cần thay đổi phân bổ chưa xuất hoặc xe cũ được phân bổ trước khi đóng hàng, dùng **Hủy xe** rồi phân bổ lại. Xe đã gửi không thể hủy tại màn hình này.
5. Chức năng tạo/hủy phân bổ phụ thuộc quyền tài khoản. Nếu chỉ xem được danh sách, liên hệ người phụ trách điều phối hoặc quản trị để xác nhận quyền.

#### Xác nhận giao và khóa đơn

1. Người phụ trách Kinh doanh/Thầu mở **Giao hàng & theo dõi đơn**, chọn nhóm **Chờ xác nhận giao thành công**, **Đang theo dõi** hoặc **Đã khóa**.
2. Tìm đơn, đối chiếu thời điểm Kho xuất hàng và xe/lái xe đã giao. Chỉ chọn **Giao thành công** sau khi khách thực sự nhận hàng.
3. Sau khi xác nhận giao thành công, kiểm tra lại tình trạng hàng. Nếu đơn đạt, chọn **Đạt · Khóa đơn** để kết thúc theo dõi. Đơn đã khóa không còn được tiếp nhận hàng trả trong luồng này.
4. Nếu khách báo hàng không đạt, nhập rõ **Lý do hàng không đạt** rồi chọn **NG**; không khóa đơn đạt. Kho dùng ghi nhận này để nhận hàng trả vào khu cách ly theo luồng bên dưới.
5. Màn hình có thể lọc/tìm đơn theo mã hoặc khách hàng. Nếu không thấy, kiểm tra đúng nhóm trạng thái và quyền tài khoản trước khi thao tác lại.

### 9.5. Tiếp nhận hàng khách trả và xử lý QC

1. Mở **Kho → Hàng khách trả / khu cách ly**. Chỉ đơn chưa khóa và còn trong thời hạn **30 ngày kể từ lúc Kho xác nhận gửi hàng** mới xuất hiện để nhận trả.
2. Đối chiếu đơn, khách hàng, sản phẩm, lô đã giao và lượng **Còn được trả**. Nhập số lượng thực nhận theo từng dòng/lô; không vượt lượng cho phép. Ghi chú hiện trạng khi tiếp nhận.
3. Chọn **Nhận vào khu cách ly**. Hàng trả chưa được cộng vào tồn và không được phân bổ/xuất dùng trong lúc chờ QC.
4. QC mở danh sách phiếu hàng trả, đối chiếu đúng đơn, sản phẩm, lô và số lượng; chọn một quyết định: **Đạt · nhập lại tồn đúng lô**, **Tái sản xuất** hoặc **Hủy**. Nhập ghi chú QC bắt buộc để lưu căn cứ xử lý.
5. Chọn nhập lại chỉ khi QC kết luận hàng đủ điều kiện; hệ thống nhập lại đúng lô đã giao, không tự chuyển sang một lô khác. Chọn tái sản xuất khi có BOM đang áp dụng; hệ thống tạo lệnh tái sản xuất chờ người có quyền duyệt kế hoạch, không tự tạo tồn mới ngay. Chọn hủy khi lô không được phép tái sử dụng.
6. Kiểm tra trạng thái phiếu sau khi lưu: **Chờ QC kiểm tra**, **Đã nhập lại đúng lô**, **Chờ tái sản xuất** hoặc **Đã hủy**. Nếu đơn đã khóa hoặc quá hạn, không cố tạo phiếu ngoài hệ thống; báo người phụ trách để xử lý theo quy trình được phê duyệt.

## 10. Tồn kho, truy xuất và quản trị

### 10.1. Kiểm tra tồn

Mở **Kho → Tồn kho bán thành phẩm / thành phẩm** để xem số liệu kho. Đối chiếu tồn thực tế, trạng thái QC, lượng đã giữ và lượng khả dụng theo lô. Tồn khả dụng có thể thấp hơn tồn thực tế vì đã giữ cho đơn khác; không dùng tổng tồn để hứa giao khi chưa kiểm tra lượng có thể phân bổ. Bảng **Hao hụt theo phiếu điều chỉnh kho** tổng hợp các phiếu chưa hủy theo hàng hóa và lô, kể cả lô đã hết tồn; bảng này không áp dụng bộ lọc sản phẩm phía trên.

Chọn sản phẩm để xem **Hao hụt điều chỉnh** ngay trên từng lô, kể cả lô đã hết tồn do có phiếu điều chỉnh. Số hao hụt chỉ tính các phiếu chưa hủy. Với dược liệu thô và vật tư, số hao hụt hiển thị ngay cạnh từng lô trong trang tồn kho vật tư.

### 10.1.1. Tồn dược liệu thô và vật tư

Mở **Kho → Tồn nguyên liệu / phụ liệu / bao bì / tá dược** (tên trang: **Tồn kho dược liệu thô, nguyên liệu, phụ liệu, tá dược & bao bì**). Tìm theo tên/mã hoặc lọc theo loại. Màn hình tổng hợp nhập, xuất, trả và số dư; dược liệu thô hiển thị số lô NCC, còn các vật tư khác được theo dõi theo từng lần nhập/FIFO. Chỉ phiếu nhập kho chính thức mới làm tăng tồn sử dụng; đối chiếu lượng tồn với lịch sử biến động trước khi xuất.

### 10.1.2. Lập phiếu điều chỉnh kho

Mở **Kho → Phiếu điều chỉnh kho** để ghi nhận hao hụt theo từng lô đã nhập kho chính thức: DLT, NL, PL, TD, BB, lô sản phẩm nhà cung cấp hoặc lô thành phẩm nội bộ. Có thể thêm nhiều dòng vào cùng một phiếu; hàng chờ nhập và kho tạm không thuộc phạm vi. Nhập lý do, chọn đúng lô và số lượng hao hụt; hệ thống kiểm tra tồn hiện tại và không cho điều chỉnh vượt tồn. Chọn **Lập phiếu và trừ tồn**, rồi xác nhận trong hộp thoại để ghi giảm tồn theo từng lô. Dùng **In phiếu** tại lịch sử để in; phiếu đã hủy được đánh dấu rõ trên bản in. Nếu cần sửa sai, chọn **Hủy phiếu**, nhập lý do và xác nhận; hệ thống ghi giao dịch hoàn tồn, đánh dấu phiếu đã hủy và giữ nguyên lịch sử thay vì xóa chứng từ.

Nếu tồn sau hao hụt thấp hơn tổng lượng đã giữ, trang phiếu hiển thị cảnh báo theo lô, tổng lượng thiếu và các đơn/lệnh sản xuất liên quan; màn hình đóng/gửi của đơn liên quan cũng hiện cảnh báo. Hệ thống vẫn ghi nhận tồn thực tế và không tự thay đổi số lượng đã giữ; cần phối hợp xử lý các đơn liên quan. Số thiếu là của cả lô, không mặc định phân cho riêng một đơn.

### 10.2. Tra cứu nguồn gốc lô

1. Mở **Truy xuất nguồn gốc → Tra cứu lô và chuỗi liên kết**.
2. Nhập số lô NCC, lô nội bộ hoặc lô thành phẩm, chọn **Tra cứu**.
3. Kiểm tra sản phẩm, tồn, trạng thái, ngày sản xuất/hạn dùng, PKN (nếu có), lệnh sản xuất, đơn bán và các bước giao hàng được liên kết.
4. Nếu không tìm thấy, kiểm tra lại mã lô chính xác; lô nội bộ có thể có lịch sử mã dự trù → mã hiện tại.

### 10.3. Quản lý mã truy xuất

Đây là chức năng quản trị có quyền hạn chế; menu có thể xuất hiện với QA/IT được cấp quyền.

1. Mở **Truy xuất nguồn gốc → Quản lý mã truy xuất**.
2. Cấu hình **Đường dẫn truy xuất cố định** (URL hợp lệ) rồi lưu. Hệ thống nối đường dẫn với chuỗi truy xuất từng lô để tạo liên kết QR.
3. Lọc loại lô (tất cả/lô NCC/lô nội bộ); tìm đúng mã lô và sửa **Chuỗi truy xuất** nếu được phân công.
4. Xem liên kết QR sinh ra trước khi đưa tem/tài liệu ra sử dụng. Chỉ xóa mã khi có phê duyệt theo quy trình nội bộ.

### 10.4. Tài khoản, phòng ban và hồ sơ cá nhân

- **Nhân sự**: menu chỉ hiện với IT; IT tạo và quản lý hồ sơ nhân viên. Ban Giám Đốc có thể truy cập một số trang GET ở chế độ chỉ đọc theo controller, không được thay đổi hồ sơ. Người dùng không tự đăng ký tài khoản.
- **Phòng ban**: người dùng đã đăng nhập có thể xem danh sách; IT được tạo, sửa, xóa và import dữ liệu. Ban Giám Đốc chỉ được truy cập một số trang GET an toàn. Gán phòng ban, vai trò và trạng thái làm việc theo phê duyệt nội bộ; quyền xem danh sách không đồng nghĩa với quyền chỉnh sửa.
- Người dùng mở hồ sơ cá nhân để cập nhật thông tin của mình hoặc đổi mật khẩu. Không chia sẻ mật khẩu hay dùng chung tài khoản vì các giao dịch được ghi nhận theo người thao tác.
- **IT là vai trò hỗ trợ kỹ thuật, không phải vai trò nghiệp vụ/phê duyệt.** Quyền hệ thống cao cần được sử dụng theo ủy quyền, đúng mục đích hỗ trợ và tuân thủ lưu vết/audit trail của doanh nghiệp. Không dùng đặc quyền IT để tự phê duyệt nghiệp vụ hoặc thay thế người chịu trách nhiệm nghiệp vụ.
- **Phân quyền in nhãn**: IT mở **Quản trị → Phân Quyền**, tìm nhân viên và cấp/bỏ quyền theo phê duyệt. Chỉ cấp cho người thực sự có nhiệm vụ in; tài khoản không có quyền sẽ không thấy nhóm **In Nhãn Tay**.

## 11. Xử lý tình huống thường gặp

| Tình huống | Cách kiểm tra/xử lý |
|---|---|
| Không thấy menu hoặc nút | Kiểm tra đúng tài khoản/phòng ban; nhờ quản trị xác nhận quyền. Không suy ra rằng hồ sơ không tồn tại chỉ vì menu không hiện. |
| Không tìm thấy mã đơn/lô | Bỏ bộ lọc trạng thái, thử tìm bằng mã chính xác hoặc tên sản phẩm/khách hàng, kiểm tra phân trang. |
| Không gửi/duyệt được hồ sơ | Đọc thông báo lỗi; kiểm tra trường bắt buộc, trạng thái hiện tại và quyền thao tác. Một hồ sơ đã qua bước sau thường không còn nút sửa/gửi ở bước trước. |
| Lô không xuất hiện khi phân bổ | Kiểm tra PKN, QC đã duyệt phiếu, QA đã ban hành, hạn dùng, sản phẩm, tồn khả dụng và lượng đã giữ. Lô chờ QC/QA, không đạt hoặc hết hạn không thể dùng như lô đạt. |
| Không thể nhận PO đủ số lượng | Xem lượng còn xử lý. Ghi số nhận thực tế theo đợt; không vượt phần còn lại. Lập phiếu nhận sau cho phần nhà cung cấp giao bổ sung. |
| Đơn bán thiếu hàng | Kho giữ lượng có sẵn theo lô FEFO; phần thiếu chưa có kế hoạch được gom theo sản phẩm trong Kế hoạch sản xuất bù. Sau sản xuất, nhập kho, QC ghi PKN đạt và duyệt phiếu, QA ban hành lô, Kho mới chọn lô bổ sung cho đơn. |
| Không thấy nguyên liệu để xuất | Kiểm tra BOM gợi ý, kế hoạch đã được duyệt và lô NCC đạt QC còn khả dụng. Liên hệ QA/Kế hoạch để xử lý dữ liệu nguồn. |
| Đã đóng nhưng tồn chưa giảm | Đây là hành vi đúng: đóng gói chưa trừ tồn. Chỉ xác nhận gửi hàng sau khi hàng thực sự rời kho. |
| PKN/COA thiếu hoặc không đạt | Không tự thay trạng thái. Bổ sung hồ sơ, chờ QC xử lý hoặc làm theo quy trình trả hàng; hỏi người phụ trách chất lượng khi chưa rõ. |
| Lưu thất bại/giá trị sai | Sửa trường được báo lỗi, kiểm tra đơn vị và độ chính xác thập phân, tránh nhập dấu phân cách hàng nghìn vào ô số. Gửi lại một lần và xác minh trạng thái trước khi lặp thao tác. |

## 12. Danh sách kiểm tra bàn giao công việc

### Kinh doanh
- [ ] Danh mục khách hàng/NCC chính xác.
- [ ] Đơn có mã, khách hàng/NCC, sản phẩm, số lượng, đơn vị và ngày giao phù hợp.
- [ ] Đã gửi duyệt và theo dõi phản hồi/từ chối.

### Ban Giám Đốc
- [ ] Mở đúng hồ sơ và kiểm tra chi tiết, không duyệt chỉ dựa trên mã/trạng thái.
- [ ] Khi từ chối, ghi lý do đủ rõ để người lập sửa.
- [ ] BOM/plan/đơn mua/đơn bán được duyệt đúng phạm vi ủy quyền.

### QA/QC
- [ ] Hồ sơ COA/PKN và kết quả gắn đúng lô.
- [ ] Số lô sản xuất được gán trước khi xuất nguyên liệu; trạng thái QC và hồ sơ chất lượng được kiểm tra.
- [ ] QC duyệt PKN; QA ban hành lô riêng; lô chưa QA ban hành không được phân bổ.
- [ ] Kết luận đạt/không đạt và lịch sử mã lô được ghi nhận đúng.

### Kế hoạch/Sản xuất
- [ ] BOM đã được duyệt, lượng kế hoạch và quy đổi đơn vị được đối chiếu.
- [ ] Chốt sản lượng thực tế và nguyên liệu trả theo từng lô.
- [ ] Nhãn đã in đúng lô; xác nhận đóng gói sau khi kiểm tra.

### Kho
- [ ] Phiếu nhận ghi đúng số thực nhận, trả tại điểm nhận và lý do.
- [ ] Lô đơn bán được chọn theo FEFO; ngoại lệ về lô hoặc ưu tiên đơn có lý do.
- [ ] Xuất nguyên liệu từ lô đạt QC; không vượt khả dụng.
- [ ] Nhập thành phẩm theo lô và lượng chờ nhận.
- [ ] Chỉ xác nhận gửi hàng khi lô, số lượng và việc gửi thực tế đã được kiểm tra.

---

**Giới hạn tài liệu:** Hướng dẫn được biên soạn theo menu, route và biểu mẫu hiện có trong ứng dụng tại thời điểm rà soát. Quy định chất lượng, hạn mức phê duyệt, chứng từ kế toán, SLA, biểu mẫu ngoài hệ thống và quy trình ngoại lệ cần đối chiếu SOP nội bộ; tài liệu này không tự đặt ra các quy định đó.
