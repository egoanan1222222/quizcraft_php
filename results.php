<?php
require_once 'config.php';
require_login();
$u = current_user();
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM polls WHERE id=?');
$st->execute([$id]);
$poll = $st->fetch();
if (!$poll || (int)$poll['user_id'] !== (int)$u['id']) die('Нет доступа');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['answer_id'])) {
    verify_csrf();
    $ans_id = (int)$_POST['answer_id'];
    $decision = $_POST['decision'] ?? '';
    $a = $pdo->prepare('SELECT a.*, q.points FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.id=?');
    $a->execute([$ans_id]);
    $ans = $a->fetch();
    if ($ans) {
        $pts = (float)$ans['points'];
        if ($decision === 'correct' && (int)$ans['is_correct'] !== 1) {
            $pdo->prepare('UPDATE answers SET is_correct=1 WHERE id=?')->execute([$ans_id]);
            $pdo->prepare('UPDATE responses SET score = score + ? WHERE id=?')->execute([$pts, $ans['response_id']]);
        } elseif ($decision === 'wrong' && (int)$ans['is_correct'] !== 0) {
            if ((int)$ans['is_correct'] === 1) {
                $pdo->prepare('UPDATE responses SET score = score - ? WHERE id=?')->execute([$pts, $ans['response_id']]);
            }
            $pdo->prepare('UPDATE answers SET is_correct=0 WHERE id=?')->execute([$ans_id]);
        }
    }
    redirect("results.php?id=$id");
}

$rs = $pdo->prepare('SELECT r.*, u.username FROM responses r LEFT JOIN users u ON u.id=r.user_id WHERE r.poll_id=? AND r.submitted_at IS NOT NULL ORDER BY r.submitted_at DESC');
$rs->execute([$id]);
$responses = $rs->fetchAll();
$total = count($responses);

require 'header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-1">Результаты</h3>
        <div class="text-muted"><?= h($poll['title']) ?></div>
    </div>
    <a href="edit.php?id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">← К форме</a>
</div>

<div class="alert alert-info shadow-sm"><?= $poll['form_type']==='test'?'Всего попыток':'Всего ответов' ?>: <strong><?= $total ?></strong></div>

<div class="glass-card p-0 mb-4 overflow-hidden">
    <div class="p-3 bg-dark text-white fw-bold"><?= $poll['form_type']==='test'?'Кто выполнил и сколько набрал':'Ответы участников' ?></div>
    <div class="table-responsive">
        <table class="table table-striped mb-0 align-middle">
            <thead><tr><th>Участник</th><th>Дата</th><?php if ($poll['form_type']==='test'): ?><th>Баллы</th><?php endif; ?><th>Статус</th></tr></thead>
            <tbody>
            <?php foreach ($responses as $r):
                $pending = $pdo->prepare('SELECT COUNT(*) FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.response_id=? AND q.text_mode="manual" AND a.is_correct IS NULL');
                $pending->execute([$r['id']]);
                $has_pending = (int)$pending->fetchColumn() > 0;
                if ($has_pending) { $status = 'Ожидает проверки'; $cls = 'text-bg-info'; }
                elseif ($poll['form_type']==='test' && $r['max_score'] > 0) {
                    $pct = round($r['score']/$r['max_score']*100);
                    if ($pct == 100) { $status='Отлично (100%)'; $cls='text-bg-success'; }
                    elseif ($pct >= 60) { $status="Хорошо ($pct%)"; $cls='text-bg-warning'; }
                    else { $status="Не сдал ($pct%)"; $cls='text-bg-danger'; }
                } else { $status='Ответ получен'; $cls='text-bg-secondary'; }
            ?>
            <tr>
                <td><strong><i class="bi bi-person"></i> <?= h($r['username'] ?: 'Гость') ?></strong></td>
                <td class="small text-muted"><?= h($r['submitted_at']) ?></td>
                <?php if ($poll['form_type']==='test'): ?><td><?= $r['max_score']>0 ? '<strong>'.round($r['score'],2).'</strong> из '.round($r['max_score'],2) : '—' ?></td><?php endif; ?>
                <td><span class="badge <?= $cls ?>"><?= h($status) ?></span></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$responses): ?><tr><td colspan="4" class="text-center text-muted py-3">Пока нет ответов</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<h5 class="fw-bold mb-3">Статистика по вопросам</h5>
