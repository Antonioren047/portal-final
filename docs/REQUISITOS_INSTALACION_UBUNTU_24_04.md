# Manual De Instalacion - Ubuntu Server 24.04 + PostgreSQL

## Objetivo

Instalar SmartRAG Chat en un servidor Ubuntu Server 24.04 completamente limpio, con Apache, PHP, PostgreSQL, Poppler y OpenAI API.

El sistema quedara publicado internamente por Apache en el puerto `3001` y sera consumido mediante reverse proxy desde:

```text
https://politicas.grupoccima.com
```

## Arquitectura De Despliegue

```text
Usuario
  -> https://politicas.grupoccima.com
  -> Reverse proxy / balanceador / firewall frontal
  -> http://192.168.1.95:3001/
  -> Apache 2
  -> /var/www/smart-rag-chat
  -> PHP + PostgreSQL + Poppler
```

## Requisitos Previos

- Ubuntu Server 24.04 LTS limpio.
- Usuario Linux con permisos `sudo`.
- Acceso SSH al servidor.
- Salida a internet desde el servidor.
- API key activa de OpenAI.
- Reverse proxy apuntando el subdominio `politicas.grupoccima.com` al servidor Ubuntu.
- Puerto `3001/tcp` abierto hacia el servidor Ubuntu desde el reverse proxy.
- Si el reverse proxy termina HTTPS, el servidor Ubuntu puede escuchar solo HTTP interno.

## Paquetes Que Instala El Script

El instalador instala y configura:

```bash
apache2
ca-certificates
curl
unzip
postgresql
postgresql-contrib
php
php-cli
php-common
libapache2-mod-php
php-pgsql
php-curl
php-mbstring
php-xml
php-zip
php-opcache
poppler-utils
rsync
openssl
```

Estos paquetes cubren:

- API PHP.
- Conexion PostgreSQL con `pdo_pgsql`.
- Carga de archivos.
- Procesamiento de PDFs con `pdftotext`.
- Procesamiento de imagenes via OpenAI Vision.
- Migraciones y seed por CLI.

## Preparacion Del Servidor Limpio

Conectate al servidor:

```bash
ssh usuario@IP_DEL_SERVIDOR
```

Actualiza el sistema base:

```bash
sudo apt-get update
sudo apt-get upgrade -y
sudo reboot
```

Vuelve a entrar por SSH despues del reinicio.

Si `ufw` esta activo, permite el puerto interno usado por el reverse proxy:

```bash
sudo ufw allow 3001/tcp
sudo ufw status
```

Si el reverse proxy no termina HTTPS y el servidor tambien expondra TLS directo, permite HTTPS:

```bash
sudo ufw allow 443/tcp
```

## Subir El Proyecto Al Servidor

Desde tu equipo local sube el paquete:

```bash
scp smart-rag-chat-ubuntu-24-postgresql.zip usuario@IP_DEL_SERVIDOR:/tmp/
```

En el servidor:

```bash
cd /tmp
sudo apt-get install -y unzip
unzip smart-rag-chat-ubuntu-24-postgresql.zip
cd smart-rag-chat
```

## Instalacion Automatica

Da permisos al instalador:

```bash
chmod +x install/ubuntu/install.sh
```

Ejecuta:

```bash
sudo ./install/ubuntu/install.sh
```

El instalador preguntara:

- Directorio de instalacion. Recomendado: `/var/www/smart-rag-chat`.
- `ServerName` de Apache. Recomendado: `politicas.grupoccima.com`.
- URL publica final. Recomendado: `https://politicas.grupoccima.com`.
- Puerto interno Apache. Recomendado: `3001`.
- Nombre de base de datos PostgreSQL.
- Usuario PostgreSQL.
- Password del usuario PostgreSQL.
- Nombre del superusuario inicial.
- Correo del superusuario inicial.
- Password del superusuario inicial.
- `OPENAI_API_KEY`.

El script realiza:

