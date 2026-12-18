<?php
require_once 'config.php';

$slug = $_GET['slug'] ?? '';
$st = $pdo->prepare('SELECT * FROM polls WHERE slug = ?');
$st->execute([$slug]);
$poll = $st->fetch();
if (!$poll || $poll['status'] === 'draft') {
    require 'header.php';
    echo '<div class="glass-card p-5 text-center"><h3>Тест не найден</h3><a href="catalog.php" class="btn btn-brand mt-3">В каталог</a></div>';
    require 'footer.php'; exit;
}

$view = 'questions';
$error_redirect = false;

if ($poll['status'] === 'closed') {
    $view = 'closed';
} else {
    $u = current_user();

    if ($poll['require_auth'] && !$u) {
        $view = 'gate_auth';
    } elseif (!$poll['require_auth'] && !$u && empty($_SESSION['guest_ok_'.$slug])) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'guest') {
            verify_csrf();
            $_SESSION['guest_ok_'.$slug] = 1;
            redirect("take.php?slug=" . urlencode($slug));
        }
        $view = 'gate_guest';
    } else {
        $attempt_key = 'attempt_' . $slug;
        $response = null;
        if (!empty($_SESSION[$attempt_key])) {
            $rs = $pdo->prepare('SELECT * FROM responses WHERE id=? AND poll_id=?');
            $rs->execute([$_SESSION[$attempt_key], $poll['id']]);
            $response = $rs->fetch() ?: null;
        }

        $has_timer = ($poll['form_type'] === 'test' && (int)$poll['duration_minutes'] > 0);
        $now_ts = time();

        if ($response && $response['submitted_at']) {
            $view = 'result';
        } elseif ($has_timer && !$response) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'start') {
                verify_csrf();
                $pdo->prepare('INSERT INTO responses (poll_id,user_id,started_at,expires_at) VALUES (?,?,?,?)')
                    ->execute([$poll['id'], $u['id'] ?? null, date('Y-m-d H:i:s'), date('Y-m-d H:i:s', $now_ts + $poll['duration_minutes']*60)]);
                $_SESSION[$attempt_key] = $pdo->lastInsertId();
                redirect("take.php?slug=" . urlencode($slug));
            }
            $view = 'start';
        } elseif ($has_timer && $response && $response['expires_at'] && $now_ts > strtotime($response['expires_at'])) {
            $view = 'timeout';
        } else {
            // GET/POST обработка вопросов
            $qs = $pdo->prepare('SELECT * FROM questions WHERE poll_id=? ORDER BY sort_order, id');
            $qs->execute([$poll['id']]);
            $questions = $qs->fetchAll();

            if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'start') {
                verify_csrf();
                $errors = [];
                foreach ($questions as $q) {
                    $qid = $q['id'];
                    if ($q['required']) {
                        if ($q['qtype'] === 'text' && trim($_POST['q_'.$qid] ?? '') === '') $errors[$qid] = 'Обязательный вопрос';
                        elseif ($q['qtype'] === 'order' && empty($_POST['q_'.$qid.'_order'])) $errors[$qid] = 'Расставьте шаги';
                        elseif ($q['qtype'] === 'pair') {
                            $pairs = $_POST['q_'.$qid.'_pair'] ?? [];
                            if (count(array_filter($pairs)) < 1) $errors[$qid] = 'Сопоставьте элементы';
                        } elseif (in_array($q['qtype'], ['single','multiple']) && empty($_POST['q_'.$qid])) $errors[$qid] = 'Выберите ответ';
                    }
                }
                if (!$errors) {
                    if (!$response) {
                        $pdo->prepare('INSERT INTO responses (poll_id,user_id,started_at,expires_at) VALUES (?,?,?,?)')
                            ->execute([$poll['id'], $u['id'] ?? null, date('Y-m-d H:i:s'), $has_timer ? date('Y-m-d H:i:s', $now_ts + $poll['duration_minutes']*60) : null]);
                        $_SESSION[$attempt_key] = $pdo->lastInsertId();
                        $response = $pdo->query('SELECT * FROM responses WHERE id='.(int)$_SESSION[$attempt_key])->fetch();
                    }
                    $score = 0.0; $max_score = 0.0;
                    $is_graded = ($poll['form_type'] === 'test');

                    foreach ($questions as $q) {
                        $qid = $q['id'];
                        $os = $pdo->prepare('SELECT * FROM options WHERE question_id=? ORDER BY sort_order, id');
                        $os->execute([$qid]);
                        $opts = $os->fetchAll();
                        $payload = null; $text_ans = null; $is_correct = null;

                        if ($q['qtype'] === 'text') {
                            $text_ans = trim($_POST['q_'.$qid] ?? '');
                            if ($is_graded) {
                                if ($q['text_mode'] === 'short' && $q['correct_text'] !== '') {
                                    $max_score += $q['points'];
                                    $ok = strtolower($text_ans) === strtolower(trim($q['correct_text']));
                                    $is_correct = $ok ? 1 : 0;
                                    if ($ok) $score += $q['points'];
                                } elseif ($q['text_mode'] === 'manual') {
                                    $max_score += $q['points'];
                                    $is_correct = null;
                                }
                            }
                        } elseif (in_array($q['qtype'], ['single','multiple'])) {
                            $selected = array_map('intval', (array)($_POST['q_'.$qid] ?? []));
                            $payload = json_encode(['selected' => $selected]);
                            if ($is_graded) {
                                $max_score += $q['points'];
                                $correct_ids = [];
                                foreach ($opts as $o) if ($o['is_correct']) $correct_ids[] = (int)$o['id'];
                                sort($selected); sort($correct_ids);
                                $ok = !empty($correct_ids) && $selected === $correct_ids;
                                $is_correct = $ok ? 1 : 0;
                                if ($ok) $score += $q['points'];
                            }
                        } elseif ($q['qtype'] === 'order') {
                            $raw = $_POST['q_'.$qid.'_order'] ?? '';
                            $ids = array_values(array_filter(array_map('trim', explode(',', $raw))));
                            $payload = json_encode(['order' => $ids]);
                            if ($is_graded) {
                                $max_score += $q['points'];
                                $correct_ids = array_map(fn($o)=>(string)$o['id'], $opts);
                                $ok = ($ids === $correct_ids);
                                $is_correct = $ok ? 1 : 0;
                                if ($ok) $score += $q['points'];
                            }
                        } elseif ($q['qtype'] === 'pair') {
                            $left_ids = $_POST['q_'.$qid.'_left_id'] ?? [];
                            $chosen = $_POST['q_'.$qid.'_pair'] ?? [];
                            $mapping = [];
                            foreach ($left_ids as $i => $lid) $mapping[(string)$lid] = $chosen[$i] ?? '';
                            $payload = json_encode(['pairs' => $mapping]);
                            if ($is_graded) {
                                $max_score += $q['points'];
                                $ok = true;
                                foreach ($opts as $o) {
                                    if (($mapping[(string)$o['id']] ?? '') !== $o['pair_match']) { $ok = false; break; }
                                }
                                $is_correct = $ok ? 1 : 0;
                                if ($ok) $score += $q['points'];
                            }
                        }
                        $pdo->prepare('INSERT INTO answers (response_id,question_id,text_answer,is_correct,payload) VALUES (?,?,?,?,?)')
                            ->execute([$response['id'], $qid, $text_ans, $is_correct, $payload]);
                    }
                    $pdo->prepare('UPDATE responses SET score=?, max_score=?, submitted_at=? WHERE id=?')
                        ->execute([$score, $max_score, date('Y-m-d H:i:s'), $response['id']]);
                    $_SESSION['last_result_'.$slug] = ['score'=>$score, 'max_score'=>$max_score];
                    redirect("take.php?slug=" . urlencode($slug));
                }
            }

            // Рендер вопросов
            $rendered = [];
            foreach ($questions as $q) {
                $os = $pdo->prepare('SELECT * FROM options WHERE question_id=? ORDER BY sort_order, id');
                $os->execute([$q['id']]);
                $opts = $os->fetchAll();
                $item = ['q'=>$q, 'opts'=>[], 'pair_left'=>[], 'pair_right'=>[], 'order_items'=>[]];
                if ($q['qtype'] === 'order') { shuffle($opts); $item['order_items'] = $opts; }
                elseif ($q['qtype'] === 'pair') {
                    $left = $opts; shuffle($left);
                    $rights = array_column($opts, 'pair_match'); shuffle($rights);
                    $item['pair_left'] = $left; $item['pair_right'] = $rights;
                } else { $item['opts'] = $opts; }
                $rendered[] = $item;
            }
            $remaining = ($has_timer && $response && $response['expires_at']) ? max(0, strtotime($response['expires_at']) - $now_ts) : null;
        }
    }
}

