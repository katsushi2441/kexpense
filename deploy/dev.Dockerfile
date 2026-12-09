FROM composer:2
RUN apk add --no-cache icu-dev icu-data-full && docker-php-ext-install intl
