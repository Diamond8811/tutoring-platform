<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$pageTitle = 'Вход';
$base = defined('BASE_PATH') ? BASE_PATH : '';

if (is_logged_in()) {
    set_flash('info', 'Вы уже авторизованы.');
    redirect('index.php');
}

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    cleanup_login_attempts($pdo);

    $ip = client_ip();
    $limitInfo = login_rate_limit_info($pdo, $ip);

    if (!empty($limitInfo['blocked'])) {
        $sec = (int)$limitInfo['retry_after'];
        $min = (int)ceil($sec / 60);
        $errors[] = "Слишком много попыток входа. Попробуйте снова через {$min} мин.";
    } else {
        $email = post_param('email');
        $password = (string)($_POST['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Введите корректный email.';
        if ($password === '') $errors[] = 'Введите пароль.';

        if (!$errors) {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            $ok = ($user && password_verify($password, $user['password_hash']));
            record_login_attempt($pdo, $ip, $email, $ok);

            if (!$ok) {
                $errors[] = 'Неверный email или пароль.';
            } else {
                if ((int)($user['is_active'] ?? 1) !== 1) {
                    $errors[] = 'Аккаунт заблокирован. Обратитесь в поддержку.';
                } else {
                    $_SESSION['user_id'] = (int)$user['id'];
                    set_flash('success', 'Вы успешно вошли в систему.');
                    redirect('index.php');
                }
            }
        } else {
            record_login_attempt($pdo, $ip, $email, false);
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="container">
    <div class="grid" style="grid-template-columns: 1fr; gap: 18px; max-width: 560px; margin: 0 auto;">
      <div class="card padded">
        <div class="flex align-center justify-between" style="flex-wrap: wrap;">
          <div>
            <h1 style="margin:0; font-size: 1.6rem; letter-spacing:-0.2px;">Вход</h1>
            <div class="tiny" style="margin-top: 6px;">Войдите, чтобы записываться на занятия и писать сообщения</div>
          </div>
          <a class="btn btn-outline btn-sm" href="<?= $base ?>/register.php">
            <i class="fa-solid fa-user-plus"></i> Регистрация
          </a>
        </div>

        <?php if ($errors): ?>
          <div style="height: 14px;"></div>
          <div class="flash error">
            <div>
              <p class="flash-title">Не удалось войти</p>
              <p class="flash-text" style="margin-top:6px;"><?= e(implode(' ', $errors)) ?></p>
            </div>
          </div>
        <?php endif; ?>

        <div style="height: 16px;"></div>

        <form class="form" method="post" action="">
          <?= csrf_field() ?>

          <div>
            <label class="label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" value="<?= e($email) ?>" required>
          </div>

          <div>
            <label class="label" for="password">Пароль</label>
            <input class="input" id="password" name="password" type="password" required>
          </div>

          <div class="form-actions" style="justify-content: space-between;">
            <a class="btn btn-outline" href="<?= $base ?>/index.php">На главную</a>
            <button class="btn btn-primary" type="submit">
              <i class="fa-solid fa-right-to-bracket"></i> Войти
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>