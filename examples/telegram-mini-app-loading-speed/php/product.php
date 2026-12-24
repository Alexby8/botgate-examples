<?php
declare(strict_types=1);

header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['name' => 'Чай с жасмином', 'price' => 390], JSON_THROW_ON_ERROR);
