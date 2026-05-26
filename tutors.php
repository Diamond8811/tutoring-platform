<?php
// tutors.php — каталог репетиторов: расширенные фильтры + сортировка + избранное

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$pageTitle = 'Репетиторы';
$base = defined('BASE_PATH') ? BASE_PATH : '';

$me = current_user($pdo);
$myId = $me ? (int)$me['id'] : 0;
$isStudent = $me && ($me['role'] === 'student');

$errors = [];

/* =========================
   POST: toggle_favorite
   ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = post_param('action');
    if ($action === 'toggle_favorite') {
        if (!$me) {
            set_flash('warning', 'Войдите, чтобы добавлять репетиторов в избранное.');
            redirect('login.php');
        }
        if (!$isStudent) {
            set_flash('warning', 'Избранное доступно только ученикам.');
            redirect('tutors.php');
        }

        $tutorId = (int)($_POST['tutor_id'] ?? 0);
        $redirectTo = (string)($_POST['redirect_to'] ?? ($base . '/tutors.php'));

        if ($tutorId <= 0) {
            set_flash('error', 'Некорректный репетитор.');
            redirect_raw($redirectTo);
        }

        $chk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'tutor' LIMIT 1");
        $chk->execute([$tutorId]);
        if (!$chk->fetch()) {
            set_flash('error', 'Репетитор не найден.');
            redirect_raw($redirectTo);
        }

        $exists = $pdo->prepare("SELECT 1 FROM favorites WHERE student_id = ? AND tutor_id = ? LIMIT 1");
        $exists->execute([$myId, $tutorId]);

        if ($exists->fetch()) {
            $del = $pdo->prepare("DELETE FROM favorites WHERE student_id = ? AND tutor_id = ?");
            $del->execute([$myId, $tutorId]);
            set_flash('info', 'Удалено из избранного.');
        } else {
            $ins = $pdo->prepare("INSERT INTO favorites (student_id, tutor_id) VALUES (?, ?)");
            $ins->execute([$myId, $tutorId]);
            set_flash('success', 'Добавлено в избранное.');
        }

        redirect_raw($redirectTo);
    }
}

/* =========================
   GET filters
   ========================= */
$q = get_param('q', '');
$subject = get_param('subject', '');
$city = get_param('city', '');
$format = get_param('format', '');
$sort = get_param('sort', 'rating_desc');

$priceMinRaw = get_param('price_min', '');
$priceMaxRaw = get_param('price_max', '');
$ratingMinRaw = get_param('rating_min', '');

$priceMin = ($priceMinRaw === '') ? null : (float)$priceMinRaw;
$priceMax = ($priceMaxRaw === '') ? null : (float)$priceMaxRaw;

$ratingMin = null;
if ($ratingMinRaw !== '') {
    $tmp = (int)$ratingMinRaw;
    if ($tmp < 1) $tmp = 1;
    if ($tmp > 5) $tmp = 5;
    $ratingMin = $tmp;
}

$page = (int)get_param('page', '1');
if ($page < 1) $page = 1;

$limit = 9;
$offset = ($page - 1) * $limit;

$qLike = '%' . $q . '%';
$cityLike = '%' . $city . '%';

$subjectsStmt = $pdo->query("SELECT DISTINCT subject FROM tutor_profiles ORDER BY subject");
$subjects = $subjectsStmt->fetchAll();

$orderSql = "avg_rating DESC, reviews_count DESC, u.full_name ASC";
if ($sort === 'price_asc') $orderSql = "tp.price_per_hour ASC, avg_rating DESC";
if ($sort === 'price_desc') $orderSql = "tp.price_per_hour DESC, avg_rating DESC";
if ($sort === 'exp_desc') $orderSql = "tp.experience_years DESC, avg_rating DESC";
if ($sort === 'reviews_desc') $orderSql = "reviews_count DESC, avg_rating DESC";
if ($sort === 'name_asc') $orderSql = "u.full_name ASC";

/* =========================
   COUNT
   ========================= */
