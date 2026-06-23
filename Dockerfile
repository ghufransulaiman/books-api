FROM php:8.2-cli
RUN apt-get update && apt-get install -y unzip git
RUN docker-php-ext-install pdo pdo_mysql
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN composer install --no-dev --optimize-autoloader
CMD php -S 0.0.0.0:$PORT -t public
