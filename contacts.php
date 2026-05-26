<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$pageTitle = 'Контакты';
$base = defined('BASE_PATH') ? BASE_PATH : '';

require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="container">
    <div class="grid" style="grid-template-columns:1fr; gap:18px; max-width: 900px; margin: 0 auto;">
      <div class="card padded no-hover">
        <h1 style="margin:0; font-size:1.7rem; letter-spacing:-0.2px;">Контакты</h1>
        <p class="muted" style="margin:10px 0 0;">
          Если возникли вопросы по работе сервиса, аккаунту или заявкам — напишите в поддержку.
        </p>

        <div style="height:14px;"></div>

        <div class="grid grid-2">
          <div class="card soft padded no-hover" style="border-radius:18px;">
            <div style="font-weight:900;"><i class="fa-regular fa-envelope" style="color:var(--primary)"></i> Email</div>
            <div style="margin-top:8px;"><a href="mailto:support@edututor.ru">support@edututor.ru</a></div>
            <div class="tiny" style="margin-top:6px;">Обычно отвечаем в течение рабочего дня.</div>
          </div>

          <div class="card soft padded no-hover" style="border-radius:18px;">
            <div style="font-weight:900;"><i class="fa-regular fa-clock" style="color:var(--primary)"></i> Время работы</div>
            <div style="margin-top:8px;">Пн–Пт: 10:00–19:00 (МСК)</div>
            <div class="tiny" style="margin-top:6px;">В выходные — по возможности.</div>
          </div>
        </div>

        <div style="height:14px;"></div>

        <div class="card soft padded no-hover" style="border-radius:18px;">
          <div style="font-weight:900;"><i class="fa-solid fa-shield-halved" style="color:var(--primary)"></i> Безопасность</div>
          <div class="tiny" style="margin-top:8px;">
            Никому не сообщайте пароль. Если заметили подозрительную активность — срочно напишите в поддержку.
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>