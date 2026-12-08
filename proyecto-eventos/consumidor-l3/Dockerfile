# Nodo L3 · consumidor del evento archivo.almacenado (Proyecto de Aula 3.4)
# Se construye desde la carpeta proyecto-eventos/ para incluir el contrato del evento.
FROM node:22-alpine

WORKDIR /app
COPY consumidor-l3/package.json ./
RUN npm install --omit=dev && npm cache clean --force

# El mismo esquema JSON con el que se documenta el contrato es el que valida cada mensaje
COPY contrato ./contrato
COPY consumidor-l3/src ./src

USER node
CMD ["node", "src/consumidor.js"]
