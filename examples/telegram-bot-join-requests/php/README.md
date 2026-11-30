# Заявки на вступление

Карточка администратора, актуальная версия заявки и решение.

## Запуск

Нужны PHP 8.3+, cURL, PDO SQLite, HTTPS с корнем public/. Задайте BOT_DB_PATH, BOT_TOKEN, WEBHOOK_SECRET, WEBHOOK_URL для /webhook.php, ADMIN_ID личного чата, TARGET_CHAT_ID закрытого канала и ENROLLED_USER_IDS списком через запятую.

Путь BOT_DB_PATH должен быть абсолютным. SQLite и секреты храните за пределами публичного каталога.

Выполните команды из каталога php.

```sh
php init.php
php setup-webhook.php
php worker.php
```

Дайте боту can_invite_users. Администратор открывает личный чат бота. Ученик открывает ссылку с одобрением и подаёт заявку. Запускайте worker после заявки и нажатия. app.php проверяет карточку, доступ и актуальность.

[Руководство BotGate](https://bot-gate.ru/guides/telegram-bot-join-requests)
