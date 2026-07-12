# Tasks API

to-do лист с REST API на основе Laravel Sanctum cookie-авторизации и фронтенда Nuxt 4.
Скриншоты по работе приложения находятся в папке `app_screenshots`


## Быстрый старт (Docker)

Уже имеется база, заполненная демо-данными, так что миграции и сиды запускать не надо
```bash
composer install
cp .env.example .env
php artisan key:generate
docker compose up --build
```
После этого открываем  http://localhost:3000



| Service  | URL |
| --- | --- |
| API | http://localhost:8000 |
| Frontend | http://localhost:3000 |

### Local development

```bash
# Backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve

# Frontend
cd frontend
npm install
npm run dev
```

### Запуск тестов

```bash
php artisan test
cd frontend && npm test
```

---

## Аутентификация

### Подход: Sanctum SPA (сессионные cookies)

В проекте используется **Laravel Sanctum в режиме SPA** — без API-токенов (`Authorization: Bearer`).

| |                                                                       |
| --- |-----------------------------------------------------------------------|
| **Frontend** | Nuxt 4 SPA (`localhost:3000`), запросы с `credentials: 'include'`     |
| **Backend** | Laravel API (`localhost:8000`), защита маршрутов через `auth:sanctum` |
| **Guard** | `web` (сессия), не token-based                                        |
| **Хранение** | cookie `laravel_session` + сессии в БД (`SESSION_DRIVER=database`)    |

**Почему так:** фронтенд и API работают на разных origin. Sanctum считает запросы с доверенных доменов фронтенда «stateful»: для них на маршрутах `/api/*` включается session middleware. Пользователь логинится один раз, дальше авторизация идёт через cookies — как в классическом Laravel web-приложении, но с отдельным JS-фронтендом.

**Как это работает:**

1. `SANCTUM_STATEFUL_DOMAINS` — список разрешённых origin фронтенда (`localhost:3000` и т.д.).
2. `EnsureFrontendRequestsAreStateful` проверяет заголовки `Origin` / `Referer` и для подходящих запросов подключает session + CSRF middleware к API-маршрутам.
3. `POST /api/auth/login` вызывает `Auth::attempt()` и сохраняет пользователя в сессии.
4. Защищённые маршруты (`auth:sanctum`) читают пользователя из session cookie.
5. `POST /api/auth/logout` инвалидирует сессию.

**Не используется:** personal access tokens, Bearer-заголовки, OAuth.

**Тип:** сессионные cookies (Laravel Sanctum SPA)

Для защищённых эндпоинтов нужна активная сессия. Клиент должен:

1. Получить CSRF-cookie
2. Выполнить login с SPA-заголовками (см. ниже)
3. Передавать session cookies и заголовок `X-XSRF-TOKEN` на изменяющие запросы (`POST`, `PUT`, `PATCH`, `DELETE`)

### Обязательные заголовки для SPA session auth

Sanctum включает сессии на API-маршрутах только для запросов, похожих на запросы с настроенного фронтенда (`SANCTUM_STATEFUL_DOMAINS`). Без этих заголовков login завершится ошибкой `Session store not set on request.`

| Заголовок | Когда нужен | Значение |
| --- | --- | --- |
| `Origin` | Login и все API-запросы | `http://localhost:3000` |
| `Referer` | Login и все API-запросы | `http://localhost:3000/` |
| `X-XSRF-TOKEN` | `POST`, `PUT`, `PATCH`, `DELETE` | URL-decoded значение cookie `XSRF-TOKEN` |
| `Accept` | Все API-запросы | `application/json` |
| `Content-Type` | Запросы с телом | `application/json` |

Cookies (`laravel_session`, `XSRF-TOKEN`) нужно отправлять в каждом авторизованном запросе.

> На всех шагах используйте **один и тот же хост** (`localhost` или `127.0.0.1`, не оба). Cookies с `localhost` не отправляются на `127.0.0.1`.

### Получение CSRF-cookie

```
GET /sanctum/csrf-cookie
```

| | |
| --- | --- |
| **Auth** | Не требуется |
| **Описание** | Устанавливает cookie `XSRF-TOKEN` для изменяющих запросов |

**Ответ `204`** — без тела.

---

## Schemas

### User

| Field | Type | Description |
| --- | --- | --- |
| `id` | integer | User ID |
| `name` | string | Display name |
| `email` | string | Email address |
| `role` | string | `admin` \| `user` |
| `blocked` | boolean | `true` if the user cannot update/delete tasks |
| `created_at` | string (ISO 8601) | Creation timestamp |
| `updated_at` | string (ISO 8601) | Last update timestamp |

### Task

