<?php
require_once 'config.php';
require_login();
$u = current_user();
$poll_id = (int)($_GET['poll_id'] ?? 0);
$q_id = (int)($_GET['q_id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM polls WHERE id=?');
$st->execute([$poll_id]);
$poll = $st->fetch();
if (!$poll || (int)$poll['user_id'] !== (int)$u['id']) die('Нет доступа');
if (poll_locked($pdo, $poll_id)) { flash('Форма уже имеет ответы — редактирование недоступно.', 'warning'); redirect("edit.php?id=$poll_id"); }

$question = null;
$options = [];
if ($q_id) {
    $st = $pdo->prepare('SELECT * FROM questions WHERE id=? AND poll_id=?');
    $st->execute([$q_id, $poll_id]);
    $question = $st->fetch();
    if (!$question) die('Вопрос не найден');
    $os = $pdo->prepare('SELECT * FROM options WHERE question_id=? ORDER BY sort_order, id');
    $os->execute([$q_id]);
    $options = $os->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $text = trim($_POST['text'] ?? '');
    $qtype = $_POST['qtype'] ?? 'single';
    $points = max(1, (int)($_POST['points'] ?? 1));
    $required = !empty($_POST['required']) ? 1 : 0;
    $text_mode = $_POST['text_mode'] ?? 'none';
    $correct_text = trim($_POST['correct_text'] ?? '');

    $opt_text = $_POST['opt_text'] ?? [];
    $opt_correct = $_POST['opt_correct'] ?? [];
    $opt_pair = $_POST['opt_pair'] ?? [];
    $opt_order = $_POST['opt_order'] ?? [];

    $error = '';
    $clean = [];
    if ($text === '') $error = 'Введите текст вопроса.';
    elseif (in_array($qtype, ['single','multiple'])) {
        foreach ($opt_text as $i => $t) {
            $t = trim($t);
            if ($t !== '') $clean[] = ['text'=>$t, 'correct'=>!empty($opt_correct[$i])];
        }
        if (count($clean) < 2) $error = 'Нужно минимум два варианта.';
        elseif ($poll['form_type']==='test' && $qtype==='single' && count(array_filter($clean, fn($x)=>$x['correct'])) !== 1) $error = 'Для одного варианта нужна ровно одна галочка «Верный».';
    } elseif ($qtype === 'order') {
        foreach ($opt_text as $i => $t) {
            $t = trim($t);
            if ($t !== '') $clean[] = ['text'=>$t, 'order'=>(int)($opt_order[$i] ?? ($i+1))];
        }
        if (count($clean) < 2) $error = 'Нужно минимум два шага.';
    } elseif ($qtype === 'pair') {
        foreach ($opt_text as $i => $t) {
            $t = trim($t); $p = trim($opt_pair[$i] ?? '');
            if ($t !== '' && $p !== '') $clean[] = ['text'=>$t, 'pair'=>$p];
        }
        if (count($clean) < 2) $error = 'Нужно минимум две полные пары.';
    } elseif ($qtype === 'text' && $text_mode === 'short' && $correct_text === '') {
        $error = 'Укажите эталонный текст.';
    }

    if ($error) {
        flash($error, 'danger');
    } else {
        if ($question) {
            $pdo->prepare('UPDATE questions SET text=?, qtype=?, points=?, required=?, text_mode=?, correct_text=? WHERE id=?')
                ->execute([$text, $qtype, $points, $required, $text_mode, $correct_text, $q_id]);
            $pdo->prepare('DELETE FROM options WHERE question_id=?')->execute([$q_id]);
            $cur_q_id = $q_id;
        } else {
            $ord = $pdo->prepare('SELECT COALESCE(MAX(sort_order),-1)+1 FROM questions WHERE poll_id=?');
            $ord->execute([$poll_id]);
            $next_ord = (int)$ord->fetchColumn();
            $pdo->prepare('INSERT INTO questions (poll_id,text,qtype,points,required,sort_order,text_mode,correct_text) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$poll_id, $text, $qtype, $points, $required, $next_ord, $text_mode, $correct_text]);
            $cur_q_id = $pdo->lastInsertId();
        }
        if (in_array($qtype, ['single','multiple'])) {
            foreach ($clean as $idx => $c) {
                $pdo->prepare('INSERT INTO options (question_id,text,sort_order,is_correct) VALUES (?,?,?,?)')
                    ->execute([$cur_q_id, $c['text'], $idx, $c['correct'] ? 1 : 0]);
            }
        } elseif ($qtype === 'order') {
            usort($clean, fn($a,$b)=>$a['order']<=>$b['order']);
            foreach ($clean as $idx => $c) {
                $pdo->prepare('INSERT INTO options (question_id,text,sort_order) VALUES (?,?,?)')
                    ->execute([$cur_q_id, $c['text'], $idx]);
            }
        } elseif ($qtype === 'pair') {
            foreach ($clean as $idx => $c) {
                $pdo->prepare('INSERT INTO options (question_id,text,sort_order,pair_match) VALUES (?,?,?,?)')
                    ->execute([$cur_q_id, $c['text'], $idx, $c['pair']]);
            }
        }
        flash('Вопрос сохранён.');
        redirect("edit.php?id=$poll_id");
    }
}

$q = $question ?: ['text'=>'','qtype'=>'single','points'=>1,'required'=>0,'text_mode'=>'none','correct_text'=>''];
require 'header.php';
?>
<div class="mb-3"><h3 class="fw-bold mb-0"><?= $question ? 'Редактировать вопрос' : 'Добавить вопрос' ?></h3></div>
<div class="glass-card p-4">
    <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label fw-semibold">Текст вопроса <span class="text-danger">*</span></label><input name="text" value="<?= h($q['text']) ?>" class="form-control" placeholder="Текст вопроса" required></div>
        <div class="row g-3 mb-3">
            <div class="col-md-5"><label class="form-label fw-semibold">Тип вопроса</label>
                <select name="qtype" id="qtype" class="form-select">
                    <option value="single" <?= $q['qtype']==='single'?'selected':'' ?>>Один вариант</option>
                    <option value="order" <?= $q['qtype']==='order'?'selected':'' ?>>Порядок действий</option>
                    <option value="pair" <?= $q['qtype']==='pair'?'selected':'' ?>>Сопоставление пар</option>
                    <option value="multiple" <?= $q['qtype']==='multiple'?'selected':'' ?>>Несколько вариантов</option>
                    <option value="text" <?= $q['qtype']==='text'?'selected':'' ?>>Текстовый ответ</option>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label fw-semibold">Максимальный балл</label><input type="number" name="points" min="1" value="<?= (int)$q['points'] ?>" class="form-control"><div class="form-text">1, 2, 3…</div></div>
            <div class="col-md-4 form-check mt-4 pt-2"><input type="checkbox" name="required" class="form-check-input" id="req" <?= $q['required']?'checked':'' ?>><label class="form-check-label" for="req">Обязательный</label></div>
        </div>

        <div id="text-mode-box" class="mb-3 p-3 bg-light rounded-4 border" style="display:none;">
            <label class="form-label fw-semibold">Оценка текстового ответа</label>
            <select name="text_mode" id="text_mode" class="form-select mb-2">
                <option value="none" <?= $q['text_mode']==='none'?'selected':'' ?>>Без оценки (просто опрос)</option>
                <option value="short" <?= $q['text_mode']==='short'?'selected':'' ?>>Короткий ответ (авто-проверка)</option>
                <option value="manual" <?= $q['text_mode']==='manual'?'selected':'' ?>>Развёрнутый ответ (ручная проверка)</option>
            </select>
            <div id="correct-text-wrap" style="display:none;">
                <label class="form-label fw-semibold">Эталонный ответ</label>
                <input name="correct_text" value="<?= h($q['correct_text']) ?>" class="form-control" placeholder="Например: Москва">
            </div>
        </div>

        <div id="options-box" class="mb-3 p-3 bg-light rounded-4 border">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-label fw-semibold mb-0">Варианты / элементы</label>
                <span class="small text-muted" id="options-hint"></span>
            </div>
            <div id="opts-container">
            <?php if ($options): foreach ($options as $i => $o): ?>
                <div class="opt-row d-flex flex-wrap gap-2 mb-2 align-items-center">
                    <input name="opt_text[<?= $i ?>]" value="<?= h($o['text']) ?>" class="form-control flex-grow-1" style="min-width:180px">
                    <div class="order-wrap align-items-center gap-1" style="display:none;"><label class="small mb-0 text-nowrap">Шаг №</label><input type="number" name="opt_order[<?= $i ?>]" value="<?= (int)$o['sort_order']+1 ?>" class="form-control form-control-sm" style="width:75px"></div>
                    <div class="form-check mb-0 correct-wrap"><input type="checkbox" name="opt_correct[<?= $i ?>]" value="1" class="form-check-input" id="oc<?= $i ?>" <?= $o['is_correct']?'checked':'' ?>><label class="form-check-label" for="oc<?= $i ?>">Верный</label></div>
                    <input name="opt_pair[<?= $i ?>]" value="<?= h($o['pair_match']) ?>" class="form-control pair-wrap" style="max-width:220px;display:none;" placeholder="Правая часть пары">
                    <button type="button" class="btn btn-sm btn-outline-danger rm">×</button>
                </div>
            <?php endforeach; else: ?>
                <div class="opt-row d-flex flex-wrap gap-2 mb-2 align-items-center">
                    <input name="opt_text[0]" class="form-control flex-grow-1" style="min-width:180px" placeholder="Вариант 1">
                    <div class="order-wrap align-items-center gap-1" style="display:none;"><label class="small mb-0">Шаг №</label><input type="number" name="opt_order[0]" value="1" class="form-control form-control-sm" style="width:75px"></div>
                    <div class="form-check mb-0 correct-wrap"><input type="checkbox" name="opt_correct[0]" value="1" class="form-check-input" id="oc0"><label class="form-check-label" for="oc0">Верный</label></div>
                    <input name="opt_pair[0]" class="form-control pair-wrap" style="max-width:220px;display:none;" placeholder="Правая часть пары">
                    <button type="button" class="btn btn-sm btn-outline-danger rm">×</button>
                </div>
                <div class="opt-row d-flex flex-wrap gap-2 mb-2 align-items-center">
                    <input name="opt_text[1]" class="form-control flex-grow-1" style="min-width:180px" placeholder="Вариант 2">
                    <div class="order-wrap align-items-center gap-1" style="display:none;"><label class="small mb-0">Шаг №</label><input type="number" name="opt_order[1]" value="2" class="form-control form-control-sm" style="width:75px"></div>
                    <div class="form-check mb-0 correct-wrap"><input type="checkbox" name="opt_correct[1]" value="1" class="form-check-input" id="oc1"><label class="form-check-label" for="oc1">Верный</label></div>
                    <input name="opt_pair[1]" class="form-control pair-wrap" style="max-width:220px;display:none;" placeholder="Правая часть пары">
                    <button type="button" class="btn btn-sm btn-outline-danger rm">×</button>
                </div>
            <?php endif; ?>
            </div>
            <button type="button" id="add-opt" class="btn btn-sm btn-outline-primary">+ Добавить элемент</button>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-brand">Сохранить вопрос</button>
            <a href="edit.php?id=<?= $poll_id ?>" class="btn btn-link">Отмена</a>
        </div>
    </form>
</div>

<script>
let optIdx = <?= $options ? count($options) : 2 ?>;
const qtype = document.getElementById('qtype');
const textModeBox = document.getElementById('text-mode-box');
const textMode = document.getElementById('text_mode');
const correctTextWrap = document.getElementById('correct-text-wrap');
const optionsBox = document.getElementById('options-box');
const hint = document.getElementById('options-hint');

function syncRows() {
    const t = qtype.value;
    document.querySelectorAll('.opt-row').forEach(r => {
        const ow = r.querySelector('.order-wrap');
        const cw = r.querySelector('.correct-wrap');
        const pw = r.querySelector('.pair-wrap');
        if (t === 'order') { ow.style.display='flex'; cw.style.display='none'; pw.style.display='none'; }
        else if (t === 'pair') { ow.style.display='none'; cw.style.display='none'; pw.style.display='block'; }
        else { ow.style.display='none'; cw.style.display='block'; pw.style.display='none'; }
    });
}
function syncVisibility() {
    const t = qtype.value;
    if (t === 'text') {
        textModeBox.style.display = 'block';
        optionsBox.style.display = 'none';
        correctTextWrap.style.display = (textMode.value === 'short') ? 'block' : 'none';
    } else {
        textModeBox.style.display = 'none';
        optionsBox.style.display = 'block';
        syncRows();
        if (t === 'order') hint.textContent = 'Укажите номер шага (1 — первый, 2 — второй…)';
        else if (t === 'pair') hint.textContent = 'Слева — элемент, справа — его пара';
        else hint.textContent = 'Отметьте галочкой правильный ответ';
    }
}
qtype.addEventListener('change', syncVisibility);
textMode.addEventListener('change', syncVisibility);

document.getElementById('add-opt').addEventListener('click', () => {
    const div = document.createElement('div');
    div.className = 'opt-row d-flex flex-wrap gap-2 mb-2 align-items-center';
    div.innerHTML = `<input name="opt_text[${optIdx}]" class="form-control flex-grow-1" style="min-width:180px">
        <div class="order-wrap align-items-center gap-1" style="display:none;"><label class="small mb-0">Шаг №</label><input type="number" name="opt_order[${optIdx}]" value="${optIdx+1}" class="form-control form-control-sm" style="width:75px"></div>
        <div class="form-check mb-0 correct-wrap"><input type="checkbox" name="opt_correct[${optIdx}]" value="1" class="form-check-input" id="oc${optIdx}"><label class="form-check-label" for="oc${optIdx}">Верный</label></div>
        <input name="opt_pair[${optIdx}]" class="form-control pair-wrap" style="max-width:220px;display:none;" placeholder="Правая часть пары">
        <button type="button" class="btn btn-sm btn-outline-danger rm">×</button>`;
    document.getElementById('opts-container').appendChild(div);
    optIdx++;
    syncRows();
});
document.getElementById('opts-container').addEventListener('click', e => {
    if (e.target.classList.contains('rm')) e.target.closest('.opt-row').remove();
});
syncVisibility();
</script>
<?php require 'footer.php'; ?>