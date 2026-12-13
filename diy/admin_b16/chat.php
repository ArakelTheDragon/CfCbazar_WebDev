<?php
// /diy/admin_b16/chat.php

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

$NEED_SESSION = 1;
$NEED_LOGIN = 1;
$NEED_ADMIN = 1;

require_once __DIR__ . '/../../includes/reusable.php';
require_once __DIR__ . '/../../includes/settings_global.php';

enforce_https();
checkSystemFlags();
bootstrap();

if (session_status() !== PHP_SESSION_ACTIVE) {
    if (!session_start()) {
        exit('B16 Chat: Unable to start session.');
    }
}

const B16_CHAT_VOCAB_FILE = __DIR__ . '/chat_vocab_v5.json';
const B16_CHAT_LOCK_FILE = __DIR__ . '/chat_vocab_v5.lock';

const B16_CHAT_FRONTEND_ID = 1;
const B16_CHAT_TOKEN_MIN = 2;
const B16_CHAT_TOKEN_BASE = 253;
const B16_CHAT_MAX_INPUT_TOKENS = 15;

if (empty($_SESSION['b16_csrf'])) {
    $_SESSION['b16_csrf'] = bin2hex(random_bytes(32));
}

$b16Csrf = (string)$_SESSION['b16_csrf'];

/*
 * JSON response helper.
 */
function b16_chat_json(array $data, int $status = 200): never
{
    http_response_code($status);

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/*
 * CSRF verification.
 */
function b16_chat_check_csrf(array $request): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (!session_start()) {
            b16_chat_json([
                'success' => false,
                'error' => 'Unable to start PHP session.',
                'endpoint' => 'chat.php'
            ], 500);
        }
    }

    $provided = (string)($request['csrf'] ?? '');
    $stored = (string)($_SESSION['b16_csrf'] ?? '');

    if (
        $provided === '' ||
        $stored === '' ||
        !hash_equals($stored, $provided)
    ) {
        b16_chat_json([
            'success' => false,
            'error' => 'Invalid or expired CSRF token.',
            'endpoint' => 'chat.php',
            'debug' => [
                'session_active' => session_status() === PHP_SESSION_ACTIVE,
                'session_id_present' => session_id() !== '',
                'token_received' => $provided !== '',
                'token_stored' => $stored !== '',
                'token_lengths' => [
                    'received' => strlen($provided),
                    'stored' => strlen($stored)
                ]
            ]
        ], 403);
    }
}

/*
 * Vocabulary file locking.
 */
