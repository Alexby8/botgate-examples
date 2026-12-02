<?php

declare(strict_types=1);

require __DIR__ . '/Privacy.php';

function demoCommand(int $owner, string $text): PrivateCommand
{
    $message = (object) ['chat' => (object) ['type' => 'private', 'id' => $owner],
        'from' => (object) ['id' => $owner], 'text' => $text];
    return PrivateCommand::fromUpdate((object) ['message' => $message])
        ?? throw new LogicException('Некорректное тестовое сообщение.');
}

$db = new PDO('sqlite::memory:');
$db->exec((string) file_get_contents(__DIR__ . '/schema.sql'));
$db->exec("INSERT INTO profiles VALUES (101, 'Саша'), (202, 'Оля')");
$db->exec("INSERT INTO attachments VALUES (1, 101, CAST('Первая работа' AS BLOB)), (2, 202, CAST('Другая работа' AS BLOB))");
$db->exec('INSERT INTO reminders VALUES (11, 101, 1000), (12, 202, 1000)');
$dir = sys_get_temp_dir() . '/privacy-' . bin2hex(random_bytes(12));
if (!mkdir($dir, 0700)) {
    throw new RuntimeException('Не удалось создать временную папку.');
}
try {
    $privacy = new Privacy($db, $dir);
    $showArchive = static function (int $owner, string $path): void {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Не удалось прочитать ZIP.');
        }
        try {
            echo "Документ для чата $owner\n", $zip->getFromName('profile.json'), "\n",
                $zip->getFromName('attachments/1.txt'), "\n";
        } finally {
            $zip->close();
        }
    };
    echo $privacy->command(demoCommand(101, '/export'), 1000, $showArchive), "\n";
    $prompt = $privacy->command(demoCommand(101, '/delete'), 1000, $showArchive);
    if (!preg_match('~/confirm [a-f0-9]{24}~', $prompt, $match)) {
        throw new LogicException('Ожидался код удаления.');
    }
    echo $privacy->command(demoCommand(202, $match[0]), 1001, $showArchive), "\n";
    echo $privacy->command(demoCommand(101, $match[0]), 1001, $showArchive), "\n";
    $showReminder = static function (int $owner): void {
        echo "Напоминание для чата $owner\n";
    };
    $privacy->deliverReminder(11, 1002, $showReminder);
    $privacy->deliverReminder(12, 1002, $showReminder);
} finally {
    rmdir($dir);
}
