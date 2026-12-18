# Phát hành DLNH ERP bằng Docker và Git

## Quyền chạy lệnh cơ sở dữ liệu

- `migrate:fresh` chỉ dành cho môi trường phát triển hoặc staging có dữ liệu bỏ được. Lệnh này xóa toàn bộ bảng; không chạy trên production, kể cả kèm `--seed`.
- Production chỉ chạy migration cộng dồn bằng `docker compose exec laravel.test php artisan migrate --force`.
- Người được phép phát hành là quản trị hệ thống được công ty chỉ định, có quyền vào máy chủ và cơ sở dữ liệu. Người này cần xác nhận đúng máy/môi trường, bản sao lưu gần nhất và kế hoạch khôi phục trước khi áp dụng migration.
- `database/schema/mysql-schema.sql` là baseline cho database MySQL trống; `database/schema/sqlite-schema.sql` phục vụ SQLite. Hai baseline không chứa dữ liệu nghiệp vụ hoặc lịch sử migration. Migration trong `database/migrations` tiếp tục khởi tạo bộ đếm mã nhãn và chứa các thay đổi mới sau baseline.
- Các migration trước baseline được lưu trong `database/legacy-migrations`, không tự chạy. Chỉ khi nâng cấp database cũ có lịch sử migration phù hợp, sau khi sao lưu và kiểm thử, chạy `php artisan migrate --path=database/legacy-migrations --force` rồi chạy `php artisan migrate --force`. Không chạy lại các migration lưu trữ trên database mới tạo từ baseline.
- Khi cập nhật baseline bằng `schema:dump`, không đưa lịch sử migration hoặc dữ liệu nghiệp vụ vào file dump; giữ migration `2026_11_18_120000_seed_manual_label_sequence` để khởi tạo bộ đếm mã nhãn trên database mới.
- `DatabaseSeeder` tạo phòng ban và tài khoản nhân viên ban đầu bằng `UserSeeder`, trong đó có mật khẩu dùng chung khai báo trong mã nguồn. Chỉ chạy seeder này sau khi được duyệt trên môi trường phát triển; không chạy trên production và phải đổi mật khẩu trước khi mở truy cập.
- Tài khoản nhân viên được IT cấp qua phần Quản trị người dùng; mật khẩu ban đầu phải từ 12 ký tự, có chữ hoa, chữ thường, số và ký hiệu. Không lưu mật khẩu dùng chung trong Git, Docker image hay file seed.

## Quy trình phát hành

1. Tạo commit/tag Git đã được rà soát và chuyển đúng phiên bản đó lên máy chủ.
2. Xác nhận cấu hình `.env` là production, `APP_DEBUG=false`, thông tin DB đúng và có bản sao lưu đã kiểm tra khả năng khôi phục.
3. Nếu đợt phát hành có thay đổi database, đặt ứng dụng vào maintenance mode:

   ```powershell
   docker compose exec laravel.test php artisan down
   ```

4. Áp dụng migration, không xóa database:

   ```powershell
   docker compose exec laravel.test php artisan migrate --force
   ```

5. Làm mới cache cấu hình/route/view nếu cấu hình ứng dụng yêu cầu, rồi mở lại ứng dụng:

   ```powershell
   docker compose exec laravel.test php artisan optimize
   docker compose exec laravel.test php artisan up
   ```

6. Kiểm tra đăng nhập, quyền theo vai trò và các luồng chính; nếu có lỗi dữ liệu, dừng ghi nhận giao dịch và thực hiện kế hoạch khôi phục đã chuẩn bị.

Không chạy `migrate:fresh`, không chạy seeder tạo dữ liệu thử trên production, và không dùng `git reset --hard` trên máy chủ để thay thế quy trình phát hành.
