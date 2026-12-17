# Poster Printer - PHP 8.3 + Apache application image.
#
# Serves html/ with conf/, libs/, vendor/, templates/ and posters/ as siblings
# one level up (the layout the app's bootstrap expects). Uploaded posters and
# the log live OUTSIDE the web root and are mounted as volumes.
FROM php:8.3-apache

# --- System packages -------------------------------------------------------
#  imagemagick + ghostscript : Imagick rasterizes PDF/TIFF/JPG posters into
#                              thumbnail/fullsize previews (libs/poster.class).
#  libreoffice               : converts PPT/PPTX posters to an image.
#  libldap / libmagickwand   : build deps for the ldap + imagick PHP extensions.
RUN apt-get update && apt-get install -y --no-install-recommends \
        imagemagick ghostscript libmagickwand-dev \
        libreoffice \
        libldap2-dev \
        libzip-dev unzip git \
    && rm -rf /var/lib/apt/lists/*

# --- PHP extensions --------------------------------------------------------
RUN docker-php-ext-configure ldap --with-libdir=lib/$(uname -m)-linux-gnu/ \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql ldap zip \
    && pecl install imagick \
    && docker-php-ext-enable imagick

# Debian ships ImageMagick with PDF/PS reading disabled; re-enable so Imagick
# can rasterize PDF posters (Ghostscript does the actual decode).
RUN set -eux; \
    for p in /etc/ImageMagick-6/policy.xml /etc/ImageMagick-7/policy.xml; do \
        [ -f "$p" ] || continue; \
        sed -i 's#.*rights="none" pattern="PDF".*#  <policy domain="coder" rights="read\|write" pattern="PDF" />#' "$p"; \
        sed -i 's#.*rights="none" pattern="PS".*#  <policy domain="coder" rights="read\|write" pattern="PS" />#' "$p"; \
        sed -i 's#.*rights="none" pattern="LABEL".*#  <policy domain="coder" rights="read\|write" pattern="LABEL" />#' "$p"; \
    done

# --- Apache ----------------------------------------------------------------
ENV APP_DIR=/var/www/posterprinter
RUN a2enmod rewrite headers
COPY docker/000-posterprinter.conf /etc/apache2/sites-available/000-default.conf

# Upload limits sized for large TIFF/PDF posters.
RUN { \
      echo 'upload_max_filesize=200M'; \
      echo 'post_max_size=205M'; \
      echo 'memory_limit=512M'; \
      echo 'max_execution_time=180'; \
    } > /usr/local/etc/php/conf.d/posterprinter.ini

# --- Composer + application ------------------------------------------------
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR ${APP_DIR}
COPY . ${APP_DIR}

# Install PHP deps, then publish the web-served front-end assets into
# html/vendor. composer.json does this copy in post-update-cmd, which does NOT
# run on `composer install`, so we replicate it explicitly for a deterministic
# image.
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && mkdir -p html/vendor/twbs html/vendor/components html/vendor/fortawesome \
    && cp -R vendor/twbs/bootstrap        html/vendor/twbs/ \
    && cp -R vendor/components/jquery      html/vendor/components/ \
    && cp -R vendor/components/jqueryui    html/vendor/components/ \
    && cp -R vendor/fortawesome/font-awesome html/vendor/fortawesome/

# Runtime dirs (uploads + log) owned by Apache; real contents come from volumes.
RUN mkdir -p posters log && chown -R www-data:www-data posters log

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["entrypoint.sh"]
CMD ["apache2-foreground"]
