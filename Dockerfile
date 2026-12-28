FROM php:8.2-apache

# Install dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    libzip-dev \
    nodejs \
    npm \
    libsqlite3-dev \
    sqlite3 \
    libpq-dev

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql pdo_pgsql pgsql mbstring exif pcntl bcmath gd pdo_sqlite zip

# Enable Apache mod_rewrite & headers, and hide PHP/Apache versions (SEC-03, RT-14)
# Overwrite Debian's default security.conf (which sets ServerTokens OS) AND add z-security-hardening.conf (loaded last alphabetically)
RUN a2enmod rewrite headers \
    && printf "ServerTokens Prod\nServerSignature Off\nTraceEnable Off\n" > /etc/apache2/conf-available/security.conf \
    && printf "ServerTokens Prod\nServerSignature Off\nTraceEnable Off\n<IfModule mod_headers.c>\n    Header always unset X-Powered-By\n</IfModule>\n" > /etc/apache2/conf-available/z-security-hardening.conf \
    && a2enconf security z-security-hardening \
    && printf "expose_php = Off\n" > /usr/local/etc/php/conf.d/security.ini

# Update Apache DocumentRoot to public folder
ENV APACHE_DOCUMENT_ROOT /var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf
RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# Get Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# 1. Install Node modules and build frontend
COPY package.json package-lock.json* ./
RUN npm install

COPY vite.config.js ./
COPY resources/ resources/
COPY tailwind.config.js* postcss.config.js* ./
RUN npm run build

# 2. Install PHP dependencies
COPY composer.json composer.lock* ./
RUN composer install --no-scripts --no-autoloader

# 3. Copy the rest of the project
COPY . .

# Generate optimized autoload files
RUN composer dump-autoload --optimize

# Default App & Mail Environment Configuration
ENV APP_NAME="PENAPICT App"
ENV BREVO_SENDER_EMAIL=yesokegass@gmail.com
ENV MAIL_MAILER=failover
ENV MAIL_SCHEME=smtps
ENV MAIL_HOST=smtp.gmail.com
ENV MAIL_PORT=465
ENV MAIL_USERNAME=notifsistem19@gmail.com
ENV MAIL_PASSWORD=nshtclqmonmilfjw
ENV MAIL_FROM_ADDRESS=notifsistem19@gmail.com
ENV MAIL_FROM_NAME="PENAPICT App"

# Set permissions
RUN mkdir -p /app/database /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache
RUN touch /app/database/database.sqlite /var/www/html/database/database.sqlite || true
RUN chmod -R 777 /app /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache
RUN chown -R www-data:www-data /app /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache

# Create a startup script
RUN echo '#!/bin/bash\n\
    TARGET_DB="${DB_DATABASE:-/var/www/html/database/database.sqlite}"\n\
    TARGET_DIR=$(dirname "$TARGET_DB")\n\
    mkdir -p "$TARGET_DIR" /app/database /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache\n\
    touch "$TARGET_DB" /app/database/database.sqlite /var/www/html/database/database.sqlite || true\n\
    chmod -R 777 "$TARGET_DIR" /app /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache || true\n\
    chown -R www-data:www-data "$TARGET_DIR" /app /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache || true\n\
    \n\
    # Update Apache to listen on Render PORT\n\
    sed -i "s/80/${PORT:-8000}/g" /etc/apache2/sites-available/000-default.conf /etc/apache2/ports.conf\n\
    \n\
    # Clear cache to guarantee latest views and routes are loaded\n\
    php artisan optimize:clear || true\n\
    \n\
    # Run database migrations automatically\n\
    php artisan migrate --force >> /var/www/html/storage/logs/migrate.log 2>&1 || true\n\
    php artisan storage:link || true\n\
    \n\
    # Enforce production/staging security mode and APP_DEBUG=false (RT-06)\n\
    export APP_ENV="${APP_ENV:-production}"\n\
    if [ "$APP_ENV" = "production" ] || [ "$APP_ENV" = "staging" ]; then\n\
    export APP_DEBUG=false\n\
    php artisan config:cache || true\n\
    fi\n\
    \n\
    # Seed isolated staging test accounts ONLY when explicitly enabled in staging env\n\
    if [ "$APP_ENV" = "staging" ] && [ "${STAGING_AUTO_SETUP:-false}" = "true" ]; then\n\
    php artisan staging:setup --if-empty || true\n\
    fi\n\
    \n\
    # Ensure today daily persistent backup exists (RT-05)\n\
    php artisan db:backup-daily --if-missing-today || true\n\
    \n\
    # Run Laravel scheduler loop in background for daily automated backups & reminders\n\
    (while true; do sleep 60; php artisan schedule:run >> /var/www/html/storage/logs/scheduler.log 2>&1 || true; done) &\n\
    \n\
    # Ensure permissions after migrations\n\
    chmod -R 777 "$TARGET_DIR" /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache || true\n\
    chown -R www-data:www-data "$TARGET_DIR" /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache || true\n\
    \n\
    # Start apache in foreground\n\
    apache2-foreground' > /usr/local/bin/start.sh

RUN chmod +x /usr/local/bin/start.sh

CMD ["/usr/local/bin/start.sh"]
