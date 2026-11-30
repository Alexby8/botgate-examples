# Голосовые сообщения и расшифровка

Короткое голосовое превращается в редактируемый текст. Клиент подтверждает свою версию.

## Запуск

PHP 8.3+, PDO SQLite, cURL и mbstring. Используйте отдельного бота и HTTPS с корнем public/. Настройте BOT_DB_PATH вне public/, BOT_TOKEN, WEBHOOK_SECRET и WEBHOOK_URL для /webhook.php, VOICE_CHAT_ID тестового чата и SPEECHKIT_API_KEY сервисного аккаунта SpeechKit региона Россия.

```sh
php init.php
php setup-webhook.php
# Пришлите короткое голосовое.
php worker.php
php recognize.php
php worker.php
```

В чате появится черновик. Отправьте /edit 1 ИСПРАВЛЕННЫЙ ТЕКСТ, затем /confirm 1. Подставьте ID своего черновика и запускайте worker.php после команд. В voices отложенная задача и итоговая версия текста.

[Руководство BotGate](https://bot-gate.ru/guides/telegram-bot-voice-to-text)