$countSql = "
  SELECT COUNT(*) AS cnt
  FROM (
    SELECT u.id
    FROM users u
    INNER JOIN tutor_profiles tp ON tp.user_id = u.id
    LEFT JOIN reviews r ON r.tutor_id = u.id
    WHERE u.role = 'tutor'
      AND (? = '' OR u.full_name LIKE ? OR tp.subject LIKE ? OR tp.headline LIKE ?)
      AND (? = '' OR tp.subject = ?)
      AND (? = '' OR tp.city LIKE ?)
      AND (? = '' OR tp.lessons_format = ?)
      AND (? IS NULL OR tp.price_per_hour >= ?)
      AND (? IS NULL OR tp.price_per_hour <= ?)
    GROUP BY u.id
    HAVING (? IS NULL OR COALESCE(AVG(r.rating),0) >= ?)
  ) x
";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute([
    $q, $qLike, $qLike, $qLike,
    $subject, $subject,
    $city, $cityLike,
    $format, $format,
    $priceMin, $priceMin,
    $priceMax, $priceMax,
    $ratingMin, $ratingMin
]);
$total = (int)($countStmt->fetch()['cnt'] ?? 0);
$totalPages = (int)ceil($total / $limit);

/* =========================
   LIST
   ========================= */
// Исправление: is_favorite через COUNT(f.tutor_id) > 0 (агрегат), чтобы избежать ONLY_FULL_GROUP_BY
$listSql = "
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
    (COUNT(f.tutor_id) > 0) AS is_favorite
  FROM users u
  INNER JOIN tutor_profiles tp ON tp.user_id = u.id
  LEFT JOIN reviews r ON r.tutor_id = u.id
  LEFT JOIN favorites f ON f.tutor_id = u.id AND f.student_id = ?
  WHERE u.role = 'tutor'
    AND (? = '' OR u.full_name LIKE ? OR tp.subject LIKE ? OR tp.headline LIKE ?)
    AND (? = '' OR tp.subject = ?)
    AND (? = '' OR tp.city LIKE ?)
    AND (? = '' OR tp.lessons_format = ?)
    AND (? IS NULL OR tp.price_per_hour >= ?)
    AND (? IS NULL OR tp.price_per_hour <= ?)
  GROUP BY u.id
  HAVING (? IS NULL OR COALESCE(AVG(r.rating),0) >= ?)
  ORDER BY {$orderSql}
  LIMIT {$limit} OFFSET {$offset}
";
$listStmt = $pdo->prepare($listSql);
$listStmt->execute([
    $isStudent ? $myId : 0,
    $q, $qLike, $qLike, $qLike,
    $subject, $subject,
    $city, $cityLike,
    $format, $format,
    $priceMin, $priceMin,
    $priceMax, $priceMax,
    $ratingMin, $ratingMin
]);
$tutors = $listStmt->fetchAll();

function format_label($fmt) {
  if ($fmt === 'online') return 'Онлайн';
  if ($fmt === 'offline') return 'Офлайн';
  return 'Смешанный';
}

