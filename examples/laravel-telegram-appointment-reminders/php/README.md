# Напоминания о записи на Laravel

Создание, перенос и отмена консультации. Напоминание проверяет текущую версию.

## Запуск

Скопируйте app/ и файл миграции в тестовый Laravel 12 или 13, добавьте строку расписания из routes/console.php. Настройте TELEGRAM_BOT_TOKEN в services.telegram.token и общее хранилище CACHE_STORE=database со стандартной миграцией cache_locks. Клиент открывает личный чат бота.

```sh
php artisan migrate
php artisan schedule:list
```

Пример ручного прогона с переносом и отменой приведён в статье. Appointments содержит бизнес-логику, ManageAppointments отвечает за CLI.

[Руководство BotGate](https://bot-gate.ru/guides/laravel-telegram-appointment-reminders)
