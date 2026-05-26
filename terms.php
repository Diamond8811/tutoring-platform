<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$pageTitle = 'Условия использования';
$base = defined('BASE_PATH') ? BASE_PATH : '';

require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="container">
    <div class="grid" style="grid-template-columns:1fr; gap:18px; max-width: 900px; margin: 0 auto;">
      <div class="card padded no-hover">
        <h1 style="margin:0; font-size:1.7rem; letter-spacing:-0.2px;">Условия использования</h1>
        <p class="muted" style="margin:10px 0 0;">
          Используя EduTutor, вы соглашаетесь соблюдать правила платформы и уважительно общаться с другими пользователями.
        </p>

        <div style="height:12px;"></div>

        <div class="card soft padded no-hover" style="border-radius:18px;">
          <div style="font-weight:900;">Основные правила</div>
          <ul class="muted" style="margin:10px 0 0;">
            <li>Запрещены оскорбления, спам и мошенничество</li>
            <li>Рекомендуется оставлять честные отзывы</li>
            <li>Репетитор вправе отклонить заявку, если время/условия не подходят</li>
          </ul>
        </div>

        <div style="height:12px;"></div>

        <div class="tiny">Последнее обновление: <?= date('d.m.Y') ?></div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>