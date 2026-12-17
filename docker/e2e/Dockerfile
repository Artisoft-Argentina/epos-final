# PHP con Chromium para los tests de navegador. Va sobre Debian porque
# Playwright no soporta Alpine, la base de la imagen de la app.
FROM php:8.4-cli-trixie

COPY --from=node:22-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
 && install-php-extensions bcmath gd intl pcntl pdo_pgsql sockets zip

ENV PLAYWRIGHT_BROWSERS_PATH=/opt/playwright
WORKDIR /var/www/html
RUN npm install --no-save --no-audit --no-fund playwright@1.56.1 \
 && node_modules/.bin/playwright install --with-deps --only-shell chromium \
 && rm -rf /root/.npm /var/lib/apt/lists/*
