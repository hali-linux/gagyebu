<?php
/**
 * 데이터베이스(PDO / MySQL·MariaDB) 도우미
 */
defined('APP_ROOT') || exit;

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $host = (string) config('db.host', 'localhost');
    $port = (int) config('db.port', 3306);
    $name = (string) config('db.name', '');
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    // 'localhost:/path/to.sock' 형태의 소켓 지정 지원
    if (strpos($host, ':/') !== false) {
        [$h, $socket] = explode(':', $host, 2);
        $dsn = "mysql:unix_socket={$socket};dbname={$name};charset=utf8mb4";
    }
    $pdo = new PDO($dsn, (string) config('db.user', ''), (string) config('db.pass', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    return $pdo;
}

function db_run(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    foreach ($params as $key => $value) {
        $param = is_int($key) ? $key + 1 : (strpos($key, ':') === 0 ? $key : ':' . $key);
        if (is_int($value)) {
            $stmt->bindValue($param, $value, PDO::PARAM_INT);
        } elseif ($value === null) {
            $stmt->bindValue($param, null, PDO::PARAM_NULL);
        } elseif (is_bool($value)) {
            $stmt->bindValue($param, $value ? 1 : 0, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($param, (string) $value, PDO::PARAM_STR);
        }
    }
    $stmt->execute();
    return $stmt;
}

function db_one(string $sql, array $params = []): ?array
{
    $row = db_run($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    return db_run($sql, $params)->fetchAll();
}

function db_value(string $sql, array $params = [])
{
    $v = db_run($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

/** INSERT 후 새 id */
function db_insert(string $sql, array $params = []): int
{
    db_run($sql, $params);
    return (int) db()->lastInsertId();
}

function db_table_exists(string $table): bool
{
    return db_value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]) > 0;
}

/* ---------------------------------------------------------------
 * settings 테이블 (키-값 저장소)
 * ------------------------------------------------------------- */

function setting_get(string $name, $default = null)
{
    $cache = &settings_cache();
    if (!array_key_exists($name, $cache)) {
        $cache[$name] = db_value('SELECT value FROM settings WHERE name = ?', [$name]);
    }
    return $cache[$name] === null ? $default : $cache[$name];
}

function setting_set(string $name, ?string $value): void
{
    if ($value === null) {
        setting_delete($name);
        return;
    }
    db_run(
        'INSERT INTO settings (name, value, updated_at) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
        [$name, $value, now()]
    );
    $cache = &settings_cache();
    $cache[$name] = $value;
}

function setting_delete(string $name): void
{
    db_run('DELETE FROM settings WHERE name = ?', [$name]);
    $cache = &settings_cache();
    $cache[$name] = null;
}

/** 접두어로 여러 설정을 한 번에 삭제 (예: 'google_folder_') */
function setting_delete_prefix(string $prefix): void
{
    $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $prefix) . '%';
    db_run('DELETE FROM settings WHERE name LIKE ?', [$like]);
    $cache = &settings_cache();
    $cache = [];
}

function &settings_cache(): array
{
    static $cache = [];
    return $cache;
}
