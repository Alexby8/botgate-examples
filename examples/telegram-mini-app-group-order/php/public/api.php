<?php
declare(strict_types=1);

require dirname(__DIR__).'/lunch.php';
require dirname(__DIR__, 3).'/telegram-mini-app-cart-checkout/php/auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_LUNCH'] ?? '') !== '1') {
        throw new DomainException('Откройте форму заказа');
    }
    $data = json_decode(file_get_contents('php://input', length: 32769), true, flags: JSON_THROW_ON_ERROR);
    $action = $data['action'] ?? '';
    $local = defined('LOCAL_LUNCH_DEMO');
    if ($local) {
        session_start();
        if ($action === 'login' && in_array($data['role'] ?? '', ['anna','boris'], true)) {
            $_SESSION['role'] = $data['role'];
        }
        $role = $_SESSION['role'] ?? '';
        if ($role === '') {
            echo json_encode(['login' => true]);
            exit;
        }
        $me = $role === 'anna' ? 101 : 102;
        $name = $role === 'anna' ? 'Анна' : 'Борис';
        $start = $data['invite'] ?? '';
    } else {
        $raw = $_SERVER['HTTP_X_TELEGRAM_INIT_DATA'] ?? '';
        $token = getenv('BOT_TOKEN') ?: throw new RuntimeException('Настройте BOT_TOKEN');
        $me = miniUser($raw, $token, time());
        parse_str($raw, $fields);
        $person = json_decode($fields['user'], true, flags: JSON_THROW_ON_ERROR);
        $name = $person['first_name'] ?? (string) $me;
        $start = $fields['start_param'] ?? '';
    }
    $file = dirname(__DIR__).'/lunch.sqlite';
    if (!is_file($file)) {
        throw new RuntimeException('Выполните php init.php');
    }
    $db = new PDO('sqlite:'.$file);
    $db->exec('PRAGMA busy_timeout=3000');
    sql($db, 'INSERT INTO profiles VALUES (?,?) ON CONFLICT(person) DO UPDATE SET name=excluded.name
        WHERE name<>excluded.name', [$me, $name]);
    $id = $data['id'] ?? 0;
    $extra = [];
    if ($action === 'create') {
        $created = createLunch($db, $me);
        $id = $created['id'];
        $extra['invite'] = $local ? '?invite='.$created['invite']
            : 'https://t.me/'.getenv('BOT_USERNAME').'?startapp='.$created['invite'];
    } elseif ($action === 'join') {
        $id = joinLunch($db, $me, $start);
    } elseif ($action === 'quantity') {
        setQuantity($db, $id, $me, $data['dish'], $data['qty'], $data['version']);
    } elseif ($action === 'freeze') {
        freezeLunch($db, $id, $me, $data['version']);
    }
    $result = ['name'=>$name, 'view'=>$id ? lunchView($db, $id, $me) : null] + $extra;
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (DomainException $e) {
    http_response_code(409);
    echo json_encode(['error'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException|TypeError|JsonException $e) {
    http_response_code(400);
    echo json_encode(['error'=>'Проверьте запрос и откройте приложение заново.']);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['error'=>'Не удалось прочитать заказ. Проверьте настройку базы.']);
}
