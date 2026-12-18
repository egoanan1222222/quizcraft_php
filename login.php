<?php
require_once 'config.php';
$next = $_GET['next'] ?? $_POST['next'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $st = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([$username]);
    $user = $st->fetch();
    if (!$user) {
        flash('Пользователя с таким именем не существует. Пожалуйста, зарегистрируйтесь.', 'danger');
    } elseif (!password_verify($password, $user['password_hash'])) {
        flash('Неверный пароль. Попробуйте снова.', 'danger');
    } else {
        $_SESSION['user_id'] = $user['id'];
        redirect($next ?: 'catalog.php');
    }
}
require 'header.php';
?>
<div class="row justify-content-center mt-4 fade-up"><div class="col-md-5">
<div class="glass-card p-4 p-md-5">
    <h3 class="fw-bold mb-3 text-center">Вход в систему</h3>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= h($next) ?>">
        <div class="mb-3"><label class="form-label fw-semibold">Имя пользователя</label><input name="username" class="form-control form-control-lg bg-light" required></div>
        <div class="mb-4 position-relative">
            <label class="form-label fw-semibold">Пароль</label>
            <input type="password" name="password" id="login_password" class="form-control form-control-lg bg-light pe-5" required>
            <i class="bi bi-eye-slash position-absolute text-muted" id="toggleLoginPassword" style="top:42px;right:15px;cursor:pointer;font-size:1.2rem;"></i>
        </div>
        <button class="btn btn-brand w-100 py-2 fs-5">Войти</button>
    </form>
    <p class="mt-3 text-center small">Нет аккаунта? <a href="register.php<?= $next ? '?next=' . urlencode($next) : '' ?>">Создать бесплатно</a></p>
</div>
</div></div>
<script>
document.getElementById('toggleLoginPassword').addEventListener('click', function () {
    const i = document.getElementById('login_password');
    if (i.type === 'password') { i.type = 'text'; this.classList.replace('bi-eye-slash','bi-eye'); }
    else { i.type = 'password'; this.classList.replace('bi-eye','bi-eye-slash'); }
});
</script>
<?php require 'footer.php'; ?>