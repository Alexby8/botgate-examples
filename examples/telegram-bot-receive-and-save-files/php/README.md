# Сохранение файлов Telegram

Фото или PDF скачивается в закрытый каталог прямым Telegram API или BotGate SDK.

## Запуск

PHP 8.3+ с cURL и fileinfo. В личном чате нового тестового бота без webhook отправьте свой PDF. В getUpdates найдите сообщение по подписи и имени файла, запишите один объект из result с его update_id в update.json рядом с save-telegram-file.php. При работающем webhook возьмите входящий объект после проверки секрета. TELEGRAM_TEST_USER_ID — число в message.from.id выбранного сообщения. Структура есть в update.example.json. Укажите TELEGRAM_TEST_USER_ID и абсолютный TELEGRAM_FILES_DIR вне публичного каталога. Для прямого API задайте TELEGRAM_BOT_TOKEN. Для SDK задайте BOTGATE_API_KEY и BOTGATE_BOT_ID.

```sh
# Прямой Telegram API
php save-telegram-file.php
# Через BotGate SDK
composer install
php save-botgate-file.php
```

Проверьте имя готового файла, тип и размер. attachment.php выбирает вложение, private-file.php сохраняет байты, два CLI-скрипта подключают разные транспорты. После ошибки в каталоге не должно быть .part.

[Руководство BotGate](https://bot-gate.ru/guides/telegram-bot-receive-and-save-files)
