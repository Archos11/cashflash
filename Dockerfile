FROM php:8.3-apache

# Dependensi PostgreSQL, XML, dan upload
RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates \
    libpq-dev \
    libxml2-dev \
    curl \
    && docker-php-ext-install pdo_pgsql fileinfo simplexml \
    && rm -rf /var/lib/apt/lists/*

# Apache: wajib mendengarkan port 3000
RUN a2enmod rewrite headers \
    && sed -ri 's/^Listen 80$/Listen 3000/' /etc/apache2/ports.conf \
    && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:3000>/' \
    /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's!/var/www/html! /var/www/html/public!g' \
    /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's! /var/www/html/public!/var/www/html/public!g' \
    /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' \
    'ServerName localhost' \
    '<Directory /var/www/html/public>' \
    '    AllowOverride All' \
    '    Require all granted' \
    '</Directory>' \
    > /etc/apache2/conf-available/cashflash.conf \
    && a2enconf cashflash

# Konfigurasi PHP produksi
RUN printf '%s\n' \
    'allow_url_fopen=On' \
    'file_uploads=On' \
    'memory_limit=256M' \
    'upload_max_filesize=8M' \
    'post_max_size=8M' \
    'max_execution_time=120' \
    'display_errors=Off' \
    'log_errors=On' \
    'error_log=/dev/stderr' \
    > /usr/local/etc/php/conf.d/cashflash.ini

WORKDIR /var/www/html

COPY . /var/www/html/

# Direktori penyimpanan CashFlash
RUN mkdir -p \
    storage/private/cache/crypto \
    storage/private/cache/yahoo \
    storage/private/evidence \
    && chown -R www-data:www-data storage

EXPOSE 3000

CMD ["apache2-foreground"]
