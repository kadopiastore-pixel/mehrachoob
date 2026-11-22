FROM wordpress:6.8-php8.2-apache

# Redis object cache (PRD §2.1) + intl for Persian/Jalali formatting
RUN apt-get update \
 && apt-get install -y --no-install-recommends libicu-dev \
 && docker-php-ext-install intl \
 && pecl install redis \
 && docker-php-ext-enable redis \
 && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY php.ini /usr/local/etc/php/conf.d/zz-woodshop.ini
