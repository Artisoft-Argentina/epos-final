# La imagen de desarrollo más pcov, para medir la cobertura de los tests.
ARG APP_IMAGE
FROM ${APP_IMAGE}
USER root
RUN apk add --no-cache --virtual .pcov-deps $PHPIZE_DEPS linux-headers \
 && pecl install pcov \
 && docker-php-ext-enable pcov \
 && apk del .pcov-deps
