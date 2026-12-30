<?php
// /register.php
$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';

cfc_page_init([
    'url'        => '/register.php',
    'parent_url' => '/',
    'title'      => 'Register | ' . SITE_NAME,
    'template'   => 'Generic',
    'meta_title' => 'Register | ' . SITE_NAME,
    'meta_desc'  => 'Create your ' . SITE_NAME . ' account to access tools, games, guides and more.',
    'need_session' => true,
    'set_return_url' => true,
    'track' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

// --- POST / AJAX handling ----------------------------------------------------
$errors = [];
$email  = $_POST['email'] ?? '';
$pass1  = $_POST['password_1'] ?? '';
$pass2  = $_POST['password_2'] ?? '';

$isAjax = ($_SERVER['REQUEST_METHOD'] === 'POST'
           && isset($_POST['reg_user'])
           && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reg_user'])) {
    $email = strtolower(trim($email));

    if (empty($email))                              $errors[] = 'Email is required';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format';
    if (empty($pass1))                              $errors[] = 'Password is required';
    if ($pass1 !== $pass2)                          $errors[] = 'Passwords do not match';

    // Duplicate check
    if (empty($errors)) {
        $dup = $conn->prepare("SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1");
        if (!$dup) {
            $errors[] = 'Database error: ' . $conn->error;
        } else {
            $dup->bind_param('s', $email);
            $dup->execute();
            $dup->store_result();
            if ($dup->num_rows) {
                $errors[] = 'Email already registered';
            }
            $dup->close();
        }
    }

    // Insert user + worker
    if (empty($errors)) {
        $hashedPass     = password_hash($pass1, PASSWORD_DEFAULT);
        $verify_token   = bin2hex(random_bytes(16));
        $verify_code    = random_int(100000, 999999);
        $verify_expires = date('Y-m-d H:i:s', time() + 3600);
        $registered_at  = date('Y-m-d H:i:s');

        $ins = $conn->prepare("
            INSERT INTO users
              (email, password, email_verified,
               verify_token, verify_code, verify_expires,
               status, registered_at)
            VALUES (?, ?, 0, ?, ?, ?, 5, ?)
        ");

        if (!$ins) {
            $errors[] = 'Database error: ' . $conn->error;
        } else {
            $ins->bind_param(
                'ssssss',
                $email,
                $hashedPass,
                $verify_token,
                $verify_code,
                $verify_expires,
                $registered_at
            );

            if ($ins->execute()) {
                // Create worker record if needed
                $chk = $conn->prepare("SELECT 1 FROM workers WHERE email = ? LIMIT 1");
                $chk->bind_param('s', $email);
                $chk->execute();
                $chk->store_result();

                if ($chk->num_rows === 0) {
                    $wst = $conn->prepare("INSERT INTO workers (email, email_from, download, xp) VALUES (?, ?, 0, 0)");
                    if ($wst) {
                        $wst->bind_param('ss', $email, $full_url);
                        if (!$wst->execute()) {
                            error_log("Worker insert failed: " . $wst->error);
                            $errors[] = "Could not create worker record.";
                        }
                        $wst->close();
                    }
                }
                $chk->close();

                // AJAX path — hand the code back to the browser
                if (empty($errors) && $isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'success'     => true,
                        'email'       => $email,
                        'verify_code' => (string)$verify_code,
                        'redirect'    => SITE_URL . '/verify.php?email=' . urlencode($email),
                    ]);
                    exit;
                }

                // Non-AJAX fallback — server-side mail
                if (empty($errors)) {
                    $api_url = SITE_URL . '/mail.php';
                    $data = [
                        'email'       => $email,
                        'subject'     => SITE_NAME . ' – Verification',
                        'heading'     => SITE_NAME . ' Verification',
                        'intro'       => 'You requested a verification code:',
                        'message'     => 'Your ' . SITE_NAME . ' verification code is: ' . $verify_code . "\n\nIt expires in 1 hour.",
                        'footer_note' => 'If you did not request this, you can safely ignore this email.',
                    ];
                    $opts = [
                        'http' => [
                            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                            'method'  => 'POST',
                            'content' => http_build_query($data),
                        ],
                    ];
                    $ctx    = stream_context_create($opts);
                    $resp   = @file_get_contents($api_url, false, $ctx);
                    $result = json_decode($resp ?? '', true);

                    if (isset($result['error'])) {
                        $errors[] = "Email error: " . $result['error'];
                    } else {
                        header("Location: " . SITE_URL . "/verify.php?email=" . urlencode($email));
                        exit;
                    }
                }
            } else {
                $errors[] = 'Database error: could not create user.';
            }
            $ins->close();
        }
    }

    // AJAX error path
    if ($isAjax && !empty($errors)) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $errors]);
        exit;
    }
}

