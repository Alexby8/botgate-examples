<?php
declare(strict_types=1);

function receiptFields(string $text): array
{
    $pattern = '/^\h*(?:ИТОГО?|К\h+ОПЛАТЕ)\h*[:=]?\h*'
        . '(\d{1,3}(?:\h\d{3})+|\d{1,8})[.,](\d{2})'
        . '\h*(?:₽|руб\.?)?\h*$/imu';
    preg_match_all($pattern, str_replace("\r", '', $text), $matches, PREG_SET_ORDER);
    $amounts = [];
    foreach ($matches as $row) {
        $rubles = preg_replace('/\h/u', '', $row[1]);
        if (strlen($rubles) > 8) {
            continue;
        }
        $amount = (int) $rubles * 100 + (int) $row[2];
        if ($amount > 0) {
            $amounts[$amount] = true;
        }
    }
    preg_match_all('/\b(\d{2})\.(\d{2})\.(\d{4})\b/u', $text, $dates, PREG_SET_ORDER);
    $days = [];
    foreach ($dates as [, $day, $month, $year]) {
        if (checkdate((int) $month, (int) $day, (int) $year)) {
            $days["$year-$month-$day"] = true;
        }
    }
    return [
        'kopecks' => count($amounts) === 1 ? array_key_first($amounts) : null,
        'day' => count($days) === 1 ? array_key_first($days) : null,
    ];
}
