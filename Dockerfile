# Imagen de desarrollo. docker-compose.yml monta el repo entero sobre
# /var/www/html (bind mount), así que no se buildean assets de Vite acá:
# un `npm run build` en el host ya queda visible dentro del contenedor.
FROM php:8.4-fpm-alpine

# Instalar dependencias del sistema
RUN apk add --no-cache \
    nginx \
    supervisor \
    postgresql-client \
    zip \
    unzip \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    libwebp-dev \
    libzip-dev \
    icu-dev \
    oniguruma-dev \
    libpq-dev \
    linux-headers

# Instalar extensiones PHP
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pgsql \
        gd \
        zip \
        intl \
        mbstring \
        bcmath \
        opcache \
        sockets

# Instalar dependencias de compilación y phpredis (Alpine)
RUN apk add --no-cache --virtual .build-deps autoconf gcc g++ make libtool openssl-dev \
 && pecl install redis \
 && docker-php-ext-enable redis \
 && apk del .build-deps

# Asegurar que la extensión redis quede habilitada (algunas versiones de pecl no crean el ini)
RUN echo "extension=redis.so" > /usr/local/etc/php/conf.d/docker-php-ext-redis.ini || true

# Instalar Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Configurar directorio de trabajo
WORKDIR /var/www/html

# Instalar dependencias PHP primero (aprovecha caché de Docker)
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --optimize-autoloader --no-interaction --no-scripts

# Copiar el resto de la aplicación (en dev, el bind mount lo tapa de todos
# modos; esto solo importa si el contenedor arranca sin el volumen montado)
COPY --chown=www-data:www-data . .

# Ejecutar scripts post-install de Composer (eg. package:discover)
RUN composer run-script post-autoload-dump --no-interaction 2>/dev/null || true

# Configurar permisos
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod -R 775 /var/www/html/storage \
    && chmod -R 775 /var/www/html/bootstrap/cache \
    && mkdir -p /tmp/nginx/client_body /tmp/nginx/fastcgi /tmp/nginx/proxy /tmp/nginx/uwsgi /tmp/nginx/scgi \
    && chown -R www-data:www-data /tmp/nginx \
    && chmod -R 755 /tmp/nginx \
    && chmod 2755 /tmp/nginx

# Asegurarse de que no exista el archivo `public/hot` en la imagen final.
# Si este archivo existe, Laravel/Vite detectará un dev-server y servirá assets
# apuntando a :5173 en lugar de usar los assets construidos.
RUN if [ -f public/hot ]; then rm -f public/hot; fi || true

# Copiar configuraciones
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/custom.ini
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/entrypoint.dev.sh /entrypoint.sh

RUN chmod +x /entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/entrypoint.sh"]
