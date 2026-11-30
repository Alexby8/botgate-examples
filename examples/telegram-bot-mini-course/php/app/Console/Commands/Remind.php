<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\GuideBot\Dialogue;
use Illuminate\Console\Command;

final class Remind extends Command
{
    protected $signature = 'course:remind';
    protected $description = 'Queue due course reminders';
    public function handle(Dialogue $dialogue): int
    {
        $dialogue->remind();
        return self::SUCCESS;
    }
}
