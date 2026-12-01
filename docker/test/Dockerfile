# The bundle's QA image (README.md, Development): Composer's PHP 8.5 with
# pdo_pgsql, for the tests against PostgreSQL, and pcov, for their coverage.
FROM composer:2

RUN apk add --no-cache libpq \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers postgresql-dev \
    && docker-php-ext-install pdo_pgsql \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apk del .build-deps
