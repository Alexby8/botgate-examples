<?php

declare(strict_types=1);

namespace App\GuideBots;

use Illuminate\Support\Facades\DB;

final readonly class BotRecord
{
    public function __construct(public int $id, public string $label, public string $key, public string $ciphertext, public ?string $webhookHash, public bool $enabled)
    {
    }
    public static function find(int $id): self
    {
        $row = DB::table('tenant_bots')->where('id', $id)->first();
        if ($row === null) {
            throw new \RuntimeException('Bot missing');
        }
        return new self(
            (int)$row->id,
            (string)$row->label,
            (string)$row->public_key,
            (string)$row->token_ciphertext,
            $row->webhook_hash === null ? null : (string)$row->webhook_hash,
            (bool)$row->enabled
        );
    }
    public function queue(string $direction): string
    {
        if (!in_array($direction, ['in','out'], true)) {
            throw new \InvalidArgumentException('Queue direction');
        }
        return 'bot-'.$direction.'-'.$this->id;
    }
    public static function idValue(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw new \InvalidArgumentException('Invalid ID');
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new \InvalidArgumentException('Invalid ID');
        }
        return $id;
    }
}
