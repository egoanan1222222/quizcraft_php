<?php
require_once 'config.php';
$u = current_user();

// Статистика для авторизованного пользователя
$stats = null;
$recent_others = [];
if ($u) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM polls WHERE user_id = ?");
    $st->execute([$u['id']]);
    $my_polls = (int)$st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM polls WHERE user_id = ? AND status = 'published'");
    $st->execute([$u['id']]);
    $my_published = (int)$st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM responses r JOIN polls p ON p.id = r.poll_id WHERE p.user_id = ? AND r.submitted_at IS NOT NULL");
    $st->execute([$u['id']]);
    $my_responses = (int)$st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM responses WHERE user_id = ? AND submitted_at IS NOT NULL");
    $st->execute([$u['id']]);
    $passed_by_me = (int)$st->fetchColumn();

    $stats = [
        'my_polls' => $my_polls,
        'my_published' => $my_published,
        'my_responses' => $my_responses,
        'passed_by_me' => $passed_by_me,
    ];

    // Последние 3 чужих опубликованных теста
    $st = $pdo->prepare("SELECT p.*, u.username, (SELECT COUNT(*) FROM questions q WHERE q.poll_id = p.id) AS q_cnt
                         FROM polls p JOIN users u ON u.id = p.user_id
                         WHERE p.status = 'published' AND p.user_id != ?
                         ORDER BY p.created_at DESC LIMIT 3");
    $st->execute([$u['id']]);
    $recent_others = $st->fetchAll();
}

require 'header.php';
?>

<?php if ($u): ?>
<!-- ГЛАВНАЯ ДЛЯ АВТОРИЗОВАННОГО -->
<section class="glass-card p-4 p-md-5 mb-4 fade-up">
    <div class="row align-items-center g-4">
        <div class="col-lg-8">
            <span class="hero-badge mb-3"><i class="bi bi-person-check text-primary"></i> Личный кабинет</span>
            <h1 class="fw-bold display-6 mb-2">С возвращением, <?= h($u['username']) ?>!</h1>
            <p class="text-muted fs-5 mb-4">Создавайте тесты с автопроверкой и таймером, проходите тесты других авторов и следите за результатами.</p>
            <div class="d-flex flex-wrap gap-2">
                <a href="create.php" class="btn btn-brand px-4 py-2"><i class="bi bi-plus-circle me-1"></i> Создать тест</a>
                <a href="my.php" class="btn btn-soft px-4 py-2"><i class="bi bi-folder2-open me-1"></i> Мои тесты</a>
                <a href="catalog.php" class="btn btn-outline-secondary px-4 py-2"><i class="bi bi-compass me-1"></i> Каталог</a>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="p-4 rounded-4 bg-light border text-center">
                <div class="small text-muted mb-1">Ваш прогресс</div>
                <div class="display-5 fw-bold text-primary"><?= $stats['passed_by_me'] ?></div>
                <div class="small text-muted">тестов пройдено</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mt-4">
        <div class="col-6 col-md-3">
            <div class="p-3 rounded-4 bg-light border h-100">
                <div class="small text-muted">Мои тесты</div>
                <div class="fs-3 fw-bold text-primary"><?= $stats['my_polls'] ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-3 rounded-4 bg-light border h-100">
                <div class="small text-muted">Опубликовано</div>
                <div class="fs-3 fw-bold text-success"><?= $stats['my_published'] ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-3 rounded-4 bg-light border h-100">
                <div class="small text-muted">Ответов на мои тесты</div>
                <div class="fs-3 fw-bold text-info"><?= $stats['my_responses'] ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-3 rounded-4 bg-light border h-100">
                <div class="small text-muted">Пройдено мной</div>
                <div class="fs-3 fw-bold text-warning"><?= $stats['passed_by_me'] ?></div>
            </div>
        </div>
    </div>
</section>

