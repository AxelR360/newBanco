FROM quay.io/keycloak/keycloak:26.6.0

# Variables de entorno optimizadas para Render (Free Tier 512MB RAM) y Docker Compose
ENV KC_HEALTH_ENABLED=true \
    KC_HTTP_ENABLED=true \
    KC_PROXY_HEADERS=xforwarded \
    KC_SPI_STICKY_SESSION_ENCODER__INFINISPAN__SHOULD_ATTACH_ROUTE=false

RUN mkdir -p /opt/keycloak/data/realm-templates /opt/keycloak/data/import \
    && chown -R keycloak:keycloak /opt/keycloak/data/realm-templates /opt/keycloak/data/import

COPY --chown=keycloak:keycloak banco-public-realm.json /opt/keycloak/data/realm-templates/
COPY --chown=keycloak:keycloak start-render.sh /opt/keycloak/bin/start-render.sh

EXPOSE 8080 10000

# Compatible con Render ($PORT dinámico) y Docker Compose ($PORT omitido -> 8080)
ENTRYPOINT ["/bin/sh", "/opt/keycloak/bin/start-render.sh"]
