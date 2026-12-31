# Built from the root of the repository: docker build -f web/Dockerfile .
FROM --platform=$BUILDPLATFORM node:24-alpine AS pages
WORKDIR /app
COPY web/package.json web/package-lock.json web/.npmrc ./
RUN npm ci --no-audit --no-fund
COPY web/vite.config.ts web/tsconfig.json ./
COPY web/resources resources
RUN npm run build

FROM --platform=$BUILDPLATFORM composer:2 AS build
WORKDIR /app
COPY LICENSE composer.json ./
COPY bin bin
COPY src src
COPY web web
# A copy instead of a link, so that the finished image needs this one folder only
RUN cd web && COMPOSER_MIRROR_PATH_REPOS=1 composer install --no-dev --no-interaction --no-progress --no-scripts --classmap-authoritative --ignore-platform-reqs
COPY --from=pages /app/public/build web/public/build

FROM alpine:3.23
LABEL org.opencontainers.image.source=https://github.com/abdullahrather/dbsnag org.opencontainers.image.licenses=MIT
RUN apk add --no-cache caddy php84 php84-ctype php84-dom php84-fileinfo php84-fpm php84-mbstring php84-opcache php84-openssl php84-pcntl php84-pdo_mysql php84-pdo_pgsql php84-pdo_sqlite php84-posix php84-session php84-tokenizer php84-xml \
    && mkdir -p /data && chown 1000:1000 /data
COPY web/docker/php.ini /etc/php84/conf.d/dbsnag.ini
COPY web/docker/fpm.conf /etc/php84/php-fpm.d/www.conf
COPY web/docker/Caddyfile /etc/caddy/Caddyfile
COPY web/docker/start.sh /start.sh
COPY --from=build /app/web /app
ENV APP_NAME=dbsnag APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr LOG_STDERR_FORMATTER="" SESSION_ENCRYPT=true DB_DATABASE=/data/dbsnag.sqlite DB_QUEUE_RETRY_AFTER=2592000 \
    LARAVEL_STORAGE_PATH=/tmp/storage APP_SERVICES_CACHE=/tmp/services.php APP_PACKAGES_CACHE=/tmp/packages.php APP_CONFIG_CACHE=/tmp/config.php APP_ROUTES_CACHE=/tmp/routes.php \
    XDG_DATA_HOME=/tmp XDG_CONFIG_HOME=/tmp
USER 1000
WORKDIR /app
VOLUME /data
EXPOSE 8080
HEALTHCHECK --interval=30s --start-period=20s CMD wget -qO /dev/null http://127.0.0.1:8080/up
CMD ["sh", "/start.sh"]
