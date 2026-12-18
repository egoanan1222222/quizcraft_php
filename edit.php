<?php
require_once 'config.php';
require_login();
$u = current_user();
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM polls WHERE id=?');
$st->execute([$id]);
$poll = $st->fetch();
if (!$poll || (int)$poll['user_id'] !== (int)$u['id']) { http_response_code(404); die('Форма не найдена'); }
$locked = poll_locked($pdo, $poll['id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!empty($_POST['copy'])) {
        $new_slug = make_slug($poll['title'] . ' copy');
        $pdo->prepare('INSERT INTO polls (user_id,title,description,form_type,duration_minutes,require_auth,slug,status) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$u['id'], $poll['title'].' (копия)', $poll['description'], $poll['form_type'], $poll['duration_minutes'], $poll['require_auth'], $new_slug, 'draft']);
        $new_id = $pdo->lastInsertId();
        $qs = $pdo->prepare('SELECT * FROM questions WHERE poll_id=?');
        $qs->execute([$poll['id']]);
        foreach ($qs->fetchAll() as $q) {
            $pdo->prepare('INSERT INTO questions (poll_id,text,qtype,points,required,sort_order,text_mode,correct_text) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$new_id, $q['text'], $q['qtype'], $q['points'], $q['required'], $q['sort_order'], $q['text_mode'], $q['correct_text']]);
            $nq_id = $pdo->lastInsertId();
            $os = $pdo->prepare('SELECT * FROM options WHERE question_id=?');
            $os->execute([$q['id']]);
            foreach ($os->fetchAll() as $o) {
                $pdo->prepare('INSERT INTO options (question_id,text,sort_order,is_correct,pair_match) VALUES (?,?,?,?,?)')
                    ->execute([$nq_id, $o['text'], $o['sort_order'], $o['is_correct'], $o['pair_match']]);
            }
        }
        flash('Создана копия без ответов.');
        redirect('edit.php?id=' . $new_id);
    }
    if ($locked) { flash('Форма уже имеет ответы — изменения заблокированы.', 'warning'); redirect("edit.php?id=$id"); }

    if (!empty($_POST['save_poll'])) {
        $pdo->prepare('UPDATE polls SET title=?, description=?, form_type=?, duration_minutes=?, require_auth=? WHERE id=?')
            ->execute([trim($_POST['title']), trim($_POST['description']), ($_POST['form_type']??'test')==='survey'?'survey':'test', (int)($_POST['duration_minutes'] ?? 0) ?: null, !empty($_POST['require_auth'])?1:0, $id]);
        flash('Настройки сохранены.');
        redirect("edit.php?id=$id");
    }
    if (!empty($_POST['publish'])) {
        $qcnt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE poll_id=?');
        $qcnt->execute([$id]);
        if ((int)$qcnt->fetchColumn() === 0) flash('Нельзя опубликовать без вопросов.', 'danger');
        else { $pdo->prepare("UPDATE polls SET status='published' WHERE id=?")->execute([$id]); flash('Форма опубликована.'); }
        redirect("edit.php?id=$id");
    }
    if (!empty($_POST['close'])) {
        $pdo->prepare("UPDATE polls SET status='closed' WHERE id=?")->execute([$id]);
        flash('Приём ответов закрыт.');
        redirect("edit.php?id=$id");
    }
    if (!empty($_POST['delete_q'])) {
        $pdo->prepare('DELETE FROM questions WHERE id=? AND poll_id=?')->execute([(int)$_POST['delete_q'], $id]);
        flash('Вопрос удалён.');
        redirect("edit.php?id=$id");
    }
}

$qs = $pdo->prepare('SELECT * FROM questions WHERE poll_id=? ORDER BY sort_order, id');
$qs->execute([$id]);
$questions = $qs->fetchAll();

require 'header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <span class="badge <?= $poll['form_type']==='test'?'text-bg-primary':'text-bg-info' ?> rounded-pill mb-1">
            <?= $poll['form_type']==='test'?'Тест':'Опрос' ?>
            <?php if ($poll['duration_minutes']): ?> · <?= (int)$poll['duration_minutes'] ?> мин.<?php endif; ?>
        </span>
        <h3 class="fw-bold mb-0"><?= h($poll['title']) ?></h3>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (!$locked && $poll['status']==='draft'): ?>
            <form method="post" class="m-0"><?= csrf_field() ?><button name="publish" value="1" class="btn btn-success btn-sm">Опубликовать</button></form>
        <?php elseif (!$locked && $poll['status']==='published'): ?>
            <form method="post" class="m-0"><?= csrf_field() ?><button name="close" value="1" class="btn btn-warning btn-sm">Закрыть приём</button></form>
        <?php endif; ?>
        <a href="results.php?id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">Результаты</a>
    </div>
</div>

<?php if ($poll['status']==='published'): ?>
<div class="alert alert-success">
    <strong>Ссылка для участников:</strong>
    <code><?= h((isset($_SERVER['HTTPS'])?'https':'http').'://'.$_SERVER['HTTP_HOST'].dirname($_SERVER['PHP_SELF']).'/take.php?slug='.$poll['slug']) ?></code>
    <button class="btn btn-sm btn-outline-success ms-2" onclick="navigator.clipboard.writeText(this.previousElementSibling.innerText)">Копировать</button>
</div>
<?php elseif ($poll['status']==='closed'): ?>
<div class="alert alert-secondary">Приём ответов закрыт. Новые ответы сервер не принимает.</div>
<?php endif; ?>

<?php if ($locked): ?>
<div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div><i class="bi bi-lock-fill me-1"></i> <strong>Форма уже имеет ответы.</strong> Настройки, вопросы, ключи, баллы и длительность закреплены.</div>
    <form method="post" class="m-0"><?= csrf_field() ?><button name="copy" value="1" class="btn btn-sm btn-outline-warning">Создать копию без ответов</button></form>
</div>
<?php endif; ?>

<div class="glass-card p-4 mb-4 <?= $locked?'opacity-75':'' ?>">
    <h5 class="fw-bold mb-3">Настройки формы <?php if ($locked): ?><span class="badge text-bg-secondary ms-1">Заблокировано</span><?php endif; ?></h5>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="save_poll" value="1">
        <fieldset <?= $locked?'disabled':'' ?>>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label fw-semibold">Название</label><input name="title" value="<?= h($poll['title']) ?>" class="form-control"></div>
            <div class="col-md-3"><label class="form-label fw-semibold">Тип формы</label>
                <select name="form_type" class="form-select">
                    <option value="test" <?= $poll['form_type']==='test'?'selected':'' ?>>Тест</option>
                    <option value="survey" <?= $poll['form_type']==='survey'?'selected':'' ?>>Опрос</option>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label fw-semibold">Длительность (мин.)</label><input type="number" name="duration_minutes" min="0" value="<?= h($poll['duration_minutes']) ?>" class="form-control"></div>
            <div class="col-12"><label class="form-label fw-semibold">Описание</label><textarea name="description" class="form-control" rows="2"><?= h($poll['description']) ?></textarea></div>
            <div class="col-12"><div class="form-check"><input type="checkbox" name="require_auth" class="form-check-input" id="ra2" <?= $poll['require_auth']?'checked':'' ?>><label class="form-check-label" for="ra2">Только для зарегистрированных пользователей</label></div></div>
        </div>
        <?php if (!$locked): ?><button class="btn btn-brand btn-sm mt-3">Сохранить настройки</button><?php endif; ?>
        </fieldset>
    </form>
</div>

<?php if (!$locked): ?>
<div class="mb-3"><a href="question_edit.php?poll_id=<?= $id ?>" class="btn btn-brand"><i class="bi bi-plus-circle me-1"></i> Добавить вопрос</a></div>
<?php endif; ?>

<h5 class="fw-bold mb-3">Вопросы (<?= count($questions) ?>)</h5>
<?php if (!$questions): ?>
<div class="alert alert-light border text-muted">Пока нет вопросов.</div>
<?php endif; ?>
<?php foreach ($questions as $q):
    $os = $pdo->prepare('SELECT * FROM options WHERE question_id=? ORDER BY sort_order, id');
    $os->execute([$q['id']]);
    $opts = $os->fetchAll();
?>
<div class="glass-card p-3 mb-3 d-flex flex-wrap justify-content-between align-items-start gap-2">
    <div>
        <div class="fw-bold">
            <?= h($q['text']) ?>
            <span class="badge text-bg-info"><?= (int)$q['points'] ?> б.</span>
            <span class="text-muted small">(<?= h($q['qtype']) ?>)</span>
            <?php if ($q['required']): ?><span class="badge text-bg-secondary">Обязательный</span><?php endif; ?>
            <?php if ($q['qtype']==='text' && $q['text_mode']!=='none'): ?><span class="badge text-bg-light border"><?= h($q['text_mode']) ?></span><?php endif; ?>
        </div>
        <?php if ($q['qtype']==='text' && $q['text_mode']==='short' && $q['correct_text']): ?>
            <div class="small text-success mt-1">Эталон: <strong><?= h($q['correct_text']) ?></strong></div>
        <?php endif; ?>
        <?php if ($q['qtype']==='order'): ?>
            <div class="small text-success mt-1"><i class="bi bi-check2-circle me-1"></i>Правильный порядок:</div>
        <?php endif; ?>
        <?php if ($opts): ?>
        <ul class="list-unstyled small mt-1 mb-0">
        <?php foreach ($opts as $o): ?>
            <li class="mb-1">
            <?php if ($q['qtype']==='single' || $q['qtype']==='multiple'): ?>
                <?php if ($o['is_correct']): ?><i class="bi bi-check-circle-fill text-success"></i> <strong><?= h($o['text']) ?></strong> <span class="badge text-bg-success">Верный</span>
                <?php else: ?><i class="bi bi-circle text-muted"></i> <?= h($o['text']) ?><?php endif; ?>
            <?php elseif ($q['qtype']==='order'): ?>
                <span class="badge text-bg-primary">Шаг <?= (int)$o['sort_order'] + 1 ?></span> <?= h($o['text']) ?>
            <?php elseif ($q['qtype']==='pair'): ?>
                <span class="fw-semibold"><?= h($o['text']) ?></span> <i class="bi bi-arrow-right"></i> <?= h($o['pair_match']) ?>
            <?php else: ?>
                <?= h($o['text']) ?>
            <?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
    <?php if (!$locked): ?>
    <div class="d-flex gap-2">
        <a href="question_edit.php?poll_id=<?= $id ?>&q_id=<?= $q['id'] ?>" class="btn btn-sm btn-outline-primary">Редактировать</a>
        <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="delete_q" value="<?= $q['id'] ?>"><button class="btn btn-sm btn-outline-danger">Удалить</button></form>
    </div>
    <?php endif; ?>
</div>
<?php endforeach; ?>
<a href="my.php" class="btn btn-link px-0">← К списку форм</a>
<?php require 'footer.php'; ?>