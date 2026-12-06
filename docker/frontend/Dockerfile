FROM node:22-alpine

WORKDIR /app

RUN npm config set fund false && npm config set audit false

CMD ["sh", "-lc", "if [ -f package.json ]; then npm install --include=optional && npm run dev -- --host 0.0.0.0 --port 3000; else echo 'apps/frontend is not scaffolded yet'; sleep infinity; fi"]
