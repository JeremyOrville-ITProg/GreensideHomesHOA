<?php
if (!isset($user) || !is_array($user)) {
    $user = [];
}
$user = array_merge([
    'id' => 0,
    'full_name' => 'User',
    'email' => '',
    'house_no' => '',
    'role' => 'resident',
    'occupancy_type' => 'homeowner',
], $user);
if (!isset($page) || !is_string($page)) {
    $page = 'home';
}
$allowedViewPages = ['home', 'bills', 'alerts', 'profile', 'create', 'admin'];
if (!in_array($page, $allowedViewPages, true)) {
    $page = 'home';
}
if (!isset($posts) || !is_array($posts)) {
    $posts = [];
}
if (!isset($fees) || !is_array($fees)) {
    $fees = [];
}
if (!isset($transactionHistory) || !is_array($transactionHistory)) {
    $transactionHistory = [];
}
if (!isset($announcementResponses) || !is_array($announcementResponses)) {
    $announcementResponses = [];
}
if (!isset($notifications) || !is_array($notifications)) {
    $notifications = [];
}
if (!isset($reactedPostIds) || !is_array($reactedPostIds)) {
    $reactedPostIds = [];
}
if (!isset($userReactions) || !is_array($userReactions)) {
    $userReactions = [];
}
if (!isset($postActivityByPost) || !is_array($postActivityByPost)) {
    $postActivityByPost = [];
}
if (!isset($pendingResidents) || !is_array($pendingResidents)) {
    $pendingResidents = [];
}
if (!isset($pendingTenants) || !is_array($pendingTenants)) {
    $pendingTenants = [];
}
if (!isset($registrationCodes) || !is_array($registrationCodes)) {
    $registrationCodes = [];
}
if (!isset($pendingPayments) || !is_array($pendingPayments)) {
    $pendingPayments = [];
}
if (!isset($expenses) || !is_array($expenses)) {
    $expenses = [];
}
if (!isset($communityFinancialSummary) || !is_array($communityFinancialSummary)) {
    $communityFinancialSummary = [
        'collections_this_month' => 0,
        'expenses_this_month' => 0,
        'overdue_fee_amount' => 0,
        'overdue_fee_obligations' => 0,
    ];
}
if (!isset($communityExpenseCategories) || !is_array($communityExpenseCategories)) {
    $communityExpenseCategories = [];
}
if (!isset($communityRecentExpenses) || !is_array($communityRecentExpenses)) {
    $communityRecentExpenses = [];
}
if (!isset($unreadCount) || !is_int($unreadCount)) {
    $unreadCount = 0;
}
if (!isset($flashMessage) || !is_array($flashMessage)) {
    $flashMessage = null;
}
if (!isset($approvedResidents) || !is_int($approvedResidents)) {
    $approvedResidents = 0;
}

$initials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = $parts[0] ?? 'R';
    $last = $parts[count($parts) - 1] ?? $first;
    return mb_strtoupper(mb_substr($first, 0, 1) . (count($parts) > 1 ? mb_substr($last, 0, 1) : ''));
};
$relativeTime = static function (string $date): string {
    $seconds = max(0, time() - strtotime($date));
    if ($seconds < 3600) return max(1, (int) floor($seconds / 60)) . 'm ago';
    if ($seconds < 86400) return (int) floor($seconds / 3600) . 'h ago';
    if ($seconds < 604800) return (int) floor($seconds / 86400) . 'd ago';
    return date('M j', strtotime($date));
};
$registrationCodeStatus = static function (array $code): array {
    return match ((int) $code['code_status']) {
        1 => ['Used', 'tag-resolved'],
        2 => ['Revoked', 'tag-progress'],
        3 => ['Expired', 'tag-progress'],
        default => ['Active', 'tag-open'],
    };
};
$chargeStatusesByFeeId = [];
foreach ($fees as $fee) {
    $status = $fee['payment_status'];
    if ($status === 'rejected') {
        $status = $fee['due_date'] < date('Y-m-d') ? 'overdue' : 'due';
    }
    $chargeStatusesByFeeId[(int) $fee['id']] = $status;
}
$transactionStatus = static function (array $transaction) use ($chargeStatusesByFeeId): array {
    return match ($chargeStatusesByFeeId[(int) $transaction['fee_id']] ?? 'due') {
        'paid' => ['Paid', 'status-paid'],
        'pending' => ['Pending review', 'status-pending'],
        'overdue' => ['Overdue', 'status-overdue'],
        default => ['Due', 'status-due'],
    };
};
$categoryNames = ['concern' => 'Concern', 'question' => 'Question', 'suggestion' => 'Suggestion'];
$categoryCounts = ['concern' => 0, 'question' => 0, 'suggestion' => 0, 'announcement' => 0];
foreach ($posts as $post) {
    if ((bool) $post['is_announcement']) {
        $categoryCounts['announcement']++;
    } elseif (isset($categoryCounts[$post['category']])) {
        $categoryCounts[$post['category']]++;
    }
}
$unpaidTotal = 0.0;
$pendingTotal = 0.0;
$billCounts = ['due' => 0, 'overdue' => 0, 'pending' => 0, 'paid' => 0];
foreach ($fees as $fee) {
    $status = $fee['payment_status'];
    if ($status === 'rejected') {
        $status = $fee['due_date'] < date('Y-m-d') ? 'overdue' : 'due';
    }
    if (isset($billCounts[$status])) {
        $billCounts[$status]++;
    }
    if (in_array($status, ['due', 'overdue'], true)) {
        $unpaidTotal += (float) $fee['amount'];
    } elseif ($status === 'pending') {
        $pendingTotal += (float) $fee['amount'];
    }
}
$activePageTitle = [
    'home' => 'Community',
    'bills' => 'Bills & payments',
    'create' => 'Create a post',
    'alerts' => 'Alerts',
    'profile' => 'My profile',
    'admin' => 'HOA management',
][$page];
$adminSectionLinks = [
    'overview' => 'Overview',
    'community-requests' => 'Request tracking',
    'announcements' => 'Announcements',
    'fees-payments' => 'Fees & payments',
    'expenses' => 'Expenses',
    'subdivision-map' => 'Subdivision map',
    'resident-requests' => 'Resident requests',
];

