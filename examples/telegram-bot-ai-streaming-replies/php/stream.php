<?php

declare(strict_types=1);
// Только текстовый Chat Completions SSE: инструменты и reasoning не выводятся.
final class TextStream
{
    private string $buffer = '';
    public string $text = '';
    public ?string $reason = null;
    public bool $done = false;
    public bool $limit = false;
    public bool $failed = false;

    public function feed(string $chunk): void
    {
        $this->buffer .= $chunk;
        if (strlen($this->buffer) > 262144) {
            throw new RuntimeException('SSE frame too large');
        }
        // Разделитель может пересечь границу TCP-чанка, как и многобайтный символ.
        while (preg_match('/\r?\n\r?\n/', $this->buffer, $match, PREG_OFFSET_CAPTURE)) {
            $offset = $match[0][1];
            $frame = substr($this->buffer, 0, $offset);
            $this->buffer = substr($this->buffer, $offset + strlen($match[0][0]));
            $data = [];
            foreach (explode("\n", str_replace("\r\n", "\n", $frame)) as $line) {
                if (str_starts_with($line, 'data:')) {
                    $value = substr($line, 5);
                    $data[] = str_starts_with($value, ' ') ? substr($value, 1) : $value;
                }
            }
            if ($data === []) {
                continue;
            }
            $raw = implode("\n", $data);
            if ($raw === '[DONE]') {
                $this->done = true;
                continue;
            }
            $event = objectValue(json_decode($raw, true, 512, JSON_THROW_ON_ERROR));
            if (isset($event['error'])) {
                $this->failed = true;
                continue;
            }
            $choices = $event['choices'] ?? [];
            if (!is_array($choices) || $choices === []) {
                continue;
            }
            $choice = objectValue($choices[0] ?? null);
            $delta = objectValue($choice['delta'] ?? []);
            if (is_string($delta['content'] ?? null)) {
                $combined = $this->text.$delta['content'];
                // 1800 Unicode-символов занимают максимум 3600 UTF-16 units.
                $this->limit = $this->limit || mb_strlen($combined) > 1800;
                $this->text = mb_substr($combined, 0, 1800);
            }
            if (is_string($choice['finish_reason'] ?? null)) {
                $this->reason = $choice['finish_reason'];
            }
        }
    }
}
