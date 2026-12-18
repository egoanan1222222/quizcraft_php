<?php
require_once 'config.php';
require_login();
$u = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['direct_link'])) {
    verify_csrf();
    $link = trim($_POST['direct_link']);
    $slug = '';
    if (strpos($link, 'slug=') !== false) {
        parse_str(parse_url($link, PHP_URL_QUERY) ?: '', $params);
        $slug = $params['slug'] ?? '';
    } else {
        $slug = $link;
    }
    if ($slug) redirect('take.php?slug=' . urlencode($slug));
    flash('Введите корректную ссылку или slug.', 'danger');
    redirect('catalog.php');
}

$filter = $_GET['filter'] ?? 'all';
$sql = "SELECT p.*, u.username, (SELECT COUNT(*) FROM questions q WHERE q.poll_id=p.id) AS q_cnt
        FROM polls p JOIN users u ON u.id=p.user_id
        WHERE p.status='published' AND p.user_id != ?";
$params = [$u['id']];
if ($filter === 'test') $sql .= " AND p.form_type='test'";
elseif ($filter === 'survey') $sql .= " AND p.form_type='survey'";
$sql .= " ORDER BY p.created_at DESC";
$st = $pdo->prepare($sql);
$st->execute($params);
$polls = $st->fetchAll();

$taken = $pdo->prepare("SELECT DISTINCT poll_id FROM responses WHERE user_id=? AND submitted_at IS NOT NULL");
$taken->execute([$u['id']]);
$taken_ids = array_column($taken->fetchAll(), 'poll_id');

require 'header.php';
?>
<div class="glass-card p-4 mb-4 fade-up">
    <div class="row align-items-center g-4">
        <div class="col-lg-7">
            <span class="badge text-bg-primary rounded-pill mb-2">Каталог и прямые ссылки</span>
            <h3 class="fw-bold mb-2">Найдите тест и проверьте себя</h3>
            <p class="text-muted mb-0">Проходите открытые тесты сообщества или вставьте ссылку от преподавателя.</p>
        </div>
        <div class="col-lg-5">
            <div class="p-3 rounded-4 bg-light border">
                <label class="form-label fw-semibold small mb-1"><i class="bi bi-link-45deg text-primary"></i> Перейти по ссылке учителя</label>
                <form method="post" class="d-flex gap-2">
                    <?= csrf_field() ?>
                    <input type="text" name="direct_link" class="form-control" placeholder="Вставьте ссылку или slug">
                    <button class="btn btn-brand px-3">Перейти</button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="?filter=all" class="btn btn-sm <?= $filter==='all'?'btn-soft':'btn-outline-secondary' ?>">Все</a>
    <a href="?filter=test" class="btn btn-sm <?= $filter==='test'?'btn-soft':'btn-outline-secondary' ?>">Тесты</a>
    <a href="?filter=survey" class="btn btn-sm <?= $filter==='survey'?'btn-soft':'btn-outline-secondary' ?>">Опросы</a>
</div>

<?php if (!$polls): ?>
<div class="glass-card text-center p-5 fade-up">
    <div class="display-4 text-muted mb-2"><i class="bi bi-inbox"></i></div>
    <h5 class="fw-bold">Пока нет опубликованных тестов</h5>
    <p class="text-muted">Вставьте ссылку учителя в поле выше.</p>
</div>
<?php else: ?>
<div class="row g-4">
<?php foreach ($polls as $p): $is_taken = in_array($p['id'], $taken_ids); ?>
<div class="col-md-6 col-lg-4 fade-up">
    <div class="glass-card glass-card-hover p-4 h-100 d-flex flex-column">
        <div class="d-flex justify-content-between align-items-start mb-2">
            <span class="badge text-bg-light border"><?= $p['form_type']==='test'?'Тест':'Опрос' ?></span>
            <?php if ($is_taken): ?><span class="badge text-bg-secondary rounded-pill"><i class="bi bi-check2-all me-1"></i> Пройден</span>
            <?php else: ?><span class="badge text-bg-success rounded-pill">Доступен</span><?php endif; ?>
        </div>
        <h5 class="fw-bold mb-2"><?= h($p['title']) ?></h5>
        <p class="text-muted small flex-grow-1"><?= h($p['description'] ?: 'Автор не добавил описание.') ?></p>
        <div class="d-flex justify-content-between small text-muted mb-3 pt-2 border-top">
            <span><i class="bi bi-person me-1"></i> <?= h($p['username']) ?></span>
            <span><i class="bi bi-list-check me-1"></i> <?= $p['q_cnt'] ?> вопр.</span>
        </div>
        <?php if ($is_taken): ?>
            <button class="btn btn-secondary btn-sm w-100" disabled>Вы уже прошли</button>
        <?php else: ?>
            <a href="take.php?slug=<?= urlencode($p['slug']) ?>" class="btn btn-brand btn-sm w-100 py-2">Пройти тест <i class="bi bi-arrow-right ms-1"></i></a>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php require 'footer.php'; ?>