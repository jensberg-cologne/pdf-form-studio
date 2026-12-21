FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y \
        libcurl4-openssl-dev \
        libzip-dev \
        qpdf \
    && docker-php-ext-install curl zip \
    && rm -rf /var/lib/apt/lists/*

RUN echo "upload_max_filesize=50M" \
    > /usr/local/etc/php/conf.d/uploads.ini \
    && echo "post_max_size=60M" \
    >> /usr/local/etc/php/conf.d/uploads.ini

RUN echo "display_errors=On" \
    > /usr/local/etc/php/conf.d/development.ini \
    && echo "error_reporting=E_ALL" \
    >> /usr/local/etc/php/conf.d/development.ini

WORKDIR /var/www/html