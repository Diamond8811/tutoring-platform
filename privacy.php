<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$pageTitle = 'Политика конфиденциальности';
$base = defined('BASE_PATH') ? BASE_PATH : '';

require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="container">
    <div class="grid" style="grid-template-columns:1fr; gap:18px; max-width: 900px; margin: 0 auto;">
      <div class="card padded no-hover">
        <h1 style="margin:0; font-size:1.7rem; letter-spacing:-0.2px;">Политика конфиденциальности</h1>
        <p class="muted" style="margin:10px 0 0;">
          Мы собираем минимум данных, необходимый для работы сервиса: имя, email, данные профиля репетитора,
          сообщения и информацию о заявках.
        </p>

        <div style="height:12px;"></div>

        <div class="card soft padded no-hover" style="border-radius:18px;">
          <div style="font-weight:900;">Какие данные обрабатываются</div>
          <ul class="muted" style="margin:10px 0 0;">
            <li>Имя и email для входа и отображения профиля</li>
            <li>Профиль репетитора (предмет, описание, цена, город)</li>
            <li>Отзывы/оценки</li>
            <li>Сообщения и заявки (для работы функционала)</li>
          </ul>
        </div>

        <div style="height:12px;"></div>

        <div class="card soft padded no-hover" style="border-radius:18px;">
          <div style="font-weight:900;">Безопасность</div>
          <div class="muted" style="margin-top:8px;">
            Пароли хранятся в виде хэшей (password_hash). Для форм используется CSRF‑защита.
          </div>
        </div>

        <div style="height:12px;"></div>

        <div class="tiny">Последнее обновление: <?= date('d.m.Y') ?></div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>