function build_query($params) {
  $filtered = [];
  foreach ($params as $k => $v) {
    if ($v === null) continue;
    $filtered[$k] = (string)$v;
  }
  return http_build_query($filtered);
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top: 18px;">
  <div class="container">
    <div class="grid" style="grid-template-columns: 1fr; gap: 18px;">
      <div class="card padded no-hover">
        <div class="flex align-center justify-between" style="flex-wrap: wrap;">
          <div>
            <h1 style="margin:0; font-size: 1.55rem; letter-spacing:-0.2px;">Репетиторы</h1>
            <div class="tiny" style="margin-top: 6px;">
              Найдено: <b><?= (int)$total ?></b> · подберите по предмету, цене, формату и рейтингу
            </div>
          </div>

          <div class="flex" style="flex-wrap: wrap;">
            <a class="btn btn-outline btn-sm" href="<?= $base ?>/tutors.php">
              <i class="fa-solid fa-rotate-left"></i> Сбросить
            </a>
            <?php if ($isStudent): ?>
              <a class="btn btn-primary btn-sm" href="<?= $base ?>/favorites.php">
                <i class="fa-regular fa-heart"></i> Избранное
              </a>
            <?php endif; ?>
          </div>
        </div>

        <div style="height: 14px;"></div>

        <form class="form" method="get" action="">
          <div class="form-row">
            <div class="input-icon">
              <label class="label" for="q">Поиск</label>
              <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
              <input class="input" id="q" name="q" type="text"
                     placeholder="Имя, предмет или ключевые слова..."
                     value="<?= e($q) ?>" style="padding-left:44px;">
            </div>

            <div>
              <label class="label" for="subject">Предмет</label>
              <select class="select" id="subject" name="subject">
                <option value="">Все предметы</option>
                <?php foreach ($subjects as $s): ?>
                  <?php $subj = (string)$s['subject']; ?>
                  <option value="<?= e($subj) ?>" <?= $subject === $subj ? 'selected' : '' ?>>
                    <?= e($subj) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-row">
            <div>
              <label class="label" for="city">Город</label>
              <input class="input" id="city" name="city" type="text" placeholder="Москва"
                     value="<?= e($city) ?>">
            </div>

            <div>
              <label class="label" for="format">Формат</label>
              <select class="select" id="format" name="format">
                <option value="">Любой</option>
                <option value="online"  <?= $format === 'online' ? 'selected' : '' ?>>Онлайн</option>
                <option value="offline" <?= $format === 'offline' ? 'selected' : '' ?>>Офлайн</option>
                <option value="mixed"   <?= $format === 'mixed' ? 'selected' : '' ?>>Смешанный</option>
              </select>
            </div>
          </div>

          <div class="form-row">
            <div>
              <label class="label" for="price_min">Цена от (₽/час)</label>
              <input class="input" id="price_min" name="price_min" type="number" min="0" step="50"
                     value="<?= e($priceMinRaw) ?>" placeholder="1500">
            </div>

            <div>
              <label class="label" for="price_max">Цена до (₽/час)</label>
              <input class="input" id="price_max" name="price_max" type="number" min="0" step="50"
                     value="<?= e($priceMaxRaw) ?>" placeholder="2500">
            </div>
          </div>

          <div class="form-row">
            <div>
              <label class="label" for="rating_min">Рейтинг от</label>
              <select class="select" id="rating_min" name="rating_min">
                <option value="">Любой</option>
                <option value="5" <?= $ratingMinRaw === '5' ? 'selected' : '' ?>>5★</option>
                <option value="4" <?= $ratingMinRaw === '4' ? 'selected' : '' ?>>4★ и выше</option>
                <option value="3" <?= $ratingMinRaw === '3' ? 'selected' : '' ?>>3★ и выше</option>
                <option value="2" <?= $ratingMinRaw === '2' ? 'selected' : '' ?>>2★ и выше</option>
                <option value="1" <?= $ratingMinRaw === '1' ? 'selected' : '' ?>>1★ и выше</option>
              </select>
            </div>

            <div>
              <label class="label" for="sort">Сортировка</label>
              <select class="select" id="sort" name="sort">
                <option value="rating_desc"  <?= $sort === 'rating_desc' ? 'selected' : '' ?>>По рейтингу</option>
                <option value="reviews_desc" <?= $sort === 'reviews_desc' ? 'selected' : '' ?>>По отзывам</option>
                <option value="price_asc"    <?= $sort === 'price_asc' ? 'selected' : '' ?>>Цена: дешевле</option>
                <option value="price_desc"   <?= $sort === 'price_desc' ? 'selected' : '' ?>>Цена: дороже</option>
                <option value="exp_desc"     <?= $sort === 'exp_desc' ? 'selected' : '' ?>>По опыту</option>
                <option value="name_asc"     <?= $sort === 'name_asc' ? 'selected' : '' ?>>По имени</option>
              </select>
            </div>
          </div>

          <div class="form-actions">
            <button class="btn btn-primary" type="submit">
              <i class="fa-solid fa-filter"></i> Применить фильтры
            </button>
          </div>
        </form>
      </div>

      <?php if (!$tutors): ?>
        <div class="card padded no-hover" style="text-align:center; padding: 28px;">
          <div class="badge badge-primary" style="margin: 0 auto; width: fit-content;">
            <i class="fa-regular fa-face-meh"></i> Ничего не найдено
          </div>
          <h2 style="margin: 12px 0 6px; font-size: 1.2rem; letter-spacing:-0.2px;">Попробуйте изменить фильтры</h2>
          <div class="tiny">Уберите ограничения или измените запрос.</div>
          <div style="height: 14px;"></div>
          <a class="btn btn-outline" href="<?= $base ?>/tutors.php">
            <i class="fa-solid fa-rotate-left"></i> Сбросить
          </a>
        </div>
      <?php else: ?>

        <div class="grid grid-3">
          <?php foreach ($tutors as $t): ?>
            <?php
              $tutorId = (int)$t['id'];
              $avg = (float)$t['avg_rating'];
              $count = (int)$t['reviews_count'];
              $price = (float)$t['price_per_hour'];
              $exp = (int)$t['experience_years'];
              $fmt = (string)$t['lessons_format'];
              $isFav = $isStudent && ((int)$t['is_favorite'] === 1);
              $href = $base . '/tutor_detail.php?id=' . $tutorId;
            ?>

            <div class="card tutor-card padded click-card js-card" tabindex="0" role="link" data-href="<?= e($href) ?>">
              <?php if ($isStudent): ?>
                <form class="fav-form" method="post" action="">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_favorite">
                  <input type="hidden" name="tutor_id" value="<?= $tutorId ?>">
                  <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? ($base . '/tutors.php')) ?>">
                  <button type="submit" class="icon-btn <?= $isFav ? 'active' : '' ?>" aria-label="В избранное" title="Избранное">
                    <i class="<?= $isFav ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i>
                  </button>
                </form>
              <?php endif; ?>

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
                <a class="btn btn-outline btn-sm" href="<?= e($href) ?>" onclick="event.stopPropagation();">
                  Подробнее <i class="fa-solid fa-arrow-right" style="margin-left:6px;"></i>
                </a>
              </div>
            </div>

          <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
          <?php
            $prev = $page - 1;
            $next = $page + 1;

            $baseParams = [
              'q' => $q,
              'subject' => $subject,
              'city' => $city,
              'format' => $format,
              'price_min' => $priceMinRaw,
              'price_max' => $priceMaxRaw,
              'rating_min' => $ratingMinRaw,
              'sort' => $sort
            ];
          ?>
          <div class="card padded no-hover" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
            <div class="tiny">Страница <b><?= (int)$page ?></b> из <b><?= (int)$totalPages ?></b></div>

            <div class="flex" style="flex-wrap: wrap;">
              <a class="btn btn-outline btn-sm <?= $page <= 1 ? 'disabled' : '' ?>"
                 href="<?= $page <= 1 ? '#' : ($base . '/tutors.php?' . build_query($baseParams + ['page' => $prev])) ?>"
                 onclick="<?= $page <= 1 ? 'return false;' : '' ?>">
                <i class="fa-solid fa-chevron-left"></i> Назад
              </a>

              <a class="btn btn-outline btn-sm <?= $page >= $totalPages ? 'disabled' : '' ?>"
                 href="<?= $page >= $totalPages ? '#' : ($base . '/tutors.php?' . build_query($baseParams + ['page' => $next])) ?>"
                 onclick="<?= $page >= $totalPages ? 'return false;' : '' ?>">
                Вперёд <i class="fa-solid fa-chevron-right"></i>
              </a>
            </div>
          </div>
          <style>.btn.disabled{opacity:.55;pointer-events:none;}</style>
        <?php endif; ?>

      <?php endif; ?>
    </div>
  </div>
</section>

<script>
  (function () {
    const cards = document.querySelectorAll('.js-card');
    cards.forEach(card => {
      const href = card.getAttribute('data-href');
      if (!href) return;

      card.addEventListener('click', (e) => {
        const insideInteractive = e.target.closest('a, button, form, input, textarea, select, label');
        if (insideInteractive) return;
        window.location.href = href;
      });

      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          const insideInteractive = e.target.closest('a, button, form, input, textarea, select, label');
          if (insideInteractive) return;
          e.preventDefault();
          window.location.href = href;
        }
      });

      const favBtn = card.querySelector('.fav-form button');
      if (favBtn) {
        favBtn.addEventListener('click', (e) => e.stopPropagation());
      }
    });
  })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>