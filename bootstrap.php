<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/Model/Database.php';
require_once __DIR__ . '/Model/UserRepository.php';
require_once __DIR__ . '/Model/PortalRepository.php';
require_once __DIR__ . '/Controller/AuthController.php';
require_once __DIR__ . '/Controller/PortalController.php';
require_once __DIR__ . '/Model/PayMongoClient.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function property_lots_by_block(): array
{
    $blockLotCounts = [
        1 => 44,
        2 => 68,
        3 => 6,
        4 => 12,
        5 => 12,
        6 => 12,
        7 => 12,
        8 => 12,
        9 => 12,
        10 => 12,
        11 => 12,
        12 => 12,
        13 => 12,
        15 => 10,
        16 => 10,
        17 => 10,
        18 => 11,
        19 => 11,
    ];
    $lotsByBlock = [];
    foreach ($blockLotCounts as $blockNo => $lotCount) {
        $lotsByBlock[$blockNo] = range(1, $lotCount);
    }
    $lotsByBlock[1] = array_values(array_diff($lotsByBlock[1], [7]));

    return $lotsByBlock;
}

function store_private_upload(array $file, string $folder, bool $required): ?string
{
    if (!preg_match('/^[a-z0-9-]+$/', $folder)) {
        throw new LogicException('Invalid upload storage folder.');
    }
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new DomainException('Choose a file to upload.');
        }
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !isset($file['tmp_name'])
        || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('The file upload failed. Please choose the file again.');
    }
    if (!isset($file['size']) || !is_numeric($file['size']) || $file['size'] > 5 * 1024 * 1024) {
        throw new DomainException('Files must be 5 MB or smaller.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    if (!is_string($mime) || !isset($extensions[$mime])) {
        throw new DomainException('Upload a JPG, PNG, WebP, or PDF file.');
    }
    if (str_starts_with($mime, 'image/')) {
        $image = getimagesize($file['tmp_name']);
        if ($image === false || $image['mime'] !== $mime) {
            throw new DomainException('The uploaded image is invalid.');
        }
    }

    $directory = __DIR__ . '/storage/' . $folder;
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to prepare private file storage.');
    }
    $fileName = bin2hex(random_bytes(24)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $fileName)) {
        throw new RuntimeException('Unable to save the uploaded file.');
    }

    return $folder . '/' . $fileName;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $provided = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($provided) || !hash_equals(csrf_token(), $provided)) {
        http_response_code(419);
        throw new RuntimeException('Your session expired. Refresh the page and try again.');
    }
}

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user'])
        ? $_SESSION['user']
        : null;
}

function redirect_to(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function consume_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($message) ? $message : null;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}
