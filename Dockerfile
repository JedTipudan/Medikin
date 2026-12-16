FROM php:8.2-apache

# Install PDO MySQL extension and enable Apache rewrite + headers modules
RUN docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite headers

# Set DocumentRoot to /var/www/html/public and allow .htaccess overrides
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '<Directory /var/www/html/public>\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/medikin.conf \
    && a2enconf medikin

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p /var/www/html/storage/backups \
    && chown -R www-data:www-data /var/www/html/storage

# Railway injects a dynamic $PORT at runtime; configure Apache to listen on it
CMD sh -c 'PORT_VAL="${PORT:-8080}"; \
    sed -ri "s/Listen 80/Listen ${PORT_VAL}/g" /etc/apache2/ports.conf; \
    sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT_VAL}>/g" /etc/apache2/sites-available/000-default.conf; \
    exec apache2-foreground'
