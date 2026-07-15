# SmartRAG Chat

Aplicacion web privada para consultar archivos mediante un chat RAG. El sistema usa exclusivamente evidencia extraida de archivos cargados: PDF, imagenes y PDF escaneados o con imagenes. Si no existe evidencia suficiente, responde con el mensaje de fallback definido por el proyecto.

Estado actual: **Fase 8 implementada**.

## Stack

- Frontend: HTML, CSS y JavaScript vanilla.
- Backend: PHP puro, sin frameworks ni Composer.
- Base de datos: PostgreSQL mediante PDO `pdo_pgsql`.
- Autenticacion: JWT HMAC SHA256 implementado en PHP puro.
- OpenAI: consumo desde backend PHP con cURL. El frontend nunca llama a OpenAI.
- Storage: archivos fisicos en `STORAGE_PATH`; metadata, chunks, historial y auditoria en PostgreSQL.

## Instalacion Local En XAMPP

1. Coloca el proyecto en:

```text
C:\xampp\htdocs\smart-rag-chat
```

2. Habilita en PHP/XAMPP:

```text
extension=pdo_pgsql
extension=pgsql
```

3. Crea la base en PostgreSQL:

```sql
CREATE DATABASE smart_rag_chat;
```

4. Copia `backend/.env.example` como `backend/.env`.

5. Configura minimo:

```env
APP_ENV=development
DATABASE_URL=pgsql:host=localhost;port=5432;dbname=smart_rag_chat
DATABASE_USER=postgres
DATABASE_PASSWORD=postgres
JWT_SECRET=change_this_secret
SUPERUSER_EMAIL=admin@example.com
SUPERUSER_PASSWORD=ChangeThisPassword123
OPENAI_API_KEY=sk-proj-tu_api_key
OPENAI_CHAT_MODEL=gpt-4.1-mini
OPENAI_VISION_MODEL=gpt-4.1-mini
STORAGE_PATH=../storage
MAX_UPLOAD_MB=50
POLICY_EXPIRATION_WARNING_DAYS=30
```

6. Ejecuta:

```bash
cd C:\xampp\htdocs\smart-rag-chat
php backend/scripts/check_env.php
php backend/scripts/migrate.php
php backend/scripts/seed.php
php backend/scripts/test_openai.php
```

7. Abre:

```text
http://localhost/smart-rag-chat/frontend/login.html
```

Tambien puedes abrir solo:

```text
http://localhost/smart-rag-chat/
```

La raiz del proyecto redirige automaticamente al login.

## Instalacion En Ubuntu Server 24.04

Se incluye instalador y manual:

```text
install/ubuntu/install.sh
docs/REQUISITOS_INSTALACION_UBUNTU_24_04.md
```

Uso rapido en el servidor:

```bash
chmod +x install/ubuntu/install.sh
sudo ./install/ubuntu/install.sh
```

La URL publicada queda con el formato:

```text
http://SERVIDOR/smart-rag-chat/frontend/login.html
```

Tambien funciona:

```text
http://SERVIDOR/smart-rag-chat/
```

## Dependencias Para PDF

Para procesar PDFs con texto se requiere Poppler, especificamente `pdftotext`.

En Windows/XAMPP puedes agregar Poppler al `PATH` o configurar:

```env
POPPLER_BIN_PATH=C:\ruta\a\poppler\Library\bin
```

La carpeta debe contener `pdftotext.exe`. Si Poppler no esta disponible, los PDFs quedaran en estado `error` con mensaje claro. Las imagenes se procesan con OpenAI Vision si `OPENAI_API_KEY` esta configurada.

## Roles

- Superusuario: administra usuarios, grupos, archivos, versiones, auditoria y chat.
- Administrador de grupo: gestiona archivos solo de sus grupos asignados.
- Usuario basico: usa el chat. No ve ni gestiona archivos, usuarios o grupos.

Nota operativa: por solicitud del proyecto, el chat actual consulta todos los archivos indexados del sistema, sin filtrar por rol ni grupo. La gestion de archivos sigue respetando permisos por rol/grupo.

## Modulos

- Login con JWT.
- Usuarios y grupos.
- Asignacion de roles por grupo.
- Archivos con subida, reemplazo, versiones y eliminacion logica.
- Caducidad de documentos: `vigente`, `por_vencer`, `vencida`, `sin_caducidad`.
- Procesamiento automatico al subir o reemplazar archivos.
- Chunks guardados en PostgreSQL.
- Chat RAG con historial inmutable.
- Referencias clickeables.
- Previsualizador PDF/imagen con zoom.
- Auditoria visible para superusuario.
- Dashboard de inicio para superusuario/administrador con conteos y graficas por grupo.
- Usuario basico entra directo al Chat RAG sin pantalla de inicio.
- Modo claro/oscuro persistente.
- Branding CCIMA mediante variables CSS.
- Responsive movil con tablas transformadas en recuadros.

