<?php
declare(strict_types=1);

/**
 * Run a shell command inside the PHP container (cfcbazar_php).
 * Does not reach the Ubuntu host or other containers.
 *
 * @param array{cwd?:string,timeout?:int,env?:array<string,string>,input?:string} $options
 * @return array{ok:bool,exit:int,stdout:string,stderr:string,error:?string,timed_out:bool}
 */
if (!function_exists('cfc_run')) {
    function cfc_run(string $command, array $options = []): array
    {
        $empty = [
            'ok' => false,
            'exit' => -1,
            'stdout' => '',
            'stderr' => '',
            'error' => null,
            'timed_out' => false,
        ];

        if ($command === '' || str_contains($command, "\0")) {
            $empty['error'] = 'Empty or invalid command.';
            return $empty;
        }

        $timeout = (int)($options['timeout'] ?? 30);
        if ($timeout < 1) {
            $timeout = 1;
        }
        if ($timeout > 180) {
            $timeout = 180;
        }

        $cwd = isset($options['cwd']) ? (string)$options['cwd'] : '/var/www/html';
        if ($cwd === '' || !is_dir($cwd)) {
            $empty['error'] = 'Working directory does not exist.';
            return $empty;
        }

        $env = null;
        if (isset($options['env']) && is_array($options['env'])) {
            $env = [];
            foreach ($options['env'] as $k => $v) {
                $env[(string)$k] = (string)$v;
            }
        }

        $input = isset($options['input']) ? (string)$options['input'] : null;
        $maxBytes = 1048576;

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        if (!function_exists('proc_open')) {
            if (!function_exists('shell_exec')) {
                $empty['error'] = 'proc_open and shell_exec are disabled.';
                return $empty;
            }
            $out = shell_exec('cd ' . escapeshellarg($cwd) . ' && ' . $command . ' 2>&1');
            $empty['stdout'] = is_string($out) ? $out : '';
            $empty['exit'] = 0;
            $empty['ok'] = true;
            $empty['error'] = 'shell_exec fallback; exit code unavailable.';
            return $empty;
        }

        $proc = @proc_open(['/bin/sh', '-c', $command], $descriptors, $pipes, $cwd, $env);
        if (!is_resource($proc)) {
            $empty['error'] = 'Failed to start process.';
            return $empty;
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        if ($input !== null && $input !== '') {
            fwrite($pipes[0], $input);
        }
        fclose($pipes[0]);

        $stdout = '';
        $stderr = '';
        $timedOut = false;
        $start = microtime(true);

        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = null;
            $except = null;
            $left = $timeout - (microtime(true) - $start);
            if ($left <= 0) {
                $timedOut = true;
                break;
            }
            $n = @stream_select($read, $write, $except, 0, (int)min(200000, $left * 1000000));
            if ($n === false) {
                break;
            }
            foreach ($read as $pipe) {
                $chunk = fread($pipe, 8192);
                if ($chunk === false || $chunk === '') {
                    continue;
                }
                if ($pipe === $pipes[1]) {
                    if (strlen($stdout) < $maxBytes) {
                        $stdout .= substr($chunk, 0, $maxBytes - strlen($stdout));
                    }
                } elseif (strlen($stderr) < $maxBytes) {
                    $stderr .= substr($chunk, 0, $maxBytes - strlen($stderr));
                }
            }
            $status = proc_get_status($proc);
            if (!$status['running']) {
                // Drain remaining.
                $stdout .= (string)stream_get_contents($pipes[1], $maxBytes - strlen($stdout));
                $stderr .= (string)stream_get_contents($pipes[2], $maxBytes - strlen($stderr));
                break;
            }
        }

        fclose($pipes[1]);
        fclose($pipes[2]);

        if ($timedOut) {
            proc_terminate($proc, 15);
            usleep(200000);
            $status = proc_get_status($proc);
            if ($status['running']) {
                proc_terminate($proc, 9);
            }
        }

        $exit = proc_close($proc);
        if ($timedOut) {
            $exit = 124;
        }

        return [
            'ok' => !$timedOut && $exit === 0,
            'exit' => $exit,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'error' => $timedOut ? 'Timed out.' : null,
            'timed_out' => $timedOut,
        ];
    }
}
