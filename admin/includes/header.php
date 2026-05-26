<?php
// /admin/includes/header.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../functions.php';

require_admin($pdo);

$base = defined('BASE_PATH') ? BASE_PATH : '';
$me = current_user($pdo);

$pageTitle = $pageTitle ?? 'Админка';

$cssAdmin = __DIR__ . '/../admin.css';
$verAdmin = is_file($cssAdmin) ? filemtime($cssAdmin) : time();

$active = basename($_SERVER['SCRIPT_NAME'] ?? '');

function nav_active(string $file, string $active): string {
  return $active === $file ? 'active' : '';
}

$flash = get_flash();
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> — Admin</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="<?= $base ?>/admin/admin.css?v=<?= (int)$verAdmin ?>">
</head>

<body>
  <div class="bg-blobs" aria-hidden="true"></div>

  <header class="admin-header">
    <div class="container">
      <div class="admin-navbar">
        <div class="admin-title">
          <span class="mark" aria-hidden="true"></span>
          <div>
            <div style="font-size:1.05rem;">Admin Panel</div>
            <div class="tiny">EduTutor</div>
          </div>
        </div>

        <nav class="admin-nav" aria-label="Admin navigation">
          <a class="<?= nav_active('index.php',$active) ?>" href="<?= $base ?>/admin/index.php"><i class="fa-solid fa-chart-simple"></i> Дашборд</a>
          <a class="<?= nav_active('users.php',$active) ?>" href="<?= $base ?>/admin/users.php"><i class="fa-regular fa-user"></i> Пользователи</a>
          <a class="<?= nav_active('reviews.php',$active) ?>" href="<?= $base ?>/admin/reviews.php"><i class="fa-regular fa-star"></i> Отзывы</a>
          <a class="<?= nav_active('requests.php',$active) ?>" href="<?= $base ?>/admin/requests.php"><i class="fa-regular fa-calendar"></i> Заявки</a>
          <a class="<?= nav_active('messages.php',$active) ?>" href="<?= $base ?>/admin/messages.php"><i class="fa-regular fa-comments"></i> Сообщения</a>
          <a class="<?= nav_active('login_attempts.php',$active) ?>" href="<?= $base ?>/admin/login_attempts.php"><i class="fa-solid fa-shield"></i> Логи входа</a>
        </nav>

        <div class="admin-right">
          <a class="btn btn-sm btn-outline" href="<?= $base ?>/index.php"><i class="fa-solid fa-arrow-left"></i> На сайт</a>

          <form method="post" action="<?= $base ?>/logout.php" style="display:inline;">
            <?= csrf_field() ?>
            <button class="btn btn-sm btn-danger" type="submit"><i class="fa-solid fa-arrow-right-from-bracket"></i> Выход</button>
          </form>

          <span class="badge badge-primary" title="Вы вошли как администратор">
            <i class="fa-solid fa-user-shield"></i> <?= e($me['full_name']) ?>
          </span>
        </div>
      </div>

      <?php if ($flash): ?>
        <div style="margin-top: 14px;">
          <div class="flash <?= e($flash['type']) ?>">
            <div>
              <p class="flash-title"><?= e(['success'=>'Готово','error'=>'Ошибка','warning'=>'Внимание','info'=>'Сообщение'][$flash['type']] ?? 'Сообщение') ?></p>
              <p class="flash-text"><?= e($flash['message']) ?></p>
            </div>
          </div>
        </div>
      <?php endif; ?>

    </div>
  </header>

  <main class="container" style="padding-top: 18px; padding-bottom: 10px;">