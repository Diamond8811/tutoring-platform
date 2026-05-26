<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$pageTitle = 'Регистрация';

if (is_logged_in()) {
    set_flash('info', 'Вы уже авторизованы.');
    redirect('index.php');
}

$errors = [];
$role = 'student';

$full_name = '';
$email = '';
$password = '';
$password2 = '';

$subject = '';
$city = '';
$price_per_hour = '';
$experience_years = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $role = post_param('role', 'student');
    $full_name = post_param('full_name');
    $email = post_param('email');
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password2'] ?? '');

    $subject = post_param('subject');
    $city = post_param('city');
    $price_per_hour = post_param('price_per_hour');
    $experience_years = post_param('experience_years');

    if (!in_array($role, ['tutor', 'student'], true)) $errors[] = 'Некорректная роль пользователя.';
    if (mb_strlen($full_name) < 3) $errors[] = 'Укажите имя и фамилию (минимум 3 символа).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Введите корректный email.';
    if (strlen($password) < 6) $errors[] = 'Пароль должен быть не короче 6 символов.';
    if ($password !== $password2) $errors[] = 'Пароли не совпадают.';

    if ($role === 'tutor') {
        if (mb_strlen($subject) < 2) $errors[] = 'Для репетитора нужно указать предмет.';
        if (mb_strlen($city) < 2) $errors[] = 'Для репетитора нужно указать город.';

        if ($price_per_hour !== '' && (!is_numeric($price_per_hour) || (float)$price_per_hour < 0)) {
            $errors[] = 'Цена за час должна быть числом (не меньше 0).';
        }
        if ($experience_years !== '' && (!ctype_digit((string)$experience_years) || (int)$experience_years > 60)) {
            $errors[] = 'Опыт должен быть числом (0–60).';
        }
    }

    if (!$errors) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $errors[] = 'Пользователь с таким email уже зарегистрирован.';
        } else {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            $avatar_url = 'https://ui-avatars.com/api/?name=' . rawurlencode($full_name) . '&background=4361EE&color=fff&size=256';

            try {
                $pdo->beginTransaction();

                $ins = $pdo->prepare("
                    INSERT INTO users (role, full_name, email, password_hash, avatar_url)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $ins->execute([$role, $full_name, $email, $password_hash, $avatar_url]);
                $newUserId = (int)$pdo->lastInsertId();

                if ($role === 'tutor') {
                    $price = ($price_per_hour === '') ? 0 : (float)$price_per_hour;
                    $exp = ($experience_years === '') ? 0 : (int)$experience_years;

                    $headline = 'Индивидуальные занятия с понятным планом и измеримым прогрессом';
                    $bio = 'Помогаю системно разобраться в теме и улучшить результаты. '
                         . 'Подберу формат и темп под вашу цель: экзамены, повышение успеваемости или развитие навыка.';

                    $insP = $pdo->prepare("
                        INSERT INTO tutor_profiles
                          (user_id, subject, headline, bio, city, price_per_hour, experience_years, education, lessons_format, updated_at)
                        VALUES
                          (?, ?, ?, ?, ?, ?, ?, NULL, 'mixed', NOW())
                    ");
                    $insP->execute([$newUserId, $subject, $headline, $bio, $city, $price, $exp]);
                }

                $pdo->commit();

                $_SESSION['user_id'] = $newUserId;
                set_flash('success', 'Аккаунт создан! Добро пожаловать.');
                redirect('profile.php');
            } catch (Throwable $e) {
                $pdo->rollBack();
                $errors[] = 'Не удалось создать аккаунт. Попробуйте ещё раз.';
            }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
$base = defined('BASE_PATH') ? BASE_PATH : '';
?>

<section class="section">
  <div class="container">
    <div class="grid" style="grid-template-columns: 1fr; gap: 18px; max-width: 760px; margin: 0 auto;">
      <div class="card padded">
        <div class="flex align-center justify-between" style="flex-wrap: wrap;">
          <div>
            <h1 style="margin:0; font-size: 1.6rem; letter-spacing:-0.2px;">Регистрация</h1>
            <div class="tiny" style="margin-top: 6px;">Создайте аккаунт ученика или репетитора</div>
          </div>
          <a class="btn btn-outline btn-sm" href="<?= $base ?>/login.php">
            <i class="fa-solid fa-right-to-bracket"></i> Уже есть аккаунт
          </a>
        </div>

        <?php if ($errors): ?>
          <div style="height: 14px;"></div>
          <div class="flash error">
            <div>
              <p class="flash-title">Проверьте данные</p>
              <p class="flash-text" style="margin-top:6px;"><?= e(implode(' ', $errors)) ?></p>
            </div>
          </div>
        <?php endif; ?>

        <div style="height: 16px;"></div>

        <form class="form" method="post" action="">
          <?= csrf_field() ?>

          <div class="form-row">
            <div>
              <label class="label" for="full_name">Имя и фамилия</label>
              <input class="input" id="full_name" name="full_name" type="text" placeholder="Например, Анна Морозова"
                     value="<?= e($full_name) ?>" required>
            </div>

            <div>
              <label class="label" for="email">Email</label>
              <input class="input" id="email" name="email" type="email" placeholder="name@example.com"
                     value="<?= e($email) ?>" required>
            </div>
          </div>

          <div class="form-row">
            <div>
              <label class="label" for="password">Пароль</label>
              <input class="input" id="password" name="password" type="password" placeholder="Минимум 6 символов" required>
            </div>

            <div>
              <label class="label" for="password2">Повторите пароль</label>
              <input class="input" id="password2" name="password2" type="password" placeholder="Повторите пароль" required>
            </div>
          </div>

          <div class="card padded soft" style="border-radius: 18px;">
            <div class="flex align-center justify-between" style="flex-wrap: wrap;">
              <div>
                <div style="font-weight: 800; letter-spacing:-0.2px;">Роль</div>
                <div class="tiny" style="margin-top: 4px;">Выберите сценарий использования</div>
              </div>
              <span class="badge badge-primary"><i class="fa-solid fa-user-check"></i> 2 роли</span>
            </div>

            <div style="height: 12px;"></div>

            <div class="flex" style="flex-wrap: wrap;">
              <label class="btn btn-sm <?= $role === 'student' ? 'btn-primary' : 'btn-outline' ?>" style="cursor:pointer;">
                <input type="radio" name="role" value="student" <?= $role === 'student' ? 'checked' : '' ?>
                       style="position:absolute; opacity:0; pointer-events:none;">
                <i class="fa-solid fa-graduation-cap"></i> Я ученик
              </label>

              <label class="btn btn-sm <?= $role === 'tutor' ? 'btn-primary' : 'btn-outline' ?>" style="cursor:pointer;">
                <input type="radio" name="role" value="tutor" <?= $role === 'tutor' ? 'checked' : '' ?>
                       style="position:absolute; opacity:0; pointer-events:none;">
                <i class="fa-solid fa-chalkboard-user"></i> Я репетитор
              </label>
            </div>

            <div id="tutorFields" style="margin-top: 14px; display: <?= $role === 'tutor' ? 'block' : 'none' ?>;">
              <hr class="soft">

              <div class="form-row">
                <div>
                  <label class="label" for="subject">Предмет</label>
                  <input class="input" id="subject" name="subject" type="text" placeholder="Математика, Английский..."
                         value="<?= e($subject) ?>">
                </div>

                <div>
                  <label class="label" for="city">Город</label>
                  <input class="input" id="city" name="city" type="text" placeholder="Москва"
                         value="<?= e($city) ?>">
                </div>
              </div>

              <div class="form-row">
                <div>
                  <label class="label" for="price_per_hour">Цена за час (₽)</label>
                  <input class="input" id="price_per_hour" name="price_per_hour" type="number" min="0" step="50"
                         placeholder="1800" value="<?= e($price_per_hour) ?>">
                </div>

                <div>
                  <label class="label" for="experience_years">Опыт (лет)</label>
                  <input class="input" id="experience_years" name="experience_years" type="number" min="0" max="60" step="1"
                         placeholder="5" value="<?= e($experience_years) ?>">
                </div>
              </div>
            </div>
          </div>

          <div class="form-actions">
            <button class="btn btn-primary" type="submit">
              <i class="fa-solid fa-user-plus"></i> Создать аккаунт
            </button>
            <a class="btn btn-outline" href="<?= $base ?>/index.php">На главную</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</section>

<script>
  (function () {
    const tutorFields = document.getElementById('tutorFields');
    const roleInputs = document.querySelectorAll('input[name="role"]');
    const subject = document.getElementById('subject');
    const city = document.getElementById('city');

    function update() {
      const checked = document.querySelector('input[name="role"]:checked');
      const isTutor = checked && checked.value === 'tutor';
      tutorFields.style.display = isTutor ? 'block' : 'none';
      if (subject) subject.required = !!isTutor;
      if (city) city.required = !!isTutor;

      document.querySelectorAll('label.btn').forEach(l => {
        const input = l.querySelector('input[type="radio"]');
        if (!input) return;
        l.classList.remove('btn-primary');
        l.classList.add('btn-outline');
        if (input.checked) {
          l.classList.remove('btn-outline');
          l.classList.add('btn-primary');
        }
      });
    }

    roleInputs.forEach(i => i.addEventListener('change', update));
    update();
  })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>