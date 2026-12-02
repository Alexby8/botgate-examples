# Заказы WooCommerce в Telegram

Подписанный webhook и отдельная отправка уведомления.

## Запуск

Нужны PHP 8.3+, cURL, mbstring, PDO SQLite и HTTPS с корнем public/. Задайте BOT_DB_PATH, WOOCOMMERCE_SECRET, BOT_TOKEN и TELEGRAM_CHAT_ID. В WooCommerce создайте webhook Order created с адресом /webhook.php и тем же секретом.

ID рабочего чата возьмите из message.chat.id сообщения с вашей меткой в выбранном чате. Для группы отправьте команду, адресованную боту, и сохраните отрицательный ID вместе со знаком.

Путь BOT_DB_PATH должен быть абсолютным. SQLite и секреты храните за пределами публичного каталога.

Выполните команды из каталога php.

```sh
php init.php
php worker.php
```

Создайте тестовый заказ и запустите worker.php снова. В чате появится одно сообщение с отображаемым номером WooCommerce (number), статусом и суммой. При отсутствии подходящей метки используется внутренний id. Очередь различает заказы по id. public/webhook.php принимает события, app.php хранит очередь и отправляет сообщение.

[Руководство BotGate](https://bot-gate.ru/guides/woocommerce-telegram-order-notifications)
