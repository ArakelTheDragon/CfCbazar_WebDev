<?php
// /diy/xc8_ide/index.php
// Documentation page for the XC8 Simple IDE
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
//require_once __DIR__ . '/includes/settings_local.php'; // deleted
// $NEED_SESSION = false;
// $NEED_LOGIN   = false;
// $NEED_CART    = false;
// $NEED_ADMIN         = false;   // 1
// $NEED_MODERATOR     = false;   // 2
// $NEED_CONTRIBUTOR   = false;   // 3
// $NEED_VIP           = false;   // 4
// $NEED_STANDARD_USER = false;   // 5
// $IS_FRONTEND        = true;
// $IS_BACKEND         = false;

// --- Page metadata -----------------------------------------------------------
$url        = "diy/xc8_ide/index.php";
$parent_url = "diy";
$title      = "XC8 Simple IDE — Cross-Platform PIC Compile Front-End";
$template   = "Generic";
$meta_title = "XC8 Simple IDE - Minimal Cross-Platform PIC Compile Front-End";
$meta_desc  = "A minimal Python Tkinter IDE for compiling PIC projects with Microchip XC8 v4.00. Runs on Windows, Linux and macOS, supports any XC8 device (PIC10/12/16/18), and writes the HEX file next to your source.";

// Absolute URL for canonical / share links
$full_url   = build_full_url($url);

setReturnUrl($url);

// ------------------------
// System
// ------------------------
enforce_https();
checkSystemFlags();
if (bootstrap() !== 0) {          // starts session only if $NEED_* flags require it
    exit(1);
}

custom_edge_protection($conn);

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

// --- page body (high-level functions only) ---
echo '<main class="content">';
echo '<div class="container">';

echo '<h1>' . htmlspecialchars($title) . '</h1>';

echo <<<HTML
<div class="info-card">
    <p><strong>Author:</strong> CfCbazar Group</p>
    <p>A minimal Tkinter front-end for compiling PIC C projects with XC8 v4.00.
       Pick a target MCU, edit <code>main.c</code>, press <strong>Compile</strong>, and the
       resulting Intel HEX is written into the same folder as the source file.
       Runs on <strong>Windows</strong>, <strong>Linux</strong>, and <strong>macOS</strong>.</p>
</div>

<h2>1. Overview</h2>
<p>
    This tool wraps the Microchip XC8 compiler in a small desktop application. It provides a
    single C source editor, an MCU selector, and a <strong>Compile</strong> button. The
    resulting Intel HEX file is written <strong>into the same folder as the
    <code>.c</code> source file</strong>, using the same basename
    (e.g. <code>main.c</code> &rarr; <code>main.hex</code>).
</p>

<div class="info-card">
    <p><strong>Design goal:</strong> no separate build directory, no project files, no simulator.
    Pick a folder, choose an MCU, edit <code>main.c</code>, press Compile, and grab <code>main.hex</code>.</p>
</div>

<h3>Features</h3>
<div class="info-card">
    <ul>
        <li><strong>Source editing</strong> &mdash; monospace text editor with undo support.</li>
        <li><strong>File handling</strong> &mdash; Open <code>.c</code>, Save, Save As. The current path is shown in the toolbar.</li>
        <li><strong>MCU selection</strong> &mdash; combobox with common PIC16F/18F parts, free-text entry for any XC8-supported device. Choice persists across sessions.</li>
        <li><strong>Compilation</strong> &mdash; runs <code>xc8-cc</code> (falls back to <code>xc8</code>) with <code>-mcpu=&lt;MCU&gt;</code>.</li>
        <li><strong>HEX output</strong> &mdash; <code>&lt;source&gt;.hex</code> in the same directory as the <code>.c</code> file.</li>
        <li><strong>Device Family Pack</strong> &mdash; configurable DFP path via the <em>DFP Dir</em> button; auto-hints the PIC18F pack when an 18F part is selected.</li>
        <li><strong>Build log</strong> &mdash; compiler stdout/stderr shown in a read-only pane.</li>
        <li><strong>Cross-platform</strong> &mdash; auto-detects XC8 and DFP install paths on Windows, Linux and macOS; both paths can be overridden with the toolbar buttons.</li>
    </ul>
</div>

<h2>2. System Block Diagram</h2>
<p>The workflow below mirrors the internal stages of the IDE, styled via <code>/assets/css/styles.css</code>.</p>

