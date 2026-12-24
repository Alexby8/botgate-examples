<?php
declare(strict_types=1);

function registerCandidate(PDO $db, int $updateId, int $owner, int $bot): string
{
    $db->beginTransaction();
    try {
        $add = $db->prepare('INSERT INTO events VALUES (?) ON CONFLICT DO NOTHING');
        $add->execute([$updateId]);
        if ($add->rowCount() === 0) {
            $db->commit();
            return 'duplicate';
        }
        $write = $db->prepare("INSERT INTO bots(bot, owner, state) VALUES (?, ?, 'candidate')
            ON CONFLICT(bot) DO UPDATE SET state='review'
            WHERE bots.state <> 'disabled'");
        $write->execute([$bot, $owner]);
        $read = $db->prepare('SELECT state FROM bots WHERE bot=?');
        $read->execute([$bot]);
        $state = $read->fetchColumn();
        $db->commit();
        return (string) $state;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** @phpstan-impure */
function claimBot(PDO $db, int $account, int $owner, int $bot): bool
{
    $claim = $db->prepare("UPDATE bots SET account=?, state='configuring'
        WHERE bot=? AND owner=? AND state='candidate'
        AND EXISTS (SELECT 1 FROM accounts WHERE id=? AND admin=?)
        AND NOT EXISTS (SELECT 1 FROM bots WHERE account=? AND state <> 'disabled')");
    $claim->execute([$account, $bot, $owner, $account, $owner, $account]);
    return $claim->rowCount() === 1;
}

/** @param callable(string,string,array<string,mixed>):mixed $api */
function configureBot(
    string $managerToken,
    int $botId,
    callable $api
): string {
    $token = $api($managerToken, 'getManagedBotToken', ['user_id' => $botId]);
    if (!is_string($token) || $token === '') {
        throw new RuntimeException('Нет токена бота');
    }
    $me = $api($token, 'getMe', []);
    if (!is_array($me) || ($me['id'] ?? null) !== $botId) {
        throw new RuntimeException('Проверьте привязку бота');
    }
    $ok = $api($token, 'setMyCommands', ['commands' => [
        ['command' => 'start', 'description' => 'Начать'],
        ['command' => 'hours', 'description' => 'Часы работы'],
    ]]);
    if ($ok !== true) {
        throw new RuntimeException('Команды не сохранены');
    }
    return $token;
}

/** @param callable(string,string,array<string,mixed>):mixed $api */
function activate(PDO $db, int $bot, string $manager, string $origin, string $secret, callable $api): void
{
    if (!preg_match('~^https://[a-z0-9.-]+$~iD', $origin)
        || !preg_match('/^[a-zA-Z0-9_-]{32,256}$/D', $secret)) {
        throw new RuntimeException('Проверьте домен и секрет');
    }
    $check = $db->prepare("SELECT 1 FROM bots b JOIN accounts a ON a.id=b.account
        WHERE b.bot=? AND b.state='configuring' AND a.admin=b.owner AND a.hours<>''");
    $check->execute([$bot]);
    if (!$check->fetchColumn()) {
        throw new RuntimeException('Нет подтверждённого подключения');
    }
    $check->closeCursor();
    $token = configureBot($manager, $bot, $api);
    $url = $origin.'/hook.php?bot='.$bot;
    if ($api($token, 'setWebhook', [
        'url' => $url, 'secret_token' => $secret, 'allowed_updates' => ['message'],
    ]) !== true) {
        throw new RuntimeException('Проверьте регистрацию webhook');
    }
    $finish = $db->prepare("UPDATE bots SET state='configured'
        WHERE bot=? AND state='configuring'");
    $finish->execute([$bot]);
    if ($finish->rowCount() !== 1) {
        throw new RuntimeException('Состояние изменилось. Сверьте webhook');
    }
}

/** @return array{method:string,chat_id:int,text:string}|null */
function hoursReply(PDO $db, int $bot, int $chat): ?array
{
    $query = $db->prepare("SELECT a.hours FROM bots b JOIN accounts a ON a.id=b.account
        WHERE b.bot=? AND b.state='configured' AND a.admin=b.owner");
    $query->execute([$bot]);
    $hours = $query->fetchColumn();
    if (!is_string($hours) || $hours === '') {
        return null;
    }
    return ['method' => 'sendMessage', 'chat_id' => $chat, 'text' => $hours];
}