## Endpoints Principales

- `POST /api/auth/login`
- `POST /api/auth/logout`
- `GET /api/auth/me`
- `GET|POST /api/users`
- `GET|PUT|DELETE /api/users/:id`
- `POST /api/users/:id/change-password`
- `GET|POST /api/users/:id/groups`
- `PUT|DELETE /api/users/:id/groups/:groupId`
- `GET|POST /api/groups`
- `GET|PUT|DELETE /api/groups/:id`
- `GET /api/groups/:id/users`
- `POST /api/files/upload`
- `GET /api/files`
- `GET|PUT|DELETE /api/files/:id`
- `GET /api/files/:id/preview`
- `POST /api/files/:id/replace`
- `POST /api/files/:id/process`
- `GET /api/files/:id/chunks`
- `GET /api/files/:id/versions`
- `GET /api/files/:id/versions/:versionId`
- `POST /api/files/:id/versions/:versionId/activate`
- `PUT /api/files/:id/policy-metadata`
- `POST /api/chat/message`
- `GET /api/chat/sessions`
- `GET /api/chat/sessions/:id`
- `DELETE /api/chat/sessions/:id` responde `405` porque el historial es inmutable.
- `GET /api/audit`

## Seguridad Aplicada

- Passwords con `password_hash()` y `password_verify()`.
- JWT con expiracion y firma HMAC SHA256.
- Consultas SQL parametrizadas.
- Validacion de MIME real con `finfo`.
- Validacion de tamano maximo por `MAX_UPLOAD_MB`.
- Secretos solo en `.env`.
- API key nunca se envia al frontend.
- Errores no exponen secretos.
- Preview valida permisos antes de entregar archivos.
- Eliminacion de archivos logica, no fisica ni borrado de registros.
- Historial de chat no editable ni eliminable.
- Rate limit basico:
  - Login: 8 intentos por 5 minutos.
  - Chat: 30 consultas por 5 minutos por usuario.

## Flujo RAG

1. El usuario sube o reemplaza un archivo.
2. El backend guarda el archivo fisico en storage.
3. Se crea metadata y version activa en PostgreSQL.
4. Se extrae texto de PDF con Poppler o Vision para imagenes.
5. Se crean chunks ligados a archivo, version, grupo, pagina y caducidad.
6. El chat recupera chunks activos.
7. El backend envia al modelo solo el contexto recuperado.
8. La respuesta se guarda con referencias.
9. Las referencias abren el preview protegido.

## Prompt De Respuesta

El asistente debe responder solo con el contexto recuperado. No debe usar conocimiento externo, completar datos faltantes ni inventar nombres, fechas, cifras, politicas o conclusiones. Si no hay evidencia suficiente, responde:

```text
No encontre informacion suficiente en los archivos cargados para responder esa pregunta.
```

## Google Stitch Y Branding

El branding se controla desde:

```text
frontend/assets/branding/
frontend/assets/css/variables.css
frontend/assets/css/styles.css
design/stitch-notes.md
```

Para cambiar identidad visual:

1. Reemplaza el logo en `frontend/assets/branding/ccima-logo.png`.
2. Ajusta la paleta en `variables.css`.
3. Mantiene HTML/CSS/JS vanilla, sin build tools.

## Pruebas De Cierre Fase 8

Validado por sintaxis:

```bash
php -l backend/**/*.php
node --check frontend/assets/js/app.js
node --check frontend/assets/js/theme.js
```

Validaciones funcionales recomendadas:

- Login correcto e incorrecto.
- Rate limit de login.
- Vista de usuarios/grupos solo con superusuario.
- Archivos ocultos para usuario basico.
- Admin de grupo sube solo a su grupo.
- Subida de PDF/imagen y procesamiento automatico.
- Reemplazo crea version nueva.
- Eliminacion de archivo marca borrado logico.
- Chat guarda historial y no permite borrarlo.
- Referencias abren preview.
- Auditoria lista acciones recientes.
- Modo claro/oscuro persiste.
- Responsive movil muestra registros como recuadros.

## Limitaciones

- El procesamiento de PDF depende de Poppler en el sistema operativo.
- El OCR/vision depende de disponibilidad, permisos y facturacion de OpenAI.
- La busqueda global del chat fue configurada por requerimiento del usuario; si se requiere aislamiento por grupo, debe reactivarse el filtro en `RetrievalService`.
- El rate limit basico usa archivos temporales del servidor, suficiente para local/XAMPP; para alta concurrencia conviene moverlo a PostgreSQL o Redis.

## Roadmap

- Exportar reportes de auditoria.
- Filtros avanzados por grupo, fecha, usuario y accion.
- Panel de estado de procesamiento en tiempo real.
- Reintentos programados para archivos en error.
- Preparacion de despliegue final en cPanel.