<?php if ($recent_others): ?>
<section class="mb-4 fade-up">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="fw-bold mb-0">Доступные тесты</h4>
        <a href="catalog.php" class="btn btn-sm btn-link text-decoration-none">Весь каталог →</a>
    </div>
    <div class="row g-3">
        <?php foreach ($recent_others as $p): ?>
        <div class="col-md-4">
            <div class="glass-card glass-card-hover p-4 h-100 d-flex flex-column">
                <span class="badge text-bg-light border align-self-start mb-2"><?= $p['form_type'] === 'test' ? 'Тест' : 'Опрос' ?></span>
                <h5 class="fw-bold mb-1"><?= h($p['title']) ?></h5>
                <p class="small text-muted flex-grow-1"><?= h($p['description'] ?: 'Без описания') ?></p>
                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                    <span class="small text-muted"><?= h($p['username']) ?> · <?= $p['q_cnt'] ?> вопр.</span>
                    <a href="take.php?slug=<?= urlencode($p['slug']) ?>" class="btn btn-sm btn-brand">Пройти</a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- Возможности -->
<section class="mb-4 fade-up">
    <div class="text-center mb-4">
        <h3 class="fw-bold">Возможности платформы</h3>
        <p class="text-muted">Три формата вопросов, баллы, таймер и серверная защита</p>
    </div>
    <div class="row g-4">
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-ui-checks"></i></div>
                <h5 class="fw-bold">Один вариант</h5>
                <p class="text-muted mb-0">Участник выбирает один ответ, автор отмечает правильный галочкой «Верный».</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-sort-numeric-up"></i></div>
                <h5 class="fw-bold">Порядок действий</h5>
                <p class="text-muted mb-0">Расставьте шаги в правильной последовательности (например, изменить → сохранить → обновить).</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-arrow-left-right"></i></div>
                <h5 class="fw-bold">Сопоставление пар</h5>
                <p class="text-muted mb-0">Связывание элементов двух списков: HTML, CSS и JavaScript — с их назначением.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-calculator"></i></div>
                <h5 class="fw-bold">Баллы за вопросы</h5>
                <p class="text-muted mb-0">Автор задаёт вес вопроса (1, 2, 3…). Итог выводится как «4 из 6» и в процентах.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-stopwatch"></i></div>
                <h5 class="fw-bold">Таймер попытки</h5>
                <p class="text-muted mb-0">Отсчёт начинается по кнопке «Начать тест» и хранится на сервере. После истечения ответ не принимается.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-shield-lock"></i></div>
                <h5 class="fw-bold">Защита и аналитика</h5>
                <p class="text-muted mb-0">Ключи не передаются до отправки, после первого ответа правки блокируются, а автор видит подробную статистику.</p>
            </div>
        </div>
    </div>
</section>

<?php else: ?>
<!-- ГЛАВНАЯ ДЛЯ ГОСТЯ -->
<section class="text-center py-5 fade-up">
    <span class="hero-badge mb-3"><i class="bi bi-stars text-warning"></i> Тесты с баллами, таймером и форматами заданий</span>
    <h1 class="fw-bold display-4 mb-3">Конструктор тестов<br>и опросов <span class="text-primary">QuizCraft</span></h1>
    <p class="lead text-muted mx-auto mb-4" style="max-width: 640px;">
        Создавайте тесты с вопросами трёх форматов: один вариант, порядок действий и сопоставление пар. Настраивайте баллы и таймер, делитесь ссылкой и смотрите честный итог — например, «4 из 6».
    </p>
    <div class="d-flex justify-content-center flex-wrap gap-3 mb-4">
        <a href="register.php" class="btn btn-brand btn-lg px-5 py-3">Начать бесплатно <i class="bi bi-arrow-right ms-1"></i></a>
        <a href="login.php" class="btn btn-outline-secondary btn-lg px-4 py-3">Войти</a>
    </div>
    <div class="small text-muted">
        <i class="bi bi-check-circle-fill text-success me-1"></i> Бесплатно
        <span class="mx-2">·</span>
        <i class="bi bi-check-circle-fill text-success me-1"></i> Доступ по ссылке
        <span class="mx-2">·</span>
        <i class="bi bi-check-circle-fill text-success me-1"></i> Без установки
    </div>
</section>

<section class="row g-4 mb-5 text-center fade-up">
    <div class="col-6 col-md-3">
        <div class="glass-card p-4 h-100">
            <div class="fs-2 fw-bold text-primary">3</div>
            <div class="small text-muted">Формата вопросов: один вариант, порядок, пары</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-card p-4 h-100">
            <div class="fs-2 fw-bold text-primary">4 из 6</div>
            <div class="small text-muted">Пример итога по баллам за вопросы</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-card p-4 h-100">
            <div class="fs-2 fw-bold text-primary">Таймер</div>
            <div class="small text-muted">Отсчёт идёт на сервере и не сбрасывается</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-card p-4 h-100">
            <div class="fs-2 fw-bold text-primary">0–100%</div>
            <div class="small text-muted">Понятный процент и статус участника</div>
        </div>
    </div>
