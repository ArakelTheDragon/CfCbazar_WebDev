<?php
// /contact.php — CfCbazar Contact Page

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ------------------------
// Load reusable functions
// ------------------------
$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    http_response_code(500);
    exit('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;

// ------------------------
// Settings
// ------------------------
require_once __DIR__ . '/includes/settings_global.php';

$NEED_SESSION = false;
$NEED_LOGIN   = false;

// ------------------------

// --- Page metadata -----------------------------------------------------------
$url        = "/contact.php";
$parent_url = "/";
$title      = "Contact CfCbazar";
$template   = "Generic";
$meta_title = "Contact CfCbazar | Support & Feedback";
$meta_desc  = "If you have questions, feedback, or need support — send us a message.";

// Absolute URL for canonical / share links
$full_url   = build_full_url($url);

setReturnUrl($url);

// ------------------------
// System
// ------------------------
enforce_https();
checkSystemFlags();
if (bootstrap() !== 0) {
    exit(1);
}

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);
render_header($title);
?>

<style>
.contact-card {
    max-width: 650px;
    margin: auto;
}
#contact-status {
    margin-top: 15px;
    padding: 12px;
    border-radius: 8px;
    display: none;
}
#contact-status.success {
    background: #d4f8d4;
    color: #0a7a0a;
}
#contact-status.error {
    background: #ffd6d6;
    color: #a30000;
}
</style>

<main class="content">
<div class="container">

    <div class="card contact-card">
        <h1>Contact CfCbazar</h1>
        <p>If you have questions, feedback, or need support — send us a message below.</p>

        <form id="contactForm">
            <div class="input-group">
                <label>Your Email</label>
                <input type="email" name="email" id="email" required placeholder="you@example.com">
            </div>

            <div class="input-group">
                <label>Subject</label>
                <input type="text" name="subject" id="subject" required placeholder="What is this about?" maxlength="150">
            </div>

            <div class="input-group">
                <label>Your Message</label>
                <textarea name="message" id="message" required placeholder="Write your message here..." rows="5"></textarea>
            </div>

            <div class="input-group">
                <button type="submit" class="btn">Send Message</button>
            </div>
        </form>

        <div id="contact-status"></div>
    </div>

</div>
</main>

<script>
// AJAX contact form
document.getElementById("contactForm").addEventListener("submit", function(e) {
    e.preventDefault();

    const userEmail = document.getElementById("email").value.trim();
    const subject   = document.getElementById("subject").value.trim();
    const message   = document.getElementById("message").value.trim();
    const statusBox = document.getElementById("contact-status");

    statusBox.style.display = "none";

    // Always send to admin
    const email = "cfcbazar@gmail.com";

    // Generate support ticket number
    const ticket = Math.floor(100000 + Math.random() * 900000);

    // Current date/time
    const now = new Date();
    const timestamp = now.toLocaleString();

    // Build formatted message for mail.php
    const formattedMessage =
        "Support Request #" + ticket + "\n" +
        "Date: " + timestamp + "\n\n" +
        "From: " + userEmail + "\n" +
        "Subject: " + subject + "\n\n" +
        "Message:\n" + message + "\n";

    // Prefix the ticket so the admin can find the request later.
    const mailSubject = "[#" + ticket + "] " + subject;

    fetch("/mail.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: new URLSearchParams({
            email:   email,
            subject: mailSubject,
            heading: "New Support Request",
            intro:   "A new support request has been submitted:",
            message: formattedMessage,
            footer_note: "Sent from the CfCbazar contact form."
        })
    })
    .then(res => res.json())
    .then(data => {
        statusBox.style.display = "block";

        if (data.success) {
            statusBox.className = "success";
            statusBox.textContent = "Your message has been sent. Support Ticket #" + ticket;
            document.getElementById("contactForm").reset();
        } else {
            statusBox.className = "error";
            statusBox.textContent = data.error || "Something went wrong.";
        }
    })
    .catch(() => {
        statusBox.style.display = "block";
        statusBox.className = "error";
        statusBox.textContent = "Network error. Please try again.";
    });
});
</script>

<?php
cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/contact.php",
    "Contact Page Source Code"
);
include_footer();
close_database();
?>
