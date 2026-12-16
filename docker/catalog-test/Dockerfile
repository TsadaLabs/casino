FROM node:22-alpine AS build
WORKDIR /app
COPY apps/frontend/package*.json ./
RUN npm ci --ignore-scripts --include=optional --no-audit --no-fund
COPY apps/frontend/nuxt.config.ts apps/frontend/tsconfig.json ./
COPY apps/frontend/app ./app
COPY apps/frontend/assets ./assets
COPY apps/frontend/public ./public
COPY apps/frontend/server ./server
COPY apps/frontend/shared ./shared
RUN npm run build

FROM node:22-alpine
WORKDIR /smoke
RUN apk add --no-cache chromium && npm install --no-audit --no-fund --ignore-scripts playwright-core@1.56.1
COPY --from=build /app/.output ./.output
COPY docker/catalog-test/*.mjs ./
USER node
CMD ["node", "browser.mjs"]
