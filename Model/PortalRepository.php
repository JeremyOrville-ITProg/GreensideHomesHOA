<?php
declare(strict_types=1);

final class PortalRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    // Return active posts with their author and engagement counts.
    public function posts(int $viewerId, bool $isAdmin, ?int $includePostId = null): array
    {
        $statement = $this->db->prepare(
            'SELECT p.id, p.user_id, p.title, p.body, p.post_image, p.category, p.status,
                    p.assigned_admin_id, p.due_date, assigned_admin.full_name AS assigned_admin_name,
                    p.is_announcement, p.is_pinned, p.announcement_due_date,
                    p.announcement_audience, p.announcement_block, p.announcement_action,
                    p.linked_fee_id, linked_fee.title AS linked_fee_title,
                    linked_fee.amount AS linked_fee_amount,
                    p.created_at,
                    u.full_name, u.house_no,
                    (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count,
                    (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.id AND r.type = \'upvote\') AS upvote_count,
                    (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.id AND r.type = \'downvote\') AS downvote_count,
                    (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.id) AS reaction_count
             FROM posts p
             INNER JOIN users u ON u.id = p.user_id
             LEFT JOIN users assigned_admin ON assigned_admin.id = p.assigned_admin_id
             LEFT JOIN users viewer ON viewer.id = :viewer_id
             LEFT JOIN subdivision_lots viewer_lot ON viewer_lot.svg_id = viewer.subdivision_lot_id
             LEFT JOIN fees linked_fee ON linked_fee.id = p.linked_fee_id
             WHERE u.status = \'approved\' AND p.is_archived = FALSE
               AND (
                 p.is_announcement = FALSE OR :viewer_is_admin = 1
                 OR (
                   viewer.status = \'approved\'
                   AND (
                     p.announcement_audience = \'all\'
                     OR (p.announcement_audience = \'homeowners\' AND viewer.occupancy_type = \'homeowner\')
                     OR (p.announcement_audience = \'tenants\' AND viewer.occupancy_type = \'tenant\')
                     OR (p.announcement_audience = \'block\' AND viewer_lot.block_no = p.announcement_block)
                   )
                 )
               )
             ORDER BY (p.id = :include_post_id) DESC, p.is_pinned DESC, p.created_at DESC
             LIMIT 100'
        );
        $statement->execute([
            'viewer_id' => $viewerId,
            'viewer_is_admin' => $isAdmin ? 1 : 0,
            'include_post_id' => $includePostId,
        ]);

        return $statement->fetchAll();
    }

    public function postImagePath(int $postId, int $viewerId, bool $isAdmin): ?string
    {
        $statement = $this->db->prepare(
            "SELECT p.post_image
             FROM posts p
             INNER JOIN users u ON u.id = p.user_id
             LEFT JOIN users viewer ON viewer.id = :viewer_id
             LEFT JOIN subdivision_lots viewer_lot
               ON viewer_lot.svg_id = viewer.subdivision_lot_id
             WHERE p.id = :id AND p.is_archived = FALSE AND u.status = 'approved'
               AND (
                 p.is_announcement = FALSE OR :viewer_is_admin = 1
                 OR (
                   viewer.status = 'approved'
                   AND (
                     p.announcement_audience = 'all'
                     OR (p.announcement_audience = 'homeowners' AND viewer.occupancy_type = 'homeowner')
                     OR (p.announcement_audience = 'tenants' AND viewer.occupancy_type = 'tenant')
                     OR (p.announcement_audience = 'block' AND viewer_lot.block_no = p.announcement_block)
                   )
                 )
               )
             LIMIT 1"
        );
        $statement->execute([
            'id' => $postId,
            'viewer_id' => $viewerId,
            'viewer_is_admin' => $isAdmin ? 1 : 0,
        ]);
        $path = $statement->fetchColumn();

        return is_string($path) && $path !== '' ? $path : null;
    }

    public function adminUsers(): array
    {
        return $this->db->query(
            "SELECT id, full_name FROM users
             WHERE role = 'admin' AND status = 'approved'
             ORDER BY full_name"
        )->fetchAll();
    }

    public function communityRequests(): array
    {
        return $this->db->query(
            "SELECT p.id, p.user_id, p.title, p.body, p.post_image, p.category, p.status,
                    p.assigned_admin_id, p.due_date, p.created_at,
                    u.full_name, u.house_no,
                    assigned_admin.full_name AS assigned_admin_name,
                    (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count
             FROM posts p
             INNER JOIN users u ON u.id = p.user_id
             LEFT JOIN users assigned_admin ON assigned_admin.id = p.assigned_admin_id
             WHERE p.is_announcement = FALSE AND p.is_archived = FALSE
               AND u.status = 'approved'
             ORDER BY FIELD(p.status, 'open', 'in_progress', 'resolved'), p.created_at DESC
             LIMIT 100"
        )->fetchAll();
    }

    public function postActivityForPosts(array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $statement = $this->db->prepare(
            "SELECT a.id, a.post_id, a.activity_type, a.old_value, a.new_value,
                    a.message, a.created_at, u.full_name
             FROM post_activity a
             INNER JOIN users u ON u.id = a.user_id
             WHERE a.post_id IN ($placeholders)
             ORDER BY a.created_at ASC, a.id ASC"
        );
        $statement->execute($postIds);
        $activity = [];

        foreach ($statement->fetchAll() as $item) {
            $activity[(int) $item['post_id']][] = $item;
        }

        return $activity;
    }

    public function announcements(): array
    {
        return $this->db->query(
            'SELECT p.id, p.title, p.body, p.is_pinned, p.is_archived, p.created_at,
                    p.announcement_due_date, p.announcement_audience, p.announcement_block,
                    p.announcement_action, p.linked_fee_id, linked_fee.title AS linked_fee_title,
                    u.full_name,
                    (SELECT COUNT(*) FROM users audience
                     LEFT JOIN subdivision_lots audience_lot
                       ON audience_lot.svg_id = audience.subdivision_lot_id
                     WHERE audience.role = \'resident\' AND audience.status = \'approved\'
                       AND CASE p.announcement_audience
                         WHEN \'all\' THEN TRUE
                         WHEN \'homeowners\' THEN audience.occupancy_type = \'homeowner\'
                         WHEN \'tenants\' THEN audience.occupancy_type = \'tenant\'
                         WHEN \'block\' THEN audience_lot.block_no = p.announcement_block
                         ELSE FALSE
                       END
                    ) AS audience_count,
                    (SELECT COUNT(*) FROM announcement_responses ar
                     WHERE ar.post_id = p.id) AS response_count,
                    (SELECT COUNT(*) FROM announcement_responses ar
                     WHERE ar.post_id = p.id AND ar.response = \'acknowledged\') AS acknowledged_count,
                    (SELECT COUNT(*) FROM announcement_responses ar
                     WHERE ar.post_id = p.id AND ar.response = \'attending\') AS attending_count,
                    (SELECT COUNT(*) FROM announcement_responses ar
                     WHERE ar.post_id = p.id AND ar.response = \'not_attending\') AS not_attending_count
             FROM posts p
             INNER JOIN users u ON u.id = p.user_id
             LEFT JOIN fees linked_fee ON linked_fee.id = p.linked_fee_id
             WHERE p.is_announcement = TRUE
             ORDER BY p.created_at DESC, p.id DESC'
        )->fetchAll();
    }

    public function announcementFeeOptions(): array
    {
        return $this->db->query(
            'SELECT id, title, amount, due_date FROM fees ORDER BY due_date DESC, id DESC'
        )->fetchAll();
    }

    public function announcementResponses(int $userId, array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $statement = $this->db->prepare(
            "SELECT post_id, response, updated_at
             FROM announcement_responses
             WHERE user_id = ? AND post_id IN ($placeholders)"
        );
        $statement->execute(array_merge([$userId], $postIds));
        $responses = [];
        foreach ($statement->fetchAll() as $row) {
            $responses[(int) $row['post_id']] = $row;
        }

        return $responses;
    }

    public function adminOverviewReport(): array
    {
        return $this->db->query(
            "SELECT
                (SELECT COUNT(*) FROM users
                 WHERE role = 'resident' AND status = 'approved') AS approved_residents,
                (SELECT COUNT(*) FROM users
                 WHERE role = 'resident' AND status = 'approved'
                   AND occupancy_type = 'homeowner') AS approved_homeowners,
                (SELECT COUNT(*) FROM users
                 WHERE role = 'resident' AND status = 'approved'
                   AND occupancy_type = 'tenant') AS approved_tenants,
                (SELECT COUNT(*) FROM users
                 WHERE role = 'resident' AND status = 'pending') AS pending_residents,
                (SELECT COUNT(*) FROM users
                 WHERE role = 'resident' AND status = 'rejected') AS rejected_residents,
                (SELECT COUNT(*) FROM users
                 WHERE role = 'resident'
                   AND created_at >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND created_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
                ) AS new_residents_this_month,
                (SELECT COUNT(*) FROM subdivision_lots) AS total_lots,
                (SELECT COUNT(DISTINCT subdivision_lot_id) FROM users
                 WHERE role = 'resident' AND status = 'approved'
                   AND subdivision_lot_id IS NOT NULL) AS linked_occupied_lots,
                (SELECT COUNT(*) FROM fees
                 WHERE type = 'monthly'
                   AND due_date >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND due_date < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
                ) AS monthly_fees_due,
                (SELECT COALESCE(SUM(amount), 0) FROM fees
                 WHERE due_date >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND due_date < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
                ) AS fees_scheduled_this_month,
                (SELECT COUNT(*) FROM payments
                 WHERE status = 'pending') AS payments_awaiting_review,
                (SELECT COALESCE(SUM(amount), 0) FROM payments
                 WHERE status = 'pending') AS pending_payment_amount,
                (SELECT COUNT(*) FROM payments
                 WHERE status = 'rejected') AS rejected_payments,
                (SELECT COALESCE(SUM(amount), 0) FROM payments
                 WHERE status = 'rejected') AS rejected_payment_amount,
                (SELECT COUNT(*) FROM payments
                 WHERE status = 'verified'
                   AND COALESCE(provider, '') <> 'demo'
                   AND verified_at >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND verified_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
                ) AS verified_payments_this_month,
                (SELECT COALESCE(SUM(amount), 0) FROM payments
                 WHERE status = 'verified'
                   AND COALESCE(provider, '') <> 'demo'
                   AND verified_at >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND verified_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
                ) AS collections_this_month,
                (SELECT COALESCE(SUM(amount), 0) FROM payments
                 WHERE status = 'verified'
                   AND COALESCE(provider, '') <> 'demo') AS collections_all_time,
                (SELECT COALESCE(SUM(amount), 0) FROM expenses
                 WHERE expense_date >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND expense_date <= CURRENT_DATE
                ) AS expenses_this_month,
                (SELECT COALESCE(SUM(amount), 0) FROM expenses) AS expenses_all_time,
                (SELECT COUNT(*) FROM users u
                 INNER JOIN fees f ON f.due_date < CURRENT_DATE
                 LEFT JOIN payments p ON p.id = (
                     SELECT MAX(p2.id) FROM payments p2
                     WHERE p2.user_id = u.id AND p2.fee_id = f.id
                 )
                 WHERE u.role = 'resident' AND u.status = 'approved'
                   AND (p.id IS NULL OR p.status <> 'verified')
                ) AS overdue_fee_obligations,
                (SELECT COALESCE(SUM(f.amount), 0) FROM users u
                 INNER JOIN fees f ON f.due_date < CURRENT_DATE
                 LEFT JOIN payments p ON p.id = (
                     SELECT MAX(p2.id) FROM payments p2
                     WHERE p2.user_id = u.id AND p2.fee_id = f.id
                 )
                 WHERE u.role = 'resident' AND u.status = 'approved'
                   AND (p.id IS NULL OR p.status <> 'verified')
                ) AS overdue_fee_amount,
                (SELECT COUNT(*) FROM posts
                 WHERE is_announcement = TRUE AND is_archived = FALSE
                ) AS active_announcements,
                (SELECT COUNT(*) FROM posts
                 WHERE is_announcement = FALSE AND status = 'open' AND is_archived = FALSE
                ) AS open_community_posts,
                (SELECT COUNT(*) FROM posts
                 WHERE is_announcement = FALSE AND status = 'in_progress' AND is_archived = FALSE
                ) AS in_progress_community_posts,
                (SELECT COUNT(*) FROM posts
                 WHERE is_announcement = FALSE AND status = 'resolved' AND is_archived = FALSE
                ) AS resolved_community_posts,
                (SELECT COUNT(*) FROM posts
                 WHERE is_announcement = FALSE
                   AND created_at >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND created_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
                ) AS posts_this_month,
                (SELECT COUNT(*) FROM comments
                 WHERE created_at >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND created_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
                ) AS comments_this_month,
                (SELECT COUNT(*) FROM reactions
                 WHERE created_at >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND created_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
                ) AS reactions_this_month"
        )->fetch();
    }

    // Edit an active post only when the user owns it or is an administrator.
    public function updatePost(
        int $postId,
        int $userId,
        bool $isAdmin,
        string $title,
        string $body,
        string $category
    ): bool {
        $this->db->beginTransaction();
        try {
            $ownerStatement = $this->db->prepare(
                'SELECT user_id FROM posts WHERE id = :id AND is_archived = FALSE FOR UPDATE'
            );
            $ownerStatement->execute(['id' => $postId]);
            $ownerId = $ownerStatement->fetchColumn();
            if ($ownerId === false || (!$isAdmin && (int) $ownerId !== $userId)) {
                $this->db->rollBack();
                return false;
            }

            $statement = $this->db->prepare(
                'UPDATE posts SET title = :title, body = :body, category = :category WHERE id = :id'
            );
            $statement->execute([
                'title' => trim($title),
                'body' => trim($body),
                'category' => $category,
                'id' => $postId,
            ]);
            $this->db->commit();

            return true;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function updateCommunityRequest(
        int $postId,
        int $adminId,
        string $status,
        ?int $assignedAdminId,
        ?string $dueDate,
        string $note
    ): bool {
        if (!in_array($status, ['open', 'in_progress', 'resolved'], true)
            || mb_strlen($note) > 2000) {
            throw new DomainException('Enter a valid request status and update note.');
        }

        $this->db->beginTransaction();
        try {
            $actorStatement = $this->db->prepare(
                "SELECT id FROM users
                 WHERE id = :id AND role = 'admin' AND status = 'approved'
                 FOR UPDATE"
            );
            $actorStatement->execute(['id' => $adminId]);
            if ($actorStatement->fetchColumn() === false) {
                throw new DomainException('Only an active HOA administrator can update requests.');
            }

            $requestStatement = $this->db->prepare(
                "SELECT p.user_id, p.title, p.status, p.assigned_admin_id, p.due_date,
                        assigned_admin.full_name AS assigned_admin_name
                 FROM posts p
                 LEFT JOIN users assigned_admin ON assigned_admin.id = p.assigned_admin_id
                 WHERE p.id = :id AND p.is_announcement = FALSE
                   AND p.is_archived = FALSE
                 FOR UPDATE"
            );
            $requestStatement->execute(['id' => $postId]);
            $request = $requestStatement->fetch();
            if ($request === false) {
                $this->db->rollBack();
                return false;
            }

            $newAssigneeName = null;
            if ($assignedAdminId !== null) {
                $adminStatement = $this->db->prepare(
                    "SELECT full_name FROM users
                     WHERE id = :id AND role = 'admin' AND status = 'approved'
                     FOR UPDATE"
                );
                $adminStatement->execute(['id' => $assignedAdminId]);
                $newAssigneeName = $adminStatement->fetchColumn();
                if (!is_string($newAssigneeName)) {
                    throw new DomainException('Choose an active HOA administrator.');
                }
            }

            $oldStatus = (string) $request['status'];
            $oldAssigneeId = $request['assigned_admin_id'] === null
                ? null
                : (int) $request['assigned_admin_id'];
            $oldDueDate = $request['due_date'] !== null
                ? (string) $request['due_date']
                : null;
            $newNote = trim($note);
            $activities = [];
            $updates = [];

            if ($oldStatus !== $status) {
                $oldLabel = ucfirst(str_replace('_', ' ', $oldStatus));
                $newLabel = ucfirst(str_replace('_', ' ', $status));
                $message = 'Status changed from ' . $oldLabel . ' to ' . $newLabel . '.';
                $activities[] = [
                    'type' => 'status',
                    'old' => $oldStatus,
                    'new' => $status,
                    'message' => null,
                ];
                $updates[] = $message;
            }

            if ($oldAssigneeId !== $assignedAdminId) {
                $oldName = is_string($request['assigned_admin_name'])
                    ? $request['assigned_admin_name']
                    : 'Unassigned';
                $newName = is_string($newAssigneeName) ? $newAssigneeName : 'Unassigned';
                $message = $assignedAdminId === null
                    ? 'Assignment cleared from ' . $oldName . '.'
                    : ($oldAssigneeId === null
                        ? 'Assigned to ' . $newName . '.'
                        : 'Assignment changed from ' . $oldName . ' to ' . $newName . '.');
                $activities[] = [
                    'type' => 'assignment',
                    'old' => $oldAssigneeId !== null ? (string) $oldAssigneeId : null,
                    'new' => $assignedAdminId !== null ? (string) $assignedAdminId : null,
                    'message' => $message,
                ];
                $updates[] = $message;
            }

            if ($oldDueDate !== $dueDate) {
                $oldDateLabel = $oldDueDate !== null
                    ? date('M j, Y', strtotime($oldDueDate))
                    : 'No due date';
                $newDateLabel = $dueDate !== null
                    ? date('M j, Y', strtotime($dueDate))
                    : 'No due date';
                $message = $dueDate === null
                    ? 'Due date cleared (was ' . $oldDateLabel . ').'
                    : ($oldDueDate === null
                        ? 'Due date set for ' . $newDateLabel . '.'
                        : 'Due date changed from ' . $oldDateLabel . ' to ' . $newDateLabel . '.');
                $activities[] = [
                    'type' => 'due_date',
                    'old' => $oldDueDate,
                    'new' => $dueDate,
                    'message' => $message,
                ];
                $updates[] = $message;
            }

            if ($newNote !== '') {
                $activities[] = [
                    'type' => 'note',
                    'old' => null,
                    'new' => null,
                    'message' => $newNote,
                ];
                $updates[] = 'An administrator added an update note.';
            }

            $updateStatement = $this->db->prepare(
                'UPDATE posts
                 SET status = :status, assigned_admin_id = :assigned_admin_id, due_date = :due_date
                 WHERE id = :id'
            );
            $updateStatement->execute([
                'status' => $status,
                'assigned_admin_id' => $assignedAdminId,
                'due_date' => $dueDate,
                'id' => $postId,
            ]);

            if ($activities !== []) {
                $activityStatement = $this->db->prepare(
                    'INSERT INTO post_activity
                        (post_id, user_id, activity_type, old_value, new_value, message)
                     VALUES
                        (:post_id, :user_id, :activity_type, :old_value, :new_value, :message)'
                );
                foreach ($activities as $activity) {
                    $activityStatement->execute([
                        'post_id' => $postId,
                        'user_id' => $adminId,
                        'activity_type' => $activity['type'],
                        'old_value' => $activity['old'],
                        'new_value' => $activity['new'],
                        'message' => $activity['message'],
                    ]);
                }

                $notification = mb_substr(
                    'An HOA administrator updated your request "' . $request['title']
                    . '": ' . implode(' ', $updates),
                    0,
                    500
                );
                $this->notify(
                    (int) $request['user_id'],
                    'request_update',
                    $notification,
                    '?page=home&post=' . $postId . '#post-' . $postId
                );
                if ($assignedAdminId !== null && $assignedAdminId !== $adminId
                    && $assignedAdminId !== $oldAssigneeId) {
                    $this->notify(
                        $assignedAdminId,
                        'request_update',
                        'A community request was assigned to you: '
                            . mb_substr((string) $request['title'], 0, 400),
                        '?page=home&post=' . $postId . '#post-' . $postId
                    );
                }
            }

            $this->db->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    // Hide an active post from the feed without deleting its record.
    public function archivePost(int $postId, int $userId, bool $isAdmin): bool
    {
        $statement = $this->db->prepare(
            'UPDATE posts SET is_archived = TRUE
             WHERE id = :id AND is_archived = FALSE AND (user_id = :user_id OR :is_admin = TRUE)'
        );
        $statement->execute([
            'id' => $postId,
            'user_id' => $userId,
            'is_admin' => $isAdmin,
        ]);

        return $statement->rowCount() === 1;
    }

    // Community comments: fetch approved-user comments grouped by post ID.
    public function commentsForPosts(array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $statement = $this->db->prepare(
            "SELECT c.id, c.post_id, c.user_id, c.body, c.created_at, u.full_name
             FROM comments c
             INNER JOIN users u ON u.id = c.user_id
             WHERE c.post_id IN ($placeholders) AND u.status = 'approved'
             ORDER BY c.created_at ASC"
        );
        $statement->execute($postIds);
        $comments = [];

        foreach ($statement->fetchAll() as $comment) {
            $comments[(int) $comment['post_id']][] = $comment;
        }

        return $comments;
    }

    // Community comments: insert a comment and notify the post owner.
    public function addComment(int $postId, int $userId, string $body): int
    {
        $statement = $this->db->prepare(
            "INSERT INTO comments (post_id, user_id, body)
             SELECT :post_id, :user_id, :body
             FROM posts p
             INNER JOIN users author ON author.id = p.user_id
             INNER JOIN users viewer ON viewer.id = :viewer_id
             LEFT JOIN subdivision_lots viewer_lot
               ON viewer_lot.svg_id = viewer.subdivision_lot_id
             WHERE p.id = :post_check AND p.is_archived = FALSE
               AND author.status = 'approved' AND viewer.status = 'approved'
               AND (
                 viewer.role = 'admin' OR p.is_announcement = FALSE
                 OR p.announcement_audience = 'all'
                 OR (p.announcement_audience = 'homeowners' AND viewer.occupancy_type = 'homeowner')
                 OR (p.announcement_audience = 'tenants' AND viewer.occupancy_type = 'tenant')
                 OR (p.announcement_audience = 'block' AND viewer_lot.block_no = p.announcement_block)
               )"
        );
        $statement->execute([
            'post_id' => $postId,
            'user_id' => $userId,
            'body' => trim($body),
            'post_check' => $postId,
            'viewer_id' => $userId,
        ]);
        if ($statement->rowCount() !== 1) {
            throw new DomainException('That community post is not available.');
        }

        $ownerStatement = $this->db->prepare(
            'SELECT user_id, title, assigned_admin_id FROM posts WHERE id = :id'
        );
        $ownerStatement->execute(['id' => $postId]);
        $owner = $ownerStatement->fetch();
        if ($owner && (int) $owner['user_id'] !== $userId) {
            $this->notify(
                (int) $owner['user_id'],
                'reply',
                'A neighbor commented on your post: ' . $owner['title'],
                '?page=home&post=' . $postId . '#post-' . $postId
            );
        }
        if ($owner && $owner['assigned_admin_id'] !== null
            && (int) $owner['assigned_admin_id'] !== $userId
            && (int) $owner['assigned_admin_id'] !== (int) $owner['user_id']) {
            $this->notify(
                (int) $owner['assigned_admin_id'],
                'request_update',
                'A new comment was added to an assigned community request: ' . $owner['title'],
                '?page=home&post=' . $postId . '#post-' . $postId
            );
        }

        return (int) $this->db->lastInsertId();
    }

    public function userReactions(int $userId, array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $statement = $this->db->prepare(
            "SELECT post_id, type FROM reactions WHERE user_id = ? AND post_id IN ($placeholders)"
        );
        $statement->execute(array_merge([$userId], $postIds));

        $reactions = [];
        foreach ($statement->fetchAll() as $row) {
            $reactions[(int) $row['post_id']] = $row['type'];
        }

        return $reactions;
    }

    public function reactedPostIds(int $userId, array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $statement = $this->db->prepare(
            "SELECT post_id FROM reactions WHERE user_id = ? AND post_id IN ($placeholders)"
        );
        $statement->execute(array_merge([$userId], $postIds));

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function createPost(
        int $userId,
        string $title,
        string $body,
        string $category,
        ?string $imagePath = null
    ): int {
        $statement = $this->db->prepare(
            "INSERT INTO posts (user_id, title, body, post_image, category, status)
             VALUES (:user_id, :title, :body, :post_image, :category, 'open')"
        );
        $statement->execute([
            'user_id' => $userId,
            'title' => trim($title),
            'body' => trim($body),
            'post_image' => $imagePath,
            'category' => $category,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function createAnnouncement(
        int $userId,
        string $title,
        string $body,
        bool $pinned,
        ?string $dueDate,
        string $audience,
        ?int $audienceBlock,
        string $action,
        ?int $linkedFeeId
    ): void {
        if (!in_array($audience, ['all', 'homeowners', 'tenants', 'block'], true)
            || !in_array($action, ['none', 'acknowledge', 'rsvp'], true)
            || ($audience === 'block' && (!$audienceBlock || $audienceBlock < 1))
            || ($audience !== 'block' && $audienceBlock !== null)
            || ($action !== 'none' && $dueDate === null)
            || ($dueDate !== null && $dueDate < date('Y-m-d'))) {
            throw new DomainException('Enter a valid audience, response requirement, and future deadline.');
        }

        if ($audience === 'block') {
            $blockExists = $this->db->prepare(
                'SELECT 1 FROM subdivision_lots WHERE block_no = :block_no LIMIT 1'
            );
            $blockExists->execute(['block_no' => $audienceBlock]);
            if ($blockExists->fetchColumn() === false) {
                throw new DomainException('The selected block is unavailable.');
            }
        }
        if ($linkedFeeId !== null) {
            $feeExists = $this->db->prepare('SELECT 1 FROM fees WHERE id = :id');
            $feeExists->execute(['id' => $linkedFeeId]);
            if ($feeExists->fetchColumn() === false) {
                throw new DomainException('The selected fee is unavailable.');
            }
        }

        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare(
                "INSERT INTO posts (
                    user_id, title, body, category, is_announcement, is_pinned,
                    announcement_due_date, announcement_audience, announcement_block,
                    announcement_action, linked_fee_id
                 ) VALUES (
                    :user_id, :title, :body, 'concern', TRUE, :is_pinned,
                    :due_date, :audience, :audience_block, :action, :linked_fee_id
                 )"
            );
            $statement->execute([
                'user_id' => $userId,
                'title' => trim($title),
                'body' => trim($body),
                'is_pinned' => $pinned,
                'due_date' => $dueDate,
                'audience' => $audience,
                'audience_block' => $audienceBlock,
                'action' => $action,
                'linked_fee_id' => $linkedFeeId,
            ]);
            $postId = (int) $this->db->lastInsertId();

            $notification = $this->db->prepare(
                "INSERT INTO notifications (user_id, type, message, link)
                 SELECT audience.id, 'announcement', :message,
                        CONCAT('?page=home&post=', :post_id)
                 FROM users audience
                 LEFT JOIN subdivision_lots audience_lot
                   ON audience_lot.svg_id = audience.subdivision_lot_id
                 WHERE audience.role = 'resident' AND audience.status = 'approved'
                   AND CASE :audience
                     WHEN 'all' THEN TRUE
                     WHEN 'homeowners' THEN audience.occupancy_type = 'homeowner'
                     WHEN 'tenants' THEN audience.occupancy_type = 'tenant'
                     WHEN 'block' THEN audience_lot.block_no = :audience_block
                     ELSE FALSE
                   END"
            );
            $notification->execute([
                'message' => 'New community announcement: ' . trim($title),
                'post_id' => $postId,
                'audience' => $audience,
                'audience_block' => $audienceBlock,
            ]);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function respondToAnnouncement(int $postId, int $userId, string $response): void
    {
        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare(
                "SELECT p.announcement_action, p.announcement_due_date
                 FROM posts p
                 INNER JOIN users viewer
                   ON viewer.id = :user_id AND viewer.role = 'resident'
                  AND viewer.status = 'approved'
                 LEFT JOIN subdivision_lots viewer_lot
                   ON viewer_lot.svg_id = viewer.subdivision_lot_id
                 WHERE p.id = :post_id AND p.is_announcement = TRUE
                   AND p.is_archived = FALSE
                   AND (
                     p.announcement_audience = 'all'
                     OR (p.announcement_audience = 'homeowners' AND viewer.occupancy_type = 'homeowner')
                     OR (p.announcement_audience = 'tenants' AND viewer.occupancy_type = 'tenant')
                     OR (p.announcement_audience = 'block' AND viewer_lot.block_no = p.announcement_block)
                   )
                 FOR UPDATE"
            );
            $statement->execute(['user_id' => $userId, 'post_id' => $postId]);
            $announcement = $statement->fetch();
            if ($announcement === false) {
                throw new DomainException('This announcement is unavailable to your account.');
            }
            if ($announcement['announcement_due_date'] !== null
                && $announcement['announcement_due_date'] < date('Y-m-d')) {
                throw new DomainException('The response deadline for this announcement has passed.');
            }

            $action = $announcement['announcement_action'];
            $validResponse = ($action === 'acknowledge' && $response === 'acknowledged')
                || ($action === 'rsvp' && in_array($response, ['attending', 'not_attending'], true));
            if (!$validResponse) {
                throw new DomainException('Choose a response that matches this announcement.');
            }

            $saveResponse = $this->db->prepare(
                'INSERT INTO announcement_responses (post_id, user_id, response)
                 VALUES (:post_id, :user_id, :response)
                 ON DUPLICATE KEY UPDATE response = VALUES(response), updated_at = CURRENT_TIMESTAMP'
            );
            $saveResponse->execute([
                'post_id' => $postId,
                'user_id' => $userId,
                'response' => $response,
            ]);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function deliverAnnouncementReminders(int $userId): void
    {
        $statement = $this->db->prepare(
            "SELECT p.id, p.title, p.announcement_due_date
             FROM posts p
             INNER JOIN users viewer
               ON viewer.id = :user_id AND viewer.role = 'resident'
              AND viewer.status = 'approved'
             LEFT JOIN subdivision_lots viewer_lot
               ON viewer_lot.svg_id = viewer.subdivision_lot_id
             LEFT JOIN announcement_responses response
               ON response.post_id = p.id AND response.user_id = viewer.id
             WHERE p.is_announcement = TRUE AND p.is_archived = FALSE
               AND p.announcement_action IN ('acknowledge', 'rsvp')
               AND p.announcement_due_date BETWEEN CURRENT_DATE
                   AND DATE_ADD(CURRENT_DATE, INTERVAL 3 DAY)
               AND response.user_id IS NULL
               AND CASE p.announcement_audience
                 WHEN 'all' THEN TRUE
                 WHEN 'homeowners' THEN viewer.occupancy_type = 'homeowner'
                 WHEN 'tenants' THEN viewer.occupancy_type = 'tenant'
                 WHEN 'block' THEN viewer_lot.block_no = p.announcement_block
                 ELSE FALSE
               END
             FOR UPDATE"
        );
        $saveDelivery = $this->db->prepare(
            'INSERT IGNORE INTO announcement_reminder_deliveries (post_id, user_id, reminder_type)
             VALUES (:post_id, :user_id, :reminder_type)'
        );
        $saveNotification = $this->db->prepare(
            'INSERT INTO notifications (user_id, type, message, link)
             VALUES (:user_id, \'reminder\', :message, :link)'
        );
        $this->db->beginTransaction();
        try {
            $statement->execute(['user_id' => $userId]);
            foreach ($statement->fetchAll() as $announcement) {
                $reminderType = $announcement['announcement_due_date'] === date('Y-m-d')
                    ? 'deadline'
                    : 'three_days';
                $saveDelivery->execute([
                    'post_id' => $announcement['id'],
                    'user_id' => $userId,
                    'reminder_type' => $reminderType,
                ]);
                if ($saveDelivery->rowCount() === 1) {
                    $saveNotification->execute([
                        'user_id' => $userId,
                        'message' => 'Action needed: "' . $announcement['title']
                            . '" is due ' . date('M j, Y', strtotime($announcement['announcement_due_date'])) . '.',
                        'link' => '?page=home&post=' . (int) $announcement['id'],
                    ]);
                }
            }
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function toggleReaction(int $postId, int $userId, string $type = 'upvote'): array
    {
        if (!$this->postVisibleToUser($postId, $userId)) {
            throw new DomainException('That community post is not available.');
        }
        $type = $type === 'downvote' ? 'downvote' : 'upvote';
        $existing = $this->db->prepare(
            'SELECT id, type FROM reactions WHERE post_id = :post_id AND user_id = :user_id'
        );
        $existing->execute(['post_id' => $postId, 'user_id' => $userId]);
        $row = $existing->fetch();

        if ($row !== false) {
            if ($row['type'] === $type) {
                $delete = $this->db->prepare('DELETE FROM reactions WHERE id = :id');
                $delete->execute(['id' => $row['id']]);
                $userReaction = null;
            } else {
                $update = $this->db->prepare('UPDATE reactions SET type = :type WHERE id = :id');
                $update->execute(['type' => $type, 'id' => $row['id']]);
                $userReaction = $type;
            }
        } else {
            $insert = $this->db->prepare(
                "INSERT INTO reactions (post_id, user_id, type)
                 SELECT :post_id, :user_id, :type
                 FROM posts p INNER JOIN users u ON u.id = p.user_id
                 WHERE p.id = :post_check AND u.status = 'approved'"
            );
            $insert->execute([
                'post_id' => $postId,
                'user_id' => $userId,
                'type' => $type,
                'post_check' => $postId,
            ]);
            if ($insert->rowCount() !== 1) {
                throw new DomainException('That community post is not available.');
            }
            $userReaction = $type;
        }

        if ($userReaction !== null) {
            $postStatement = $this->db->prepare(
                'SELECT p.user_id, LEFT(p.title, 300) AS title,
                        reactor.full_name AS reactor_name
                 FROM posts p
                 INNER JOIN users reactor ON reactor.id = :reactor_id
                 WHERE p.id = :post_id'
            );
            $postStatement->execute([
                'reactor_id' => $userId,
                'post_id' => $postId,
            ]);
            $post = $postStatement->fetch();
            if ($post === false) {
                throw new DomainException('That community post is not available.');
            }
            if ((int) $post['user_id'] !== $userId) {
                $verb = $type === 'upvote' ? 'upvoted' : 'downvoted';
                $this->notify(
                    (int) $post['user_id'],
                    'reaction',
                    $post['reactor_name'] . ' ' . $verb . ' your post: ' . $post['title'],
                    '?page=home#post-' . $postId
                );
            }
        }

        $countStmt = $this->db->prepare(
            "SELECT 
                COUNT(*) AS total,
                SUM(CASE WHEN type = 'upvote' THEN 1 ELSE 0 END) AS upvotes,
                SUM(CASE WHEN type = 'downvote' THEN 1 ELSE 0 END) AS downvotes
             FROM reactions WHERE post_id = :post_id"
        );
        $countStmt->execute(['post_id' => $postId]);
        $counts = $countStmt->fetch();

        $upvotes = (int) ($counts['upvotes'] ?? 0);
        $downvotes = (int) ($counts['downvotes'] ?? 0);

        return [
            'reacted' => $userReaction === 'upvote',
            'userReaction' => $userReaction,
            'upvotes' => $upvotes,
            'downvotes' => $downvotes,
            'count' => $upvotes,
        ];
    }

    private function postVisibleToUser(int $postId, int $userId): bool
    {
        $statement = $this->db->prepare(
            "SELECT 1
             FROM posts p
             INNER JOIN users author ON author.id = p.user_id
             INNER JOIN users viewer ON viewer.id = :user_id
             LEFT JOIN subdivision_lots viewer_lot
               ON viewer_lot.svg_id = viewer.subdivision_lot_id
             WHERE p.id = :post_id AND p.is_archived = FALSE
               AND author.status = 'approved' AND viewer.status = 'approved'
               AND (
                 viewer.role = 'admin' OR p.is_announcement = FALSE
                 OR p.announcement_audience = 'all'
                 OR (p.announcement_audience = 'homeowners' AND viewer.occupancy_type = 'homeowner')
                 OR (p.announcement_audience = 'tenants' AND viewer.occupancy_type = 'tenant')
                 OR (p.announcement_audience = 'block' AND viewer_lot.block_no = p.announcement_block)
               )
             LIMIT 1"
        );
        $statement->execute(['user_id' => $userId, 'post_id' => $postId]);

        return $statement->fetchColumn() !== false;
    }

    public function feesForResident(int $userId): array
    {
        $statement = $this->db->prepare(
            "SELECT f.id, f.title, f.description, f.amount, f.due_date, f.type,
                    COALESCE(last_payment.status, 'due') AS payment_status,
                    last_payment.reference_no, last_payment.remarks,
                    last_payment.created_at AS payment_created_at
             FROM fees f
             LEFT JOIN (
               SELECT p1.fee_id, p1.status, p1.reference_no, p1.remarks, p1.created_at
               FROM payments p1
               INNER JOIN (
                 SELECT fee_id, MAX(id) AS latest_id
                 FROM payments WHERE user_id = :user_id
                 GROUP BY fee_id
               ) latest ON latest.latest_id = p1.id
             ) last_payment ON last_payment.fee_id = f.id
             ORDER BY f.due_date DESC, f.id DESC"
        );
        $statement->execute(['user_id' => $userId]);
        $fees = $statement->fetchAll();

        foreach ($fees as &$fee) {
            if ($fee['payment_status'] === 'due') {
                $fee['payment_status'] = $fee['due_date'] < date('Y-m-d') ? 'overdue' : 'due';
            }
            if ($fee['payment_status'] === 'verified') {
                $fee['payment_status'] = 'paid';
            }
        }
        unset($fee);

        return $fees;
    }

    public function submitPayment(
        int $userId,
        int $feeId,
        string $method,
        string $reference,
        ?string $proofPath
    ): void {
        $this->db->beginTransaction();
        try {
            $feeStatement = $this->db->prepare('SELECT amount FROM fees WHERE id = :id FOR UPDATE');
            $feeStatement->execute(['id' => $feeId]);
            $amount = $feeStatement->fetchColumn();
            if ($amount === false) {
                throw new DomainException('The selected fee no longer exists.');
            }

            $latestPayment = $this->db->prepare(
                'SELECT status FROM payments WHERE user_id = :user_id AND fee_id = :fee_id
                 ORDER BY id DESC LIMIT 1'
            );
            $latestPayment->execute(['user_id' => $userId, 'fee_id' => $feeId]);
            $latestStatus = $latestPayment->fetchColumn();
            if (in_array($latestStatus, ['pending', 'verified'], true)) {
                throw new DomainException(
                    $latestStatus === 'pending'
                        ? 'A payment for this fee is already awaiting review.'
                        : 'This fee has already been paid.'
                );
            }

            $insert = $this->db->prepare(
                "INSERT INTO payments (user_id, fee_id, amount, method, reference_no, proof_image, status)
                 VALUES (:user_id, :fee_id, :amount, :method, :reference_no, :proof_image, 'pending')"
            );
            $insert->execute([
                'user_id' => $userId,
                'fee_id' => $feeId,
                'amount' => $amount,
                'method' => $method,
                'reference_no' => trim($reference) !== '' ? trim($reference) : null,
                'proof_image' => $proofPath,
            ]);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function feeTransactionHistory(int $userId): array
    {
        $statement = $this->db->prepare(
            'SELECT f.id AS fee_id, f.title, f.description, f.amount AS fee_amount,
                    f.due_date, f.type, f.created_at AS charged_at,
                    fee_creator.full_name AS fee_creator_name,
                    p.id AS payment_id, p.amount AS payment_amount, p.method,
                    p.reference_no, p.status, p.remarks, p.provider, p.proof_image,
                    p.created_at AS submitted_at, p.verified_at,
                    reviewer.full_name AS reviewer_name
             FROM fees f
             INNER JOIN users fee_creator ON fee_creator.id = f.created_by
             LEFT JOIN payments p ON p.fee_id = f.id AND p.user_id = :user_id
             LEFT JOIN users reviewer ON reviewer.id = p.verified_by
             ORDER BY f.created_at DESC, f.id DESC, p.created_at ASC, p.id ASC'
        );
        $statement->execute(['user_id' => $userId]);

        $transactions = [];
        foreach ($statement->fetchAll() as $row) {
            $feeId = (int) $row['fee_id'];
            if (!isset($transactions[$feeId])) {
                $transactions[$feeId] = [
                    'fee_id' => $feeId,
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'fee_amount' => $row['fee_amount'],
                    'due_date' => $row['due_date'],
                    'type' => $row['type'],
                    'charged_at' => $row['charged_at'],
                    'fee_creator_name' => $row['fee_creator_name'],
                    'payments' => [],
                ];
            }
            if ($row['payment_id'] !== null) {
                $transactions[$feeId]['payments'][] = [
                    'id' => (int) $row['payment_id'],
                    'amount' => $row['payment_amount'],
                    'method' => $row['method'],
                    'reference_no' => $row['reference_no'],
                    'status' => $row['status'],
                    'remarks' => $row['remarks'],
                    'provider' => $row['provider'],
                    'proof_image' => $row['proof_image'],
                    'submitted_at' => $row['submitted_at'],
                    'verified_at' => $row['verified_at'],
                    'reviewer_name' => $row['reviewer_name'],
                ];
            }
        }

        return array_values($transactions);
    }

    public function notifications(int $userId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, type, message, link, is_read, created_at
             FROM notifications WHERE user_id = :user_id
             ORDER BY created_at DESC LIMIT 100'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function markNotificationRead(int $notificationId, int $userId): void
    {
        $statement = $this->db->prepare(
            'UPDATE notifications SET is_read = TRUE WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute(['id' => $notificationId, 'user_id' => $userId]);
    }

    public function markAllNotificationsRead(int $userId): void
    {
        $statement = $this->db->prepare(
            'UPDATE notifications SET is_read = TRUE WHERE user_id = :user_id AND is_read = FALSE'
        );
        $statement->execute(['user_id' => $userId]);
    }

    public function createFee(
        int $createdBy,
        string $title,
        string $description,
        string $amount,
        string $dueDate,
        string $type
    ): void {
        $statement = $this->db->prepare(
            'INSERT INTO fees (title, description, amount, due_date, type, created_by)
             VALUES (:title, :description, :amount, :due_date, :type, :created_by)'
        );
        $statement->execute([
            'title' => trim($title),
            'description' => trim($description) !== '' ? trim($description) : null,
            'amount' => $amount,
            'due_date' => $dueDate,
            'type' => $type,
            'created_by' => $createdBy,
        ]);
    }

    public function pendingPayments(): array
    {
        return $this->db->query(
            "SELECT p.id, p.user_id, p.fee_id, p.amount, p.method, p.reference_no, p.provider,
                    p.proof_image, p.created_at, u.full_name, u.house_no, f.title
             FROM payments p
             INNER JOIN users u ON u.id = p.user_id
             INNER JOIN fees f ON f.id = p.fee_id
             WHERE p.status = 'pending'
             ORDER BY p.created_at ASC"
        )->fetchAll();
    }

    public function reviewedPayments(): array
    {
        return $this->db->query(
            "SELECT p.id, p.amount, p.method, p.reference_no, p.status, p.remarks,
                    p.provider, p.proof_image, p.created_at, p.verified_at,
                    u.full_name, u.house_no, f.title, reviewer.full_name AS reviewer_name
             FROM payments p
             INNER JOIN users u ON u.id = p.user_id
             INNER JOIN fees f ON f.id = p.fee_id
             LEFT JOIN users reviewer ON reviewer.id = p.verified_by
             WHERE p.status IN ('verified', 'rejected')
               AND p.verified_at IS NOT NULL
             ORDER BY p.verified_at DESC, p.id DESC
             LIMIT 100"
        )->fetchAll();
    }

    public function reviewPayment(int $paymentId, int $reviewerId, string $status, string $remarks): bool
    {
        $statement = $this->db->prepare(
            "UPDATE payments
             SET status = :status, remarks = :remarks, verified_by = :verified_by,
                 verified_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status = 'pending'"
        );
        $statement->execute([
            'status' => $status,
            'remarks' => trim($remarks) !== '' ? trim($remarks) : null,
            'verified_by' => $reviewerId,
            'id' => $paymentId,
        ]);
        if ($statement->rowCount() !== 1) {
            return false;
        }

        $owner = $this->db->prepare(
            'SELECT user_id, fee_id FROM payments WHERE id = :id'
        );
        $owner->execute(['id' => $paymentId]);
        $payment = $owner->fetch();
        if ($payment) {
            $fee = $this->db->prepare('SELECT title FROM fees WHERE id = :id');
            $fee->execute(['id' => $payment['fee_id']]);
            $title = (string) $fee->fetchColumn();
            $this->notify(
                (int) $payment['user_id'],
                'payment',
                'Your payment for ' . $title . ' was ' . $status . '.',
                '?page=bills'
            );
        }

        return true;
    }

    public function createExpense(
        int $recordedBy,
        string $description,
        string $amount,
        string $category,
        string $expenseDate,
        ?string $receiptPath,
        bool $shareReceiptWithResidents
    ): void {
        $statement = $this->db->prepare(
            'INSERT INTO expenses (
                description, amount, category, expense_date, receipt_image,
                receipt_shared_with_residents, recorded_by
             ) VALUES (
                :description, :amount, :category, :expense_date, :receipt_image,
                :receipt_shared_with_residents, :recorded_by
             )'
        );
        $statement->execute([
            'description' => trim($description),
            'amount' => $amount,
            'category' => trim($category),
            'expense_date' => $expenseDate,
            'receipt_image' => $receiptPath,
            'receipt_shared_with_residents' => $shareReceiptWithResidents,
            'recorded_by' => $recordedBy,
        ]);
    }

    public function expenses(): array
    {
        return $this->db->query(
            'SELECT e.id, e.description, e.amount, e.category, e.expense_date,
                    e.receipt_image, e.receipt_shared_with_residents, e.created_at, u.full_name
             FROM expenses e INNER JOIN users u ON u.id = e.recorded_by
             ORDER BY e.expense_date DESC, e.id DESC LIMIT 100'
        )->fetchAll();
    }

    public function communityFinancialSummary(): array
    {
        return $this->db->query(
            "SELECT
                (SELECT COALESCE(SUM(amount), 0) FROM payments
                 WHERE status = 'verified'
                   AND COALESCE(provider, '') <> 'demo'
                   AND verified_at >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND verified_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
                ) AS collections_this_month,
                (SELECT COALESCE(SUM(amount), 0) FROM expenses
                 WHERE expense_date >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
                   AND expense_date <= CURRENT_DATE
                ) AS expenses_this_month,
                (SELECT COUNT(*) FROM users u
                 INNER JOIN fees f ON f.due_date < CURRENT_DATE
                 LEFT JOIN payments p ON p.id = (
                     SELECT MAX(p2.id) FROM payments p2
                     WHERE p2.user_id = u.id AND p2.fee_id = f.id
                 )
                 WHERE u.role = 'resident' AND u.status = 'approved'
                   AND (p.id IS NULL OR p.status <> 'verified')
                ) AS overdue_fee_obligations,
                (SELECT COALESCE(SUM(f.amount), 0) FROM users u
                 INNER JOIN fees f ON f.due_date < CURRENT_DATE
                 LEFT JOIN payments p ON p.id = (
                     SELECT MAX(p2.id) FROM payments p2
                     WHERE p2.user_id = u.id AND p2.fee_id = f.id
                 )
                 WHERE u.role = 'resident' AND u.status = 'approved'
                   AND (p.id IS NULL OR p.status <> 'verified')
                ) AS overdue_fee_amount"
        )->fetch();
    }

    public function communityExpenseCategories(): array
    {
        return $this->db->query(
            "SELECT category, COUNT(*) AS expense_count, SUM(amount) AS total_amount
             FROM expenses
             WHERE expense_date >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
               AND expense_date <= CURRENT_DATE
             GROUP BY category
             ORDER BY total_amount DESC, category ASC"
        )->fetchAll();
    }

    public function communityRecentExpenses(): array
    {
        return $this->db->query(
            'SELECT id, amount, category, expense_date,
                    CASE WHEN receipt_shared_with_residents = TRUE THEN receipt_image ELSE NULL END
                        AS shared_receipt
             FROM expenses
             ORDER BY expense_date DESC, id DESC
             LIMIT 10'
        )->fetchAll();
    }

    public function setExpenseReceiptSharing(
        int $expenseId,
        int $adminId,
        bool $shareWithResidents
    ): bool {
        $expense = $this->db->prepare(
            "SELECT e.id
             FROM expenses e
             INNER JOIN users actor ON actor.id = :admin_id
               AND actor.role = 'admin' AND actor.status = 'approved'
             WHERE e.id = :expense_id AND e.receipt_image IS NOT NULL"
        );
        $expense->execute(['admin_id' => $adminId, 'expense_id' => $expenseId]);
        if ($expense->fetchColumn() === false) {
            return false;
        }

        $statement = $this->db->prepare(
            'UPDATE expenses
             SET receipt_shared_with_residents = :share_with_residents
             WHERE id = :expense_id AND receipt_image IS NOT NULL'
        );
        $statement->execute([
            'share_with_residents' => $shareWithResidents,
            'expense_id' => $expenseId,
        ]);

        return true;
    }

    public function findExpenseReceipt(int $expenseId, int $viewerId): ?string
    {
        $statement = $this->db->prepare(
            "SELECT e.receipt_image
             FROM expenses e
             INNER JOIN users viewer ON viewer.id = :viewer_id
               AND viewer.status = 'approved'
             WHERE e.id = :expense_id AND e.receipt_image IS NOT NULL
               AND (
                   viewer.role = 'admin'
                   OR (viewer.role = 'resident' AND e.receipt_shared_with_residents = TRUE)
               )"
        );
        $statement->execute(['viewer_id' => $viewerId, 'expense_id' => $expenseId]);
        $path = $statement->fetchColumn();

        return $path === false ? null : (string) $path;
    }

    public function findReceipt(int $paymentId, ?int $userId, bool $canReview): ?array
    {
        $sql = 'SELECT proof_image, user_id FROM payments WHERE id = :id';
        if (!$canReview) {
            $sql .= ' AND user_id = :user_id';
        }
        $statement = $this->db->prepare($sql);
        $params = ['id' => $paymentId];
        if (!$canReview) {
            $params['user_id'] = $userId;
        }
        $statement->execute($params);
        $receipt = $statement->fetch();

        return $receipt === false ? null : $receipt;
    }

    public function createDemoPayment(int $userId, int $feeId): array
    {
        $this->db->beginTransaction();
        try {
            $fee = $this->db->prepare('SELECT title, amount FROM fees WHERE id = :id FOR UPDATE');
            $fee->execute(['id' => $feeId]);
            $row = $fee->fetch();
            if ($row === false) {
                throw new DomainException('The selected fee no longer exists.');
            }

            $latest = $this->db->prepare(
                'SELECT status FROM payments WHERE user_id = :user_id AND fee_id = :fee_id
                 ORDER BY id DESC LIMIT 1'
            );
            $latest->execute(['user_id' => $userId, 'fee_id' => $feeId]);
            $latestStatus = $latest->fetchColumn();
            if (in_array($latestStatus, ['pending', 'verified'], true)) {
                throw new DomainException(
                    $latestStatus === 'pending'
                        ? 'A payment for this fee is already awaiting review.'
                        : 'This fee has already been paid.'
                );
            }

            $insert = $this->db->prepare(
                "INSERT INTO payments
                    (user_id, fee_id, amount, method, status, remarks, provider)
                 VALUES (:user_id, :fee_id, :amount, 'e-wallet', 'pending',
                    'Demo payment submitted for admin review. No money was charged.', 'demo')"
            );
            $insert->execute([
                'user_id' => $userId,
                'fee_id' => $feeId,
                'amount' => $row['amount'],
            ]);
            $paymentId = (int) $this->db->lastInsertId();
            $reference = 'DEMO-' . $paymentId;
            $update = $this->db->prepare(
                'UPDATE payments
                 SET reference_no = :reference_no, provider_ref = :provider_ref
                 WHERE id = :id'
            );
            $update->execute([
                'reference_no' => $reference,
                'provider_ref' => $reference,
                'id' => $paymentId,
            ]);

            $this->notify(
                $userId,
                'payment',
                'Your demo payment for ' . (string) $row['title'] . ' is awaiting admin review. No money was charged.',
                '?page=bills'
            );
            $this->db->commit();

            return [
                'reference_no' => $reference,
            ];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function createPayMongoPayment(int $userId, int $feeId): array
    {
        $this->db->beginTransaction();
        try {
            $fee = $this->db->prepare('SELECT title, amount FROM fees WHERE id = :id FOR UPDATE');
            $fee->execute(['id' => $feeId]);
            $row = $fee->fetch();
            if ($row === false) {
                throw new DomainException('The selected fee no longer exists.');
            }

            $latest = $this->db->prepare(
                'SELECT status FROM payments WHERE user_id = :user_id AND fee_id = :fee_id
                 ORDER BY id DESC LIMIT 1'
            );
            $latest->execute(['user_id' => $userId, 'fee_id' => $feeId]);
            $latestStatus = $latest->fetchColumn();
            if (in_array($latestStatus, ['pending', 'verified'], true)) {
                throw new DomainException(
                    $latestStatus === 'pending'
                        ? 'A payment for this fee is already awaiting review.'
                        : 'This fee has already been paid.'
                );
            }

            $insert = $this->db->prepare(
                "INSERT INTO payments (user_id, fee_id, amount, method, status, provider)
                 VALUES (:user_id, :fee_id, :amount, 'e-wallet', 'pending', 'paymongo')"
            );
            $insert->execute([
                'user_id' => $userId,
                'fee_id' => $feeId,
                'amount' => $row['amount'],
            ]);
            $paymentId = (int) $this->db->lastInsertId();
            $this->db->commit();

            return [
                'id' => $paymentId,
                'title' => (string) $row['title'],
                'amount' => (string) $row['amount'],
            ];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function setPayMongoCheckout(int $paymentId, string $checkoutId, string $checkoutUrl): void
    {
        $statement = $this->db->prepare(
            'UPDATE payments SET provider_ref = :provider_ref, reference_no = :reference_no
             WHERE id = :id AND status = \'pending\' AND provider = \'paymongo\''
        );
        $statement->execute([
            'provider_ref' => $checkoutId,
            'reference_no' => $checkoutId,
            'id' => $paymentId,
        ]);
    }

    public function verifyPayMongoPayment(?string $checkoutId, ?int $paymentId): bool
    {
        if ($checkoutId !== null) {
            $statement = $this->db->prepare(
                'SELECT id FROM payments
                 WHERE provider = \'paymongo\' AND provider_ref = :checkout_id AND status = \'pending\' LIMIT 1'
            );
            $statement->execute(['checkout_id' => $checkoutId]);
            $row = $statement->fetch();
            if ($row !== false) {
                $paymentId = (int) $row['id'];
            }
        }

        if ($paymentId === null) {
            return false;
        }

        $statement = $this->db->prepare(
            'UPDATE payments SET status = \'verified\', verified_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status = \'pending\' AND provider = \'paymongo\''
        );
        $statement->execute(['id' => $paymentId]);
        if ($statement->rowCount() !== 1) {
            return false;
        }

        $owner = $this->db->prepare('SELECT user_id, fee_id FROM payments WHERE id = :id');
        $owner->execute(['id' => $paymentId]);
        $payment = $owner->fetch();
        if ($payment) {
            $fee = $this->db->prepare('SELECT title FROM fees WHERE id = :id');
            $fee->execute(['id' => $payment['fee_id']]);
            $title = (string) $fee->fetchColumn();
            $this->notify(
                (int) $payment['user_id'],
                'payment',
                'Your PayMongo test payment for ' . $title . ' was verified.',
                '?page=bills'
            );
        }

        return true;
    }

    private function notify(int $userId, string $type, string $message, ?string $link): void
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
