<?php
declare(strict_types=1);

/** @param callable(callable(string): void): void $transfer */
function savePrivateFile(string $directory, callable $transfer): string
{
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
        throw new RuntimeException('Не удалось создать приватный каталог.');
    }
    $base = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.bin2hex(random_bytes(16));
    $temporary = $base.'.part';
    $output = fopen($temporary, 'xb');
    if ($output === false) {
        throw new RuntimeException('Не удалось создать временный файл.');
    }
    $total = 0;
    try {
        if (!chmod($temporary, 0600)) {
            throw new RuntimeException('Не удалось ограничить доступ к файлу.');
        }
        $append = static function (string $chunk) use ($output, &$total): void {
            $length = strlen($chunk);
            if ($total + $length > ATTACHMENT_MAX_BYTES) {
                throw new RuntimeException('Превышен лимит скачивания.');
            }
            $offset = 0;
            while ($offset < $length) {
                $written = fwrite($output, substr($chunk, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException('Не удалось записать файл.');
                }
                $offset += $written;
            }
            $total += $length;
        };
        $transfer($append);
        if ($total === 0 || !fflush($output)) {
            throw new RuntimeException('Файл пуст или не записан полностью.');
        }
        fclose($output);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporary);
        $extension = match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => throw new RuntimeException('Тип файла не разрешён в примере.'),
        };
        $destination = $base.'.'.$extension;
        if (!rename($temporary, $destination)) {
            throw new RuntimeException('Не удалось завершить сохранение.');
        }
        return $destination;
    } finally {
        if (is_resource($output)) {
            fclose($output);
        }
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}
