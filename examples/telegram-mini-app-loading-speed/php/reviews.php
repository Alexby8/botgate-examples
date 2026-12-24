<?php
declare(strict_types=1);

usleep(900_000);
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['rating' => '4,8'], JSON_THROW_ON_ERROR);