function b16_chat_with_lock(callable $callback): mixed
{
    $handle = fopen(B16_CHAT_LOCK_FILE, 'c');

    if (!$handle) {
        throw new RuntimeException(
            'Unable to open vocabulary lock file.'
        );
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException(
                'Unable to lock vocabulary file.'
            );
        }

        return $callback();

    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/*
 * Load vocabulary.
 */
function b16_chat_load_vocab(): array
{
    if (!is_file(B16_CHAT_VOCAB_FILE)) {
        return [
            'version' => 5,
            'word_to_id' => [],
            'next_id' => 0
        ];
    }

    $json = file_get_contents(B16_CHAT_VOCAB_FILE);

    if ($json === false || $json === '') {
        throw new RuntimeException(
            'Unable to read chat vocabulary.'
        );
    }

    $data = json_decode($json, true);

    if (
        !is_array($data) ||
        (int)($data['version'] ?? 0) !== 5 ||
        !is_array($data['word_to_id'] ?? null)
    ) {
        throw new RuntimeException(
            'Invalid chat vocabulary file.'
        );
    }

    $data['next_id'] = max(
        0,
        (int)($data['next_id'] ?? 0)
    );

    return $data;
}

/*
 * Save vocabulary.
 */
function b16_chat_save_vocab(array $vocab): void
{
    $json = json_encode(
        $vocab,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    );

    if ($json === false) {
        throw new RuntimeException(
            'Unable to encode chat vocabulary.'
        );
    }

    $temporaryFile = B16_CHAT_VOCAB_FILE . '.tmp';

    if (
        file_put_contents(
            $temporaryFile,
            $json,
            LOCK_EX
        ) === false
    ) {
        throw new RuntimeException(
            'Unable to write chat vocabulary.'
        );
    }

    if (!rename($temporaryFile, B16_CHAT_VOCAB_FILE)) {
        @unlink($temporaryFile);

        throw new RuntimeException(
            'Unable to replace chat vocabulary.'
        );
    }
}

/*
 * Split text into word, punctuation and whitespace tokens.
 */
function b16_chat_split_tokens(string $text): array
{
    if ($text === '') {
        return [];
    }

    $matched = preg_match_all(
        '/\s+|[\p{L}\p{N}_]+|[^\s\p{L}\p{N}_]+/u',
        $text,
        $matches
    );

    if ($matched === false) {
        throw new InvalidArgumentException(
            'Text is not valid UTF-8.'
        );
    }

    return $matches[0] ?? [];
}

/*
 * Convert vocabulary ID into two bytes.
 */
function b16_chat_id_to_bytes(int $id): array
{
    if ($id < 0 || $id >= 64009) {
        throw new RuntimeException(
            'Vocabulary token ID is out of range.'
        );
    }

    return [
        B16_CHAT_TOKEN_MIN + intdiv(
            $id,
            B16_CHAT_TOKEN_BASE
        ),
        B16_CHAT_TOKEN_MIN + (
            $id % B16_CHAT_TOKEN_BASE
        )
    ];
}

/*
 * Convert two bytes into vocabulary ID.
 */
function b16_chat_bytes_to_id(int $high, int $low): int
{
    if (
        $high < 2 || $high > 254 ||
        $low < 2 || $low > 254
    ) {
        throw new InvalidArgumentException(
            'Invalid vocabulary token bytes.'
        );
    }

    return (
        ($high - 2) * B16_CHAT_TOKEN_BASE
    ) + ($low - 2);
}

/*
 * Encode text.
 *
 * The first byte is always 0x01.
 */
function b16_chat_encode(string $text, array &$vocab): array
{
    $tokens = b16_chat_split_tokens($text);

    if (count($tokens) > B16_CHAT_MAX_INPUT_TOKENS) {
        $tokens = array_slice(
            $tokens,
            -B16_CHAT_MAX_INPUT_TOKENS
        );
    }

    $bytes = [B16_CHAT_FRONTEND_ID];

    foreach ($tokens as $token) {

        if (!array_key_exists(
            $token,
            $vocab['word_to_id']
        )) {
            $id = (int)$vocab['next_id'];

            if ($id >= 64009) {
                throw new RuntimeException(
                    'Chat vocabulary is full.'
                );
            }

            $vocab['word_to_id'][$token] = $id;
            $vocab['next_id'] = $id + 1;
        }

        $id = (int)$vocab['word_to_id'][$token];

        $bytes = array_merge(
            $bytes,
            b16_chat_id_to_bytes($id)
        );
    }

    return $bytes;
}

/*
 * Decode output bytes into text.
 */
function b16_chat_decode(array $bytes, array $vocab): string
{
    $idToWord = [];

    foreach ($vocab['word_to_id'] as $word => $id) {
        $idToWord[(int)$id] = (string)$word;
    }

    $text = '';
    $count = count($bytes);

    for ($i = 0; $i + 1 < $count; $i += 2) {

        $high = (int)$bytes[$i];
        $low = (int)$bytes[$i + 1];

        try {
            $id = b16_chat_bytes_to_id($high, $low);
        } catch (Throwable) {
            continue;
        }

        if (array_key_exists($id, $idToWord)) {
            $text .= $idToWord[$id];
        }
    }

    return $text;
}

/*
 * Frontend vocabulary API.
 */
if (isset($_GET['frontend_api'])) {

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        b16_chat_json([
            'success' => false,
            'error' => 'POST requests only.',
            'endpoint' => 'chat.php'
        ], 405);
    }

    $raw = file_get_contents('php://input');
    $request = json_decode((string)$raw, true);

    if (!is_array($request)) {
        b16_chat_json([
            'success' => false,
            'error' => 'Invalid JSON request.',
            'endpoint' => 'chat.php'
        ], 400);
    }

    b16_chat_check_csrf($request);

    $action = strtolower(
        trim((string)($request['action'] ?? ''))
    );

    try {

        $result = b16_chat_with_lock(
            function () use ($action, $request): array {

                $vocab = b16_chat_load_vocab();

                switch ($action) {

                    case 'encode':

                        $text = (string)($request['text'] ?? '');

                        $bytes = b16_chat_encode(
                            $text,
                            $vocab
                        );

                        b16_chat_save_vocab($vocab);

                        return [
                            'success' => true,
                            'input' => $bytes,
                            'tokens' => count(
                                b16_chat_split_tokens($text)
                            ),
                            'vocabulary_size' => count(
                                $vocab['word_to_id']
                            )
                        ];

                    case 'decode':

                        $bytes = $request['bytes'] ?? [];

                        if (!is_array($bytes)) {
                            throw new InvalidArgumentException(
                                'Bytes must be an array.'
                            );
                        }

                        return [
                            'success' => true,
                            'text' => b16_chat_decode(
                                $bytes,
                                $vocab
                            )
                        ];

                    case 'vocab_status':

                        return [
                            'success' => true,
                            'vocabulary_size' => count(
                                $vocab['word_to_id']
                            ),
                            'maximum_tokens' => 64009
                        ];

                    default:

                        throw new InvalidArgumentException(
                            'Unknown frontend action.'
                        );
                }
            }
        );

        b16_chat_json($result);

    } catch (InvalidArgumentException $e) {

        b16_chat_json([
            'success' => false,
            'error' => $e->getMessage(),
            'endpoint' => 'chat.php'
        ], 400);

    } catch (Throwable $e) {

        error_log('[B16 Chat] ' . $e->getMessage());

        b16_chat_json([
            'success' => false,
            'error' => $e->getMessage(),
            'endpoint' => 'chat.php'
        ], 500);
    }
}

