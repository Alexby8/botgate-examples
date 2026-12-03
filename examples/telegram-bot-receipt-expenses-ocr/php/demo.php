<?php
declare(strict_types=1);

require __DIR__.'/ledger.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$db = new PDO('sqlite:'.__DIR__.'/expenses.sqlite');
if (!$db->query("SELECT 1 FROM sqlite_master WHERE name='receipts'")->fetchColumn()) {
    $db->exec(file_get_contents(__DIR__.'/schema.sql'));
}
$owner = 1;
$mode = $argv[1] ?? '--fixture';
$path = $argv[2] ?? __DIR__.'/fixture.txt';
if (!in_array($mode, ['--fixture','--image'], true) || !is_file($path) || filesize($path) > 5 * 1024 * 1024) {
    exit("Укажите --fixture файл.txt или --image фото.jpg до 5 МБ.\n");
}
$bytes = file_get_contents($path);
$recognize = static function () use ($mode, $bytes): string {
    if ($mode === '--fixture') {
        return $bytes;
    }
    require __DIR__.'/vendor/autoload.php';
    require __DIR__.'/vision.php';
    return receiptText($bytes);
};
$hash = hash('sha256', $bytes);
$id = draft($db, $owner, $mode.'-'.$hash, $hash, $recognize);
while (true) {
    $row = receipt($db, $owner, $id);
    $message = card($row);
    echo "\n".$message['text']."\n";
    $keys = array_column(array_column($message['reply_markup']['inline_keyboard'], 0), 'callback_data');
    foreach ($message['reply_markup']['inline_keyboard'] as $i=>$line) {
        echo ($i+1).'. '.$line[0]['text']."\n";
    }
    echo "отчёт / исправить / выход\n> ";
    $input = fgets(STDIN);
    if ($input === false || trim($input) === 'выход') break;
    $action = trim($input);
    try {
        if ($action === 'отчёт') {
            $rows = expenseReport($db, $owner);
            echo 'Записей: '.count($rows)."\n";
            foreach ($rows as $item) {
                echo $item['day'].' · '.CATEGORIES[$item['category']].' · '.rubles((int) $item['kopecks'])."\n";
            }
        } elseif ($action === 'исправить' && $row['status'] === 'review') {
            echo "Сумма в рублях: ";
            $amount = trim((string) fgets(STDIN));
            echo "Дата ДД.ММ.ГГГГ: ";
            correct($db,$owner,$id,(int)$row['revision'],$amount,trim((string) fgets(STDIN)));
        } elseif (ctype_digit($action) && isset($keys[(int)$action-1])) {
            press($db,$owner,$keys[(int)$action-1]);
        }
    } catch (DomainException $e) {
        echo $e->getMessage()."\n";
    }
}
