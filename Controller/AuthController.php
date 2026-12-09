<?php
declare(strict_types=1);

final class AuthController
{
    public function __construct(
        private readonly PDO $db,
        private readonly UserRepository $users
    ) {
    }

    public function login(): never
    {
        verify_csrf();
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $user = $this->users->findByEmail($email);

        if ($user === null || !password_verify($password, $user['password_hash'])) {
            flash('error', 'The email or password you entered is incorrect.');
            redirect_to('index.php?action=login');
        }
        if ($user['status'] !== 'approved') {
            flash(
                'error',
                $user['status'] === 'pending'
                    ? 'Your account is waiting for HOA administrator approval.'
                    : 'This account has not been approved. Contact your HOA administrator.'
            );
            redirect_to('index.php?action=login');
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'house_no' => $user['house_no'],
            'subdivision_lot_id' => $user['subdivision_lot_id'],
            'role' => $user['role'],
            'occupancy_type' => $user['occupancy_type'],
        ];
        csrf_token();
        redirect_to('index.php');
    }

    public function register(): never
    {
        verify_csrf();
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $occupancyType = (string) ($_POST['occupancy_type'] ?? '');
        $blockNo = trim((string) ($_POST['block_no'] ?? ''));
        $lotNo = trim((string) ($_POST['lot_no'] ?? ''));
        $registrationCode = strtoupper(trim((string) ($_POST['registration_code'] ?? '')));
        $subdivisionLot = $this->resolveSubdivisionLot($blockNo, $lotNo);
        $password = (string) ($_POST['password'] ?? '');

        if ($fullName === '' || mb_strlen($fullName) > 150
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254
            || mb_strlen($phone) > 32 || $subdivisionLot === null
            || !in_array($occupancyType, ['homeowner', 'tenant'], true)
            || !preg_match('/^[A-F0-9]{16}$/D', $registrationCode)
            || strlen($password) < 10 || strlen($password) > 200) {
            flash('error', 'Please complete each field, enter a valid Block and Lot registration code, and use a password of at least 10 characters.');
            redirect_to('index.php?action=register');
        }
        if ($this->users->findByEmail($email) !== null) {
            flash('error', 'An account already uses that email address.');
            redirect_to('index.php?action=register');
        }
        if ($occupancyType === 'homeowner' && $this->users->homeownerAddressTaken($subdivisionLot['house_no'])) {
            flash('error', 'That lot is already reserved by another homeowner. Please select a different lot.');
            redirect_to('index.php?action=register');
        }

        $ownershipProof = null;
        $ownershipProofName = null;
        if ($occupancyType === 'homeowner') {
            try {
                $uploadedName = $_FILES['ownership_proof']['name'] ?? '';
                if (!is_string($uploadedName) || !mb_check_encoding($uploadedName, 'UTF-8')) {
                    $uploadedName = 'ownership-proof';
                }
                $ownershipProofName = basename(str_replace('\\', '/', $uploadedName));
                $ownershipProofName = preg_replace('/[\x00-\x1F\x7F]/', '', $ownershipProofName) ?? '';
                $ownershipProofName = mb_substr(trim($ownershipProofName), 0, 255);
                if ($ownershipProofName === '') {
                    $ownershipProofName = 'ownership-proof';
                }
                $ownershipProof = store_private_upload(
                    $_FILES['ownership_proof'] ?? [],
                    'ownership-proofs',
                    true
                );
            } catch (DomainException $exception) {
                flash('error', $exception->getMessage());
                redirect_to('index.php?action=register');
            }
        }

        try {
            $this->users->createResident(
                $fullName,
                $email,
                $password,
                $phone,
                $subdivisionLot['house_no'],
                $subdivisionLot['svg_id'],
                $occupancyType,
                $ownershipProof,
                $ownershipProofName,
                $registrationCode
            );
        } catch (DomainException $exception) {
            $this->removeRegistrationProof($ownershipProof);
            flash('error', $exception->getMessage());
            redirect_to('index.php?action=register');
        } catch (PDOException $exception) {
            $this->removeRegistrationProof($ownershipProof);
            if (($exception->errorInfo[1] ?? null) === 1062) {
                flash('error', 'An account already uses that email address.');
                redirect_to('index.php?action=register');
            }
            throw $exception;
        } catch (Throwable $exception) {
            $this->removeRegistrationProof($ownershipProof);
            throw $exception;
        }
        flash('success', 'Registration submitted. You can sign in once the required HOA administrator or homeowner approval is complete.');
        redirect_to('index.php?action=login');
    }

    private function resolveSubdivisionLot(string $blockNo, string $lotNo): ?array
    {
        if (!preg_match('/^[1-9]\d*\z/', $blockNo)
            || !preg_match('/^[1-9]\d*\z/', $lotNo)) {
            return null;
        }

        $blockNumber = (int) $blockNo;
        $lotNumber = (int) $lotNo;
        $lots = property_lots_by_block()[$blockNumber] ?? [];

        if (!in_array($lotNumber, $lots, true)
            || $blockNo !== (string) $blockNumber
            || $lotNo !== (string) $lotNumber) {
            return null;
        }

        return [
            'svg_id' => sprintf('B%d-L%d', $blockNumber, $lotNumber),
            'house_no' => sprintf('Block %d, Lot %d', $blockNumber, $lotNumber),
        ];
    }

    private function removeRegistrationProof(?string $relativePath): void
    {
        if ($relativePath === null) {
            return;
        }

        $storage = realpath(__DIR__ . '/../storage');
        $path = realpath(__DIR__ . '/../storage/' . $relativePath);
        if ($path === false) {
            return;
        }
        if ($storage === false || !str_starts_with($path, $storage . DIRECTORY_SEPARATOR)
            || !is_file($path)) {
            throw new RuntimeException('Unable to safely remove the ownership proof.');
        }
        if (!unlink($path)) {
            throw new RuntimeException('Unable to remove the ownership proof after registration failed.');
        }
    }

    public function logout(): never
    {
        verify_csrf();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
        redirect_to('index.php?action=login');
    }
}
