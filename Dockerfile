FROM --platform=$BUILDPLATFORM composer:2 AS build
WORKDIR /app
COPY LICENSE composer.json composer.lock ./
COPY bin bin
COPY src src
# What dbsnag --version shows
ARG VERSION=dev-main
RUN COMPOSER_ROOT_VERSION=$VERSION composer install --no-dev --no-interaction --no-progress --classmap-authoritative --ignore-platform-reqs

FROM alpine:3.23
LABEL org.opencontainers.image.source=https://github.com/abdullahrather/dbsnag org.opencontainers.image.licenses=MIT
RUN apk add --no-cache php84 php84-ctype php84-mbstring php84-opcache php84-pdo_mysql php84-pdo_pgsql \
    && printf 'memory_limit=-1\nopcache.enable_cli=1\nopcache.jit=tracing\nopcache.jit_buffer_size=64M\n' > /etc/php84/conf.d/dbsnag.ini \
    && mkdir -m 777 /work
COPY --from=build /app /app
USER 1000
WORKDIR /work
ENTRYPOINT ["php84", "/app/bin/dbsnag"]
