<?php
// /forgot_password.php
$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';
cfc_page_init([
    'url' => "/forgot_password.php",
    'parent_url' => "/login.php",
    'title' => "Forgot Password",
    'template' => "Generic",
    'meta_title' => "Forgot Password | CfCbazar",
    'meta_desc' => "Reset your CfCbazar account password.",
    'need_session' => true,
    'need_login' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$NEED_SESSION = true;  // Needed for session handling
$NEED_LOGIN   = false;
$errors  = [];
$message = '';
$email   = trim($_POST['email'] ?? '');
$isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['request_code'])) {
        if ($email === '') {
            $errors[] = "Email is required";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format";
        } else {
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows === 1) {
                    $reset_code = random_int(100000, 999999);
                    $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));
                    $upd = $conn->prepare("UPDATE users SET verify_code = ?, verify_expires = ? WHERE email = ?");
                    if ($upd) {
                        $upd->bind_param("iss", $reset_code, $expires_at, $email);
                        if ($upd->execute()) {
                            if ($isAjax) {
                                header('Content-Type: application/json; charset=utf-8');
                                echo json_encode([
                                    'success'    => true,
                                    'email'      => $email,
                                    'reset_code' => (string)$reset_code,
                                    'message'    => 'A reset code has been sent to your email. It expires in 1 hour.',
                                ]);
                                exit;
                            }
                            $api_url = "https://cfcbazar.cloud-ip.cc/system/mail.php";
                            $data = [
                                "email"   => $email,
                                "subject" => "CfCbazar – Password Reset",
                                "heading" => "Password Reset",
                                "intro"   => "You requested a password reset code:",
                                "message" => "Your CfCbazar password reset code is: {$reset_code}\n\nIt expires in 1 hour.",
                                "footer_note" => "If you did not request this, you can safely ignore this email."
                            ];
                            $opts = ["http" => [
                                "header"  => "Content-Type: application/x-www-form-urlencoded",
                                "method"  => "POST",
                                "content" => http_build_query($data)
                            ]];
                            $resp   = @file_get_contents($api_url, false, stream_context_create($opts));
                            $result = json_decode($resp ?: '', true);
                            if (isset($result['error'])) {
                                $errors[] = "Email error: " . $result['error'];
                            } else {
                                $message = "A reset code has been sent to your email. It expires in 1 hour.";
                            }
                        } else {
                            $errors[] = "Database error: Could not save reset code.";
                        }
                        $upd->close();
                    }
                } else {
                    $errors[] = "No account found with that email.";
                }
                $stmt->close();
            }
        }
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($errors ? ['error' => $errors] : ['success' => true]);
            exit;
        }
    }
    if (isset($_POST['reset_password'])) {
        $code     = trim($_POST['code'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Valid email is required.";
        }
        if (!preg_match('/^\d{6}$/', $code)) {
            $errors[] = "Reset code must be 6 digits.";
        }
        if (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters.";
        }
        if (empty($errors)) {
            $stmt = $conn->prepare("SELECT verify_code, verify_expires FROM users WHERE email = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $stmt->bind_result($stored_code, $expires_at);
                if ($stmt->fetch()) {
                    $stmt->close();
                    if (empty($expires_at) || strtotime($expires_at) < time()) {
                        $errors[] = "Reset code has expired. Please request a new one.";
                    } elseif ((string)$stored_code !== $code) {
                        $errors[] = "Invalid reset code.";
                    } else {
                        $hashed = password_hash($password, PASSWORD_DEFAULT);
                        $upd = $conn->prepare("UPDATE users SET password = ?, verify_code = NULL, verify_expires = NULL WHERE email = ?");
                        if ($upd) {
                            $upd->bind_param("ss", $hashed, $email);
                            if ($upd->execute()) {
                                $message = "Password reset successfully. <a href='login.php'>Log in</a>.";
                                session_regenerate_id(true);
                            } else {
                                $errors[] = "Could not update password. Try again.";
                            }
                            $upd->close();
                        }
                    }
                } else {
                    $stmt->close();
                    $errors[] = "Invalid request. Try again.";
                }
            }
        }
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($errors ? ['error' => $errors] : ['success' => true, 'message' => $message]);
            exit;
        }
    }
}

render_header($title);
?>

