# syntax=docker/dockerfile:1
#
# Prodmee web image (PROD-COMPOSE-01, rulings C2, C4, C8): the built app served by an unprivileged nginx
# on :8080, plain HTTP. It proxies /api/ to the API container (the same split as CloudFront's /api/*
# behaviour on staging) and sets the headers CloudFront sets. One image for every environment: the
# storage origin, the API's address and the trusted proxy ranges are read when the container starts.
#
#   docker build -t prodmee-web web/
#   docker run -e STORAGE_ORIGIN=https://<files bucket origin> -e API_UPSTREAM=api:8080 prodmee-web
#
# No secret, no env file, no value of any environment in the image.

ARG NODE_IMAGE=node:26-alpine@sha256:86e5f875d14818ce8131f24a3e8936c20694140045b8f03b645e60534852424e
ARG NGINX_IMAGE=nginxinc/nginx-unprivileged:1.29-alpine@sha256:0c79d56aee561a1d81c63f00eee5fb5fe29279560cdc55e91425133104c7fbe6

FROM ${NODE_IMAGE} AS build
WORKDIR /web
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY . .
# The storage origin is a placeholder here; the container's start script replaces it in index.html
# (and the CSP header takes the same value), so no environment is built into the image.
RUN VITE_STORAGE_ORIGIN=https://storage-origin.invalid npm run build \
    && grep -q 'https://storage-origin.invalid' dist/index.html

FROM ${NGINX_IMAGE} AS runtime
USER root
# Alpine's security fixes at build time (TD-009, as the API image's apt upgrade): the scan finds no HIGH
# or CRITICAL vulnerability with a fix. PACKAGES_REFRESH (CI passes the day's date) re-runs it once a day
# on a cached build; the publish build has no cache. curl is not used (the health check uses wget).
ARG PACKAGES_REFRESH=none
RUN echo "packages refreshed: ${PACKAGES_REFRESH}" \
    && apk upgrade --no-cache \
    && apk del --no-cache curl
# The base's own default site is replaced; its IPv6 rewrite and template steps then have nothing to do.
RUN rm -f /etc/nginx/conf.d/default.conf /docker-entrypoint.d/10-listen-on-ipv6-by-default.sh \
        /docker-entrypoint.d/20-envsubst-on-templates.sh
COPY docker/nginx.conf /etc/nginx/conf.d/prodmee.conf
COPY docker/prodmee-headers.inc /etc/nginx/conf.d/prodmee-headers.inc
COPY --chmod=0755 docker/40-prodmee.sh /docker-entrypoint.d/40-prodmee.sh
# Application files are owned by root and read-only to nginx; index.html is rendered at start into
# /var/cache/nginx/prodmee (writable by the nginx user), from this template.
COPY --from=build /web/dist /usr/share/nginx/html
RUN mv /usr/share/nginx/html/index.html /usr/share/nginx/index.html.template \
    && chown -R root:root /usr/share/nginx \
    && chmod -R a+rX,go-w /usr/share/nginx
USER 101
EXPOSE 8080
HEALTHCHECK NONE