// Если POST прошёл успешно — показать результат
if (!empty($_SESSION['last_result_'.$slug])) {
    $lr = $_SESSION['last_result_'.$slug];
    unset($_SESSION['last_result_'.$slug]);
    $response = ['score'=>$lr['score'], 'max_score'=>$lr['max_score']];
    $view = 'result';
}

require 'header.php';

if ($view === 'closed'):
?>
<div class="glass-card p-5 text-center fade-up"><h3 class="text-secondary">Опрос закрыт</h3><p class="text-muted">Опрос «<?= h($poll['title']) ?>» больше не принимает новые ответы.</p><a href="catalog.php" class="btn btn-outline-secondary mt-2">В каталог</a></div>
<?php elseif ($view === 'gate_auth'): ?>
<div class="glass-card p-5 text-center fade-up">
    <div class="display-4 text-primary mb-3"><i class="bi bi-person-lock"></i></div>
    <h3 class="fw-bold mb-2"><?= h($poll['title']) ?></h3>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i> Этот тест доступен <strong>только зарегистрированным пользователям</strong>.</div>
    <div class="d-flex justify-content-center gap-3 mt-4 flex-wrap">
        <a href="login.php?next=<?= urlencode($_SERVER['REQUEST_URI']) ?>" class="btn btn-brand px-4">Войти</a>
        <a href="register.php?next=<?= urlencode($_SERVER['REQUEST_URI']) ?>" class="btn btn-outline-primary px-4">Зарегистрироваться</a>
    </div>
