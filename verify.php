<?php
// /verify.php
$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';

cfc_page_init([
    'url'        => '/verify.php',
    'parent_url' => '/register.php',
    'title'      => 'Verify Email | ' . SITE_NAME,
    'template'   => 'Generic',
    'meta_title' => 'Verify Email | ' . SITE_NAME,
    'meta_desc'  => 'Enter the 6-digit code sent to your email to activate your ' . SITE_NAME . ' account.',
    'need_session' => false,
    'need_login' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

// --- POST handling -----------------------------------------------------------
$errors  = [];
$success = '';

// Pre-fill email if provided via POST or GET
$email = trim($_POST['email'] ?? $_GET['email'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['verify_code'] ?? '');

    if ($email === '') {
        $errors[] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email format.';
    }

    if ($code === '') {
        $errors[] = 'Verification code is required.';
    } elseif (!preg_match('/^\d{6}$/', $code)) {
        $errors[] = 'Verification code must be 6 digits.';
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            SELECT id, email_verified
            FROM users
            WHERE email = ?
              AND verify_code = ?
              AND (verify_expires IS NULL OR verify_expires > NOW())
            LIMIT 1
        ");
        if (!$stmt) {
            $errors[] = 'Database error: ' . $conn->error;
        } else {
            $stmt->bind_param('ss', $email, $code);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows === 1) {
                $stmt->bind_result($user_id, $email_verified);
                $stmt->fetch();

                if ((int)$email_verified === 1) {
                    $errors[] = '❌ This email is already verified.';
                } else {
                    // Set email as verified and clear verification fields
                    $update = $conn->prepare("
                        UPDATE users
                        SET email_verified = 1,
                            verify_code    = NULL,
                            verify_token   = NULL,
                            verify_expires = NULL
                        WHERE id = ?
                    ");
                    if ($update) {
                        $update->bind_param('i', $user_id);
                        if ($update->execute()) {
                            $success = '✅ Your email has been verified! '
                                     . '<a href="' . htmlspecialchars(SITE_URL . '/login.php', ENT_QUOTES, 'UTF-8') . '">Log in now</a>.';
                        } else {
                            $errors[] = '❌ Failed to update verification. Try again.';
                        }
                        $update->close();
                    } else {
                        $errors[] = 'Database error: ' . $conn->error;
                    }
                }
            } else {
                // Same message whether the code is wrong or expired — avoid leaking which
                $errors[] = '❌ Incorrect or expired verification code.';
            }

            $stmt->close();
        }
    }
}

render_header($title);

$safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
?>

<main class="content">
    <div class="container" style="max-width:480px; margin: 3rem auto;">
        <div class="card">
            <h2 class="page-title" style="text-align:center; margin-bottom:1.5rem;">Email Verification</h2>

            <?php if (!empty($errors)): ?>
                <div class="message error" style="margin-bottom:1rem;">
                    <?php foreach ($errors as $err): ?>
                        <p><?= htmlspecialchars($err) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php elseif ($success !== ''): ?>
                <div class="message success" style="margin-bottom:1rem;">
                    <?= $success /* trusted internal string; contains safe <a> */ ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= htmlspecialchars(SITE_URL, ENT_QUOTES, 'UTF-8') ?>/verify.php">
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email"
                           value="<?= $safeEmail ?>" required>
                </div>
                <div class="form-group">
                    <label for="verify_code">Verification Code (6 digits)</label>
                    <input type="text" id="verify_code" name="verify_code"
                           pattern="\d{6}" maxlength="6" inputmode="numeric"
                           autocomplete="one-time-code" required>
                </div>
                <div class="form-group">
                    <button type="submit" class="btn">Verify Email</button>
                </div>
            </form>
        </div>
    </div>
</main>

<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/verify.php",
    "Source Code"
);
?>
