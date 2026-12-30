FROM node:24-trixie-slim

# Versão fixa: o formato de saída e as opções foram conferidos nesta versão.
RUN npm install -g @anthropic-ai/claude-code@2.1.358 && npm cache clean --force

WORKDIR /srv
COPY server.mjs ./

USER node
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s \
  CMD node -e "fetch('http://127.0.0.1:8080/health').then(r=>process.exit(r.ok?0:1),()=>process.exit(1))"

CMD ["node", "server.mjs"]
