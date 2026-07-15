# Fase 1 - Estructura del proyecto, layout base, conexion y rutas

## Objetivo

Definir la base tecnica inicial del Portal de Politicas SmartRAG Chat: estructura de carpetas, layout principal, conexion a base de datos y rutas base de API.

Esta fase establece los cimientos para que las fases posteriores puedan agregar autenticacion, usuarios, grupos, gestion documental, procesamiento RAG, auditoria y reportes sin rehacer la arquitectura.

## Alcance

- Crear la estructura principal del proyecto.
- Separar frontend, backend, base de datos, instalacion y documentacion.
- Definir layout base del sistema.
- Configurar conexion a PostgreSQL mediante variables de entorno.
- Registrar rutas iniciales de API.
- Proteger archivos sensibles y centralizar el punto de entrada.

## Estructura del proyecto

```text
smart-rag-chat/
├── backend/
│   ├── app/
│   │   ├── Config/
│   │   ├── Controllers/
│   │   ├── Core/
│   │   ├── Database/
│   │   ├── Middlewares/
│   │   ├── Rag/
│   │   ├── Services/
│   │   └── Utils/
│   ├── public/
│   │   ├── .htaccess
│   │   └── index.php
│   └── scripts/
│       ├── bootstrap.php
│       ├── check_env.php
│       ├── migrate.php
│       └── seed.php
├── database/
│   └── migrations/
├── docs/
├── frontend/
│   ├── assets/
│   │   ├── branding/
│   │   ├── css/
│   │   └── js/
│   ├── index.html
│   └── login.html
├── install/
│   ├── cpanel/
│   └── ubuntu/
├── index.php
└── README.md
```

## Descripcion de carpetas

| Carpeta | Proposito |
| --- | --- |
| `backend/app/Config` | Lectura de variables de entorno y configuracion general. |
| `backend/app/Controllers` | Controladores HTTP de autenticacion, usuarios, grupos, archivos, chat y auditoria. |
| `backend/app/Core` | Componentes base: request, response y router. |
| `backend/app/Database` | Conexion PDO a PostgreSQL. |
| `backend/app/Middlewares` | Validacion de autenticacion y permisos. |
| `backend/app/Rag` | Servicios de procesamiento documental, chunks, busqueda, citas y OpenAI. |
| `backend/app/Services` | Servicios transversales: JWT, auditoria y rate limit. |
| `backend/public` | Punto publico del backend. |
| `backend/scripts` | Scripts CLI de instalacion, diagnostico, migracion y seed. |
| `database/migrations` | Scripts SQL versionados. |
| `frontend` | Interfaz HTML, CSS y JavaScript. |
| `install` | Instaladores y manuales de despliegue. |
| `docs` | Documentacion tecnica y operativa. |

## Layout base

El frontend se compone de dos vistas principales:

- `frontend/login.html`: pantalla de inicio de sesion.
- `frontend/index.html`: aplicacion autenticada.

La aplicacion autenticada usa un layout de tipo panel administrativo:

```text
┌───────────────────────────────────────────────┐
│ Sidebar              │ Topbar                 │
│ - Inicio             │ Usuario / modo / salir │
│ - Usuarios           ├────────────────────────┤
│ - Grupos             │                        │
│ - Archivos           │ Vista activa           │
│ - Reportes           │                        │
│ - Chat RAG           │                        │
│ - Auditoria          │                        │
└───────────────────────────────────────────────┘
```

### Vistas base

| Vista | Archivo | Descripcion |
| --- | --- | --- |
| Login | `frontend/login.html` | Captura correo y contrasena. |
| Inicio | `frontend/index.html` | Dashboard operativo. |
| Usuarios | `frontend/index.html` | Administracion de usuarios y permisos. |
| Grupos | `frontend/index.html` | Administracion de grupos. |
| Archivos | `frontend/index.html` | Gestion documental. |
| Reportes | `frontend/index.html` | Exportacion CSV. |
| Chat RAG | `frontend/index.html` | Consulta inteligente y previsualizador. |
| Auditoria | `frontend/index.html` | Bitacora global. |

## Conexion a base de datos

La conexion se centraliza en:

```text
backend/app/Database/Connection.php
```

La configuracion se toma desde:

```text
backend/.env
```

Variables principales:

```env
DATABASE_URL=pgsql:host=localhost;port=5432;dbname=smart_rag_chat
DATABASE_USER=smart_rag_user
DATABASE_PASSWORD=CAMBIAR_EN_PRODUCCION
JWT_SECRET=CAMBIAR_EN_PRODUCCION
OPENAI_API_KEY=CAMBIAR_EN_PRODUCCION
STORAGE_PATH=/var/www/smart-rag-chat/storage
MAX_UPLOAD_MB=50
POLICY_EXPIRATION_WARNING_DAYS=30
POPPLER_BIN_PATH=/usr/bin
```

### Validacion de ambiente

```bash
php backend/scripts/check_env.php
```

### Ejecucion de migraciones

```bash
php backend/scripts/migrate.php
```

