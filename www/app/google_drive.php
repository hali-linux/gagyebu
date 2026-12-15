<?php
/**
 * 구글 드라이브 연동 (외부 라이브러리 없이 cURL 로 직접 호출)
 *
 * - OAuth 2.0 (오프라인 액세스) 로 관리자가 한 번 연결하면 refresh token 을 암호화해 DB 에 저장합니다.
 * - 권한 범위는 drive.file: 이 앱이 만든 파일/폴더에만 접근할 수 있어 내 드라이브의 다른 파일은 안전합니다.
 * - 영수증은 "가계부 영수증/2026-12/" 처럼 월별 폴더에 저장됩니다.
 */
defined('APP_ROOT') || exit;

class DriveException extends RuntimeException
{
}

class DriveNotFoundException extends DriveException
{
}

class GoogleDrive
{
    const SCOPE = 'https://www.googleapis.com/auth/drive.file';
    const FOLDER_MIME = 'application/vnd.google-apps.folder';
    const MULTIPART_LIMIT = 5242880; // 5MB 초과는 resumable 업로드

    /** @var array<string,string> */
    private $endpoints;

    /** @var GoogleDrive|null */
    private static $instance;

    public static function instance(): self
    {
        if (!self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct()
    {
        $this->endpoints = [
            'auth' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token' => 'https://oauth2.googleapis.com/token',
            'revoke' => 'https://oauth2.googleapis.com/revoke',
            'api' => 'https://www.googleapis.com/drive/v3',
            'upload' => 'https://www.googleapis.com/upload/drive/v3',
        ];
        // 개발/테스트용: config 의 google.endpoints 로 주소를 바꿀 수 있습니다. (운영에서는 쓰지 않음)
        $override = config('google.endpoints');
        if (is_array($override)) {
            $this->endpoints = array_merge($this->endpoints, array_intersect_key($override, $this->endpoints));
        }
    }

    /* ---------------- 상태 ---------------- */

    public function clientId(): string
    {
        return trim((string) config('google.client_id', ''));
    }

    private function clientSecret(): string
    {
        return trim((string) config('google.client_secret', ''));
    }

    /** config.php 에 OAuth 클라이언트가 입력되었는가 */
    public function isConfigured(): bool
    {
        return $this->clientId() !== '' && $this->clientSecret() !== '' && app_key_ok();
    }

    /** 실제로 드라이브가 연결되어 있는가 */
    public function isConnected(): bool
    {
        return $this->isConfigured() && (string) setting_get('google_refresh_token', '') !== '';
    }

    public function needsReconnect(): bool
    {
        return setting_get('google_needs_reconnect') === '1';
    }

    public function redirectUri(): string
    {
        return base_url('google_callback.php');
    }

    public function accountEmail(): string
    {
        return (string) setting_get('google_account_email', '');
    }

    public function rootFolderUrl(): string
    {
        $id = (string) setting_get('google_folder_root', '');
        return $id !== '' ? 'https://drive.google.com/drive/folders/' . rawurlencode($id) : '';
    }

    public static function fileViewUrl(string $fileId): string
    {
        return 'https://drive.google.com/file/d/' . rawurlencode($fileId) . '/view';
    }

    /* ---------------- OAuth ---------------- */

    public function authUrl(string $state): string
    {
        return $this->endpoints['auth'] . '?' . http_build_query([
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** 구글에서 돌아온 인증 코드로 토큰을 받아 저장 */
    public function connectWithCode(string $code): void
    {
        $res = $this->http('POST', $this->endpoints['token'], ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'code' => $code,
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]));
        $data = json_decode($res['body'], true);
        $data = is_array($data) ? $data : [];
        if ($res['status'] !== 200 || empty($data['access_token'])) {
            throw new DriveException('구글 인증에 실패했습니다: ' . ($data['error_description'] ?? $data['error'] ?? ('HTTP ' . $res['status'])));
        }
        $scopes = preg_split('/\s+/', (string) ($data['scope'] ?? ''));
        if (!in_array(self::SCOPE, $scopes, true)) {
            throw new DriveException('구글 드라이브 권한이 허용되지 않았습니다. 다시 연결하면서 "Google Drive 파일" 권한 항목을 체크해 주세요.');
        }
        if (empty($data['refresh_token'])) {
            throw new DriveException('갱신 토큰을 받지 못했습니다. https://myaccount.google.com/permissions 에서 이 앱의 권한을 삭제한 뒤 다시 연결해 주세요.');
        }

        // 다른 계정으로 바꿔 연결할 수 있으므로 폴더 캐시 초기화
        $this->clearFolderCache();
        setting_set('google_refresh_token', encrypt_secret($data['refresh_token']));
        $this->storeAccessToken($data['access_token'], (int) ($data['expires_in'] ?? 3600));
        setting_set('google_connected_at', now());
        setting_delete('google_needs_reconnect');

        try {
            $about = $this->about();
            setting_set('google_account_email', (string) ($about['user']['emailAddress'] ?? ''));
        } catch (Throwable $e) {
            error_log('[gagyebu] drive about failed: ' . $e->getMessage());
        }
        $this->rootFolderId();
    }

    /** 연결 해제 (구글 쪽 권한도 철회) */
    public function disconnect(): void
    {
        $refresh = $this->refreshToken();
        if ($refresh !== '') {
            try {
                $this->http('POST', $this->endpoints['revoke'], ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['token' => $refresh]));
            } catch (Throwable $e) {
                error_log('[gagyebu] token revoke failed: ' . $e->getMessage());
            }
        }
        foreach (['google_refresh_token', 'google_access_token', 'google_access_expires', 'google_account_email', 'google_connected_at', 'google_needs_reconnect'] as $key) {
            setting_delete($key);
        }
        $this->clearFolderCache();
    }

    private function refreshToken(): string
    {
        $enc = (string) setting_get('google_refresh_token', '');
        if ($enc === '') {
            return '';
        }
        return (string) decrypt_secret($enc);
    }

    private function storeAccessToken(string $token, int $expiresIn): void
    {
        setting_set('google_access_token', encrypt_secret($token));
        setting_set('google_access_expires', (string) (time() + max(60, $expiresIn)));
    }

    /** 유효한 액세스 토큰 (만료되었으면 refresh token 으로 갱신) */
    public function accessToken(bool $forceRefresh = false): string
    {
        if (!$forceRefresh) {
            $enc = (string) setting_get('google_access_token', '');
            $expires = (int) setting_get('google_access_expires', '0');
            if ($enc !== '' && $expires > time() + 60) {
                $token = decrypt_secret($enc);
                if ($token) {
                    return $token;
                }
            }
        }
        if (!$this->isConfigured()) {
            throw new DriveException('구글 드라이브 연동 정보(client_id/secret)가 설정되지 않았습니다.');
        }
        $refresh = $this->refreshToken();
        if ($refresh === '') {
            throw new DriveException('구글 드라이브가 연결되어 있지 않습니다. 설정 화면에서 먼저 연결해 주세요.');
        }
        $res = $this->http('POST', $this->endpoints['token'], ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'refresh_token' => $refresh,
            'grant_type' => 'refresh_token',
        ]));
        $data = json_decode($res['body'], true);
        $data = is_array($data) ? $data : [];
        if ($res['status'] !== 200 || empty($data['access_token'])) {
            if (($data['error'] ?? '') === 'invalid_grant') {
                // 사용자가 권한을 철회했거나, 테스트 모드 앱의 토큰이 7일 지나 만료된 경우
                setting_set('google_needs_reconnect', '1');
                setting_delete('google_refresh_token');
                setting_delete('google_access_token');
                throw new DriveException('구글 드라이브 연결이 만료되었습니다. 설정 화면에서 다시 연결해 주세요.');
            }
            throw new DriveException('구글 드라이브 인증 갱신에 실패했습니다: ' . ($data['error_description'] ?? $data['error'] ?? ('HTTP ' . $res['status'])));
        }
        $this->storeAccessToken($data['access_token'], (int) ($data['expires_in'] ?? 3600));
        return $data['access_token'];
    }

