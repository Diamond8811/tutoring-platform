<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

require_login();

$pageTitle = 'Заявки';
$base = defined('BASE_PATH') ? BASE_PATH : '';

$user = current_user($pdo);
if (!$user) {
    $_SESSION = [];
    set_flash('error', 'Сессия устарела. Пожалуйста, войдите снова.');
    redirect('login.php');
}

$isTutor = is_tutor($user);
$isStudent = is_student($user);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = post_param('action');
    if ($action === 'update_status') {
        $reqId = (int)($_POST['request_id'] ?? 0);
        $newStatus = post_param('new_status');

        if ($reqId <= 0) {
            $errors[] = 'Некорректный идентификатор заявки.';
        } elseif (!in_array($newStatus, ['pending','approved','declined','completed','cancelled'], true)) {
            $errors[] = 'Некорректный статус.';
        } else {
            $reqStmt = $pdo->prepare("
                SELECT id, tutor_id, student_id, status, requested_datetime
                FROM lesson_requests
                WHERE id = ?
                LIMIT 1
            ");
            $reqStmt->execute([$reqId]);
            $req = $reqStmt->fetch();

            if (!$req) {
                $errors[] = 'Заявка не найдена.';
            } else {
                $currentStatus = (string)$req['status'];
                $requestedDatetime = (string)$req['requested_datetime'];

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
                    if ((int)$req['tutor_id'] !== (int)$user['id']) {
                        $errors[] = 'У вас нет прав на изменение этой заявки.';
                    } else {
                        $allowed = $allowedForTutor[$currentStatus] ?? [];
                        if (!in_array($newStatus, $allowed, true)) {
                            $errors[] = 'Нельзя изменить статус заявки таким образом.';
                        }
                    }
                } elseif ($isStudent) {
                    if ((int)$req['student_id'] !== (int)$user['id']) {
                        $errors[] = 'У вас нет прав на изменение этой заявки.';
                    } else {
                        $allowed = $allowedForStudent[$currentStatus] ?? [];
                        if (!in_array($newStatus, $allowed, true)) {
                            $errors[] = 'Можно отменить только заявки «на рассмотрении» или «подтверждённые».';
                        }
                    }
                } else {
                    $errors[] = 'Некорректная роль пользователя.';
                }

                if (!$errors && $isTutor && $newStatus === 'approved') {
                    if (tutor_has_time_conflict($pdo, (int)$user['id'], $requestedDatetime, $reqId)) {
                        $errors[] = 'Нельзя подтвердить заявку: на это время уже есть подтверждённое занятие.';
                    }
                }

                if (!$errors) {
                    $upd = $pdo->prepare("
                        UPDATE lesson_requests
                        SET status = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $upd->execute([$newStatus, $reqId]);

                    add_request_status_history($pdo, $reqId, $currentStatus, $newStatus, (int)$user['id'], null);

                    set_flash('success', 'Статус заявки обновлён.');
                    redirect('dashboard.php');
                }
            }
        }
    }
}

$requests = [];