$userFullName = trim((string) ($user['full_name'] ?? ''));
$userFirstName = $userFullName !== '' ? (preg_split('/\s+/', $userFullName)[0] ?? '') : '';
$userName = $userFirstName !== '' ? $userFirstName : 'User';
$accountTypeLabel = $user['role'] === 'admin'
    ? 'Administrator'
    : ucfirst($user['occupancy_type'] ?? 'homeowner');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#13734c">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($activePageTitle) ?> | Greenside Homes</title>
    <link rel="icon" type="image/jpeg" href="Assets/logogreenside.jpg">
    <link rel="stylesheet" href="Assets/style.css">
</head>
<body>
    <aside class="sidebar" aria-label="Main navigation">
        <a class="brand" href="index.php" aria-label="Home">
            <span class="brand-mark" aria-hidden="true"><img src="Assets/logogreenside.jpg" alt=""></span>
            <span><strong>Welcome, <?= e($userName) ?></strong><small>RESIDENT PORTAL</small></span>
        </a>
        <div class="community-label">RESIDENT PORTAL</div>
        <nav class="sidebar-nav">
            <button class="nav-link <?= $page === 'home' ? 'active' : '' ?>" type="button" data-page="home" aria-label="Home">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>Home</span>
            </button>
            <button class="nav-link <?= $page === 'bills' ? 'active' : '' ?>" type="button" data-page="bills" aria-label="Bills">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/></svg><span>Bills</span>
            </button>
            <?php if ($user['role'] === 'admin'): ?>
                <div class="admin-nav-group">
                    <button class="nav-link <?= $page === 'admin' ? 'active' : '' ?>" type="button" data-page="admin" aria-label="HOA management" aria-controls="admin-subnav" aria-expanded="<?= $page === 'admin' ? 'true' : 'false' ?>">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Zm8 4a8 8 0 0 0-.1-1.3l1.5-1.1-1.5-2.6-1.8.7a8 8 0 0 0-2.2-1.3L15.6 4h-3.1l-.3 2.4A8 8 0 0 0 10 7.7l-1.8-.7-1.5 2.6 1.5 1.1a8 8 0 0 0 0 2.6l-1.5 1.1 1.5 2.6 1.8-.7a8 8 0 0 0 2.2 1.3l.3 2.4h3.1l.3-2.4a8 8 0 0 0 2.2-1.3l1.8.7 1.5-2.6-1.5-1.1A8 8 0 0 0 20 12Z"/></svg><span>HOA management</span><span class="admin-nav-chevron" aria-hidden="true">⌄</span>
                    </button>
                    <nav class="admin-subnav <?= $page === 'admin' ? '' : 'hidden' ?>" id="admin-subnav" aria-label="HOA management sections" aria-hidden="<?= $page === 'admin' ? 'false' : 'true' ?>">
                        <?php foreach ($adminSectionLinks as $sectionKey => $sectionLabel): ?>
                            <a class="<?= $page === 'admin' && ($adminSection ?? null) === $sectionKey ? 'active' : '' ?>" href="index.php?page=admin&amp;section=<?= e($sectionKey) ?>" <?= $page === 'admin' && ($adminSection ?? null) === $sectionKey ? 'aria-current="page"' : '' ?>><?= e($sectionLabel) ?></a>
                        <?php endforeach; ?>
                    </nav>
                </div>
            <?php endif; ?>
        </nav>
        <div class="sidebar-bottom">
            <form class="sidebar-logout-form" method="post" action="index.php?action=logout">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button class="sidebar-logout-button" type="submit">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>
                    <span>Log out</span>
                </button>
            </form>
            <button class="resident-mini" type="button" data-page="profile">
                <span class="avatar avatar-small"><?= e($initials($user['full_name'])) ?></span>
                <span class="resident-mini-copy"><strong><?= e($user['full_name']) ?></strong><small><?= e($user['house_no'] ?: ucfirst($user['role'])) ?></small></span>
                <span class="mini-chevron" aria-hidden="true">···</span>
            </button>
        </div>
    </aside>

    <div class="app-shell">
        <header class="topbar">
            <div class="topbar-branding">
                <span class="brand-mark" aria-hidden="true"><img src="Assets/logogreenside.jpg" alt=""></span>
                <strong class="brand-greeting">Welcome, <?= e($userName) ?></strong>
            </div>
            <div class="topbar-actions">
                <span class="community-status"><span class="status-dot"></span> Community active</span>
                <button class="topbar-bell" id="notification-bell-btn" type="button" aria-label="Notifications" aria-expanded="false" aria-controls="notification-backdrop">
                    <svg viewBox="0 0 24 24" aria-hidden="true" class="bell-svg">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
                    </svg>
                    <span class="bell-count <?= $unreadCount === 0 ? 'hidden' : '' ?>" id="topbar-alert-count"><?= $unreadCount ?></span>
                </button>
                <button class="topbar-avatar" type="button" data-page="profile" aria-label="Open your profile"><?= e($initials($user['full_name'])) ?></button>
            </div>
        </header>

        <main class="main-content">
            <?php if ($flashMessage): ?>
                <div class="notice notice-<?= e($flashMessage['type']) ?>" role="status"><?= e($flashMessage['message']) ?></div>
            <?php endif; ?>

            <section class="page-view <?= $page === 'home' ? '' : 'hidden' ?>" id="page-home" aria-labelledby="welcome-title" aria-hidden="<?= $page !== 'home' ? 'true' : 'false' ?>">
            <!-- Community Hero Page -->
                <div class="community-hero" role="img" aria-label="Greenside Homes community">
                    <img src="Assets/greensidehomesgate.jpg" alt="">
                </div>
            <!-- -->
                    
                
                <div class="welcome-row">
                    <div><h1 id="welcome-title">Welcome to the Community Board, <?= e($userName) ?></h1></div>
                </div>
                <div class="community-board-layout">
                    <div class="feed-column">
                        <div class="post-list" id="post-list">
                            <!-- Community comments: prepare each post's comment thread. -->
                            <?php foreach ($posts as $post):
                                $postId = (int) $post['id'];
                                $announcement = (bool) $post['is_announcement'];
                                $canManagePost = $user['role'] === 'admin'
                                    || (int) $post['user_id'] === (int) $user['id'];
                                $isReacted = in_array((int) $post['id'], $reactedPostIds, true);
                                $postComments = $commentsByPost[(int) $post['id']] ?? [];
                                $postCategory = $announcement ? 'announcement' : $post['category'];
                                $statusClass = match ($post['status']) {
                                    'resolved' => 'tag-resolved',
                                    'in_progress' => 'tag-progress',
                                    default => 'tag-open',
                                };
                            ?>
                                <article class="post-card <?= $announcement ? 'pinned-post' : 'hidden' ?>" id="post-<?= (int) $post['id'] ?>"
                                         data-category="<?= e($postCategory) ?>" data-announcement="<?= $announcement ? 'true' : 'false' ?>"
                                         tabindex="0" aria-haspopup="dialog" aria-label="<?= e('Open post details: ' . $post['title']) ?>">
                                    <button class="post-card-close" type="button" data-post-close aria-label="Close post details" hidden>×</button>
                                    <?php if ($announcement): ?>
                                        <div class="pinned-ribbon"><svg viewBox="0 0 24 24" aria-hidden="true" class="pin-icon"><line x1="12" y1="17" x2="12" y2="22"></line><path d="M5 17h14v-1.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V6h.5a1.5 1.5 0 0 0 0-3h-7a1.5 1.5 0 0 0 0 3H9v4.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24V17z"></path></svg> <?= $post['is_pinned'] ? 'PINNED ANNOUNCEMENT' : 'COMMUNITY ANNOUNCEMENT' ?><span class="post-time"><?= e($relativeTime($post['created_at'])) ?></span></div>
                                    <?php endif; ?>
                                    <div class="post-heading">
                                        <span class="avatar <?= $announcement ? 'avatar-admin' : '' ?>"><?= e($initials($post['full_name'])) ?></span>
                                        <div class="post-author"><strong><?= e($post['full_name']) ?></strong><span><?= e($post['house_no'] ?: 'Greenside resident') ?> · <?= e($relativeTime($post['created_at'])) ?></span></div>
                                        <?php if (!$announcement): ?>
                                            <span class="post-tag <?= $statusClass ?>"><?= e(str_replace('_', ' ', ucfirst($post['status']))) ?></span>
                                        <?php endif; ?>

                                        <!-- Post management controls: owner/admin edit and archive forms. -->
                                        <?php if ($canManagePost): ?>
                                            <details class="post-management">
                                                <summary>Manage Post</summary>
                                                <div class="post-management-panel">
                                                    <form method="post" action="index.php?action=edit-post" class="admin-form">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                                                        <label for="edit-title-<?= $postId ?>">Title</label>
                                                        <input id="edit-title-<?= $postId ?>" name="title" type="text" maxlength="200" value="<?= e($post['title']) ?>" required>
                                                        <label for="edit-category-<?= $postId ?>">Category</label>
                                                        <select id="edit-category-<?= $postId ?>" name="category" required>
                                                            <?php foreach ($categoryNames as $category => $categoryName): ?>
                                                                <option value="<?= e($category) ?>" <?= $post['category'] === $category ? 'selected' : '' ?>><?= e($categoryName) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <label for="edit-body-<?= $postId ?>">Message</label>
                                                        <textarea id="edit-body-<?= $postId ?>" name="body" rows="4" maxlength="10000" required><?= e($post['body']) ?></textarea>
                                                        <button class="button button-primary" type="submit">Save changes</button>
                                                    </form>
                                                    <form method="post" action="index.php?action=archive-post" data-archive-post>
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                                                        <button class="button button-logout" type="submit">Archive post</button>
                                                        <p class="archive-note">This hides the post from the feed without deleting it.</p>
                                                    </form>
                                                </div>
                                            </details>
                                        <?php endif; ?>
                                        
                                    </div>
                                    <h3><?= e($post['title']) ?></h3>
                                    <p class="post-copy"><?= nl2br(e($post['body'])) ?></p>
                                    <?php if ($post['post_image']): ?>
                                        <a class="post-image-link" href="<?= e($post['post_image']) ?>" target="_blank" rel="noopener">View attached image</a>
                                    <?php endif; ?>
                                    <?php if ($announcement && $user['role'] === 'resident'
                                        && ($post['announcement_action'] !== 'none'
                                            || $post['announcement_due_date']
                                            || $post['linked_fee_id']
                                            || $post['announcement_audience'] !== 'all')): ?>
                                        <?php
                                            $announcementResponse = $announcementResponses[$postId] ?? null;
                                            $announcementClosed = $post['announcement_due_date']
                                                && $post['announcement_due_date'] < date('Y-m-d');
                                        ?>
                                        <section class="announcement-action-panel" aria-label="Announcement action">
                                            <p class="announcement-audience">
                                                For <?= e(match ($post['announcement_audience']) {
                                                    'homeowners' => 'homeowners',
                                                    'tenants' => 'tenants',
                                                    'block' => 'Block ' . (int) $post['announcement_block'],
                                                    default => 'all residents',
                                                }) ?>
                                            </p>
                                            <?php if ($post['announcement_due_date']): ?>
                                                <p class="announcement-deadline <?= $announcementClosed ? 'announcement-deadline-closed' : '' ?>">
                                                    <?= $post['announcement_action'] === 'none'
                                                        ? ($announcementClosed ? 'Date passed' : 'Date')
                                                        : ($announcementClosed ? 'Deadline passed' : 'Respond by') ?>
                                                    <?= e(date('M j, Y', strtotime($post['announcement_due_date']))) ?>
                                                </p>
                                            <?php endif; ?>
                                            <?php if ($post['announcement_action'] === 'acknowledge'): ?>
                                                <?php if ($announcementClosed): ?>
                                                    <p class="announcement-response-state">Responses are closed.</p>
                                                <?php elseif (($announcementResponse['response'] ?? null) === 'acknowledged'): ?>
                                                    <p class="announcement-response-state">Acknowledged <?= e(date('M j, Y · g:i a', strtotime($announcementResponse['updated_at']))) ?></p>
                                                <?php else: ?>
                                                    <form method="post" action="index.php?action=announcement-response" class="announcement-response-form">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                                                        <input type="hidden" name="response" value="acknowledged">
                                                        <button class="button button-primary" type="submit">Acknowledge this notice</button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php elseif ($post['announcement_action'] === 'rsvp'): ?>
                                                <?php if ($announcementClosed): ?>
                                                    <p class="announcement-response-state">RSVPs are closed.</p>
                                                <?php else: ?>
                                                    <p class="announcement-response-state">
                                                        <?= ($announcementResponse['response'] ?? null) === 'attending'
                                                            ? 'You are attending.'
                                                            : ((($announcementResponse['response'] ?? null) === 'not_attending')
                                                                ? 'You are not attending.'
                                                                : 'Please RSVP.') ?>
                                                    </p>
                                                    <form method="post" action="index.php?action=announcement-response" class="announcement-response-form">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                                                        <button class="button button-primary" name="response" value="attending" type="submit" aria-pressed="<?= ($announcementResponse['response'] ?? null) === 'attending' ? 'true' : 'false' ?>">Going</button>
                                                        <button class="button button-outline" name="response" value="not_attending" type="submit" aria-pressed="<?= ($announcementResponse['response'] ?? null) === 'not_attending' ? 'true' : 'false' ?>">Can't attend</button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <?php if ($post['linked_fee_id'] && $post['linked_fee_title']): ?>
                                                <a class="button button-outline announcement-fee-link" href="index.php?page=bills&amp;fee=<?= (int) $post['linked_fee_id'] ?>">
                                                    View linked fee · <?= e($post['linked_fee_title']) ?> · ₱<?= number_format((float) $post['linked_fee_amount'], 2) ?>
                                                </a>
                                            <?php endif; ?>
                                        </section>
                                    <?php endif; ?>
                                    <?php if (!$announcement): ?>
                                        <?php if (!empty($post['assigned_admin_name']) || !empty($post['due_date'])): ?>
                                            <div class="request-meta">
                                                <?php if (!empty($post['assigned_admin_name'])): ?><span>Assigned to <?= e($post['assigned_admin_name']) ?></span><?php endif; ?>
                                                <?php if (!empty($post['due_date'])): ?><span>Target date <?= e(date('M j, Y', strtotime($post['due_date']))) ?></span><?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        <section class="request-activity" aria-label="Request-to-resolution activity">
                                            <h4>Request tracking</h4>
                                            <div class="request-activity-item"><strong>Request submitted</strong><small><?= e(date('M j, Y · g:i a', strtotime($post['created_at']))) ?></small></div>
                                            <?php foreach (($postActivityByPost[$postId] ?? []) as $activity): ?>
                                                <?php
                                                    $activityMessage = $activity['message'];
                                                    if ($activity['activity_type'] === 'status') {
                                                        $oldStatus = ucfirst(str_replace('_', ' ', (string) $activity['old_value']));
                                                        $newStatus = ucfirst(str_replace('_', ' ', (string) $activity['new_value']));
                                                        $activityMessage = 'Status changed from ' . $oldStatus . ' to ' . $newStatus . '.';
                                                    }
                                                ?>
                                                <div class="request-activity-item">
                                                    <strong><?= e($activityMessage) ?></strong>
                                                    <small><?= e($activity['full_name']) ?> · <?= e(date('M j, Y · g:i a', strtotime($activity['created_at']))) ?></small>
                                                </div>
                                            <?php endforeach; ?>
                                        </section>
                                    <?php endif; ?>
                                    <div class="post-footer">
                                        <?php
                                            $postReaction = ($userReactions ?? [])[$postId] ?? ($isReacted ? 'upvote' : null);
                                            $isUpvoted = $postReaction === 'upvote';
                                            $isDownvoted = $postReaction === 'downvote';
                                            $upvotes = (int) ($post['upvote_count'] ?? $post['reaction_count']);
                                            $downvotes = (int) ($post['downvote_count'] ?? 0);
                                        ?>
                                        <div class="post-actions">
                                            <button class="post-action like-button <?= $isUpvoted ? 'liked' : '' ?>" type="button" data-reaction="upvote" data-post-id="<?= $postId ?>" aria-pressed="<?= $isUpvoted ? 'true' : 'false' ?>" aria-label="Upvote">
                                                <span aria-hidden="true">↑</span> <span class="like-count"><?= $upvotes ?></span>
                                            </button>
                                            <button class="post-action" type="button" data-comment aria-expanded="false" aria-controls="comments-<?= $postId ?>">
                                                <span aria-hidden="true">▢</span> <span class="comment-count"><?= (int) ($post['comment_count'] ?? 0) ?></span>
                                            </button>
                                            <button class="post-action dislike-button <?= $isDownvoted ? 'disliked' : '' ?>" type="button" data-reaction="downvote" data-post-id="<?= $postId ?>" aria-pressed="<?= $isDownvoted ? 'true' : 'false' ?>" aria-label="Downvote">
                                                <span aria-hidden="true">↓</span> <span class="dislike-count"><?= $downvotes ?></span>
                                            </button>
                                        </div>
                                    </div>
                                    <!-- Community Comments: display existing replies and the reply form. -->
                                    <div class="comment-thread hidden" id="comments-<?= $postId ?>">
                                        <?php foreach ($postComments as $comment): ?>
                                            <div class="comment-item"><span class="avatar comment-avatar"><?= e($initials($comment['full_name'])) ?></span>
                                                <p><strong><?= e($comment['full_name']) ?></strong><span><?= nl2br(e($comment['body'])) ?></span><small><?= e($relativeTime($comment['created_at'])) ?></small></p>
                                            </div>
                                        <?php endforeach; ?>
                                        <form class="inline-comment-form" data-comment-form data-post-id="<?= $postId ?>">
                                            <label class="sr-only" for="reply-<?= $postId ?>">Write a reply</label>
                                            <input id="reply-<?= $postId ?>" name="body" type="text" maxlength="2000" placeholder="Write a reply..." required>
                                            <button type="submit">Reply</button>
                                        </form>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <p class="empty-state <?= $posts === [] ? '' : 'hidden' ?>" id="empty-feed">No posts yet. Start a conversation with your neighbors.</p>
                        <p class="empty-state <?= $posts !== [] && $categoryCounts['announcement'] === 0 ? '' : 'hidden' ?>" id="filtered-empty-feed">No posts in this category yet.</p>
                    </div>
                    <aside class="community-sidebar" aria-label="Community board tools">
                        <button class="button button-primary community-create-post" type="button" data-page="create">Create post</button>
                        <?php if ($user['role'] === 'admin'): ?>
                            <a class="button button-outline community-create-post" href="index.php?page=admin&amp;section=community-requests">Request tracking</a>
                        <?php endif; ?>
                        <section class="community-filter-card" aria-labelledby="community-filter-title">
                            <h3 id="community-filter-title">Filter</h3>
                            <div class="feed-filter-options" role="group" aria-label="Filter community posts">
                                <button class="feed-filter-option" type="button" data-feed-filter="all" data-feed-label="All posts" aria-pressed="false">All posts <span><?= count($posts) ?></span></button>
                                <button class="feed-filter-option selected" type="button" data-feed-filter="announcement" data-feed-label="Announcements" aria-pressed="true">Announcements <span><?= $categoryCounts['announcement'] ?></span></button>
                                <button class="feed-filter-option" type="button" data-feed-filter="concern" data-feed-label="Concerns" aria-pressed="false">Concerns <span><?= $categoryCounts['concern'] ?></span></button>
                                <button class="feed-filter-option" type="button" data-feed-filter="question" data-feed-label="Questions" aria-pressed="false">Questions <span><?= $categoryCounts['question'] ?></span></button>
                                <button class="feed-filter-option" type="button" data-feed-filter="suggestion" data-feed-label="Suggestions" aria-pressed="false">Suggestions <span><?= $categoryCounts['suggestion'] ?></span></button>
                            </div>
                        </section>
                    </aside>
                </div>
                <dialog class="post-detail-dialog" id="post-detail-dialog" aria-label="Community post details">
                    <div id="post-detail-content"></div>
                </dialog>
                <dialog class="post-management-dialog" id="post-management-dialog" aria-labelledby="post-management-title">
                    <section class="post-management-dialog-panel">
                        <div class="post-management-dialog-heading">
                            <div><p class="eyebrow">POST MANAGEMENT</p><h2 id="post-management-title">Manage post</h2><p id="post-management-post-title"></p></div>
                            <button class="post-management-dialog-close" type="button" data-manage-post-close aria-label="Close post management">×</button>
                        </div>
                        <div id="post-management-dialog-content"></div>
                    </section>
                </dialog>
            </section>

            <section class="page-view <?= $page === 'bills' ? '' : 'hidden' ?>" id="page-bills" aria-labelledby="bills-title" aria-hidden="<?= $page !== 'bills' ? 'true' : 'false' ?>">
                <div class="page-heading"><div><h1 id="bills-title">Bills &amp; payments</h1></div><button class="button button-outline" id="history-toggle" type="button" aria-expanded="false" aria-controls="payment-history">Transaction history <span aria-hidden="true">→</span></button></div>
                <div class="billing-summary"><div><span class="summary-label">OUTSTANDING BALANCE</span><strong>₱<?= number_format($unpaidTotal, 2) ?></strong><p>₱<?= number_format($pendingTotal, 2) ?> pending review</p></div><span class="summary-icon" aria-hidden="true">₱</span></div>
                <?php if ($user['role'] === 'resident'): ?>
                    <section class="community-finance-card" aria-labelledby="community-finance-title">
                        <div class="community-finance-heading">
                            <div><h2 id="community-finance-title">Community financial snapshot</h2><p>Month to date · community totals only; individual resident balances are not shown.</p></div>
                            <span><?= e(date('F Y')) ?></span>
                        </div>
                        <div class="community-finance-stats">
                            <article><span>Verified collections</span><strong>₱<?= number_format((float) $communityFinancialSummary['collections_this_month'], 2) ?></strong></article>
                            <article><span>Expenses recorded</span><strong>₱<?= number_format((float) $communityFinancialSummary['expenses_this_month'], 2) ?></strong></article>
                            <article><span>Net collections</span><strong>₱<?= number_format((float) $communityFinancialSummary['collections_this_month'] - (float) $communityFinancialSummary['expenses_this_month'], 2) ?></strong></article>
                            <article><span>Aggregate overdue dues</span><strong>₱<?= number_format((float) $communityFinancialSummary['overdue_fee_amount'], 2) ?></strong><small><?= (int) $communityFinancialSummary['overdue_fee_obligations'] ?> overdue fee items across approved accounts</small></article>
                        </div>
                        <div class="community-finance-breakdown">
                            <h3>Expenses by category</h3>
                            <?php if ($communityExpenseCategories === []): ?>
                                <p class="muted-copy">No expenses recorded this month.</p>
                            <?php endif; ?>
                            <?php foreach ($communityExpenseCategories as $expenseCategory): ?>
                                <div class="admin-report-row"><span><?= e($expenseCategory['category']) ?> · <?= (int) $expenseCategory['expense_count'] ?> items</span><strong>₱<?= number_format((float) $expenseCategory['total_amount'], 2) ?></strong></div>
                            <?php endforeach; ?>
                        </div>
                        <div class="community-finance-expenses">
                            <h3>Recent community expenses</h3>
                            <p class="muted-copy">Descriptions and recorder details remain admin-only. Receipt links appear only when an administrator explicitly shares that receipt.</p>
                            <?php if ($communityRecentExpenses === []): ?>
                                <p class="muted-copy">No expenses have been recorded.</p>
                            <?php endif; ?>
                            <?php foreach ($communityRecentExpenses as $communityExpense): ?>
                                <div class="community-expense-row">
                                    <span><strong><?= e($communityExpense['category']) ?></strong><small><?= e(date('M j, Y', strtotime($communityExpense['expense_date']))) ?></small></span>
                                    <div><strong>₱<?= number_format((float) $communityExpense['amount'], 2) ?></strong><?php if ($communityExpense['shared_receipt']): ?><a href="index.php?action=expense-receipt&amp;id=<?= (int) $communityExpense['id'] ?>" target="_blank" rel="noopener">View shared receipt</a><?php endif; ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
                <div class="billing-layout">
                    <div class="billing-main">
                        <div class="billing-filters" role="group" aria-label="Filter bills">
                            <?php foreach (['due' => 'Due', 'overdue' => 'Overdue', 'pending' => 'Pending', 'paid' => 'Paid'] as $status => $label): ?>
                                <button class="billing-filter <?= $status === 'due' ? 'selected' : '' ?>" type="button" data-bill-filter="<?= e($status) ?>" aria-pressed="<?= $status === 'due' ? 'true' : 'false' ?>"><?= e($label) ?> <span><?= $billCounts[$status] ?></span></button>
                            <?php endforeach; ?>
                        </div>
                        <div class="bill-list" id="bill-list">
                            <?php foreach ($fees as $fee):
                                $status = $fee['payment_status'];
                                if ($status === 'rejected') $status = $fee['due_date'] < date('Y-m-d') ? 'overdue' : 'due';
                                $billStatusClass = match ($status) {
                                    'overdue' => 'status-overdue',
                                    'pending' => 'status-pending',
                                    'paid' => 'status-paid',
                                    default => 'status-due',
                                };
                            ?>
                                <article class="bill-card <?= $status === 'due' ? '' : 'hidden' ?>" id="bill-<?= (int) $fee['id'] ?>" data-status="<?= e($status) ?>">
                                    <span class="bill-icon <?= $status === 'overdue' ? 'bill-icon-warn' : ($status === 'pending' ? 'bill-icon-pending' : ($status === 'paid' ? 'bill-icon-paid' : '')) ?>" aria-hidden="true"><?= $status === 'paid' ? '✓' : '▤' ?></span>
                                    <div class="bill-description"><div class="bill-title-row"><h2><?= e($fee['title']) ?></h2><span class="bill-status <?= $billStatusClass ?>"><?= e(ucfirst($status === 'pending' ? 'Pending review' : $status)) ?></span></div>
                                        <p><?= $status === 'pending' ? 'Submitted ' . e(date('M j, Y', strtotime($fee['payment_created_at']))) : 'Due ' . e(date('M j, Y', strtotime($fee['due_date']))) ?> · <?= e($fee['type'] === 'monthly' ? 'Monthly dues' : 'Special fee') ?></p>
                                        <?php if ($fee['remarks']): ?><p><?= e($fee['remarks']) ?></p><?php endif; ?>
                                    </div>
                                    <strong class="bill-amount">₱<?= number_format((float) $fee['amount'], 2) ?></strong>
                                    <?php if (in_array($status, ['due', 'overdue'], true)): ?>
                                        <button class="button button-primary bill-pay" type="button" data-fee-id="<?= (int) $fee['id'] ?>" data-fee-title="<?= e($fee['title']) ?>" data-fee-amount="<?= number_format((float) $fee['amount'], 2) ?>">Pay now</button>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <p class="empty-state <?= $fees === [] ? '' : 'hidden' ?>" id="empty-bills">No fees have been posted yet.</p>
                        <?php if ($fees !== []): ?><p class="empty-state hidden" id="filtered-empty-bills">No bills in this category.</p><?php endif; ?>
                        <section class="payment-history hidden" id="payment-history" aria-labelledby="transaction-history-title">
                            <h2 id="transaction-history-title">Charge-to-receipt history</h2>
                            <p class="transaction-history-intro">Each fee is shown with its due date, payment attempts, review decision, and uploaded receipt or proof.</p>
                            <?php if ($transactionHistory === []): ?><p class="empty-state">No fees have been issued yet.</p><?php endif; ?>
                            <?php foreach ($transactionHistory as $transaction): ?>
                                <?php [$chargeStatus, $chargeStatusClass] = $transactionStatus($transaction); ?>
                                <article class="transaction-card">
                                    <div class="transaction-card-heading">
                                        <div>
                                            <span class="eyebrow">CHARGE</span>
                                            <h3><?= e($transaction['title']) ?></h3>
                                            <?php if ($transaction['description']): ?><p class="transaction-card-description"><?= nl2br(e($transaction['description'])) ?></p><?php endif; ?>
                                            <p>Issued <?= e(date('M j, Y', strtotime($transaction['charged_at']))) ?> by <?= e($transaction['fee_creator_name']) ?> · Due <?= e(date('M j, Y', strtotime($transaction['due_date']))) ?> · <?= e($transaction['type'] === 'monthly' ? 'Monthly dues' : 'Special fee') ?></p>
                                        </div>
                                        <div class="transaction-card-balance">
                                            <strong>₱<?= number_format((float) $transaction['fee_amount'], 2) ?></strong>
                                            <span class="bill-status <?= e($chargeStatusClass) ?>"><?= e($chargeStatus) ?></span>
                                        </div>
                                    </div>
                                    <ol class="transaction-timeline">
                                        <li class="transaction-event">
                                            <span class="transaction-event-marker" aria-hidden="true"></span>
                                            <div><strong>Fee issued</strong><small><?= e(date('M j, Y · g:i a', strtotime($transaction['charged_at']))) ?></small></div>
                                        </li>
                                        <?php if ($transaction['payments'] === []): ?>
                                            <li class="transaction-event transaction-event-muted">
                                                <span class="transaction-event-marker" aria-hidden="true"></span>
                                                <div><strong>No payment submitted</strong><small>Outstanding amount: ₱<?= number_format((float) $transaction['fee_amount'], 2) ?></small></div>
                                            </li>
                                        <?php endif; ?>
                                        <?php foreach ($transaction['payments'] as $payment): ?>
                                            <li class="transaction-event">
                                                <span class="transaction-event-marker" aria-hidden="true"></span>
                                                <div>
                                                    <strong>Payment submitted<?= $payment['provider'] === 'demo' ? ' · Demo only' : '' ?></strong>
                                                    <small><?= e(date('M j, Y · g:i a', strtotime($payment['submitted_at']))) ?> · ₱<?= number_format((float) $payment['amount'], 2) ?> · <?= e(ucfirst(str_replace('-', ' ', $payment['method']))) ?><?= $payment['reference_no'] ? ' · Ref ' . e($payment['reference_no']) : '' ?></small>
                                                    <?php if ($payment['provider'] === 'demo'): ?><p class="transaction-event-note">No money was charged.</p><?php endif; ?>
                                                    <?php if ($payment['proof_image']): ?><a href="index.php?action=receipt&amp;id=<?= (int) $payment['id'] ?>" target="_blank" rel="noopener">View uploaded receipt / proof</a><?php endif; ?>
                                                    <?php if ($payment['status'] === 'pending'): ?><small class="transaction-review-pending">Awaiting administrator review</small><?php endif; ?>
                                                </div>
                                            </li>
                                            <?php if ($payment['verified_at']): ?>
                                                <li class="transaction-event <?= $payment['status'] === 'verified' ? 'transaction-event-success' : 'transaction-event-rejected' ?>">
                                                    <span class="transaction-event-marker" aria-hidden="true"></span>
                                                    <div>
                                                        <strong>Payment <?= e(ucfirst($payment['status'])) ?></strong>
                                                        <small><?= e(date('M j, Y · g:i a', strtotime($payment['verified_at']))) ?> · Reviewed by <?= e($payment['reviewer_name'] ?: 'HOA administrator') ?></small>
                                                        <?php if ($payment['remarks']): ?><p class="transaction-event-note"><?= e($payment['remarks']) ?></p><?php endif; ?>
                                                    </div>
                                                </li>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </ol>
                                </article>
                            <?php endforeach; ?>
                        </section>
                    </div>
                </div>
            </section>

            <section class="page-view <?= $page === 'create' ? '' : 'hidden' ?>" id="page-create" aria-labelledby="create-title" aria-hidden="<?= $page !== 'create' ? 'true' : 'false' ?>">
                <div class="page-heading"><div><h1 id="create-title">Create a post</h1></div></div>
                <div class="compose-layout">
                    <form class="compose-card" method="post" action="index.php?action=create-post">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div class="compose-author"><span class="avatar avatar-small"><?= e($initials($user['full_name'])) ?></span><span><strong><?= e($user['full_name']) ?></strong><small>Posting to Greenside Homes</small></span></div>
                        <label for="post-title">Post title</label><input id="post-title" name="title" type="text" maxlength="200" required>
                        <label for="post-category">Post category</label><select id="post-category" name="category"><option value="concern">Raise a concern</option><option value="question">Ask a question</option><option value="suggestion">Share a suggestion</option></select>
                        <label for="post-message">Your message</label><textarea id="post-message" name="body" rows="5" maxlength="10000" required></textarea>
                        <div class="compose-footer"><span>Please keep posts respectful and community-friendly.</span><button class="button button-primary" type="submit">Publish post</button></div>
                    </form>
                    
                </div>
            </section>

            <section class="page-view <?= $page === 'alerts' ? '' : 'hidden' ?>" id="page-alerts" aria-labelledby="alerts-title" aria-hidden="<?= $page !== 'alerts' ? 'true' : 'false' ?>">
                <div class="page-heading"><div><h1 id="alerts-title">Alerts</h1></div>
                    <?php if ($unreadCount > 0): ?><button class="button button-outline" type="button" data-mark-all-read>Mark all as read</button><?php endif; ?>
                </div>
                <div class="alerts-card">
                    <?php if ($notifications === []): ?><p class="empty-state">You’re all caught up. New community updates will appear here.</p><?php endif; ?>
                    <?php foreach ($notifications as $notification): ?>
                        <article class="alert-item <?= !(bool) $notification['is_read'] ? 'unread' : '' ?>" data-notification-id="<?= (int) $notification['id'] ?>">
                            <span class="alert-icon <?= $notification['type'] === 'payment' ? 'alert-icon-amber' : 'alert-icon-green' ?>" aria-hidden="true"><?= $notification['type'] === 'payment' ? '₱' : ($notification['type'] === 'reply' ? '↩' : 'i') ?></span>
                            <div><h3><?= e(ucfirst($notification['type'])) ?></h3><p><?= e($notification['message']) ?></p><small><?= e(date('M j, Y · g:i a', strtotime($notification['created_at']))) ?></small></div>
                            <?php if (!(bool) $notification['is_read']): ?><span class="unread-dot" aria-label="Unread"></span><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="page-view <?= $page === 'profile' ? '' : 'hidden' ?>" id="page-profile" aria-labelledby="profile-title" aria-hidden="<?= $page !== 'profile' ? 'true' : 'false' ?>">
                <div class="page-heading"><div><h1 id="profile-title">My profile</h1></div></div>
                <div class="profile-layout">
                    <section class="profile-card"><div class="profile-cover"></div>
                        <div class="profile-details"><span class="avatar avatar-profile"><?= e($initials($user['full_name'])) ?></span>
                            <div><h2><?= e($user['full_name']) ?></h2><p><?= e($user['house_no'] ?: 'House details not provided') ?></p><span class="verified-label"><span class="status-dot"></span> Approved <?= e($accountTypeLabel) ?></span></div>
                            <form class="profile-logout-form" method="post" action="index.php?action=logout"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button class="button button-logout" type="submit">Log out</button></form>
                        </div>
                    </section>
                    <section class="aside-card account-menu"><h2>Account details</h2>
                        <div class="account-info-row"><strong>Email</strong><span><?= e($user['email']) ?></span></div>
                        <div class="account-info-row"><strong>House (Block & Lot)</strong><span><?= e($user['house_no'] ?: 'Not provided') ?></span></div>
                        <div class="account-info-row"><strong>Account type</strong><span><?= e($accountTypeLabel) ?></span></div>
                        <?php if ($user['role'] === 'resident' && $user['occupancy_type'] === 'homeowner'): ?>
                            <section class="tenant-approvals-section" aria-labelledby="registration-codes-title">
                                <div class="tenant-approvals-heading"><h3 id="registration-codes-title">Lot registration codes</h3></div>
                                <p class="muted-copy">Create a one-time code for a registrant at your lot. Share it directly; it expires in 24 hours. Their account will still need the existing HOA approval.</p>
                                <?php if (!empty($user['subdivision_lot_id'])): ?>
                                    <form method="post" action="index.php?action=create-registration-code">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <button class="button button-primary" type="submit">Generate code for <?= e($user['subdivision_lot_id']) ?></button>
                                    </form>
                                <?php else: ?>
                                    <p class="muted-copy">Your account is not linked to a subdivision lot. Contact an administrator before issuing a code.</p>
                                <?php endif; ?>
                                <?php if ($registrationCodes === []): ?>
                                    <p class="muted-copy">No codes have been issued for this lot.</p>
                                <?php else: ?>
                                    <?php foreach ($registrationCodes as $code): ?>
                                        <?php [$codeStatus, $codeStatusClass] = $registrationCodeStatus($code); ?>
                                        <div class="admin-row">
                                            <div><strong>Registration code</strong><small>Issued by <?= e($code['issuer_name']) ?> · <?= e(date('M j, Y g:i a', strtotime($code['created_at']))) ?> · Expires <?= e(date('M j, Y g:i a', strtotime($code['expires_at']))) ?></small></div>
                                            <span class="post-tag <?= e($codeStatusClass) ?>"><?= e($codeStatus) ?></span>
                                            <?php if ($codeStatus === 'Active'): ?>
                                                <form method="post" action="index.php?action=revoke-registration-code">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="code_id" value="<?= (int) $code['id'] ?>">
                                                    <button class="button button-logout" type="submit">Revoke</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </section>
                            <section class="tenant-approvals-section" aria-labelledby="tenant-approvals-title">
                                <div class="tenant-approvals-heading"><h3 id="tenant-approvals-title">Tenant Approvals</h3><span><?= count($pendingTenants) ?></span></div>
                                <?php if ($pendingTenants === []): ?><p class="muted-copy">No pending tenant requests for your home.</p><?php endif; ?>
                                <?php foreach ($pendingTenants as $tenant): ?>
                                    <div class="admin-row">
                                        <div><strong><?= e($tenant['full_name']) ?></strong><small><?= e($tenant['email']) ?> · <?= e($tenant['house_no']) ?> · Requested <?= e(date('M j, Y', strtotime($tenant['created_at']))) ?></small></div>
                                        <form method="post" action="index.php?action=review-tenant"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tenant_id" value="<?= (int) $tenant['id'] ?>"><input type="hidden" name="status" value="approved"><button class="button button-primary" type="submit">Approve</button></form>
                                        <form method="post" action="index.php?action=review-tenant"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="tenant_id" value="<?= (int) $tenant['id'] ?>"><input type="hidden" name="status" value="rejected"><button class="button button-logout" type="submit">Reject</button></form>
                                    </div>
                                <?php endforeach; ?>
                            </section>
                        <?php endif; ?>
                        <?php if ($user['role'] === 'admin'): ?>
                            <button class="profile-admin-link" type="button" data-page="admin">
                                <span class="menu-icon" aria-hidden="true">⚙</span>
                                <span class="profile-admin-copy"><strong>HOA management</strong></span>
                                <span class="menu-arrow" aria-hidden="true">›</span>
                            </button>
                        <?php endif; ?>
                    </section>
                </div>
            </section>

            <?php if ($user['role'] === 'admin'): ?>
                <?php require __DIR__ . '/admin.php'; ?>
            <?php endif; ?>
        </main>
    </div>

    <nav class="mobile-nav" aria-label="Main navigation">
        <button class="mobile-nav-link <?= $page === 'home' ? 'active' : '' ?>" type="button" data-page="home" aria-label="Home"><span aria-hidden="true">⌂</span><small>Home</small></button>
        <button class="mobile-nav-link <?= $page === 'bills' ? 'active' : '' ?>" type="button" data-page="bills" aria-label="Bills"><span aria-hidden="true">▤</span><small>Bills</small></button>
        <?php if ($user['role'] === 'admin'): ?>
            <button class="mobile-nav-link <?= $page === 'admin' ? 'active' : '' ?>" type="button" data-page="admin" aria-label="HOA management"><span aria-hidden="true">⚙</span><small>Admin</small></button>
        <?php endif; ?>
    </nav>

    <div class="notification-backdrop hidden" id="notification-backdrop" aria-hidden="true">
        <div class="notification-popup" id="notification-popup" role="dialog" aria-modal="true" aria-labelledby="notification-popup-title">
            <div class="notification-popup-header">
                <div class="notification-popup-title-wrap">
                    <svg viewBox="0 0 24 24" aria-hidden="true" class="popup-bell-icon">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
                    </svg>
                    <h2 id="notification-popup-title">Notifications</h2>
                    <span class="popup-unread-badge <?= $unreadCount === 0 ? 'hidden' : '' ?>" id="popup-alert-count"><?= $unreadCount ?> new</span>
                </div>
                <div class="notification-popup-actions">
                    <?php if ($unreadCount > 0): ?>
                        <button class="button button-outline popup-mark-read" type="button" data-mark-all-read>Mark all read</button>
                    <?php endif; ?>
                    <button class="popup-close" id="notification-close-btn" type="button" aria-label="Close notifications">×</button>
                </div>
            </div>
            <div class="notification-popup-content">
                <?php if ($notifications === []): ?>
                    <p class="empty-state">You’re all caught up. No notifications yet.</p>
                <?php else: ?>
                    <div class="popup-alerts-list">
                        <?php foreach ($notifications as $notification): ?>
                            <article class="alert-item <?= !(bool) $notification['is_read'] ? 'unread' : '' ?>" data-notification-id="<?= (int) $notification['id'] ?>">
                                <span class="alert-icon <?= $notification['type'] === 'payment' ? 'alert-icon-amber' : 'alert-icon-green' ?>" aria-hidden="true"><?= $notification['type'] === 'payment' ? '₱' : ($notification['type'] === 'reply' ? '↩' : 'i') ?></span>
                                <div>
                                    <h3><?= e(ucfirst($notification['type'])) ?></h3>
                                    <p><?= e($notification['message']) ?></p>
                                    <small><?= e(date('M j, Y · g:i a', strtotime($notification['created_at']))) ?></small>
                                </div>
                                <?php if (!(bool) $notification['is_read']): ?>
                                    <span class="unread-dot" aria-label="Unread"></span>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <dialog class="payment-dialog" id="payment-dialog" aria-labelledby="payment-dialog-title">
        <div class="payment-dialog-header"><div><p class="eyebrow">BILL PAYMENT</p><h2 id="payment-dialog-title">Choose a payment option</h2><p id="selected-bill-label"></p></div>
            <button class="icon-close" type="button" data-close-payment aria-label="Close payment options">×</button></div>
        <form method="post" action="index.php?action=submit-payment" id="proof-form" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input id="proof-fee-id" type="hidden" name="fee_id">
            <button class="button button-primary payment-next-button" id="demo-checkout-button" type="button">Submit demo payment</button>
            <hr>
            <div class="payment-demo-note"><strong>Already paid outside the portal?</strong><span>Submit your reference number and proof for admin review using the payment channel provided by your HOA.</span></div>
            <label for="payment-method">Payment method</label><select id="payment-method" name="method" required><option value="">Choose a method</option><option value="cash">Cash</option><option value="bank">Bank transfer</option><option value="e-wallet">E-wallet</option></select>
            <label for="reference-number">Payment reference number</label><input id="reference-number" name="reference_no" type="text" maxlength="150" placeholder="Enter your GCash or bank reference">
            <label for="receipt-file">Receipt or payment screenshot</label><input id="receipt-file" name="proof_image" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required>
            <p class="payment-step-intro">JPG, PNG, WebP, or PDF · Up to 5 MB. Files are stored privately.</p>
            <button class="button button-primary payment-next-button" type="submit">Submit for review</button>
        </form>
    </dialog>
    <div class="toast" id="toast" role="status" aria-live="polite"></div>
    <script src="Assets/script.js?v=<?= (int) filemtime(__DIR__ . '/../Assets/script.js') ?>" defer></script>
</body>
</html>
