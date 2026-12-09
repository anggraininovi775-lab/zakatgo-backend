FROM php:8.2-apache
RUN apt-get update && apt-get install -y libzip-dev zip unzip git && docker-php-ext-install pdo pdo_mysql zip
RUN a2enmod rewrite
RUN sed -i 's|/var/www/html|/var/www/html/public|g' /etc/apache2/sites-available/000-default.conf /etc/apache2/apache2.conf
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --optimize-autoloader
RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
RUN chown -R ...
RUN touch database/database.sqlite
CMD php artisan migrate --force; apache2-foreground
