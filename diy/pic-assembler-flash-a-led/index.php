<?php
// /diy/pic-assembler-flash-a-led/index.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ------------------------
// Load reusable functions
// ------------------------
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (file_exists($reusablePath)) {
    require_once $reusablePath;
} else {
    die("Error: /includes/reusable.php library missing.");
}

// ------------------------
// Settings
// ------------------------
require_once __DIR__ . '/../../includes/settings_global.php';
//require_once __DIR__ . '/../../includes/settings_local.php'; // deleted
$NEED_SESSION = true;
// $NEED_LOGIN   = false;
// $NEED_CART    = false;
// $NEED_ADMIN         = false;   // 1
// $NEED_MODERATOR     = false;   // 2
// $NEED_CONTRIBUTOR   = false;   // 3
// $NEED_VIP           = false;   // 4
// $NEED_STANDARD_USER = false;   // 5
// $IS_FRONTEND        = true;
// $IS_BACKEND         = false;

// ------------------------

// --- Page metadata -----------------------------------------------------------
$url        = "diy/pic-assembler-flash-a-led/index.php";
$parent_url = "diy"; // NULL or path to parent folder, for diy/ebook/index.php the parent url is diy
$title      = "PIC Assembler: Flash an LED at ~1 Hz (PIC10F200 & PIC12F508) — Gooligum Guide";
$template   = "Generic";
$meta_title = "PIC Assembler: Flash an LED at ~1 Hz (PIC10F200 & PIC12F508) | Gooligum Tutorial & ZIP";
$meta_desc  = "Flash an LED on GP1 at ~1 Hz with PIC10F200 and PIC12F508. Covers XOR bit toggling, read-modify-write & shadow register SGPIO, delay loops, 16-page PDF summary, and Baseline-140402.zip.";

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
custom_edge_protection($conn);


// Absolute URL for canonical / share links
$full_url   = build_full_url($url);

// --- Intercept Downloads -----------------------------------------------------
$downloadHandlerPath = __DIR__ . '/../../includes/download.php';
if (file_exists($downloadHandlerPath)) {
    require_once $downloadHandlerPath;

    // Check if a specific file is requested via the '?file=' parameter
    if (isset($_GET['file'])) {
        require_download($_GET['file']);
        exit;
    }
}

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);
// <head>, CSS/JS from /assets/, nav
render_header($title, $meta_desc);

$safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
$downloadUrl = htmlspecialchars($full_url . '?file=' . urlencode('/assets/files/Baseline-140402.zip'), ENT_QUOTES, 'UTF-8');

// --- page body (high-level functions only) ---
echo '<main class="content">';
echo '<div class="container">';

echo '<h1>' . $safeTitle . '</h1>';

if (function_exists('render_project_stats')) {
    render_project_stats([
        'status'     => 'Documented',
        'build_time' => '15-25 mins',
        'learn_time' => '16-page guide',
        'experience' => 'Beginner',
    ]);
}

echo <<<HTML
<div class="info-card">
    <p><strong>Author:</strong> Gooligum Electronics (David Meiklejohn, 2012)</p>
    <p>Building on Lesson 1's working circuit, IDE, programmer, configuration, and output pin setup, Lesson 2 flashes an LED on <strong>GP1</strong> at roughly <strong>1 Hz</strong> (~500 ms per state change) on the <strong>PIC10F200</strong> or <strong>PIC12F508</strong>.</p>
    <p>In doing this, you learn:</p>
    <ul>
        <li>Using loops to create delays</li>
        <li>Variables (allocated with <code>UDATA</code> and <code>RES</code>)</li>
        <li>Using exclusive-or (<code>xorlw</code> / <code>xorwf</code>) to flip bits</li>
        <li>The "read-modify-write" problem and how a shadow register (<code>SGPIO</code>) avoids it</li>
    </ul>
    <p><strong>Project Archive:</strong> <a href="{$downloadUrl}"><strong>Download Baseline-140402.zip</strong></a> (<code>/assets/files/Baseline-140402.zip</code> — Baseline PIC project archive; the 16-page PDF is the separate study guide).</p>
</div>

<div class="warning">
    <strong>⚠️ IMPORTANT CIRCUIT &amp; CODING NOTES:</strong> Keep the 330 &Omega; resistor in series with the LED (shown on the LED cathode to <code>VSS</code>/ground in the lesson circuit with a 100 nF bypass capacitor across <code>VDD</code>–<code>VSS</code>), respect datasheet and PICkit 2/3 power limits, and use a shadow variable (such as <code>SGPIO</code>) rather than reading <code>GPIO</code> directly. Also prefix decimal literals with <code>.</code> (such as <code>.244</code>) and hex literals with <code>0x</code> in MPASM so radix changes do not alter constants.
</div>