<style>
.fp-card {
    max-width: 450px;
    margin: 40px auto;
    padding: 20px;
}
.fp-card h1 {
    text-align: center;
    margin-bottom: 20px;
    color: #333;
}
.error {
    color: #a30000;
    background: #ffd6d6;
    padding: 10px;
    border-radius: 6px;
    margin-bottom: 15px;
}
.success {
    color: #0a7a0a;
    background: #d4f8d4;
    padding: 10px;
    border-radius: 6px;
    margin-bottom: 15px;
}
.input-group {
    margin-bottom: 15px;
}
.input-group label {
    display: block;
    margin-bottom: 5px;
    font-weight: bold;
    color: #555;
}
.input-group input {
    width: 100%;
    padding: 10px;
    border: 1px solid #ccc;
    border-radius: 6px;
    box-sizing: border-box;
}
.btn {
    width: 100%;
    padding: 12px;
    background: #007bff;
    color: #fff;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}
.btn:hover {
    background: #0056b3;
}
.btn:disabled {
    background: #ccc;
    cursor: not-allowed;
}
hr {
    border: 0;
    border-top: 1px solid #eee;
    margin: 25px 0;
}
</style>

<main class="content">
    <div class="container">
        <div class="card fp-card">
            <h1>Forgot Password</h1>

            <div id="fp-errors" class="error" style="display:none;"></div>
            <div id="fp-success" class="success" style="display:none;"></div>

            <?php if (!empty($errors)) : ?>
                <div class="error">
                    <?php foreach ($errors as $error) : ?>
                        <p><?php echo htmlspecialchars($error); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($message) : ?>
                <div class="success"><p><?php echo $message; ?></p></div>
            <?php endif; ?>

            <!-- Step 1: request code -->
            <form id="requestForm" method="post" action="forgot_password.php" autocomplete="off">
                <div class="input-group">
                    <label>Email</label>
                    <input type="email" name="email" id="fp-email"
                           value="<?php echo htmlspecialchars($email); ?>" required autofocus>
                </div>
                <div class="input-group">
                    <button type="submit" class="btn" name="request_code" id="requestBtn">Send Reset Code</button>
                </div>
            </form>

            <hr>

            <!-- Step 2: enter code + new password -->
            <form id="resetForm" method="post" action="forgot_password.php" autocomplete="off">
                <div class="input-group">
                    <label>Reset Code</label>
                    <input type="text" name="code" id="fp-code" placeholder="Enter 6-digit code" required>
                </div>
                <div class="input-group">
                    <label>New Password</label>
                    <input type="password" name="password" id="fp-password" placeholder="Enter new password" required>
                </div>
                <div class="input-group">
                    <button type="submit" class="btn" name="reset_password" id="resetBtn">Reset Password</button>
                </div>
                <p style="text-align:center; margin-top:15px;">
                    <a href="login.php" style="color: #007bff; text-decoration: none;">&larr; Back to Login</a>
                </p>
            </form>

        </div>
    </div>
</main>

<script>
function showErrors(box, list) {
    box.innerHTML = list.map(m =>
        "<p>" + String(m).replace(/[<>&]/g, c => ({"<":"&lt;",">":"&gt;","&":"&amp;"}[c])) + "</p>"
    ).join("");
    box.style.display = "block";
}
function showSuccess(box, text) {
    box.innerHTML = "<p>" + text + "</p>";
    box.style.display = "block";
}

// ---- Send reset code --------------------------------------------------------
document.getElementById("requestForm").addEventListener("submit", function(e) {
    e.preventDefault();

    const btn      = document.getElementById("requestBtn");
    const errBox   = document.getElementById("fp-errors");
    const okBox    = document.getElementById("fp-success");
    const email    = document.getElementById("fp-email").value.trim();

    errBox.style.display = "none";
    okBox.style.display  = "none";
    btn.disabled = true;
    btn.textContent = "Sending…";

    fetch("forgot_password.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded",
            "X-Requested-With": "XMLHttpRequest"
        },
        body: new URLSearchParams({ request_code: "1", email: email })
    })
    .then(res => res.json())
    .then(data => {
        if (data.error) {
            showErrors(errBox, Array.isArray(data.error) ? data.error : [data.error]);
            btn.disabled = false;
            btn.textContent = "Send Reset Code";
            return;
        }

        // Send the email via mail.php
        const mailBody = new URLSearchParams({
            email:   data.email,
            subject: "CfCbazar – Password Reset",
            heading: "Password Reset",
            intro:   "You requested a password reset code:",
            message: "Your CfCbazar password reset code is: " + data.reset_code + "\n\nIt expires in 1 hour.",
            footer_note: "If you did not request this, you can safely ignore this email."
        });

        return fetch("/system/mail.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: mailBody
        })
        .then(res => res.json())
        .then(mail => {
            btn.disabled = false;
            btn.textContent = "Send Reset Code";
            if (mail.error) {
                showErrors(errBox, ["Code generated, but the email could not be sent: " + mail.error]);
                return;
            }
            showSuccess(okBox, "A reset code has been sent to your email. It expires in 1 hour.");
        });
    })
    .catch(() => {
        btn.disabled = false;
        btn.textContent = "Send Reset Code";
        showErrors(errBox, ["Network error. Please try again."]);
    });
});

// ---- Reset password ---------------------------------------------------------
document.getElementById("resetForm").addEventListener("submit", function(e) {
    e.preventDefault();

    const btn    = document.getElementById("resetBtn");
    const errBox = document.getElementById("fp-errors");
    const okBox  = document.getElementById("fp-success");
    const email  = document.getElementById("fp-email").value.trim();
    const code   = document.getElementById("fp-code").value.trim();
    const pass   = document.getElementById("fp-password").value;

    errBox.style.display = "none";
    okBox.style.display  = "none";
    btn.disabled = true;
    btn.textContent = "Resetting…";

    fetch("forgot_password.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded",
            "X-Requested-With": "XMLHttpRequest"
        },
        body: new URLSearchParams({
            reset_password: "1",
            email: email,
            code: code,
            password: pass
        })
    })
    .then(res => res.json())
    .then(data => {
        btn.disabled = false;
        btn.textContent = "Reset Password";

        if (data.error) {
            showErrors(errBox, Array.isArray(data.error) ? data.error : [data.error]);
            return;
        }
        showSuccess(okBox, data.message || "Password reset successfully. <a href='login.php'>Log in</a>.");
        document.getElementById("resetForm").reset();
    })
    .catch(() => {
        btn.disabled = false;
        btn.textContent = "Reset Password";
        showErrors(errBox, ["Network error. Please try again."]);
    });
});
</script>

<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/forgot_password.php",
    "Forgot Password Source Code"
);
?>