- Instalacion de paquetes en servidor limpio.
- Activacion de Apache y PostgreSQL.
- Creacion de base de datos y usuario PostgreSQL.
- Copia del proyecto a `/var/www/smart-rag-chat`.
- Creacion de `backend/.env`.
- Configuracion de permisos.
- Configuracion de Apache con vhost para `politicas.grupoccima.com` en puerto `3001`.
- Bloqueo de carpetas sensibles como `backend`, `database`, `install` y `docs`.
- Activacion de `rewrite` y `headers`.
- Ajuste de limites PHP para carga de archivos.
- Ejecucion de validaciones, migraciones y seed inicial.

## Configuracion Del Reverse Proxy

El reverse proxy debe enviar trafico de:

```text
https://politicas.grupoccima.com
```

hacia el servidor de aplicacion:

```text
http://192.168.1.95:3001/
```

Debe conservar el encabezado `Host`:

```text
Host: politicas.grupoccima.com
```

Tambien se recomienda enviar:

```text
X-Forwarded-Proto: https
X-Forwarded-For: IP_CLIENTE
X-Real-IP: IP_CLIENTE
```

Tu reverse proxy ya esta configurado en otro servidor del mismo segmento de red con esta forma:

```nginx
server {
    listen 443 ssl;
    server_name politicas.grupoccima.com;

    location / {
        proxy_pass http://192.168.1.95:3001;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_ssl_verify off;
    }

    ssl_certificate /etc/letsencrypt/live/politicas.grupoccima.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/politicas.grupoccima.com/privkey.pem;
    include /etc/letsencrypt/options-ssl-nginx.conf;
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;
}

server {
    listen 80;
    server_name politicas.grupoccima.com;
    return 301 https://$host$request_uri;
}
```

Esa configuracion es compatible. Como mejora opcional puedes agregar dentro de `location /`:

```nginx
proxy_set_header X-Forwarded-Proto https;
client_max_body_size 55M;
```

### Ejemplo Nginx Como Reverse Proxy

```nginx
server {
    listen 443 ssl http2;
    server_name politicas.grupoccima.com;

    ssl_certificate /etc/letsencrypt/live/politicas.grupoccima.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/politicas.grupoccima.com/privkey.pem;

    client_max_body_size 55M;

    location / {
        proxy_pass http://192.168.1.95:3001/;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
    }
}
```

### Ejemplo Apache Como Reverse Proxy

```apache
<VirtualHost *:443>
    ServerName politicas.grupoccima.com

    SSLEngine on
    SSLCertificateFile /ruta/fullchain.pem
    SSLCertificateKeyFile /ruta/privkey.pem

    ProxyPreserveHost On
    ProxyPass / http://192.168.1.95:3001/
    ProxyPassReverse / http://192.168.1.95:3001/

    RequestHeader set X-Forwarded-Proto "https"
</VirtualHost>
```

## URL Final

Una vez configurado el reverse proxy:

```text
https://politicas.grupoccima.com/
```

La raiz redirige automaticamente al login:

```text
https://politicas.grupoccima.com/frontend/login.html
```

## Verificaciones Posteriores

### Estado De Servicios

```bash
systemctl status apache2
systemctl status postgresql
```

### Modulos Apache

```bash
apache2ctl -M | grep -E "rewrite|headers"
```

### PHP Y Extensiones

```bash
php -v
php -m | grep -E "PDO|pdo_pgsql|pgsql|curl|mbstring|fileinfo|zip"
```

### Poppler

```bash
pdftotext -v
```

### Base De Datos

```bash
sudo -u postgres psql -d smart_rag_chat -c "\dt"
```

### Variables Del Sistema

```bash
sudo -u www-data php /var/www/smart-rag-chat/backend/scripts/check_env.php
```

Si `DATABASE_PASSWORD` u `OPENAI_API_KEY` aparecen como `faltante`, edita:

```bash
sudo nano /var/www/smart-rag-chat/backend/.env
```

Y confirma que existan valores reales:

```env
DATABASE_PASSWORD="PASSWORD_REAL"
OPENAI_API_KEY="sk-proj-..."
```

Si `STORAGE_PATH` aparece como `faltante` o sale `Permission denied`, corrige permisos:

```bash
sudo mkdir -p /var/www/smart-rag-chat/storage
sudo chown -R www-data:www-data /var/www/smart-rag-chat/storage
sudo chmod -R 775 /var/www/smart-rag-chat/storage
sudo -u www-data php /var/www/smart-rag-chat/backend/scripts/check_env.php
```