<h2>1. Overview &amp; PDF Table of Contents</h2>
<p>Based on Gooligum Electronics' 16-page <em>Introduction to PIC Programming — Baseline Architecture and Assembly Language, Lesson 2: Flash an LED</em> (2012), assuming a nominal 4 MHz internal RC clock (1 MHz instruction rate, 1 &mu;s per standard instruction cycle; 2 cycles for <code>goto</code> or a taken skip in <code>decfsz</code>).</p>
<div class="info-card">
    <ol>
        <li><strong>Introduction &amp; Example Circuit (p. 1–2):</strong> Outlines Lesson 2's goals and reuses the Lesson 1 <strong>GP1</strong> LED + 330 &Omega; resistor + 100 nF bypass capacitor circuit on the Gooligum board (<strong>PIC10F200</strong>, jumper <code>JP12</code> on <code>GP1</code>) or LPC Demo Board (<strong>PIC12F508</strong>).</li>
        <li><strong>Creating a New Project — MPLAB 8.xx &amp; MPLAB X (p. 2–7):</strong> Shows how to base Lesson 2 on Lesson 1 using <em>Save Project As...</em> and <em>Reconfigure Active Project</em> (changing <code>U</code> to <code>C</code> and renaming the <code>.asm</code> file) in MPLAB 8, or <em>Copy...</em> and <em>Rename...</em> in MPLAB X.</li>
        <li><strong>Flashing the LED &amp; Read-Modify-Write (p. 7–11):</strong> Explains why alternating high/low with a 6 &mu;s loop flashes at ~166.7 kHz (too fast to see), introduces <code>xorwf</code> and <code>xorlw</code> with mask <code>b'000010'</code> to toggle bit 1, explains the read-modify-write hazard when reading pin voltages off <code>GPIO</code>, and introduces <code>clrf</code>, <code>movf</code>, and a shadow register (<code>SGPIO</code>) in <code>UDATA</code>.</li>
        <li><strong>Delay Loops &amp; Complete Program (p. 11–15):</strong> Covers single-cycle <code>nop</code> and two-cycle <code>goto $+1</code>, uses <code>decfsz dc1, f</code> (up to 256 iterations when starting at 0, giving 1023 cycles per inner loop), nests two 1023-cycle inner loops inside an outer loop of <code>.244</code> (<code>dc2</code>) for 499,958 cycles (~500 ms), and presents the complete PIC10F200 program (with PIC12F508 directive/<code>0x1FF</code> calibration notes).</li>
        <li><strong>Conclusion (p. 16):</strong> Summarizes project reuse, bit toggling, read-modify-write protection via shadow registers, and delay loops before moving on to the PIC12F509 and modular/reusable code in Lesson 3.</li>
    </ol>
</div>

<h2>2. System Block Diagram</h2>
<p>Visual architecture diagram styled via <code>/assets/css/styles.css</code> (no external image/JPG files required) showing 5 V power with a 100 nF bypass capacitor and ICSP/MCLR feeds into the baseline PIC core, toggling <strong>GP1</strong> at ~1 Hz via shadow register <code>SGPIO</code> and nested delay counters (<code>dc1</code>, <code>dc2</code>) through an LED and 330 &Omega; resistor to <code>VSS</code>.</p>

<div class="info-card sys-diagram-wrap">
    <div class="sys-diagram" role="img" aria-label="System Block Diagram showing 5V power with 100nF bypass and MCLR/ICSP connected to PIC10F200 or PIC12F508 toggling GP1 at approximately 1 Hz through an LED and 330 ohm resistor to ground">
        <div class="sys-col-left">
            <div class="sys-node sys-node-primary">
                <div class="sys-node-title">5V + 100nF Cap</div>
                <div class="sys-node-sub">(VDD / VSS Supply)</div>
            </div>
            <div class="sys-node sys-node-secondary">
                <div class="sys-node-title">MCLR / ICSP</div>
                <div class="sys-node-sub">(Reset &amp; Programmer)</div>
            </div>
        </div>

        <div class="sys-links-left">
            <div class="sys-arrow">
                <span class="sys-arrow-label sys-label-primary">Power</span>
                <div class="sys-arrow-line"></div>
            </div>
            <div class="sys-arrow">
                <span class="sys-arrow-label sys-label-secondary">PGD/PGC</span>
                <div class="sys-arrow-line"></div>
            </div>
        </div>

        <div class="sys-node sys-node-core">
            <div class="sys-node-title">PIC10F200 / 12F508</div>
            <div class="sys-node-sub">SGPIO, dc1/dc2, GP1</div>
        </div>

        <div class="sys-arrow sys-arrow-bus">
            <span class="sys-arrow-label sys-label-bus">~1 Hz Toggle</span>
            <div class="sys-arrow-line"></div>
        </div>

        <div class="sys-node sys-node-output">
            <div class="sys-node-title">LED + 330&Omega; to GND</div>
            <div class="sys-node-sub">500 ms Half-Period</div>
        </div>
    </div>
</div>

<h2>3. Typical Use Cases</h2>
<div class="info-card">
    <ul>
        <li><strong>Baseline PIC Timing &amp; Bit Manipulation Study:</strong> Follow the 16-page Gooligum lesson and <code>Baseline-140402.zip</code> project files to practice <code>UDATA</code>/<code>RES</code> variables, <code>SGPIO</code> shadow copies, <code>xorlw</code> toggling, and <code>decfsz</code> delay loops on PIC10F200 or PIC12F508.</li>
        <li><strong>Project Cloning &amp; IDE Workflow Practice:</strong> Duplicate and rename a working Lesson 1 MPLAB 8 or MPLAB X project to build Lesson 2 without reconfiguring device, configuration bits, or <code>OSCCAL</code> calibration from scratch.</li>
        <li><strong>Offline Archive Reference:</strong> Download <code>Baseline-140402.zip</code> to keep the baseline assembly project archive handy alongside your study notes and prepare for Lesson 3.</li>
    </ul>
</div>
HTML;

echo '</div>';
echo '</main>';

// --- mandatory footer ---
cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/pic-assembler-flash-a-led/index.php",
    "Source Code"
);
include_footer();
close_database();
?>
