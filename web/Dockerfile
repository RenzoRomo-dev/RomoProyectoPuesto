# =====================================================================
#  Dockerfile para desplegar la App Web PHP en Render.com / Koyeb (Gratis)
#  Archivo : Dockerfile   (rama web-php)
# =====================================================================
# Parte de la imagen oficial PHP 8.3 con servidor Apache integrado listo para producción.
FROM php:8.3-apache

# Instala las librerías del sistema para PostgreSQL (libpq-dev) y compila las extensiones pdo y pdo_pgsql requeridas por Supabase.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# Copia las capas MVC (modelo, vista, controlador), activos estáticos, .htaccess y el enrutador principal hacia la raíz pública de Apache.
COPY assets/      /var/www/html/assets/
COPY modelo/      /var/www/html/modelo/
COPY vista/       /var/www/html/vista/
COPY controlador/ /var/www/html/controlador/
COPY index.php    /var/www/html/index.php
COPY .htaccess    /var/www/html/.htaccess

# Habilita módulos de Apache, preserva el encabezado Authorization para ApiToken y ajusta permisos.
RUN a2enmod rewrite headers expires \
    && echo 'SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1' >> /etc/apache2/apache2.conf \
    && chown -R www-data:www-data /var/www/html

# Expone el puerto HTTP estándar del contenedor web.
EXPOSE 80
