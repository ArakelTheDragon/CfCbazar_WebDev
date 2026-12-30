<?php
// games/flop/index.php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url' => '/games/flop/index.php',
    'parent_url' => '/games/flop',
    'title' => 'Flappy Bird — Free Game',
    'template' => 'Generic',
    'meta_title' => 'Flappy Bird — Free Game',
    'meta_desc' => 'Play Flappy Bird on CfCbazar. No login or tokens required. Just tap to flap and dodge the pipes!',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
render_header($title, $meta_desc);
?>

<style>
    main.cfc-embed {
      margin: 0; padding: 10px; min-height: calc(100vh - 80px);
      background: #222;
      display: flex; flex-direction: column;
      align-items: center; font-family: sans-serif; color: white;
      box-sizing: border-box;
    }
    #game-wrapper {
      position: relative;
      width: 100%;
      max-width: 360px;
      aspect-ratio: 9/16;
    }
    canvas {
      width: 100%; height: 100%;
      background: #70c5ce;
      border-radius: 8px;
      image-rendering: pixelated;
      touch-action: none;
    }
  </style>
<main class="content cfc-embed">
<div id="game-wrapper">
      <canvas id="game" width="360" height="640"></canvas>
  </div>

  <script>
  const canvas = document.getElementById('game');
  const ctx = canvas.getContext('2d');
  const W = canvas.width, H = canvas.height;

  const gap = 160, wPipe = 60, groundH = 100, groundSpeed = 1.0, spawnRate = 120;
  const bird = { x: 80, y: H/2, r: 16, vel: 0, gravity: 0.4, jump: -7 };
  let pipes = [], groundX = 0, frame = 0, score = 0, best = 0, over = false;

  function update() {
    bird.vel += bird.gravity;
    bird.y += bird.vel;

    if (bird.y + bird.r > H - groundH || bird.y - bird.r < 0) over = true;
    if (frame % spawnRate === 0) spawnPipes();

    pipes.forEach(p => {
      p.x -= groundSpeed;
      if (!p.passed && p.x + wPipe < bird.x - bird.r) {
        score += 0.5;
        p.passed = true;
      }
      if (bird.x + bird.r > p.x && bird.x - bird.r < p.x + wPipe &&
          bird.y + bird.r > p.y && bird.y - bird.r < p.y + p.h) over = true;
    });

    pipes = pipes.filter(p => p.x + wPipe > 0);
    groundX = (groundX - groundSpeed) % W;

    if (over) {
      best = Math.max(best, score);
      setTimeout(() => location.reload(), 2000);
    }

    frame++;
  }

  function draw() {
    const grad = ctx.createLinearGradient(0,0,0,H);
    grad.addColorStop(0,'#70c5ce');
    grad.addColorStop(1,'#b2ebf2');
    ctx.fillStyle = grad;
    ctx.fillRect(0,0,W,H);

    pipes.forEach(p => {
      const grad = ctx.createLinearGradient(p.x,p.y,p.x+wPipe,p.y+p.h);
      grad.addColorStop(0,'#5aae45');
      grad.addColorStop(1,'#478f32');
      ctx.fillStyle = grad;
      ctx.fillRect(p.x,p.y,wPipe,p.h);

      ctx.fillStyle = '#3f7f20';
      ctx.fillRect(p.x-4, p.y-8, wPipe+8, 8);
      ctx.fillRect(p.x-4, p.y+p.h, wPipe+8, 8);
    });

    ctx.fillStyle = '#ded895';
    ctx.fillRect(0, H-groundH, W, groundH);

    ctx.fillStyle = '#6bae3f';
    for (let i = -groundX; i < W; i += 40) {
      ctx.beginPath();
      ctx.moveTo(i, H-groundH);
      ctx.lineTo(i+20, H-groundH-15);
      ctx.lineTo(i+40, H-groundH);
      ctx.fill();
    }

    const angle = Math.min(Math.max(bird.vel/10, -1), 1);
    ctx.save();
    ctx.translate(bird.x, bird.y);
    ctx.rotate(angle);

    ctx.fillStyle = '#ffe24d';
    ctx.beginPath();
    ctx.arc(0,0,bird.r,0,Math.PI*2);
    ctx.fill();

    ctx.fillStyle = '#ff9933';
    ctx.beginPath();
    ctx.moveTo(bird.r,0);
    ctx.lineTo(bird.r+8,4);
    ctx.lineTo(bird.r+8,-4);
    ctx.fill();

    ctx.restore();

    ctx.fillStyle = '#fff';
    ctx.font = '28px sans-serif';
    ctx.fillText(`Score: ${Math.floor(score)}`, 20, 50);
    ctx.fillText(`Best: ${best}`, 20, 90);

    if (over) {
      ctx.fillStyle = 'rgba(0,0,0,0.5)';
      ctx.fillRect(0, 0, W, H);

      ctx.fillStyle = '#ffdddd';
      ctx.font = '48px sans-serif';
      ctx.fillText('Game Over', 60, H / 2 - 20);

      ctx.font = '24px sans-serif';
      ctx.fillText('Click or Space to Restart', 30, H / 2 + 30);
    }
  }

  function spawnPipes() {
    const topH = 50 + Math.random() * (H - groundH - gap - 100);
    pipes.push({ x: W, y: 0, h: topH, passed: false });
    pipes.push({ x: W, y: topH + gap, h: H - groundH - topH - gap, passed: false });
  }

  function flap() {
    if (over) location.reload();
    else bird.vel = bird.jump;
  }

  function loop() {
    update();
    draw();
    if (!over) requestAnimationFrame(loop);
  }

  canvas.addEventListener('mousedown', flap);
  window.addEventListener('keydown', e => {
    if (e.code === 'Space') flap();
  });

  loop();
  </script>
</main>
<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/games/flop/index.php',
    'Source Code'
);