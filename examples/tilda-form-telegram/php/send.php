<?php
declare(strict_types=1);

require_once __DIR__.'/outbox.php';

sendQueue(outbox(__DIR__.'/leads.sqlite'));
