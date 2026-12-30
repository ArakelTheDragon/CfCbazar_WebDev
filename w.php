<?php
// /withdraw.php
$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';

cfc_page_init([
    'url' => '/withdraw.php',
    'parent_url' => '/',
    'title' => '💸 Withdraw WorkTokens or WorkTHR | ' . SITE_NAME,
    'template' => 'Generic',
    'meta_title' => 'Withdraw WorkTokens or WorkTHR | ' . SITE_NAME,
    'meta_desc' => 'Request a withdrawal of WorkTokens or WorkTHR from your ' . SITE_NAME . ' balance to your wallet.',
    'need_session' => true,
    'need_login' => false,
    'is_frontend' => true,
    'is_backend' => false,
    'track' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

// Captcha (only meaningful on the GET render, but safe to check on POST too)
renderCaptchaIfNeeded();


// Absolute URL for canonical / share links
$full_url   = build_full_url($url);

// --- DB sanity ---------------------------------------------------------------
global $conn;
if (!$conn instanceof mysqli || $conn->connect_errno) {
    // POST expects JSON; GET is a fatal misconfiguration
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Database connection not available']);
    } else {
        http_response_code(500);
        echo 'Database connection not available';
    }
    exit;
}

// --- Track GET visits only (POST is an action, not a page view) --------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    trackVisit(
        slug:      $url,
        parentUrl: $parent_url,
        title:     $title,
        template:  $template,
        metaTitle: $meta_title,
        metaDesc:  $meta_desc
    );}

// --- Session check -----------------------------------------------------------
$email = $_SESSION['email'] ?? null;
if (!$email) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'You must be logged in to request a withdrawal.']);
        exit;
    }
    render_header($title);
    ?>
    <main class="content">
        <div class="container" style="max-width:640px; margin:3rem auto;">
            <div class="card">
                <p>You must be logged in to request a withdrawal.</p>
                <p><a href="<?= htmlspecialchars(SITE_URL . '/login.php', ENT_QUOTES, 'UTF-8') ?>">Sign in</a></p>
            </div>
        </div>
    </main>
    <?php
    cfc_footer(
        "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/withdraw.php",
        "Source Code"
    );
    include_footer();
    close_database();
    exit;
}

// --- Worker fetch ------------------------------------------------------------
$stmt = $conn->prepare("SELECT email, address, tokens_earned, mintme FROM workers WHERE email = ? LIMIT 1");
$stmt->bind_param("s", $email);
$stmt->execute();
$worker = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$worker) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Worker record not found.']);
        exit;
    }
    render_header($title);
    ?>
    <main class="content">
        <div class="container" style="max-width:640px; margin:3rem auto;">
            <div class="card">
                <p>Worker record not found.</p>
            </div>
        </div>
    </main>
    <?php
    cfc_footer(
        "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/withdraw.php",
        "Source Code"
    );
    include_footer();
    close_database();
    exit;
}

$worker_email      = $worker['email'];
$worker_address_db = trim($worker['address'] ?? '');
$tokens_available  = is_null($worker['tokens_earned']) ? 0.0 : (float)$worker['tokens_earned'];
$workTHR_available = is_null($worker['mintme'])        ? 0.0 : (float)$worker['mintme'];

// ---- EMAIL SENDER -----------------------------------------------------------
function send_via_mailphp_http(string $to, string $verify_code): array {
    $url = SITE_URL . '/mail.php';
    $post = http_build_query([
        'email'       => $to,
        'verify_code' => $verify_code,
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    ]);

    $resp     = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        throw new Exception("cURL error: $curlErr");
    }

    $json = json_decode($resp, true);
    if (!is_array($json)) {
        $snippet = substr($resp, 0, 2000);
        throw new Exception("mail.php returned invalid response (HTTP $httpCode): " . $snippet);
    }

    return $json;
}

