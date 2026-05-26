<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$pageTitle = 'О сервисе';
$base = defined('BASE_PATH') ? BASE_PATH : '';

require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="container">
    <div class="grid" style="grid-template-columns:1fr; gap:18px; max-width: 900px; margin: 0 auto;">
      <div class="card padded no-hover">
        <h1 style="margin:0; font-size:1.7rem; letter-spacing:-0.2px;">О сервисе EduTutor</h1>
        <p class="muted" style="margin:10px 0 0;">
          EduTutor — платформа, где ученики находят проверенных репетиторов по предмету, рейтингу и отзывам,
          а репетиторы получают удобные инструменты для работы: заявки, расписание и сообщения.
        </p>

        <div style="height:14px;"></div>

        <div class="grid grid-3">
          <div class="card soft padded no-hover" style="border-radius:18px;">
            <div style="font-weight:900;"><i class="fa-solid fa-star" style="color:var(--primary)"></i> Рейтинг</div>
            <div class="tiny" style="margin-top:8px;">Отзывы и оценки помогают выбрать преподавателя уверенно.</div>
          </div>
          <div class="card soft padded no-hover" style="border-radius:18px;">
            <div style="font-weight:900;"><i class="fa-solid fa-calendar-check" style="color:var(--primary)"></i> Запись</div>
            <div class="tiny" style="margin-top:8px;">Отправляйте заявку на конкретное время — статус видно в личном кабинете.</div>
          </div>
          <div class="card soft padded no-hover" style="border-radius:18px;">
            <div style="font-weight:900;"><i class="fa-regular fa-comments" style="color:var(--primary)"></i> Чат</div>
            <div class="tiny" style="margin-top:8px;">Согласуйте детали занятий напрямую в сообщениях.</div>
          </div>
        </div>

        <div style="height:14px;"></div>

        <div class="flex" style="flex-wrap:wrap;">
          <a class="btn btn-primary" href="<?= $base ?>/tutors.php"><i class="fa-solid fa-magnifying-glass"></i> Найти репетитора</a>
          <a class="btn btn-outline" href="<?= $base ?>/register.php"><i class="fa-solid fa-user-plus"></i> Создать аккаунт</a>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>