/*
 * Render normal chat page.
 */
if (function_exists('render_header')) {
    render_header();
}
?>

<div class="container">

    <h1>B16 Chat — 32-Byte Associative Model</h1>

    <p>
        Generic byte model with a separate chat vocabulary.
        Chat frontend identifier: <strong>0x01</strong>.
    </p>

    <section class="b16-panel">

        <h2>Model status</h2>

        <div id="b16Status">
            Loading model status...
        </div>

        <button type="button" id="b16Refresh">
            Refresh status
        </button>

    </section>

    <section class="b16-panel">

        <h2>Chat</h2>

        <div id="b16Messages" class="b16-messages"></div>

        <label for="b16Message">Message</label>

        <textarea
            id="b16Message"
            rows="3"
            placeholder="Enter a message..."
        ></textarea>

        <button type="button" id="b16Send">
            Send
        </button>

        <button type="button" id="b16Clear">
            Clear display
        </button>

    </section>

    <section class="b16-panel">

        <h2>Train from examples</h2>

        <p>
            Enter one example per line using:
            <code>input | expected output</code>
        </p>

        <textarea
            id="b16Corpus"
            rows="8"
            placeholder="hello | hello there&#10;how are you | I am fine"
        ></textarea>

        <button type="button" id="b16Train">
            Train examples
        </button>

        <div id="b16TrainResult"></div>

    </section>

    <section class="b16-panel">

        <h2>Model controls</h2>

        <p>
            Reset removes the v5 model weights.
            It does not delete the chat vocabulary.
        </p>

        <button type="button" id="b16Reset">
            Reset v5 model
        </button>

    </section>

</div>