if ($isTutor) {
    $stmt = $pdo->prepare("
        SELECT
            lr.id,
            lr.requested_datetime,
            lr.message,
            lr.status,
            lr.created_at,
            lr.updated_at,
            s.id AS student_id,
            s.full_name AS student_name,
            s.email AS student_email,
            s.avatar_url AS student_avatar
        FROM lesson_requests lr
        INNER JOIN users s ON s.id = lr.student_id
        WHERE lr.tutor_id = ?
        ORDER BY
            CASE lr.status
                WHEN 'pending' THEN 1
                WHEN 'approved' THEN 2
                WHEN 'declined' THEN 3
                WHEN 'completed' THEN 4
                ELSE 5
            END,
            lr.created_at DESC
    ");
    $stmt->execute([(int)$user['id']]);
    $requests = $stmt->fetchAll();

} elseif ($isStudent) {
    $stmt = $pdo->prepare("
        SELECT
            lr.id,
            lr.requested_datetime,
            lr.message,
            lr.status,
            lr.created_at,
            lr.updated_at,
            t.id AS tutor_id,
            t.full_name AS tutor_name,
            t.avatar_url AS tutor_avatar,
            tp.subject
        FROM lesson_requests lr
        INNER JOIN users t ON t.id = lr.tutor_id
        INNER JOIN tutor_profiles tp ON tp.user_id = t.id
        WHERE lr.student_id = ?
        ORDER BY lr.created_at DESC
    ");
    $stmt->execute([(int)$user['id']]);
    $requests = $stmt->fetchAll();
}

function status_badge(string $status): string
{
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

require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top: 18px;">
  <div class="container">

    <?php if ($errors): ?>
      <div class="flash error" style="margin-bottom: 14px;">
        <div>
          <p class="flash-title">Ошибка</p>
          <p class="flash-text" style="margin-top:6px;"><?= e(implode(' ', $errors)) ?></p>
        </div>
      </div>
    <?php endif; ?>

    <div class="grid" style="grid-template-columns: 1fr; gap: 18px;">
      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap: wrap;">
          <div>
            <h1 style="margin:0; font-size: 1.55rem; letter-spacing:-0.2px;">
              <?= $isTutor ? 'Входящие заявки' : 'Мои заявки' ?>
            </h1>
            <div class="tiny" style="margin-top: 6px;">
              <?= $isTutor ? 'Подтверждайте, отклоняйте или отмечайте завершёнными.' : 'Отслеживайте статус записей.' ?>
            </div>
          </div>

          <a class="btn btn-outline btn-sm" href="<?= $base ?>/tutors.php">
            <i class="fa-solid fa-magnifying-glass"></i> Каталог
          </a>
        </div>
      </div>

      <?php if (!$requests): ?>
        <div class="card padded no-hover" style="text-align:center; padding: 28px;">
          <div class="badge badge-primary" style="margin: 0 auto; width: fit-content;">
            <i class="fa-regular fa-calendar-xmark"></i> Пока нет заявок
          </div>
          <div style="height: 10px;"></div>
          <a class="btn btn-primary" href="<?= $base ?>/tutors.php">
            <i class="fa-solid fa-layer-group"></i> Открыть каталог
          </a>
        </div>
      <?php else: ?>

        <div class="grid" style="gap: 12px;">
          <?php foreach ($requests as $r): ?>
            <?php
              $reqId = (int)$r['id'];
              $status = (string)$r['status'];

              $dt = DateTime::createFromFormat('Y-m-d H:i:s', (string)$r['requested_datetime']);
              $dtStr = $dt ? $dt->format('d.m.Y в H:i') : (string)$r['requested_datetime'];

              $createdStr = date('d.m.Y H:i', strtotime((string)$r['created_at']));
              $updatedStr = $r['updated_at'] ? date('d.m.Y H:i', strtotime((string)$r['updated_at'])) : null;
            ?>

            <div class="card padded no-hover">
              <div class="flex align-center justify-between" style="flex-wrap: wrap; gap: 12px;">
                <div class="flex align-center" style="gap: 12px;">
                  <?php if ($isTutor): ?>
                    <div class="avatar" style="width: 44px; height: 44px; border-radius: 16px;">
                      <img src="<?= e($r['student_avatar'] ?: '') ?>"
                           alt="<?= e($r['student_name']) ?>"
                           onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$r['student_name']) ?>&background=E9EEF8&color=1F2A44&size=256';">
                    </div>
                    <div>
                      <div style="font-weight:800;"><?= e($r['student_name']) ?></div>
                      <div class="tiny"><?= e($r['student_email']) ?></div>
                    </div>
                  <?php else: ?>
                    <div class="avatar" style="width: 44px; height: 44px; border-radius: 16px;">
                      <img src="<?= e($r['tutor_avatar'] ?: '') ?>"
                           alt="<?= e($r['tutor_name']) ?>"
                           onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$r['tutor_name']) ?>&background=4361EE&color=fff&size=256';">
                    </div>
                    <div>
                      <div style="font-weight:800;"><?= e($r['tutor_name']) ?></div>
                      <div class="tiny"><?= e($r['subject']) ?></div>
                    </div>
                  <?php endif; ?>
                </div>

                <div style="text-align:right;">
                  <?= status_badge($status) ?>
                  <div class="tiny" style="margin-top:6px;"><?= e($dtStr) ?></div>
                </div>
              </div>

              <?php if (!empty($r['message'])): ?>
                <div style="margin-top: 12px;">
                  <div class="tiny">Комментарий:</div>
                  <div style="margin-top: 6px; color: var(--muted);"><?= e((string)$r['message']) ?></div>
                </div>
              <?php endif; ?>

              <div style="margin-top: 14px;" class="flex" style="flex-wrap:wrap;">
                <a class="btn btn-sm btn-outline" href="<?= $base ?>/request_detail.php?id=<?= $reqId ?>">
                  <i class="fa-solid fa-timeline"></i> История
                </a>

                <?php if ($isTutor && $status === 'pending'): ?>
                  <form method="post" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="request_id" value="<?= $reqId ?>">
                    <input type="hidden" name="new_status" value="approved">
                    <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-check"></i> Подтвердить</button>
                  </form>

                  <form method="post" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="request_id" value="<?= $reqId ?>">
                    <input type="hidden" name="new_status" value="declined">
                    <button class="btn btn-sm btn-danger" type="submit"><i class="fa-solid fa-xmark"></i> Отклонить</button>
                  </form>

                <?php elseif ($isTutor && $status === 'approved'): ?>
                  <form method="post" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="request_id" value="<?= $reqId ?>">
                    <input type="hidden" name="new_status" value="completed">
                    <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-flag-checkered"></i> Завершить</button>
                  </form>

                <?php elseif ($isStudent && in_array($status, ['pending','approved'], true)): ?>
                  <form method="post" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="request_id" value="<?= $reqId ?>">
                    <input type="hidden" name="new_status" value="cancelled">
                    <button class="btn btn-sm btn-outline" type="submit"><i class="fa-solid fa-ban"></i> Отменить</button>
                  </form>
                <?php endif; ?>
              </div>

              <hr class="soft">
              <div class="tiny">Создана: <?= e($createdStr) ?><?= $updatedStr ? ' · Обновлена: ' . e($updatedStr) : '' ?></div>
            </div>
          <?php endforeach; ?>
        </div>

      <?php endif; ?>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>