<?php
$user  = isset($pdo) ? current_user($pdo) : null;
$flash = get_flash();

$base = defined('BASE_PATH') ? BASE_PATH : '';

$isAdmin = false;
if ($user && function_exists('is_admin')) {
  $isAdmin = is_admin($pdo, (int)$user['id']);
}

$cssFile = __DIR__ . '/../css/style.css';
$cssVer  = is_file($cssFile) ? filemtime($cssFile) : time();
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= isset($pageTitle) ? e($pageTitle) . ' — ' : '' ?>EduTutor</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="<?= $base ?>/css/style.css?v=<?= (int)$cssVer ?>">
</head>
<body>
  <div class="bg-blobs" aria-hidden="true"></div>

  <header class="site-header">
    <div class="container">
      <div class="navbar">
        <a class="brand" href="<?= $base ?>/index.php" aria-label="На главную">
          <span class="brand-mark" aria-hidden="true"></span>
          <span>EduTutor</span>
        </a>

        <nav class="nav-links" aria-label="Навигация">
          <a class="nav-link" href="<?= $base ?>/tutors.php"><i class="fa-solid fa-magnifying-glass"></i> Репетиторы</a>
          <a class="nav-link" href="<?= $base ?>/about.php"><i class="fa-regular fa-circle-question"></i> О сервисе</a>
          <a class="nav-link" href="<?= $base ?>/contacts.php"><i class="fa-regular fa-envelope"></i> Контакты</a>

          <?php if ($user): ?>
            <a class="nav-link" href="<?= $base ?>/dashboard.php"><i class="fa-solid fa-calendar-check"></i> Заявки</a>
            <a class="nav-link" href="<?= $base ?>/messages.php"><i class="fa-regular fa-comments"></i> Сообщения</a>

            <?php if ($user['role'] === 'student'): ?>
              <a class="nav-link" href="<?= $base ?>/favorites.php"><i class="fa-regular fa-heart"></i> Избранное</a>
            <?php else: ?>
              <a class="nav-link" href="<?= $base ?>/availability.php"><i class="fa-regular fa-clock"></i> Расписание</a>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
              <a class="nav-link" href="<?= $base ?>/admin/index.php"><i class="fa-solid fa-screwdriver-wrench"></i> Админ</a>
            <?php endif; ?>
          <?php endif; ?>
        </nav>

        <div class="nav-actions">
          <?php if (!$user): ?>
            <a class="btn btn-sm btn-outline" href="<?= $base ?>/login.php"><i class="fa-solid fa-right-to-bracket"></i> Войти</a>
            <a class="btn btn-sm btn-primary" href="<?= $base ?>/register.php"><i class="fa-solid fa-user-plus"></i> Регистрация</a>
          <?php else: ?>
            <a class="btn btn-sm btn-outline" href="<?= $base ?>/profile.php"><i class="fa-regular fa-user"></i> Профиль</a>

            <form method="post" action="<?= $base ?>/logout.php" style="display:inline;">
              <?= csrf_field() ?>
              <button class="btn btn-sm btn-danger" type="submit">
                <i class="fa-solid fa-arrow-right-from-bracket"></i> Выход
              </button>
            </form>

            <a class="avatar" href="<?= $base ?>/profile.php" aria-label="Открыть профиль">
              <img src="<?= e($user['avatar_url'] ?: 'https://ui-avatars.com/api/?name=User&background=4361EE&color=fff&size=256') ?>"
                   alt="<?= e($user['full_name']) ?>">
            </a>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($flash): ?>
        <div style="margin-top: 14px;">
          <div class="flash <?= e($flash['type']) ?>" id="flash">
            <div>
              <p class="flash-title"><?= e(['success'=>'Готово','error'=>'Ошибка','warning'=>'Внимание','info'=>'Сообщение'][$flash['type']] ?? 'Сообщение') ?></p>
              <p class="flash-text"><?= e($flash['message']) ?></p>
            </div>
            <button class="flash-close" type="button" onclick="closeFlash()" aria-label="Закрыть">
              <i class="fa-solid fa-xmark"></i>
            </button>
          </div>
        </div>
      <?php endif; ?>

    </div>
  </header>

  <main class="container" style="padding-top: 18px; padding-bottom: 10px;">

  <script>
    function closeFlash() {
      const el = document.getElementById('flash');
      if (!el) return;
      el.style.opacity = '0';
      el.style.transform = 'translateY(-6px)';
      el.style.transition = 'all .25s ease';
      setTimeout(() => el.remove(), 220);
    }
  </script>