// --- Track visit (GET or non-AJAX POST that fell through to render) ----------
trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);

// --- render ------------------------------------------------------------------
render_header($title);
?>

<main class="content">
    <div class="container" style="max-width:480px; margin: 3rem auto;">
        <div class="card">
            <h2 class="page-title" style="text-align:center; margin-bottom:1.5rem;">Register</h2>

            <div id="reg-errors" class="message error" style="display:none;"></div>

            <?php if (!empty($errors)): ?>
                <div class="message error" style="margin-bottom:1rem;">
                    <?php foreach ($errors as $err): ?>
                        <p><?= htmlspecialchars($err) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form id="registerForm" method="post" action="<?= htmlspecialchars(SITE_URL) ?>/register.php" autocomplete="off">
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email"
                           value="<?= htmlspecialchars($email) ?>" required>
                </div>

                <div class="form-group">
                    <label for="password_1">Password</label>
                    <input type="password" id="password_1" name="password_1" required>
                </div>

                <div class="form-group">
                    <label for="password_2">Confirm Password</label>
                    <input type="password" id="password_2" name="password_2" required>
                </div>

                <div class="form-group">
                    <button type="submit" class="btn btn-primary" name="reg_user" id="regBtn">Register</button>
                </div>

                <p style="margin-top:1.2rem; text-align:center;">
                    Already a member? <a href="<?= htmlspecialchars(SITE_URL) ?>/login.php">Sign in</a>
                </p>
            </form>
        </div>
    </div>
</main>

<script>
document.getElementById("registerForm").addEventListener("submit", function (e) {
    e.preventDefault();

    const btn       = document.getElementById("regBtn");
    const errBox    = document.getElementById("reg-errors");
    const email     = document.getElementById("email").value.trim();
    const password1 = document.getElementById("password_1").value;
    const password2 = document.getElementById("password_2").value;

    errBox.style.display = "none";
    errBox.innerHTML = "";
    btn.disabled = true;
    btn.textContent = "Registering…";

    const showErrors = (list) => {
        errBox.innerHTML = list.map(m => "<p>" + m.replace(/[<>&]/g, c => ({"<":"&lt;",">":"&gt;","&":"&amp;"}[c])) + "</p>").join("");
        errBox.style.display = "block";
        btn.disabled = false;
        btn.textContent = "Register";
    };

    const siteName = <?= json_encode(SITE_NAME, JSON_UNESCAPED_UNICODE) ?>;
    const mailUrl  = <?= json_encode(SITE_URL . '/mail.php', JSON_UNESCAPED_UNICODE) ?>;

    // Step 1 — create the user
    const body = new URLSearchParams({
        reg_user:   "1",
        email:      email,
        password_1: password1,
        password_2: password2
    });

    fetch(<?= json_encode(SITE_URL . '/register.php', JSON_UNESCAPED_UNICODE) ?>, {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded",
            "X-Requested-With": "XMLHttpRequest"
        },
        body: body
    })
    .then(res => res.json())
    .then(data => {
        if (data.error) {
            showErrors(Array.isArray(data.error) ? data.error : [data.error]);
            return;
        }

        // Step 2 — send the verification email
        const mailBody = new URLSearchParams({
            email:   data.email,
            subject: siteName + " – Verification",
            heading: siteName + " Verification",
            intro:   "You requested a verification code:",
            message: "Your " + siteName + " verification code is: " + data.verify_code + "\n\nIt expires in 1 hour.",
            footer_note: "If you did not request this, you can safely ignore this email."
        });

        return fetch(mailUrl, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: mailBody
        })
        .then(res => res.json())
        .then(mailResult => {
            if (mailResult.error) {
                showErrors(["Account created, but the verification email could not be sent: " + mailResult.error]);
                return;
            }
            window.location.href = data.redirect;
        });
    })
    .catch(() => {
        showErrors(["Network error. Please try again."]);
    });
});
</script>

<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/register.php",
    "Source Code"
);
?>
