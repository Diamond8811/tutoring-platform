<?php
// index.php — главная страница (коммерческий лендинг): поиск, избранное (для ученика), популярные репетиторы

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$pageTitle = 'Главная';
$base = defined('BASE_PATH') ? BASE_PATH : '';

$user = current_user($pdo);

/* =========================
   Список предметов для фильтра
   ========================= */
$subjectsStmt = $pdo->query("SELECT DISTINCT subject FROM tutor_profiles ORDER BY subject");
$subjects = $subjectsStmt->fetchAll();

/* =========================
   Избранное (превью на главной для ученика)
   ========================= */
$favPreview = [];
if ($user && $user['role'] === 'student') {
    $stmt = $pdo->prepare("
        SELECT
          u.id,
          u.full_name,
          u.avatar_url,
          tp.subject,
          tp.city,
          tp.headline
        FROM favorites f
        INNER JOIN users u ON u.id = f.tutor_id
        INNER JOIN tutor_profiles tp ON tp.user_id = u.id
        WHERE f.student_id = ?
        ORDER BY f.created_at DESC
        LIMIT 3
    ");
    $stmt->execute([(int)$user['id']]);
    $favPreview = $stmt->fetchAll();
}

/* =========================
   Популярные репетиторы (без GROUP BY проблем)
   ========================= */
$popularStmt = $pdo->query("
    SELECT
      u.id,
      u.full_name,
      u.avatar_url,
      tp.subject,
      tp.headline,
      tp.city,
      tp.price_per_hour,
      tp.experience_years,
      COALESCE(rs.avg_rating, 0) AS avg_rating,
      COALESCE(rs.reviews_count, 0) AS reviews_count
    FROM users u
    INNER JOIN tutor_profiles tp ON tp.user_id = u.id
    LEFT JOIN (
      SELECT tutor_id, AVG(rating) AS avg_rating, COUNT(*) AS reviews_count
      FROM reviews
      GROUP BY tutor_id
    ) rs ON rs.tutor_id = u.id
    WHERE u.role = 'tutor'
    ORDER BY avg_rating DESC, reviews_count DESC, u.full_name ASC
    LIMIT 6
");
$popularTutors = $popularStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<section class="hero">
  <div class="container">
    <div class="hero-wrap">
      <div>
        <h1 class="hero-title">
          Найдите репетитора, с которым будет
          <span style="color: var(--primary);">понятно</span>,
          <span style="color: var(--primary-2);">спокойно</span> и
          <span style="color: var(--mint);">результативно</span>
        </h1>
        <p class="hero-subtitle">
          Подбор по предмету и рейтингу, удобная запись на занятия и быстрый чат — всё в одном сервисе.
        </p>

        <div class="flex" style="flex-wrap: wrap;">
          <span class="badge badge-primary">
            <i class="fa-solid fa-star"></i> Рейтинг и отзывы
          </span>
          <span class="badge badge-success">
            <i class="fa-solid fa-calendar-check"></i> Запись на время
          </span>
          <span class="badge badge-warning">
            <i class="fa-solid fa-message"></i> Сообщения
          </span>
        </div>

        <div style="height: 18px;"></div>

        <div class="hero-panel">
          <form class="searchbar" method="get" action="<?= $base ?>/tutors.php" aria-label="Поиск репетиторов">
            <div class="input-icon">
              <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
              <input
                class="input"
                type="text"
                name="q"
                placeholder="Имя или предмет (например: Математика, Анна)"
                value="<?= e((string)($_GET['q'] ?? '')) ?>"
                style="padding-left: 44px;"
              >
            </div>

            <select class="select" name="subject" aria-label="Фильтр по предмету">
              <option value="">Все предметы</option>
              <?php foreach ($subjects as $s): ?>
                <?php $subj = (string)$s['subject']; ?>
                <option value="<?= e($subj) ?>" <?= (isset($_GET['subject']) && $_GET['subject'] === $subj) ? 'selected' : '' ?>>
                  <?= e($subj) ?>
                </option>
              <?php endforeach; ?>
            </select>

            <div class="form-actions" style="grid-column: 1 / -1; justify-content: flex-end;">
              <button class="btn btn-primary" type="submit">
                <i class="fa-solid fa-magnifying-glass"></i> Найти репетитора
              </button>
            </div>
          </form>
        </div>
      </div>

      <div class="grid grid-2" style="grid-template-columns: 1fr; gap: 14px;">
        <div class="card soft padded">
          <div class="flex align-center justify-between">
            <div>
              <div style="font-weight:800; letter-spacing:-0.2px;">Проверенные профили</div>
              <div class="tiny">Подбор по предмету, городу и формату занятий</div>
            </div>
            <i class="fa-solid fa-shield-halved" style="color: var(--primary); font-size: 1.4rem;"></i>
          </div>
          <hr class="soft">
          <div class="tiny">
            Читайте отзывы, сравнивайте подход и выбирайте преподавателя, который подходит именно вам.
          </div>
        </div>

        <div class="card soft padded">
          <div class="flex align-center justify-between">
            <div>
              <div style="font-weight:800; letter-spacing:-0.2px;">Запись за минуту</div>
              <div class="tiny">Выберите дату — статус будет виден в «Заявках»</div>
            </div>
            <i class="fa-solid fa-bolt" style="color: var(--primary); font-size: 1.4rem;"></i>
          </div>
          <hr class="soft">
          <div class="tiny">
            Репетиторы могут задавать расписание — вы увидите ближайшие доступные слоты прямо на странице профиля.
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php if (!empty($favPreview)): ?>
  <section class="section" style="padding-top: 10px;">
    <div class="container">
      <div class="flex align-center justify-between" style="flex-wrap:wrap;">
        <div>
          <h2 style="margin:0; font-size: 1.35rem; letter-spacing:-0.2px;">Ваше избранное</h2>
          <div class="tiny" style="margin-top:6px;">Быстрый доступ к сохранённым репетиторам</div>
        </div>
        <a class="btn btn-outline" href="<?= $base ?>/favorites.php">
          <i class="fa-regular fa-heart"></i> Открыть всё
        </a>
      </div>

      <div style="height:14px;"></div>

      <div class="grid grid-3">
        <?php foreach ($favPreview as $t): ?>
          <a class="card tutor-card padded" href="<?= $base ?>/tutor_detail.php?id=<?= (int)$t['id'] ?>">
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
                  <span class="badge badge-primary" style="padding:7px 10px;">
                    <i class="fa-solid fa-book"></i> <?= e($t['subject']) ?>
                  </span>
                  <span class="badge" style="padding:7px 10px;">
                    <i class="fa-solid fa-location-dot"></i> <?= e($t['city']) ?>
                  </span>
                </div>
              </div>
            </div>

            <p class="tutor-bio" style="margin-top:10px; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;">
              <?= e($t['headline']) ?>
            </p>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<section class="section">
  <div class="container">
    <div class="flex align-center justify-between" style="flex-wrap: wrap;">
      <div>
        <h2 style="margin:0; font-size: 1.35rem; letter-spacing:-0.2px;">
          Популярные репетиторы
        </h2>
        <div class="tiny" style="margin-top:6px;">
          Подборка по оценкам и отзывам
        </div>
      </div>
      <a class="btn btn-outline" href="<?= $base ?>/tutors.php">
        <i class="fa-solid fa-layer-group"></i> Открыть каталог
      </a>
    </div>

    <div style="height: 16px;"></div>

    <div class="grid grid-3">
      <?php foreach ($popularTutors as $t): ?>
        <?php
          $tutorId = (int)$t['id'];
          $avg = (float)$t['avg_rating'];
          $count = (int)$t['reviews_count'];
        ?>
        <a class="card tutor-card padded" href="<?= $base ?>/tutor_detail.php?id=<?= $tutorId ?>">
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
              </div>
            </div>
          </div>

          <p class="tutor-bio" style="margin-top: 10px; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;">
            <?= e($t['headline']) ?>
          </p>

          <div class="tutor-bottom">
            <div>
              <div style="font-weight:800;">
                <?= $count > 0 ? render_stars($avg) : '<span class="tiny">Пока нет отзывов</span>' ?>
              </div>
              <div class="tiny" style="margin-top: 6px;">
                <?= $count > 0 ? e(number_format($avg, 1, ',', ' ')) . ' · ' . $count . ' отзывов' : '—' ?>
              </div>
            </div>
            <div class="price" style="text-align:right;">
              <?= e(number_format((float)$t['price_per_hour'], 0, ',', ' ')) ?> ₽/час
              <div class="tiny" style="margin-top:6px;">опыт: <?= (int)$t['experience_years'] ?> лет</div>
            </div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>