// ---- POST HANDLER -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    $wallet     = $worker_address_db !== '' ? $worker_address_db : trim($_POST['wallet_address'] ?? '');
    $amount     = (float)($_POST['amount'] ?? 0);
    $token_type = $_POST['token_type'] ?? 'WorkToken';

    if ($token_type !== 'WorkToken' && $token_type !== 'WorkTHR') {
        echo json_encode(['error' => 'Invalid token type.']);
        exit;
    }

    if ($amount <= 0) {
        echo json_encode(['error' => 'Invalid withdrawal amount.']);
        exit;
    }

    if ($token_type === 'WorkToken' && $amount > $tokens_available) {
        echo json_encode(['error' => 'You cannot withdraw more WorkTokens than available.']);
        exit;
    }
    if ($token_type === 'WorkTHR' && $amount > $workTHR_available) {
        echo json_encode(['error' => 'You cannot withdraw more WorkTHR than available.']);
        exit;
    }

    if ($wallet === '' || !preg_match('/^0x[a-fA-F0-9]{40}$/', $wallet)) {
        echo json_encode(['error' => 'Please provide a valid wallet address (0x...).']);
        exit;
    }

    $fee        = 1.0;
    $net_amount = max(0.0, $amount - $fee);   // kept for parity with original logic

    $ins = $conn->prepare("INSERT INTO withdraws (email, wallet_address, amount, fee, status, direction, token_type) VALUES (?, ?, ?, ?, 'pending', 'withdraw', ?)");
    if (!$ins) {
        echo json_encode(['error' => 'Database error: ' . $conn->error]);
        exit;
    }
    $ins->bind_param("ssdds", $worker_email, $wallet, $amount, $fee, $token_type);

    if (!$ins->execute()) {
        echo json_encode(['error' => 'Database error: ' . $ins->error]);
        $ins->close();
        exit;
    }

    $withdraw_id = $ins->insert_id;
    $ins->close();

    $admin_verify_text = "User: {$worker_email} | Wallet: {$wallet} | Amount: "
                       . number_format($amount, 8, '.', '')
                       . " {$token_type} | RequestID: {$withdraw_id}";

    // Admin email (static recipient)
    try {
        $adminResp = send_via_mailphp_http('cfcbazar@gmail.com', $admin_verify_text);
        if (empty($adminResp['success'])) {
            echo json_encode(['error' => 'Admin email failed: ' . ($adminResp['error'] ?? json_encode($adminResp))]);
            exit;
        }
    } catch (Exception $e) {
        echo json_encode(['error' => 'Admin email failed: ' . $e->getMessage()]);
        exit;
    }

    // User email (best-effort)
    try {
        $user_verify_text = "Withdrawal #{$withdraw_id} received: "
                          . number_format($amount, 8, '.', '')
                          . " {$token_type}. We'll process it soon.";
        send_via_mailphp_http($worker_email, $user_verify_text);
    } catch (Exception $e) {
        // ignore — admin notification is the authoritative one
    }

    echo json_encode(['success' => 'Withdrawal request submitted successfully', 'withdraw_id' => $withdraw_id]);
    exit;
}

// ---- GET: HTML RENDER -------------------------------------------------------
render_header($title);

$safeWorkerEmail     = htmlspecialchars($worker_email, ENT_QUOTES, 'UTF-8');
$safeTokensAvail     = htmlspecialchars(number_format($tokens_available, 8, '.', ''), ENT_QUOTES, 'UTF-8');
$safeWorkTHRAvail    = htmlspecialchars(number_format($workTHR_available, 8, '.', ''), ENT_QUOTES, 'UTF-8');
$safeFee             = htmlspecialchars(number_format(1.0, 8, '.', ''), ENT_QUOTES, 'UTF-8');
$safeWorkerAddress   = htmlspecialchars($worker_address_db, ENT_QUOTES, 'UTF-8');
?>

<main class="content">
    <div class="container" style="max-width:640px; margin:3rem auto;">
        <section class="wallet-form card">
            <h3>Withdraw Tokens</h3>
            <p><strong>Your Email:</strong> <?= $safeWorkerEmail ?></p>
            <p><strong>WorkTokens:</strong> <?= $safeTokensAvail ?></p>
            <p><strong>WorkTHR:</strong> <?= $safeWorkTHRAvail ?></p>

            <form id="withdrawForm" method="post" action="<?= htmlspecialchars(SITE_URL . '/withdraw.php', ENT_QUOTES, 'UTF-8') ?>" novalidate>
                <label for="wallet_address">Wallet Address</label>
                <?php if ($worker_address_db !== ''): ?>
                    <input type="text" name="wallet_address" id="wallet_address"
                           value="<?= $safeWorkerAddress ?>" class="readonly" readonly>
                    <div class="small">Using wallet from your profile. To change it, update your account settings.</div>
                <?php else: ?>
                    <input type="text" name="wallet_address" id="wallet_address"
                           placeholder="0x..." required>
                <?php endif; ?>

                <label for="amount">Amount to Withdraw</label>
                <input type="number" name="amount" id="amount" step="0.0001" min="0.0001" required>

                <label for="token_type">Token Type</label>
                <select name="token_type" id="token_type" required>
                    <option value="WorkToken">WorkToken</option>
                    <option value="WorkTHR">WorkTHR</option>
                </select>

                <div class="small">A standard fee of <?= $safeFee ?> WorkTokens will be applied.</div>
                <button type="submit">Submit Withdrawal Request</button>
            </form>
            <div id="message" role="status"></div>
        </section>
    </div>
</main>

<script>
document.getElementById('withdrawForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const form = e.target;
    const data = new FormData(form);
    const md   = document.getElementById('message');

    try {
        const res = await fetch(window.location.href, {
            method: 'POST',
            body: data,
            credentials: 'same-origin'
        });

        let json;
        try { json = await res.json(); } catch (err) {
            md.className = 'error';
            md.textContent = 'Server returned invalid response.';
            return;
        }

        if (json.success) {
            md.className = 'success';
            md.textContent = json.success + " (ID: " + json.withdraw_id + ")";
            form.reset();
            <?php if ($worker_address_db !== ''): ?>
            document.querySelector('input[name="wallet_address"]').value =
                <?= json_encode($worker_address_db, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            <?php endif; ?>
        } else {
            md.className = 'error';
            md.textContent = json.error || 'Something went wrong.';
        }
    } catch (err) {
        md.className = 'error';
        md.textContent = 'Network error. Please try again.';
    }
});
</script>

<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/withdraw.php",
    "Source Code"
);
?>
