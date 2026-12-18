# syntax=docker/dockerfile:1

# ---- Stage 1: build the Angular production bundle ----
FROM node:22-alpine AS build
WORKDIR /app
COPY package*.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build -- --configuration production

# ---- Stage 2: serve with nginx (also reverse-proxies /api to backend-php) ----
FROM nginx:1.29-alpine

ARG APP_VERSION=1.0.0
LABEL org.opencontainers.image.title="airline-frontend" \
      org.opencontainers.image.version="${APP_VERSION}"

COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist/frontend/browser /usr/share/nginx/html

EXPOSE 80

HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=5 \
  CMD wget -qO- http://127.0.0.1/healthz >/dev/null || exit 1
