<?php
declare(strict_types=1);

/** Client for Produktionsportal API v1. One instance per request and connection. */
final class Portal
{
    private const TOKEN = '/\A[a-f0-9]{64}\z/';
    private const SUBJECT = '/\A[a-z0-9._:-]{1,128}\z/i';
    private const IMAGE_LIMIT = 5 * 1024 * 1024;
    private const INVALID = 'Das Produktionsportal hat eine ungültige Antwort gesendet.';

    private readonly Closure $transport;
    private readonly string $host;
    private readonly string $fingerprint;
    private array $endpoints = [];

    /** @param null|Closure(string, list<string>, ?string, int): array{int, string} $transport */
    public function __construct(
        private readonly string $issuer,
        private readonly string $clientId,
        #[SensitiveParameter] private readonly string $key,
        ?Closure $transport = null,
    ) {
        $this->host = self::httpsHost($issuer);
        $query = parse_url($issuer, PHP_URL_QUERY) ?? '';
        parse_str($query, $params);
        if (array_intersect(['api', 'client_id', 'state', 'challenge', 'code'], array_keys($params))) {
            throw new InvalidArgumentException('Bitte die Portal-Adresse ohne Anmelde- oder API-Parameter eingeben.');
        }
        if (!preg_match(self::TOKEN, $clientId) || !preg_match(self::TOKEN, $key)) {
            throw new InvalidArgumentException('Bitte Dienst-ID und Kopplungsschlüssel aus dem Portal übernehmen.');
        }
        $this->fingerprint = hash('sha256', $issuer . "\0" . $clientId . "\0" . $key);
        $this->transport = $transport ?? $this->https(...);
    }

    public function verify(string $expectedCallback): array
    {
        return $this->connection($expectedCallback)['brand'];
    }

