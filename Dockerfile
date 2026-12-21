FROM php:8.4-apache

# Systemwerkzeuge und PHP-Erweiterungen für PDF-Verarbeitung
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev \
        libzip-dev \
        qpdf \
    && docker-php-ext-install curl zip \
    && rm -rf /var/lib/apt/lists/*

# Datei-Uploads
RUN printf "upload_max_filesize=50M\npost_max_size=60M\n" \
    > /usr/local/etc/php/conf.d/uploads.ini

# PHP-Dokumentwurzel auf den Projektordner public setzen
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
        /etc/apache2/sites-available/000-default.conf \
        /etc/apache2/apache2.conf

WORKDIR /var/www/html

# App-Dateien in die Verzeichnisstruktur kopieren, die der PHP-Code erwartet
COPY public/ /var/www/html/public/
COPY src/ /var/www/html/src/
COPY analytics/ /var/www/analytics/
COPY storage/templates/ /var/www/storage/templates/

# Laufzeitverzeichnisse anlegen und Apache Leserechte geben
RUN mkdir -p /var/www/storage/output /var/www/storage/analytics \
    && chown -R www-data:www-data /var/www/html /var/www/src /var/www/analytics /var/www/storage \
    && find /var/www -type d -exec chmod 755 {} \; \
    && find /var/www -type f -exec chmod 644 {} \;

# Render leitet HTTP an den Port 80 des Containers weiter.
EXPOSE 80
