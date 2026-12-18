# DLNH ERP

Hệ thống ERP nội bộ của Công ty Dược liệu Ninh Hiệp, xây dựng bằng Laravel 12, PHP 8.2 trở lên, MySQL và giao diện Blade/Vite. Tài liệu này dành cho lập trình viên tiếp nhận, phát triển và xử lý lỗi.

## Bắt đầu trên Windows

### Yêu cầu

- Git, PHP 8.2+ và Composer.
- Docker Desktop đang chạy.
- Kết nối mạng khi cài dependencies lần đầu.

> Docker image được build từ `vendor/laravel/sail/runtimes/8.5`, nên cần cài Composer dependencies trước khi build.

### Cài và chạy lần đầu

Mở PowerShell tại thư mục dự án:

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
composer install
```

Mở `.env` và cấu hình các giá trị phát triển cục bộ. Ví dụ:

```dotenv
APP_NAME="DLNH ERP"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=dlnh_erp
DB_USERNAME=sail
DB_PASSWORD=password
WWWUSER=1000
WWWGROUP=1000
```

Chỉ dùng mật khẩu ví dụ trên cho máy phát triển dùng riêng; không đưa thông tin đăng nhập thật vào Git. Tạo khóa ứng dụng rồi khởi động Docker:

```powershell
php artisan key:generate
docker compose up -d --build
docker compose ps
```

Chờ dịch vụ `mysql` sẵn sàng, sau đó tạo/cập nhật schema và build giao diện:

```powershell
docker compose exec laravel.test php artisan migrate
docker compose exec laravel.test npm install
docker compose exec laravel.test npm run build
```

Mở <http://localhost:8000>. Muốn dừng các container:

```powershell
docker compose down
```

Không thêm `-v` vào lệnh dừng nếu cần giữ dữ liệu MySQL trong volume. Nếu máy đã có `.env`, không ghi đè file đó; kiểm tra và cập nhật từng giá trị cần thiết. Không chạy seeder trên môi trường dùng dữ liệu thật; xem [hướng dẫn phát hành](docs/production-deployment.md) trước mọi thao tác production.

## Làm việc hằng ngày

Khởi động Docker Desktop rồi chạy:

```powershell
docker compose up -d
docker compose exec laravel.test php artisan test
```

Chạy một test hoặc nhóm test cụ thể:

```powershell
docker compose exec laravel.test php artisan test --filter=NotificationBellTest
```

Sau khi sửa CSS, JavaScript hoặc Blade có dùng Vite, build lại assets:

```powershell
docker compose exec laravel.test npm run build
```

Các lệnh Artisan khác chạy bên trong container theo cùng mẫu, ví dụ:

```powershell
docker compose exec laravel.test php artisan route:list
docker compose exec laravel.test php artisan config:clear
```

## Tìm nơi cần sửa khi có lỗi

1. Ghi lại URL/trang, thao tác vừa làm, tài khoản hoặc vai trò, dữ liệu liên quan, thời điểm và thông báo lỗi. Tái hiện lỗi trên môi trường phát triển hoặc staging; không thử nghiệm bằng cách sửa trực tiếp dữ liệu production.
2. Với lỗi giao diện/trang, lần theo luồng: `routes/web.php` → controller trong `app/Http/Controllers/` → view trong `resources/views/`. Form có thể còn liên quan tới validation ở `app/Http/Requests/` và JavaScript trong `resources/js/`.
3. Với lỗi quy tắc nghiệp vụ, kiểm tra service trong `app/Services/`, model/quan hệ trong `app/Models/`, và các nơi khác cập nhật cùng trạng thái hoặc sổ kho.
4. Với lỗi dữ liệu, kiểm tra migrations trong `database/migrations/`; migration cho biết lịch sử thay đổi schema, còn model/controller cho biết cách ứng dụng đang dùng dữ liệu.
5. Đọc log khi tái hiện lỗi:

   ```powershell
   Get-Content .\storage\logs\laravel.log -Tail 100
   docker compose logs --tail 100 laravel.test
   docker compose logs --tail 100 mysql
   ```

6. Sửa xong, chạy test liên quan và kiểm tra lại luồng nghiệp vụ bị ảnh hưởng. Với thay đổi tồn kho, trạng thái duyệt, quyền hoặc lô, kiểm thử hồi quy cả các bước liền kề.

Để tìm nhanh tên route, controller, service hoặc thông báo lỗi trong PowerShell:

```powershell
Select-String -Path .\routes\web.php -Pattern "từ-khóa"
Get-ChildItem .\app,.\resources -Recurse -File | Select-String -Pattern "từ-khóa"
```

## Lưu ý an toàn và dữ liệu

- Không chạy `php artisan migrate:fresh` trên cơ sở dữ liệu có dữ liệu cần giữ: lệnh này xóa các bảng trước khi tạo lại.
- Không sửa migration đã áp dụng trên môi trường dùng chung/production; tạo migration mới và kiểm thử trên database riêng.
- Không chạy seeder, thay đổi `.env`, xóa dữ liệu hoặc áp dụng migration production nếu chưa được người phụ trách cho phép.
- Không ghi mật khẩu, khóa ứng dụng, dữ liệu cá nhân hoặc nội dung nhạy cảm từ log vào commit hay ticket.
- Quy trình triển khai production và sao lưu/khôi phục được ghi trong [docs/production-deployment.md](docs/production-deployment.md).

## Tài liệu trong dự án

- [Hướng dẫn sử dụng theo vai trò và quy trình nghiệp vụ](docs/user-guide.md)
- [Bản đồ route, controller, view, model và dữ liệu](docs/system-admin-map.md)
- [Kế hoạch kiểm thử, ghi nhận lỗi và hồi quy](docs/test-plan.md)
- [Quy trình triển khai production bằng Docker và Git](docs/production-deployment.md)
- [Ghi chú triển khai quy trình nhập kho và QC](WAREHOUSE_IMPLEMENTATION.md)
- [Tóm tắt công việc nhập kho và QC](WORK_SUMMARY.md)

## Các thư mục chính

| Đường dẫn | Nội dung |
|---|---|
| `routes/` | Khai báo URL và route name |
| `app/Http/Controllers/` | Điều phối request và phản hồi |
| `app/Http/Requests/` | Validation request |
| `app/Models/` | Model và quan hệ dữ liệu |
| `app/Services/` | Luồng nghiệp vụ dùng chung |
| `resources/views/` | Giao diện Blade |
| `resources/js/`, `resources/css/` | JavaScript và CSS |
| `database/migrations/` | Migration sau baseline và khởi tạo bộ đếm nhãn |
| `database/legacy-migrations/` | Migration lịch sử, chỉ chạy khi nâng cấp database cũ |
| `database/schema/` | Schema nền cho database mới |
| `tests/Feature/`, `tests/Unit/` | Kiểm thử tích hợp và unit |
| `storage/logs/` | Log ứng dụng Laravel |
