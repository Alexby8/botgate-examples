<?php
declare(strict_types=1);

require_once __DIR__.'/shop.php';

sendQueue(outbox(__DIR__.'/shop.sqlite'));
