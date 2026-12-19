########################
# Base Image
########################
FROM bnussbau/serversideup-php:8.5-fpm-nginx-alpine-imagick-chromium@sha256:18ad58f96a91ab2e93c0291ceb19998e6318000e44e93fde3f5b4d69200e37d5 AS base

LABEL org.opencontainers.image.source=https://github.com/usetrmnl/larapaper
LABEL org.opencontainers.image.description="LaraPaper"
LABEL org.opencontainers.image.licenses=MIT

ARG APP_VERSION
ENV APP_VERSION=${APP_VERSION}

ENV AUTORUN_ENABLED="true"

# Mark trmnl-liquid-cli as installed
ENV TRMNL_LIQUID_ENABLED=1

# Switch to the root user so we can do root things
USER root

COPY --chown=www-data:www-data --from=bnussbau/trmnl-liquid-cli:0.3.0 /usr/local/bin/trmnl-liquid-cli /usr/local/bin/

# Set the working directory
WORKDIR /var/www/html

# Copy the application files
COPY --chown=www-data:www-data . /var/www/html
COPY --chown=www-data:www-data .env.example .env

# Install the composer dependencies
# --no-cache: keep the Composer download cache (~35 MB) out of the image
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-cache

########################
# Assets Image
########################
FROM node:26-alpine AS assets

# Copy the application
COPY --from=base /var/www/html /app

# Set the working directory
WORKDIR /app

# Puppeteer only drives the system Chromium: skip its own browser download
ENV PUPPETEER_SKIP_DOWNLOAD=true

# Install the node dependencies and build the assets
RUN npm ci --no-audit \
    && npm run build

########################
# Node Runtime Image
########################
FROM assets AS node-runtime

# At runtime only Browsershot needs Node, and it only loads `puppeteer`.
# Keep puppeteer and its dependencies at the versions locked in
# package-lock.json and drop the build tooling (vite, tailwind, oxlint...).
RUN node -e "const fs=require('fs');const p=JSON.parse(fs.readFileSync('package.json'));p.dependencies={puppeteer:p.dependencies.puppeteer};for(const k of ['devDependencies','optionalDependencies','overrides'])delete p[k];fs.writeFileSync('package.json',JSON.stringify(p,null,4))" \
    && npm prune --omit=dev --omit=optional --no-audit --no-fund \
    && find node_modules -mindepth 1 -type d -empty -delete \
    && node -e "require.resolve('puppeteer')"

########################
# Production Image
########################
FROM base AS production

RUN printf '%s\n' '[www]' 'listen = 127.0.0.1:9000' > /usr/local/etc/php-fpm.d/zz-larapaper.conf

# Copy the assets from the assets image
COPY --chown=www-data:www-data --from=assets /app/public/build /var/www/html/public/build
COPY --chown=www-data:www-data --from=node-runtime /app/node_modules /var/www/html/node_modules
# Drop back to the www-data user
USER www-data