### OpenAI

```bash
sudo -u www-data php /var/www/smart-rag-chat/backend/scripts/test_openai.php
```

## Instalacion Manual

Usa esta seccion solo si no deseas usar el instalador automatico.

### 1. Instalar paquetes

```bash
sudo apt-get update
sudo apt-get install -y apache2 ca-certificates curl unzip postgresql postgresql-contrib php php-cli php-common libapache2-mod-php php-pgsql php-curl php-mbstring php-xml php-zip php-opcache poppler-utils rsync openssl
sudo systemctl enable --now apache2
sudo systemctl enable --now postgresql
sudo a2enmod rewrite headers
```

### 2. Copiar proyecto

```bash
sudo mkdir -p /var/www/smart-rag-chat
sudo rsync -a ./smart-rag-chat/ /var/www/smart-rag-chat/
sudo mkdir -p /var/www/smart-rag-chat/backend/storage
```

### 3. Crear PostgreSQL

```bash
sudo -u postgres psql
```

Dentro de `psql`:

```sql
CREATE ROLE smart_rag_user LOGIN PASSWORD 'CAMBIA_ESTE_PASSWORD';
CREATE DATABASE smart_rag_chat OWNER smart_rag_user;
\q
```

### 4. Crear `.env`

```bash
sudo nano /var/www/smart-rag-chat/backend/.env
```

Contenido minimo:

```env
APP_ENV=production
APP_URL=https://politicas.grupoccima.com

DATABASE_URL=pgsql:host=localhost;port=5432;dbname=smart_rag_chat
DATABASE_USER=smart_rag_user
DATABASE_PASSWORD=CAMBIA_ESTE_PASSWORD

JWT_SECRET=GENERA_UN_SECRETO_LARGO
JWT_EXPIRES_IN=28800

SUPERUSER_NAME=Super Usuario
SUPERUSER_EMAIL=admin@example.com
SUPERUSER_PASSWORD=CAMBIA_ESTE_PASSWORD

OPENAI_API_KEY=sk-proj-tu_api_key
OPENAI_CHAT_MODEL=gpt-4.1-mini
OPENAI_VISION_MODEL=gpt-4.1-mini
OPENAI_VECTOR_STORE_PREFIX=smart-rag

MAX_UPLOAD_MB=50
STORAGE_PATH=../storage
POLICY_EXPIRATION_WARNING_DAYS=30
POPPLER_BIN_PATH=
```

Genera el secreto:

```bash
openssl rand -hex 32
```

### 5. Permisos

```bash
sudo chown -R www-data:www-data /var/www/smart-rag-chat/backend/storage
sudo chown www-data:www-data /var/www/smart-rag-chat/backend/.env
sudo chmod 640 /var/www/smart-rag-chat/backend/.env
```

### 6. Apache

Crea:

```bash
sudo nano /etc/apache2/sites-available/smart-rag-chat.conf
```

Contenido:

```apache
Listen 3001

<VirtualHost *:3001>
    ServerName politicas.grupoccima.com
    DocumentRoot /var/www/smart-rag-chat

    Alias /api /var/www/smart-rag-chat/backend/public/api

    <Directory /var/www/smart-rag-chat>
        Options -Indexes +FollowSymLinks
        AllowOverride None
        Require all granted
    </Directory>

    <Directory /var/www/smart-rag-chat/backend>
        Require all denied
    </Directory>

    <Directory /var/www/smart-rag-chat/backend/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    <Directory /var/www/smart-rag-chat/frontend>
        Options -Indexes +FollowSymLinks
        AllowOverride None
        Require all granted
    </Directory>

    <Directory /var/www/smart-rag-chat/database>
        Require all denied
    </Directory>

    <Directory /var/www/smart-rag-chat/install>
        Require all denied
    </Directory>

    <Directory /var/www/smart-rag-chat/docs>
        Require all denied
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/smart-rag-chat-error.log
    CustomLog ${APACHE_LOG_DIR}/smart-rag-chat-access.log combined
</VirtualHost>
```

Activa:

```bash
sudo a2ensite smart-rag-chat
sudo apache2ctl configtest
sudo systemctl reload apache2
```