| Field | Type | Description |
| --- | --- | --- |
| `id` | integer | Task ID |
| `title` | string | Task title (max 255) |
| `description` | string \| null | Task description (max 5000) |
| `due_date` | string \| null | Date in `Y-m-d` format |
| `status` | string | `pending` \| `in_progress` \| `completed` |
| `user_id` | integer | Owner user ID |
| `user` | [User](#user) | Owner (included when relation is loaded) |
| `can.update` | boolean | Whether the current user may update this task |
| `can.delete` | boolean | Whether the current user may delete this task |
| `created_at` | string (ISO 8601) | Creation timestamp |
| `updated_at` | string (ISO 8601) | Last update timestamp |

### TaskPermissions

| Field | Type | Description |
| --- | --- | --- |
| `update` | boolean | Update permission for the current user |
| `delete` | boolean | Delete permission for the current user |

### PaginationMeta

| Field | Type | Description |
| --- | --- | --- |
| `current_page` | integer | Current page number |
| `last_page` | integer | Total number of pages |
| `per_page` | integer | Items per page |
| `total` | integer | Total number of items |

### ErrorResponse

```json
{
  "message": "Error description."
}
```

### ValidationErrorResponse

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "field_name": ["Error message."]
  }
}
```

---

## Access control

| Role | List tasks | View task | Create | Update | Delete |
| --- | --- | --- | --- | --- | --- |
| `admin` | All tasks | Any task | Yes | Any task | Any task |
| `user` | Own tasks only | Own tasks only | Yes | Own tasks only | Own tasks only |
| `user` (`blocked=true`) | Own tasks only | Own tasks only | Yes | No | No |

Заблокированные пользователи могут логиниться и создавать задачи, но `can.update` и `can.delete` для них будет `false`.

---

## Endpoints

### Auth

---

#### Login

```
POST /api/auth/login
```

Авторизация пользователя и старт сессии

| | |
| --- | --- |
| **Auth** | Not required |
| **Tags** | Auth |

**Request body**

| Field | Type | Required | Description |
| --- | --- | --- | --- |
| `email` | string (email) | yes | User email |
| `password` | string | yes | User password |

**Example request**

```json
{
  "email": "user@example.com",
  "password": "password"
}
```

**Responses**

| Code | Description |
| --- | --- |
| `200` | Login successful |
| `422` | Validation error or invalid credentials |

**`200` — Success**

```json
{
  "user": {
    "id": 2,
    "name": "Regular User",
    "email": "user@example.com",
    "role": "user",
    "blocked": false,
    "created_at": "2026-07-11T10:00:00.000000Z",
    "updated_at": "2026-07-11T10:00:00.000000Z"
  }
}
```

**`422` — Invalid credentials**

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "email": ["The provided credentials are incorrect."]
  }
}
```

---

#### Logout

```
POST /api/auth/logout
```

Завершение текущей сессии.

| | |
| --- | --- |
| **Auth** | Required |
| **Tags** | Auth |

**Request body** — none

**Responses**

| Code | Description |
| --- | --- |
| `200` | Logged out successfully |
| `401` | Not authenticated |

**`200` — Success**

```json
{
  "message": "Logged out successfully."
}
```

---

#### Get current user

```
GET /api/user
```

Получение профиля авторизованного пользователя.

| | |
| --- | --- |
| **Auth** | Required |
| **Tags** | Auth |

**Responses**

| Code | Description |
| --- | --- |
| `200` | User profile |
| `401` | Not authenticated |

**`200` — Success**

```json
{
  "id": 2,
  "name": "Regular User",
  "email": "user@example.com",
  "role": "user",
  "blocked": false,
  "created_at": "2026-07-11T10:00:00.000000Z",
  "updated_at": "2026-07-11T10:00:00.000000Z"
}
```

---

### Tasks

Все ендпойнты для задач требуют авторизации пользователя.

---

#### List tasks

```
GET /api/tasks
```

Получает постраничный список задач

| | |
| --- | --- |
| **Auth** | Required |
| **Tags** | Tasks |

**Query parameters**

| Name | Type | Required | Default | Description |
| --- | --- | --- | --- | --- |
| `search` | string | no | — | Search in `title` and `description` (max 255) |
| `status` | string | no | — | Filter by status: `pending`, `in_progress`, `completed` |
| `sort_by` | string | no | `created_at` | Sort field: `due_date`, `status`, `created_at`, `title` |
| `sort_dir` | string | no | `desc` | Sort direction: `asc`, `desc` |
| `page` | integer | no | `1` | Page number (min 1) |
| `per_page` | integer | no | `10` | Items per page (min 1, max 100) |

**Responses**

