<?php
session_start();
date_default_timezone_set('Europe/Moscow');
ini_set('display_errors', '0');
error_reporting(E_ALL);

// ==== НАСТРОЙКИ БАЗЫ ДАННЫХ INFINITYFREE ====
$DB_HOST = 'ххх'; // замените на ваш MySQL Host
$DB_NAME = 'ххх';   // замените на имя БД
$DB_USER = 'ххх';             // замените на логин БД
$DB_PASS = 'ххх';              // замените на пароль БД

try {
    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('Ошибка подключения к БД: ' . $e->getMessage());
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect($url) { header("Location: $url"); exit; }

function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function verify_csrf() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_POST['csrf']) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            die('CSRF verification failed');
        }
    }
}

function current_user() {
    if (empty($_SESSION['user_id'])) return null;
    global $pdo;
    static $user = false;
    if ($user === false) {
        $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([$_SESSION['user_id']]);
        $user = $st->fetch() ?: null;
    }
    return $user;
}
function require_login() {
    if (!current_user()) {
        $next = urlencode($_SERVER['REQUEST_URI']);
        redirect("login.php?next=$next");
    }
}

function flash($msg, $type = 'success') { $_SESSION['flash'][] = ['msg' => $msg, 'type' => $type]; }
function get_flashes() { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

function poll_locked($pdo, $poll_id) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM responses WHERE poll_id=? AND submitted_at IS NOT NULL');
    $st->execute([$poll_id]);
    return (int)$st->fetchColumn() > 0;
}

function translit($str) {
    $map = [
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'yo','ж'=>'zh',
        'з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o',
        'п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'ts',
        'ч'=>'ch','ш'=>'sh','щ'=>'shch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
        'А'=>'A','Б'=>'B','В'=>'V','Г'=>'G','Д'=>'D','Е'=>'E','Ё'=>'Yo','Ж'=>'Zh',
        'З'=>'Z','И'=>'I','Й'=>'Y','К'=>'K','Л'=>'L','М'=>'M','Н'=>'N','О'=>'O',
        'П'=>'P','Р'=>'R','С'=>'S','Т'=>'T','У'=>'U','Ф'=>'F','Х'=>'H','Ц'=>'Ts',
        'Ч'=>'Ch','Ш'=>'Sh','Щ'=>'Shch','Ъ'=>'','Ы'=>'Y','Ь'=>'','Э'=>'E','Ю'=>'Yu','Я'=>'Ya',
    ];
    return strtr($str, $map);
}

function make_slug($title) {
    $base = preg_replace('/[^a-z0-9]+/i', '-', translit($title));
    $base = trim(strtolower($base), '-');
    if ($base === '') $base = 'poll';
    return $base . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
}