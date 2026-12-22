<?php
// For a fresh local demo database. No credentials are stored in the repository.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$name = trim($argv[1] ?? '');
$role = $argv[2] ?? '';
if ($name === '' || strlen($name) > 50 || !in_array($role, ['owner', 'staff', 'accountant'], true)) {
    fwrite(STDERR, "Usage: php tools/create-user.php username owner|staff|accountant\n");
    exit(1);
}
require dirname(__DIR__) . '/db.php';
$temporary = bin2hex(random_bytes(16));
$hash = password_hash($temporary, PASSWORD_DEFAULT);
$stmt = $conn->prepare('INSERT INTO users (username, password, role) VALUES (?, ?, ?)');
$stmt->bind_param('sss', $name, $hash, $role);
$stmt->execute();
echo "Local demo password (save privately): ", $temporary, PHP_EOL;
