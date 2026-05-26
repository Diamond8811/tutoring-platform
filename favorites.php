<?php
// favorites.php — избранные репетиторы (только для ученика)

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

require_login();

$pageTitle = 'Избранное';
$base = defined('BASE_PATH') ? BASE_PATH : '';

$me = current_user($pdo);
if (!$me || $me['role'] !== 'student') {
    set_flash('warning', 'Раздел «Избранное» доступен только ученикам.');
    redirect('index.php');
}

$myId = (int)$me['id'];
$errors = [];

// POST: remove favorite
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = post_param('action');
    if ($action === 'remove') {
        $tutorId = (int)($_POST['tutor_id'] ?? 0);
        if ($tutorId > 0) {
            $del = $pdo->prepare("DELETE FROM favorites WHERE student_id = ? AND tutor_id = ?");
            $del->execute([$myId, $tutorId]);
            set_flash('info', 'Удалено из избранного.');
            redirect('favorites.php');
        }
    }
}

// список избранных
// Исправление: f.created_at -> MAX(f.created_at), чтобы пройти ONLY_FULL_GROUP_BY
$stmt = $pdo->prepare("
  SELECT
    u.id,
    u.full_name,
    u.avatar_url,
    tp.subject,
    tp.headline,
    tp.city,
    tp.price_per_hour,
    tp.experience_years,
    tp.lessons_format,
    COALESCE(AVG(r.rating), 0) AS avg_rating,
    COUNT(r.id) AS reviews_count,
    MAX(f.created_at) AS favorited_at
  FROM favorites f
  INNER JOIN users u ON u.id = f.tutor_id
  INNER JOIN tutor_profiles tp ON tp.user_id = u.id
  LEFT JOIN reviews r ON r.tutor_id = u.id
  WHERE f.student_id = ?
  GROUP BY u.id
  ORDER BY favorited_at DESC
");
$stmt->execute([$myId]);
$favs = $stmt->fetchAll();

function format_label($fmt) {
  if ($fmt === 'online') return 'Онлайн';
  if ($fmt === 'offline') return 'Офлайн';
  return 'Смешанный';
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top: 18px;">
  <div class="container">
    <div class="grid" style="grid-template-columns: 1fr; gap: 18px;">

      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap:wrap;">
          <div>
            <h1 style="margin:0; font-size: 1.55rem; letter-spacing:-0.2px;">Избранное</h1>
            <div class="tiny" style="margin-top: 6px;">Ваши сохранённые репетиторы — чтобы быстро вернуться и записаться.</div>
          </div>
          <a class="btn btn-outline btn-sm" href="<?= $base ?>/tutors.php">
            <i class="fa-solid fa-magnifying-glass"></i> Каталог
          </a>
        </div>
      </div>

      <?php if (!$favs): ?>
        <div class="card padded no-hover" style="text-align:center; padding: 28px;">
          <div class="badge badge-primary" style="margin: 0 auto; width: fit-content;">
            <i class="fa-regular fa-heart"></i> Пока пусто
          </div>
          <h2 style="margin: 12px 0 6px; font-size: 1.2rem; letter-spacing:-0.2px;">Добавьте репетиторов в избранное</h2>
          <div class="tiny">Откройте каталог и нажмите на сердечко в карточке.</div>
          <div style="height: 14px;"></div>
          <a class="btn btn-primary" href="<?= $base ?>/tutors.php">
            <i class="fa-solid fa-layer-group"></i> Перейти в каталог
          </a>
        </div>
      <?php else: ?>

        <div class="grid grid-3">
          <?php foreach ($favs as $t): ?>
            <?php
              $tutorId = (int)$t['id'];
              $avg = (float)$t['avg_rating'];
              $count = (int)$t['reviews_count'];
              $price = (float)$t['price_per_hour'];
              $exp = (int)$t['experience_years'];
              $fmt = (string)$t['lessons_format'];
              $href = $base . '/tutor_detail.php?id=' . $tutorId;
            ?>
            <div class="card tutor-card padded no-hover">
              <form class="fav-form" method="post" action="" style="position:absolute; top:14px; right:14px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="tutor_id" value="<?= $tutorId ?>">
                <button type="submit" class="icon-btn active" title="Удалить из избранного" aria-label="Удалить">
                  <i class="fa-solid fa-heart"></i>
                </button>
              </form>

              <div class="tutor-top">
                <div class="tutor-photo">
                  <img
                    src="<?= e($t['avatar_url'] ?: '') ?>"
                    alt="<?= e($t['full_name']) ?>"
                    onerror="this.src='https://ui-avatars.com/api/?name=<?= urlencode((string)$t['full_name']) ?>&background=4361EE&color=fff&size=256';"
                  >
                </div>

                <div style="min-width:0;">
                  <p class="tutor-name" style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                    <?= e($t['full_name']) ?>
                  </p>

                  <div class="tutor-meta">
                    <span class="badge badge-primary" style="padding: 7px 10px;">
                      <i class="fa-solid fa-book"></i> <?= e($t['subject']) ?>
                    </span>
                    <span class="badge" style="padding: 7px 10px;">
                      <i class="fa-solid fa-location-dot"></i> <?= e($t['city']) ?>
                    </span>
                    <span class="badge" style="padding: 7px 10px;">
                      <i class="fa-solid fa-video"></i> <?= e(format_label($fmt)) ?>
                    </span>
                  </div>
                </div>
              </div>

              <p class="tutor-bio" style="display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;">
                <?= e($t['headline']) ?>
              </p>

              <div class="tutor-bottom">
                <div>
                  <div style="font-weight:800;">
                    <?= $count > 0 ? render_stars($avg) : '<span class="tiny">Пока нет отзывов</span>' ?>
                  </div>
                  <div class="tiny" style="margin-top:6px;">
                    <?= $count > 0 ? e(number_format($avg, 1, ',', ' ')) . ' · ' . $count . ' отзывов' : '—' ?>
                  </div>
                </div>

                <div class="price" style="text-align:right;">
                  <?= e(number_format($price, 0, ',', ' ')) ?> ₽/час
                  <div class="tiny" style="margin-top:6px;">опыт: <?= e((string)$exp) ?> лет</div>
                </div>
              </div>

              <div style="margin-top: 12px;">
                <a class="btn btn-outline btn-sm" href="<?= e($href) ?>">Открыть профиль</a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

      <?php endif; ?>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>