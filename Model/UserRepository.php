<?php
declare(strict_types=1);

final class UserRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, full_name, email, password_hash, phone, house_no, role,
                    occupancy_type, status
             FROM users WHERE email = :email LIMIT 1'
        );
        $statement->execute(['email' => mb_strtolower(trim($email))]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, full_name, email, phone, house_no, role, occupancy_type,
                    status, created_at
             FROM users WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function createResident(
        string $fullName,
        string $email,
        string $password,
        string $phone,
        string $houseNo,
        string $subdivisionLotId,
        string $occupancyType,
        ?string $ownershipProof,
        ?string $ownershipProofName
    ): int {
        if (!in_array($occupancyType, ['homeowner', 'tenant'], true)) {
            throw new InvalidArgumentException('Invalid account type.');
        }

        $lockName = null;
        if ($occupancyType === 'homeowner') {
            $lockName = 'greenside-homeowner-' . substr(hash('sha256', trim($houseNo)), 0, 40);
            $lock = $this->db->prepare('SELECT GET_LOCK(:lock_name, 10)');
            $lock->execute(['lock_name' => $lockName]);
            if ((int) $lock->fetchColumn() !== 1) {
                throw new RuntimeException('Could not reserve this lot right now. Please try again.');
            }
        }

        $statement = $this->db->prepare(
            "INSERT INTO users (
                full_name, email, password_hash, phone, house_no, subdivision_lot_id, role,
                occupancy_type, ownership_proof, ownership_proof_name, status
             ) VALUES (
                :full_name, :email, :password_hash, :phone, :house_no, :subdivision_lot_id, 'resident',
                :occupancy_type, :ownership_proof, :ownership_proof_name, 'pending'
             )"
        );
        $statement->execute([
            'full_name' => trim($fullName),
            'email' => mb_strtolower(trim($email)),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'phone' => trim($phone) !== '' ? trim($phone) : null,
            'house_no' => trim($houseNo),
            'subdivision_lot_id' => $subdivisionLotId,
            'occupancy_type' => $occupancyType,
            'ownership_proof' => $ownershipProof,
            'ownership_proof_name' => $ownershipProofName,
        ]);

        try {
            if ($occupancyType === 'homeowner' && $this->homeownerAddressTaken($houseNo)) {
                throw new DomainException(
                    'That lot is already reserved by another homeowner. Please select a different lot.'
                );
            }

            $statement = $this->db->prepare(
                "INSERT INTO users (
                    full_name, email, password_hash, phone, house_no, role,
                    occupancy_type, ownership_proof, ownership_proof_name, status
                 ) VALUES (
                    :full_name, :email, :password_hash, :phone, :house_no, 'resident',
                    :occupancy_type, :ownership_proof, :ownership_proof_name, 'pending'
                 )"
            );
            $statement->execute([
                'full_name' => trim($fullName),
                'email' => mb_strtolower(trim($email)),
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'phone' => trim($phone) !== '' ? trim($phone) : null,
                'house_no' => trim($houseNo),
                'occupancy_type' => $occupancyType,
                'ownership_proof' => $ownershipProof,
                'ownership_proof_name' => $ownershipProofName,
            ]);

            return (int) $this->db->lastInsertId();
        } finally {
            if ($lockName !== null) {
                $releaseLock = $this->db->prepare('SELECT RELEASE_LOCK(:lock_name)');
                $releaseLock->execute(['lock_name' => $lockName]);
            }
        }
    }

    public function reservedHomeownerAddresses(): array
    {
        return $this->db->query(
            "SELECT house_no FROM users
             WHERE role = 'resident' AND occupancy_type = 'homeowner'
               AND status IN ('pending', 'approved')
               AND house_no IS NOT NULL AND house_no <> ''"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function homeownerAddressTaken(string $houseNo): bool
    {
        $statement = $this->db->prepare(
            "SELECT 1 FROM users
             WHERE role = 'resident' AND occupancy_type = 'homeowner'
               AND status IN ('pending', 'approved') AND house_no = :house_no
             LIMIT 1"
        );
        $statement->execute(['house_no' => trim($houseNo)]);

        return $statement->fetchColumn() !== false;
    }

    /* Functions for setting resident approval status*/
    public function pendingResidents(): array
    {
        return $this->db->query(
            "SELECT id, full_name, email, house_no, occupancy_type, ownership_proof, created_at
             FROM users WHERE status = 'pending' AND role = 'resident'
             ORDER BY created_at ASC"
        )->fetchAll();
    }

    /** Lists pending tenants at the address of an approved homeowner. */
    public function pendingTenantsForHomeowner(int $homeownerId): array
    {
        $statement = $this->db->prepare(
            "SELECT tenant.id, tenant.full_name, tenant.email, tenant.house_no, tenant.created_at
             FROM users AS tenant
             INNER JOIN users AS homeowner ON homeowner.house_no = tenant.house_no
             WHERE homeowner.id = :homeowner_id
               AND homeowner.role = 'resident'
               AND homeowner.occupancy_type = 'homeowner'
               AND homeowner.status = 'approved'
               AND tenant.role = 'resident'
               AND tenant.occupancy_type = 'tenant'
               AND tenant.status = 'pending'
             ORDER BY tenant.created_at ASC"
        );
        $statement->execute(['homeowner_id' => $homeownerId]);

        return $statement->fetchAll();
    }

    public function pendingHomeownerProof(int $userId): ?array
    {
        $statement = $this->db->prepare(
            "SELECT ownership_proof, ownership_proof_name FROM users
             WHERE id = :id AND role = 'resident'
               AND occupancy_type = 'homeowner' AND status = 'pending'"
        );
        $statement->execute(['id' => $userId]);
        $proof = $statement->fetch();

        return is_array($proof) && is_string($proof['ownership_proof'])
            && $proof['ownership_proof'] !== ''
            ? $proof
            : null;
    }

    public function reviewedHomeownerProofs(): array
    {
        return $this->db->query(
            "SELECT id, ownership_proof FROM users
             WHERE role = 'resident' AND occupancy_type = 'homeowner'
               AND status IN ('approved', 'rejected')
               AND ownership_proof IS NOT NULL AND ownership_proof <> ''"
        )->fetchAll();
    }

    public function clearReviewedOwnershipProof(int $userId, string $relativePath): void
    {
        $statement = $this->db->prepare(
            "UPDATE users
             SET ownership_proof = NULL, ownership_proof_name = NULL
             WHERE id = :id AND role = 'resident'
               AND status IN ('approved', 'rejected')
               AND ownership_proof = :ownership_proof"
        );
        $statement->execute([
            'id' => $userId,
            'ownership_proof' => $relativePath,
        ]);
    }

    public function approvedResidents(): int
    {
        return (int) $this->db->query(
            "SELECT COUNT(*) FROM users WHERE status = 'approved' AND role = 'resident'"
        )->fetchColumn();
    }

    public function setResidentStatus(int $userId, string $status): bool
    {
        $statement = $this->db->prepare(
            "UPDATE users SET status = :status
             WHERE id = :id AND role = 'resident' AND status = 'pending'"
        );
        $statement->execute(['status' => $status, 'id' => $userId]);
        return $statement->rowCount() === 1;
    }

    /** Reviews a pending tenant only when their address matches the homeowner's. */
    public function setTenantStatusForHomeowner(
        int $tenantId,
        int $homeownerId,
        string $status
    ): bool {
        $statement = $this->db->prepare(
            "UPDATE users AS tenant
             INNER JOIN users AS homeowner ON homeowner.house_no = tenant.house_no
             SET tenant.status = :status
             WHERE tenant.id = :tenant_id
               AND tenant.role = 'resident'
               AND tenant.occupancy_type = 'tenant'
               AND tenant.status = 'pending'
               AND homeowner.id = :homeowner_id
               AND homeowner.role = 'resident'
               AND homeowner.occupancy_type = 'homeowner'
               AND homeowner.status = 'approved'"
        );
        $statement->execute([
            'status' => $status,
            'tenant_id' => $tenantId,
            'homeowner_id' => $homeownerId,
        ]);

        return $statement->rowCount() === 1;
    }

    public function notify(int $userId, string $type, string $message, ?string $link = null): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO notifications (user_id, type, message, link)
             VALUES (:user_id, :type, :message, :link)'
        );
        $statement->execute([
            'user_id' => $userId,
            'type' => $type,
            'message' => $message,
            'link' => $link,
        ]);
    }
}
