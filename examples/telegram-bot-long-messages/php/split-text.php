<?php
declare(strict_types=1);

function utf16Length(string $text): int
{
    return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
}

/** @return list<string> */
function splitTelegramText(string $text, int $limit = 3000): array
{
    if ($limit < 1 || $limit > 3000 || !mb_check_encoding($text, 'UTF-8')) {
        throw new InvalidArgumentException('Проверьте UTF-8 и limit от 1 до 3000');
    }
    if (!preg_match('/\S/u', $text)) {
        throw new InvalidArgumentException('Пустой текст');
    }
    if (utf16Length($text) <= $limit) {
        return [$text];
    }
    if (preg_match_all('/\X/u', $text, $matches) === false) {
        throw new RuntimeException('Не удалось разобрать Unicode');
    }
    $clusters = $matches[0];
    $offset = [0];
    $paragraphEnd = [0];
    $previousBreak = false;
    foreach ($clusters as $i => $cluster) {
        $size = utf16Length($cluster);
        if ($size > $limit) {
            throw new LengthException('Один составной символ превышает лимит');
        }
        $offset[] = $offset[$i] + $size;
        $lineBreak = preg_match('/^\R$/uD', $cluster) === 1;
        $paragraphEnd[] = $previousBreak && $lineBreak ? $i + 1 : $paragraphEnd[$i];
        $previousBreak = $lineBreak;
    }

    // Строим границы с конца. next[i] существует, если весь остаток с i
    // можно отправить непустыми частями, сохранив даже крайние пробелы.
    $end = count($clusters);
    $next = [$end => $end];
    $furthest = $end;
    $firstText = $end;
    for ($i = $end - 1; $i >= 0; --$i) {
        if (preg_match('/\S/u', $clusters[$i])) {
            $firstText = $i;
        }
        while ($furthest > $i && ($offset[$furthest] - $offset[$i] > $limit || !isset($next[$furthest]))) {
            --$furthest;
        }
        if ($furthest <= $firstText) {
            continue;
        }
        $paragraph = $paragraphEnd[$furthest];
        $next[$i] = $furthest < $end && $paragraph > $firstText && isset($next[$paragraph])
            ? $paragraph : $furthest;
    }
    if (!isset($next[0])) {
        throw new LengthException('Разделители не помещаются рядом с текстом при заданном лимите');
    }
    $parts = [];
    for ($i = 0; $i < $end; $i = $next[$i]) {
        $parts[] = implode('', array_slice($clusters, $i, $next[$i] - $i));
    }
    return $parts;
}