    public function connection(string $expectedCallback, #[SensitiveParameter] ?string $notifyToken = null): array
    {
        self::httpsHost($expectedCallback);
        $fields = [];
        if ($notifyToken !== null) {
            if (!str_ends_with($expectedCallback, '/portal-login') || !preg_match(self::TOKEN, $notifyToken)) {
                throw new InvalidArgumentException('Ungültige Kopplung für Portalbenachrichtigungen.');
            }
            $fields = ['notify_uri' => substr($expectedCallback, 0, -strlen('portal-login')) . 'portal-sync',
                'notify_token' => $notifyToken];
        }
        $reply = $this->api('connection', $fields);
        if (($reply['version'] ?? null) !== 1) {
            throw new RuntimeException('Die Kopplung benötigt Portal-API v1.');
        }
        if (str_contains($expectedCallback, '?') || ($reply['redirect_uri'] ?? null) !== $expectedCallback) {
            throw new RuntimeException('Die Rücksprungadresse stimmt nicht überein. Bitte die hier angezeigte Adresse im Portal eintragen.');
        }
        $brand = $reply['branding'] ?? null;
        if (!is_array($brand) || !self::validText($brand['company_name'] ?? null, 120, true)
            || !in_array($brand['theme'] ?? null, ['system', 'light', 'dark'], true)) {
            throw new RuntimeException('Bitte Firmenname und Darstellung im Portal prüfen.');
        }
        foreach (['primary_color', 'header_color'] as $color) {
            if (!is_string($brand[$color] ?? null) || !preg_match('/\A#[0-9a-f]{6}\z/i', $brand[$color])) {
                throw new RuntimeException('Bitte die Farben im Portal prüfen.');
            }
        }
        if (!array_key_exists('logo_url', $brand) || ($brand['logo_url'] !== null
            && (!is_string($brand['logo_url']) || self::httpsHost($brand['logo_url']) !== $this->host))) {
            throw new RuntimeException('Die Logo-Adresse gehört nicht zum Produktionsportal.');
        }
        $registered = $fields && ($reply['notify_uri'] ?? null) === $fields['notify_uri'];
        return ['registered' => $registered, 'brand' => [
            'company_name' => $brand['company_name'],
            'primary_color' => strtolower($brand['primary_color']),
            'header_color' => strtolower($brand['header_color']),
            'theme' => $brand['theme'],
            'logo_url' => $brand['logo_url'],
        ]];
    }

    public function logo(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        if (self::httpsHost($url) !== $this->host) {
            throw new RuntimeException('Die Logo-Adresse gehört nicht zum Produktionsportal.');
        }
        // Logo requests must never receive the coupling key.
        return self::image($this->request($url, null, self::IMAGE_LIMIT, 'image/png, image/jpeg, image/webp'));
    }

    public function accounts(): array
    {
        $rows = $this->api('accounts')['accounts'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new RuntimeException(self::INVALID);
        }
        $accounts = [];
        foreach ($rows as $row) {
            $account = self::account($row);
            $admin = array_key_exists('is_admin', $row) ? $row['is_admin'] : false;
            if (isset($accounts[$account['sub']]) || !in_array($admin, [true, false, 1, 0], true)) {
                throw new RuntimeException('Bitte Konten und Administratorrollen im Portal prüfen.');
            }
            $accounts[$account['sub']] = $account + ['is_admin' => (bool) $admin];
        }
        return array_values($accounts);
    }

    public function begin(): string
    {
        $endpoint = $this->endpoint('authorization');
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));
        $now = time();
        $pending = array_filter($_SESSION['portal_pending'] ?? [], static fn($login) => $login['expires'] > $now);
        $pending[] = [
            'state' => $state,
            'verifier' => $verifier,
            'connection' => $this->fingerprint,
            'expires' => $now + 600,
        ];
        $_SESSION['portal_pending'] = array_slice($pending, -10);
        return self::withQuery($endpoint, [
            'client_id' => $this->clientId,
            'state' => $state,
            'challenge' => hash('sha256', $verifier),
        ]);
    }

    public function exchange(#[SensitiveParameter] string $state, #[SensitiveParameter] string $code): array
    {
        $grant = null;
        foreach ($_SESSION['portal_pending'] ?? [] as $index => $login) {
            if (hash_equals($login['state'], $state)) {
                // Consume before any network call. An uncertain exchange cannot be retried.
                unset($_SESSION['portal_pending'][$index]);
                $grant = $login;
                break;
            }
        }
        if (!$grant || $grant['expires'] <= time() || !hash_equals($grant['connection'], $this->fingerprint)
            || !preg_match(self::TOKEN, $code)) {
            throw new RuntimeException('Die Portalanmeldung ist abgelaufen oder ungültig. Bitte neu starten.');
        }
        $reply = $this->api('exchange', ['code' => $code, 'verifier' => $grant['verifier']]);
        $ticket = $reply['services_ticket'] ?? null;
        $expires = $reply['services_expires'] ?? null;
        if (!is_string($ticket) || !is_int($expires) || self::ticketExpiry($ticket) !== $expires) {
            throw new RuntimeException(self::INVALID);
        }
        return self::account($reply) + [
            'iss' => $this->issuer,
            'services_ticket' => $ticket,
            'services_expires' => min($expires, time() + 28800),
        ];
    }

    public function services(string $sub, #[SensitiveParameter] string $ticket): array
    {
        $rows = $this->ticketRequest('services', $sub, $ticket)['services'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new RuntimeException(self::INVALID);
        }
        $links = [];
        foreach ($rows as $row) {
            if (!self::validText($row['name'] ?? null, 150) || !is_string($row['url'] ?? null)) {
                continue;
            }
            if (!self::isHttps($row['url'])) {
                continue;
            }
            $icon = $row['icon'] ?? '';
            $links[] = [
                'name' => $row['name'],
                'url' => $row['url'],
                'icon' => is_string($icon) && preg_match('/\A[a-z0-9-]{1,64}\z/', $icon) ? $icon : 'globe',
            ];
        }
        return $links;
    }

    public function avatar(string $sub, #[SensitiveParameter] string $ticket): ?string
    {
        $reply = $this->ticketRequest('avatar', $sub, $ticket);
        if (($reply['sub'] ?? null) !== $sub || !array_key_exists('avatar', $reply)) {
            throw new RuntimeException(self::INVALID);
        }
        $avatar = $reply['avatar'];
        if ($avatar === null) {
            return null;
        }
        if (!is_string($avatar['type'] ?? null) || !is_string($avatar['data'] ?? null)) {
            throw new RuntimeException(self::INVALID);
        }
        $bytes = base64_decode($avatar['data'], true);
        if ($bytes === false) {
            throw new RuntimeException(self::INVALID);
        }
        return self::image($bytes, $avatar['type']);
    }

    private static function image(string $bytes, ?string $mime = null): string
    {
        $info = @getimagesizefromstring($bytes);
        if (!$info || strlen($bytes) > self::IMAGE_LIMIT
            || !in_array($info['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)
            || ($mime !== null && $mime !== $info['mime'])
            || $info[0] < 1 || $info[1] < 1 || max($info[0], $info[1]) > 8192 || $info[0] * $info[1] > 25000000) {
            throw new RuntimeException('Das Portalbild ist ungültig oder zu groß.');
        }
        return $bytes;
    }

    private static function validText(mixed $value, int $max, bool $allowEmpty = false): bool
    {
        return is_string($value) && ($allowEmpty || trim($value) !== '')
            && preg_match('/\A[^\x00-\x1f\x7f]{0,' . $max . '}\z/u', $value) === 1;
    }

    private static function account(mixed $row): array
    {
        if (!is_array($row) || !is_string($row['sub'] ?? null) || !preg_match(self::SUBJECT, $row['sub'])
            || !self::validText($row['name'] ?? null, 241) || !self::validText($row['username'] ?? null, 254)) {
            throw new RuntimeException('Das Portal hat ein ungültiges Konto gemeldet.');
        }
        return ['sub' => $row['sub'], 'name' => $row['name'], 'username' => $row['username']];
    }

    private static function ticketExpiry(#[SensitiveParameter] string $ticket): int
    {
        if (!preg_match('/\A([0-9]{1,12})\.[a-f0-9]{64}\z/', $ticket, $parts) || (int) $parts[1] <= time()) {
            throw new RuntimeException('Bitte erneut über das Produktionsportal anmelden.', 403);
        }
        return (int) $parts[1];
    }

    private function ticketRequest(string $action, string $sub, #[SensitiveParameter] string $ticket): array
    {
        self::ticketExpiry($ticket);
        if (!preg_match(self::SUBJECT, $sub)) {
            throw new InvalidArgumentException('Ungültiges Portalkonto.');
        }
        return $this->api($action, ['sub' => $sub, 'ticket' => $ticket]);
    }

    private static function withQuery(string $url, array $params): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private function endpoint(string $action): string
    {
        if (!$this->endpoints) {
            $url = self::withQuery($this->issuer, ['api' => 'v1']);
            $data = json_decode($this->request($url, null), true);
            if (($data['version'] ?? null) !== 1 || ($data['issuer'] ?? null) !== $this->issuer) {
                throw new RuntimeException('Portal-Adresse oder API-Version stimmt nicht mit der Portalauskunft überein.');
            }
            // Validate every discovered URL before sending any key, including path and tenant query.
            $endpoints = [];
            foreach (['authorization', 'connection', 'accounts', 'exchange', 'services', 'avatar'] as $name) {
                $endpoint = $data[$name . '_endpoint'] ?? null;
                $expected = $name === 'authorization'
                    ? [$this->issuer]
                    : [$url . '%2F' . $name, $url . '/' . $name];
                if (!in_array($endpoint, $expected, true)) {
                    throw new RuntimeException('Die Portal-API meldet einen fehlenden oder abweichenden Endpunkt.');
                }
                $endpoints[$name] = $endpoint;
            }
            $this->endpoints = $endpoints;
        }
        return $this->endpoints[$action];
    }

    private function api(string $action, #[SensitiveParameter] array $fields = []): array
    {
        $limit = $action === 'avatar' ? 7 * 1024 * 1024 : 1024 * 1024;
        $body = $this->request($this->endpoint($action), ['client_id' => $this->clientId] + $fields, $limit);
        $reply = json_decode($body, true);
        if (!is_array($reply)) {
            throw new RuntimeException(self::INVALID);
        }
        $matches = $action === 'exchange'
            ? ($reply['iss'] ?? null) === $this->issuer
            : ($reply['issuer'] ?? null) === $this->issuer && ($reply['client_id'] ?? null) === $this->clientId;
        if (!$matches) {
            throw new RuntimeException('Die Portal-Antwort gehört nicht zur eingerichteten Kopplung.');
        }
        return $reply;
    }

    private function request(string $url, #[SensitiveParameter] ?array $fields, int $limit = 65536, string $accept = 'application/json'): string
    {
        $headers = ['Accept: ' . $accept];
        $post = null;
        if ($fields !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $headers[] = 'X-Portal-Key: ' . $this->key;
            $post = http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
        }
        [$status, $body] = ($this->transport)($url, $headers, $post, $limit);
        if ($status !== 200 || strlen($body) > $limit) {
            throw new RuntimeException(match ($status) {
                401 => 'Das Portal lehnt die Kopplung ab. Bitte Dienst-ID und Kopplungsschlüssel prüfen.',
                400 => 'Das Portal hat die Anfrage abgelehnt. Bitte die Anmeldung erneut starten.',
                403 => 'Zugriff verweigert. Bitte HTTPS und Kontofreigabe im Portal prüfen.',
                404, 405 => 'Portal-Endpunkt nicht gefunden. Bitte die genaue Portal-Adresse und die API-Version prüfen.',
                default => 'Das Produktionsportal ist derzeit nicht erreichbar oder hat eine ungültige Antwort gesendet.',
            }, $status);
        }
        return $body;
    }

    private static function isHttps(string $url): bool
    {
        $parts = parse_url($url);
        return strlen($url) <= 2048 && filter_var($url, FILTER_VALIDATE_URL) && !str_contains($url, '\\')
            && ($parts['scheme'] ?? null) === 'https'
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['fragment']);
    }

    private static function httpsHost(string $url): string
    {
        $parts = parse_url($url);
        if (!self::isHttps($url) || ($parts['port'] ?? 443) !== 443
            || !preg_match('/\A[a-z0-9][a-z0-9.-]*\.[a-z][a-z0-9-]*\z/i', $parts['host'] ?? '')) {
            throw new InvalidArgumentException('Bitte eine öffentliche HTTPS-Adresse ohne Zugangsdaten oder Fragment eingeben.');
        }
        return strtolower($parts['host']);
    }

    private function https(string $url, #[SensitiveParameter] array $headers, #[SensitiveParameter] ?string $post, int $limit): array
    {
        if (!function_exists('curl_init') || !function_exists('dns_get_record')) {
            throw new RuntimeException('Für die Portalanmeldung benötigt PHP cURL und DNS-Abfragen.');
        }
        $addresses = [];
        foreach (@dns_get_record($this->host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($ip === null) {
                continue;
            }
            $ipv6 = str_contains($ip, ':');
            // Only global unicast addresses, excluding multicast and IPv4 translation prefixes.
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
                || ($ipv6 ? (ord(inet_pton($ip)[0]) & 0xe0) !== 0x20 : (int) $ip >= 224)) {
                throw new RuntimeException('Die Portal-Adresse muss ausschließlich öffentliche IP-Adressen verwenden.');
            }
            $addresses[] = $ipv6 ? "[$ip]" : $ip;
        }
        if (!$addresses) {
            throw new RuntimeException('Die Portal-Adresse konnte nicht aufgelöst werden.');
        }
        $body = '';
        $options = [
            CURLOPT_RESOLVE => [$this->host . ':443:' . implode(',', $addresses)],
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, $limit): int {
                if (strlen($body) + strlen($chunk) > $limit) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        if ($post !== null) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $post;
        }
        $curl = curl_init($url);
        if (!$curl || !curl_setopt_array($curl, $options) || curl_exec($curl) === false) {
            throw new RuntimeException('Die sichere Verbindung zum Produktionsportal ist fehlgeschlagen.');
        }
        return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body];
    }
}
