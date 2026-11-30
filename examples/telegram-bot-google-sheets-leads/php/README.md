# Заявки в Google Таблицы

Приём заявки, добавление строки и сверка после таймаута.

## Запуск

Нужны PHP 8.3+, PDO SQLite и Composer. Задайте BOT_DB_PATH, GOOGLE_SHEETS_ID и GOOGLE_APPLICATION_CREDENTIALS. Дайте сервисному аккаунту право редактирования и добавьте на лист Leads заголовки request_id, created_utc, name, subject.

Путь BOT_DB_PATH должен быть абсолютным. SQLite и секреты храните за пределами публичного каталога.

Выполните команды из каталога php.

```sh
composer install
php init.php
php intake.php T-1042 "Алёна" "Нужна консультация"
php worker.php
```

В таблице появится строка T-1042. При потере ответа выполните php reconcile.php T-1042. app.php ведёт состояния, remote.php вызывает Google Sheets API.

[Руководство BotGate](https://bot-gate.ru/guides/telegram-bot-google-sheets-leads)
