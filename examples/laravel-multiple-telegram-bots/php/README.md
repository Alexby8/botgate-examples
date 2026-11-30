# Несколько ботов в Laravel

Два Telegram-бота изолируют webhook, токены, чаты и очереди.

## Запуск

Создайте учебный Laravel 13 с PHP 8.3+ и SQLite. Перенесите app/ и миграцию. Добавьте определения маршрута и расписания из routes/. Задайте HTTPS APP_URL, APP_KEY, QUEUE_CONNECTION=database и CACHE_STORE=database. При выполнении bots:add введите токены двух тестовых ботов.

В существующем withRouting в bootstrap/app.php добавьте параметр.

```php
api: __DIR__.'/../routes/api.php',
```

```sh
php artisan migrate
php artisan bots:add agency-a "Север"
php artisan bots:add agency-b "Юг"
php artisan bots:webhook 1
php artisan bots:webhook 2
php artisan bots:drain
php artisan schedule:work
```

Подставьте ID, выданные bots:add. Запустите независимые процессы очереди для bot-in-1, bot-out-1, bot-in-2 и bot-out-2. Отправьте /start обоим ботам с одного аккаунта и сравните ответы и записи в bot_chats.

[Руководство BotGate](https://bot-gate.ru/guides/laravel-multiple-telegram-bots)