</div>
<?php elseif ($view === 'gate_guest'): ?>
<div class="glass-card p-5 text-center fade-up">
    <div class="display-4 text-primary mb-3"><i class="bi bi-person"></i></div>
    <h3 class="fw-bold mb-2"><?= h($poll['title']) ?></h3>
    <p class="text-muted">Вы можете пройти как гость или войти под своим аккаунтом.</p>
    <div class="d-flex flex-column flex-sm-row justify-content-center gap-3 mt-4">
        <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="action" value="guest"><button class="btn btn-brand px-4">Продолжить как гость</button></form>
        <a href="login.php?next=<?= urlencode($_SERVER['REQUEST_URI']) ?>" class="btn btn-outline-primary px-4">Войти</a>
        <a href="register.php?next=<?= urlencode($_SERVER['REQUEST_URI']) ?>" class="btn btn-outline-secondary px-4">Зарегистрироваться</a>
    </div>
</div>
<?php elseif ($view === 'start'): ?>
<div class="glass-card p-5 text-center fade-up" style="max-width:620px;margin:40px auto;">
    <div class="display-4 text-primary mb-3"><i class="bi bi-stopwatch"></i></div>
    <h3 class="fw-bold mb-2"><?= h($poll['title']) ?></h3>
    <?php if ($poll['description']): ?><p class="text-muted mb-4"><?= h($poll['description']) ?></p><?php endif; ?>
    <div class="d-inline-flex flex-column gap-2 p-3 rounded-4 bg-light border mb-4 text-start">
        <div><i class="bi bi-clock text-danger me-2"></i> Лимит: <strong><?= (int)$poll['duration_minutes'] ?> мин.</strong></div>
        <div><i class="bi bi-shield-check text-success me-2"></i> Отсчёт начнётся после нажатия кнопки.</div>
    </div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="start"><button class="btn btn-brand btn-lg px-5">Начать тест <i class="bi bi-play-fill ms-1"></i></button></form>
</div>
<?php elseif ($view === 'timeout'): ?>
<div class="glass-card p-5 text-center fade-up"><div class="display-3 text-danger mb-3"><i class="bi bi-hourglass-bottom"></i></div><h3 class="fw-bold">Время вышло</h3><p class="text-muted">Попытка завершена, ответы не принимаются.</p><a href="catalog.php" class="btn btn-outline-secondary">В каталог</a></div>
<?php elseif ($view === 'result'):
    $percent = ($response['max_score'] > 0) ? round($response['score'] / $response['max_score'] * 100) : 0;
    $color = $percent >= 100 ? '#10b981' : ($percent >= 60 ? '#f59e0b' : '#ef4444');
    $pending_manual = (int)$pdo->query('SELECT COUNT(*) FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.response_id='.(int)$response['id'].' AND q.text_mode="manual" AND a.is_correct IS NULL')->fetchColumn();
