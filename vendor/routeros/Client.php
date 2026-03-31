<?php
// ============================================
// KADILI NET - RouterOS API Client
// Compatible with evilfreelancer/routeros-api-php
// ============================================

namespace RouterOS;

class Config {
    private array $params = [];

    public function __construct(array $params = []) {
        $this->params = array_merge([
            'port'           => 8728,
            'ssl'            => false,
            'timeout'        => 10,
            'socket_timeout' => 30,
            'attempts'       => 3,
            'delay'          => 1,
        ], $params);
    }

    public function set(string $key, $value): self {
        $this->params[$key] = $value;
        return $this;
    }

    public function get(string $key) {
        return $this->params[$key] ?? null;
    }

    public function all(): array {
        return $this->params;
    }
}

class Query {
    private string $endpoint;
    private array $attributes = [];
    private ?string $operations = null;
    private ?int $tag = null;

    public function __construct($endpoint, array $extra = []) {
        if (is_array($endpoint)) {
            $this->endpoint = array_shift($endpoint);
            $this->attributes = $endpoint;
        } else {
            $this->endpoint = $endpoint;
        }
        foreach ($extra as $attr) {
            $this->attributes[] = $attr;
        }
    }

    public function where(string $key, $operator = '=', $value = null): self {
        if ($value === null) { $value = $operator; $operator = '='; }
        if ($operator === '>' && $value === null) {
            $this->attributes[] = "?$key>";
        } else {
            $this->attributes[] = "?$key=$value";
        }
        return $this;
    }

    public function equal(string $key, $value): self {
        $this->attributes[] = "=$key=$value";
        return $this;
    }

    public function operations(string $op): self {
        $this->operations = $op;
        return $this;
    }

    public function tag(int $tag): self {
        $this->tag = $tag;
        return $this;
    }

    public function add(string $attr): self {
        $this->attributes[] = $attr;
        return $this;
    }

    public function getEndpoint(): string { return $this->endpoint; }
    public function getAttributes(): array { return $this->attributes; }
    public function getOperations(): ?string { return $this->operations; }
    public function getTag(): ?int { return $this->tag; }
}

class Client {
    private $socket = null;
    private Config $config;
    private ?Query $lastQuery = null;

    public function __construct($config) {
        if (is_array($config)) {
            $config = new Config($config);
        }
        $this->config = $config;
        $this->connect();
    }

    private function connect(): void {
        $host = $this->config->get('host');
        $port = $this->config->get('port');
        $timeout = $this->config->get('timeout');

        $this->socket = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if (!$this->socket) {
            throw new \Exception("Cannot connect to RouterOS at $host:$port - $errstr ($errno)");
        }
        stream_set_timeout($this->socket, $this->config->get('socket_timeout'));
        $this->login();
    }

    private function login(): void {
        $user = $this->config->get('user');
        $pass = $this->config->get('pass');

        $this->writeWord('/login');
        $this->writeWord("=name=$user");
        $this->writeWord("=password=$pass");
        $this->writeWord('');
        $response = $this->readResponse();

        // Handle legacy login (pre 6.43)
        if (!empty($response) && isset($response[0]) && strpos($response[0], '=ret=') !== false) {
            $challenge = pack('H*', substr($response[0], 5));
            $md5 = md5(chr(0) . $pass . $challenge);
            $this->writeWord('/login');
            $this->writeWord("=name=$user");
            $this->writeWord("=response=00$md5");
            $this->writeWord('');
            $this->readResponse();
        }
    }

    private function writeWord(string $word): void {
        $len = strlen($word);
        if ($len < 0x80) {
            fwrite($this->socket, chr($len));
        } elseif ($len < 0x4000) {
            $len |= 0x8000;
            fwrite($this->socket, chr(($len >> 8) & 0xFF) . chr($len & 0xFF));
        } else {
            $len |= 0xC00000;
            fwrite($this->socket, chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF));
        }
        if ($len > 0) fwrite($this->socket, $word);
    }

    private function readWord(): string {
        $byte = ord(fread($this->socket, 1));
        if ($byte & 0x80) {
            if ($byte & 0x40) {
                $byte &= ~0xC0;
                $byte = ($byte << 8) | ord(fread($this->socket, 1));
                $byte = ($byte << 8) | ord(fread($this->socket, 1));
            } else {
                $byte &= ~0x80;
                $byte = ($byte << 8) | ord(fread($this->socket, 1));
            }
        }
        if ($byte === 0) return '';
        return fread($this->socket, $byte);
    }

    private function readResponse(): array {
        $response = [];
        $sentence = [];
        while (true) {
            $word = $this->readWord();
            if ($word === '') {
                if (!empty($sentence)) $response[] = $sentence;
                $sentence = [];
                // Check if done
                if (!empty($response) && isset($response[count($response)-1][0]) && 
                    (str_starts_with($response[count($response)-1][0], '!done') || 
                     str_starts_with($response[count($response)-1][0], '!trap'))) {
                    break;
                }
            } else {
                $sentence[] = $word;
            }
        }
        return $response;
    }

    public function query($query, array $where = [], string $op = null, int $tag = null): self {
        if (is_string($query)) {
            $q = new Query($query);
            foreach ($where as $w) {
                if (is_array($w)) $q->where($w[0], $w[1] ?? '=', $w[2] ?? null);
            }
            if ($op) $q->operations($op);
            if ($tag) $q->tag($tag);
            $query = $q;
        }
        $this->lastQuery = $query;

        $this->writeWord($query->getEndpoint());
        foreach ($query->getAttributes() as $attr) {
            $this->writeWord($attr);
        }
        if ($query->getOperations()) {
            $this->writeWord($query->getOperations());
        }
        if ($query->getTag()) {
            $this->writeWord('.tag=' . $query->getTag());
        }
        $this->writeWord('');
        return $this;
    }

    public function q($query, array $where = []): self {
        return $this->query($query, $where);
    }

    public function read(): array {
        $raw = $this->readResponse();
        $result = [];
        foreach ($raw as $sentence) {
            if (empty($sentence) || $sentence[0] === '!done') continue;
            if ($sentence[0] === '!re') {
                $row = [];
                foreach (array_slice($sentence, 1) as $word) {
                    if (str_starts_with($word, '=')) {
                        $parts = explode('=', substr($word, 1), 2);
                        $row[$parts[0]] = $parts[1] ?? '';
                    }
                }
                $result[] = $row;
            }
        }
        return $result;
    }

    public function r(): array { return $this->read(); }

    public function qr($query): array {
        return $this->query($query)->read();
    }

    public function __destruct() {
        if ($this->socket) {
            fclose($this->socket);
        }
    }
}
