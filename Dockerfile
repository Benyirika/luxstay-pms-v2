FROM php:8.3-cli

# Instalar dependencias del sistema y extensiones PHP requeridas (zip, gd, pdo_mysql, bcmath, intl)
RUN apt-get update && apt-get install -y \
    git \
    curl \
    unzip \
    libzip-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libicu-dev \
    libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) pdo_mysql zip gd bcmath intl mbstring \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Instalar Node.js 20 y npm para compilar Vite
RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Instalar Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Copiar archivos del proyecto e instalar dependencias
COPY . .
RUN composer install --no-dev --optimize-autoloader --no-interaction \
    && npm ci --legacy-peer-deps \
    && npm run build

# Asegurar permisos de storage y bootstrap/cache
RUN mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache storage/app/private/id_scans \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 8000

CMD php artisan optimize:clear && php artisan migrate:fresh --force && php artisan db:seed --force && php artisan db:seed --class=DemoDataSeeder --force && php artisan serve --host=0.0.0.0 --port=${PORT:-8000}