    /* ---------------- 폴더 ---------------- */

    public function about(): array
    {
        $res = $this->api('GET', $this->endpoints['api'] . '/about?fields=' . rawurlencode('user(displayName,emailAddress)'));
        return $this->json($res, '계정 정보 조회');
    }

    public function rootFolderId(): string
    {
        $id = (string) setting_get('google_folder_root', '');
        if ($id === '') {
            $name = trim((string) config('google.folder_name', '가계부 영수증'));
            $id = $this->findOrCreateFolder($name !== '' ? $name : '가계부 영수증', null);
            setting_set('google_folder_root', $id);
        }
        return $id;
    }

    /** "2026-12" 월별 하위 폴더 */
    public function monthFolderId(string $ym): string
    {
        $key = 'google_folder_' . $ym;
        $id = (string) setting_get($key, '');
        if ($id === '') {
            $id = $this->findOrCreateFolder($ym, $this->rootFolderId());
            setting_set($key, $id);
        }
        return $id;
    }

    public function clearFolderCache(): void
    {
        setting_delete_prefix('google_folder_');
    }

    private function findOrCreateFolder(string $name, ?string $parentId): string
    {
        $q = "mimeType='" . self::FOLDER_MIME . "' and trashed=false and name='" . $this->escapeQuery($name) . "'";
        $q .= " and '" . $this->escapeQuery($parentId ?? 'root') . "' in parents";
        $res = $this->api('GET', $this->endpoints['api'] . '/files?' . http_build_query([
            'q' => $q,
            'fields' => 'files(id,name)',
            'pageSize' => 1,
            'spaces' => 'drive',
        ], '', '&', PHP_QUERY_RFC3986));
        $found = $this->json($res, '폴더 검색');
        if (!empty($found['files'][0]['id'])) {
            return (string) $found['files'][0]['id'];
        }

        $meta = ['name' => $name, 'mimeType' => self::FOLDER_MIME];
        if ($parentId !== null) {
            $meta['parents'] = [$parentId];
        }
        $res = $this->api('POST', $this->endpoints['api'] . '/files?fields=id', ['Content-Type: application/json; charset=UTF-8'], json_encode($meta, JSON_UNESCAPED_UNICODE));
        $created = $this->json($res, '폴더 만들기');
        if (empty($created['id'])) {
            throw new DriveException('구글 드라이브에 폴더를 만들지 못했습니다.');
        }
        return (string) $created['id'];
    }

