# Напоминания о записи на Laravel

Создание, перенос и отмена консультации. Напоминание проверяет текущую версию.

## Запуск

Скопируйте app/ и файл миграции в тестовый Laravel 12 или 13. Настройте TELEGRAM_BOT_TOKEN в services.telegram.token и общее хранилище CACHE_STORE=database со стандартной миграцией cache_locks. Получите chat_id из личного сообщения клиента тестовому боту.

```sh
php artisan migrate
```

Пройдите три ручных проверки из статьи до включения правила расписания: первое напоминание, перенос другой записи и отмена третьей. Затем добавьте правило из routes/console.php и выполните php artisan schedule:list. Appointments содержит бизнес-логику, ManageAppointments отвечает за CLI.

[Руководство BotGate](https://bot-gate.ru/guides/laravel-telegram-appointment-reminders)
