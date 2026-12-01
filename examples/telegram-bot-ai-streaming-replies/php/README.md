# Потоковый ответ ИИ

Тестовый поток показывает временный черновик, итог, Stop и обрыв.

## Запуск

PHP 8.3+, PDO SQLite, cURL и mbstring. Используйте отдельного бота и HTTPS с корнем public/. Укажите APP_DB вне public/, BOT_TOKEN, WEBHOOK_SECRET, WEBHOOK_URL для /webhook.php и ALLOWED_USER_ID тестового чата. До регистрации webhook отправьте новому тестовому боту /start. В ответе getUpdates найдите это личное сообщение и возьмите message.from.id для ALLOWED_USER_ID. После регистрации webhook отправьте /start ещё раз. Только для реального режима дополнительно задайте OPENAI_API_KEY и OPENAI_MODEL.

```sh
php init.php
php setup-webhook.php
# Нажмите «Старт» или отправьте /start в личном чате.
php worker.php
# После приглашения отправьте «С чего начать настройку бота?».
STREAM_DEMO=complete php generate.php
php worker.php
```

Команда /start только ставит приветствие в очередь. Первый вопрос создаёт запись в generations. В тестовом режиме generate.php показывает заранее подготовленный текст. worker.php запишет результат как постоянное сообщение. STREAM_DEMO=broken имитирует обрыв. Во время генерации используйте Stop или /cancel.

[Руководство BotGate](https://bot-gate.ru/guides/telegram-bot-ai-streaming-replies)
