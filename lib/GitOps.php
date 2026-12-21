<?php

declare(strict_types=1);

/**
 * GitOps — обёртка git CLI для хаба (issue #15).
 * Без новых PHP-зависимостей: proc_open + таймаут + маскирование секретов.
 */
final class GitOps
{
    private const OUT_CAP = 262144;
    private const LOG_FILE = 'project-actions.log';
    private const LOG_MAX = 5242880;

    public static function hubRoot(): string
    {
        return dirname(__DIR__);
    }

    public static function repoPath(string $slug): string
    {
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/i', $slug)) {
            throw new RuntimeException('некорректный slug');
        }
        $root = realpath(self::hubRoot() . '/projects');
        $path = realpath(self::hubRoot() . '/projects/' . $slug);
        if ($root === false || $path === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('проект не найден');
        }
        if (!is_dir($path . '/.git')) {
            throw new RuntimeException('проект не является git-репозиторием');
        }
        return $path;
    }

    /**
     * @param list<string> $args
     * @return array{ok:bool,code:int,stdout:string,stderr:string,timed_out:bool}
     */
    public static function run(string $slug, array $args, int $timeout = 30): array
    {
        $path = self::repoPath($slug);
        $cmd = array_merge(['git', '-C', $path], $args);
        $env = getenv();
        $env['GIT_TERMINAL_PROMPT'] = '0';
        $env['GIT_ASKPASS'] = '/bin/true';
        $env['LC_ALL'] = 'C';
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $spec, $pipes, $path, $env);
        if (!is_resource($proc)) {
            return ['ok' => false, 'code' => -1, 'stdout' => '', 'stderr' => 'proc_open failed', 'timed_out' => false];
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $err = '';
        $timedOut = false;
        $deadline = microtime(true) + $timeout;
        while (true) {
            $read = [];
            if (!feof($pipes[1])) {
                $read[] = $pipes[1];
            }
            if (!feof($pipes[2])) {
                $read[] = $pipes[2];
            }
            if ($read === []) {
                break;
            }
            $write = null;
            $except = null;
            stream_select($read, $write, $except, 0, 200000);
            foreach ($read as $stream) {
                $chunk = fread($stream, 8192);
                if ($chunk === false || $chunk === '') {
                    continue;
                }
                if ($stream === $pipes[1]) {
                    $out .= $chunk;
                } else {
                    $err .= $chunk;
                }
            }
            if (strlen($out) > self::OUT_CAP) {
                $out = substr($out, 0, self::OUT_CAP) . "\n[обрезано по лимиту вывода]";
            }
            if (strlen($err) > self::OUT_CAP) {
                $err = substr($err, 0, self::OUT_CAP) . "\n[обрезано по лимиту вывода]";
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($proc, 9);
                break;
            }
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($timedOut) {
            $code = -1;
            $err .= "\n[прервано по таймауту {$timeout}s]";
        }
        return ['ok' => $code === 0, 'code' => $code, 'stdout' => $out, 'stderr' => $err, 'timed_out' => $timedOut];
    }

    public static function mask(string $text): string
    {
        $text = preg_replace('/(password|token|secret|authorization)\s*[=:]\s*\S+/i', '$1=[скрыто]', $text) ?? $text;
        $text = preg_replace('/Bearer\s+\S+/i', 'Bearer [скрыто]', $text) ?? $text;
        return $text;
    }

    public static function appendLog(string $slug, array $entry): void
    {
        $dir = self::hubRoot() . '/data';
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        $file = $dir . '/' . self::LOG_FILE;
        if (is_file($file) && filesize($file) > self::LOG_MAX) {
            for ($i = 4; $i >= 1; $i--) {
                $from = $file . '.' . $i;
                $to = $file . '.' . ($i + 1);
                if (is_file($from)) {
                    rename($from, $to);
                }
            }
            rename($file, $file . '.1');
        }
        $entry['ts'] = gmdate('c');
        $entry['slug'] = $slug;
        $entry['user'] = (string)($_SESSION['gitid_nickname'] ?? get_current_user());
        if (isset($entry['stderr'])) {
            $entry['stderr'] = mb_substr(self::mask((string)$entry['stderr']), 0, 500);
        }
        file_put_contents($file, json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    }

    /** @return list<array<string,mixed>> */
    public static function readLog(string $slug, int $limit = 20, bool $errorsOnly = false): array
    {
        $file = self::hubRoot() . '/data/' . self::LOG_FILE;
        if (!is_file($file)) {
            return [];
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $rows = [];
        foreach (array_reverse($lines) as $line) {
            $row = json_decode($line, true);
            if (!is_array($row) || ($row['slug'] ?? '') !== $slug) {
                continue;
            }
            if ($errorsOnly && ($row['result'] ?? '') === 'ok') {
                continue;
            }
            $rows[] = $row;
            if (count($rows) >= $limit) {
                break;
            }
        }
        return $rows;
    }

    /** @return array<string,mixed> */
    public static function overview(string $slug): array
    {
        $branch = self::run($slug, ['rev-parse', '--abbrev-ref', 'HEAD']);
        $head = self::run($slug, ['rev-parse', '--short', 'HEAD']);
        $status = self::run($slug, ['status', '--porcelain']);
        $log = self::run($slug, ['log', '-5', '--date=short', '--format=%h%x09%ad%x09%s']);
        $tags = self::run($slug, ['tag', '--sort=-v:refname']);
        $remotes = self::run($slug, ['remote']);
        $dirty = array_values(array_filter(explode("\n", trim($status['stdout']))));
        $commits = [];
        foreach (array_filter(explode("\n", trim($log['stdout']))) as $line) {
            $parts = explode("\t", $line, 3);
            $commits[] = ['sha' => $parts[0] ?? '', 'date' => $parts[1] ?? '', 'subject' => $parts[2] ?? ''];
        }
        $version = null;
        $composer = self::repoPath($slug) . '/composer.json';
        if (is_file($composer)) {
            $json = json_decode((string)file_get_contents($composer), true);
            $version = is_array($json) ? ($json['version'] ?? null) : null;
        }
        return [
            'branch' => trim($branch['stdout']),
            'head' => trim($head['stdout']),
            'dirty_count' => count($dirty),
            'dirty' => array_slice($dirty, 0, 50),
            'commits' => $commits,
            'tags' => array_slice(array_values(array_filter(explode("\n", trim($tags['stdout'])))), 0, 5),
            'remotes' => array_values(array_filter(explode("\n", trim($remotes['stdout'])))),
            'composer_version' => $version,
        ];
    }

    /** @return list<array<string,string>> */
    public static function reflogList(string $slug, int $limit = 30): array
    {
        $r = self::run($slug, ['reflog', 'show', '-n', (string)$limit, '--date=iso', '--format=%h%x09%gd%x09%gs', 'HEAD']);
        $rows = [];
        foreach (array_filter(explode("\n", trim($r['stdout']))) as $line) {
            $parts = explode("\t", $line, 3);
            $rows[] = ['sha' => $parts[0] ?? '', 'entry' => $parts[1] ?? '', 'subject' => $parts[2] ?? ''];
        }
        return $rows;
    }
}