## Punto de entrada del backend

El backend expone su API desde:

```text
backend/public/index.php
```

El router recibe la peticion, resuelve la ruta y delega al controlador correspondiente.

## Rutas base de API

### Autenticacion

| Metodo | Ruta | Accion |
| --- | --- | --- |
| `POST` | `/api/auth/login` | Iniciar sesion. |
| `POST` | `/api/auth/logout` | Cerrar sesion. |
| `GET` | `/api/auth/me` | Consultar usuario autenticado. |

### Usuarios

| Metodo | Ruta | Accion |
| --- | --- | --- |
| `GET` | `/api/users` | Listar usuarios. |
| `POST` | `/api/users` | Crear usuario. |
| `GET` | `/api/users/:id` | Consultar usuario. |
| `PUT` | `/api/users/:id` | Actualizar usuario. |
| `POST` | `/api/users/:id/change-password` | Cambiar contrasena. |
| `DELETE` | `/api/users/:id` | Eliminacion logica. |
| `GET` | `/api/users/:id/groups` | Consultar grupos del usuario. |
| `POST` | `/api/users/:id/groups` | Asignar grupo. |
| `PUT` | `/api/users/:id/groups/:groupId` | Cambiar rol dentro del grupo. |
| `DELETE` | `/api/users/:id/groups/:groupId` | Quitar grupo. |
| `GET` | `/api/users/:id/permissions` | Consultar permisos de archivos. |
| `PUT` | `/api/users/:id/permissions` | Actualizar permisos de consulta. |

### Grupos

| Metodo | Ruta | Accion |
| --- | --- | --- |
| `GET` | `/api/groups` | Listar grupos. |
| `POST` | `/api/groups` | Crear grupo. |
| `GET` | `/api/groups/:id` | Consultar grupo. |
| `PUT` | `/api/groups/:id` | Actualizar grupo. |
| `DELETE` | `/api/groups/:id` | Eliminacion logica. |
| `GET` | `/api/groups/:id/users` | Listar usuarios del grupo. |

### Archivos

| Metodo | Ruta | Accion |
| --- | --- | --- |
| `GET` | `/api/files` | Listar archivos autorizados. |
| `POST` | `/api/files/upload` | Cargar archivo. |
| `GET` | `/api/files/:id` | Consultar archivo. |
| `GET` | `/api/files/:id/preview` | Previsualizar archivo protegido. |
| `PUT` | `/api/files/:id` | Actualizar metadatos. |
| `POST` | `/api/files/:id/replace` | Reemplazar archivo y generar version. |
| `POST` | `/api/files/:id/process` | Procesar archivo. |
| `POST` | `/api/files/:id/reprocess` | Reprocesar archivo. |
| `DELETE` | `/api/files/:id` | Eliminacion logica. |
| `GET` | `/api/files/:id/chunks` | Consultar chunks. |
| `GET` | `/api/files/:id/versions` | Consultar versiones. |
| `GET` | `/api/files/:id/versions/:versionId` | Detalle de version. |
| `POST` | `/api/files/:id/versions/:versionId/activate` | Activar version. |
| `PUT` | `/api/files/:id/policy-metadata` | Actualizar vigencia y responsable. |

### Chat RAG

| Metodo | Ruta | Accion |
| --- | --- | --- |
| `POST` | `/api/chat/message` | Enviar pregunta al chat. |
| `GET` | `/api/chat/sessions` | Listar conversaciones. |
| `GET` | `/api/chat/sessions/:id` | Consultar conversacion. |
| `DELETE` | `/api/chat/sessions/:id` | Rechazado por regla de negocio: historial no eliminable. |

### Auditoria

| Metodo | Ruta | Accion |
| --- | --- | --- |
| `GET` | `/api/audit` | Consultar bitacora global. |

## Seguridad base

- El archivo `.env` no debe publicarse ni versionarse.
- La carpeta `backend/public` es el unico punto publico del backend.
- Las rutas protegidas validan token JWT.
- Las operaciones administrativas validan rol de Super Usuario o Administrador de grupo.
- Los archivos se almacenan fuera de la base de datos y se entregan por endpoint protegido.

## Criterios de aceptacion

- La aplicacion abre en `/frontend/login.html` o por redireccion desde `/`.
- El backend responde en `/api/auth/me` con `401` si no hay token.
- La conexion a PostgreSQL se valida mediante `check_env.php`.
- Las migraciones se ejecutan sin error.
- Las rutas principales se encuentran registradas en `backend/public/index.php`.
- El layout autenticado muestra sidebar, topbar y contenedor de vista activa.

## Comandos utiles

### Validar PHP

```bash
php -l backend/public/index.php
```

### Validar ambiente

```bash
php backend/scripts/check_env.php
```

### Migrar base de datos

```bash
php backend/scripts/migrate.php
```

### Probar API sin token

```bash
curl -I http://127.0.0.1:3001/api/auth/me
```

Respuesta esperada:

```text
HTTP/1.1 401 Unauthorized
```

