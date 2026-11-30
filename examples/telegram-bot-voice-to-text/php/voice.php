<?php

declare(strict_types=1);

function downloadVoice(string $fileId): string
{
    $response = telegramFile($fileId);
    $parts = explode('/', $response);
    foreach ($parts as $part) {
        if (!preg_match('/^[a-zA-Z0-9_.-]+$/D',$part) || in_array($part,['.','..'],true)) {
            throw new RuntimeException('Unexpected Telegram file_path');
        }
    }
    $url = 'https://api.telegram.org/file/bot'.checkedBotToken().'/'.implode('/',array_map('rawurlencode',$parts));
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('Cannot initialize download');
    }
    $data = '';
    curl_setopt_array($curl, [CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>12,
        CURLOPT_WRITEFUNCTION=>static function (CurlHandle $_, string $part) use (&$data): int {
            if (strlen($data) + strlen($part) > MAX_VOICE_BYTES) {
                return 0;
            }
            $data .= $part;
            return strlen($part);
        },
    ]);
    if (curl_exec($curl) === false || curl_getinfo($curl,CURLINFO_RESPONSE_CODE) !== 200
        || !str_starts_with($data,'OggS') || !str_contains(substr($data,0,256),'OpusHead')) {
        throw new RuntimeException('Expected a complete Ogg Opus file within the limit');
    }
    return $data;
}

function telegramFile(string $fileId): string
{
    $token = checkedBotToken();
    $c = curl_init('https://api.telegram.org/bot'.$token.'/getFile');
    if ($c === false) {
        throw new RuntimeException('Cannot initialize getFile');
    }
    curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>8,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_POSTFIELDS=>json_encode(['file_id'=>$fileId],JSON_THROW_ON_ERROR)]);
    $raw = curl_exec($c);
    $body = objectOrEmpty(is_string($raw) ? json_decode($raw,true,32,JSON_THROW_ON_ERROR) : null);
    $path = objectOrEmpty($body['result'] ?? null)['file_path'] ?? null;
    if (curl_getinfo($c,CURLINFO_RESPONSE_CODE) !== 200 || ($body['ok'] ?? null) !== true || !is_string($path)) {
        throw new RuntimeException('No downloadable path from Telegram');
    }
    return $path;
}

function checkedBotToken(): string
{
    $token = setting('BOT_TOKEN');
    if (!preg_match('/^[0-9]+:[a-zA-Z0-9_-]+$/D',$token)) {
        throw new RuntimeException('Check BOT_TOKEN');
    }
    return $token;
}

function transcribeVoice(string $fileId): string
{
    $raw = downloadVoice($fileId);
    $key = setting('SPEECHKIT_API_KEY');
    if (!preg_match('/^[A-Za-z0-9._-]+$/D',$key)) {
        throw new RuntimeException('Check SPEECHKIT_API_KEY');
    }
    $curl = curl_init('https://stt.api.cloud.yandex.net/speech/v1/stt:recognize?lang=ru-RU&format=oggopus');
    if ($curl === false) {
        throw new RuntimeException('Cannot initialize SpeechKit');
    }
    curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>20,
        CURLOPT_POSTFIELDS=>$raw,CURLOPT_HTTPHEADER=>['Authorization: Api-Key '.$key,'Content-Type: application/octet-stream']]);
    $response = curl_exec($curl);
    if (curl_getinfo($curl,CURLINFO_RESPONSE_CODE) !== 200 || !is_string($response)) {
        throw new RuntimeException('SpeechKit did not return recognition');
    }
    $text = objectOrEmpty(json_decode($response,true,32,JSON_THROW_ON_ERROR))['result'] ?? null;
    if (!is_string($text)) {
        throw new RuntimeException('Invalid SpeechKit reply');
    }
    return $text;
}