?>
<div class="glass-card p-5 text-center fade-up">
    <div class="display-3 text-success mb-2"><i class="bi bi-patch-check-fill"></i></div>
    <h3 class="fw-bold">Ответы успешно отправлены!</h3>
    <p class="text-muted mb-4"><?= $poll['form_type']==='survey'?'Опрос':'Тест' ?> «<?= h($poll['title']) ?>» пройден.</p>
    <?php if ($pending_manual > 0): ?>
        <div class="alert alert-info d-inline-block px-5 shadow-sm rounded-4"><h4 class="mb-0"><i class="bi bi-hourglass-split me-1"></i> Ожидает проверки преподавателем</h4><p class="mb-0 small">Итоговый балл появится после проверки.</p></div>
    <?php elseif ($response['max_score'] > 0): ?>
        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width:150px;height:150px;background:conic-gradient(<?= $color ?> <?= $percent ?>%, #e2e8f0 0);">
            <div class="rounded-circle bg-white d-flex align-items-center justify-content-center fw-bold fs-3" style="width:108px;height:108px;color:<?= $color ?>;"><?= $percent ?>%</div>
        </div>
        <div class="fs-5 mb-4">Ваш балл: <strong><?= round($response['score'], 2) ?></strong> из <?= round($response['max_score'], 2) ?></div>
    <?php else: ?>
        <div class="alert alert-success d-inline-block px-5 py-4 rounded-4 shadow-sm"><h4 class="mb-1"><i class="bi bi-check2-circle me-1"></i> Спасибо! Ваши ответы отправлены.</h4></div>
    <?php endif; ?>
    <div class="mt-4"><a href="catalog.php" class="btn btn-brand px-4 py-2">Вернуться в каталог</a></div>
</div>
<?php if ($percent >= 60 && $response['max_score'] > 0): ?>
<script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.9.3/dist/confetti.browser.min.js"></script>
<script>
confetti({particleCount: 130, spread: 75, origin: {y: 0.6}});
setTimeout(() => { confetti({particleCount:60, angle:60, spread:55, origin:{x:0}}); confetti({particleCount:60, angle:120, spread:55, origin:{x:1}}); }, 250);
</script>
<?php endif; ?>

<?php else: // questions ?>
<div class="glass-card p-4 p-md-5 fade-up">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <span class="badge text-bg-primary rounded-pill mb-2"><?= $poll['form_type']==='test'?'Тест':'Опрос' ?></span>
            <h3 class="fw-bold mb-1"><?= h($poll['title']) ?></h3>
            <?php if ($poll['description']): ?><p class="text-muted mb-0"><?= h($poll['description']) ?></p><?php endif; ?>
        </div>
        <?php if ($remaining !== null): ?>
        <div class="text-end"><div class="small text-muted">Осталось времени</div><div id="timerBox" class="fw-bold fs-3 text-danger" data-seconds="<?= $remaining ?>">--:--</div></div>
        <?php endif; ?>
    </div>
    <?php if ($remaining !== null): ?>
    <div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle me-1"></i> Не обновляйте страницу: таймер продолжает идти на сервере.</div>
    <?php endif; ?>

    <form method="post" id="quizForm">
        <?= csrf_field() ?>
        <?php foreach ($rendered as $idx => $item): $q = $item['q']; ?>
        <div class="p-4 mb-4 rounded-4 bg-light border">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div class="fw-bold fs-5"><span class="badge text-bg-dark rounded-circle me-2"><?= $idx+1 ?></span> <?= h($q['text']) ?> <?= $q['required']?'<span class="text-danger">*</span>':'' ?></div>
                <div class="text-end">
                    <span class="badge text-bg-light border"><?= h($q['qtype']) ?></span>
                    <?php if ($poll['form_type']==='test'): ?><span class="badge text-bg-info"><?= (int)$q['points'] ?> балл(ов)</span><?php endif; ?>
                </div>
            </div>
            <?php if ($q['qtype'] === 'text'): ?>
                <textarea name="q_<?= $q['id'] ?>" rows="4" class="form-control" placeholder="Введите ответ..." <?= $q['required']?'required':'' ?>></textarea>
            <?php elseif (in_array($q['qtype'], ['single','multiple'])): ?>
                <?php foreach ($item['opts'] as $o): ?>
                <label class="d-flex align-items-center gap-3 p-3 mb-2 rounded-3 bg-white border" style="cursor:pointer;">
                    <input class="form-check-input mt-0" type="<?= $q['qtype']==='single'?'radio':'checkbox' ?>" name="q_<?= $q['id'] ?><?= $q['qtype']==='multiple'?'[]':'' ?>" value="<?= $o['id'] ?>">
                    <span class="fw-medium"><?= h($o['text']) ?></span>
                </label>
                <?php endforeach; ?>
            <?php elseif ($q['qtype'] === 'order'): ?>
                <div class="small text-muted mb-2">Расставьте шаги в правильной последовательности (кнопками ↑ ↓).</div>
                <div class="order-list" data-qid="<?= $q['id'] ?>">
                    <?php foreach ($item['order_items'] as $o): ?>
                    <div class="order-item d-flex align-items-center gap-2 p-2 mb-2 rounded-3 bg-white border" data-opt-id="<?= $o['id'] ?>">
                        <span class="badge text-bg-secondary order-pos"></span>
                        <span class="fw-medium flex-grow-1"><?= h($o['text']) ?></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary move-up">↑</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary move-down">↓</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="q_<?= $q['id'] ?>_order" id="order_input_<?= $q['id'] ?>">
            <?php elseif ($q['qtype'] === 'pair'): ?>
                <div class="small text-muted mb-2">Сопоставьте элементы слева с вариантами справа.</div>
                <?php foreach ($item['pair_left'] as $left): ?>
                <div class="d-flex flex-wrap align-items-center gap-2 p-2 mb-2 rounded-3 bg-white border">
                    <span class="fw-semibold" style="min-width:140px"><?= h($left['text']) ?></span>
                    <i class="bi bi-arrow-right text-muted"></i>
                    <input type="hidden" name="q_<?= $q['id'] ?>_left_id[]" value="<?= $left['id'] ?>">
                    <select name="q_<?= $q['id'] ?>_pair[]" class="form-select flex-grow-1" style="max-width:300px">
                        <option value="">— выберите пару —</option>
                        <?php foreach ($item['pair_right'] as $rt): ?><option value="<?= h($rt) ?>"><?= h($rt) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if (!empty($errors[$q['id']])): ?><div class="text-danger small fw-semibold mt-2"><i class="bi bi-exclamation-circle me-1"></i><?= h($errors[$q['id']]) ?></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-2">
            <span class="small text-muted"><i class="bi bi-shield-lock me-1"></i> Отправка проверяется на сервере</span>
            <button class="btn btn-brand btn-lg px-5" type="submit" id="submitBtn">Отправить ответы <i class="bi bi-send ms-1"></i></button>
        </div>
    </form>
</div>
<script>
document.querySelectorAll('.order-list').forEach(list => {
    const qid = list.dataset.orderQid || list.dataset.qid;
    const hidden = document.getElementById('order_input_' + qid);
    function refresh() {
        const items = Array.from(list.querySelectorAll('.order-item'));
        items.forEach((el, i) => el.querySelector('.order-pos').textContent = i + 1);
        if (hidden) hidden.value = items.map(el => el.dataset.optId).join(',');
    }
    list.addEventListener('click', e => {
        const item = e.target.closest('.order-item'); if (!item) return;
        if (e.target.classList.contains('move-up') && item.previousElementSibling) { list.insertBefore(item, item.previousElementSibling); refresh(); }
        else if (e.target.classList.contains('move-down') && item.nextElementSibling) { list.insertBefore(item.nextElementSibling, item); refresh(); }
    });
    refresh();
});
const timerBox = document.getElementById('timerBox');
if (timerBox) {
    let sec = parseInt(timerBox.dataset.seconds, 10) || 0;
    const render = () => timerBox.textContent = String(Math.floor(sec/60)).padStart(2,'0') + ':' + String(sec%60).padStart(2,'0');
    render();
    const tid = setInterval(() => {
        sec--;
        if (sec <= 0) { clearInterval(tid); document.getElementById('quizForm').submit(); return; }
        render();
    }, 1000);
}
</script>
<?php endif; ?>
<?php require 'footer.php'; ?>