</section>

<section class="mb-5 fade-up">
    <div class="text-center mb-4">
        <span class="hero-badge mb-2">Возможности</span>
        <h2 class="fw-bold display-6 mt-2">Всё для серьёзного тестирования</h2>
        <p class="text-muted mx-auto" style="max-width: 620px;">Три обязательных формата вопросов, баллы, таймер и серверные правила, которые нельзя обойти из браузера.</p>
    </div>
    <div class="row g-4">
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-ui-checks"></i></div>
                <h5 class="fw-bold">Один вариант</h5>
                <p class="text-muted mb-0">Участник выбирает один ответ из списка. Автор отмечает правильный вариант галочкой «Верный».</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-sort-numeric-up"></i></div>
                <h5 class="fw-bold">Порядок действий</h5>
                <p class="text-muted mb-0">Участник расставляет шаги в нужном порядке: изменить файл → сохранить → обновить страницу.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-arrow-left-right"></i></div>
                <h5 class="fw-bold">Сопоставление пар</h5>
                <p class="text-muted mb-0">Участник связывает элементы двух списков: HTML, CSS и JavaScript — с их назначением.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-calculator"></i></div>
                <h5 class="fw-bold">Баллы за каждый вопрос</h5>
                <p class="text-muted mb-0">Автор задаёт максимальный балл: 1, 2, 3… Полный балл — только за верный ответ, иначе 0. Итог — «4 из 6».</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-stopwatch"></i></div>
                <h5 class="fw-bold">Таймер попытки</h5>
                <p class="text-muted mb-0">Отсчёт начинается по кнопке «Начать тест». После истечения лимита отправка ответа отклоняется сервером.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="glass-card p-4 h-100">
                <div class="feature-icon"><i class="bi bi-shield-lock"></i></div>
                <h5 class="fw-bold">Защита и история</h5>
                <p class="text-muted mb-0">Ключи не передаются до отправки, шаги и пары перемешиваются. После первого ответа форма закрепляется — для правок создаётся копия.</p>
            </div>
        </div>
    </div>
</section>

<section class="mb-5 fade-up">
    <div class="text-center mb-4">
        <span class="hero-badge mb-2">Процесс</span>
        <h2 class="fw-bold display-6 mt-2">От идеи до результата за 4 шага</h2>
    </div>
    <div class="row g-4">
        <div class="col-md-6 col-lg-3">
            <div class="glass-card p-4 h-100">
                <div class="step-num">1</div>
                <h5 class="fw-bold">Настройте тест</h5>
                <p class="text-muted small mb-0">Укажите название, тип формы и длительность. Добавьте три вопроса разных форматов на 1, 2 и 3 балла.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="glass-card p-4 h-100">
                <div class="step-num">2</div>
                <h5 class="fw-bold">Опубликуйте</h5>
                <p class="text-muted small mb-0">Скопируйте ссылку и откройте её в инкогнито. Черновик гостям недоступен.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="glass-card p-4 h-100">
                <div class="step-num">3</div>
                <h5 class="fw-bold">Пройдите с таймером</h5>
                <p class="text-muted small mb-0">Начните попытку по кнопке. Обновление страницы не сбрасывает отсчёт. После лимита сервер отклонит ответ.</p>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="glass-card p-4 h-100">
                <div class="step-num">4</div>
                <h5 class="fw-bold">Получите итог</h5>
                <p class="text-muted small mb-0">Верно на 1 и 3 балла, ошибка на 2 — сервис покажет «4 из 6». Изменения после ответа заблокированы.</p>
            </div>
        </div>
    </div>
</section>

<section class="mb-5 fade-up">
    <div class="cta-block text-center">
        <h2 class="fw-bold display-6 mb-3">Готовы проверить знания?</h2>
        <p class="fs-5 mb-4 opacity-90">Зарегистрируйтесь и создайте свой первый тест за пару минут.</p>
        <a href="register.php" class="btn btn-light btn-lg text-dark fw-bold px-5 py-3 rounded-4">Начать бесплатно <i class="bi bi-arrow-right ms-1"></i></a>
    </div>
</section>
<?php endif; ?>

<?php require 'footer.php'; ?>