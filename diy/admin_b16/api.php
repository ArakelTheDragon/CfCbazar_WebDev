<?php
// /diy/admin_b16/api.php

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
        http_response_code(500);
        exit('B16 API: Unable to start session.');
    }
}

require_once __DIR__ . '/../../includes/tiny_model.php';

const B16_MODEL_FILE = __DIR__ . '/associations_b16_v5.json';
const B16_LOCK_FILE = __DIR__ . '/associations_b16_v5.lock';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function b16_json_response(array $data, int $status = 200): never
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

function b16_check_csrf(array $request): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (!session_start()) {
            b16_json_response([
                'success' => false,
                'error' => 'Unable to start PHP session.',
                'endpoint' => 'api.php'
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
        b16_json_response([
            'success' => false,
            'error' => 'Invalid or expired CSRF token.',
            'endpoint' => 'api.php',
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

function b16_read_request(): array
{
    $raw = file_get_contents('php://input');

    if ($raw === false || $raw === '') {
        b16_json_response([
            'success' => false,
            'error' => 'Empty request body.',
            'endpoint' => 'api.php'
        ], 400);
    }

    $data = json_decode($raw, true);

    if (!is_array($data)) {
        b16_json_response([
            'success' => false,
            'error' => 'Request body must be valid JSON.',
            'endpoint' => 'api.php'
        ], 400);
    }

    return $data;
}

function b16_with_lock(callable $callback): mixed
{
    $handle = fopen(B16_LOCK_FILE, 'c');

    if (!$handle) {
        throw new RuntimeException('Unable to open model lock file.');
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('Unable to lock model file.');
        }

        return $callback();

    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function b16_load_model(): TinyContextToBytesModel
{
    if (!is_file(B16_MODEL_FILE)) {
        return new TinyContextToBytesModel();
    }

    $json = file_get_contents(B16_MODEL_FILE);

    if ($json === false || $json === '') {
        throw new RuntimeException('Unable to read model file.');
    }

    return TinyContextToBytesModel::fromJson($json);
}

function b16_save_model(TinyContextToBytesModel $model): void
{
    $json = json_encode(
        $model->export(),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    );

    if ($json === false) {
        throw new RuntimeException('Unable to encode model JSON.');
    }

    $temporaryFile = B16_MODEL_FILE . '.tmp';

    if (file_put_contents($temporaryFile, $json, LOCK_EX) === false) {
        throw new RuntimeException('Unable to write temporary model file.');
    }

    if (!rename($temporaryFile, B16_MODEL_FILE)) {
        @unlink($temporaryFile);
        throw new RuntimeException('Unable to replace model file.');
    }
}

/*
 * Only POST requests are accepted.
 */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    b16_json_response([
        'success' => false,
        'error' => 'POST requests only.',
        'endpoint' => 'api.php'
    ], 405);
}

$request = b16_read_request();

b16_check_csrf($request);

$action = strtolower(trim((string)($request['action'] ?? '')));

try {
    $result = b16_with_lock(
        function () use ($action, $request): array {

            $model = b16_load_model();

            switch ($action) {

                case 'status':

                    return [
                        'success' => true,
                        'version' => TinyContextToBytesModel::VERSION,
                        'input_size' => TinyContextToBytesModel::INPUT_SIZE,
                        'output_size' => TinyContextToBytesModel::OUTPUT_SIZE,
                        'training_samples' => $model->getTrainingSamples(),
                        'features' => $model->getFeatureCount(),
                        'weights' => $model->getWeightCount(),
                        'model_exists' => is_file(B16_MODEL_FILE)
                    ];

                case 'predict':

                    if (
                        !isset($request['input']) ||
                        !is_array($request['input'])
                    ) {
                        throw new InvalidArgumentException(
                            'Missing input byte array.'
                        );
                    }

                    $prediction = $model->predict($request['input']);

                    return [
                        'success' => true,
                        'output' => $prediction['output'],
                        'scores' => $prediction['scores'],
                        'matched_features' => $prediction['matched_features']
                    ];

                case 'train':

                    if (
                        !isset($request['input']) ||
                        !is_array($request['input']) ||
                        !isset($request['output']) ||
                        !is_array($request['output'])
                    ) {
                        throw new InvalidArgumentException(
                            'Training requires input and output byte arrays.'
                        );
                    }

                    $training = $model->train(
                        $request['input'],
                        $request['output']
                    );

                    b16_save_model($model);

                    return [
                        'success' => true,
                        'training' => $training,
                        'features' => $model->getFeatureCount(),
                        'weights' => $model->getWeightCount()
                    ];

                case 'reset':

                    $model->reset();

                    b16_save_model($model);

                    return [
                        'success' => true,
                        'message' => 'B16 v5 model reset.',
                        'training_samples' => 0,
                        'features' => 0,
                        'weights' => 0
                    ];

                default:

                    throw new InvalidArgumentException(
                        'Unknown API action.'
                    );
            }
        }
    );

    b16_json_response($result);

} catch (InvalidArgumentException $e) {

    b16_json_response([
        'success' => false,
        'error' => $e->getMessage(),
        'endpoint' => 'api.php'
    ], 400);

} catch (Throwable $e) {

    error_log('[B16 API] ' . $e->getMessage());

    b16_json_response([
        'success' => false,
        'error' => $e->getMessage(),
        'endpoint' => 'api.php'
    ], 500);
}