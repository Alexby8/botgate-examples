# Рассылка на Laravel

Подписка, кампания, пауза, продолжение, отписка и статистика.

## Запуск

Создайте учебный Laravel 13 с PHP 8.3+ и SQLite. Перенесите app/, config/ и миграцию, объедините определения из routes/api.php и routes/console.php со своими. Установите QUEUE_CONNECTION=database и CACHE_STORE=database. Задайте BOTGATE_API_KEY, BOTGATE_TIMEOUT=10, BOTGATE_RETRY_MAX=0, BROADCAST_BOT_ID, TELEGRAM_BOT_TOKEN, APP_URL и BROADCAST_WEBHOOK_SECRET.

В существующем withRouting в bootstrap/app.php добавьте параметр.

```php
api: __DIR__.'/../routes/api.php',
```

```sh
composer require botgate/laravel:^1.1
php artisan migrate
php artisan broadcast:webhook
# Подпишите два аккаунта через /subscribe.
php artisan broadcast:control draft "Тестовая рассылка"
php artisan broadcast:control start 1
php artisan broadcast:control tick
php artisan queue:work database --queue=telegram-broadcast --once --tries=1 --timeout=30
```

Подставьте ID из вывода draft. После первой отправки поставьте pause, отпишите второго получателя через /stop, затем выполните resume и tick. Статистика broadcast:control status должна показывать sent и skipped. Для фоновой работы используйте schedule:work и обычный queue:work, таймаут должен быть меньше retry_after.

[Руководство BotGate](https://bot-gate.ru/guides/laravel-telegram-broadcast)
