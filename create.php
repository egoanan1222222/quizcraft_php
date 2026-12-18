<?php
require_once 'config.php';
require_login();
$u = current_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $type = ($_POST['form_type'] ?? 'test') === 'survey' ? 'survey' : 'test';
    $dur = (int)($_POST['duration_minutes'] ?? 0);
    $req = !empty($_POST['require_auth']) ? 1 : 0;
    if ($title === '') {
        flash('Введите название.', 'danger');
    } else {
        $slug = make_slug($title);
        $st = $pdo->prepare('INSERT INTO polls (user_id,title,description,form_type,duration_minutes,require_auth,slug) VALUES (?,?,?,?,?,?,?)');
        $st->execute([$u['id'], $title, $desc, $type, $dur ?: null, $req, $slug]);
        redirect('edit.php?id=' . $pdo->lastInsertId());
    }
}
require 'header.php';
?>
<div class="row g-4 fade-up">
    <div class="col-lg-7">
        <div class="glass-card p-4 p-md-5">
            <span class="badge text-bg-primary rounded-pill mb-2">Шаг 1 из 2</span>
            <h3 class="fw-bold mb-2">Создание теста или опроса</h3>
            <p class="text-muted mb-4">Укажите название, тип формы и при необходимости длительность теста.</p>
            <form method="post">
                <?= csrf_field() ?>
                <div class="mb-3"><label class="form-label fw-semibold">Название <span class="text-danger">*</span></label><input name="title" class="form-control" placeholder="Например: Тест по основам Python" required></div>
                <div class="mb-3"><label class="form-label fw-semibold">Описание</label><textarea name="description" class="form-control" rows="3" placeholder="Краткое описание для участников"></textarea></div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Тип формы</label>
                        <select name="form_type" class="form-select">
                            <option value="test">Тест</option>
                            <option value="survey">Опрос</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Длительность теста (мин.)</label>
                        <input type="number" name="duration_minutes" min="0" class="form-control" placeholder="0 — без таймера">
                        <div class="form-text">Для опроса таймер не используется.</div>
                    </div>
                </div>
                <div class="form-check mb-4">
                    <input type="checkbox" name="require_auth" class="form-check-input" id="ra">
                    <label class="form-check-label" for="ra">Только для зарегистрированных пользователей</label>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-brand px-4 py-2">Создать и перейти к вопросам <i class="bi bi-arrow-right ms-1"></i></button>
                    <a href="my.php" class="btn btn-outline-secondary">Отмена</a>
                </div>
            </form>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="glass-card p-4 h-100">
            <h5 class="fw-bold mb-3"><i class="bi bi-info-circle text-primary me-1"></i> Подсказка</h5>
            <ul class="text-muted small mb-0 ps-3">
                <li class="mb-2"><strong>Тест</strong> — вопросы с баллами: один вариант, порядок действий, сопоставление пар.</li>
                <li class="mb-2"><strong>Опрос</strong> — сбор мнений, голоса по вариантам.</li>
                <li class="mb-2">Максимальный балл задаётся у каждого вопроса.</li>
                <li>После первого ответа форма закрепляется, для правок создаётся копия.</li>
            </ul>
        </div>
    </div>
</div>
<?php require 'footer.php'; ?>