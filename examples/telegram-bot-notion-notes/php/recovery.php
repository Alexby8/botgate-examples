<?php
declare(strict_types=1);

/** @return array{text:string,reply_markup?:array{inline_keyboard:list<list<array{text:string,url:string}>>}} */
function chooseProject(PDO $db, int $owner, int $chat, int $id, string $key): array
{
    $projects = ['shop'=>'Магазин', 'site'=>'Сайт'];
    if (!isset($projects[$key])) {
        throw new DomainException('Неизвестный проект');
    }
    $db->prepare("UPDATE notes SET project=?,state='ready'
        WHERE id=? AND owner=? AND chat=? AND state='draft'")
        ->execute([$projects[$key], $id, $owner, $chat]);

    $read = $db->prepare('SELECT state,project,url FROM notes WHERE id=? AND owner=? AND chat=?');
    $read->execute([$id, $owner, $chat]);
    /** @var array{state:string,project:string,url:?string}|false $note */
    $note = $read->fetch(PDO::FETCH_ASSOC);
    if (!$note) {
        return ['text'=>'Заметка недоступна'];
    }
    if ($note['state'] === 'saved' && $note['url'] !== null) {
        return [
            'text'=>'Сохранено в «'.$note['project'].'»',
            'reply_markup'=>['inline_keyboard'=>[[['text'=>'Открыть в Notion','url'=>$note['url']]]]],
        ];
    }
    return ['text'=>match ($note['state']) {
        'ready' => 'Заметка в очереди. Проект: '.$note['project'],
        'sending' => 'Проверяем результат сохранения. Нажмите эту кнопку позже.',
        default => 'Проверьте состояние заметки.',
    }];
}

/** @param list<array{id:string,url:string}> $pages Results of the exact source-key lookup. */
function recoverNote(PDO $db, int $id, array $pages, bool $hasMore): bool
{
    if ($hasMore || count($pages) !== 1 || $pages[0]['id'] === '' || $pages[0]['url'] === '') {
        return false;
    }
    $save = $db->prepare("UPDATE notes SET state='saved',page_id=?,url=?
        WHERE id=? AND state='sending'");
    $save->execute([$pages[0]['id'], $pages[0]['url'], $id]);
    return $save->rowCount() === 1;
}
