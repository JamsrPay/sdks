FROM node:22-alpine
WORKDIR /app
COPY package.json tsconfig.json ./
RUN npm install --omit=dev
COPY src ./src
RUN npm install --no-save typescript && npm run build && npm prune --omit=dev
EXPOSE 3100
CMD ["node", "dist/index.js"]
