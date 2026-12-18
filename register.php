<?php
require_once 'config.php';
$next = $_GET['next'] ?? $_POST['next'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $pass1 = $_POST['password1'] ?? '';
    $pass2 = $_POST['password2'] ?? '';
    if ($username === '' || strlen($username) > 150) {
        flash('Введите корректное имя пользователя.', 'danger');
    } elseif ($pass1 !== $pass2 || strlen($pass1) < 6) {
        flash('Пароли не совпадают или слишком короткий пароль (минимум 6 символов).', 'danger');
    } else {
        $st = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?)');
        $st->execute([$username]);
        if ($st->fetch()) {
            flash('Пользователь с таким именем уже существует. Выберите другое имя.', 'danger');
        } else {
            $hash = password_hash($pass1, PASSWORD_DEFAULT);
            $st = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
            $st->execute([$username, $hash]);
            $_SESSION['user_id'] = $pdo->lastInsertId();
            redirect($next ?: 'catalog.php');
        }
    }
}
require 'header.php';
?>
<div class="row justify-content-center mt-4 fade-up"><div class="col-md-5">
<div class="glass-card p-4 p-md-5">
    <h3 class="fw-bold mb-3 text-center">Создать аккаунт</h3>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= h($next) ?>">
        <div class="mb-3"><label class="form-label fw-semibold">Имя пользователя</label><input name="username" class="form-control" required></div>
        <div class="mb-3"><label class="form-label fw-semibold">Пароль</label><input type="password" name="password1" class="form-control" required></div>
        <div class="mb-3"><label class="form-label fw-semibold">Подтверждение пароля</label><input type="password" name="password2" class="form-control" required></div>
        <button class="btn btn-brand w-100 py-2">Зарегистрироваться</button>
    </form>
    <p class="mt-3 text-center small">Уже есть аккаунт? <a href="login.php<?= $next ? '?next=' . urlencode($next) : '' ?>">Войти</a></p>
</div>
</div></div>
<?php require 'footer.php'; ?>