<div class="info-card sys-diagram-wrap">
    <div class="sys-diagram" role="img" aria-label="System Block Diagram showing C source and MCU selection feeding the XC8 compiler which produces a HEX file next to the source">
        <div class="sys-col-left">
            <div class="sys-node sys-node-primary">
                <div class="sys-node-title">C Source + MCU</div>
                <div class="sys-node-sub">(main.c, -mcpu=)</div>
            </div>
            <div class="sys-node sys-node-secondary">
                <div class="sys-node-title">XC8 + DFP</div>
                <div class="sys-node-sub">(Toolchain)</div>
            </div>
        </div>

        <div class="sys-links-left">
            <div class="sys-arrow">
                <span class="sys-arrow-label sys-label-primary">Edit / Select</span>
                <div class="sys-arrow-line"></div>
            </div>
            <div class="sys-arrow">
                <span class="sys-arrow-label sys-label-secondary">Compile</span>
                <div class="sys-arrow-line"></div>
            </div>
        </div>

        <div class="sys-node sys-node-core">
            <div class="sys-node-title">XC8 Simple IDE</div>
            <div class="sys-node-sub">Tkinter Front-End</div>
        </div>

        <div class="sys-arrow sys-arrow-bus">
            <span class="sys-arrow-label sys-label-bus">Output</span>
            <div class="sys-arrow-line"></div>
        </div>

        <div class="sys-node sys-node-output">
            <div class="sys-node-title">main.hex</div>
            <div class="sys-node-sub">Same folder as source</div>
        </div>
    </div>
</div>

<h2>3. Typical Use Cases</h2>
<div class="info-card">
    <ul>
        <li><strong>Rapid PIC Firmware Iteration:</strong> Edit a C file, hit Compile, and flash the HEX &mdash; no MPLAB X project setup required.</li>
        <li><strong>Teaching &amp; Workshops:</strong> Students see the whole edit &rarr; compile &rarr; HEX loop in one window, with the compiler output visible.</li>
        <li><strong>Multi-Device Experiments:</strong> Switch between a 16F877A and a 16F1827 in the MCU combobox without touching the build command by hand.</li>
        <li><strong>Scripted Builds:</strong> The same <code>xc8-cc</code> command printed in the log can be copied into a shell script or Makefile.</li>
    </ul>
</div>

<h2>4. Requirements</h2>
<div class="info-card">
    <ul>
        <li><strong>Python 3.9+</strong> with <code>tkinter</code>.
            On Windows use the python.org installer (the Microsoft Store build omits Tkinter).
            On Debian/Ubuntu: <code>sudo apt install python3-tk</code>.</li>
        <li><strong>Microchip XC8 v4.00</strong> &mdash; default install locations:</li>
    </ul>
    <table>
        <tr><th>OS</th><th>XC8 bin (default)</th></tr>
        <tr>
            <td>Windows</td>
            <td><code>C:\Program Files\Microchip\xc8\v4.00\bin</code></td>
        </tr>
        <tr>
            <td>Linux</td>
            <td><code>/opt/microchip/xc8/v4.00/bin</code></td>
        </tr>
        <tr>
            <td>macOS</td>
            <td><code>/Applications/microchip/xc8/v4.00/bin</code></td>
        </tr>
    </table>
    <ul>
        <li><strong>Device Family Pack(s)</strong> &mdash; the DFP that matches your target family:</li>
    </ul>
    <table>
        <tr><th>MCU family</th><th>DFP pack</th><th>Default example path (Linux)</th></tr>
        <tr>
            <td>PIC16 baseline / mid-range (16F877A, 16F628A&hellip;)</td>
            <td><code>PIC16Fxxx_DFP</code></td>
            <td><code>/opt/microchip/mplabx/v6.35/packs/Microchip/PIC16Fxxx_DFP/1.8.167/xc8</code></td>
        </tr>
        <tr>
            <td>PIC16 enhanced mid-range (16F1827, 16F1937&hellip;)</td>
            <td><code>PIC12-16F1xxx_DFP</code> / <code>PIC16F1xxxx_DFP</code></td>
            <td><code>&hellip;/packs/Microchip/PIC12-16F1xxx_DFP/&lt;ver&gt;/xc8</code></td>
        </tr>
        <tr>
            <td>PIC18F (18F452, 18F4550&hellip;)</td>
            <td><code>PIC18Fxxxx_DFP</code></td>
            <td><code>&hellip;/packs/Microchip/PIC18Fxxxx_DFP/&lt;ver&gt;/xc8</code></td>
        </tr>
    </table>
    <p>If your install lives elsewhere, use the <strong>XC8 Dir</strong> and <strong>DFP Dir</strong> buttons in the toolbar. Both paths (and the MCU) are remembered in <code>~/.xc8_ide.json</code>.</p>
</div>

