# Приём фотоальбома на PHP

Поздняя фотография обновляет список. Подтверждение сохраняет одну заявку.

## Запуск

Нужны PHP 8.3+, PDO SQLite, cURL и HTTPS с корнем `public/`.

Задайте переменные `BOT_DB_PATH`, `BOT_TOKEN`, `WEBHOOK_SECRET`, `WEBHOOK_URL`. Путь к SQLite должен быть абсолютным и лежать за пределами public/. Укажите HTTPS-адрес /webhook.php в WEBHOOK_URL. После действий запускайте worker.php.

Из каталога примера выполните.

```sh
php init.php
php setup-webhook.php
```

После /start запустите php worker.php. Отправьте фото альбомом. Первый запуск обработает новые части и назначит время проверки. Ещё один запуск через две секунды выведет список. После нажатия «Отправить заявку» снова запустите обработчик, чтобы получить номер.

```sh
php worker.php
sleep 2
php worker.php
```

[Руководство BotGate](https://bot-gate.ru/guides/telegram-bot-receive-photo-album)
