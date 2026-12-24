<?php
declare(strict_types=1);

require_once __DIR__.'/draft.php';

$dialog = new Dialogue();
$teams = ['IT' => ['Анна' => '12345', 'Иван' => '54321'], 'OFFICE' => ['Иван' => '54321']];
$create = static function (Draft $draft): string {
    if (count($draft->photos) !== 2) {
        throw new RuntimeException('Expected two photos');
    }
    echo json_encode($draft->payload(['55', '56']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    return 'https://tracker.yandex.ru/'.$draft->queue.'-42';
};
foreach (['Не печатает принтер', 'IT', 'Анна', 'photo1', 'photo2', '/create', '/last'] as $input) {
    $photo = str_starts_with($input, 'photo') ? $input : null;
    $text = $photo ? ($photo === 'photo2' ? 'Кабинет 305' : '') : $input;
    echo $dialog->handle($text, $photo, $teams, $create)."\n";
    foreach ($dialog->keyboard($teams) as $row) {
        echo '['.$row[0]['text'].'] ';
    }
    echo "\n";
}
