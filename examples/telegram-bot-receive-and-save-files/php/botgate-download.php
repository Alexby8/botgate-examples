<?php
declare(strict_types=1);

function saveBotGateFile(BotGate\BotClient $bot, string $filePath, string $directory): string
{
    return savePrivateFile($directory, static function (callable $append) use ($bot, $filePath): void {
        $stream = $bot->downloadFile($filePath);
        try {
            while (true) {
                $chunk = $stream->read(8192);
                if ($chunk === '') {
                    if ($stream->eof()) {
                        break;
                    }
                    throw new RuntimeException('Поток перестал отдавать данные.');
                }
                $append($chunk);
            }
        } finally {
            $stream->close();
        }
    });
}
