<?php
declare(strict_types=1);

require_once __DIR__.'/outbox.php';

/** @param array<mixed> $fields */
function field(array $fields, string $name): string
{
    $value = $fields[$name] ?? '';
    return is_string($value) ? trim(str_replace(["\r", "\n"], ' ', $value)) : '';
}

/**
 * @param array<mixed> $fields
 * @return array<string,string>
 */
function campaign(array $fields): array
{
    $tags = [];
    foreach (explode(';', field($fields, 'COOKIES')) as $cookie) {
        if (str_starts_with(trim($cookie), 'TILDAUTM=')) {
            $value = rawurldecode(substr(trim($cookie), 9));
            foreach (explode('|||', $value) as $pair) {
                [$key, $tag] = array_pad(explode('=', $pair, 2), 2, '');
                $tags[$key] = $tag;
            }
        }
    }
    $result = [];
    foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $name) {
        $value = field($fields, $name);
        if ($value === '') {
            $value = field($tags, $name);
        }
        if ($value !== '') {
            $result[$name] = mb_substr($value, 0, 100);
        }
    }
    return $result;
}

function authorizedForm(string $expected, string $actual): bool
{
    return $expected !== '' && hash_equals($expected, $actual);
}

/**
 * @param array<mixed> $fields
 * @param array<string,string> $routes
 */
function acceptLead(PDO $db, array $fields, string $site, array $routes, string $fallback): bool
{
    $id = field($fields, 'tranid');
    $form = field($fields, 'formid');
    $phone = field($fields, 'Phone');
    $email = field($fields, 'Email');
    if ($id === '' || ($phone === '' && $email === '') || strlen($id) > 120 || strlen($form) > 120) {
        throw new InvalidArgumentException('Check tranid, formid and contact fields');
    }
    $chat = $routes[$form] ?? $fallback;
    $lines = ["Заявка $id · $form"];
    foreach (['Имя' => field($fields, 'Name'), 'Телефон' => $phone, 'Почта' => $email] as $key => $value) {
        if ($value !== '') {
            $lines[] = $key.' · '.mb_substr($value, 0, 180);
        }
    }
    foreach (campaign($fields) as $key => $value) {
        $lines[] = "$key · $value";
    }
    return enqueue($db, $site.'/'.$id, $chat, implode("\n", $lines));
}