    private function escapeQuery(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }

    /* ---------------- 파일 ---------------- */

    /**
     * 영수증 업로드
     * @return array{id:string,name:string,mimeType:string}
     */
    public function uploadReceipt(string $path, string $name, string $mime, string $ym, string $description = ''): array
    {
        try {
            return $this->uploadFile($path, $name, $mime, $this->monthFolderId($ym), $description);
        } catch (DriveNotFoundException $e) {
            // 사용자가 드라이브에서 폴더를 지운 경우: 폴더를 새로 만들어 한 번 더 시도
            $this->clearFolderCache();
            return $this->uploadFile($path, $name, $mime, $this->monthFolderId($ym), $description);
        }
    }

    private function uploadFile(string $path, string $name, string $mime, string $parentId, string $description): array
    {
        $size = (int) filesize($path);
        $meta = json_encode(['name' => $name, 'parents' => [$parentId], 'description' => $description], JSON_UNESCAPED_UNICODE);
        $fields = 'fields=' . rawurlencode('id,name,mimeType,size');
        $content = file_get_contents($path);
        if ($content === false) {
            throw new DriveException('업로드할 파일을 읽지 못했습니다.');
        }

        if ($size <= self::MULTIPART_LIMIT) {
            $boundary = 'gagyebu_' . bin2hex(random_bytes(12));
            $body = "--{$boundary}\r\n"
                . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
                . $meta . "\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: {$mime}\r\n\r\n"
                . $content . "\r\n"
                . "--{$boundary}--";
            $res = $this->api('POST', $this->endpoints['upload'] . '/files?uploadType=multipart&' . $fields, [
                'Content-Type: multipart/related; boundary=' . $boundary,
            ], $body);
        } else {
            $init = $this->api('POST', $this->endpoints['upload'] . '/files?uploadType=resumable&' . $fields, [
                'Content-Type: application/json; charset=UTF-8',
                'X-Upload-Content-Type: ' . $mime,
                'X-Upload-Content-Length: ' . $size,
            ], $meta);
            if ($init['status'] === 404) {
                throw new DriveNotFoundException('영수증 폴더를 찾을 수 없습니다.');
            }
            $location = $init['headers']['location'] ?? '';
            if ($init['status'] !== 200 || $location === '') {
                throw new DriveException('영수증 업로드를 시작하지 못했습니다: ' . $this->errorMessage($init));
            }
            $res = $this->http('PUT', $location, [
                'Authorization: Bearer ' . $this->accessToken(),
                'Content-Type: ' . $mime,
            ], $content);
        }

        if ($res['status'] === 404) {
            throw new DriveNotFoundException('영수증 폴더를 찾을 수 없습니다.');
        }
        $file = $this->json($res, '영수증 업로드');
        if (empty($file['id'])) {
            throw new DriveException('영수증 업로드 응답이 올바르지 않습니다.');
        }
        return $file;
    }

