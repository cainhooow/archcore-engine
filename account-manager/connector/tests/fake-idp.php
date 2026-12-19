<?php
/* Provedor OIDC FALSO só para o laboratório (php -S 127.0.0.1:8099 fake-idp.php). Assina com chave própria; o "code" é o JSON das alegações em base64url. Nunca vai para produção. */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; } /* só laboratório */
require '/var/www/html/wp-content/plugins/account-manager/engine/vendor/autoload.php';
use Firebase\JWT\JWT;
$kf = '/tmp/fake-idp-key.pem'; if (!is_file($kf)) { $k = openssl_pkey_new(['private_key_bits' => 2048]); openssl_pkey_export($k, $pem); file_put_contents($kf, $pem); }
$k = openssl_pkey_get_private(file_get_contents($kf)); $d = openssl_pkey_get_details($k); $b = fn($x) => rtrim(strtr(base64_encode($x), '+/', '-_'), '=');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); header('Content-Type: application/json');
if ($path === '/oauth2/v3/certs') { echo json_encode(['keys' => [['kty' => 'RSA', 'kid' => 'lab1', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b($d['rsa']['n']), 'e' => $b($d['rsa']['e'])]]]); exit; }
if ($path === '/token' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $c = json_decode(base64_decode(strtr((string)($_POST['code'] ?? ''), '-_', '+/')), true); if (!is_array($c) || empty($_POST['code_verifier'])) { http_response_code(400); echo '{"error":"invalid_grant"}'; exit; }
    $now = time(); $claims = $c + ['iss' => 'https://accounts.google.com', 'aud' => (string)($_POST['client_id'] ?? ''), 'iat' => $now - 5, 'exp' => $now + 600, 'email_verified' => true];
    echo json_encode(['id_token' => JWT::encode($claims, $k, 'RS256', 'lab1'), 'token_type' => 'Bearer']); exit;
}
http_response_code(404); echo '{}';
