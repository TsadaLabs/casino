<?php

// Loopback substitute on the egress-disabled contract network. No production
// credentials or external URLs are accepted by the simulator.
if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing'
    || getenv('DB_HOST') !== 'postgres-test' || getenv('DB_DATABASE') !== 'tsada_test') {
    http_response_code(503);
    exit;
}
if ($_SERVER['REQUEST_URI'] === '/up') {
    exit;
}
header('Content-Type: application/json');
$path = $_SERVER['REQUEST_URI'];
$demo = in_array($path, ['/games/init-demo', '/games/init'], true) && $_SERVER['REQUEST_METHOD'] === 'POST';
$auth = $path === '/api/public/auth' && $_SERVER['REQUEST_METHOD'] === 'POST';
$wallet = $path === '/api/public/wallet/fixture' && $_SERVER['REQUEST_METHOD'] === 'POST';
$catalog = preg_match('~^/api/public/currency\\?page=[1-9][0-9]*&limit=200$~D', $path) && $_SERVER['REQUEST_METHOD'] === 'GET';
$manifest = in_array($path, ['/manifest', '/contract/gamingdbx/manifest'], true) && $_SERVER['REQUEST_METHOD'] === 'GET';
if (! $manifest && ! $demo && ! $auth && ! $catalog && ! $wallet && ($_SERVER['REQUEST_METHOD'] !== 'GET' || ! in_array($path, ['/limits', '/limits/freespin', '/api/v3/ticker/price'], true))) {
    http_response_code(404);
    exit;
}

$db = new PDO('pgsql:host=postgres-test;dbname=tsada_test', getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
function sendFixture(PDO $db, string $path): never
{
    $statement = $db->prepare('UPDATE contract_responses SET calls=calls+1 WHERE path=? RETURNING status, body');
    $statement->execute([$path]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    http_response_code($row ? (int) $row['status'] : 404);
    echo $row['body'] ?? '{}';
    exit;
}
if ($manifest) {
    // The test process verifies the encrypted fixture through the Laravel
    // model. Rotation invalidates the binding until that owner verifies again.
    $binding = $db->query("SELECT b.token_hash FROM contract_gamingdbx_bindings b
        JOIN provider_credentials pc ON pc.id=b.credential_id AND pc.name='api_key'
        JOIN providers p ON p.id=pc.provider_id AND p.slug='gamingdbx'
        WHERE p.config #>> '{gamingdbx,base_url}'='http://simulator:8090'
        AND b.cipher_hash=encode(sha256(convert_to(pc.value,'UTF8')),'hex')")->fetchColumn();
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $authorized = false;
    if (is_string($binding) && str_starts_with($header, 'Bearer ')) {
        $digest = hash('sha256', substr($header, 7));
        if ($path === '/manifest') {
            $authorized = hash_equals($binding, $digest);
        } else {
            $check = $db->prepare('SELECT 1 FROM contract_manifest_requests WHERE digest=? AND token_hash=? AND expires_at>now()');
            $check->execute([$digest, $binding]);
            $authorized = (bool) $check->fetchColumn();
        }
    }
    if (! $authorized) {
        http_response_code(403);
        exit;
    }
    sendFixture($db, '/manifest');
}
if ($auth || $catalog || $wallet) {
    $fixture = $db->query("SELECT config #>> '{cpay,private_key}' FROM providers WHERE slug='cpay' AND config #>> '{cpay,base_url}'='http://simulator:8090'")->fetchColumn();
    if (! is_string($fixture) || $fixture === '') {
        http_response_code(403);
        exit;
    }
    $token = hash('sha256', $fixture);
    if ($auth) {
        $input = json_decode(file_get_contents('php://input'), true);
        if (($input['publicKey'] ?? null) !== 'fixture' || ! hash_equals($fixture, (string) ($input['privateKey'] ?? ''))) {
            http_response_code(403);
            exit;
        }
        echo json_encode(['token' => $token], JSON_THROW_ON_ERROR);
        exit;
    }
    if (! hash_equals('Bearer '.$token, $_SERVER['HTTP_AUTHORIZATION'] ?? '')) {
        http_response_code(403);
        exit;
    }
    if ($wallet) {
        $request = json_decode(file_get_contents('php://input'), true);
        if (($request['typeWallet'] ?? null) !== 'user' || ($request['setMain'] ?? null) !== false) {
            http_response_code(422);
            exit;
        }
    }
    sendFixture($db, $path);
}
if ($path === '/api/v3/ticker/price') {
    sendFixture($db, $path);
}
$key = $db->query("SELECT config #>> '{slotegrator,merchant_key}' FROM providers WHERE slug='slotegrator'")->fetchColumn();
$headers = [
    'X-Merchant-Id' => $_SERVER['HTTP_X_MERCHANT_ID'] ?? '',
    'X-Timestamp' => $_SERVER['HTTP_X_TIMESTAMP'] ?? '',
    'X-Nonce' => $_SERVER['HTTP_X_NONCE'] ?? '',
];
$params = array_merge($_POST, $headers);
ksort($params);
if (! $key || $headers['X-Merchant-Id'] !== 'fixture' || $headers['X-Nonce'] === ''
    || abs(time() - (int) $headers['X-Timestamp']) > 60
    || ! hash_equals(hash_hmac('sha1', http_build_query($params), $key), $_SERVER['HTTP_X_SIGN'] ?? '')) {
    http_response_code(403);
    echo '{}';
    exit;
}
if (! $demo) {
    sendFixture($db, $path);
}
$record = $db->prepare('INSERT INTO contract_provider_calls (payload) VALUES (?)');
$record->execute([json_encode($_POST, JSON_THROW_ON_ERROR)]);
if (str_ends_with($_POST['game_uuid'], '02')) {
    http_response_code(404);
    echo json_encode(['message' => 'This provider is not enabled for your contract']);
    exit;
}
echo json_encode(['url' => 'https://launch.example.test/'.($path === '/games/init' ? 'real' : 'demo')]);
