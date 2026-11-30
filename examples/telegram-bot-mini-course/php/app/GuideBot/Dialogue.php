<?php

declare(strict_types=1);

namespace App\GuideBot;

use Illuminate\Support\Facades\DB;

final class Dialogue
{
    public function handle(Event $event): void
    {
        DB::table('demo_users')->insertOrIgnore(['chat_id' => $event->chatId]);
        $user = DB::table('demo_users')->where('chat_id', $event->chatId)->lockForUpdate()->first();
        if (!$user || (int) $user->course_version !== 1) {
            throw new \RuntimeException('Unsupported course version');
        }
        $action = $event->action;
        $text = 'Команды: /continue — урок, /progress — прогресс, /remind_on — включить напоминания, /stop — отключить их.';
        $buttons = $this->menu();
        if (in_array($action, ['/stop', '/remind_on'], true)) {
            $enabled = $action === '/remind_on';
            $this->change($user, ['reminders' => $enabled]);
            $text = $enabled ? 'Напоминания включены. Не более одного на текущий этап, не раньше чем через 24 часа.'
                : 'Напоминания отключены. Прогресс сохранён; /continue работает в любое время.';
        } elseif ($action === '/progress') {
            $text = 'Пройдено '.(int) $user->completed.' из 5. Напоминания: '.((bool) $user->reminders ? 'включены.' : 'отключены.');
        } elseif (in_array($action, ['/start', '/continue', 'course:v1:continue'], true)) {
            if ((int) $user->completed === 5) {
                $text = 'Курс завершён: 5 из 5. Поздравляем! Прогресс сохранён.';
            } elseif ((int) $user->active_lesson === 0 && now()->getTimestamp() < (int) $user->available_at) {
                $hours = (int) ceil(((int) $user->available_at - now()->getTimestamp()) / 3600);
                $text = 'Следующий урок ещё закрыт. Осталось не более '.$hours.' ч. Вернитесь через /continue.';
            } else {
                if ((int) $user->active_lesson === 0) {
                    $this->change($user, ['active_lesson' => (int) $user->completed + 1]);
                }
                [$text, $buttons] = $this->lesson((int) $user->active_lesson);
                if ($action === '/start') {
                    $text = "Курс из пяти занятий. Следующий урок — после верного ответа и паузы 24 часа. Напоминания включаются отдельно: /remind_on.\n\n".$text;
                }
            }
        } elseif ($event->callbackId !== null && preg_match('/^course:v1:answer:([1-5]):([ab])$/D', $action, $match)) {
            $lesson = (int) $match[1];
            $choice = $match[2];
            if ($lesson !== (int) $user->active_lesson || $lesson !== (int) $user->completed + 1) {
                $text = 'Этот ответ относится к другому или уже пройденному уроку. Нажмите «Продолжить».';
            } elseif (Lessons::all()[$lesson]['correct'] !== $choice) {
                [$text, $buttons] = $this->lesson($lesson);
                $text = "Пока неверно. Перечитайте объяснение и попробуйте снова.\n\n".$text;
            } else {
                DB::table('demo_answers')->insert([
                    'chat_id' => $event->chatId, 'lesson' => $lesson, 'choice' => $choice, 'answered_at' => now()->getTimestamp(),
                ]);
                $this->change($user, ['completed' => $lesson, 'active_lesson' => 0,
                    'available_at' => $lesson < 5 ? now()->getTimestamp() + 86400 : 0]);
                $text = $lesson === 5 ? 'Верно! Курс завершён: 5 из 5. Поздравляем!'
                    : 'Верно! Урок '.$lesson.' пройден. Следующий откроется через 24 часа. Используйте /continue.';
            }
        } elseif ($event->callbackId !== null) {
            $text = 'Эта кнопка не поддерживается. Откройте актуальный урок через /continue.';
        }
        Outbox::add($event->chatId, 'update:'.$event->updateId, ['text' => $text, 'reply_markup' => $buttons]);
    }

    /** @param array<string, int|bool> $fields */
    private function change(\stdClass $user, array $fields): void
    {
        foreach ($fields as $key => $value) {
            $user->{$key} = $value;
        }
        $user->revision = (int) $user->revision + 1;
        $user->reminder_due = (bool) $user->reminders && (int) $user->completed < 5
            ? max(now()->getTimestamp() + 86400, (int) $user->available_at) : null;
        DB::table('demo_users')->where('chat_id', $user->chat_id)->update($fields + [
            'revision' => $user->revision, 'reminder_due' => $user->reminder_due,
        ]);
        // Pending reminder rows are invalidated by revision, without locking them here.
    }

    /** @return array{string, array<string, mixed>} */
    private function lesson(int $number): array
    {
        $lesson = Lessons::all()[$number];
        $rows = [];
        foreach ($lesson['options'] as $choice => $label) {
            $rows[] = [['text' => $label, 'callback_data' => 'course:v1:answer:'.$number.':'.$choice]];
        }
        return ['Урок '.$number.'/5. '.$lesson['title']."\n\n".$lesson['body']."\n\n".$lesson['question'], ['inline_keyboard' => $rows]];
    }

    /** @return array<string, mixed> */
    private function menu(): array
    {
        return ['inline_keyboard' => [[['text' => 'Продолжить', 'callback_data' => 'course:v1:continue']]]];
    }

    public function remind(): void
    {
        $ids = DB::table('demo_users')->where('reminders', true)->where('completed', '<', 5)
            ->where('reminder_due', '<=', now()->getTimestamp())->orderBy('chat_id')->limit(100)->pluck('chat_id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $user = DB::table('demo_users')->where('chat_id', $id)->lockForUpdate()->first();
                if (!$user || !(bool) $user->reminders || (int) $user->completed >= 5
                    || $user->reminder_due === null || (int) $user->reminder_due > now()->getTimestamp()) {
                    return;
                }
                $text = (int) $user->active_lesson > 0
                    ? 'Вы остановились на уроке '.(int) $user->active_lesson.'. Продолжите, когда будет удобно. /stop отключит напоминания.'
                    : 'Следующий урок уже доступен. Нажмите «Продолжить». /stop отключит напоминания.';
                Outbox::add(
                    (int) $user->chat_id,
                    'reminder:'.$user->chat_id.':'.$user->revision,
                    ['text' => $text, 'reply_markup' => $this->menu()],
                    'reminder',
                    (int) $user->revision
                );
                DB::table('demo_users')->where('chat_id', $id)->update(['reminder_due' => null]);
            }, 3);
        }
    }

    public function canSend(\stdClass $row): bool
    {
        if ($row->kind !== 'reminder') {
            return true;
        }
        return DB::table('demo_users')->where('chat_id', $row->chat_id)->where('reminders', true)
            ->where('completed', '<', 5)->where('revision', $row->revision)->exists();
    }
}
