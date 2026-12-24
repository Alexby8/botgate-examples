<?php
declare(strict_types=1);

require_once __DIR__.'/shop.php';

/**
 * @param array<string,int|string> $query
 * @return list<mixed>
 */
function wbPage(string $kind, array $query): array
{
    sleep(1);
    $url = 'https://feedbacks-api.wildberries.ru/api/v1/'.$kind.'?'.http_build_query($query);
    $curl = curl_init($url);
    $retry = 0;
    curl_setopt_array($curl, [
        CURLOPT_HTTPHEADER => ['Authorization: '.setting('WB_TOKEN')],
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 20, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADERFUNCTION => static function (CurlHandle $curl, string $header) use (&$retry): int {
            if (preg_match('/^X-Ratelimit-Retry:\s*(\d+)/i', $header, $match)) {
                $retry = (int) $match[1];
            }
            return strlen($header);
        },
    ]);
    $raw = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($status === 429) {
        throw new RuntimeException('WB 429', max(300, $retry));
    }
    if (!is_string($raw) || $status !== 200) {
        throw new RuntimeException("WB HTTP $status");
    }
    $body = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($body) || ($body['error'] ?? null) !== false || !is_array($body['data'] ?? null)) {
        throw new RuntimeException('Check WB response');
    }
    $items = $body['data'][$kind] ?? null;
    if (!is_array($items) || !array_is_list($items)) {
        throw new RuntimeException('Missing list');
    }
    return $items;
}
