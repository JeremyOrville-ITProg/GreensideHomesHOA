<?php
declare(strict_types=1);

final class SubdivisionRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public static function lotsByBlockFromCsv(): array
    {
        $lotsByBlock = [];
        foreach (self::readInventory() as $lot) {
            $lotsByBlock[$lot['block']][] = $lot['lot'];
        }

        return $lotsByBlock;
    }

    public static function syncInventory(PDO $db): void
    {
        $db->exec(
            "CREATE TABLE IF NOT EXISTS subdivision_lots (
                svg_id VARCHAR(16) NOT NULL,
                block_no SMALLINT UNSIGNED NOT NULL,
                lot_no SMALLINT UNSIGNED NOT NULL,
                dues_status ENUM('paid', 'pending', 'overdue') NULL,
                PRIMARY KEY (svg_id),
                UNIQUE KEY uq_subdivision_block_lot (block_no, lot_no),
                KEY idx_subdivision_block (block_no)
            ) ENGINE=InnoDB"
        );

        $inventory = self::readInventory();
        $existing = $db->query(
            'SELECT svg_id, block_no, lot_no FROM subdivision_lots'
        )->fetchAll();
        $current = [];
        foreach ($existing as $lot) {
            $current[$lot['svg_id']] = [(int) $lot['block_no'], (int) $lot['lot_no']];
        }

        $expected = [];
        foreach ($inventory as $lot) {
            $expected[$lot['svg_id']] = [$lot['block'], $lot['lot']];
        }
        ksort($current);
        ksort($expected);
        if ($current === $expected) {
            return;
        }

        foreach (array_chunk($inventory, 100) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '(?, ?, ?)'));
            $statement = $db->prepare(
                'INSERT INTO subdivision_lots (svg_id, block_no, lot_no) VALUES '
                . $placeholders
                . ' ON DUPLICATE KEY UPDATE block_no = VALUES(block_no), lot_no = VALUES(lot_no)'
            );
            $values = [];
            foreach ($chunk as $lot) {
                array_push($values, $lot['svg_id'], $lot['block'], $lot['lot']);
            }
            $statement->execute($values);
        }

        $placeholders = implode(', ', array_fill(0, count($inventory), '?'));
        $delete = $db->prepare(
            'DELETE FROM subdivision_lots WHERE svg_id NOT IN (' . $placeholders . ')'
        );
        $delete->execute(array_column($inventory, 'svg_id'));
    }

    public function lots(): array
    {
        $lots = $this->db->query(
            "SELECT l.svg_id, l.block_no, l.lot_no, l.dues_status,
                    CASE
                        WHEN MAX(u.occupancy_type = 'tenant') = 1 THEN 'rented'
                        WHEN MAX(u.occupancy_type = 'homeowner') = 1 THEN 'owner-occupied'
                        ELSE 'vacant'
                    END AS occupancy_status,
                    COUNT(DISTINCT p.id) AS open_concerns
             FROM subdivision_lots l
             LEFT JOIN users u ON u.subdivision_lot_id = l.svg_id
              AND u.role = 'resident' AND u.status IN ('approved', 'pending')
             LEFT JOIN posts p
               ON p.user_id = u.id AND p.category = 'concern'
              AND u.status = 'approved' AND p.status != 'resolved' AND p.is_archived = FALSE
             GROUP BY l.svg_id, l.block_no, l.lot_no, l.dues_status
             ORDER BY l.block_no, l.lot_no"
        )->fetchAll();

        $usersByLot = [];
        $users = $this->db->query(
            "SELECT subdivision_lot_id, full_name, email, status, occupancy_type
             FROM users
             WHERE subdivision_lot_id IS NOT NULL AND role = 'resident'
               AND status IN ('approved', 'pending')
             ORDER BY full_name"
        )->fetchAll();
        foreach ($users as $user) {
            $usersByLot[$user['subdivision_lot_id']][] = [
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'status' => $user['status'],
                'occupancy_type' => $user['occupancy_type'],
            ];
        }

        foreach ($lots as &$lot) {
            $lot['users'] = $usersByLot[$lot['svg_id']] ?? [];
        }
        unset($lot);

        return $lots;
    }

    public function lotDetails(string $svgId): ?array
    {
        $statement = $this->db->prepare(
            "SELECT l.svg_id, l.block_no, l.lot_no, l.dues_status,
                    CASE
                        WHEN MAX(u.occupancy_type = 'tenant') = 1 THEN 'rented'
                        WHEN MAX(u.occupancy_type = 'homeowner') = 1 THEN 'owner-occupied'
                        ELSE 'vacant'
                    END AS occupancy_status,
                    COUNT(DISTINCT p.id) AS open_concerns
             FROM subdivision_lots l
             LEFT JOIN users u ON u.subdivision_lot_id = l.svg_id
              AND u.role = 'resident' AND u.status IN ('approved', 'pending')
             LEFT JOIN posts p
               ON p.user_id = u.id AND p.category = 'concern'
              AND u.status = 'approved' AND p.status != 'resolved' AND p.is_archived = FALSE
             WHERE l.svg_id = :svg_id
             GROUP BY l.svg_id, l.block_no, l.lot_no, l.dues_status"
        );
        $statement->execute(['svg_id' => $svgId]);
        $lot = $statement->fetch();
        if ($lot === false) {
            return null;
        }

        $residents = $this->db->prepare(
            "SELECT full_name, email, status, occupancy_type
             FROM users
             WHERE subdivision_lot_id = :svg_id AND role = 'resident'
               AND status IN ('approved', 'pending')
             ORDER BY full_name"
        );
        $residents->execute(['svg_id' => $svgId]);
        $lot['users'] = $residents->fetchAll();

        return $lot;
    }

    private static function readInventory(): array
    {
        $path = dirname(__DIR__) . '/Assets/greenside_houses.csv';
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read the subdivision lot inventory.');
        }

        try {
            $header = fgetcsv($handle);
            if ($header !== ['svg_id', 'block', 'lot']) {
                throw new UnexpectedValueException('The subdivision lot inventory has an invalid header.');
            }

            $inventory = [];
            $seen = [];
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) !== 3
                    || !preg_match('/^B([1-9]\d*)-L([1-9]\d*)$/', $row[0], $matches)
                    || !ctype_digit($row[1]) || !ctype_digit($row[2])) {
                    throw new UnexpectedValueException('The subdivision lot inventory contains an invalid row.');
                }

                $block = (int) $row[1];
                $lot = (int) $row[2];
                if ($block !== (int) $matches[1] || $lot !== (int) $matches[2]
                    || $row[1] !== (string) $block || $row[2] !== (string) $lot
                    || isset($seen[$row[0]])) {
                    throw new UnexpectedValueException('The subdivision lot inventory contains a duplicate or mismatched lot.');
                }

                $seen[$row[0]] = true;
                $inventory[] = ['svg_id' => $row[0], 'block' => $block, 'lot' => $lot];
            }
        } finally {
            fclose($handle);
        }

        if ($inventory === []) {
            throw new UnexpectedValueException('The subdivision lot inventory is empty.');
        }

        return $inventory;
    }
}