<?php
$qs = $pdo->prepare('SELECT * FROM questions WHERE poll_id=? ORDER BY sort_order, id');
$qs->execute([$id]);
foreach ($qs->fetchAll() as $q):
    $os = $pdo->prepare('SELECT * FROM options WHERE question_id=? ORDER BY sort_order, id');
    $os->execute([$q['id']]);
    $opts = $os->fetchAll();
    $ans_total_stmt = $pdo->prepare('SELECT COUNT(*) FROM answers a JOIN responses r ON r.id=a.response_id WHERE a.question_id=? AND r.submitted_at IS NOT NULL');
    $ans_total_stmt->execute([$q['id']]);
    $total_answers = (int)$ans_total_stmt->fetchColumn();
    $counts = [];
    if (in_array($q['qtype'], ['single','multiple'])) {
        $ans_stmt = $pdo->prepare('SELECT a.payload FROM answers a JOIN responses r ON r.id=a.response_id WHERE a.question_id=? AND r.submitted_at IS NOT NULL');
        $ans_stmt->execute([$q['id']]);
        foreach ($ans_stmt->fetchAll() as $ans) {
            $p = json_decode($ans['payload'] ?? '{}', true);
            foreach (($p['selected'] ?? []) as $sid) $counts[$sid] = ($counts[$sid] ?? 0) + 1;
        }
    }
?>
<div class="glass-card p-3 mb-3">
    <div class="fw-bold mb-2"><?= h($q['text']) ?> <small class="text-muted">· ответов: <?= $total_answers ?></small></div>
    <?php if ($q['qtype'] === 'pair'): ?>
        <ul class="mb-0"><?php foreach ($opts as $o): ?><li><strong><?= h($o['text']) ?></strong> — <?= h($o['pair_match']) ?></li><?php endforeach; ?></ul>
    <?php elseif ($q['qtype'] === 'order'): ?>
        <ol class="mb-0"><?php foreach ($opts as $o): ?><li><?= h($o['text']) ?></li><?php endforeach; ?></ol>
    <?php elseif ($q['qtype'] === 'text'): ?>
        <?php
        $texts = $pdo->prepare('SELECT a.text_answer FROM answers a JOIN responses r ON r.id=a.response_id WHERE a.question_id=? AND r.submitted_at IS NOT NULL AND a.text_answer<>""');
        $texts->execute([$q['id']]);
        $text_answers = $texts->fetchAll(PDO::FETCH_COLUMN);
        ?>
        <ul class="mb-0"><?php foreach ($text_answers as $t): ?><li><?= h($t) ?></li><?php endforeach; ?><?php if (!$text_answers): ?><li class="text-muted">Нет ответов</li><?php endif; ?></ul>
    <?php else:
        foreach ($opts as $o):
            $cnt = $counts[$o['id']] ?? 0;
            $pct = $total_answers > 0 ? round($cnt / $total_answers * 100) : 0;
    ?>
        <div class="mb-2">
            <div class="d-flex justify-content-between small mb-1">
                <span><?= $o['is_correct']?'<i class="bi bi-check-circle-fill text-success"></i> ':'' ?><?= h($o['text']) ?></span>
                <span class="text-muted"><?= $cnt ?> (<?= $pct ?>%)</span>
            </div>
            <div class="progress" style="height:6px"><div class="progress-bar <?= $o['is_correct']?'bg-success':'bg-primary' ?>" style="width:<?= $pct ?>%"></div></div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<?php if ($poll['form_type']==='test'): ?>
<h5 class="fw-bold mt-4 mb-3">Ручная проверка развёрнутых ответов</h5>
<?php
$man = $pdo->prepare('SELECT a.*, q.text AS qtext, q.points, u.username FROM answers a JOIN questions q ON q.id=a.question_id JOIN responses r ON r.id=a.response_id LEFT JOIN users u ON u.id=r.user_id WHERE r.poll_id=? AND q.text_mode="manual"');
$man->execute([$id]);
$manual_list = $man->fetchAll();
?>
<?php if (!$manual_list): ?><div class="alert alert-light border text-muted">Развёрнутых ответов, требующих проверки, нет.</div><?php endif; ?>
<?php foreach ($manual_list as $m): ?>
<div class="glass-card p-3 mb-2 d-flex flex-wrap justify-content-between align-items-start gap-2">
    <div>
        <div class="small text-muted"><i class="bi bi-person"></i> <?= h($m['username'] ?: 'Гость') ?> · <?= h($m['qtext']) ?></div>
        <div class="p-2 bg-light border rounded mt-1"><?= h($m['text_answer']) ?></div>
    </div>
    <div class="text-end">
        <?php if ((int)$m['is_correct'] === 1): ?><span class="badge text-bg-success mb-2">Верно (+<?= (int)$m['points'] ?>)</span>
        <?php elseif ((int)$m['is_correct'] === 0): ?><span class="badge text-bg-danger mb-2">Неверно (0)</span>
        <?php else: ?><span class="badge text-bg-warning mb-2">Ожидает</span><?php endif; ?>
        <div class="d-flex flex-column gap-2">
            <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="answer_id" value="<?= $m['id'] ?>"><input type="hidden" name="decision" value="correct"><button class="btn btn-sm btn-success w-100">Верно (+<?= (int)$m['points'] ?>)</button></form>
            <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="answer_id" value="<?= $m['id'] ?>"><input type="hidden" name="decision" value="wrong"><button class="btn btn-sm btn-outline-danger w-100">Неверно (0)</button></form>
        </div>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>
<?php require 'footer.php'; ?>