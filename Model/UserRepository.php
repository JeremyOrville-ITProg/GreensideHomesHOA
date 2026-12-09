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
            'SELECT id, full_name, email, password_hash, phone, house_no,
                    subdivision_lot_id, role, occupancy_type, status
             FROM users WHERE email = :email LIMIT 1'
        );
        $statement->execute(['email' => mb_strtolower(trim($email))]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, full_name, email, phone, house_no, subdivision_lot_id,
                    role, occupancy_type, status, created_at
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
        ?string $ownershipProofName,
        string $registrationCode
    ): int {
        if (!in_array($occupancyType, ['homeowner', 'tenant'], true)) {
            throw new InvalidArgumentException('Invalid account type.');
        }
        if (!preg_match('/^[A-F0-9]{16}$/D', strtoupper(trim($registrationCode)))) {
            throw new DomainException('Enter a valid registration code for the selected Block and Lot.');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $lockName = null;
        if ($occupancyType === 'homeowner') {
            $lockName = 'greenside-homeowner-' . substr(hash('sha256', trim($houseNo)), 0, 40);
            $lock = $this->db->prepare('SELECT GET_LOCK(:lock_name, 10)');
            $lock->execute(['lock_name' => $lockName]);
            if ((int) $lock->fetchColumn() !== 1) {
                throw new RuntimeException('Could not reserve this lot right now. Please try again.');
            }
        }

        try {
            $this->db->beginTransaction();
            if ($occupancyType === 'homeowner' && $this->homeownerAddressTaken($houseNo)) {
                throw new DomainException(
                    'That lot is already reserved by another homeowner. Please select a different lot.'
                );
            }

            $codeLookup = $this->db->prepare(
                'SELECT id FROM registration_codes
                 WHERE code_hash = :code_hash AND lot_id = :lot_id
                   AND used_at IS NULL AND revoked_at IS NULL
                   AND expires_at > CURRENT_TIMESTAMP
                 LIMIT 1 FOR UPDATE'
            );
            $codeLookup->execute([
                'code_hash' => hash('sha256', strtoupper(trim($registrationCode))),
                'lot_id' => $subdivisionLotId,
            ]);
            $registrationCodeId = $codeLookup->fetchColumn();
            if ($registrationCodeId === false) {
                throw new DomainException(
                    'That registration code is invalid, expired, already used, or belongs to a different Block and Lot.'
                );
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
                'password_hash' => $passwordHash,
                'phone' => trim($phone) !== '' ? trim($phone) : null,
                'house_no' => trim($houseNo),
                'subdivision_lot_id' => $subdivisionLotId,
                'occupancy_type' => $occupancyType,
                'ownership_proof' => $ownershipProof,
                'ownership_proof_name' => $ownershipProofName,
            ]);

            $residentId = (int) $this->db->lastInsertId();
            $consumeCode = $this->db->prepare(
                'UPDATE registration_codes
                 SET used_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND used_at IS NULL AND revoked_at IS NULL
                   AND expires_at > CURRENT_TIMESTAMP'
            );
            $consumeCode->execute(['id' => $registrationCodeId]);
            if ($consumeCode->rowCount() !== 1) {
                throw new DomainException('That registration code is no longer available. Request a new code.');
            }

            $this->db->commit();
            return $residentId;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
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

    public function createRegistrationCode(int $issuerId, ?string $requestedLotId): string
    {
        $issuerLookup = $this->db->prepare(
            'SELECT role, occupancy_type, status, subdivision_lot_id
             FROM users WHERE id = :id LIMIT 1'
        );
        $issuerLookup->execute(['id' => $issuerId]);
        $issuer = $issuerLookup->fetch();
        if (!is_array($issuer) || $issuer['status'] !== 'approved') {
            throw new DomainException('Only approved homeowners or administrators can issue registration codes.');
        }

        if ($issuer['role'] === 'admin') {
            $lotId = $requestedLotId;
        } elseif ($issuer['role'] === 'resident'
            && $issuer['occupancy_type'] === 'homeowner'
            && is_string($issuer['subdivision_lot_id'])
            && $issuer['subdivision_lot_id'] !== '') {
            $lotId = $issuer['subdivision_lot_id'];
        } else {
            throw new DomainException('Only an approved homeowner can issue codes for their own lot.');
        }

        if (!is_string($lotId) || !preg_match('/^B[1-9]\d*-L[1-9]\d*$/D', $lotId)) {
            throw new DomainException('Select a valid Block and Lot for this registration code.');
        }

        $lotLookup = $this->db->prepare(
            'SELECT svg_id FROM subdivision_lots WHERE svg_id = :lot_id LIMIT 1'
        );
        $lotLookup->execute(['lot_id' => $lotId]);
        if ($lotLookup->fetchColumn() === false) {
            throw new DomainException('That Block and Lot is not available in the subdivision inventory.');
        }

        $code = strtoupper(bin2hex(random_bytes(8)));
        $insert = $this->db->prepare(
            'INSERT INTO registration_codes (lot_id, issued_by, code_hash, expires_at)
             VALUES (:lot_id, :issued_by, :code_hash, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 24 HOUR))'
        );
        $insert->execute([
            'lot_id' => $lotId,
            'issued_by' => $issuerId,
            'code_hash' => hash('sha256', $code),
        ]);

        return $code;
    }

    public function registrationCodesForAdmin(): array
    {
        return $this->db->query(
            'SELECT code.id, code.lot_id, code.created_at, code.expires_at,
                    code.used_at, code.revoked_at, lot.block_no, lot.lot_no,
                    issuer.full_name AS issuer_name,
                    CASE
                        WHEN code.used_at IS NOT NULL THEN 1
                        WHEN code.revoked_at IS NOT NULL THEN 2
                        WHEN code.expires_at <= CURRENT_TIMESTAMP THEN 3
                        ELSE 0
                    END AS code_status
             FROM registration_codes code
             INNER JOIN subdivision_lots lot ON lot.svg_id = code.lot_id
             INNER JOIN users issuer ON issuer.id = code.issued_by
             ORDER BY code.created_at DESC, code.id DESC
             LIMIT 100'
        )->fetchAll();
    }

    public function registrationCodesForHomeowner(int $homeownerId): array
    {
        $statement = $this->db->prepare(
            "SELECT code.id, code.lot_id, code.created_at, code.expires_at,
                    code.used_at, code.revoked_at, lot.block_no, lot.lot_no,
                    issuer.full_name AS issuer_name,
                    CASE
                        WHEN code.used_at IS NOT NULL THEN 1
                        WHEN code.revoked_at IS NOT NULL THEN 2
                        WHEN code.expires_at <= CURRENT_TIMESTAMP THEN 3
                        ELSE 0
                    END AS code_status
             FROM users homeowner
             INNER JOIN registration_codes code ON code.lot_id = homeowner.subdivision_lot_id
             INNER JOIN subdivision_lots lot ON lot.svg_id = code.lot_id
             INNER JOIN users issuer ON issuer.id = code.issued_by
             WHERE homeowner.id = :homeowner_id
               AND homeowner.role = 'resident'
               AND homeowner.occupancy_type = 'homeowner'
               AND homeowner.status = 'approved'
             ORDER BY code.created_at DESC, code.id DESC
             LIMIT 50"
        );
        $statement->execute(['homeowner_id' => $homeownerId]);

        return $statement->fetchAll();
    }

    public function revokeRegistrationCode(int $issuerId, int $codeId): bool
    {
        $statement = $this->db->prepare(
            "UPDATE registration_codes code
             INNER JOIN users issuer ON issuer.id = :issuer_id
             SET code.revoked_at = CURRENT_TIMESTAMP
             WHERE code.id = :code_id
               AND code.used_at IS NULL AND code.revoked_at IS NULL
               AND code.expires_at > CURRENT_TIMESTAMP
               AND issuer.status = 'approved'
               AND (
                   issuer.role = 'admin'
                   OR (
                       issuer.role = 'resident'
                       AND issuer.occupancy_type = 'homeowner'
                       AND issuer.subdivision_lot_id = code.lot_id
                   )
               )"
        );
        $statement->execute([
            'issuer_id' => $issuerId,
            'code_id' => $codeId,
        ]);

        return $statement->rowCount() === 1;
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
