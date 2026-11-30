# Мини-курс в боте

Пять уроков, продолжение с сохранённого места и отключаемые напоминания.

## Запуск

Создайте учебный Laravel 13 с PHP 8.3+ и SQLite. Перенесите app/, config/ и миграцию. Добавьте определения маршрута и расписания из routes/. В .env укажите HTTPS APP_URL, BOT_TOKEN и случайный BOT_WEBHOOK_SECRET. Для расписания запустите php artisan schedule:work в отдельном терминале.

В существующем withRouting в bootstrap/app.php добавьте параметр.

```php
api: __DIR__.'/../routes/api.php',
```

```sh
php artisan migrate
php artisan route:list --path=api/telegram
php artisan bot:webhook
php artisan bot:deliver --watch
```

Отправьте /start, ответьте на первый урок и попробуйте /continue до и после наступления available_at. /remind_on включает напоминания, /stop выключает их и сохраняет прогресс.

[Руководство BotGate](https://bot-gate.ru/guides/telegram-bot-mini-course)
