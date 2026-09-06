# Sử dụng image PHP 8.3 FPM làm môi trường cơ sở
FROM php:8.3-fpm

# Thiết lập thư mục làm việc đồng bộ với cấu hình Docker Compose
WORKDIR /var/www

# Cài đặt các gói hệ thống và thư viện cần thiết
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    zip \
    unzip

# Cài đặt các PHP extensions hỗ trợ Laravel và MySQL
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath zip gd xml

# Cài đặt Composer để quản lý dependencies PHP
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Cài đặt Node.js và NPM để xử lý các tài nguyên Frontend
RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs

# Mở port mặc định của PHP-FPM để Nginx kết nối
EXPOSE 9000

# Lệnh khởi chạy PHP-FPM
CMD ["php-fpm"]