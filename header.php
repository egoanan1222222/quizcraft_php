<?php require_once __DIR__ . '/config.php'; $u = current_user(); ?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QuizCraft</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        html, body { height: 100%; }
        body {
            font-family: 'Inter', system-ui, sans-serif;
            background-color: #f4f6fb;
            background-image:
                radial-gradient(circle at 10% 10%, rgba(99,102,241,.10), transparent 35%),
                radial-gradient(circle at 90% 90%, rgba(236,72,153,.10), transparent 35%);
            background-attachment: fixed;
            color: #1e293b;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            margin: 0;
        }
        main { flex: 1 0 auto; }

        .navbar-glass {
            background: rgba(255,255,255,.85);
            backdrop-filter: blur(16px);
            border-bottom: 1px solid rgba(226,232,240,.8);
        }
        .navbar-brand {
            font-weight: 800;
            background: linear-gradient(135deg,#6366f1,#ec4899);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            font-size: 1.4rem;
        }
        .nav-pill-link {
            font-weight: 600; color: #475569; padding: 8px 16px;
            border-radius: 12px; text-decoration: none; transition: .2s;
            display: inline-flex; gap: 6px; align-items: center;
        }
        .nav-pill-link:hover { background: #eef2ff; color: #6366f1; }

        .glass-card {
            background: rgba(255,255,255,.92);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(226,232,240,.9);
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(15,23,42,.05);
            transition: transform .25s, box-shadow .25s;
        }
        .glass-card-hover:hover {
            transform: translateY(-4px);
            box-shadow: 0 18px 40px rgba(99,102,241,.12);
        }
        .btn-brand {
            background: linear-gradient(135deg,#6366f1,#8b5cf6);
            border: none; color: #fff; font-weight: 600;
            border-radius: 12px;
            box-shadow: 0 4px 14px rgba(99,102,241,.3);
            transition: all .25s;
        }
        .btn-brand:hover {
            color: #fff; transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(99,102,241,.45);
        }
        .btn-soft {
            background: #eef2ff; color: #6366f1;
            font-weight: 600; border-radius: 12px; border: none;
        }
        .btn-soft:hover { background: #e0e7ff; color: #4338ca; }

        .fade-up { opacity: 0; transform: translateY(18px); transition: opacity .5s, transform .5s; }
        .fade-up.visible { opacity: 1; transform: translateY(0); }

        .hero-badge {
            display: inline-flex; align-items: center; gap: 8px;
            background: #fff; border: 1px solid #e2e8f0;
            color: #475569; padding: 6px 14px; border-radius: 999px;
            font-size: .85rem; font-weight: 500;
        }
        .feature-icon {
            width: 52px; height: 52px; border-radius: 14px;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.5rem; margin-bottom: 14px;
            background: linear-gradient(135deg, #eef2ff, #fce7f3);
            color: #6366f1;
        }
        .step-num {
            width: 40px; height: 40px; border-radius: 12px;
            background: linear-gradient(135deg, #6366f1, #ec4899);
            color: #fff; display: inline-flex; align-items: center; justify-content: center;
            font-weight: 800; margin-bottom: 12px;
        }
        .cta-block {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 50%, #ec4899 100%);
            color: #fff; border-radius: 24px; padding: 48px 24px;
            box-shadow: 0 25px 60px rgba(99,102,241,.25);
        }
        .site-footer {
            flex-shrink: 0;
            background: #0f172a;
            color: #94a3b8;
            padding: 36px 0 24px;
            font-size: .9rem;
        }
        .site-footer a { color: #cbd5e1; text-decoration: none; }
        .site-footer a:hover { color: #fff; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-glass sticky-top py-2">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <i class="bi bi-bar-chart-fill"></i> QuizCraft
        </a>
        <?php if ($u): ?>
        <div class="d-flex gap-1 ms-lg-4 my-2 my-lg-0">
            <a class="nav-pill-link" href="catalog.php"><i class="bi bi-compass"></i> Каталог тестов</a>
            <a class="nav-pill-link" href="my.php"><i class="bi bi-folder2-open"></i> Мои тесты</a>
        </div>
        <?php endif; ?>
        <div class="ms-auto d-flex align-items-center gap-2">
            <?php if ($u): ?>
                <span class="badge rounded-pill text-bg-light border px-3 py-2 fw-semibold text-dark">
                    <i class="bi bi-person-circle text-primary me-1"></i> <?= h($u['username']) ?>
                </span>
                <a href="logout.php" class="btn btn-sm btn-outline-danger rounded-pill px-3">Выйти</a>
            <?php else: ?>
                <a href="login.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold">Войти</a>
                <a href="register.php" class="btn btn-sm btn-brand px-3">Регистрация</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<main class="container py-4" style="max-width: 1080px;">
<?php foreach (get_flashes() as $f): ?>
    <div class="alert alert-<?= h($f['type']) ?> alert-dismissible fade show shadow-sm rounded-4">
        <?= h($f['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endforeach; ?>