<h2>5. Quick Start</h2>
<div class="info-card">
    <ol>
        <li>Launch the script: <code>python3 xc8_ide.py</code> (or <code>python xc8_ide.py</code> on Windows).</li>
        <li>Pick the target MCU in the <strong>MCU</strong> combobox (e.g. <code>16F877A</code>).</li>
        <li>Click <strong>Save As...</strong> and choose a project folder, e.g. <code>~/projects/blinky/main.c</code>.</li>
        <li>Edit the code in the left pane.</li>
        <li>Click <strong>Compile</strong> (green).</li>
        <li>The HEX appears at <code>~/projects/blinky/main.hex</code>.</li>
    </ol>
</div>

<div class="info-card">
    <p><strong>Auto-save:</strong> Compile always saves the buffer first. If the buffer has no
    path yet, it prompts with <em>Save As</em> before building.</p>
</div>

<h2>6. UI Layout</h2>
<div class="info-card">
    <table>
        <tr><th>Widget</th><th>Purpose</th></tr>
        <tr><td>Open .c</td><td>Load a C source file; updates the working directory.</td></tr>
        <tr><td>Save .c</td><td>Write the buffer back to its current path (or prompt if none).</td></tr>
        <tr><td>Save As...</td><td>Choose a new path; re-anchors the working directory.</td></tr>
        <tr><td>Compile</td><td>Save + run XC8 + report result. HEX lands beside the <code>.c</code>.</td></tr>
        <tr><td>XC8 Dir</td><td>Pick the XC8 <code>bin</code> folder (contains <code>xc8-cc</code> / <code>xc8-cc.exe</code>).</td></tr>
        <tr><td>DFP Dir</td><td>Pick the Device Family Pack <code>xc8</code> folder passed as <code>-mdfp=...</code>.</td></tr>
        <tr><td>MCU</td><td>Target device. Pick from the list or type any XC8 part (e.g. <code>16F628A</code>, <code>18F4550</code>, <code>12F675</code>). Remembered across sessions.</td></tr>
        <tr><td>Path label</td><td>Shows current file and its directory.</td></tr>
        <tr><td>Code pane</td><td>Editable source.</td></tr>
        <tr><td>Build Output</td><td>Read-only log of the exact command plus stdout/stderr.</td></tr>
    </table>
</div>

<h3>Selecting a Target MCU</h3>
<div class="info-card">
    <p>The <strong>MCU</strong> combobox sets the <code>-mcpu=</code> flag passed to XC8.
       Pick a common part from the list or type any XC8-supported device. Supported families
       through XC8 include PIC10F, PIC12F, PIC16F and PIC18F; XC16/XC32 parts are out of scope.</p>
    <ul>
        <li>The choice is saved in <code>~/.xc8_ide.json</code> and restored next launch.</li>
        <li>Selecting an <code>18F</code> part auto-hints the <code>PIC18Fxxxx_DFP</code> if it is installed
            (only when the current DFP path looks like a 16F pack). Use <strong>DFP Dir</strong> to override.</li>
        <li>Switching MCU does not rewrite the source. If the template still says
            <code>// Target: PIC16F877A</code>, the log warns you to review the
            <code>#pragma config</code> lines &mdash; they differ between 16F and 18F families.</li>
    </ul>
</div>

<h2>7. How Compilation Works</h2>
<p>When you press <strong>Compile</strong> the tool builds and runs this command:</p>
<pre><code>xc8-cc -mcpu=&lt;MCU&gt; -mdfp=&lt;DFP_DIR&gt; -O0 &lt;path&gt;/main.c -o&lt;path&gt;/main.hex</code></pre>

<div class="info-card">
    <ul>
        <li><code>cwd</code> is set to the source's directory, so XC8 intermediate files
            (<code>.p1</code>, <code>.d</code>, <code>.obj</code>, &hellip;) also land next to the source.</li>
        <li>Timeout is 120 seconds.</li>
        <li>Success requires <em>both</em> exit code&nbsp;0 and the <code>.hex</code> file to exist.</li>
        <li>On Windows the subprocess is spawned with <code>CREATE_NO_WINDOW</code> so no console window flashes on each build.</li>
        <li>If <code>xc8-cc</code> isn't in the configured folder, the IDE falls back to the system <code>PATH</code>.</li>
    </ul>
</div>

<h3>Changing the HEX destination</h3>
<p>To always write the HEX to one fixed folder regardless of the source location, replace the hex-path line with:</p>
<pre><code>hex_path = os.path.join(self.source_dir, base_name + ".hex")</code></pre>
<p>&hellip;and set <code>self.source_dir</code> from a folder picker instead of deriving it from the open file.</p>

