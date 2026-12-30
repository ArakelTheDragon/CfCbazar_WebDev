<?php
// games/circle/index.php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url' => '/games/circle/index.php',
    'parent_url' => '/games/circle',
    'title' => 'Click the Circle Game – Fun Online Reaction & Speed Challenge',
    'template' => 'Generic',
    'meta_title' => 'Click the Circle Game – Fun Online Reaction & Speed Challenge',
    'meta_desc' => 'Play Click the Circle – a fast-paced online reaction game. Improve your speed, test your reflexes, and challenge yourself for a higher score!',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
render_header($title, $meta_desc);
?>

<style>    main.cfc-embed { margin: 0; font-family: 'Segoe UI', sans-serif; background: #fff; color: #000; padding: 12px; box-sizing: border-box; min-height: calc(100vh - 80px); }
    @media (max-width: 500px) { #controls button { padding: 12px; font-size: 1rem; width: 100%; margin: 4px 0; } }    header {      text-align: center;      padding: 20px;      font-size: 24px;    }    #controls {      text-align: center;      margin-bottom: 20px;      gap: 10px;    }    #controls button {      padding: 10px 20px;      font-size: 16px;      border: none;      border-radius: 8px;      cursor: pointer;      box-shadow: 0 2px 5px rgba(0,0,0,0.2);      background-color: #f0f0f0;    }    #controls button:disabled {      opacity: 0.5;      cursor: default;    }    #game-info {      display: flex;      justify-content: center;      gap: 40px;      margin-bottom: 10px;      font-size: 18px;    }    #timer-box {      display: none;    }    #circle {      width: 60px;      height: 60px;      border-radius: 50%;      background: linear-gradient(145deg, #ff416c, #ff4b2b);      position: absolute;      box-shadow: 0 0 15px rgba(255, 75, 43, 0.8);      cursor: pointer;      display: none;    }    #game-over {      position: absolute;      top: 50%;      left: 50%;      transform: translate(-50%, -50%);      font-size: 36px;      color: #000;      display: none;    }    footer {      text-align: center;      padding: 20px;      font-size: 14px;      background: #f9f9f9;      margin-top: 50px;    }  </style>
<main class="content cfc-embed">
<header>    <h1>Click the Circle Game</h1>    <p>Test your reflexes and reaction speed with this free online browser game.</p>  </header>  <main>    <section id="controls">      <button id="start-btn">Start</button>      <button id="pause-btn" disabled>Pause</button>      <button id="reset-btn" disabled>Reset</button>    </section>    <section id="game-info">      <div>Score: <span id="score">0</span></div>      <div id="timer-box">Time Left: <span id="timer">30</span>s</div>    </section>    <div id="circle" role="button" aria-label="Clickable circle for scoring points"></div>    <div id="game-over">      Game Over! Final Score: <span id="final-score">0</span>    </div>  </main>  <section style="padding:20px;max-width:800px;margin:auto;">    <h3>How to Play</h3>    <ul>      <li>Click the “Start” button to begin the game.</li>      <li>When the circle appears, click it to score points.</li>      <li>The circle will move after each click, so stay alert!</li>      <li>Challenge yourself to beat your personal best score.</li>    </ul>    <h3>Why Play?</h3>    <p>      Playing reaction games like Click the Circle can improve your focus, reflexes, and hand-eye coordination. It’s quick, easy to play, and completely free!    </p>  </section>  <footer>    &copy; 2025 CfCbazar | Play Free Online Games  </footer>  <script>    const circle = document.getElementById("circle");    const scoreDisplay = document.getElementById("score");    const timerDisplay = document.getElementById("timer");    const gameOverDisplay = document.getElementById("game-over");    const finalScoreDisplay = document.getElementById("final-score");    const startBtn = document.getElementById("start-btn");    const pauseBtn = document.getElementById("pause-btn");    const resetBtn = document.getElementById("reset-btn");    let score = 0;    let timeLeft = 30;    let timerInterval = null;    let gameActive = false;    function moveCircle() {      const x = Math.random() * (window.innerWidth - 60);      const y = Math.random() * (window.innerHeight - 60);      circle.style.left = `${x}px`;      circle.style.top = `${y}px`;    }    circle.onclick = () => {      if (!gameActive) return;      score++;      scoreDisplay.textContent = score;      moveCircle();    };    function updateTimer() {      timeLeft--;      if (timeLeft <= 0) endGame();    }    function startGame() {      score = 0;      timeLeft = 30;      scoreDisplay.textContent = score;      gameOverDisplay.style.display = "none";      startBtn.disabled = true;      pauseBtn.disabled = false;      resetBtn.disabled = false;      gameActive = true;      circle.style.display = "block";      moveCircle();      timerInterval = setInterval(updateTimer, 1000);    }    function pauseGame() {      if (!gameActive) return;      clearInterval(timerInterval);      gameActive = false;      pauseBtn.textContent = "Resume";    }    function resumeGame() {      if (gameActive) return;      gameActive = true;      pauseBtn.textContent = "Pause";      timerInterval = setInterval(updateTimer, 1000);    }    function resetGame() {      clearInterval(timerInterval);      gameActive = false;      startBtn.disabled = false;      pauseBtn.disabled = true;      resetBtn.disabled = true;      pauseBtn.textContent = "Pause";      circle.style.display = "none";      gameOverDisplay.style.display = "none";      scoreDisplay.textContent = "0";    }    function endGame() {      clearInterval(timerInterval);      gameActive = false;      circle.style.display = "none";      finalScoreDisplay.textContent = score;      gameOverDisplay.style.display = "block";      pauseBtn.disabled = true;    }    startBtn.addEventListener("click", startGame);    pauseBtn.addEventListener("click", () => {      gameActive ? pauseGame() : resumeGame();    });    resetBtn.addEventListener("click", resetGame);  </script>
</main>
<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/games/circle/index.php',
    'Source Code'
);