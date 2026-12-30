<?php
// games/number/index.php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url' => '/games/number/index.php',
    'parent_url' => '/games/number',
    'title' => 'Equation Challenge Game',
    'template' => 'Generic',
    'meta_title' => 'Equation Challenge Game',
    'meta_desc' => 'Solve math equations under time pressure. Test your brain and speed in the Equation Challenge!',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
render_header($title, $meta_desc);
?>

<style>
        main.cfc-embed {
            margin: 0;
            padding: 12px;
            font-family: 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #f0f4f8, #d3e8fa);
            display: flex;
            align-items: flex-start;
            justify-content: center;
            min-height: calc(100vh - 80px);
            box-sizing: border-box;
        }
        .card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            text-align: center;
            margin-top: 10px;
        }
        @media (max-width: 500px) {
          .card { padding: 16px; }
          h1 { font-size: 1.4em; }
          #question { font-size: 1.3em; }
          input[type="number"] { width: 100px; font-size: 1.1em; }
          button { width: 100%; margin: 4px 0; padding: 12px; }
        }
        .card:hover { transform: scale(1.02); }
        h1 { font-size: 1.8em; margin-bottom: 15px; color: #333; }
        #question { font-size: 1.5em; font-weight: bold; margin: 15px 0; }
        input[type="number"] {
            padding: 10px;
            font-size: 1em;
            border-radius: 8px;
            border: 1px solid #aaa;
            width: 120px;
            text-align: center;
            margin-bottom: 15px;
        }
        button {
            background-color: #007bff;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
            margin: 5px;
            transition: background 0.3s ease;
        }
        button:hover { background-color: #0056b3; }
        #timer { font-size: 1.2em; color: #d9534f; margin: 10px 0; }
        #result { margin-top: 15px; font-size: 1.2em; color: #333; }
        #reset-game { background-color: #28a745; }
        #reset-game:hover { background-color: #218838; }
    </style>
<main class="content cfc-embed">
<div class="card">
        <h1>🧩 Equation Challenge</h1>

        <div id="question"></div>
        <input type="number" id="answer" placeholder="Your answer" />

        <div>
            <button id="submit-btn">Submit</button>
            <button id="play-again-js">Play Again</button>
            <button id="reset-game">Reset Game</button>
        </div>

        <p id="timer">⏱️ Time: 30</p>
        <p id="result"></p>
    </div>

    <script>
        let correctAnswer, timeLeft, timerInterval;

        function generateValidQuestion() {
            clearInterval(timerInterval);
            timeLeft = 30;
            document.getElementById("timer").textContent = "⏱️ Time: " + timeLeft;
            document.getElementById("result").textContent = "";
            document.getElementById("answer").value = "";

            const ops = ['+','-','*','/'];
            const nums = Array.from({ length: 4 }, () => Math.floor(Math.random() * 9 + 1));
            let opsArr = Array.from({ length: 3 }, () => ops[Math.floor(Math.random() * ops.length)]);

            opsArr.forEach((op,i) => {
                if (op === '/') {
                    nums[i] = nums[i+1] * Math.floor(Math.random() * 5 + 1);
                }
            });

            const expr = `${nums[0]} ${opsArr[0]} ${nums[1]} ${opsArr[1]} ${nums[2]} ${opsArr[2]} ${nums[3]}`;
            correctAnswer = eval(expr);

            if (!Number.isInteger(correctAnswer)) return generateValidQuestion();

            document.getElementById("question").textContent = "Solve: " + expr;

            timerInterval = setInterval(() => {
                timeLeft--;
                document.getElementById("timer").textContent = "⏱️ Time: " + timeLeft;
                if (timeLeft <= 0) {
                    clearInterval(timerInterval);
                    checkAnswer();
                }
            }, 1000);
        }

        function checkAnswer() {
            const userAns = parseInt(document.getElementById("answer").value, 10);
            if (userAns === correctAnswer) {
                document.getElementById("result").textContent = "✅ Correct!";
            } else {
                document.getElementById("result").textContent =
                    `❌ Wrong! Correct answer: ${correctAnswer}`;
            }
        }

        document.getElementById('submit-btn').addEventListener('click', () => {
            clearInterval(timerInterval);
            checkAnswer();
        });

        document.getElementById('play-again-js').addEventListener('click', generateValidQuestion);

        document.getElementById('reset-game').addEventListener('click', () => {
            location.reload();
        });

        window.onload = generateValidQuestion;
    </script>
</main>
<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/games/number/index.php',
    'Source Code'
);