<h2>8. Default Code Template</h2>
<p>The starter template adapts to the selected family:</p>
<ul>
    <li><strong>PIC16F</strong> &mdash; uses <code>PORTB</code> and 16F <code>#pragma config</code> keywords.</li>
    <li><strong>PIC18F</strong> &mdash; uses <code>LATB</code> (read-modify-write safe) and 18F keywords such as <code>WDTEN</code>.</li>
</ul>
<pre><code>// Target: PIC16F877A
#pragma config FOSC = XT
#pragma config WDTE = OFF
#pragma config PWRTE = OFF
#pragma config BOREN = OFF
#pragma config LVP = OFF

#include &lt;xc.h&gt;

void main(void) {
    TRISB = 0x00;
    PORTB = 0x00;
    while (1) {
        PORTB ^= 0x01;
        for (volatile unsigned char i = 0; i &lt; 255; i++) NOP();
    }
}</code></pre>

<h2>9. Troubleshooting</h2>
<div class="info-card">
    <table>
        <tr><th>Symptom</th><th>Cause &amp; Fix</th></tr>
        <tr>
            <td>&ldquo;Compiler not found at &hellip;/xc8-cc&rdquo;</td>
            <td>XC8 v4.00 isn't installed at the expected path. Install XC8, use the <em>XC8 Dir</em> button, or add XC8 to <code>PATH</code>.</td>
        </tr>
        <tr>
            <td><code>::: error: (2043) target device was not recognized</code></td>
            <td>The selected MCU isn't in the current DFP pack. Use the correct pack for that family:
                <code>PIC16Fxxx_DFP</code> for 16F baseline/mid-range (16F877A, 16F628A),
                <code>PIC12-16F1xxx_DFP</code> for 16F enhanced mid-range (16F1827, 16F1937),
                <code>PIC18Fxxxx_DFP</code> for 18F parts. Point <em>DFP Dir</em> at the matching <code>xc8</code> folder.</td>
        </tr>
        <tr>
            <td>&ldquo;XC8 Timeout&rdquo;</td>
            <td>Compilation exceeded 120 s. Usually a bad DFP path causing a long search &mdash; verify <em>DFP Dir</em>.</td>
        </tr>
        <tr>
            <td>Build failed, exit &ne; 0</td>
            <td>Syntax or config error. The full compiler message is in the <em>Build Output</em> pane.</td>
        </tr>
        <tr>
            <td><code>#pragma config</code> errors after switching MCU</td>
            <td>The template's config keywords belong to the old family. Edit the <code>#pragma</code> lines to match the selected part (e.g. 18F uses <code>WDTEN</code>, <code>FOSC = HS</code>).</td>
        </tr>
        <tr>
            <td>HEX missing after &ldquo;success&rdquo;</td>
            <td>Check the source folder for write permission and that the DFP contains the header for your MCU (e.g. <code>pic16f877a.h</code>).</td>
        </tr>
        <tr>
            <td>Tkinter missing</td>
            <td>Install via your distro (<code>sudo apt install python3-tk</code>) or use the python.org installer on Windows (Microsoft Store build omits Tkinter).</td>
        </tr>
        <tr>
            <td>Console window flashes on every build (Windows)</td>
            <td>Should be suppressed by <code>CREATE_NO_WINDOW</code>; if it still appears, run the script with <code>pythonw xc8_ide.py</code>.</td>
        </tr>
    </table>
</div>

<h2>10. Differences vs. the Full Simulator</h2>
<p>
    The original project bundled a PIC16F877A instruction simulator, a 0.91&quot; I2C OLED
    emulator, a 40-pin DIP canvas, and register inspectors. This simplified IDE removes
    all of that to focus purely on the <em>edit &rarr; compile &rarr; HEX</em> loop:
</p>
<div class="info-card">
    <table>
        <tr><th>Removed</th><th>Kept</th></tr>
        <tr>
            <td>Simulator core, OLED framebuffer, I2C log, pin canvas, register panel, Load HEX / Step / Run / Reset / Test OLED</td>
            <td>Source editor, file open/save, MCU selector, Compile button, XC8/DFP pickers, build log, path tracking, cross-platform auto-detection, preference persistence</td>
        </tr>
    </table>
</div>

<h2>11. License &amp; Notes</h2>
<p>
    The script is a standalone single file &mdash; copy it anywhere and run with Python&nbsp;3.
    XC8 and the DFP packs are Microchip products and subject to their own licenses.
</p>
HTML;

echo '</div>';
echo '</main>';

// --- mandatory footer ---
cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/xc8_ide/index.php",
    "Source Code"
);
include_footer();
close_database();
?>
