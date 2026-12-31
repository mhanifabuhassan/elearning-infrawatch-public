FROM php:8.3.38-fpm-bookworm@sha256:9fb1ae5da3e6593cf37d1194317f3334325f5fbd8f75f7c6d9dba6467e1ceba5
RUN docker-php-ext-install -j2 pdo_mysql \
 && php -r 'foreach (["pdo_mysql","curl","fileinfo","mbstring","openssl","xml","dom","tokenizer"] as $m) if (!extension_loaded($m)) exit(1);' \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && mkdir -p /run/iw /srv/app/storage/app /srv/app/storage/logs /srv/app/storage/framework/cache/data /srv/app/storage/framework/views /srv/app/storage/framework/sessions \
 && chown -R 33:33 /run/iw /srv/app/storage
COPY pool.conf /usr/local/etc/php-fpm.d/zzzz-infrawatch.conf
WORKDIR /srv/app
USER 33:33
RUN php-fpm -t