### 7. Migraciones Y Seed

```bash
cd /var/www/smart-rag-chat
sudo -u www-data php backend/scripts/check_env.php
sudo -u www-data php backend/scripts/migrate.php
sudo -u www-data php backend/scripts/seed.php
sudo -u www-data php backend/scripts/test_openai.php
```

## Actualizacion Del Proyecto

Para actualizar codigo sin perder `.env` ni archivos cargados:

```bash
sudo rsync -a \
  --exclude 'backend/.env' \
  --exclude 'backend/storage/' \
  ./smart-rag-chat/ /var/www/smart-rag-chat/

cd /var/www/smart-rag-chat
sudo -u www-data php backend/scripts/migrate.php
sudo systemctl reload apache2
```

## Respaldos

### Base De Datos

```bash
sudo -u postgres pg_dump smart_rag_chat > smart_rag_chat_$(date +%F).sql
```

### Archivos Cargados

```bash
sudo tar -czf smart_rag_storage_$(date +%F).tar.gz /var/www/smart-rag-chat/backend/storage
```

## Seguridad Recomendada

- Mantener HTTPS en el reverse proxy.
- No exponer PostgreSQL a internet.
- Mantener `backend/.env` con permisos `640`.
- No publicar carpetas `database`, `install` ni `docs`.
- Cambiar la contrasena del superusuario despues del primer acceso.
- Usar contrasenas robustas para PostgreSQL y usuarios del sistema.
- Configurar respaldos automaticos.
- Mantener Ubuntu actualizado:

```bash
sudo apt-get update
sudo apt-get upgrade -y
```

## Problemas Comunes

### Error 500 Al Iniciar Sesion

Revisa:

```bash
sudo tail -n 100 /var/log/apache2/smart-rag-chat-error.log
sudo -u www-data php /var/www/smart-rag-chat/backend/scripts/check_env.php
```

Para probar el login desde CLI y ver si el backend responde JSON:

```bash
curl -i -X POST http://127.0.0.1:3001/api/auth/login \
  -H "Host: politicas.grupoccima.com" \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@example.com","password":"TU_PASSWORD"}'
```

Si el log indica que falta una tabla como `users` o `audit_logs`, ejecuta:

```bash
cd /var/www/smart-rag-chat
sudo -u www-data php backend/scripts/migrate.php
sudo -u www-data php backend/scripts/seed.php
```

Tambien puedes correr el diagnostico de login:

```bash
cd /var/www/smart-rag-chat
sudo -u www-data php backend/scripts/diagnose_login.php admin@example.com 'TU_PASSWORD'
```

Ese comando valida variables `.env`, conexion PostgreSQL, tablas, usuario, password y escritura de auditoria.

Si el log indica `password authentication failed`, corrige `DATABASE_PASSWORD` en:

```bash
sudo nano /var/www/smart-rag-chat/backend/.env
```

Y vuelve a validar:

```bash
sudo -u www-data php /var/www/smart-rag-chat/backend/scripts/check_env.php
```

### No Procesa PDFs

Verifica:

```bash
pdftotext -v
php -r "echo function_exists('exec') ? 'exec ok' : 'exec deshabilitado';"
```

### Error De Conexion A PostgreSQL

Verifica:

```bash
sudo systemctl status postgresql
sudo -u postgres psql -d smart_rag_chat -c "\dt"
```

### El Reverse Proxy Abre Pero La API Falla

Confirma que el proxy conserve el `Host` y envie hacia:

```text
http://192.168.1.95:3001/
```

No debe apuntar a `/frontend` ni a `/backend/public`; debe apuntar a la raiz `/`.

## Rutas Importantes

- Aplicacion: `/var/www/smart-rag-chat`
- Frontend: `/var/www/smart-rag-chat/frontend`
- API: `/var/www/smart-rag-chat/backend/public/api`
- Env: `/var/www/smart-rag-chat/backend/.env`
- Storage: `/var/www/smart-rag-chat/backend/storage`
- Apache site: `/etc/apache2/sites-available/smart-rag-chat.conf`
- Logs Apache: `/var/log/apache2/smart-rag-chat-error.log`