<style>
.b16-panel {
    margin: 20px 0;
    padding: 16px;
    border: 1px solid var(--border-color, #ccc);
    border-radius: 8px;
}

.b16-messages {
    min-height: 180px;
    max-height: 420px;
    overflow-y: auto;
    padding: 12px;
    margin-bottom: 12px;
    border: 1px solid var(--border-color, #ccc);
    border-radius: 6px;
}

.b16-message {
    margin: 8px 0;
    padding: 9px 12px;
    border-radius: 6px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.b16-user {
    background: var(--card-background, #e8eef8);
}

.b16-bot {
    background: var(--secondary-background, #eeeeee);
}

.b16-panel textarea {
    display: block;
    box-sizing: border-box;
    width: 100%;
    margin: 8px 0 12px;
}
</style>

<script>
(() => {
    'use strict';

    const csrf = <?= json_encode($b16Csrf) ?>;

    const apiUrl = 'api.php';
    const frontendUrl = 'chat.php?frontend_api=1';

    const statusBox = document.getElementById('b16Status');
    const messagesBox = document.getElementById('b16Messages');
    const messageInput = document.getElementById('b16Message');
    const trainResult = document.getElementById('b16TrainResult');

    async function postJson(url, data) {

        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                ...data,
                csrf: csrf
            })
        });

        const result = await response.json();

        if (!response.ok || !result.success) {

            let message = result.error || 'Request failed.';

            if (result.endpoint) {
                message += ' Endpoint: ' + result.endpoint;
            }

            if (result.debug) {
                message += ' Debug: ' + JSON.stringify(result.debug);
            }

            throw new Error(message);
        }

        return result;
    }

    async function frontend(action, data = {}) {

        return postJson(frontendUrl, {
            action: action,
            ...data
        });
    }

    async function model(action, data = {}) {

        return postJson(apiUrl, {
            action: action,
            ...data
        });
    }

    function addMessage(text, type) {

        const item = document.createElement('div');

        item.className = 'b16-message ' +
            (type === 'user' ? 'b16-user' : 'b16-bot');

        const label = document.createElement('strong');

        label.textContent = type === 'user' ? 'You: ' : 'B16: ';

        const content = document.createElement('span');

        content.textContent = text;

        item.appendChild(label);
        item.appendChild(content);

        messagesBox.appendChild(item);

        messagesBox.scrollTop = messagesBox.scrollHeight;
    }

    async function refreshStatus() {

        try {

            const result = await model('status');

            const vocab = await frontend('vocab_status');

            statusBox.textContent =
                'Version: ' + result.version +
                ' | Training samples: ' + result.training_samples +
                ' | Features: ' + result.features +
                ' | Weights: ' + result.weights +
                ' | Chat vocabulary: ' + vocab.vocabulary_size +
                ' / ' + vocab.maximum_tokens;

        } catch (error) {

            statusBox.textContent = 'Error: ' + error.message;
        }
    }

    async function sendMessage() {

        const text = messageInput.value.trim();

        if (!text) {
            return;
        }

        messageInput.value = '';

        addMessage(text, 'user');

        try {

            const encoded = await frontend('encode', {
                text: text
            });

            const prediction = await model('predict', {
                input: encoded.input
            });

            if (!prediction.output.length) {

                addMessage(
                    'No learned response yet. Train the model with examples.',
                    'bot'
                );

                return;
            }

            const decoded = await frontend('decode', {
                bytes: prediction.output
            });

            addMessage(
                decoded.text || '[No known vocabulary tokens in output]',
                'bot'
            );

        } catch (error) {

            addMessage('Error: ' + error.message, 'bot');
        }

        refreshStatus();
    }

    async function trainCorpus() {

        const lines = document.getElementById('b16Corpus')
            .value.split(/\r?\n/);

        let trained = 0;
        let skipped = 0;

        const errors = [];

        trainResult.textContent = 'Training...';

        for (let i = 0; i < lines.length; i++) {

            const line = lines[i].trim();

            if (!line) {
                continue;
            }

            const separator = line.indexOf('|');

            if (separator < 0) {

                skipped++;

                errors.push(
                    'Line ' + (i + 1) + ': missing | separator'
                );

                continue;
            }

            const prompt = line.slice(0, separator).trim();
            const answer = line.slice(separator + 1).trim();

            if (!prompt || !answer) {

                skipped++;

                errors.push(
                    'Line ' + (i + 1) + ': empty prompt or answer'
                );

                continue;
            }

            try {

                const encodedInput = await frontend('encode', {
                    text: prompt
                });

                const encodedOutput = await frontend('encode', {
                    text: answer
                });

                const inputBytes = encodedInput.input;

                // Remove the frontend identifier from the output.
                const outputBytes = encodedOutput.input.slice(1);

                const limitedOutput = outputBytes.slice(0, 32);

                if (!limitedOutput.length) {

                    skipped++;

                    errors.push(
                        'Line ' + (i + 1) + ': no output bytes'
                    );

                    continue;
                }

                await model('train', {
                    input: inputBytes,
                    output: limitedOutput
                });

                trained++;

            } catch (error) {

                skipped++;

                errors.push(
                    'Line ' + (i + 1) + ': ' + error.message
                );
            }
        }

        trainResult.textContent =
            'Training complete. Trained: ' + trained +
            ' | Skipped: ' + skipped +
            (errors.length ? '\n' + errors.join('\n') : '');

        refreshStatus();
    }

    async function resetModel() {

        if (!confirm('Reset the B16 v5 model weights?')) {
            return;
        }

        try {

            const result = await model('reset');

            trainResult.textContent = result.message;

            refreshStatus();

        } catch (error) {

            trainResult.textContent = 'Error: ' + error.message;
        }
    }

    document.getElementById('b16Send')
        .addEventListener('click', sendMessage);

    document.getElementById('b16Refresh')
        .addEventListener('click', refreshStatus);

    document.getElementById('b16Train')
        .addEventListener('click', trainCorpus);

    document.getElementById('b16Reset')
        .addEventListener('click', resetModel);

    document.getElementById('b16Clear')
        .addEventListener('click', () => {
            messagesBox.replaceChildren();
        });

    messageInput.addEventListener('keydown', event => {

        if (event.key === 'Enter' && !event.shiftKey) {

            event.preventDefault();

            sendMessage();
        }
    });

    refreshStatus();

})();
</script>

<?php
if (function_exists('include_footer')) {
    include_footer();
}
?>