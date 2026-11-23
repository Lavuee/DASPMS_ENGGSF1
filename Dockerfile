# DASPMS web app: PHP + Apache.
# The app is served from /DASPMS_ENGGSF1 (same URL path as XAMPP) because
# .htaccess ErrorDocument lines use that path. "/" redirects there.
FROM php:8.4-apache

# pdo_mysql for the database; curl and mbstring are already built into this image.
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers \
    # Let the project's .htaccess files apply (the Debian default is AllowOverride None).
    && sed -ri 's#AllowOverride None#AllowOverride All#g' /etc/apache2/apache2.conf \
    && echo 'ServerName localhost' > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-daspms.ini
COPY docker/zz-daspms.conf /etc/apache2/conf-available/zz-daspms.conf
RUN a2enconf zz-daspms

WORKDIR /var/www/html/DASPMS_ENGGSF1
COPY --chown=www-data:www-data . .

# Folders the app writes to at runtime (uploaded photos, mail/error logs).
RUN mkdir -p logs assets/images/parts assets/images/services \
    && chown -R www-data:www-data logs assets/images/parts assets/images/services

EXPOSE 80
