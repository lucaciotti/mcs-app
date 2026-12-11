# Nginx di produzione — serve solo `public/`, preso dall'immagine applicativa.
# Il proxy TLS (nginx proxy manager) sta davanti a questo container.
FROM nginx:alpine

COPY docker/prod/nginx.conf.template /etc/nginx/templates/default.conf.template

WORKDIR /var/www/public
EXPOSE 80
CMD ["nginx", "-g", "daemon off;"]
