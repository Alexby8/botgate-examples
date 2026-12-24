<?php
declare(strict_types=1);

require_once __DIR__.'/draft.php';

function verifyCase(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException("Failed: $test");
    }
    echo "$test OK\n";
}

$a = new Dialogue();
$b = new Dialogue();
$teams = ['IT' => ['Анна' => '42'], 'OFFICE' => ['Иван' => '43']];
$limited = ['OFFICE' => $teams['OFFICE']];
$fail = static fn(Draft $d): string => throw new RuntimeException('timeout');
$a->handle('Принтер', null, $teams, $fail);
$b->handle('Стол', null, $limited, $fail);
$key = $a->keyboard($teams)[0][0]['callback_data'];
$b->keyboard($limited);
$b->handle('IT', null, $limited, $fail);
verifyCase(!isset($b->choices[$key]) && $b->draft?->queue === '', 'Separate employees');
$a->handle($a->choices[$key], null, $teams, $fail);
$a->handle('Анна', null, $teams, $fail);
$old = $a->keyboard($teams)[0][0]['callback_data'];
$a->handle('Второй этаж', null, $teams, $fail);
$a->handle('Ошибка', 'file1', $teams, $fail);
$a->keyboard($teams);
verifyCase(!isset($a->choices[$old]) && $a->draft?->text === "Принтер\nВторой этаж\nОшибка", 'Old button and caption');
verifyCase(str_contains($a->handle('', null, $teams, $fail), 'вложение'), 'Unsupported file');
$a->handle('/edit', null, $teams, $fail);
$a->handle('Принтер в 305', null, $teams, $fail);
verifyCase($a->draft?->photos === ['file1'] && $b->draft?->photos === [], 'Edit keeps own photos');
$a->handle('/create', null, $teams, static fn(Draft $d): string => 'IT-42');
foreach (['Стул', 'OFFICE', 'Иван', '/create'] as $value) {
    $a->handle($value, null, $teams, $fail);
}
$id = $a->draft->id ?? throw new RuntimeException('Lost draft');
$last = $a->handle('/last', null, $teams, $fail);
verifyCase(str_contains($last, 'IT-42') && str_contains($last, $id) && str_contains($last, 'не подтверждена'), 'Last link warning');
$link = $a->handle('/retry', null, $teams, static fn(Draft $d): string => $d->id === $id ? 'OFFICE-2' : 'error');
verifyCase($link === 'OFFICE-2', 'Same unique on retry');