| Code | Description |
| --- | --- |
| `200` | Paginated task list |
| `401` | Not authenticated |
| `422` | Invalid query parameters |

**`200` — Success**

```json
{
  "data": [
    {
      "id": 1,
      "title": "Buy groceries",
      "description": "Milk, eggs, bread",
      "due_date": "2026-07-15",
      "status": "pending",
      "user_id": 2,
      "user": {
        "id": 2,
        "name": "Regular User",
        "email": "user@example.com",
        "role": "user",
        "blocked": false,
        "created_at": "2026-07-11T10:00:00.000000Z",
        "updated_at": "2026-07-11T10:00:00.000000Z"
      },
      "can": {
        "update": true,
        "delete": true
      },
      "created_at": "2026-07-11T10:00:00.000000Z",
      "updated_at": "2026-07-11T10:00:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 2,
    "per_page": 10,
    "total": 15
  }
}
```

> **Note:** Пользователи с правами администратора получают доступ ко всем задачам. Обычные пользователи получают только свои собственные задачи.

---

#### Создание задачи

```
POST /api/tasks
```

Создание новой задачи для авторизованного пользователяэ

| | |
| --- | --- |
| **Auth** | Required |
| **Tags** | Tasks |

**Request body**

| Field | Type | Required | Description |
| --- | --- | --- | --- |
| `title` | string | yes | Task title (max 255) |
| `description` | string | no | Task description (max 5000) |
| `due_date` | string (date) | no | Due date (`Y-m-d`) |
| `status` | string | yes | `pending`, `in_progress`, or `completed` |

**Example request**

```json
{
  "title": "New task",
  "description": "Optional details",
  "due_date": "2026-07-20",
  "status": "pending"
}
```

**Responses**

| Code | Description |
| --- | --- |
| `201` | Task created |
| `401` | Not authenticated |
| `422` | Validation error |

**`201` — Success**

```json
{
  "id": 17,
  "title": "New task",
  "description": "Optional details",
  "due_date": "2026-07-20",
  "status": "pending",
  "user_id": 2,
  "user": {
    "id": 2,
    "name": "Regular User",
    "email": "user@example.com",
    "role": "user",
    "blocked": false,
    "created_at": "2026-07-11T10:00:00.000000Z",
    "updated_at": "2026-07-11T10:00:00.000000Z"
  },
  "can": {
    "update": true,
    "delete": true
  },
  "created_at": "2026-07-12T07:00:00.000000Z",
  "updated_at": "2026-07-12T07:00:00.000000Z"
}
```

