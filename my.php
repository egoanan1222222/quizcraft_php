<?php
require_once 'config.php';
require_login();
$u = current_user();
$filter = $_GET['filter'] ?? 'all';

$sql = "SELECT p.*,
    (SELECT COUNT(*) FROM questions q WHERE q.poll_id=p.id) AS q_cnt,
    (SELECT COUNT(*) FROM responses r WHERE r.poll_id=p.id AND r.submitted_at IS NOT NULL) AS r_cnt
    FROM polls p WHERE p.user_id = ?";
$params = [$u['id']];
if ($filter === 'draft') $sql .= " AND p.status='draft'";
elseif ($filter === 'published') $sql .= " AND p.status='published'";
elseif ($filter === 'closed') $sql .= " AND p.status='closed'";
$sql .= " ORDER BY p.created_at DESC";
$st = $pdo->prepare($sql);
$st->execute($params);
$polls = $st->fetchAll();

// Подсчёт всех активных ссылок
$ac = $pdo->prepare("SELECT COUNT(*) FROM polls WHERE user_id=? AND status='published'");
$ac->execute([$u['id']]);
$active_count = (int)$ac->fetchColumn();

require 'header.php';
?>
<div class="glass-card p-4 mb-4 fade-up">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h3 class="fw-bold mb-1">Личный кабинет автора</h3>
            <p class="text-muted mb-0">Создавайте тесты, публикуйте ссылки и следите за успеваемостью.</p>
        </div>
        <a href="create.php" class="btn btn-brand px-4 py-2"><i class="bi bi-plus-circle me-1"></i> Создать тест</a>
    </div>
    <div class="row g-3 mt-3">
        <div class="col-6 col-md-4"><div class="p-3 rounded-4 bg-light border"><div class="small text-muted">Всего тестов</div><div class="fs-3 fw-bold text-primary"><?= count($polls) ?></div></div></div>
        <div class="col-6 col-md-4"><div class="p-3 rounded-4 bg-light border"><div class="small text-muted">Активных ссылок</div><div class="fs-3 fw-bold text-success"><?= $active_count ?></div></div></div>
        <div class="col-12 col-md-4"><div class="p-3 rounded-4 bg-light border"><div class="small text-muted">Статус платформы</div><div class="fw-semibold text-dark mt-1"><i class="bi bi-shield-check text-success me-1"></i> Серверные проверки активны</div></div></div>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="?filter=all" class="btn btn-sm <?= $filter==='all'?'btn-soft':'btn-outline-secondary' ?>">Все</a>
    <a href="?filter=draft" class="btn btn-sm <?= $filter==='draft'?'btn-soft':'btn-outline-secondary' ?>">Черновики</a>
    <a href="?filter=published" class="btn btn-sm <?= $filter==='published'?'btn-soft':'btn-outline-secondary' ?>">Опубликованные</a>
    <a href="?filter=closed" class="btn btn-sm <?= $filter==='closed'?'btn-soft':'btn-outline-secondary' ?>">Закрытые</a>
</div>

<?php if (!$polls): ?>
<div class="glass-card text-center p-5 fade-up">
    <div class="display-4 text-primary mb-3"><i class="bi bi-journal-plus"></i></div>
    <h5 class="fw-bold">У вас пока нет тестов</h5>
    <p class="text-muted mb-4">Создайте первый тест: добавьте вопросы, отметьте верные ответы и получите ссылку.</p>
    <a href="create.php" class="btn btn-brand px-4 py-2">Создать первый тест</a>
</div>
<?php else: ?>
<div class="row g-3">
<?php foreach ($polls as $p): ?>
<div class="col-12 fade-up">
    <div class="glass-card glass-card-hover p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <h5 class="fw-bold mb-1"><a href="edit.php?id=<?= $p['id'] ?>" class="text-decoration-none text-dark"><?= h($p['title']) ?></a></h5>
                <?php if ($p['description']): ?><p class="text-muted small mb-2"><?= h($p['description']) ?></p><?php endif; ?>
                <div class="d-flex flex-wrap gap-3 small text-muted">
                    <span><i class="bi bi-list-check me-1"></i> Вопросов: <strong><?= $p['q_cnt'] ?></strong></span>
                    <span><i class="bi bi-people me-1"></i> Прошли: <strong><?= $p['r_cnt'] ?></strong></span>
                    <span><i class="bi bi-calendar3 me-1"></i> <?= h($p['created_at']) ?></span>
                </div>
            </div>
            <span class="badge rounded-pill px-3 py-2 <?= $p['status']==='published'?'text-bg-success':($p['status']==='closed'?'text-bg-secondary':'text-bg-warning') ?>"><?= $p['status'] ?></span>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
            <a href="edit.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-soft"><i class="bi bi-pencil-square me-1"></i> Редактировать</a>
            <a href="results.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart me-1"></i> Результаты</a>
            <?php if ($p['status'] === 'published'): ?>
                <a href="take.php?slug=<?= urlencode($p['slug']) ?>" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-box-arrow-up-right me-1"></i> Открыть ссылку</a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php require 'footer.php'; ?>