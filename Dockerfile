# Green Harvest - صورة PHP + Apache جاهزة لأي منصة بتشغل Docker
FROM php:8.2-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libfreetype6-dev default-mysql-client \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" gd pdo_mysql opcache \
 && a2enmod rewrite headers expires \
 && rm -rf /var/lib/apt/lists/*

# إعدادات PHP للإنتاج
RUN { \
      echo 'expose_php = Off'; \
      echo 'display_errors = Off'; \
      echo 'log_errors = On'; \
      echo 'upload_max_filesize = 6M'; \
      echo 'post_max_size = 8M'; \
      echo 'memory_limit = 192M'; \
      echo 'session.cookie_httponly = 1'; \
    } > /usr/local/etc/php/conf.d/gh.ini

WORKDIR /var/www/html
# cache-bust: 1798133833
COPY . /var/www/html/

# صلاحيات مجلد التخزين
RUN mkdir -p storage/logs storage/uploads \
 && chown -R www-data:www-data storage \
 && chmod -R 775 storage

# المنصة بتحدد المنفذ في PORT؛ بيتظبط وقت التشغيل في entrypoint.sh
ENV PORT=8080

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["apache2-foreground"]