**`422` — Validation error**

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "title": ["The title field is required."],
    "status": ["The status field is required."]
  }
}
```

---

#### Получение задачи

```
GET /api/tasks/{id}
```

Получение одной задачи по её ID.

| | |
| --- | --- |
| **Auth** | Required |
| **Tags** | Tasks |

**Path parameters**

| Name | Type | Required | Description |
| --- | --- | --- | --- |
| `id` | integer | yes | Task ID |

**Responses**

| Code | Description |
| --- | --- |
| `200` | Task found |
| `401` | Not authenticated |
| `403` | Not the owner and not admin |
| `404` | Task not found |

**`200` — Success**

```json
{
  "id": 1,
  "title": "Buy groceries",
  "description": "Milk, eggs, bread",
  "due_date": "2026-07-15",
  "status": "pending",
  "user_id": 2,
  "user": {
    "id": 2,
    "name": "Regular User",
    "email": "user@example.com",
    "role": "user",
    "blocked": false,
    "created_at": "2026-07-11T10:00:00.000000Z",
    "updated_at": "2026-07-11T10:00:00.000000Z"
  },
  "can": {
    "update": true,
    "delete": true
  },
  "created_at": "2026-07-11T10:00:00.000000Z",
  "updated_at": "2026-07-11T10:00:00.000000Z"
}
```

**`403` — Forbidden**

```json
{
  "message": "This action is unauthorized."
}
```

**`404` — Not found**

```json
{
  "message": "Resource not found."
}
```

---

#### Обновить задачу

```
PUT /api/tasks/{id}
PATCH /api/tasks/{id}
```

Обновление текущей задачи.

| | |
| --- | --- |
| **Auth** | Required (owner or admin, not blocked) |
| **Tags** | Tasks |

**Path parameters**

| Name | Type | Required | Description |
| --- | --- | --- | --- |
| `id` | integer | yes | Task ID |

**Request body**

| Field | Type | Required | Description |
| --- | --- | --- | --- |
| `title` | string | no* | Task title (max 255). Required when present |
| `description` | string \| null | no | Task description (max 5000) |
| `due_date` | string (date) \| null | no | Due date (`Y-m-d`) |
| `status` | string | no* | `pending`, `in_progress`, or `completed`. Required when present |

**Example request**

```json
{
  "title": "Updated title",
  "status": "in_progress"
}
```

**Responses**

| Code | Description |
| --- | --- |
| `200` | Task updated |
| `401` | Not authenticated |
| `403` | Not the owner, not admin, or user is blocked |
| `404` | Task not found |
| `422` | Validation error |

**`200` — Success**

```json
{
  "id": 1,
  "title": "Updated title",
  "description": "Milk, eggs, bread",
  "due_date": "2026-07-15",
  "status": "in_progress",
  "user_id": 2,
  "user": {
    "id": 2,
    "name": "Regular User",
    "email": "user@example.com",
    "role": "user",
    "blocked": false,
    "created_at": "2026-07-11T10:00:00.000000Z",
    "updated_at": "2026-07-11T10:00:00.000000Z"
  },
  "can": {
    "update": true,
    "delete": true
  },
  "created_at": "2026-07-11T10:00:00.000000Z",
  "updated_at": "2026-07-12T07:30:00.000000Z"
}
```

---

#### Удаление задачи

```
DELETE /api/tasks/{id}
```

Удалить задачу.

| | |
| --- | --- |
| **Auth** | Required (owner or admin, not blocked) |
| **Tags** | Tasks |

**Path parameters**

| Name | Type | Required | Description |
| --- | --- | --- | --- |
| `id` | integer | yes | Task ID |

**Responses**

| Code | Description |
| --- | --- |
| `200` | Task deleted |
| `401` | Not authenticated |
| `403` | Not the owner, not admin, or user is blocked |
| `404` | Task not found |

**`200` — Success**

```json
{
  "message": "Task deleted successfully."
}
```

---

## HTTP status codes

| Code | Meaning | Example `message` |
| --- | --- | --- |
| `200` | OK | — |
| `201` | Created | — |
| `401` | Unauthenticated | `"Unauthenticated."` |
| `403` | Forbidden | `"This action is unauthorized."` |
| `404` | Not found | `"Resource not found."` |
| `422` | Validation error | `"The given data was invalid."` |
| `500` | Server error | `"Server error."` (production only) |

---

## Демо-пользователи

Доступны после запуска сида `php artisan migrate --seed`:

| Email             | Password | Role | Notes |
|-------------------| --- | --- | --- |
| admin@example.com | password | admin | Full access to all tasks |
| user@example.com  | password | user | Access to own tasks only |
| user2@example.com | password | user | `blocked=true`, cannot update/delete tasks |

---

## Примеры проверки работы роутов из командной строки

```bash
# Предварительные действия, которые необходимо сделать. Проект должен при этом быть запущен в docker
API=http://localhost:8000
ORIGIN=http://localhost:3000

# 1. CSRF (тот же хост для всех шагов!)
curl -s -c cookies.txt -b cookies.txt "$API/sanctum/csrf-cookie"

# 2. Извлечь и URL-decode токен (как делает браузер)
XSRF_RAW=$(awk -F'\t' '$6 == "XSRF-TOKEN" {print $7; exit}' cookies.txt)
XSRF_TOKEN=$(python3 -c "import urllib.parse,sys; print(urllib.parse.unquote(sys.argv[1]))" "$XSRF_RAW")

# Проверка
cat cookies.txt
echo "Token length: ${#XSRF_TOKEN}"

# 3. Login
curl -b cookies.txt -c cookies.txt \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Origin: $ORIGIN" \
  -H "Referer: ${ORIGIN}/" \
  -H "X-XSRF-TOKEN: $XSRF_TOKEN" \
  -d '{"email":"admin@example.com","password":"password"}' \
  "$API/api/auth/login"

# 4. Получение данных профиля
curl -b cookies.txt \
-H "Accept: application/json" \
-H "Origin: $ORIGIN" \
-H "Referer: ${ORIGIN}/" \
"$API/api/user"

# 5. Получение данных отдельной задачи по её ID
curl -b cookies.txt \
-H "Accept: application/json" \
-H "Origin: $ORIGIN" \
-H "Referer: ${ORIGIN}/" \
"$API/api/tasks/1"
```

---

## Список роутов

```
POST   /api/auth/login
POST   /api/auth/logout      [auth]
GET    /api/user             [auth]
GET    /api/tasks            [auth]
POST   /api/tasks            [auth]
GET    /api/tasks/{id}       [auth]
PUT    /api/tasks/{id}       [auth]
PATCH  /api/tasks/{id}       [auth]
DELETE /api/tasks/{id}       [auth]
```

Generate an up-to-date list:

```bash
php artisan route:list --path=api --except-vendor
```
