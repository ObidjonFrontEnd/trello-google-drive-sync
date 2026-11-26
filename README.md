# Trello ↔ Google Drive Sync

PHP (Yii2) + PostgreSQL сервис автоматической синхронизации вложений Trello с Google Drive.
Полная архитектура — в `../CLAUDE.md`. Полное ТЗ — `../TZ_Trello_Google_Drive.docx`.

## Запуск локально через Docker (для теста)

1. Скопируй `.env.example` в `.env`, если ещё не сделано:
   ```
   cp .env.example .env
   ```
2. Заполни в `.env`:
   - `TRELLO_KEY`, `TRELLO_TOKEN` — https://trello.com/power-ups/admin
   - `GOOGLE_OAUTH_CLIENT_ID` / `GOOGLE_OAUTH_CLIENT_SECRET` — OAuth-клиент (Web application) в
     Google Cloud Console → APIs & Services → Credentials. Authorized redirect URI должен совпадать
     с `GOOGLE_OAUTH_REDIRECT_URI` (по умолчанию `http://localhost:8000/oauth/google/callback`)
   - `GOOGLE_DRIVE_ROOT_FOLDER_ID` — ID папки в My Drive владельца, где будут создаваться папки досок
   - `ADMIN_USERNAME` / `ADMIN_PASSWORD` — логин в админку (применяется один раз, при первой миграции)
3. Подними контейнеры:
   ```
   docker compose up -d --build
   ```
4. Прогони миграции (создаст таблицы + admin-пользователя из `.env`):
   ```
   docker compose exec app php yii migrate
   ```
5. Открой http://localhost:8000 — логин через `ADMIN_USERNAME` / `ADMIN_PASSWORD`.
6. На странице **Доски** нажми «Подключить Google Drive» и войди тем Google-аккаунтом, которому
   принадлежит папка из `GOOGLE_DRIVE_ROOT_FOLDER_ID`. Увидишь предупреждение «Google не проверял
   это приложение» — это нормально для приложения в режиме Testing, жми «Продолжить».

**Почему OAuth, а не Service Account:** Service Account не имеет собственной квоты хранилища и не
может загружать настоящие файлы даже в папку, расшаренную ему с Editor-доступом — Google вернёт
`storageQuotaExceeded`. Создавать пустые папки SA может, а вот сохранить вложение — нет. Поэтому
приложение входит как сам владелец Drive через OAuth, а refresh-токен хранит в таблице `google_token`
(обновляется через кнопку «Переподключить Google Drive», если токен отозван/просрочен).

## Админка

На странице **Доски** (`/boards`):
- статус подключения Google Drive + кнопка подключить/переподключить;
- список отслеживаемых досок с управлением в один клик: синхронизировать (подтянуть уже существующие
  вложения), включить/отключить, установить/убрать вебхук, убрать доску из отслеживания (файлы на
  Drive не удаляются);
- список досок Trello-аккаунта, которые ещё не добавлены, с кнопкой «Добавить».

После добавления новой доски нажми «Синхронизировать» в её строке — это разово подтянет все уже
существующие карточки/вложения. То же самое можно сделать из консоли для всех включённых досок сразу:
```
docker compose exec app php yii sync/initial
```

## Вебхуки в реальном времени через ngrok

Trello должен достучаться до `/webhook/trello` по публичному HTTPS. Локально — через ngrok:

```
ngrok http 8000
```

1. Скопируй выданный `https://xxxx.ngrok-free.app` URL.
2. В `.env` пропиши:
   ```
   TRELLO_WEBHOOK_CALLBACK_URL=https://xxxx.ngrok-free.app/webhook/trello
   ```
   (новое значение подхватится само, перезапуск контейнера не нужен — `.env` читается на каждый запрос)
3. На странице **Доски** нажми «Установить вебхук» у нужной доски.

После этого изменения в Trello (новое вложение, смена колонки, архивация карточки) прилетают
на `/webhook/trello` и сразу синхронизируются — без ручного запуска `sync/initial`.

⚠️ Бесплатный ngrok выдаёт новый URL при каждом перезапуске — тогда шаги 2–3 нужно повторить
(старый вебхук сначала «Убрать вебхук», потом заново «Установить»).

Опционально: `TRELLO_API_SECRET` ("Secret" рядом с API Key на странице разработчика Trello) включает
проверку подписи `X-Trello-Webhook` входящих вызовов. Без него подпись не проверяется — ок для
локального теста, но для публичного окружения стоит задать.

## Развёртывание на собственном сервере

Production Compose рассчитан на Linux-сервер с Docker Compose (например, Oracle Cloud Free Tier).
Он запускает PHP, Nginx, Caddy с автоматическим HTTPS и PostgreSQL. Порт БД не публикуется наружу;
данные PostgreSQL хранятся в Docker volume.

1. Создай Ubuntu VM и разреши входящий TCP-трафик на порты `80` и `443` в облачном firewall и
   системном firewall. Для автоматического HTTPS нужен домен или бесплатный DDNS-домен с DNS-записью,
   указывающей на публичный IP сервера.
2. По SSH подключись к VM, установи Docker Engine и Docker Compose plugin, затем клонируй репозиторий:
   ```
   git clone https://github.com/ObidjonFrontEnd/trello-google-drive-sync.git
   cd trello-google-drive-sync
   ```
3. Создай production-файл окружения и заполни его:
   ```
   cp .env.production.example .env.production
   nano .env.production
   ```
   Задай свой `APP_DOMAIN`, сгенерируй уникальные `COOKIE_VALIDATION_KEY`, `DB_PASSWORD` и
   `ADMIN_PASSWORD`, добавь ключи Trello и Google OAuth. Не коммить `.env.production`.
4. Запусти сервисы и миграции:
   ```
   docker compose --env-file .env.production -f docker-compose.prod.yml up -d --build
   docker compose --env-file .env.production -f docker-compose.prod.yml exec app php yii migrate --interactive=0
   ```
5. В Google OAuth Client добавь `https://<APP_DOMAIN>/oauth/google/callback` как redirect URI.
   `TRELLO_WEBHOOK_CALLBACK_URL` в `.env.production` должен быть
   `https://<APP_DOMAIN>/webhook/trello`. После запуска подключи Google Drive и доски через админку.

Автоматический деплой при каждом push не настроен: для обновления на сервере выполни `git pull`, затем
повтори команду `docker compose ... up -d --build`. Named volume защищает базу от пересборки контейнера,
но не заменяет резервные копии.

## Структура проекта

- `components/TrelloClient.php` — обёртка над Trello REST API + проверка подписи вебхука
- `components/GoogleDriveClient.php` — обёртка над Google Drive API (OAuth, авто-рефреш токена)
- `controllers/GoogleOauthController.php` — подключение/переподключение Google-аккаунта
- `services/SyncService.php` — основная логика: папки год/месяц/карточка, версии файлов, links.txt
- `commands/SyncController.php` — консольные команды (`sync/initial`, `sync/card`)
- `controllers/WebhookController.php` — приём вебхуков Trello
- `controllers/BoardController.php` + `views/board/` — админка управления досками и вебхуками
- `migrations/` — схема БД (admin_user, board, card, file_version, google_token)

## Остановить / пересобрать

```
docker compose down          # остановить (данные БД сохраняются в volume)
docker compose down -v       # остановить и стереть БД
docker compose up -d --build # пересобрать после изменений в Dockerfile/composer.json
```
