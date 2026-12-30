<?php
// /terms.php
$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';
cfc_page_init([
    'url' => "/terms.php",
    'parent_url' => "/",
    'title' => "Terms and Conditions & Privacy Policy | " . SITE_NAME,
    'template' => "Generic",
    'meta_title' => "Terms and Conditions & Privacy Policy | " . SITE_NAME,
    'meta_desc' => "Terms and Conditions and Privacy Policy for " . SITE_NAME . " and WorkToken (WTK).",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

render_header($title);

$safeSiteName = htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8');
$safeSiteUrl  = htmlspecialchars(SITE_URL,  ENT_QUOTES, 'UTF-8');
?>

<style>
/* Scoped to the legal page only — do not leak to body/html */
.legal-page {
    max-width: 800px;
    margin: 40px auto;
    padding: 0 20px;
    line-height: 1.6;
    color: #333;
}
.legal-page h1,
.legal-page h2 {
    color: #222;
}
.legal-page h1 {
    margin-bottom: 0.2em;
}
.legal-page section {
    margin-bottom: 2em;
}
.legal-page p {
    margin-top: 0.5em;
}
.legal-page ul {
    margin-top: 0.5em;
    padding-left: 1.2em;
}
.legal-page address {
    font-style: normal;
}
.legal-page a {
    color: #0066cc;
    text-decoration: none;
}
.legal-page a:hover {
    text-decoration: underline;
}
</style>

<main class="content">
    <div class="legal-page">

        <h1>Terms and Conditions for <?= $safeSiteName ?> and WorkToken (WTK)</h1>
        <p><em>V2.2</em></p>

        <p>Welcome to <?= $safeSiteName ?>! Please read these Terms and Conditions ("Terms") carefully before using our services related to WorkToken (WTK) and any associated websites, applications, or platforms (collectively, "Services").</p>
        <p>By accessing or using the Services, you agree to be bound by these Terms. If you do not agree, please do not use our Services.</p>

        <section>
            <h2>1. About <?= $safeSiteName ?> and WorkToken</h2>
            <p><?= $safeSiteName ?> is a platform offering various digital services, including games, tools, and content, integrated with a utility token called WorkToken (WTK).</p>
            <p>WorkToken (WTK) is a digital token used exclusively within <?= $safeSiteName ?>’s ecosystem for accessing premium features, participating in games, and other functionalities as defined by <?= $safeSiteName ?>.</p>
        </section>

        <section>
            <h2>2. Eligibility</h2>
            <p>You must be at least 18 years old or of legal age in your jurisdiction to use <?= $safeSiteName ?> and WorkToken services.</p>
            <p>By using the Services, you represent and warrant that you have the legal capacity to enter into these Terms.</p>
        </section>

        <section>
            <h2>3. Use of WorkToken</h2>
            <p>WorkTokens are virtual tokens with no monetary value outside the <?= $safeSiteName ?> ecosystem.</p>
            <p>Tokens cannot be redeemed for cash or other monetary equivalents unless explicitly stated.</p>
            <p>Users can earn, spend, and manage WorkTokens only according to the rules set forth by <?= $safeSiteName ?>.</p>
            <p><?= $safeSiteName ?> reserves the right to modify token mechanics, pricing, and availability at any time.</p>
        </section>

        <section>
            <h2>4. User Accounts and Security</h2>
            <p>Access to certain Services requires registration with a valid email address.</p>
            <p>You are responsible for maintaining the confidentiality of your account credentials and for all activities under your account.</p>
            <p>Notify <?= $safeSiteName ?> immediately of any unauthorized use or security breach.</p>
        </section>

        <section>
            <h2>5. Prohibited Conduct</h2>
            <p>When using <?= $safeSiteName ?> and WorkToken services, you agree not to:</p>
            <ul>
                <li>Engage in fraudulent, abusive, or illegal activities.</li>
                <li>Use bots, automation, or hacks to manipulate tokens or game outcomes.</li>
                <li>Attempt to exploit bugs or vulnerabilities in <?= $safeSiteName ?> services.</li>
                <li>Violate any applicable laws or regulations.</li>
            </ul>
        </section>

        <section>
            <h2>6. Intellectual Property</h2>
            <p>All content, trademarks, logos, and software on <?= $safeSiteName ?> are owned or licensed by <?= $safeSiteName ?>.</p>
            <p>You agree not to reproduce, distribute, or create derivative works without explicit permission.</p>
        </section>

        <section>
            <h2>7. Disclaimers and Limitation of Liability</h2>
            <p><?= $safeSiteName ?> services and WorkTokens are provided "as is" without warranties of any kind.</p>
            <p>We do not guarantee uninterrupted or error-free service.</p>
            <p><?= $safeSiteName ?> is not liable for any direct or indirect damages arising from use or inability to use the Services.</p>
            <p>Use the Services at your own risk.</p>
        </section>

        <section>
            <h2>8. Changes to Terms</h2>
            <p><?= $safeSiteName ?> may update these Terms at any time without prior notice.</p>
            <p>Continued use of the Services after changes constitute acceptance of the new Terms.</p>
        </section>

        <section>
            <h2>9. Termination</h2>
            <p><?= $safeSiteName ?> reserves the right to suspend or terminate your account or access to WorkTokens for violation of these Terms or at its sole discretion.</p>
        </section>

        <section>
            <h2>10. Governing Law and Dispute Resolution</h2>
            <p>These Terms are governed by the laws of the jurisdiction where <?= $safeSiteName ?> operates.</p>
            <p>Any disputes will be resolved through amicable negotiations or binding arbitration where applicable.</p>
        </section>

        <section>
            <h2>11. Contact Us</h2>
            <p>If you have questions or concerns about these Terms, please contact us at:</p>
            <address>
                Email: <a href="mailto:cfcbazar@gmail.com">cfcbazar@gmail.com</a><br />
                Address: CfCbazar.ct.wa &amp; cc.free.bg
            </address>
        </section>

        <hr />

        <h1>Privacy Policy</h1>
        <p><em>V1.0</em></p>

        <section>
            <h2>1. Information We Collect</h2>
            <p>We collect personal information you provide when registering or using our Services, including your email address.</p>
            <p>We may also collect technical information such as IP addresses, device types, and usage data to improve the Services.</p>
        </section>

        <section>
            <h2>2. How We Use Your Information</h2>
            <p>Your information is used to:</p>
            <ul>
                <li>Provide and maintain the Services.</li>
                <li>Authenticate your account and manage tokens.</li>
                <li>Communicate important updates and support.</li>
                <li>Improve and customize your experience.</li>
            </ul>
        </section>

        <section>
            <h2>3. Data Sharing and Disclosure</h2>
            <p>We do not sell or rent your personal data.</p>
            <p>We may share data with trusted third-party service providers who assist us in operating the Services, under strict confidentiality agreements.</p>
        </section>

        <section>
            <h2>4. Data Security</h2>
            <p>We implement reasonable security measures to protect your personal information from unauthorized access, alteration, or disclosure.</p>
        </section>

        <section>
            <h2>5. Your Rights</h2>
            <p>You have the right to access, update, or delete your personal data by contacting us.</p>
        </section>

        <section>
            <h2>6. Cookies and Tracking</h2>
            <p>We may use cookies or similar technologies to enhance your experience. You can manage cookie preferences through your browser settings.</p>
        </section>

        <section>
            <h2>7. Changes to This Privacy Policy</h2>
            <p>We may update this policy occasionally. We will notify you by posting the updated version on our site.</p>
        </section>

        <section>
            <h2>8. Contact Us</h2>
            <p>If you have any questions about this Privacy Policy, please contact us at:</p>
            <address>
                Email: <a href="mailto:cfcbazar@gmail.com">cfcbazar@gmail.com</a><br />
                Address: <?= $safeSiteUrl ?> &amp; cc.free.bg
            </address>
        </section>

    </div>
</main>

<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/t.php",
    "Source Code"
);
?>