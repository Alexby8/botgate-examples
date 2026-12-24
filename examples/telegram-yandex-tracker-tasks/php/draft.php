<?php
declare(strict_types=1);

final class Draft
{
    /** @var list<string> */
    public array $photos = [];
    public string $queue = '';
    public string $person = '';
    public string $assignee = '';
    public bool $attempted = false;

    public function __construct(public string $text, public string $id)
    {
    }

    /**
     * @param list<string> $files
     * @return array<string,mixed>
     */
    public function payload(array $files): array
    {
        return [
            'queue' => $this->queue,
            'summary' => mb_substr(explode("\n", $this->text)[0], 0, 100),
            'description' => $this->text."\n\nЗаявка ".$this->id,
            'assignee' => $this->assignee,
            'unique' => $this->id,
            'attachmentIds' => $files,
        ];
    }
}

final class Dialogue
{
    public ?Draft $draft = null;
    public string $last = '';
    public int $offset = 0;
    public string $lastInfo = '';
    public bool $editing = false;
    /** @var array<string,string> */
    public array $choices = [];

    /**
     * @param array<string,array<string,string>> $teams
     * @return list<list<array{text:string,callback_data:string}>>
     */
    public function keyboard(array $teams): array
    {
        $this->choices = [];
        $d = $this->draft;
        if (!$d) {
            return [];
        }
        $actions = match (true) {
            $d->attempted => ['/retry' => 'Повторить после проверки'],
            $this->editing => [],
            $d->queue === '' => array_combine(array_keys($teams), array_keys($teams)),
            $d->person === '' => array_combine(array_keys($teams[$d->queue] ?? []), array_keys($teams[$d->queue] ?? [])),
            default => ['/create' => 'Создать задачу', '/edit' => 'Изменить описание', '/route' => 'Сменить назначение'],
        };
        $actions['/cancel'] = 'Отменить';
        $rows = [];
        foreach ($actions as $command => $label) {
            $token = $d->id.'.'.bin2hex(random_bytes(6));
            $this->choices[$token] = (string) $command;
            $rows[] = [['text' => $label, 'callback_data' => $token]];
        }
        return $rows;
    }

    public string $reply = '';

    /**
     * @param array<string,array<string,string>> $teams
     * @param Closure(Draft):string $create
     */
    public function handle(string $text, ?string $photo, array $teams, Closure $create): string
    {
        $this->choices = [];
        if ($photo !== null && ($this->draft === null || $this->draft->person === '' || $this->editing)) {
            return 'Фото не добавлено. Сначала отправьте описание и выберите назначение.';
        }
        if ($photo === null && $text === '') {
            return 'Не удалось добавить вложение. Отправьте JPEG как фото после выбора исполнителя.';
        }
        if ($photo === null && $text === '/last') {
            $previous = $this->last === '' ? 'Пока нет подтверждённых задач.'
                : "Последняя подтверждённая задача\n".$this->lastInfo."\n".$this->last;
            return $previous.($this->draft ? "\nТекущая заявка ".$this->draft->id.' ещё не подтверждена.' : '');
        }
        if ($photo === null && $text === '/cancel') {
            $this->editing = false;
            $this->draft = null;
            return 'Черновик сброшен. Задачи в Трекере сохранены.';
        }
        $d = $this->draft;
        if ($d === null) {
            if (str_starts_with($text, '/')) {
                return 'Отправьте описание отдельным сообщением. Первая строка станет заголовком.';
            }
            if (mb_strlen($text) > 1800) {
                return 'Сократите текст до 1800 символов и отправьте заново.';
            }
            $this->draft = new Draft($text, 'tg-'.bin2hex(random_bytes(10)));
            return 'Очередь · '.implode(' или ', array_keys($teams));
        }
        if ($this->editing) {
            if (str_starts_with($text, '/') || mb_strlen($text) > 1800) {
                return 'Отправьте новое описание до 1800 символов или /cancel.';
            }
            $d->text = $text;
            $this->editing = false;
            return $this->preview($d);
        }
        if ($d->queue === '') {
            if (!isset($teams[$text])) {
                return 'Введите ключ очереди · '.implode(' или ', array_keys($teams));
            }
            $d->queue = $text;
            return 'Исполнитель · '.implode(' или ', array_keys($teams[$text]));
        }
        if ($d->person === '') {
            if (!isset($teams[$d->queue][$text])) {
                return 'Выберите имя · '.implode(' или ', array_keys($teams[$d->queue] ?? []));
            }
            $d->person = $text;
            $d->assignee = $teams[$d->queue][$text];
        } elseif ($photo === null && $text === ($d->attempted ? '/retry' : '/create')) {
            if (($teams[$d->queue][$d->person] ?? null) !== $d->assignee) {
                return 'Состав команды изменился. Проверьте заявку и выполните /cancel.';
            }
            $d->attempted = true;
            try {
                $this->last = $create($d);
                $this->lastInfo = $d->id.' · '.gmdate('Y-m-d H:i').' UTC · '.mb_substr($d->text, 0, 100);
            } catch (RuntimeException $error) {
                return "Проверьте ".$d->id." в Трекере. ".$error->getMessage()
                    ."\nЕсли задачи нет, исправьте причину и отправьте /retry. Иначе /cancel.";
            }
            $this->draft = null;
            return $this->last;
        } elseif ($d->attempted) {
            return 'Сначала проверьте '.$d->id.' в Трекере. Доступны /retry и /cancel.';
        } elseif ($photo === null && $text === '/edit') {
            $this->editing = true;
            return 'Отправьте полное новое описание. Фотографии сохранятся.';
        } elseif ($photo === null && $text === '/route') {
            $d->queue = $d->person = $d->assignee = '';
            return 'Очередь · '.implode(' или ', array_keys($teams));
        } else {
            if ($photo === null && str_starts_with($text, '/')) {
                return 'Неизвестная команда. Выберите действие под сообщением.';
            }
            $updated = $text === '' ? $d->text : $d->text."\n".$text;
            if (mb_strlen($updated) > 1800) {
                return 'Сообщение не добавлено. Сократите общее описание до 1800 символов.';
            }
            if ($photo !== null) {
                if (in_array($photo, $d->photos, true) || count($d->photos) >= 3) {
                    return 'Фото и подпись не добавлены. Допустимо до трёх разных фотографий.';
                }
                $d->photos[] = $photo;
            }
            $d->text = $updated;
        }
        return $this->preview($d);
    }

    private function preview(Draft $d): string
    {
        return $d->queue.' · '.$d->person.' · фото '.count($d->photos)."/3\n"
            .$d->text."\nДополните текст, пришлите фото или выберите действие.";
    }
}
