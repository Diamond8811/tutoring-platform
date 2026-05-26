<?php
// availability.php — расписание репетитора (управление слотами)

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

require_login();

$pageTitle = 'Расписание';
$base = defined('BASE_PATH') ? BASE_PATH : '';

$user = current_user($pdo);
if (!$user || $user['role'] !== 'tutor') {
    set_flash('warning', 'Расписание доступно только репетиторам.');
    redirect('index.php');
}

$tutorId = (int)$user['id'];
$errors = [];

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_param('action');

    if ($action === 'add_slot') {
        $weekday = (int)($_POST['weekday'] ?? 0);
        $start = (string)($_POST['start_time'] ?? '');
        $end = (string)($_POST['end_time'] ?? '');

        if ($weekday < 1 || $weekday > 7) $errors[] = 'Выберите день недели.';
        if (!$start || !$end) $errors[] = 'Укажите время начала и окончания.';
        if ($start && $end && $start >= $end) $errors[] = 'Время окончания должно быть позже времени начала.';

        if (!$errors) {
            $ins = $pdo->prepare("
              INSERT INTO tutor_availability (tutor_id, weekday, start_time, end_time)
              VALUES (?, ?, ?, ?)
            ");
            $ins->execute([$tutorId, $weekday, $start . ':00', $end . ':00']);

            set_flash('success', 'Слот расписания добавлен.');
            redirect('availability.php');
        }
    }

    if ($action === 'delete_slot') {
        $slotId = (int)($_POST['slot_id'] ?? 0);
        if ($slotId > 0) {
            $del = $pdo->prepare("DELETE FROM tutor_availability WHERE id = ? AND tutor_id = ?");
            $del->execute([$slotId, $tutorId]);
            set_flash('info', 'Слот удалён.');
            redirect('availability.php');
        }
    }
}

$slots = get_tutor_availability($pdo, $tutorId);

require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top: 18px;">
  <div class="container">
    <?php if ($errors): ?>
      <div class="flash error" style="margin-bottom:14px;">
        <div>
          <p class="flash-title">Ошибка</p>
          <p class="flash-text" style="margin-top:6px;"><?= e(implode(' ', $errors)) ?></p>
        </div>
      </div>
    <?php endif; ?>

    <div class="grid" style="grid-template-columns: 1fr; gap: 18px;">
      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap:wrap;">
          <div>
            <h1 style="margin:0; font-size:1.55rem; letter-spacing:-0.2px;">Расписание</h1>
            <div class="tiny" style="margin-top:6px;">
              Если расписание задано, ученики смогут отправлять заявки только в пределах этих интервалов.
            </div>
          </div>
          <a class="btn btn-outline btn-sm" href="<?= $base ?>/profile.php">
            <i class="fa-regular fa-user"></i> Профиль
          </a>
        </div>
      </div>

      <div class="card padded no-hover">
        <h2 style="margin:0; font-size:1.2rem; letter-spacing:-0.2px;">Добавить слот</h2>
        <div style="height: 12px;"></div>

        <form class="form" method="post" action="">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_slot">

          <div class="form-row">
            <div>
              <label class="label" for="weekday">День недели</label>
              <select class="select" id="weekday" name="weekday" required>
                <option value="">Выберите</option>
                <option value="1">Понедельник</option>
                <option value="2">Вторник</option>
                <option value="3">Среда</option>
                <option value="4">Четверг</option>
                <option value="5">Пятница</option>
                <option value="6">Суббота</option>
                <option value="7">Воскресенье</option>
              </select>
            </div>

            <div>
              <label class="label" for="start_time">Начало</label>
              <input class="input" id="start_time" name="start_time" type="time" required>
            </div>
          </div>

          <div class="form-row">
            <div>
              <label class="label" for="end_time">Окончание</label>
              <input class="input" id="end_time" name="end_time" type="time" required>
            </div>
            <div style="display:flex; align-items:flex-end;">
              <button class="btn btn-primary btn-block" type="submit">
                <i class="fa-solid fa-plus"></i> Добавить
              </button>
            </div>
          </div>
        </form>
      </div>

      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap:wrap;">
          <h2 style="margin:0; font-size:1.2rem; letter-spacing:-0.2px;">Текущие слоты</h2>
          <span class="badge badge-primary"><i class="fa-solid fa-clock"></i> <?= count($slots) ?></span>
        </div>

        <div style="height: 12px;"></div>

        <?php if (!$slots): ?>
          <div class="card soft padded no-hover" style="border-radius:18px;">
            <div class="tiny">Пока нет слотов расписания.</div>
            <div style="margin-top:8px; font-weight:800;">Добавьте интервалы — так ученикам будет проще выбрать время.</div>
          </div>
        <?php else: ?>
          <div class="grid" style="gap: 10px;">
            <?php foreach ($slots as $s): ?>
              <div class="card soft padded no-hover" style="border-radius:18px; display:flex; align-items:center; justify-content:space-between; gap:12px;">
                <div>
                  <div style="font-weight:900;">
                    <?= e(weekday_label((int)$s['weekday'])) ?> · <?= e(substr((string)$s['start_time'], 0, 5)) ?>–<?= e(substr((string)$s['end_time'], 0, 5)) ?>
                  </div>
                  <div class="tiny">Отображается на странице профиля и используется при бронировании.</div>
                </div>

                <form method="post" action="">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_slot">
                  <input type="hidden" name="slot_id" value="<?= (int)$s['id'] ?>">
                  <button class="btn btn-sm btn-danger" type="submit">
                    <i class="fa-solid fa-trash"></i> Удалить
                  </button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>