<?php
/**
 * DB 기반 세션 저장소
 *
 * 공유 웹호스팅은 여러 사용자가 같은 세션 폴더를 쓰거나, 세션 파일이 일찍 지워지는 경우가 있어
 * 세션을 데이터베이스(sessions 테이블)에 저장합니다.
 */
defined('APP_ROOT') || exit;

class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    /** @var int 세션 유효 시간(초) — 이 시간 동안 아무 요청이 없으면 만료 */
    private $ttl;

    public function __construct(int $ttl)
    {
        $this->ttl = max(300, $ttl);
    }

    #[\ReturnTypeWillChange]
    public function open($path, $name)
    {
        return true;
    }

    #[\ReturnTypeWillChange]
    public function close()
    {
        return true;
    }

    #[\ReturnTypeWillChange]
    public function read($id)
    {
        $data = db_value('SELECT data FROM sessions WHERE id = ? AND last_activity >= ?', [(string) $id, time() - $this->ttl]);
        return $data === null ? '' : (string) $data;
    }

    #[\ReturnTypeWillChange]
    public function write($id, $data)
    {
        db_run(
            'INSERT INTO sessions (id, data, last_activity) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE data = VALUES(data), last_activity = VALUES(last_activity)',
            [(string) $id, (string) $data, time()]
        );
        return true;
    }

    #[\ReturnTypeWillChange]
    public function destroy($id)
    {
        db_run('DELETE FROM sessions WHERE id = ?', [(string) $id]);
        return true;
    }

    #[\ReturnTypeWillChange]
    public function gc($max_lifetime)
    {
        return db_run('DELETE FROM sessions WHERE last_activity < ?', [time() - $this->ttl])->rowCount();
    }

    #[\ReturnTypeWillChange]
    public function validateId($id)
    {
        return db_value('SELECT 1 FROM sessions WHERE id = ? AND last_activity >= ?', [(string) $id, time() - $this->ttl]) !== null;
    }

    #[\ReturnTypeWillChange]
    public function updateTimestamp($id, $data)
    {
        db_run('UPDATE sessions SET last_activity = ? WHERE id = ?', [time(), (string) $id]);
        return true;
    }
}

function session_idle_seconds(): int
{
    return max(5, (int) config('session_idle_minutes', 120)) * 60;
}

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $ttl = session_idle_seconds();
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', (string) $ttl);
    // 일부 호스팅은 세션 정리(gc)가 꺼져 있어 직접 켭니다.
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');

    session_set_save_handler(new DbSessionHandler($ttl), true);
    session_name('GAGYEBU_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => cookie_path(),
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
