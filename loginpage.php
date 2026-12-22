<?php
session_start();
include 'db.php';

$error_message   = '';
$lockout_duration = 300; // 5 minutes

if (!isset($_SESSION['login_attempts']))    { $_SESSION['login_attempts']    = 0; }
if (!isset($_SESSION['last_attempt_time'])) { $_SESSION['last_attempt_time'] = 0; }

$elapsed = time() - $_SESSION['last_attempt_time'];
if ($_SESSION['login_attempts'] >= 5 && $elapsed >= $lockout_duration) {
    $_SESSION['login_attempts']    = 0;
    $_SESSION['last_attempt_time'] = 0;
}

$remaining_seconds = 0;
if ($_SESSION['login_attempts'] >= 5) {
    $remaining_seconds = max(0, $lockout_duration - $elapsed);
}

if ($remaining_seconds == 0 && isset($_POST['username'], $_POST['password'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    $query = "SELECT * FROM users WHERE username = ?";
    $stmt  = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "s", $username);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($row = mysqli_fetch_assoc($result)) {
        if (password_verify($password, $row['password'])) {
            session_regenerate_id(true);
            $_SESSION['loggedin']        = true;
            $_SESSION['username']        = $row['username'];
            $_SESSION['role']            = $row['role'];
            $_SESSION['login_attempts']  = 0;

            if (isset($_POST['remember'])) {
                setcookie('remembered_username', $username, time() + (86400 * 30), "/", "", false, true);
            } else {
                setcookie('remembered_username', '', time() - 3600, "/");
            }

            switch ($_SESSION['role']) {
                case 'owner':     header("Location: index.php");  break;
                case 'staff':     header("Location: orders.php"); break;
                case 'accountant':header("Location: sales.php");  break;
                default:
                    $error_message = "Unauthorized role.";
                    session_destroy();
                    break;
            }
            exit;
        } else {
            $_SESSION['login_attempts']++;
            $_SESSION['last_attempt_time'] = time();
            $error_message = 'Incorrect password.';
        }
    } else {
        $_SESSION['login_attempts']++;
        $_SESSION['last_attempt_time'] = time();
        $error_message = 'User not found.';
    }
    mysqli_stmt_close($stmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kapé Bella — Staff Login</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,900;1,700&family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root {
      --espresso:  #2C1810;
      --mahogany:  #7E524E;
      --caramel:   #C4854A;
      --cream:     #F5ECD7;
      --cream-dim: rgba(245,236,215,0.5);
      --r:         10px;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Be Vietnam Pro', sans-serif;
      min-height: 100vh;
      display: flex;
      color: var(--cream);
      overflow: hidden;
      position: relative;
    }

    /* ── BACKGROUND IMAGE with dark overlay ── */
    .bg-layer {
      position: fixed; inset: 0; z-index: 0;
      background: url('images/background.jpg') no-repeat center center;
      background-size: cover;
      filter: brightness(0.35) saturate(60%);
    }
    /* Extra dark vignette on right side so form is legible */
    .bg-vignette {
      position: fixed; inset: 0; z-index: 1;
      background: linear-gradient(
        105deg,
        rgba(20,8,4,0.1)  0%,
        rgba(20,8,4,0.3)  40%,
        rgba(20,8,4,0.82) 65%,
        rgba(20,8,4,0.95) 100%
      );
    }

    /* ── LAYOUT ── */
    .login-left {
      flex: 1;
      display: flex;
      flex-direction: column;
      justify-content: center;
      padding: 60px 72px;
      position: relative;
      z-index: 10;
    }
    .login-right {
      width: 480px;
      flex-shrink: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 48px 56px;
      position: relative;
      z-index: 10;
      background: rgba(20,8,4,0.6);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      border-left: 1px solid rgba(196,133,74,0.18);
    }
    @media (max-width: 860px) {
      .login-left  { display: none; }
      .login-right { width: 100%; border-left: none; }
    }

    /* ── LEFT SIDE ── */
    .brand-hero { max-width: 440px; }

    .brand-logo-wrap {
      display: flex; align-items: center; gap: 14px; margin-bottom: 36px;
    }
    .brand-logo {
      height: 54px;
      width: 80px;
      border-radius: 8px;
      border: 2px solid var(--caramel);
      object-fit: cover;
      object-position: center;
      display: block;
    }
    .brand-name-wrap { display: flex; flex-direction: column; gap: 2px; }
    .brand-name {
      font-family: 'Playfair Display', serif;
      font-size: 1.1rem; font-weight: 700;
      color: var(--cream); line-height: 1;
    }
    .brand-sub {
      font-size: 0.62rem; color: var(--caramel);
      letter-spacing: 0.14em; text-transform: uppercase;
    }

    .brand-hero h1 {
      font-family: 'Playfair Display', serif;
      font-size: clamp(2.4rem, 4.2vw, 3.4rem);
      font-weight: 900;
      line-height: 1.1;
      margin-bottom: 18px;
    }
    .brand-hero h1 em {
      font-style: italic;
      color: var(--caramel);
    }
    .deco-line {
      width: 48px; height: 3px;
      background: var(--caramel);
      border-radius: 2px;
      margin-bottom: 24px;
    }
    .brand-tagline {
      font-size: 0.88rem;
      color: var(--cream-dim);
      line-height: 1.75;
      font-weight: 300;
      max-width: 340px;
    }

    /* ── FORM SIDE ── */
    .login-form-wrap { width: 100%; max-width: 360px; }

    .form-heading {
      font-family: 'Playfair Display', serif;
      font-size: 1.75rem;
      font-weight: 700;
      color: var(--cream);
      margin-bottom: 6px;
    }
    .form-sub {
      font-size: 0.8rem;
      color: var(--cream-dim);
      margin-bottom: 34px;
    }

    .field-wrap { margin-bottom: 20px; }
    .field-label {
      display: block;
      font-size: 0.68rem;
      font-weight: 600;
      letter-spacing: 0.1em;
      text-transform: uppercase;
      color: var(--caramel);
      margin-bottom: 7px;
    }
    .field-input {
      width: 100%;
      padding: 12px 15px;
      background: rgba(44,24,16,0.6);
      border: 1px solid rgba(196,133,74,0.28);
      border-radius: var(--r);
      color: var(--cream);
      font-size: 0.9rem;
      font-family: 'Be Vietnam Pro', sans-serif;
      outline: none;
      transition: border-color 0.2s, box-shadow 0.2s;
    }
    .field-input::placeholder { color: rgba(245,236,215,0.22); }
    .field-input:focus {
      border-color: var(--caramel);
      box-shadow: 0 0 0 3px rgba(196,133,74,0.12);
    }
    .field-input:disabled { opacity: 0.45; cursor: not-allowed; }

    .remember-row {
      display: flex; align-items: center; gap: 9px; margin-bottom: 26px;
    }
    .remember-row input[type="checkbox"] {
      appearance: none; width: 16px; height: 16px;
      border: 2px solid rgba(196,133,74,0.4);
      border-radius: 4px; cursor: pointer; flex-shrink: 0;
      position: relative; transition: background 0.2s, border-color 0.2s;
    }
    .remember-row input[type="checkbox"]:checked {
      background: var(--caramel); border-color: var(--caramel);
    }
    .remember-row input[type="checkbox"]:checked::after {
      content: ''; position: absolute; top: 1px; left: 4px;
      width: 4px; height: 8px; border: solid var(--espresso);
      border-width: 0 2px 2px 0; transform: rotate(45deg);
    }
    .remember-row label {
      font-size: 0.8rem; color: var(--cream-dim); cursor: pointer; user-select: none;
    }

    .btn-login {
      width: 100%; padding: 13px;
      background: linear-gradient(135deg, var(--caramel), #a8612e);
      color: var(--espresso);
      border: none; border-radius: var(--r);
      font-family: 'Be Vietnam Pro', sans-serif;
      font-weight: 700; font-size: 0.94rem;
      letter-spacing: 0.04em; cursor: pointer;
      transition: opacity 0.2s, transform 0.1s;
      box-shadow: 0 4px 18px rgba(196,133,74,0.28);
    }
    .btn-login:hover  { opacity: 0.88; }
    .btn-login:active { transform: scale(0.98); }
    .btn-login:disabled { opacity: 0.4; cursor: not-allowed; }

    /* Messages */
    .error-msg {
      background: rgba(200,80,80,0.12); border: 1px solid rgba(200,80,80,0.3);
      color: #f5a0a0; padding: 11px 14px; border-radius: var(--r);
      font-size: 0.82rem; margin-bottom: 20px; font-weight: 500;
    }
    .lockout-msg {
      background: rgba(255,180,0,0.1); border: 1px solid rgba(255,180,0,0.25);
      color: #ffc55a; padding: 11px 14px; border-radius: var(--r);
      font-size: 0.82rem; margin-bottom: 20px;
    }

    .divider {
      height: 1px;
      background: linear-gradient(90deg, transparent, rgba(196,133,74,0.2), transparent);
      margin: 24px 0;
    }

    .kiosk-link {
      display: block; text-align: center;
      font-size: 0.75rem; color: rgba(245,236,215,0.28);
      text-decoration: none;
      transition: color 0.2s;
    }
    .kiosk-link:hover { color: var(--caramel); }

    /* Bottom badge */
    .system-badge {
      margin-top: 28px;
      display: flex; align-items: center; gap: 8px;
      padding: 8px 14px;
      background: rgba(196,133,74,0.07);
      border: 1px solid rgba(196,133,74,0.15);
      border-radius: 20px;
      width: fit-content;
    }
    .system-badge .dot {
      width: 6px; height: 6px; border-radius: 50%;
      background: var(--caramel); opacity: 0.7;
    }
    .system-badge span {
      font-size: 0.7rem; color: rgba(245,236,215,0.35);
      letter-spacing: 0.06em;
    }
  </style>
</head>
<body>

  <!-- BACKGROUND -->
  <div class="bg-layer"></div>
  <div class="bg-vignette"></div>

  <!-- LEFT BRANDING -->
  <div class="login-left">
    <div class="brand-hero">
      <div class="brand-logo-wrap">
        <img src="kapebellalogosystem.png" alt="Kapé Bella" class="brand-logo">
        <div class="brand-name-wrap">
          <span class="brand-name">Kapé Bella</span>
          <span class="brand-sub">Concentrated Coffee Blends</span>
        </div>
      </div>

      <h1>Your Coffee<br><em>Business,</em><br>All in One Place.</h1>
      <div class="deco-line"></div>
      <p class="brand-tagline">
        Track inventory, manage customer orders, and view sales — secured and streamlined for your team.
      </p>

      <div class="system-badge">
        <div class="dot"></div>
        <span>Internal Staff Access Only</span>
      </div>
    </div>
  </div>

  <!-- RIGHT FORM -->
  <div class="login-right">
    <div class="login-form-wrap">
      <p class="form-heading">Welcome back</p>
      <p class="form-sub">Sign in to continue to your dashboard.</p>

      <?php if ($remaining_seconds > 0): ?>
        <div class="lockout-msg" id="lockout-msg">
          ⏳ Too many failed attempts. Please wait <strong id="lockout-timer"><?= $remaining_seconds ?>s</strong>.
        </div>
      <?php endif; ?>

      <?php if (!empty($error_message)): ?>
        <div class="error-msg">⚠ <?= htmlspecialchars($error_message) ?></div>
      <?php endif; ?>

      <form method="POST" action="loginpage.php">
        <div class="field-wrap">
          <label class="field-label" for="username">Username</label>
          <input type="text" id="username" name="username" class="field-input"
                 placeholder="Enter your username"
                 autocomplete="username" required
                 value="<?= isset($_COOKIE['remembered_username']) ? htmlspecialchars($_COOKIE['remembered_username']) : '' ?>"
                 <?= $remaining_seconds > 0 ? 'disabled' : '' ?>>
        </div>
        <div class="field-wrap">
          <label class="field-label" for="password">Password</label>
          <input type="password" id="password" name="password" class="field-input"
                 placeholder="Enter your password"
                 autocomplete="current-password" required
                 <?= $remaining_seconds > 0 ? 'disabled' : '' ?>>
        </div>
        <div class="remember-row">
          <input type="checkbox" name="remember" id="remember"
                 <?= isset($_COOKIE['remembered_username']) ? 'checked' : '' ?>>
          <label for="remember">Remember my username</label>
        </div>
        <button type="submit" class="btn-login" <?= $remaining_seconds > 0 ? 'disabled' : '' ?>>
          Sign In →
        </button>
      </form>

      <div class="divider"></div>
      <a href="kiosk.php" class="kiosk-link">← View Customer Kiosk</a>
    </div>
  </div>

<?php if ($remaining_seconds > 0): ?>
<script>
let t = <?= $remaining_seconds ?>;
const el = document.getElementById('lockout-timer');
const timer = setInterval(() => {
  t--;
  if (t <= 0) {
    clearInterval(timer);
    document.getElementById('lockout-msg').innerHTML = '✓ You can now try again. <a href="loginpage.php" style="color:var(--caramel)">Click to reload</a>';
    document.querySelectorAll('input,button').forEach(e => e.disabled = false);
  } else {
    el.textContent = t + 's';
  }
}, 1000);
</script>
<?php endif; ?>
</body>
</html>
