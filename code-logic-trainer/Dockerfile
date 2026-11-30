FROM php:8.2-apache

# Install system dependencies and PHP extensions required by Laravel and external databases.
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libonig-dev \
    libxml2-dev \
    libpq-dev \
    zip \
    unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg

# Install Node.js 20.x (Required to compile Vite assets)
RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs

# Clear cache
RUN apt-get clean && rm -rf /var/lib/apt/lists/*

# Install PHP extensions for the configured external MySQL and PostgreSQL databases.
RUN docker-php-ext-install pdo_mysql pdo_pgsql pgsql mbstring exif pcntl bcmath gd

# Get latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy existing application directory contents
COPY . /var/www/html

# Copy apache configuration to point to public root
ENV APACHE_DOCUMENT_ROOT /var/www/html/public
RUN sed -i 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf
RUN sed -i 's!/var/www/!/var/www/html/public!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Enable Apache Rewrite & Headers Modules (Headers needed to forward HTTPS proxy headers)
RUN a2enmod rewrite headers

# Install PHP dependencies
RUN composer install --no-dev --optimize-autoloader

# Install Node dependencies and force fresh build of Tailwind/Vite assets for production
RUN npm ci || npm install
RUN npm run build

# Ensure storage, cache, and public directories exist with full ownership permissions
RUN mkdir -p /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/public/build \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/public \
    && chmod -R u+rwX,g+rwX /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/public

# Copy and configure entrypoint script
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

CMD ["/usr/local/bin/entrypoint.sh"]
