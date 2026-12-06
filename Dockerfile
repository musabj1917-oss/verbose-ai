FROM php:8.3-apache

# Install system dependencies and PHP extensions required by Verbose AI
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libcurl4-openssl-dev \
        libonig-dev \
        libzip-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        curl \
        mbstring \
        zip \
        opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Production PHP configuration
RUN { \
        echo "expose_php = Off"; \
        echo "upload_max_filesize = 50M"; \
        echo "post_max_size = 50M"; \
        echo "max_execution_time = 120"; \
        echo "memory_limit = 256M"; \
        echo "opcache.enable = 1"; \
        echo "opcache.validate_timestamps = 0"; \
        echo "opcache.max_accelerated_files = 10000"; \
        echo "opcache.memory_consumption = 128"; \
    } > /usr/local/etc/php/conf.d/verbose.ini

WORKDIR /var/www/html

# Copy application source
COPY public/ ./public/
COPY src/ ./src/
COPY templates/ ./templates/
COPY bin/ ./bin/

# Configure Apache DocumentRoot to public/ and route all requests to public/index.php
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '<Directory /var/www/html/public>\n\tOptions -Indexes +FollowSymLinks\n\tAllowOverride None\n\tRequire all granted\n\tFallbackResource /index.php\n</Directory>\n' \
        > /etc/apache2/conf-available/verbose-routing.conf \
    && a2enconf verbose-routing

# Support dynamic $PORT injected by Render, Railway, Fly.io, or Cloudflare Containers
ENV PORT=8080
EXPOSE 8080

CMD ["sh", "-c", "sed -ri \"s/Listen 80/Listen ${PORT}/g\" /etc/apache2/ports.conf && sed -ri \"s/:80>/:${PORT}>/g\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
