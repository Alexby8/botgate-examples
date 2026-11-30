# Заявки в Битрикс24

Лид по номеру заявки и поиск при неопределённом результате.

## Запуск

Нужны PHP 8.3+, cURL, PDO SQLite и портал с REST 3.0. Включите лиды, выдайте вебхуку права на чтение и создание. Задайте BOT_DB_PATH, BITRIX_WEBHOOK_URL вида https://your-portal.bitrix24.ru/rest/api/USER_ID/WEBHOOK_SECRET/ и BITRIX_REQUEST_FIELD с техническим кодом строкового поля.

Путь BOT_DB_PATH должен быть абсолютным. SQLite и секреты храните за пределами публичного каталога.

Выполните команды из каталога php.

```sh
php init.php
php intake.php T-1042 "Алёна" "Нужна настройка интеграции"
php worker.php
```

Откройте лид и проверьте сохранение T-1042 в пользовательском поле. Для сверки используйте php reconcile.php T-1042. remote.php содержит клиент REST 3.0, app.php — очередь.

[Руководство BotGate](https://bot-gate.ru/guides/telegram-bot-bitrix24-leads)
