<?php
declare(strict_types=1);

require_once __DIR__.'/tracker.php';

/** @return array<int,array<string,array<string,string>>> */
function employees(): array
{
    $owner = configValue('EMPLOYEE_ID');
    $second = getenv('SECOND_EMPLOYEE_ID') ?: '';
    $teams = [
        'IT' => ['Анна' => configValue('ANNA_ID'), 'Иван' => configValue('IVAN_ID')],
        'OFFICE' => ['Иван' => configValue('IVAN_ID')],
    ];
    foreach ([$owner, $second] as $id) {
        if ($id !== '' && ((int) $id < 1 || (string) (int) $id !== $id)) {
            throw new RuntimeException('Invalid employee ID');
        }
    }
    $users = [(int) $owner => $teams];
    if ($second !== '') {
        if ($second === $owner) {
            throw new RuntimeException('Use different employee IDs');
        }
        $users[(int) $second] = ['OFFICE' => $teams['OFFICE']];
    }
    return $users;
}
