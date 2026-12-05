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
if (!isset($paymentHistory) || !is_array($paymentHistory)) {
    $paymentHistory = [];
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
if (!isset($pendingResidents) || !is_array($pendingResidents)) {
    $pendingResidents = [];
}
if (!isset($pendingPayments) || !is_array($pendingPayments)) {
    $pendingPayments = [];
}
if (!isset($expenses) || !is_array($expenses)) {
    $expenses = [];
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

$userFullName = trim((string) ($user['full_name'] ?? ''));
$userFirstName = $userFullName !== '' ? (preg_split('/\s+/', $userFullName)[0] ?? '') : '';
$userName = $userFirstName !== '' ? $userFirstName : 'User';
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
            <button class="nav-link <?= $page === 'create' ? 'active' : '' ?>" type="button" data-page="create" aria-label="Create a post">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span>Create post</span>
            </button>
            <button class="nav-link <?= $page === 'bills' ? 'active' : '' ?>" type="button" data-page="bills" aria-label="Bills">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/></svg><span>Bills</span>
            </button>
        </nav>
        <div class="sidebar-bottom">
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
                    <div><h1 id="welcome-title">Welcome, <?= e($userName) ?></h1></div>
                    <button class="button button-primary desktop-create" type="button" data-page="create"><span class="button-plus" aria-hidden="true">＋</span> Create a post</button>
                </div>
                <div class="dashboard-grid">
                    <div class="feed-column">
                        <div class="section-heading">
                            <div><h2>Community board</h2></div>
                            <details class="feed-filter-menu">
                                <summary aria-label="Filter community posts. Current filter: Announcements." title="Filter announcements">...</summary>
                                <div class="feed-filter-options" role="group" aria-label="Filter community posts">
                                    <button class="feed-filter-option" type="button" data-feed-filter="all" data-feed-label="All posts" aria-pressed="false">All posts <span><?= count($posts) ?></span></button>
                                    <button class="feed-filter-option selected" type="button" data-feed-filter="announcement" data-feed-label="Announcements" aria-pressed="true">Announcements <span><?= $categoryCounts['announcement'] ?></span></button>
                                    <button class="feed-filter-option" type="button" data-feed-filter="concern" data-feed-label="Concerns" aria-pressed="false">Concerns <span><?= $categoryCounts['concern'] ?></span></button>
                                    <button class="feed-filter-option" type="button" data-feed-filter="question" data-feed-label="Questions" aria-pressed="false">Questions <span><?= $categoryCounts['question'] ?></span></button>
                                    <button class="feed-filter-option" type="button" data-feed-filter="suggestion" data-feed-label="Suggestions" aria-pressed="false">Suggestions <span><?= $categoryCounts['suggestion'] ?></span></button>
                                </div>
                            </details>
                        </div>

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
                                         data-category="<?= e($postCategory) ?>" data-announcement="<?= $announcement ? 'true' : 'false' ?>">
                                    <?php if ($announcement): ?>
                                        <div class="pinned-ribbon"><svg viewBox="0 0 24 24" aria-hidden="true" class="pin-icon"><line x1="12" y1="17" x2="12" y2="22"></line><path d="M5 17h14v-1.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V6h.5a1.5 1.5 0 0 0 0-3h-7a1.5 1.5 0 0 0 0 3H9v4.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24V17z"></path></svg> <?= $post['is_pinned'] ? 'PINNED ANNOUNCEMENT' : 'COMMUNITY ANNOUNCEMENT' ?><span class="post-time"><?= e($relativeTime($post['created_at'])) ?></span></div>
                                    <?php endif; ?>
                                    <div class="post-heading">
                                        <span class="avatar <?= $announcement ? 'avatar-admin' : '' ?>"><?= e($initials($post['full_name'])) ?></span>
                                        <div class="post-author"><strong><?= e($post['full_name']) ?></strong><span><?= e($post['house_no'] ?: 'Greenside resident') ?> · <?= e($relativeTime($post['created_at'])) ?></span></div>
                                        <?php if (!$announcement && $post['status'] !== 'open'): ?>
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
                </div>
            </section>

            <section class="page-view <?= $page === 'bills' ? '' : 'hidden' ?>" id="page-bills" aria-labelledby="bills-title" aria-hidden="<?= $page !== 'bills' ? 'true' : 'false' ?>">
                <div class="page-heading"><div><h1 id="bills-title">Bills &amp; payments</h1></div><button class="button button-outline" id="history-toggle" type="button">Payment history <span aria-hidden="true">→</span></button></div>
                <div class="billing-summary"><div><span class="summary-label">OUTSTANDING BALANCE</span><strong>₱<?= number_format($unpaidTotal, 2) ?></strong><p>₱<?= number_format($pendingTotal, 2) ?> pending review</p></div><span class="summary-icon" aria-hidden="true">₱</span></div>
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
                                <article class="bill-card <?= $status === 'due' ? '' : 'hidden' ?>" data-status="<?= e($status) ?>">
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
                        <section class="payment-history hidden" id="payment-history"><h2>Payment history</h2>
                            <?php if ($paymentHistory === []): ?><p class="empty-state">No payments submitted yet.</p><?php endif; ?>
                            <?php foreach ($paymentHistory as $payment): ?>
                                <div class="history-row"><span><strong><?= e($payment['title']) ?></strong><small><?= e(date('M j, Y', strtotime($payment['created_at']))) ?> · <?= e($payment['method']) ?><?= $payment['reference_no'] ? ' · ' . e($payment['reference_no']) : '' ?></small></span>
                                    <strong>₱<?= number_format((float) $payment['amount'], 2) ?></strong><span class="bill-status <?= $payment['status'] === 'verified' ? 'status-paid' : ($payment['status'] === 'rejected' ? 'status-overdue' : 'status-pending') ?>"><?= e(ucfirst($payment['status'])) ?></span>
                                    <?php if ($payment['proof_image']): ?><a href="index.php?action=receipt&amp;id=<?= (int) $payment['id'] ?>" target="_blank" rel="noopener">Receipt</a><?php endif; ?>
                                </div>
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
                            <div><h2><?= e($user['full_name']) ?></h2><p><?= e($user['house_no'] ?: 'House details not provided') ?></p><span class="verified-label"><span class="status-dot"></span> Approved <?= e(ucfirst($user['role'])) ?></span></div>
                        </div>
                    </section>
                    <section class="aside-card account-menu"><h2>Account details</h2>
                        <div class="account-info-row"><strong>Email</strong><span><?= e($user['email']) ?></span></div>
                        <div class="account-info-row"><strong>House / block / lot</strong><span><?= e($user['house_no'] ?: 'Not provided') ?></span></div>
                        <div class="account-info-row"><strong>Account type</strong><span><?= e(ucfirst($user['role'])) ?></span></div>
                        <?php if ($user['role'] === 'admin'): ?>
                            <button class="profile-admin-link" type="button" data-page="admin">
                                <span class="menu-icon" aria-hidden="true">⚙</span>
                                <span class="profile-admin-copy"><strong>HOA management</strong></span>
                                <span class="menu-arrow" aria-hidden="true">›</span>
                            </button>
                        <?php endif; ?>
                    </section>
                    <form method="post" action="index.php?action=logout"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button class="button button-logout" type="submit">Log out</button></form>
                </div>
            </section>

            <?php if ($user['role'] === 'admin'): ?>
                <section class="page-view <?= $page === 'admin' ? '' : 'hidden' ?>" id="page-admin" aria-labelledby="admin-title" aria-hidden="<?= $page !== 'admin' ? 'true' : 'false' ?>">
                    <div class="page-heading"><div><h1 id="admin-title">HOA management</h1></div></div>
                    <div class="admin-grid">
                        <?php if ($user['role'] === 'admin'): ?>
                            <details class="admin-card admin-collapsible">
                                <summary><span class="admin-collapsible-title">Post an announcement</span><span class="admin-collapse-icon" aria-hidden="true"></span></summary>
                                <form method="post" action="index.php?action=create-announcement" class="admin-form">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <label for="announcement-title">Announcement title</label><input id="announcement-title" name="title" maxlength="200" required>
                                    <label for="announcement-body">Message</label><textarea id="announcement-body" name="body" rows="3" maxlength="10000" required></textarea>
                                    <label class="admin-checkbox" for="announcement-pinned"><input id="announcement-pinned" name="is_pinned" type="checkbox" value="1"> Pin this announcement</label>
                                    <button class="button button-primary" type="submit">Publish announcement</button>
                                </form>
                            </details>
                        <?php endif; ?>
                        <details class="admin-card admin-collapsible">
                            <summary><span class="admin-collapsible-title">Create a fee</span><span class="admin-collapse-icon" aria-hidden="true"></span></summary>
                            <form method="post" action="index.php?action=create-fee" class="admin-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <label for="fee-title">Fee title</label><input id="fee-title" name="title" maxlength="150" required>
                                <label for="fee-description">Description</label><textarea id="fee-description" name="description" rows="2"></textarea>
                                <div class="admin-form-row"><div><label for="fee-amount">Amount (PHP)</label><input id="fee-amount" name="amount" type="number" min="0.01" step="0.01" required></div>
                                    <div><label for="fee-type">Type</label><select id="fee-type" name="type"><option value="monthly">Monthly</option><option value="special">Special</option></select></div></div>
                                <label for="fee-due-date">Due date</label><input id="fee-due-date" name="due_date" type="date" required>
                                <button class="button button-primary" type="submit">Create fee</button>
                            </form>
                        </details>
                        <details class="admin-card admin-collapsible">
                            <summary><span class="admin-collapsible-title">Record an expense</span><span class="admin-collapse-icon" aria-hidden="true"></span></summary>
                            <form method="post" action="index.php?action=create-expense" class="admin-form" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <label for="expense-description">Description</label><input id="expense-description" name="description" maxlength="10000" required>
                                <div class="admin-form-row"><div><label for="expense-amount">Amount (PHP)</label><input id="expense-amount" name="amount" type="number" min="0.01" step="0.01" required></div>
                                    <div><label for="expense-category">Category</label><input id="expense-category" name="category" maxlength="100" required></div></div>
                                <label for="expense-date">Expense date</label><input id="expense-date" name="expense_date" type="date" required>
                                <label for="expense-receipt">Receipt (optional)</label><input id="expense-receipt" name="receipt_image" type="file" accept="image/jpeg,image/png,image/webp,application/pdf">
                                <button class="button button-primary" type="submit">Record expense</button>
                            </form>
                        </details>
                    </div>
                    <?php if ($pendingResidents !== []): ?>
                        <section class="admin-card admin-list-card"><h2>Resident requests <span><?= count($pendingResidents) ?></span></h2>
                            <?php foreach ($pendingResidents as $resident): ?><div class="admin-row">
                                <div><strong><?= e($resident['full_name']) ?></strong><small><?= e($resident['email']) ?> · <?= e($resident['house_no']) ?></small></div>
                                <form method="post" action="index.php?action=approve-resident"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $resident['id'] ?>"><input type="hidden" name="status" value="approved"><button class="button button-primary" type="submit">Approve</button></form>
                                <form method="post" action="index.php?action=approve-resident"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $resident['id'] ?>"><input type="hidden" name="status" value="rejected"><button class="button button-logout" type="submit">Reject</button></form>
                            </div><?php endforeach; ?>
                        </section>
                    <?php endif; ?>
                    <section class="admin-card admin-list-card"><h2>Payments awaiting review <span><?= count($pendingPayments) ?></span></h2>
                        <?php if ($pendingPayments === []): ?><p class="muted-copy">No payments are awaiting review.</p><?php endif; ?>
                        <?php foreach ($pendingPayments as $payment): ?><div class="admin-row payment-review-row">
                            <div><strong><?= e($payment['title']) ?> · ₱<?= number_format((float) $payment['amount'], 2) ?></strong><small><?= e($payment['full_name']) ?> · <?= e($payment['house_no']) ?> · <?= e($payment['method']) ?><?= $payment['reference_no'] ? ' · Ref ' . e($payment['reference_no']) : '' ?></small>
                                <?php if ($payment['proof_image']): ?><a href="index.php?action=receipt&amp;id=<?= (int) $payment['id'] ?>" target="_blank" rel="noopener">View receipt</a><?php endif; ?></div>
                            <form method="post" action="index.php?action=review-payment" class="review-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                <input type="text" name="remarks" maxlength="2000" placeholder="Optional note">
                                <button class="button button-primary" name="status" value="verified" type="submit">Verify</button><button class="button button-logout" name="status" value="rejected" type="submit">Reject</button>
                            </form>
                        </div><?php endforeach; ?>
                    </section>
                    <section class="admin-card admin-list-card"><h2>Recent expenses</h2>
                        <?php if ($expenses === []): ?><p class="muted-copy">No expenses recorded.</p><?php endif; ?>
                        <?php foreach ($expenses as $expense): ?><div class="history-row"><span><strong><?= e($expense['description']) ?></strong><small><?= e($expense['category']) ?> · <?= e(date('M j, Y', strtotime($expense['expense_date']))) ?> · <?= e($expense['full_name']) ?></small></span><strong>₱<?= number_format((float) $expense['amount'], 2) ?></strong></div><?php endforeach; ?>
                    </section>

                        <!--Analytics for the admin side (Basic lang muna) -->
                    <div class="admin-card admin-analytics" aria-hidden="true">
                        <div class="admin-analytics-grid">

                            <div class="admin-analytics-item">
                                <span class="analytics-card-heading">Approved Residents</span>
                                <span class="analytics-card-data">Currently Approved Accounts: <?= (int) $approvedResidents ?> </span>
                                <span class="analytics-card-data"> Awaiting Approval: <?= (int) $pendingResidents ?></span>
                            </div>

                            <div class="admin-analytics-item">
                                <span class="analytics-card-heading">Monthly Fees</span>
                                <span class="analytics-card-data">Expected Amount:</span>
                                <span class="analytics-card-data">Current Total:</span>
                            </div>

                            <div class="admin-analytics-item">
                                <span class="analytics-card-heading">Monthly Community Activity</span>
                                <span class="analytics-card-data">Announcements:</span>
                                <span class="analytics-card-data">Concerns:</span>
                                <span class="analytics-card-data">Suggestions:</span>
                            </div>

                            <div class="admin-analytics-item">
                                
                            </div>

                        </div>
                    </div>

                </section>
            <?php endif; ?>
        </main>
    </div>

    <nav class="mobile-nav" aria-label="Main navigation">
        <button class="mobile-nav-link <?= $page === 'home' ? 'active' : '' ?>" type="button" data-page="home" aria-label="Home"><span aria-hidden="true">⌂</span><small>Home</small></button>
        <button class="mobile-create" type="button" data-page="create" aria-label="Create a post">＋</button>
        <button class="mobile-nav-link <?= $page === 'bills' ? 'active' : '' ?>" type="button" data-page="bills" aria-label="Bills"><span aria-hidden="true">▤</span><small>Bills</small></button>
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
        <div class="payment-dialog-header"><div><p class="eyebrow">BILL PAYMENT</p><h2 id="payment-dialog-title">File a payment</h2><p id="selected-bill-label"></p></div>
            <button class="icon-close" type="button" data-close-payment aria-label="Close payment options">×</button></div>
        <form method="post" action="index.php?action=submit-payment" id="proof-form" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input id="proof-fee-id" type="hidden" name="fee_id">
            <div class="payment-demo-note"><strong>Already paid?</strong><span>Submit your reference number and proof for admin review. To make the payment, use the payment channel provided by your HOA.</span></div>
            <label for="payment-method">Payment method</label><select id="payment-method" name="method" required><option value="">Choose a method</option><option value="cash">Cash</option><option value="bank">Bank transfer</option><option value="e-wallet">E-wallet</option></select>
            <label for="reference-number">Payment reference number</label><input id="reference-number" name="reference_no" type="text" maxlength="150" placeholder="Enter your GCash or bank reference">
            <label for="receipt-file">Receipt or payment screenshot</label><input id="receipt-file" name="proof_image" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required>
            <p class="payment-step-intro">JPG, PNG, WebP, or PDF · Up to 5 MB. Files are stored privately.</p>
            <button class="button button-primary payment-next-button" type="submit">Submit for review</button>
        </form>
    </dialog>
    <div class="toast" id="toast" role="status" aria-live="polite"></div>
    <script src="Assets/script.js" defer></script>
</body>
</html>
