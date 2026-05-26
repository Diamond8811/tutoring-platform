<?php
// request_detail.php — детальная страница заявки + история статусов

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

require_login();

$pageTitle = 'Заявка';
$base = defined('BASE_PATH') ? BASE_PATH : '';

$user = current_user($pdo);
$myId = (int)$user['id'];
$isTutor = ($user['role'] === 'tutor');
$isStudent = ($user['role'] === 'student');

$requestId = (int)get_param('id', '0');
if ($requestId <= 0) {
  set_flash('error', 'Некорректный идентификатор заявки.');
  redirect('dashboard.php');
}

$errors = [];

/* ===== Получаем заявку с проверкой владения ===== */
if ($isTutor) {
  $stmt = $pdo->prepare("
    SELECT
      lr.*,
      s.full_name AS student_name,
      s.email AS student_email,
      s.avatar_url AS student_avatar
    FROM lesson_requests lr
    INNER JOIN users s ON s.id = lr.student_id
    WHERE lr.id = ? AND lr.tutor_id = ?
    LIMIT 1
  ");
  $stmt->execute([$requestId, $myId]);
} else {
  $stmt = $pdo->prepare("
    SELECT
      lr.*,
      t.full_name AS tutor_name,
      t.avatar_url AS tutor_avatar,
      tp.subject
    FROM lesson_requests lr
    INNER JOIN users t ON t.id = lr.tutor_id
    INNER JOIN tutor_profiles tp ON tp.user_id = t.id
    WHERE lr.id = ? AND lr.student_id = ?
    LIMIT 1
  ");
  $stmt->execute([$requestId, $myId]);
}

$request = $stmt->fetch();
if (!$request) {
  set_flash('warning', 'Заявка не найдена или у вас нет доступа.');
  redirect('dashboard.php');
}

$pageTitle = 'Заявка #' . (int)$request['id'];

/* ===== POST: смена статуса (аналог dashboard.php) ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_csrf();

  $action = post_param('action');
  if ($action === 'update_status') {
    $newStatus = post_param('new_status');
    $currentStatus = (string)$request['status'];

    if (!in_array($newStatus, ['pending','approved','declined','completed','cancelled'], true)) {
      $errors[] = 'Некорректный статус.';
    } else {
      $allowedForTutor = [
        'pending'  => ['approved', 'declined', 'cancelled'],
        'approved' => ['completed', 'cancelled'],
        'declined' => [],
        'completed'=> [],
        'cancelled'=> [],
      ];

      $allowedForStudent = [
        'pending'  => ['cancelled'],
        'approved' => ['cancelled'],
        'declined' => [],
        'completed'=> [],
        'cancelled'=> [],
      ];

      if ($isTutor) {
        $allowed = $allowedForTutor[$currentStatus] ?? [];
        if (!in_array($newStatus, $allowed, true)) {
          $errors[] = 'Нельзя изменить статус заявки таким образом.';
        }

        if (!$errors && $newStatus === 'approved') {
          // конфликт по времени (у репетитора уже есть approved на это время)
          if (tutor_has_time_conflict($pdo, (int)$request['tutor_id'], (string)$request['requested_datetime'], $requestId)) {
            $errors[] = 'Нельзя подтвердить: на это время уже есть подтверждённое занятие.';
          }
        }
      } else {
        $allowed = $allowedForStudent[$currentStatus] ?? [];
        if (!in_array($newStatus, $allowed, true)) {
          $errors[] = 'Можно отменить только заявки «на рассмотрении» или «подтверждённые».';
        }
      }

      if (!$errors) {
        $upd = $pdo->prepare("UPDATE lesson_requests SET status = ?, updated_at = NOW() WHERE id = ?");
        $upd->execute([$newStatus, $requestId]);

        add_request_status_history($pdo, $requestId, $currentStatus, $newStatus, $myId, null);

        set_flash('success', 'Статус заявки обновлён.');
        redirect('request_detail.php?id=' . $requestId);
      }
    }
  }
}

/* ===== История статусов ===== */
$histStmt = $pdo->prepare("
  SELECT
    h.id,
    h.old_status,
    h.new_status,
    h.note,
    h.changed_at,
    u.full_name AS changed_by_name
  FROM lesson_request_status_history h
  LEFT JOIN users u ON u.id = h.changed_by
  WHERE h.request_id = ?
  ORDER BY h.changed_at ASC, h.id ASC
");
$histStmt->execute([$requestId]);
$history = $histStmt->fetchAll();

function status_label_ru(string $status): string {
  $map = [
    'pending' => 'На рассмотрении',
    'approved' => 'Подтверждена',
    'declined' => 'Отклонена',
    'completed' => 'Завершена',
    'cancelled' => 'Отменена',
  ];
  return $map[$status] ?? $status;
}

function status_badge(string $status): string {
  $map = [
    'pending'   => ['label' => 'На рассмотрении', 'class' => 'badge-warning'],
    'approved'  => ['label' => 'Подтверждена',    'class' => 'badge-success'],
    'declined'  => ['label' => 'Отклонена',       'class' => 'badge-danger'],
    'completed' => ['label' => 'Завершена',       'class' => 'badge-primary'],
    'cancelled' => ['label' => 'Отменена',        'class' => 'badge'],
  ];
  $info = $map[$status] ?? ['label' => $status, 'class' => 'badge'];
  return '<span class="badge ' . e($info['class']) . '">' . e($info['label']) . '</span>';
}

$dt = DateTime::createFromFormat('Y-m-d H:i:s', (string)$request['requested_datetime']);
$dtStr = $dt ? $dt->format('d.m.Y в H:i') : (string)$request['requested_datetime'];

require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top:18px;">
  <div class="container">

    <?php if ($errors): ?>
      <div class="flash error" style="margin-bottom:14px;">
        <div>
          <p class="flash-title">Ошибка</p>
          <p class="flash-text" style="margin-top:6px;"><?= e(implode(' ', $errors)) ?></p>
        </div>
      </div>
    <?php endif; ?>

    <div class="grid" style="grid-template-columns:1fr; gap:18px;">
      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap:wrap;">
          <div>
            <h1 style="margin:0; font-size:1.55rem; letter-spacing:-0.2px;">
              Заявка #<?= (int)$request['id'] ?>
            </h1>
            <div class="tiny" style="margin-top:6px;">
              Дата занятия: <b><?= e($dtStr) ?></b>
            </div>
          </div>

          <div class="flex" style="flex-wrap:wrap;">
            <?= status_badge((string)$request['status']) ?>
            <a class="btn btn-outline btn-sm" href="<?= $base ?>/dashboard.php">
              <i class="fa-solid fa-arrow-left"></i> К списку заявок
            </a>
          </div>
        </div>

        <hr class="soft">

        <?php if ($isTutor): ?>
          <div class="flex align-center" style="gap:12px; flex-wrap:wrap;">
            <div class="avatar" style="width:44px;height:44px;border-radius:16px;">
              <img src="<?= e($request['student_avatar'] ?: '') ?>"
                   alt="<?= e($request['student_name']) ?>"
                   onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$request['student_name']) ?>&background=E9EEF8&color=1F2A44&size=256';">
            </div>
            <div>
              <div style="font-weight:900;"><?= e($request['student_name']) ?></div>
              <div class="tiny"><?= e($request['student_email']) ?></div>
            </div>
          </div>
        <?php else: ?>
          <div class="flex align-center" style="gap:12px; flex-wrap:wrap;">
            <div class="avatar" style="width:44px;height:44px;border-radius:16px;">
              <img src="<?= e($request['tutor_avatar'] ?: '') ?>"
                   alt="<?= e($request['tutor_name']) ?>"
                   onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$request['tutor_name']) ?>&background=4361EE&color=fff&size=256';">
            </div>
            <div>
              <div style="font-weight:900;"><?= e($request['tutor_name']) ?></div>
              <div class="tiny"><?= e($request['subject']) ?></div>
            </div>
          </div>
        <?php endif; ?>

        <?php if (!empty($request['message'])): ?>
          <div style="margin-top:14px;">
            <div class="tiny">Комментарий:</div>
            <div style="margin-top:6px; color:var(--muted);"><?= e((string)$request['message']) ?></div>
          </div>
        <?php endif; ?>

        <!-- Actions -->
        <div style="margin-top:14px;">
          <?php $st = (string)$request['status']; ?>

          <?php if ($isTutor && $st === 'pending'): ?>
            <div class="flex" style="flex-wrap:wrap;">
              <form method="post" action="">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="new_status" value="approved">
                <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-check"></i> Подтвердить</button>
              </form>
              <form method="post" action="">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="new_status" value="declined">
                <button class="btn btn-sm btn-danger" type="submit"><i class="fa-solid fa-xmark"></i> Отклонить</button>
              </form>
              <form method="post" action="">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="new_status" value="cancelled">
                <button class="btn btn-sm btn-outline" type="submit"><i class="fa-solid fa-ban"></i> Отменить</button>
              </form>
            </div>

          <?php elseif ($isTutor && $st === 'approved'): ?>
            <div class="flex" style="flex-wrap:wrap;">
              <form method="post" action="">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="new_status" value="completed">
                <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-flag-checkered"></i> Завершить</button>
              </form>
              <form method="post" action="">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="new_status" value="cancelled">
                <button class="btn btn-sm btn-outline" type="submit"><i class="fa-solid fa-ban"></i> Отменить</button>
              </form>
            </div>

          <?php elseif ($isStudent && in_array($st, ['pending','approved'], true)): ?>
            <form method="post" action="">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update_status">
              <input type="hidden" name="new_status" value="cancelled">
              <button class="btn btn-sm btn-outline" type="submit"><i class="fa-solid fa-ban"></i> Отменить заявку</button>
            </form>
          <?php endif; ?>
        </div>

      </div>

      <!-- History -->
      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap:wrap;">
          <div>
            <h2 style="margin:0; font-size:1.2rem; letter-spacing:-0.2px;">История статусов</h2>
            <div class="tiny" style="margin-top:6px;">Все изменения по заявке фиксируются автоматически.</div>
          </div>
          <span class="badge badge-primary"><i class="fa-solid fa-timeline"></i> <?= count($history) ?></span>
        </div>

        <div style="height:12px;"></div>

        <?php if (!$history): ?>
          <div class="card soft padded no-hover" style="border-radius:18px;">
            <div class="tiny">История пока не сформирована (старые тестовые заявки могли быть созданы до внедрения истории).</div>
          </div>
        <?php else: ?>
          <div class="grid" style="gap:10px;">
            <?php foreach ($history as $h): ?>
              <div class="card soft padded no-hover" style="border-radius:18px;">
                <div class="flex align-center justify-between" style="flex-wrap:wrap;">
                  <div style="font-weight:900;">
                    <?= e(status_label_ru((string)$h['new_status'])) ?>
                  </div>
                  <div class="tiny"><?= e(date('d.m.Y H:i', strtotime((string)$h['changed_at']))) ?></div>
                </div>

                <div class="tiny" style="margin-top:6px;">
                  <?php
                    $old = $h['old_status'] ? status_label_ru((string)$h['old_status']) : '—';
                    $by = $h['changed_by_name'] ? (string)$h['changed_by_name'] : 'система';
                  ?>
                  Было: <b><?= e($old) ?></b> · Изменил: <b><?= e($by) ?></b>
                  <?php if (!empty($h['note'])): ?>
                    · <?= e((string)$h['note']) ?>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      </div>
    </div>

  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>