    /**
     * 파일 내용 내려받기
     * @return array{body:string,type:string}
     */
    public function download(string $fileId): array
    {
        $res = $this->api('GET', $this->endpoints['api'] . '/files/' . rawurlencode($fileId) . '?alt=media');
        if ($res['status'] === 404) {
            throw new DriveNotFoundException('구글 드라이브에서 영수증 파일을 찾을 수 없습니다. (드라이브에서 삭제되었을 수 있습니다)');
        }
        if ($res['status'] !== 200) {
            throw new DriveException('영수증을 불러오지 못했습니다: ' . $this->errorMessage($res));
        }
        return ['body' => $res['body'], 'type' => (string) ($res['headers']['content-type'] ?? '')];
    }

    /** 휴지통으로 이동 (구글 드라이브 휴지통에서 30일간 복구 가능) */
    public function trash(string $fileId): void
    {
        $res = $this->api('PATCH', $this->endpoints['api'] . '/files/' . rawurlencode($fileId) . '?fields=id', [
            'Content-Type: application/json; charset=UTF-8',
        ], '{"trashed":true}');
        if ($res['status'] === 404) {
            return; // 이미 없음
        }
        $this->json($res, '영수증 삭제');
    }

    /* ---------------- HTTP ---------------- */

    private function api(string $method, string $url, array $headers = [], ?string $body = null, bool $retry = true): array
    {
        $res = $this->http($method, $url, array_merge(['Authorization: Bearer ' . $this->accessToken()], $headers), $body);
        if ($res['status'] === 401 && $retry) {
            $this->accessToken(true);
            return $this->api($method, $url, $headers, $body, false);
        }
        return $res;
    }

    private function json(array $res, string $action): array
    {
        if ($res['status'] < 200 || $res['status'] >= 300) {
            throw new DriveException($action . ' 실패: ' . $this->errorMessage($res));
        }
        $data = json_decode($res['body'], true);
        return is_array($data) ? $data : [];
    }

    private function errorMessage(array $res): string
    {
        $data = json_decode((string) $res['body'], true);
        if (is_array($data)) {
            if (isset($data['error']['message'])) {
                return (string) $data['error']['message'];
            }
            if (isset($data['error_description'])) {
                return (string) $data['error_description'];
            }
            if (isset($data['error']) && is_string($data['error'])) {
                return $data['error'];
            }
        }
        return 'HTTP ' . $res['status'];
    }

    /** @return array{status:int,body:string,headers:array<string,string>} */
    private function http(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        if (!function_exists('curl_init')) {
            throw new DriveException('서버에 PHP cURL 확장이 없어 구글 드라이브에 연결할 수 없습니다.');
        }
        $responseHeaders = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array_merge($headers, ['Expect:']),
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'gagyebu/' . APP_VERSION,
            CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$responseHeaders) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }
        if ($response === false) {
            throw new DriveException('구글 서버에 연결하지 못했습니다: ' . $error);
        }
        return ['status' => $status, 'body' => (string) $response, 'headers' => $responseHeaders];
    }
}
